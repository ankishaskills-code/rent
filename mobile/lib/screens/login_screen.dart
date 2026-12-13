import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/api.dart';
import '../core/theme.dart';
import '../services/phone_auth.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';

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

  bool get useFirebase => AppScope.read(context).phoneProvider == 'firebase';

  @override
  void dispose() {
    _t?.cancel();
    super.dispose();
  }

  void _startCooldown(int s) {
    cooldown = s;
    _t?.cancel();
    _t = Timer.periodic(const Duration(seconds: 1), (t) { if (!mounted) return; setState(() => cooldown--); if (cooldown <= 0) t.cancel(); });
  }

  Future<void> send() async {
    setState(() { busy = true; error = null; });
    if (useFirebase) return _sendFirebase();
    try {
      final r = await AppScope.read(context).sendOtp(_phone.text);
      setState(() { otpSent = true; isNew = r['is_registered'] == false; });
      _startCooldown((r['resend_in'] as int?) ?? 60);
    } on ApiException catch (e) {
      setState(() => error = e.message);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> _sendFirebase() async {
    final verifier = AppScope.read(context).phoneVerifier;
    try {
      if (verifier == null) throw PhoneAuthError('Login is not set up in this version of the app. Please update the app.');
      await verifier.sendCode(_phone.text, onAutoVerified: (t) { if (mounted && idToken == null) _finishFirebase(t); });
      if (mounted) setState(() { otpSent = true; isNew = false; });
      _startCooldown(60);
    } on PhoneAuthError catch (e) {
      if (mounted) setState(() => error = e.message);
    } catch (e) {
      if (mounted) setState(() => error = 'Something went wrong. Please try again. (${e.runtimeType})');
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  /// Sends the Firebase token to our server. A new number comes back asking for name and role.
  Future<void> _finishFirebase(String token) async {
    setState(() { busy = true; error = null; idToken = token; });
    try {
      final ok = await AppScope.read(context).firebaseLogin(token, name: isNew ? _name.text.trim() : null, role: isNew ? role : null);
      if (!ok) {
        if (mounted) setState(() => isNew = true);
        return;
      }
      if (mounted && Navigator.canPop(context) && ModalRoute.of(context)?.isFirst == false) Navigator.pop(context, true);
    } on ApiException catch (e) {
      if (mounted) setState(() => error = e.message);
    } finally {
      if (mounted) setState(() => busy = false);
    }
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
      await AppScope.read(context).verifyOtp(_phone.text, _code.text, name: isNew ? _name.text.trim() : null, role: isNew ? role : null);
      if (mounted && Navigator.canPop(context) && ModalRoute.of(context)?.isFirst == false) Navigator.pop(context, true);
    } on ApiException catch (e) {
      setState(() => error = e.message);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: ListView(padding: const EdgeInsets.all(24), children: [
        const SizedBox(height: 16),
        const CircleAvatar(radius: 28, backgroundColor: Brand.tealLight, child: Icon(Icons.lock_outline, color: Brand.teal)),
        const SizedBox(height: 16),
        Text(otpSent ? (isNew ? 'Create your account' : 'Enter the code') : 'Log in or sign up', style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w800)),
        if (widget.reason != null && !otpSent) Padding(padding: const EdgeInsets.only(top: 6), child: Text(widget.reason!, style: const TextStyle(color: Brand.muted))),
        const SizedBox(height: 24),
        if (!otpSent) ...[
          TextField(
            controller: _phone, keyboardType: TextInputType.phone, maxLength: 10, autofillHints: const [AutofillHints.telephoneNumberNational],
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            decoration: const InputDecoration(labelText: 'Mobile number', prefixText: '+91 ', counterText: '', helperText: 'We\'ll send a 6-digit code by SMS. Your number is never shown publicly.'),
            onChanged: (_) => setState(() {}),
          ),
          const SizedBox(height: 16),
          FilledButton(onPressed: busy || _phone.text.length != 10 || cooldown > 0 ? null : send, child: Text(busy ? 'Sending…' : cooldown > 0 ? 'Try again in ${cooldown}s' : 'Send code')),
        ] else ...[
          if (idToken != null) Text('+91 ${_phone.text} is verified. Tell us a little about you.')
          else ...[
          Wrap(crossAxisAlignment: WrapCrossAlignment.center, children: [Text('Sent to +91 ${_phone.text}'), TextButton(onPressed: () => setState(() { otpSent = false; _code.clear(); }), child: const Text('Change'))]),
          TextField(controller: _code, keyboardType: TextInputType.number, maxLength: 6, autofillHints: const [AutofillHints.oneTimeCode], inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              textAlign: TextAlign.center, style: const TextStyle(fontSize: 22, letterSpacing: 8), decoration: const InputDecoration(labelText: '6-digit code', counterText: ''), onChanged: (v) {
                setState(() {});
                // Code typed, pasted or filled from the SMS suggestion: log in straight away.
                if (v.length == 6 && !busy && !isNew && idToken == null) verify();
              }),
          ],
          if (isNew) ...[
            const SizedBox(height: 12),
            TextField(controller: _name, textCapitalization: TextCapitalization.words, decoration: const InputDecoration(labelText: 'Your name')),
            const SizedBox(height: 16),
            const Text('What brings you here?', style: TextStyle(fontWeight: FontWeight.w600)),
            RadioGroup<String>(
              groupValue: role,
              onChanged: (v) => setState(() => role = v!),
              child: Column(children: [
                for (final r in const [('tenant', 'I\'m looking for a place'), ('owner', 'I\'m a property owner'), ('pg_owner', 'I run a PG / hostel'), ('agent', 'I\'m an agent')])
                  RadioListTile<String>(contentPadding: EdgeInsets.zero, value: r.$1, title: Text(r.$2)),
              ]),
            ),
          ],
          const SizedBox(height: 8),
          FilledButton(onPressed: busy || (idToken == null && _code.text.length != 6) || (isNew && _name.text.trim().length < 2) ? null : verify, child: Text(busy ? 'Verifying…' : isNew ? 'Create account' : 'Log in')),
          if (idToken == null) TextButton(onPressed: cooldown > 0 || busy ? null : send, child: Text(cooldown > 0 ? 'Resend code in ${cooldown}s' : 'Resend code')),
        ],
        if (error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(error!, style: TextStyle(color: Colors.red.shade700))),
      ]),
    );
  }
}

/// Small helper so screens can show an error snack consistently.
void showErr(BuildContext c, Object e) => toast(c, errText(e), error: true);
