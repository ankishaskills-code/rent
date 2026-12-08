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
  static Future<void> open(BuildContext context, String propertyId) async {
    final api = AppScope.read(context).api;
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
      if (freeLeft <= 0 && credits <= 0) return await _planRequired(context, access);

      final ok = await showDialog<bool>(context: context, builder: (c) => AlertDialog(
        title: const Text('Unlock owner contact?'),
        content: Text(freeLeft > 0
            ? 'This uses 1 of your ${access['free_total']} free unlocks. You have $freeLeft left.'
            : 'This uses 1 contact from your plan. You have $credits left.'),
        actions: [TextButton(onPressed: () => Navigator.pop(c), child: const Text('Cancel')), FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Unlock'))],
      ));
      if (ok != true || !context.mounted) return;

      try {
        d = Map<String, dynamic>.from((await api.post('properties/$propertyId/contact'))['data']);
      } on ApiException catch (e) {
        if (e.status == 402 && context.mounted) return await _planRequired(context, access);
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
        const Text('Your free unlocks are used', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
        const SizedBox(height: 6),
        const Text('Choose a contact plan to see more owner numbers and addresses.', style: TextStyle(color: Brand.muted)),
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
          child: const Text('Buy a plan on the website'),
        ),
        const SizedBox(height: 6),
        const Text('Payment is done securely on our website. Your plan works in the app right after payment.', style: TextStyle(fontSize: 12, color: Brand.muted), textAlign: TextAlign.center),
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
        if (d['phone'] != null) FilledButton.icon(onPressed: () => launchUrl(Uri.parse('tel:${d['phone']}')), icon: const Icon(Icons.call), label: Text('Call ${d['phone']}')),
        if (d['whatsapp_url'] != null) ...[const SizedBox(height: 8), OutlinedButton.icon(onPressed: () => launchUrl(Uri.parse(d['whatsapp_url'] as String), mode: LaunchMode.externalApplication), icon: const Icon(Icons.chat), label: const Text('Open WhatsApp'))],
        if (d['chat_only_note'] != null) Text('${d['chat_only_note']}'),
        if (parts.isNotEmpty) ...[const SizedBox(height: 12), Text('Address: ${parts.join(', ')}')],
        if (loc != null) TextButton.icon(
          onPressed: () => launchUrl(Uri.parse('https://www.google.com/maps/search/?api=1&query=${loc['lat']},${loc['lng']}'), mode: LaunchMode.externalApplication),
          icon: const Icon(Icons.place_outlined), label: const Text('Open exact location in Maps'),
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
        const Text('Complete your registration', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
        const SizedBox(height: 6),
        const Text('Owners need to know who is calling. Add these details to unlock owner contacts.', style: TextStyle(color: Brand.muted)),
        if (m.contains('name')) ...[const SizedBox(height: 12), TextField(controller: _name, maxLength: 60, decoration: const InputDecoration(labelText: 'Full name'), onChanged: (_) => setState(() {}))],
        if (m.contains('gender')) ...[
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(initialValue: gender, decoration: const InputDecoration(labelText: 'Gender'), onChanged: (v) => setState(() => gender = v),
              items: const [DropdownMenuItem(value: 'female', child: Text('Female')), DropdownMenuItem(value: 'male', child: Text('Male')), DropdownMenuItem(value: 'other', child: Text('Other'))]),
        ],
        if (m.contains('occupation_type')) ...[
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(initialValue: occ, decoration: const InputDecoration(labelText: 'You are'), onChanged: (v) => setState(() => occ = v),
              items: const [DropdownMenuItem(value: 'student', child: Text('Student')), DropdownMenuItem(value: 'working', child: Text('Working')), DropdownMenuItem(value: 'other', child: Text('Other'))]),
        ],
        const SizedBox(height: 16),
        FilledButton(onPressed: busy || !valid ? null : save, child: Text(busy ? 'Saving…' : 'Save and continue')),
        const SizedBox(height: 6),
        const Text('Owners see only your first name until you unlock their contact.', style: TextStyle(fontSize: 12, color: Brand.muted), textAlign: TextAlign.center),
      ]),
    );
  }
}
