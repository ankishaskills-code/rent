import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/api.dart';
import '../core/config.dart';
import '../core/theme.dart';
import '../state/app_state.dart';
import 'common.dart';

/// Unlock flow for an owner's phone and address. The server decides everything:
/// it checks registration, spends a free unlock or a plan credit, and only then returns details.
/// The app never shows contact details it did not get from the server.
class ContactUnlock {
  /// Someone who signed up only to find a roommate is asked, before contacting an owner (chat, visit or number),
  /// whether to register as a tenant too. "Yes" adds it to the same account (same free unlocks); "No" stops here.
  static Future<bool> ensureTenant(BuildContext context) async {
    final state = AppScope.read(context);
    if (state.me?.needsTenantRegistration != true) return true;
    final yes = await showDialog<bool>(context: context, builder: (c) => AlertDialog(
      title: Text(context.t('Register as a tenant too?', 'क्या आप किरायेदार के रूप में भी रजिस्टर करना चाहते हैं?')),
      content: Text(context.t(
          'You signed up to find a roommate. To chat with owners, ask for a visit or see their number, your same account will also be registered as a tenant. You get the same free contact unlocks — nothing else changes.',
          'आपने रूममेट खोजने के लिए रजिस्टर किया है। मालिक से चैट करने, विज़िट माँगने या नंबर देखने के लिए आपका यही खाता किरायेदार के रूप में भी रजिस्टर हो जाएगा। मुफ़्त संपर्क वही रहेंगे — और कुछ नहीं बदलेगा।')),
      actions: [
        TextButton(onPressed: () => Navigator.pop(c, false), child: Text(context.t('No', 'नहीं'))),
        FilledButton(onPressed: () => Navigator.pop(c, true), child: Text(context.t('Yes, register', 'हाँ, रजिस्टर करें'))),
      ],
    ));
    if (yes != true || !context.mounted) return false;
    try {
      await state.api.post('me/roles', {'role': 'tenant'});
      await state.refreshMe();
      if (context.mounted) toast(context, context.t('Done — your account is now Roommate + Tenant.', 'हो गया — आपका खाता अब रूममेट + किरायेदार है।'));
      return true;
    } catch (e) {
      if (context.mounted) toast(context, errText(e), error: true);
      return false;
    }
  }

  static Future<void> open(BuildContext context, String propertyId) async {
    final api = AppScope.read(context).api;
    if (!await ensureTenant(context) || !context.mounted) return;
    try {
      var d = Map<String, dynamic>.from((await api.get('properties/$propertyId/contact'))['data']);
      if (!context.mounted) return;
      if (d['unlocked'] == true) return await _showContact(context, Map<String, dynamic>.from(d['contact']));

      var access = Map<String, dynamic>.from(d['access']);
      if (access['profile_complete'] != true) {
        final missing = List<String>.from(access['missing_fields'] ?? const []);
        final saved = await showModalBottomSheet<bool>(context: context, isScrollControlled: true, builder: (_) => _CompleteProfile(missing: missing));
        if (saved != true || !context.mounted) return;
        access = Map<String, dynamic>.from((await api.get('me/contact-access'))['data']);
        if (!context.mounted) return;
      }

      final freeLeft = access['free_left'] as int? ?? 0;
      final credits = access['plan_credits_left'] as int? ?? 0;
      // While everything is free (launch) there is nothing to count or confirm: show the number straight away.
      final allFree = access['all_free'] == true;
      if (!allFree && freeLeft <= 0 && credits <= 0) return await _planRequired(context, access);

      final ok = allFree || (await showDialog<bool>(context: context, builder: (c) => AlertDialog(
        title: Text(context.t('Unlock owner contact?', 'मालिक का संपर्क देखें?')),
        content: Text(freeLeft > 0
            ? context.t('This uses 1 of your ${access['free_total']} free unlocks. You have $freeLeft left.', 'इसमें आपके ${access['free_total']} मुफ़्त संपर्कों में से 1 लगेगा। आपके पास $freeLeft बचे हैं।')
            : context.t('This uses 1 contact from your plan. You have $credits left.', 'इसमें आपके प्लान का 1 संपर्क लगेगा। आपके पास $credits बचे हैं।')),
        actions: [TextButton(onPressed: () => Navigator.pop(c), child: Text(context.t('Cancel', 'रद्द करें'))), FilledButton(onPressed: () => Navigator.pop(c, true), child: Text(context.t('Unlock', 'देखें')))],
      ))) == true;
      if (!ok || !context.mounted) return;

      try {
        d = Map<String, dynamic>.from((await api.post('properties/$propertyId/contact'))['data']);
      } on ApiException catch (e) {
        if (e.status == 402 && !allFree && context.mounted) return await _planRequired(context, access);
        rethrow;
      }
      if (!context.mounted) return;
      await _showContact(context, Map<String, dynamic>.from(d['contact']));
    } catch (e) {
      if (context.mounted) toast(context, errText(e), error: true);
    }
  }

