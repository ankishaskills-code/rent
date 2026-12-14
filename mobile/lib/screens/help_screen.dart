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
    if (mounted) setState(() => loading = false);
  }

  String get prettyWhatsapp => whatsapp!.length == 12 ? '+91 ${whatsapp!.substring(2, 7)} ${whatsapp!.substring(7)}' : '+$whatsapp';

  Future<void> openWhatsapp() async {
    final uri = Uri.parse('https://wa.me/$whatsapp?text=${Uri.encodeComponent('Hi RentMyGhar, I need help with ')}');
    if (!await launchUrl(uri, mode: LaunchMode.externalApplication) && mounted) toast(context, 'Could not open WhatsApp.', error: true);
  }

  Future<void> send() async {
    if (!form.currentState!.validate()) return;
    setState(() => sending = true);
    try {
      final r = await AppScope.read(context).api.post('contact', {'name': name.text.trim(), 'phone': phone.text.trim(), 'topic': topic, 'message': message.text.trim()});
      setState(() => sent = r['message'] as String? ?? 'Message sent.');
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    } finally {
      if (mounted) setState(() => sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Help & contact us')),
      body: loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(padding: const EdgeInsets.all(16), children: [
              if (whatsapp != null)
                Card(
                  child: ListTile(
                    contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                    leading: const CircleAvatar(backgroundColor: Color(0xFF25D366), child: Icon(Icons.chat, color: Colors.white)),
                    title: const Text('Chat on WhatsApp', style: TextStyle(fontWeight: FontWeight.w700)),
                    subtitle: Text('$prettyWhatsapp\nFastest way to get help · 10 am – 7 pm'),
                    isThreeLine: true,
                    trailing: const Icon(Icons.open_in_new),
                    onTap: openWhatsapp,
                  ),
                ),
              const SizedBox(height: 20),
              const Text('Send us a message', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
              const Text('We reply within 1 working day on WhatsApp or a call.', style: TextStyle(color: Brand.muted)),
              const SizedBox(height: 12),
              if (sent != null)
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(20),
                    child: Column(children: [
                      const Icon(Icons.check_circle, color: Brand.teal, size: 40),
                      const SizedBox(height: 8),
                      Text(sent!, textAlign: TextAlign.center),
                      TextButton(onPressed: () => setState(() { sent = null; message.clear(); }), child: const Text('Send another message')),
                    ]),
                  ),
                )
              else
                Form(
                  key: form,
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    TextFormField(controller: name, decoration: const InputDecoration(labelText: 'Your name'), maxLength: 80,
                        validator: (v) => (v ?? '').trim().length < 2 ? 'Please enter your name' : null),
                    TextFormField(controller: phone, decoration: const InputDecoration(labelText: 'Mobile number'), keyboardType: TextInputType.phone,
                        validator: (v) => (v ?? '').replaceAll(RegExp(r'\D'), '').length < 10 ? 'Please enter your 10-digit number' : null),
                    const SizedBox(height: 12),
                    if (topics.isNotEmpty)
                      DropdownButtonFormField<String>(
                        initialValue: topic,
                        isExpanded: true,
                        decoration: const InputDecoration(labelText: 'What is it about?'),
                        items: [for (final t in topics) DropdownMenuItem(value: t['key'] as String, child: Text(t['name'] as String, overflow: TextOverflow.ellipsis))],
                        onChanged: (v) => setState(() => topic = v ?? 'general'),
                      ),
                    const SizedBox(height: 12),
                    TextFormField(controller: message, minLines: 4, maxLines: 8, maxLength: 2000,
                        decoration: const InputDecoration(labelText: 'Your message', alignLabelWithHint: true, hintText: 'Tell us what happened or what you need.'),
                        validator: (v) => (v ?? '').trim().length < 10 ? 'Please write a little more (10+ letters)' : null),
                    const SizedBox(height: 8),
                    FilledButton(onPressed: sending ? null : send, child: Text(sending ? 'Sending…' : 'Send message')),
                  ]),
                ),
              const SizedBox(height: 20),
              const Text('Stay safe: RentMyGhar staff will never ask for your OTP or password. Don\'t pay any advance before seeing the place.',
                  style: TextStyle(color: Brand.muted, fontSize: 12)),
            ]),
    );
  }
}
