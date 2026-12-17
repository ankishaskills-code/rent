import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';

/// Help & contact us: WhatsApp the team, or send a message (read in the admin panel → Help messages).
class HelpScreen extends StatefulWidget {
  const HelpScreen({super.key});
  @override
  State<HelpScreen> createState() => _HelpScreenState();
}

class _HelpScreenState extends State<HelpScreen> {
  String? whatsapp;
  List<Map<String, dynamic>> topics = [];
  List<Map<String, dynamic>> faq = [];
  String topic = 'general';
  bool loading = true, sending = false;
  String? sent;
  final name = TextEditingController(), phone = TextEditingController(), message = TextEditingController();
  final form = GlobalKey<FormState>();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  Future<void> load() async {
    final app = AppScope.read(context);
    name.text = app.me?.name ?? '';
    phone.text = (app.me?.phone ?? '').replaceFirst(RegExp(r'^91'), '');
    try {
      final r = await Future.wait([app.api.get('config'), app.api.get('contact/topics')]);
      final wa = ((r[0]['data']['settings'] as Map?)?['support_whatsapp'] as String?)?.replaceAll(RegExp(r'\D'), '');
      whatsapp = (wa != null && wa.length >= 10) ? wa : null;
      topics = (r[1]['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList();
    } catch (_) {/* show the form anyway with no topics */}
    try {
      faq = ((await app.api.get('faq'))['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList();
    } catch (_) {/* no FAQ: the rest of the screen still works */}
    if (mounted) setState(() => loading = false);
  }

  String get prettyWhatsapp => whatsapp!.length == 12 ? '+91 ${whatsapp!.substring(2, 7)} ${whatsapp!.substring(7)}' : '+$whatsapp';

  Future<void> openWhatsapp() async {
    final uri = Uri.parse('https://wa.me/$whatsapp?text=${Uri.encodeComponent('Hi RentMyGhar, I need help with ')}');
    if (!await launchUrl(uri, mode: LaunchMode.externalApplication) && mounted) toast(context, context.t('Could not open WhatsApp.', 'WhatsApp नहीं खुल सका।'), error: true);
  }

  Future<void> send() async {
    if (!form.currentState!.validate()) return;
    setState(() => sending = true);
    try {
      final r = await AppScope.read(context).api.post('contact', {'name': name.text.trim(), 'phone': phone.text.trim(), 'topic': topic, 'message': message.text.trim()});
      setState(() => sent = r['message'] as String? ?? context.t('Message sent.', 'संदेश भेज दिया।'));
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    } finally {
      if (mounted) setState(() => sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.t('Help & contact us', 'मदद और संपर्क'))),
      body: loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(padding: const EdgeInsets.all(16), children: [
              if (whatsapp != null)
                Card(
                  child: ListTile(
                    contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                    leading: const CircleAvatar(backgroundColor: Color(0xFF25D366), child: Icon(Icons.chat, color: Colors.white)),
                    title: Text(context.t('Chat on WhatsApp', 'WhatsApp पर चैट करें'), style: TextStyle(fontWeight: FontWeight.w700)),
                    subtitle: Text(context.t('$prettyWhatsapp\nFastest way to get help · 10 am – 7 pm', '$prettyWhatsapp\nमदद पाने का सबसे तेज़ तरीका · सुबह 10 – शाम 7')),
                    isThreeLine: true,
                    trailing: const Icon(Icons.open_in_new),
                    onTap: openWhatsapp,
                  ),
                ),
              if (faq.isNotEmpty) ...[
                const SizedBox(height: 20),
                Text(context.t('Common questions', 'आम सवाल'), style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                const SizedBox(height: 8),
                Card(
                  clipBehavior: Clip.antiAlias,
                  child: Column(children: [
                    // One row per topic; open it to see its questions, open a question to read the answer.
                    for (final s in faq)
                      ExpansionTile(
                        title: Text(context.t('${s['title']}', '${s['title_hi']}'), style: const TextStyle(fontWeight: FontWeight.w700)),
                        children: [
                          for (final i in (s['items'] as List).cast<Map>())
                            ExpansionTile(
                              tilePadding: const EdgeInsets.symmetric(horizontal: 24),
                              childrenPadding: const EdgeInsets.fromLTRB(24, 0, 24, 14),
                              expandedAlignment: Alignment.centerLeft,
                              title: Text(context.t('${i['q']}', '${i['q_hi']}'), style: const TextStyle(fontSize: 14.5)),
                              children: [Text(context.t('${i['a']}', '${i['a_hi']}'), style: TextStyle(color: Brand.muted, height: 1.4))],
                            ),
                        ],
                      ),
                  ]),
                ),
              ],
              const SizedBox(height: 20),
              Text(context.t('Send us a message', 'हमें संदेश भेजें'), style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
              Text(context.t('We reply within 1 working day on WhatsApp or a call.', 'हम 1 कामकाजी दिन में WhatsApp या कॉल पर जवाब देते हैं।'), style: TextStyle(color: Brand.muted)),
              const SizedBox(height: 12),
              if (sent != null)
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(20),
                    child: Column(children: [
                      const Icon(Icons.check_circle, color: Brand.teal, size: 40),
                      const SizedBox(height: 8),
                      Text(sent!, textAlign: TextAlign.center),
                      TextButton(onPressed: () => setState(() { sent = null; message.clear(); }), child: Text(context.t('Send another message', 'एक और संदेश भेजें'))),
                    ]),
                  ),
                )
              else
                Form(
                  key: form,
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    TextFormField(controller: name, decoration: InputDecoration(labelText: context.t('Your name', 'आपका नाम')), maxLength: 80,
                        validator: (v) => (v ?? '').trim().length < 2 ? context.t('Please enter your name', 'कृपया अपना नाम लिखें') : null),
                    TextFormField(controller: phone, decoration: InputDecoration(labelText: context.t('Mobile number', 'मोबाइल नंबर')), keyboardType: TextInputType.phone,
                        validator: (v) => (v ?? '').replaceAll(RegExp(r'\D'), '').length < 10 ? context.t('Please enter your 10-digit number', 'कृपया अपना 10 अंकों का नंबर लिखें') : null),
                    const SizedBox(height: 12),
                    if (topics.isNotEmpty)
                      DropdownButtonFormField<String>(
                        initialValue: topic,
                        isExpanded: true,
                        decoration: InputDecoration(labelText: context.t('What is it about?', 'किस बारे में है?')),
                        items: [for (final t in topics) DropdownMenuItem(value: t['key'] as String, child: Text(t['name'] as String, overflow: TextOverflow.ellipsis))],
                        onChanged: (v) => setState(() => topic = v ?? 'general'),
                      ),
                    const SizedBox(height: 12),
                    TextFormField(controller: message, minLines: 4, maxLines: 8, maxLength: 2000,
                        decoration: InputDecoration(labelText: context.t('Your message', 'आपका संदेश'), alignLabelWithHint: true, hintText: context.t('Tell us what happened or what you need.', 'बताइए क्या हुआ या आपको क्या चाहिए।')),
                        validator: (v) => (v ?? '').trim().length < 10 ? context.t('Please write a little more (10+ letters)', 'कृपया थोड़ा और लिखें (10+ अक्षर)') : null),
                    const SizedBox(height: 8),
                    FilledButton(onPressed: sending ? null : send, child: Text(sending ? context.t('Sending…', 'भेज रहे हैं…') : context.t('Send message', 'संदेश भेजें'))),
                  ]),
                ),
              const SizedBox(height: 20),
              Text(context.t('Stay safe: RentMyGhar staff will never ask for your OTP or password. Don\'t pay any advance before seeing the place.', 'सुरक्षित रहें: RentMyGhar का कोई कर्मचारी आपका OTP या पासवर्ड कभी नहीं माँगेगा। जगह देखे बिना कोई एडवांस न दें।'),
                  style: TextStyle(color: Brand.muted, fontSize: 12)),
            ]),
    );
  }
}