  static Future<void> _planRequired(BuildContext context, Map<String, dynamic> access) async {
    var plans = <Map<String, dynamic>>[];
    try {
      final r = await AppScope.read(context).api.get('plans');
      plans = (r['data'] as List).map((e) => Map<String, dynamic>.from(e)).where((p) => p['scope'] == 'tenant').toList();
    } catch (_) {}
    if (!context.mounted) return;
    await showModalBottomSheet<void>(context: context, isScrollControlled: true, builder: (c) => SafeArea(child: SingleChildScrollView(
      padding: const EdgeInsets.all(16),
      child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Text(context.t('Your free unlocks are used', 'आपके मुफ़्त संपर्क ख़त्म हो गए'), style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
        const SizedBox(height: 6),
        Text(context.t('Choose a contact plan to see more owner numbers and addresses.', 'और मालिकों के नंबर और पते देखने के लिए संपर्क प्लान चुनें।'), style: TextStyle(color: Brand.muted)),
        const SizedBox(height: 12),
        for (final p in plans)
          ListTile(
            contentPadding: EdgeInsets.zero,
            title: Text('${p['name']}'),
            subtitle: Text('${p['contact_credits']} owner contacts · ${p['duration_days']} days'),
            trailing: Text('₹${((p['price'] as num? ?? 0) / 100).round()}', style: const TextStyle(fontWeight: FontWeight.bold)),
          ),
        const SizedBox(height: 8),
        FilledButton(
          onPressed: () => launchUrl(Uri.parse('${AppConfig.siteUrl}/dashboard/plan'), mode: LaunchMode.externalApplication),
          child: Text(context.t('Buy a plan on the website', 'वेबसाइट पर प्लान ख़रीदें')),
        ),
        const SizedBox(height: 6),
        Text(context.t('Payment is done securely on our website. Your plan works in the app right after payment.', 'भुगतान हमारी वेबसाइट पर सुरक्षित रूप से होता है। भुगतान के तुरंत बाद प्लान ऐप में चालू हो जाता है।'), style: TextStyle(fontSize: 12, color: Brand.muted), textAlign: TextAlign.center),
      ]),
    )));
  }

  static Future<void> _showContact(BuildContext context, Map<String, dynamic> d) {
    final parts = <String>[];
    for (final k in ['address', 'locality', 'city']) {
      final v = (d[k] as String?)?.trim();
      if (v != null && v.isNotEmpty && !parts.any((p) => p.toLowerCase().contains(v.toLowerCase()))) parts.add(v);
    }
    final loc = d['location'] as Map?;
    return showModalBottomSheet<void>(context: context, isScrollControlled: true, builder: (c) => SafeArea(child: SingleChildScrollView(
      padding: const EdgeInsets.all(16),
      child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Text('${d['owner_name']}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
        const SizedBox(height: 10),
        if (d['phone'] != null) FilledButton.icon(onPressed: () => launchUrl(Uri.parse('tel:${d['phone']}')), icon: const Icon(Icons.call), label: Text(context.t('Call ${d['phone']}', 'कॉल करें ${d['phone']}'))),
        if (d['whatsapp_url'] != null) ...[const SizedBox(height: 8), OutlinedButton.icon(onPressed: () => launchUrl(Uri.parse(d['whatsapp_url'] as String), mode: LaunchMode.externalApplication), icon: const Icon(Icons.chat), label: Text(context.t('Open WhatsApp', 'WhatsApp खोलें')))],
        if (d['chat_only_note'] != null) Text('${d['chat_only_note']}'),
        if (parts.isNotEmpty) ...[const SizedBox(height: 12), Text(context.t('Address: ${parts.join(', ')}', 'पता: ${parts.join(', ')}'))],
        if (loc != null) TextButton.icon(
          onPressed: () => launchUrl(Uri.parse('https://www.google.com/maps/search/?api=1&query=${loc['lat']},${loc['lng']}'), mode: LaunchMode.externalApplication),
          icon: const Icon(Icons.place_outlined), label: Text(context.t('Open exact location in Maps', 'मैप में सही जगह खोलें')),
        ),
        const SizedBox(height: 12),
        Container(padding: const EdgeInsets.all(12), decoration: BoxDecoration(color: const Color(0xFFFEF3C7), borderRadius: BorderRadius.circular(10)), child: Text('${d['safety_tip']}')),
      ]),
    )));
  }
}

