import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/config.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import '../widgets/contact_unlock.dart';
import 'chat_screen.dart';
import 'login_screen.dart';

class ListingScreen extends StatefulWidget {
  const ListingScreen({super.key, required this.id});
  final String id;
  @override
  State<ListingScreen> createState() => _ListingScreenState();
}

class _ListingScreenState extends State<ListingScreen> {
  PropertyDetail? p;
  String? error;
  bool saved = false;
  int photo = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  Future<void> load() async {
    try {
      final r = await AppScope.read(context).api.get('properties/${widget.id}');
      setState(() { p = PropertyDetail.from(Map<String, dynamic>.from(r['data']), Map<String, dynamic>.from(r['meta'])); saved = p!.isSaved; });
    } catch (e) {
      setState(() => error = errText(e));
    }
  }

  Future<bool> _auth(String reason) => LoginScreen.require(context, reason: reason);

  Future<void> toggleSave() async {
    if (!await _auth('Log in to save listings.')) return;
    if (!mounted) return;
    try {
      final api = AppScope.read(context).api;
      saved ? await api.delete('favourites/${widget.id}') : await api.put('favourites/${widget.id}');
      setState(() => saved = !saved);
      if (mounted) toast(context, saved ? 'Saved' : 'Removed from saved');
    } catch (e) {
      if (mounted) showErr(context, e);
    }
  }

  Future<void> enquire() async {
    if (!await _auth('Log in to chat with the owner.')) return;
    if (!mounted) return;
    final ctrl = TextEditingController(text: 'Hi, is this still available? I\'d like to know more.');
    final msg = await showDialog<String>(context: context, builder: (c) => AlertDialog(
      title: const Text('Message the owner'),
      content: Column(mainAxisSize: MainAxisSize.min, children: [
        TextField(controller: ctrl, maxLines: 4, maxLength: 1000),
        const Text('Your phone number is not shared. Never pay before visiting.', style: TextStyle(fontSize: 12, color: Brand.muted)),
      ]),
      actions: [TextButton(onPressed: () => Navigator.pop(c), child: const Text('Cancel')), FilledButton(onPressed: () => Navigator.pop(c, ctrl.text.trim()), child: const Text('Send'))],
    ));
    if (msg == null || msg.length < 5 || !mounted) return;
    try {
      final r = await AppScope.read(context).api.post('properties/${widget.id}/enquiries', {'message': msg});
      final convId = r['data']['conversation_id'];
      if (!mounted) return;
      toast(context, 'Message sent');
      if (convId != null) Navigator.push(context, MaterialPageRoute(builder: (_) => ChatScreen(conversationId: convId as int, title: p!.ownerName)));
    } catch (e) {
      if (mounted) showErr(context, e);
    }
  }

  Future<void> requestVisit() async {
    if (!await _auth('Log in to request a visit.')) return;
    if (!mounted) return;
    final now = DateTime.now();
    final day = await showDatePicker(context: context, firstDate: now, lastDate: now.add(const Duration(days: 59)), initialDate: now.add(const Duration(days: 1)), helpText: 'Visit date');
    if (day == null || !mounted) return;
    final time = await showTimePicker(context: context, initialTime: const TimeOfDay(hour: 11, minute: 0), helpText: 'Between 7 AM and 9 PM');
    if (time == null || !mounted) return;
    final when = DateTime(day.year, day.month, day.day, time.hour, time.minute);
    try {
      await AppScope.read(context).api.post('properties/${widget.id}/visits', {'preferred_at': when.toUtc().toIso8601String()});
      if (mounted) toast(context, 'Visit requested. You\'ll get the address once the owner confirms.');
    } catch (e) {
      if (mounted) showErr(context, e);
    }
  }

  Future<void> contact() async {
    if (!await _auth('Log in to unlock the owner contact.')) return;
    if (!mounted) return;
    await ContactUnlock.open(context, widget.id);
  }

