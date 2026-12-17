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
    if (!await _auth(context.t('Log in to save listings.', 'लिस्टिंग सेव करने के लिए लॉग इन करें।'))) return;
    if (!mounted) return;
    try {
      final api = AppScope.read(context).api;
      saved ? await api.delete('favourites/${widget.id}') : await api.put('favourites/${widget.id}');
      setState(() => saved = !saved);
      if (mounted) toast(context, saved ? context.t('Saved', 'सेव हो गया') : context.t('Removed from saved', 'सेव से हटाया गया'));
    } catch (e) {
      if (mounted) showErr(context, e);
    }
  }

  Future<void> enquire() async {
    if (!await _auth(context.t('Log in to chat with the owner.', 'मालिक से चैट करने के लिए लॉग इन करें।'))) return;
    if (!mounted || !await ContactUnlock.ensureTenant(context) || !mounted) return;
    final ctrl = TextEditingController(text: context.t('Hi, is this still available? I\'d like to know more.', 'नमस्ते, क्या यह अभी उपलब्ध है? मुझे और जानकारी चाहिए।'));
    final msg = await showDialog<String>(context: context, builder: (c) => AlertDialog(
      title: Text(context.t('Message the owner', 'मालिक को संदेश भेजें')),
      content: Column(mainAxisSize: MainAxisSize.min, children: [
        TextField(controller: ctrl, maxLines: 4, maxLength: 1000),
        Text(context.t('Your phone number is not shared. Never pay before visiting.', 'आपका फ़ोन नंबर साझा नहीं होता। जगह देखे बिना कभी पैसे न दें।'), style: TextStyle(fontSize: 12, color: Brand.muted)),
      ]),
      actions: [TextButton(onPressed: () => Navigator.pop(c), child: Text(context.t('Cancel', 'रद्द करें'))), FilledButton(onPressed: () => Navigator.pop(c, ctrl.text.trim()), child: Text(context.t('Send', 'भेजें')))],
    ));
    if (msg == null || msg.length < 5 || !mounted) return;
    try {
      final r = await AppScope.read(context).api.post('properties/${widget.id}/enquiries', {'message': msg});
      final convId = r['data']['conversation_id'];
      if (!mounted) return;
      toast(context, context.t('Message sent', 'संदेश भेज दिया'));
      if (convId != null) Navigator.push(context, MaterialPageRoute(builder: (_) => ChatScreen(conversationId: convId as int, title: p!.ownerName)));
    } catch (e) {
      if (mounted) showErr(context, e);
    }
  }

  Future<void> requestVisit() async {
    if (!await _auth(context.t('Log in to request a visit.', 'विज़िट का अनुरोध करने के लिए लॉग इन करें।'))) return;
    if (!mounted || !await ContactUnlock.ensureTenant(context) || !mounted) return;
    final now = DateTime.now();
    final day = await showDatePicker(context: context, firstDate: now, lastDate: now.add(const Duration(days: 59)), initialDate: now.add(const Duration(days: 1)), helpText: context.t('Visit date', 'विज़िट की तारीख़'));
    if (day == null || !mounted) return;
    final time = await showTimePicker(context: context, initialTime: const TimeOfDay(hour: 11, minute: 0), helpText: context.t('Between 7 AM and 9 PM', 'सुबह 7 से रात 9 बजे के बीच'));
    if (time == null || !mounted) return;
    final when = DateTime(day.year, day.month, day.day, time.hour, time.minute);
    try {
      await AppScope.read(context).api.post('properties/${widget.id}/visits', {'preferred_at': when.toUtc().toIso8601String()});
      if (mounted) toast(context, context.t('Visit requested. You\'ll get the address once the owner confirms.', 'विज़िट का अनुरोध भेजा। मालिक के पक्का करते ही पता मिल जाएगा।'));
    } catch (e) {
      if (mounted) showErr(context, e);
    }
  }

  Future<void> contact() async {
    if (!await _auth(context.t('Log in to unlock the owner contact.', 'मालिक का संपर्क देखने के लिए लॉग इन करें।'))) return;
    if (!mounted) return;
    await ContactUnlock.open(context, widget.id);
  }

  Future<void> report() async {
    if (!await _auth(context.t('Log in to report a listing.', 'लिस्टिंग की शिकायत करने के लिए लॉग इन करें।'))) return;
    if (!mounted) return;
    String reason = 'fake';
    final details = TextEditingController();
    final ok = await showDialog<bool>(context: context, builder: (c) => StatefulBuilder(builder: (c, set) => AlertDialog(
      title: Text(context.t('Report listing', 'लिस्टिंग की शिकायत करें')),
      content: SingleChildScrollView(child: Column(mainAxisSize: MainAxisSize.min, children: [
        RadioGroup<String>(
          groupValue: reason,
          onChanged: (v) => set(() => reason = v!),
          child: Column(children: [
            for (final r in [('fake', context.t('Fake or misleading', 'नकली या भ्रामक')), ('already_rented', context.t('Already rented', 'पहले से किराये पर चली गई')), ('wrong_info', context.t('Wrong price or details', 'ग़लत किराया या जानकारी')), ('fraud', context.t('Asked for advance / fraud', 'एडवांस माँगा / धोखा')), ('other', context.t('Something else', 'कुछ और'))])
              RadioListTile<String>(dense: true, contentPadding: EdgeInsets.zero, value: r.$1, title: Text(r.$2)),
          ]),
        ),
        TextField(controller: details, decoration: InputDecoration(hintText: context.t('Details (required for "something else")', 'विवरण ("कुछ और" के लिए ज़रूरी)'))),
      ])),
      actions: [TextButton(onPressed: () => Navigator.pop(c), child: Text(context.t('Cancel', 'रद्द करें'))), FilledButton(onPressed: () => Navigator.pop(c, true), child: Text(context.t('Report', 'शिकायत करें')))],
    )));
    if (ok != true || !mounted) return;
    try {
      await AppScope.read(context).api.post('reports', {'type': 'property', 'id': widget.id, 'reason': reason, if (details.text.isNotEmpty) 'details': details.text});
      if (mounted) toast(context, context.t('Thanks — our team will review it.', 'धन्यवाद — हमारी टीम इसे जाँचेगी।'));
    } catch (e) {
      if (mounted) showErr(context, e);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (error != null) return Scaffold(appBar: AppBar(), body: EmptyState(icon: Icons.home_outlined, title: context.t('Listing not available', 'लिस्टिंग उपलब्ध नहीं'), text: error));
    if (this.p == null) return Scaffold(appBar: AppBar(), body: const Center(child: CircularProgressIndicator()));
    final p = this.p!;
    final hi = context.hi;
    final fact = <(String, String)>[
      (context.t('Type', 'प्रकार'), context.nm(p.categoryName, p.categoryNameHi)),
      if (p.bedrooms != null) (context.t('Bedrooms', 'बेडरूम'), '${p.bedrooms}'),
      if (p.bathrooms != null) (context.t('Bathrooms', 'बाथरूम'), '${p.bathrooms}'),
      if (p.furnishing != null) (context.t('Furnishing', 'फ़र्निशिंग'), furnishingText(p.furnishing, hi)),
      if (p.floor != null) (context.t('Floor', 'मंज़िल'), hi
          ? '${p.floor == 0 ? 'भूतल' : p.floor}${p.totalFloors != null ? ' (कुल ${p.totalFloors})' : ''}'
          : '${p.floor == 0 ? 'Ground' : p.floor}${p.totalFloors != null ? ' of ${p.totalFloors}' : ''}'),
      if (p.areaSqft != null) (context.t('Area', 'क्षेत्रफल'), context.t('${p.areaSqft} sq ft', '${p.areaSqft} वर्ग फ़ुट')),
      (context.t('For', 'किसके लिए'), genderText(p.genderPref, hi)),
      (context.t('Tenants', 'किरायेदार'), tenantText(p.tenantPref, hi)),
      (context.t('Available', 'कब से उपलब्ध'), p.availableFrom == null ? context.t('Now', 'अभी') : dateIN(p.availableFrom, hi: hi)),
      (context.t('Food', 'खाना'), p.foodAvailable ? context.t('Available', 'उपलब्ध') : context.t('Not included', 'शामिल नहीं')),
      (context.t('Power backup', 'पावर बैकअप'), p.powerBackup ? context.t('Yes', 'हाँ') : context.t('No', 'नहीं')),
    ];
    return Scaffold(
      body: CustomScrollView(slivers: [
        SliverAppBar(
          pinned: true, expandedHeight: 280,
          actions: [
            IconButton(onPressed: toggleSave, icon: Icon(saved ? Icons.favorite : Icons.favorite_border, color: saved ? Colors.red : null), tooltip: saved ? context.t('Saved', 'सेव हो गया') : context.t('Save', 'सेव करें')),
            IconButton(onPressed: () { Clipboard.setData(ClipboardData(text: '${AppConfig.siteUrl}${p.urlPath}')); toast(context, context.t('Link copied', 'लिंक कॉपी हो गया')); }, icon: const Icon(Icons.link), tooltip: context.t('Copy link', 'लिंक कॉपी करें')),
            PopupMenuButton(itemBuilder: (_) => [PopupMenuItem(onTap: report, child: Text(context.t('Report listing', 'लिस्टिंग की शिकायत करें')))]),
          ],
          flexibleSpace: FlexibleSpaceBar(
            background: p.images.isEmpty ? const NetImage(null) : Stack(fit: StackFit.expand, children: [
              PageView.builder(itemCount: p.images.length, onPageChanged: (i) => setState(() => photo = i), itemBuilder: (_, i) => NetImage(p.images[i].large ?? p.images[i].medium)),
              Positioned(right: 12, bottom: 12, child: Pill('${photo + 1} / ${p.images.length}', color: Colors.black54, textColor: Colors.white)),
              if (p.images[photo].label != null) Positioned(left: 12, bottom: 12, child: Pill(context.nm(p.images[photo].label!, p.images[photo].labelHi), color: Colors.black54, textColor: Colors.white)),
            ]),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              if (!p.isPublic) Container(margin: const EdgeInsets.only(bottom: 12), padding: const EdgeInsets.all(10), color: const Color(0xFFFEF3C7), child: Text(context.t('Preview — not public right now.', 'प्रीव्यू — अभी सार्वजनिक नहीं।'))),
              Wrap(spacing: 6, children: [if (p.featured) Pill(context.t('Featured', 'फ़ीचर्ड'), color: Brand.amber), if (p.premium) Pill(context.t('Premium', 'प्रीमियम'), color: Colors.black87, textColor: Colors.white), Pill(context.nm(p.categoryName, p.categoryNameHi))]),
              const SizedBox(height: 8),
              Text(p.title, style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
              const SizedBox(height: 4),
              Text(context.t('${p.locality}, ${p.city} · exact address shared after visit confirmation', '${context.nm(p.locality, p.localityHi)}, ${context.nm(p.city, p.cityHi)} · पूरा पता विज़िट पक्की होने के बाद मिलेगा'), style: const TextStyle(color: Brand.muted)),
              const SizedBox(height: 16),
              if (p.forSale)
                Card(child: Padding(padding: const EdgeInsets.symmetric(vertical: 12), child: Row(children: [
                  _price(context.t('Price', 'कीमत'), inrShort(p.rent, hi: hi), inr(p.rent)),
                  if (p.areaSqft != null && p.areaSqft! > 0)
                    _price(context.t('Per sq ft', 'प्रति वर्ग फ़ुट'), inr((p.rent / p.areaSqft!).round()), context.t('${p.areaSqft} sq ft', '${p.areaSqft} वर्ग फ़ुट')),
                  _price(context.t('For', 'किसलिए'), context.t('Sale', 'बिक्री'), ''),
                ])))
              else ...[
              Card(child: Padding(padding: const EdgeInsets.symmetric(vertical: 12), child: Row(children: [
                _price(p.isPg ? context.t('Rent from', 'किराया शुरुआत') : context.t('Rent', 'किराया'), inr(p.rent), p.isPg ? context.t('per bed', 'प्रति बेड') : context.t('per month', 'प्रति माह')),
                _price(context.t('Advance', 'एडवांस'), p.advanceMonths > 0 ? context.t('${p.advanceMonths} mo', '${p.advanceMonths} माह') : context.t('None', 'नहीं'), p.advanceMonths > 0 ? inr(p.rent * p.advanceMonths) : ''),
                _price(context.t('Deposit', 'डिपॉज़िट'), p.deposit > 0 ? inr(p.deposit) : context.t('None', 'नहीं'), p.deposit > 0 ? context.t('refundable', 'वापसी योग्य') : ''),
                _price(context.t('Maintenance', 'मेंटेनेंस'), p.maintenance > 0 ? inr(p.maintenance) : context.t('Included', 'शामिल'), ''),
              ]))),
              if (p.advanceMonths > 0 || p.deposit > 0)
                Padding(padding: const EdgeInsets.only(top: 6), child: Text(
                  hi
                      ? 'शिफ़्ट होते समय: ${inr(p.rent * p.advanceMonths + p.deposit)} (${[if (p.advanceMonths > 0) '${p.advanceMonths} माह एडवांस ${inr(p.rent * p.advanceMonths)}', if (p.deposit > 0) 'डिपॉज़िट ${inr(p.deposit)}'].join(' + ')})'
                      : 'To move in: ${inr(p.rent * p.advanceMonths + p.deposit)} (${[if (p.advanceMonths > 0) '${p.advanceMonths} month${p.advanceMonths == 1 ? '' : 's'} advance ${inr(p.rent * p.advanceMonths)}', if (p.deposit > 0) 'deposit ${inr(p.deposit)}'].join(' + ')})',
                  style: const TextStyle(fontWeight: FontWeight.w600))),
              ],
              if (p.rooms.isNotEmpty) ...[
                _h(context.t('Rooms & beds', 'कमरे और बेड')),
                for (final r in p.rooms)
                  Card(margin: const EdgeInsets.only(bottom: 8), child: ListTile(
                    title: Text(r.label, style: const TextStyle(fontWeight: FontWeight.w600)),
                    subtitle: Text(hi
                        ? '${r.sharing == 1 ? 'सिंगल' : '${r.sharing} शेयरिंग'} · ${inr(r.rentPerBed)}/बेड${r.foodCharges > 0 ? ' + ${inr(r.foodCharges)} खाना' : ''}${r.ac ? ' · AC' : ''}'
                        : '${r.sharing == 1 ? 'Single' : '${r.sharing} sharing'} · ${inr(r.rentPerBed)}/bed${r.foodCharges > 0 ? ' + ${inr(r.foodCharges)} food' : ''}${r.ac ? ' · AC' : ''}'),
                    trailing: r.availableBeds > 0 ? Text(context.t('${r.availableBeds} free', '${r.availableBeds} खाली'), style: const TextStyle(color: Brand.teal, fontWeight: FontWeight.bold)) : Text(context.t('Full', 'भरा हुआ'), style: const TextStyle(color: Colors.red, fontWeight: FontWeight.bold)),
                  )),
              ],
              _h(context.t('Details', 'विवरण')),
              Wrap(runSpacing: 12, children: [for (final f in fact) SizedBox(width: (MediaQuery.of(context).size.width - 32) / 2, child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(f.$1, style: const TextStyle(color: Brand.muted, fontSize: 12)), Text(f.$2, style: const TextStyle(fontWeight: FontWeight.w600))]))]),
              if (p.description != null) ...[_h(context.t('About this place', 'इस जगह के बारे में')), Text(p.description!)],
              if (p.furnishingItems.isNotEmpty || p.furnishingOther != null) ...[
                _h(context.t('Furnishing details', 'फ़र्नीचर का विवरण')),
                Wrap(spacing: 6, runSpacing: 6, children: p.furnishingItems.map((f) => Pill('✓ ${f.labelIn(hi)}')).toList()),
                if (p.furnishingOther != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text(context.t('Also included: ${p.furnishingOther}', 'यह भी शामिल: ${p.furnishingOther}'))),
              ],
              if (p.amenities.isNotEmpty) ...[_h(context.t('Amenities', 'सुविधाएँ')), Wrap(spacing: 6, runSpacing: 6, children: (hi ? p.amenitiesHi : p.amenities).map((a) => Pill('✓ $a')).toList())],
              if (p.rules != null) ...[_h(context.t('House rules', 'घर के नियम')), Text(p.rules!)],
              _h(context.t('Owner', 'मालिक')),
              Card(child: ListTile(
                leading: CircleAvatar(backgroundColor: Brand.tealLight, child: Text(p.ownerName.characters.first, style: const TextStyle(color: Brand.teal, fontWeight: FontWeight.bold))),
                title: Text(p.ownerName),
                subtitle: Text(p.ownerVerified ? context.t('Verified owner · ${p.verificationNote}', 'सत्यापित मालिक · ${p.verificationNote}') : (p.ownerType == 'agent' ? context.t('Agent', 'एजेंट') : context.t('Owner', 'मालिक'))),
                isThreeLine: p.ownerVerified,
              )),
              if (p.similar.isNotEmpty) ...[
                _h(context.t('Similar places', 'मिलती-जुलती जगहें')),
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
            Expanded(child: FilledButton.icon(onPressed: enquire, icon: const Icon(Icons.chat_bubble_outline), label: Text(context.t('Chat', 'चैट')))),
            const SizedBox(width: 8),
            Expanded(child: OutlinedButton.icon(onPressed: requestVisit, icon: const Icon(Icons.event_outlined), label: Text(context.t('Visit', 'विज़िट')))),
            const SizedBox(width: 8),
            Expanded(child: OutlinedButton.icon(onPressed: contact, icon: const Icon(Icons.lock_open_outlined), label: Text(context.t('Contact', 'संपर्क')))),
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
