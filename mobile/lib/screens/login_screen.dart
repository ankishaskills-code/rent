import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/api.dart';
import '../core/role_info.dart';
import '../core/theme.dart';
import '../services/phone_auth.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import '../services/diagnostics.dart';
import 'help_screen.dart';
import 'roommate_screen.dart';
import '../services/push.dart';
import 'web_login_screen.dart';

/// OTP login / sign-up. Used inline (tabs) or pushed as a page; pops itself on success when pushed.
class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key, this.reason, this.ownerIntent = false});
  final String? reason;
  final bool ownerIntent;
  static Future<bool> require(BuildContext context, {String? reason, bool owner = false}) async {
    if (AppScope.read(context).signedIn) return true;
    final ok = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => Scaffold(appBar: AppBar(), body: LoginScreen(reason: reason, ownerIntent: owner))));
    return ok == true;
  }

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _phone = TextEditingController(), _code = TextEditingController(), _name = TextEditingController();
  bool otpSent = false, isNew = false, busy = false;
  late String role = widget.ownerIntent ? 'owner' : 'tenant';
  int cooldown = 0;
  Timer? _t;
  String? error;
  String? idToken; // Firebase: proof of the number, kept while we ask a new user for name and role
  int _sendId = 0; // bumps on every send and on cancel, so a late answer from a cancelled send is ignored
  int waited = 0; // seconds spent on the current send
  Timer? _waitTimer;

  bool get useFirebase => AppScope.read(context).phoneProvider == 'firebase';

  @override
  void dispose() {
    _t?.cancel();
    _waitTimer?.cancel();
    super.dispose();
  }

  void _startCooldown(int s) {
    cooldown = s;
    _t?.cancel();
    _t = Timer.periodic(const Duration(seconds: 1), (t) { if (!mounted) return; setState(() => cooldown--); if (cooldown <= 0) t.cancel(); });
  }

  /// Copies this app's recent log (Firebase's own messages) so the user can send it to support.
  Future<void> _copyDetails() async {
    await Clipboard.setData(ClipboardData(text: await Diagnostics.report(error)));
    if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(context.t('Copied. Paste it in your message to RentMyGhar support.', 'कॉपी हो गया। इसे RentMyGhar सहायता को भेजे संदेश में पेस्ट करें।'))));
  }

  /// Stops waiting for the current send (Cancel button or the phone's Back button) and goes back to the number box.
  void _cancelSend() {
    _sendId++;
    _waitTimer?.cancel();
    setState(() { busy = false; error = null; waited = 0; });
  }

  /// Back from the code screen: start again with a (new) number.
  void _changeNumber() {
    _sendId++;
    _waitTimer?.cancel();
    setState(() { otpSent = false; busy = false; error = null; idToken = null; isNew = false; _code.clear(); });
  }

  Future<void> send() async {
    final id = ++_sendId;
    _waitTimer?.cancel();
    waited = 0;
    _waitTimer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted || id != _sendId || !busy) { t.cancel(); return; }
      setState(() => waited++);
    });
    setState(() { busy = true; error = null; });
    if (useFirebase) return _sendFirebase(id);
    try {
      final r = await AppScope.read(context).sendOtp(_phone.text);
      if (id != _sendId) return; // cancelled
      setState(() { otpSent = true; isNew = r['is_registered'] == false; });
      _startCooldown((r['resend_in'] as int?) ?? 60);
    } on ApiException catch (e) {
      if (id == _sendId) setState(() => error = e.message);
    } finally {
      if (mounted && id == _sendId) setState(() => busy = false);
    }
  }

  Future<void> _sendFirebase(int id) async {
    final verifier = AppScope.read(context).phoneVerifier;
    try {
      if (verifier == null) throw PhoneAuthError(context.t('Login is not set up in this version of the app. Please update the app.', 'ऐप के इस वर्ज़न में लॉग इन चालू नहीं है। कृपया ऐप अपडेट करें।'));
      // Google's invisible check fails for apps installed from the website and opens a plain browser page,
      // so by default the app goes straight to our own tick-box page.
      if (AppScope.read(context).webPhoneCheck) return await _webCheck(id);
      await verifier.sendCode(_phone.text, onAutoVerified: (t) { if (mounted && id == _sendId && idToken == null) _finishFirebase(t); });
      if (!mounted || id != _sendId) return; // cancelled while waiting
      setState(() { otpSent = true; isNew = false; });
      _startCooldown(60);
    } on PhoneAuthNoAnswer {
      if (!mounted || id != _sendId) return;
      await _webCheck(id);
    } on PhoneAuthError catch (e) {
      if (mounted && id == _sendId) setState(() => error = e.message);
    } catch (e) {
      if (mounted && id == _sendId) setState(() => error = context.t('Something went wrong. Please try again. (${e.runtimeType})', 'कुछ गड़बड़ हो गई। कृपया फिर कोशिश करें। (${e.runtimeType})'));
    } finally {
      if (mounted && id == _sendId) setState(() => busy = false);
    }
  }

  /// The native check got no answer (some Wi-Fi networks): verify the number on our in-app web page instead.
  Future<void> _webCheck(int id) async {
    _waitTimer?.cancel();
    final token = await (AppScope.read(context).openWebCheck ?? WebLoginScreen.open)(context, _phone.text);
    if (!mounted || id != _sendId) return;
    if (token == null) {
      setState(() { busy = false; error = context.t('Login was not finished. Tap Send code to try again.', 'लॉग इन पूरा नहीं हुआ। फिर से कोशिश करने के लिए \'कोड भेजें\' दबाएँ।'); });
      return;
    }
    setState(() => otpSent = true);
    await _finishFirebase(token);
  }

  /// Sends the Firebase token to our server. A new number comes back asking for name and role.
  Future<void> _finishFirebase(String token) async {
    setState(() { busy = true; error = null; idToken = token; });
    try {
      final ok = await AppScope.read(context).firebaseLogin(token, name: isNew ? _name.text.trim() : null, role: isNew ? _serverRole : null, signupAs: isNew && role == 'roommate' ? 'roommate' : null);
      if (!ok) {
        if (mounted) setState(() => isNew = true);
        return;
      }
      _done();
    } on ApiException catch (e) {
      if (mounted) setState(() => error = e.message);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  /// "Looking for a roommate" is a tenant account; the choice only decides where we go next.
  String get _serverRole => role == 'roommate' ? 'tenant' : role;

  /// After login: close this page if it was opened on top of another; a new "roommate" sign-up goes to the roommate profile form.
  void _done() {
    if (!mounted) return;
    final roommate = isNew && role == 'roommate';
    final pushed = Navigator.canPop(context) && ModalRoute.of(context)?.isFirst == false;
    if (pushed) {
      Navigator.pop(context, true);
    } else if (roommate) {
      PushService.navigatorKey.currentState?.push(MaterialPageRoute(builder: (_) => const RoommateScreen(openForm: true)));
    }
  }

  /// New accounts: show what the chosen account type means (easy English + Hindi) and ask once more.
  Future<void> _confirmAndCreate() async {
    final info = roleInfo[role];
    if (info == null) return verify();
    Widget block(String title, List<String> points) => Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(title, style: const TextStyle(fontWeight: FontWeight.w700, color: Brand.teal)),
          const SizedBox(height: 4),
          for (final p in points) Padding(padding: const EdgeInsets.only(bottom: 4), child: Text('•  $p')),
        ]);
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(context.t('Please check before you continue', 'आगे बढ़ने से पहले जाँच लें')),
        content: SingleChildScrollView(child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          block(info.title, info.points),
          const SizedBox(height: 12),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(color: Brand.teal.withValues(alpha: 0.08), borderRadius: BorderRadius.circular(10)),
            child: block(info.titleHi, info.pointsHi),
          ),
        ])),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Change / बदलें')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Yes, create / हाँ, बनाएँ')),
        ],
      ),
    );
    if (ok == true && mounted) await verify();
  }

  Future<void> verify() async {
    if (useFirebase) {
      if (idToken != null) return _finishFirebase(idToken!);
      setState(() { busy = true; error = null; });
      try {
        final token = await AppScope.read(context).phoneVerifier!.confirm(_code.text);
        return await _finishFirebase(token);
      } on PhoneAuthError catch (e) {
        if (mounted) setState(() { error = e.message; busy = false; });
        return;
      }
    }
    setState(() { busy = true; error = null; });
    try {
      await AppScope.read(context).verifyOtp(_phone.text, _code.text, name: isNew ? _name.text.trim() : null, role: isNew ? _serverRole : null, signupAs: isNew && role == 'roommate' ? 'roommate' : null);
      _done();
    } on ApiException catch (e) {
      setState(() => error = e.message);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final sending = busy && !otpSent;
    // Back while sending cancels the send; back on the code screen returns to the number box.
    return PopScope(
      canPop: !sending && !otpSent,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) return;
        if (sending) {
          _cancelSend();
        } else if (otpSent) {
          _changeNumber();
        }
      },
      child: SafeArea(
      child: ListView(padding: const EdgeInsets.all(24), children: [
        const SizedBox(height: 16),
        const CircleAvatar(radius: 28, backgroundColor: Brand.tealLight, child: Icon(Icons.lock_outline, color: Brand.teal)),
        const SizedBox(height: 16),
        Text(otpSent ? (isNew ? context.t('Create your account', 'अपना खाता बनाएँ') : context.t('Enter the code', 'कोड डालें')) : context.t('Log in or sign up', 'लॉग इन करें या नया खाता बनाएँ'), style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w800)),
        if (widget.reason != null && !otpSent) Padding(padding: const EdgeInsets.only(top: 6), child: Text(widget.reason!, style: const TextStyle(color: Brand.muted))),
        const SizedBox(height: 24),
        if (!otpSent) ...[
          TextField(
            controller: _phone, keyboardType: TextInputType.phone, maxLength: 10, autofillHints: const [AutofillHints.telephoneNumberNational],
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            decoration: InputDecoration(labelText: context.t('Mobile number', 'मोबाइल नंबर'), prefixText: '+91 ', counterText: '', helperText: context.t('We\'ll send a 6-digit code by SMS. Your number is never shown publicly.', 'हम SMS से 6 अंकों का कोड भेजेंगे। आपका नंबर कभी सार्वजनिक नहीं दिखता।')),
            onChanged: (_) => setState(() {}),
          ),
          const SizedBox(height: 16),
          FilledButton(onPressed: busy || _phone.text.length != 10 || cooldown > 0 ? null : send, child: Text(busy ? context.t('Sending… ${waited}s', 'भेज रहे हैं… $waited सेकंड') : cooldown > 0 ? context.t('Try again in ${cooldown}s', '$cooldown सेकंड बाद फिर कोशिश करें') : context.t('Send code', 'कोड भेजें'))),
          if (sending) ...[
            const SizedBox(height: 8),
            Text(context.t('Google is checking this phone before sending the SMS. If a browser page opens, finish the check there.', 'SMS भेजने से पहले Google इस फ़ोन की जाँच कर रहा है। अगर ब्राउज़र पेज खुले, तो वहाँ जाँच पूरी करें।'),
                textAlign: TextAlign.center, style: TextStyle(color: Brand.muted, fontSize: 13)),
            TextButton(onPressed: _cancelSend, child: Text(context.t('Cancel', 'रद्द करें'))),
          ],
        ] else ...[
          if (idToken != null) Text(context.t('+91 ${_phone.text} is verified. Tell us a little about you.', '+91 ${_phone.text} सत्यापित हो गया। अपने बारे में थोड़ा बताएँ।'))
          else ...[
          Wrap(crossAxisAlignment: WrapCrossAlignment.center, children: [Text(context.t('Sent to +91 ${_phone.text}', '+91 ${_phone.text} पर भेजा गया')), TextButton(onPressed: _changeNumber, child: Text(context.t('Change', 'बदलें')))]),
          TextField(controller: _code, keyboardType: TextInputType.number, maxLength: 6, autofillHints: const [AutofillHints.oneTimeCode], inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              textAlign: TextAlign.center, style: const TextStyle(fontSize: 22, letterSpacing: 8), decoration: InputDecoration(labelText: context.t('6-digit code', '6 अंकों का कोड'), counterText: ''), onChanged: (v) {
                setState(() {});
                // Code typed, pasted or filled from the SMS suggestion: log in straight away.
                if (v.length == 6 && !busy && !isNew && idToken == null) verify();
              }),
          ],
          if (isNew) ...[
            const SizedBox(height: 12),
            TextField(controller: _name, textCapitalization: TextCapitalization.words, decoration: InputDecoration(labelText: context.t('Your name', 'आपका नाम'))),
            const SizedBox(height: 16),
            Text(context.t('What brings you here?', 'आप यहाँ किसलिए आए हैं?'), style: TextStyle(fontWeight: FontWeight.w600)),
            RadioGroup<String>(
              groupValue: role,
              onChanged: (v) => setState(() => role = v!),
              child: Column(children: [
                for (final r in [('tenant', context.t('I\'m looking for a place', 'मुझे रहने की जगह चाहिए')), ('roommate', context.t('I\'m looking for a roommate', 'मुझे रूममेट चाहिए')), ('owner', context.t('I give my home / rooms on rent', 'मैं अपना घर / कमरे किराये पर देता हूँ')), ('pg_owner', context.t('I run a PG / hostel', 'मैं पीजी / हॉस्टल चलाता हूँ')), ('agent', context.t('I\'m a property dealer (plots, land, shops)', 'मैं प्रॉपर्टी डीलर हूँ (प्लॉट, ज़मीन, दुकान)'))])
                  RadioListTile<String>(contentPadding: EdgeInsets.zero, value: r.$1, title: Text(r.$2)),
              ]),
            ),
          ],
          const SizedBox(height: 8),
          FilledButton(onPressed: busy || (idToken == null && _code.text.length != 6) || (isNew && _name.text.trim().length < 2) ? null : (isNew ? _confirmAndCreate : verify), child: Text(busy ? context.t('Verifying…', 'जाँच रहे हैं…') : isNew ? context.t('Create account', 'खाता बनाएँ') : context.t('Log in', 'लॉग इन करें'))),
          if (idToken == null) TextButton(onPressed: cooldown > 0 || busy ? null : send, child: Text(cooldown > 0 ? context.t('Resend code in ${cooldown}s', '$cooldown सेकंड में कोड दोबारा भेजें') : context.t('Resend code', 'कोड दोबारा भेजें'))),
        ],
        if (error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(error!, style: TextStyle(color: Colors.red.shade700))),
        if (error != null && useFirebase)
          Align(alignment: Alignment.centerLeft, child: TextButton.icon(onPressed: _copyDetails, icon: const Icon(Icons.copy, size: 18), label: Text(context.t('Copy error details', 'गड़बड़ी का विवरण कॉपी करें')))),
        const SizedBox(height: 16),
        Center(child: TextButton.icon(
          onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const HelpScreen())),
          icon: const Icon(Icons.support_agent, size: 18), label: Text(context.t('Trouble logging in? Get help', 'लॉग इन में दिक़्क़त? मदद लें')))),
      ]),
      ),
    );
  }
}

/// Small helper so screens can show an error snack consistently.
void showErr(BuildContext c, Object e) => toast(c, errText(e), error: true);