  Future<void> report() async {
    if (!await _auth('Log in to report a listing.')) return;
    if (!mounted) return;
    String reason = 'fake';
    final details = TextEditingController();
    final ok = await showDialog<bool>(context: context, builder: (c) => StatefulBuilder(builder: (c, set) => AlertDialog(
      title: const Text('Report listing'),
      content: SingleChildScrollView(child: Column(mainAxisSize: MainAxisSize.min, children: [
        RadioGroup<String>(
          groupValue: reason,
          onChanged: (v) => set(() => reason = v!),
          child: Column(children: [
            for (final r in const [('fake', 'Fake or misleading'), ('already_rented', 'Already rented'), ('wrong_info', 'Wrong price or details'), ('fraud', 'Asked for advance / fraud'), ('other', 'Something else')])
              RadioListTile<String>(dense: true, contentPadding: EdgeInsets.zero, value: r.$1, title: Text(r.$2)),
          ]),
        ),
        TextField(controller: details, decoration: const InputDecoration(hintText: 'Details (required for "something else")')),
      ])),
      actions: [TextButton(onPressed: () => Navigator.pop(c), child: const Text('Cancel')), FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Report'))],
    )));
    if (ok != true || !mounted) return;
    try {
      await AppScope.read(context).api.post('reports', {'type': 'property', 'id': widget.id, 'reason': reason, if (details.text.isNotEmpty) 'details': details.text});
      if (mounted) toast(context, 'Thanks — our team will review it.');
    } catch (e) {
      if (mounted) showErr(context, e);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (error != null) return Scaffold(appBar: AppBar(), body: EmptyState(icon: Icons.home_outlined, title: 'Listing not available', text: error));
    if (this.p == null) return Scaffold(appBar: AppBar(), body: const Center(child: CircularProgressIndicator()));
    final p = this.p!;
    final fact = <(String, String)>[
      ('Type', p.categoryName),
      if (p.bedrooms != null) ('Bedrooms', '${p.bedrooms}'),
      if (p.bathrooms != null) ('Bathrooms', '${p.bathrooms}'),
      if (p.furnishing != null) ('Furnishing', furnishingLabel[p.furnishing] ?? p.furnishing!),
      if (p.floor != null) ('Floor', '${p.floor == 0 ? 'Ground' : p.floor}${p.totalFloors != null ? ' of ${p.totalFloors}' : ''}'),
      if (p.areaSqft != null) ('Area', '${p.areaSqft} sq ft'),
      ('For', genderLabel[p.genderPref] ?? p.genderPref),
      ('Tenants', tenantLabel[p.tenantPref] ?? p.tenantPref),
      ('Available', p.availableFrom == null ? 'Now' : dateIN(p.availableFrom)),
      ('Food', p.foodAvailable ? 'Available' : 'Not included'),
      ('Power backup', p.powerBackup ? 'Yes' : 'No'),
    ];
    return Scaffold(
      body: CustomScrollView(slivers: [
        SliverAppBar(
          pinned: true, expandedHeight: 280,
          actions: [
            IconButton(onPressed: toggleSave, icon: Icon(saved ? Icons.favorite : Icons.favorite_border, color: saved ? Colors.red : null), tooltip: saved ? 'Saved' : 'Save'),
            IconButton(onPressed: () { Clipboard.setData(ClipboardData(text: '${AppConfig.siteUrl}${p.urlPath}')); toast(context, 'Link copied'); }, icon: const Icon(Icons.link), tooltip: 'Copy link'),
            PopupMenuButton(itemBuilder: (_) => [PopupMenuItem(onTap: report, child: const Text('Report listing'))]),
          ],
          flexibleSpace: FlexibleSpaceBar(
            background: p.images.isEmpty ? const NetImage(null) : Stack(fit: StackFit.expand, children: [
              PageView.builder(itemCount: p.images.length, onPageChanged: (i) => setState(() => photo = i), itemBuilder: (_, i) => NetImage(p.images[i].large ?? p.images[i].medium)),
              Positioned(right: 12, bottom: 12, child: Pill('${photo + 1} / ${p.images.length}', color: Colors.black54, textColor: Colors.white)),
              if (p.images[photo].label != null) Positioned(left: 12, bottom: 12, child: Pill(p.images[photo].label!, color: Colors.black54, textColor: Colors.white)),
            ]),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              if (!p.isPublic) Container(margin: const EdgeInsets.only(bottom: 12), padding: const EdgeInsets.all(10), color: const Color(0xFFFEF3C7), child: const Text('Preview — not public right now.')),
              Wrap(spacing: 6, children: [if (p.featured) const Pill('Featured', color: Brand.amber), if (p.premium) const Pill('Premium', color: Colors.black87, textColor: Colors.white), Pill(p.categoryName)]),
              const SizedBox(height: 8),
              Text(p.title, style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
              const SizedBox(height: 4),
              Text('${p.locality}, ${p.city} · exact address shared after visit confirmation', style: const TextStyle(color: Brand.muted)),
              const SizedBox(height: 16),
              Card(child: Padding(padding: const EdgeInsets.symmetric(vertical: 12), child: Row(children: [
                _price(p.isPg ? 'Rent from' : 'Rent', inr(p.rent), p.isPg ? 'per bed' : 'per month'),
                _price('Advance', p.advanceMonths > 0 ? '${p.advanceMonths} mo' : 'None', p.advanceMonths > 0 ? inr(p.rent * p.advanceMonths) : ''),
                _price('Deposit', p.deposit > 0 ? inr(p.deposit) : 'None', p.deposit > 0 ? 'refundable' : ''),
                _price('Maintenance', p.maintenance > 0 ? inr(p.maintenance) : 'Included', ''),
              ]))),
              if (p.advanceMonths > 0 || p.deposit > 0)
                Padding(padding: const EdgeInsets.only(top: 6), child: Text(
                  'To move in: ${inr(p.rent * p.advanceMonths + p.deposit)} (${[if (p.advanceMonths > 0) '${p.advanceMonths} month${p.advanceMonths == 1 ? '' : 's'} advance ${inr(p.rent * p.advanceMonths)}', if (p.deposit > 0) 'deposit ${inr(p.deposit)}'].join(' + ')})',
                  style: const TextStyle(fontWeight: FontWeight.w600))),
              if (p.rooms.isNotEmpty) ...[
                _h('Rooms & beds'),
                for (final r in p.rooms)
                  Card(margin: const EdgeInsets.only(bottom: 8), child: ListTile(
                    title: Text(r.label, style: const TextStyle(fontWeight: FontWeight.w600)),
                    subtitle: Text('${r.sharing == 1 ? 'Single' : '${r.sharing} sharing'} · ${inr(r.rentPerBed)}/bed${r.foodCharges > 0 ? ' + ${inr(r.foodCharges)} food' : ''}${r.ac ? ' · AC' : ''}'),
                    trailing: r.availableBeds > 0 ? Text('${r.availableBeds} free', style: const TextStyle(color: Brand.teal, fontWeight: FontWeight.bold)) : const Text('Full', style: TextStyle(color: Colors.red, fontWeight: FontWeight.bold)),
                  )),
              ],
              _h('Details'),
              Wrap(runSpacing: 12, children: [for (final f in fact) SizedBox(width: (MediaQuery.of(context).size.width - 32) / 2, child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(f.$1, style: const TextStyle(color: Brand.muted, fontSize: 12)), Text(f.$2, style: const TextStyle(fontWeight: FontWeight.w600))]))]),
              if (p.description != null) ...[_h('About this place'), Text(p.description!)],
              if (p.furnishingItems.isNotEmpty || p.furnishingOther != null) ...[
                _h('Furnishing details'),
                Wrap(spacing: 6, runSpacing: 6, children: p.furnishingItems.map((f) => Pill('✓ ${f.label}')).toList()),
                if (p.furnishingOther != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text('Also included: ${p.furnishingOther}')),
              ],
              if (p.amenities.isNotEmpty) ...[_h('Amenities'), Wrap(spacing: 6, runSpacing: 6, children: p.amenities.map((a) => Pill('✓ $a')).toList())],
              if (p.rules != null) ...[_h('House rules'), Text(p.rules!)],
              _h('Owner'),
              Card(child: ListTile(
                leading: CircleAvatar(backgroundColor: Brand.tealLight, child: Text(p.ownerName.characters.first, style: const TextStyle(color: Brand.teal, fontWeight: FontWeight.bold))),
                title: Text(p.ownerName),
                subtitle: Text(p.ownerVerified ? 'Verified owner · ${p.verificationNote}' : (p.ownerType == 'agent' ? 'Agent' : 'Owner')),
                isThreeLine: p.ownerVerified,
              )),
              if (p.similar.isNotEmpty) ...[
                _h('Similar places'),
                for (final s in p.similar.take(3)) Padding(padding: const EdgeInsets.only(bottom: 12), child: PropertyTile(s, onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => ListingScreen(id: s.id))))),
              ],
              const SizedBox(height: 80),
            ]),
          ),
        ),
      ]),
      bottomNavigationBar: p.isOwn ? null : SafeArea(
        child: Container(
          padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
          decoration: const BoxDecoration(color: Colors.white, border: Border(top: BorderSide(color: Brand.line))),
          child: Row(children: [
            Expanded(child: FilledButton.icon(onPressed: enquire, icon: const Icon(Icons.chat_bubble_outline), label: const Text('Chat'))),
            const SizedBox(width: 8),
            Expanded(child: OutlinedButton.icon(onPressed: requestVisit, icon: const Icon(Icons.event_outlined), label: const Text('Visit'))),
            const SizedBox(width: 8),
            Expanded(child: OutlinedButton.icon(onPressed: contact, icon: const Icon(Icons.lock_open_outlined), label: const Text('Contact'))),
          ]),
        ),
      ),
    );
  }

  Widget _h(String t) => Padding(padding: const EdgeInsets.only(top: 20, bottom: 8), child: Text(t, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.bold)));
  Widget _price(String label, String value, String sub) => Expanded(child: Column(children: [
        Text(label, style: const TextStyle(color: Brand.muted, fontSize: 12)),
        FittedBox(fit: BoxFit.scaleDown, child: Text(value, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800))),
        if (sub.isNotEmpty) Text(sub, style: const TextStyle(color: Brand.muted, fontSize: 11)),
      ]));
}