class _CompleteProfile extends StatefulWidget {
  const _CompleteProfile({required this.missing});
  final List<String> missing;
  @override
  State<_CompleteProfile> createState() => _CompleteProfileState();
}

class _CompleteProfileState extends State<_CompleteProfile> {
  final _name = TextEditingController();
  String? gender, occ;
  bool busy = false;

  bool get valid =>
      (!widget.missing.contains('name') || _name.text.trim().length >= 2) &&
      (!widget.missing.contains('gender') || gender != null) &&
      (!widget.missing.contains('occupation_type') || occ != null);

  Future<void> save() async {
    setState(() => busy = true);
    try {
      await AppScope.read(context).api.patch('me', {
        if (widget.missing.contains('name')) 'name': _name.text.trim(),
        'tenant_profile': {if (gender != null) 'gender': gender, if (occ != null) 'occupation_type': occ},
      });
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final m = widget.missing;
    return SingleChildScrollView(
      padding: EdgeInsets.fromLTRB(16, 16, 16, 16 + MediaQuery.of(context).viewInsets.bottom),
      child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Text(context.t('Complete your registration', 'अपना रजिस्ट्रेशन पूरा करें'), style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
        const SizedBox(height: 6),
        Text(context.t('Owners need to know who is calling. Add these details to unlock owner contacts.', 'मालिक जानना चाहते हैं कि कौन कॉल कर रहा है। संपर्क देखने के लिए ये जानकारी भरें।'), style: TextStyle(color: Brand.muted)),
        if (m.contains('name')) ...[const SizedBox(height: 12), TextField(controller: _name, maxLength: 60, decoration: InputDecoration(labelText: context.t('Full name', 'पूरा नाम')), onChanged: (_) => setState(() {}))],
        if (m.contains('gender')) ...[
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(initialValue: gender, decoration: InputDecoration(labelText: context.t('Gender', 'लिंग')), onChanged: (v) => setState(() => gender = v),
              items: [DropdownMenuItem(value: 'female', child: Text(context.t('Female', 'महिला'))), DropdownMenuItem(value: 'male', child: Text(context.t('Male', 'पुरुष'))), DropdownMenuItem(value: 'other', child: Text(context.t('Other', 'अन्य')))]),
        ],
        if (m.contains('occupation_type')) ...[
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(initialValue: occ, decoration: InputDecoration(labelText: context.t('You are', 'आप हैं')), onChanged: (v) => setState(() => occ = v),
              items: [DropdownMenuItem(value: 'student', child: Text(context.t('Student', 'छात्र'))), DropdownMenuItem(value: 'working', child: Text(context.t('Working', 'नौकरी करते हैं'))), DropdownMenuItem(value: 'other', child: Text(context.t('Other', 'अन्य')))]),
        ],
        const SizedBox(height: 16),
        FilledButton(onPressed: busy || !valid ? null : save, child: Text(busy ? context.t('Saving…', 'सेव हो रहा है…') : context.t('Save and continue', 'सेव करें और आगे बढ़ें'))),
        const SizedBox(height: 6),
        Text(context.t('Owners see only your first name until you unlock their contact.', 'जब तक आप संपर्क नहीं देखते, मालिक को सिर्फ़ आपका पहला नाम दिखता है।'), style: TextStyle(fontSize: 12, color: Brand.muted), textAlign: TextAlign.center),
      ]),
    );
  }
}
