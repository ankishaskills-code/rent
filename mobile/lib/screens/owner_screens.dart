import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../core/api.dart';
import '../core/config.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import 'listing_screen.dart';

class OwnerListingsScreen extends StatefulWidget {
  const OwnerListingsScreen({super.key, this.embedded = false});
  final bool embedded;
  @override
  State<OwnerListingsScreen> createState() => _OwnerListingsScreenState();
}

class _OwnerListingsScreenState extends State<OwnerListingsScreen> {
  List<Map<String, dynamic>>? rows;
  Map<String, dynamic> meta = {};

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  Future<void> load() async {
    try {
      final r = await AppScope.read(context).api.get('owner/properties');
      setState(() { rows = (r['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList(); meta = Map<String, dynamic>.from(r['meta']); });
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    }
  }

  Future<void> act(String id, String action) async {
    final api = AppScope.read(context).api;
    try {
      action == 'delete' ? await api.delete('owner/properties/$id') : await api.post('owner/properties/$id/$action');
      if (mounted) toast(context, action == 'submit' ? context.t('Submitted for review', 'जाँच के लिए भेज दिया') : context.t('Done', 'हो गया'));
      load();
    } on ApiException catch (e) {
      if (mounted) toast(context, e.status == 402 && e.message.toLowerCase().contains('upgrade') ? context.t('${e.message} Upgrade on the website: Owner → Premium plans.', '${e.message} वेबसाइट पर अपग्रेड करें: मालिक → प्रीमियम प्लान।') : e.message, error: true);
    }
  }

  Future<void> openEditor([String? id]) async {
    await Navigator.push(context, MaterialPageRoute(builder: (_) => PostPropertyScreen(id: id)));
    load();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.t('My listings', 'मेरी लिस्टिंग')), automaticallyImplyLeading: !widget.embedded),
      floatingActionButton: FloatingActionButton.extended(onPressed: () => openEditor(), icon: const Icon(Icons.add), label: Text(context.t('Add listing', 'लिस्टिंग जोड़ें')), backgroundColor: Brand.amber, foregroundColor: Brand.ink),
      body: RefreshIndicator(
        onRefresh: load,
        child: rows == null
            ? const Center(child: CircularProgressIndicator())
            : ListView(padding: const EdgeInsets.fromLTRB(12, 12, 12, 96), children: [
                if (AppScope.of(context).me?.profileHidden == true)
                  Card(
                    color: Colors.orange.shade50,
                    child: ListTile(
                      leading: Icon(Icons.visibility_off_outlined, color: Colors.orange.shade800),
                      title: Text(context.t('Your profile is hidden', 'आपकी प्रोफ़ाइल छिपी हुई है'), style: const TextStyle(fontWeight: FontWeight.bold)),
                      subtitle: Text(context.t('No one can see these listings. Turn off “Hide my profile” in Settings & privacy to show them again.', 'ये लिस्टिंग किसी को नहीं दिख रहीं। फिर से दिखाने के लिए सेटिंग्स और प्राइवेसी में “मेरी प्रोफ़ाइल छिपाएँ” बंद करें।')),
                    ),
                  ),
                Text('${meta['active_listings_used']} of ${meta['active_listings_limit'] ?? '∞'} live listings used (${meta['plan']} plan)', style: const TextStyle(color: Brand.muted)),
                const SizedBox(height: 8),
                if (rows!.isEmpty) EmptyState(icon: Icons.apartment, title: context.t('No listings yet', 'अभी कोई लिस्टिंग नहीं'), text: context.t('Tap “Add listing” to post your first property.', 'अपनी पहली प्रॉपर्टी पोस्ट करने के लिए “लिस्टिंग जोड़ें” दबाएँ।')),
                for (final p in rows!) _tile(p),
              ]),
      ),
    );
  }

  Widget _tile(Map<String, dynamic> p) {
    final status = p['status'] as String;
    final media = (p['media'] as List).cast<Map>();
    final thumb = media.where((m) => m['urls'] != null).map((m) => (m['urls'] as Map)['thumb'] as String?).firstOrNull;
    final isPg = const ['pg', 'hostel', 'coliving'].contains((p['category'] as Map)['group']);
    final actions = <(String, String)>[
      if (status != 'pending' && status != 'suspended') ('edit', context.t('Edit', 'बदलें')),
      if (isPg) ('rooms', context.t('Rooms & beds', 'कमरे और बेड')),
      if (status == 'draft' || status == 'rejected') ('submit', context.t('Submit for review', 'जाँच के लिए भेजें')),
      if (status == 'active') ('pause', context.t('Pause', 'रोकें')),
      if (status == 'paused') ('resume', context.t('Resume', 'फिर चालू करें')),
      if (status == 'active' || status == 'paused') ('rented', context.t('Mark as rented', 'किराये पर गई')),
      if (status == 'expired' || status == 'rented') ('renew', context.t('Renew', 'नवीनीकरण करें')),
      if (status == 'active') ('view', context.t('View listing', 'लिस्टिंग देखें')),
      ('delete', context.t('Delete', 'हटाएँ')),
    ];
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(10),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            ClipRRect(borderRadius: BorderRadius.circular(8), child: SizedBox(width: 84, height: 64, child: NetImage(thumb))),
            const SizedBox(width: 10),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              StatusChip(status),
              Text('${p['title']}', maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w600)),
              Text('${context.nm('${(p['locality'] as Map)['name']}', (p['locality'] as Map)['name_hi'] as String?)} · ${inr(p['rent'] as int?)}${isPg && p['beds_total'] != null ? context.t(' · ${p['beds_available']}/${p['beds_total']} beds free', ' · ${p['beds_available']}/${p['beds_total']} बेड खाली') : ''}', style: const TextStyle(color: Brand.muted, fontSize: 12)),
              Text(context.t('${(p['stats'] as Map)['views']} views · ${(p['stats'] as Map)['enquiries']} enquiries', '${(p['stats'] as Map)['views']} बार देखा · ${(p['stats'] as Map)['enquiries']} पूछताछ'), style: const TextStyle(color: Brand.muted, fontSize: 12)),
            ])),
            PopupMenuButton<String>(
              onSelected: (a) async {
                if (a == 'edit') return openEditor(p['id'] as String);
                if (a == 'view') { Navigator.push(context, MaterialPageRoute(builder: (_) => ListingScreen(id: p['id'] as String))); return; }
                if (a == 'rooms') { await Navigator.push(context, MaterialPageRoute(builder: (_) => RoomsScreen(id: p['id'] as String, title: p['title'] as String))); load(); return; }
                if (a == 'delete' && await showDialog<bool>(context: context, builder: (c) => AlertDialog(title: Text(context.t('Delete listing?', 'लिस्टिंग हटाएँ?')), actions: [TextButton(onPressed: () => Navigator.pop(c), child: Text(context.t('No', 'नहीं'))), FilledButton(onPressed: () => Navigator.pop(c, true), child: Text(context.t('Delete', 'हटाएँ')))])) != true) return;
                act(p['id'] as String, a);
              },
              itemBuilder: (_) => [for (final a in actions) PopupMenuItem(value: a.$1, child: Text(a.$2, style: a.$1 == 'delete' ? const TextStyle(color: Colors.red) : null))],
            ),
          ]),
          if (status == 'rejected' && p['rejection_reason'] != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text(context.t('Rejected: ${p['rejection_reason']}', 'अस्वीकार: ${p['rejection_reason']}'), style: TextStyle(color: Colors.red.shade700))),
          if (status == 'pending') Padding(padding: EdgeInsets.only(top: 8), child: Text(context.t('Under review — usually within a few hours.', 'जाँच चल रही है — आमतौर पर कुछ घंटों में।'), style: TextStyle(color: Brand.muted, fontSize: 12))),
        ]),
      ),
    );
  }
}

/// 4-step post/edit flow: basics → details & rent → description & amenities → photos & submit.
class PostPropertyScreen extends StatefulWidget {
  const PostPropertyScreen({super.key, this.id});
  final String? id;
  @override
  State<PostPropertyScreen> createState() => _PostPropertyScreenState();
}

class _PostPropertyScreenState extends State<PostPropertyScreen> {
  int step = 0;
  String? id;
  Map<String, dynamic>? prop;
  List<Category> groups = [];
  List<Locality> localities = [];
  List<Amenity> amenities = [];
  List<FurnishingItemDef> furnishingDefs = [];
  List<PhotoLabelDef> photoLabels = [];
  bool busy = false;
  Map<String, List<String>> errors = {};

  // form
  String group = '';
  int categoryId = 0, localityId = 0;
  final title = TextEditingController(), rent = TextEditingController(), deposit = TextEditingController(), maintenance = TextEditingController(),
      bedrooms = TextEditingController(), bathrooms = TextEditingController(), floor = TextEditingController(), totalFloors = TextEditingController(),
      description = TextEditingController(), rules = TextEditingController(), address = TextEditingController(),
      furnOther = TextEditingController();
  String advance = '0';
  /// Property / Plot types only: 'sale' or 'rent'.
  String purpose = 'sale';
  final area = TextEditingController();
  String furnishing = '', gender = 'any', tenant = 'any', contact = 'chat';
  bool food = false, power = false;
  DateTime available = DateTime.now();
  final amenityIds = <int>{};
  final furnItems = <String, int>{}; // item key → count (semi / full furnished only)
  bool get furnished => furnishing == 'semi' || furnishing == 'full';

  /// For a furnished listing, furniture picked as an amenity moves into the furnishing checklist.
  void _absorbFurniture() {
    if (!furnished) return;
    for (final a in amenities.where((a) => a.furnishingKey != null && amenityIds.contains(a.id))) {
      furnItems[a.furnishingKey!] = (furnItems[a.furnishingKey!] ?? 0) < 1 ? 1 : furnItems[a.furnishingKey!]!;
      amenityIds.remove(a.id);
    }
  }

  List<Amenity> get _amenityChoices => furnished ? amenities.where((a) => a.furnishingKey == null).toList() : amenities;

  Category? get grp => groups.where((g) => g.slug == group).firstOrNull;
  Category? get sub => grp?.children.where((c) => c.id == categoryId).firstOrNull;
  bool hidden(String f) => (sub ?? grp)?.hidden.contains(f) ?? false;
  /// Property / Plot (dealer) types can be sold or rented; everything else is a rental.
  bool get saleGroup => (sub ?? grp)?.sale ?? false;
  bool get selling => saleGroup && purpose == 'sale';
  bool req(String f) => (sub ?? grp)?.required.contains(f) ?? false;

  @override
  void initState() {
    super.initState();
    id = widget.id;
    WidgetsBinding.instance.addPostFrameCallback((_) => init());
  }

  Future<void> init() async {
    final api = AppScope.read(context).api;
    final r = await Future.wait([api.get('categories'), api.get('cities/${AppConfig.defaultCity}/localities'), api.get('amenities'), api.get('config'), if (id != null) api.get('owner/properties/$id')]);
    setState(() {
      groups = Category.forOwners((r[0]['data'] as List).map((e) => Category.from(Map<String, dynamic>.from(e))).toList());
      localities = (r[1]['data'] as List).map((e) => Locality.from(Map<String, dynamic>.from(e))).toList();
      amenities = (r[2]['data'] as List).map((e) => Amenity.from(Map<String, dynamic>.from(e))).toList();
      furnishingDefs = ((r[3]['data'] as Map)['furnishing_items'] as List? ?? []).map((e) => FurnishingItemDef.from(Map<String, dynamic>.from(e))).toList();
      photoLabels = ((r[3]['data'] as Map)['photo_labels'] as List? ?? []).map((e) => PhotoLabelDef.from(Map<String, dynamic>.from(e))).toList();
      if (id != null) _fill(Map<String, dynamic>.from(r[4]['data']));
    });
  }

  void _fill(Map<String, dynamic> p) {
    prop = p;
    String rs(dynamic paise) => paise == null || paise == 0 ? '' : '${(paise as int) ~/ 100}';
    final g = (p['category'] as Map)['group'] as String;
    group = groups.any((x) => x.slug == g) ? g : (Category.homeGroups.contains(g) ? Category.homesGroup : g);
    categoryId = p['category_id'] as int;
    localityId = p['locality_id'] as int;
    if (!localities.any((l) => l.id == localityId)) localities.add(Locality.from({'id': localityId, 'name': (p['locality'] as Map)['name'], 'slug': (p['locality'] as Map)['slug']}));
    title.text = p['title'] ?? '';
    advance = '${p['advance_months'] ?? 0}';
    purpose = p['purpose'] as String? ?? 'rent';
    area.text = '${p['area_sqft'] ?? ''}';
    rent.text = rs(p['rent']); deposit.text = rs(p['deposit']); maintenance.text = rs(p['maintenance']);
    bedrooms.text = '${p['bedrooms'] ?? ''}'; bathrooms.text = '${p['bathrooms'] ?? ''}'; floor.text = '${p['floor'] ?? ''}'; totalFloors.text = '${p['total_floors'] ?? ''}';
    description.text = p['description'] ?? ''; rules.text = p['rules'] ?? ''; address.text = p['address'] ?? '';
    furnishing = p['furnishing'] ?? ''; gender = p['gender_pref'] ?? 'any'; tenant = p['tenant_pref'] ?? 'any'; contact = p['contact_pref'] ?? 'chat';
    food = p['food_available'] == true; power = p['power_backup'] == true;
    // An old date (listing created weeks ago) would block every save, so start from today.
    final from = DateTime.tryParse('${p['available_from']}');
    available = from != null && from.isAfter(DateTime.now()) ? from : DateTime.now();
    furnOther.text = p['furnishing_other'] ?? '';
    furnItems..clear()..addAll(((p['furnishing_items'] as Map?) ?? {}).map((k, v) => MapEntry('$k', int.tryParse('$v') ?? 1)));
    amenityIds..clear()..addAll((p['amenity_ids'] as List).cast<int>());
    _absorbFurniture();
  }

  int? _n(TextEditingController c) => c.text.trim().isEmpty ? null : int.tryParse(c.text.trim());
  int? _paise(TextEditingController c) => _n(c) == null ? null : _n(c)! * 100;

  Map<String, dynamic> _payload() => switch (step) {
        0 => {'category_id': categoryId, 'purpose': saleGroup ? purpose : 'rent', 'locality_id': localityId, 'title': title.text.trim()},
        1 => {
            'purpose': saleGroup ? purpose : 'rent', 'rent': _paise(rent), 'area_sqft': _n(area),
            if (!selling) ...{'deposit': _paise(deposit) ?? 0, 'advance_months': int.parse(advance), 'maintenance': _paise(maintenance) ?? 0,
              'available_from': available.toIso8601String().substring(0, 10)},
            if (!hidden('bedrooms')) 'bedrooms': _n(bedrooms), 'bathrooms': _n(bathrooms), 'furnishing': furnishing.isEmpty ? null : furnishing,
            'furnishing_items': furnished ? furnItems : <String, int>{},
            'furnishing_other': furnished && furnOther.text.trim().isNotEmpty ? furnOther.text.trim() : null,
            'floor': _n(floor), 'total_floors': _n(totalFloors), if (!saleGroup) 'gender_pref': gender, if (!hidden('tenant_pref')) 'tenant_pref': tenant,
            if (!hidden('food_available')) 'food_available': food, 'power_backup': power,
          },
        2 => {'description': description.text.trim(), 'rules': rules.text.trim().isEmpty ? null : rules.text.trim(), 'address': address.text.trim().isEmpty ? null : address.text.trim(), 'contact_pref': contact, 'amenity_ids': amenityIds.toList(), if (furnished) 'furnishing_items': furnItems},
        _ => {},
      };

  Future<void> next() async {
    setState(() { busy = true; errors = {}; });
    final api = AppScope.read(context).api;
    try {
      if (step <= 2) {
        final r = id == null ? await api.post('owner/properties', _payload()) : await api.patch('owner/properties/$id', _payload());
        prop = Map<String, dynamic>.from(r['data']);
        id = prop!['id'] as String;
      }
      setState(() => step++);
    } on ApiException catch (e) {
      setState(() => errors = e.errors);
      if (mounted) toast(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> addPhotos() async {
    // Made smaller on the phone first (long side 2000 px, 90% quality): looks the same, uploads much faster.
    final files = await ImagePicker().pickMultiImage(imageQuality: 90, maxWidth: 2000, maxHeight: 2000);
    if (files.isEmpty || !mounted) return;
    final api = AppScope.read(context).api;
    setState(() => busy = true);
    for (final f in files) {
      try {
        await api.upload('owner/properties/$id/media', field: 'file', bytes: await f.readAsBytes(), filename: f.name, fields: {'type': 'image'});
      } catch (e) {
        if (mounted) toast(context, '${f.name}: ${errText(e)}', error: true);
      }
    }
    await reload();
    setState(() => busy = false);
    // Photos are processed in the background; refresh shortly to show them.
    Future.delayed(const Duration(seconds: 3), reload);
  }

  Future<void> reload() async {
    final r = await AppScope.read(context).api.get('owner/properties/$id');
    if (mounted) setState(() => prop = Map<String, dynamic>.from(r['data']));
  }

  Future<void> submit() async {
    setState(() => busy = true);
    try {
      await AppScope.read(context).api.post('owner/properties/$id/submit');
      if (!mounted) return;
      toast(context, context.t('Submitted! Review usually takes a few hours.', 'भेज दिया! जाँच में आमतौर पर कुछ घंटे लगते हैं।'));
      Navigator.pop(context);
    } on ApiException catch (e) {
      if (mounted) toast(context, e.errors.isEmpty ? e.message : e.errors.values.expand((x) => x).join('\n'), error: true);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  String? err(String k) => errors[k]?.first;
  Widget num(String label, TextEditingController c, {String? k, String prefix = ''}) => TextField(controller: c, keyboardType: TextInputType.number,
      decoration: InputDecoration(labelText: '$label${k != null && req(k) ? ' *' : ''}', prefixText: prefix.isEmpty ? null : prefix, errorText: k == null ? null : err(k)));
  Widget choice(String label, String value, List<(String, String)> opts, void Function(String) on) => Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Padding(padding: const EdgeInsets.only(top: 12, bottom: 6), child: Text(label, style: const TextStyle(fontWeight: FontWeight.w600))),
        Wrap(spacing: 6, runSpacing: 6, children: [for (final o in opts) ChoiceChip(label: Text(o.$2), selected: value == o.$1, onSelected: (_) => setState(() => on(o.$1)))]),
      ]);

  @override
  Widget build(BuildContext context) {
    final steps = [context.t('Basics', 'बुनियादी'), context.t('Details', 'विवरण'), context.t('Description', 'जानकारी'), context.t('Photos', 'फ़ोटो')];
    return Scaffold(
      appBar: AppBar(title: Text(widget.id == null ? context.t('Add listing', 'लिस्टिंग जोड़ें') : context.t('Edit listing', 'लिस्टिंग बदलें')), bottom: PreferredSize(preferredSize: const Size.fromHeight(4), child: LinearProgressIndicator(value: (step + 1) / 4))),
      body: groups.isEmpty
          ? const Center(child: CircularProgressIndicator())
          : ListView(padding: const EdgeInsets.all(16), children: [
              Text(context.t('Step ${step + 1} of 4 · ${steps[step]}', 'चरण ${step + 1} / 4 · ${steps[step]}'), style: const TextStyle(color: Brand.muted)),
              if (prop?['status'] == 'pending') Padding(padding: EdgeInsets.only(top: 8), child: Text(context.t('This listing is under review and can\'t be edited right now.', 'इस लिस्टिंग की जाँच चल रही है, अभी बदलाव नहीं हो सकता।'), style: TextStyle(color: Colors.orange))),
              const SizedBox(height: 12),
              ...switch (step) { 0 => _basics(), 1 => _details(), 2 => _description(), _ => _photos() },
            ]),
      bottomNavigationBar: SafeArea(child: Padding(
        padding: const EdgeInsets.all(12),
        child: Row(children: [
          if (step > 0) Expanded(child: OutlinedButton(onPressed: busy ? null : () => setState(() => step--), child: Text(context.t('Back', 'पीछे')))),
          if (step > 0) const SizedBox(width: 8),
          Expanded(flex: 2, child: step < 3
              ? FilledButton(onPressed: busy || prop?['status'] == 'pending' || (step == 0 && (categoryId == 0 || localityId == 0 || title.text.trim().length < 10)) ? null : next, child: Text(busy ? context.t('Saving…', 'सेव हो रहा है…') : context.t('Save & continue', 'सेव करें और आगे बढ़ें')))
              : FilledButton(onPressed: busy || !const ['draft', 'rejected'].contains(prop?['status']) ? null : submit, child: Text(const ['draft', 'rejected'].contains(prop?['status']) ? context.t('Submit for review', 'जाँच के लिए भेजें') : context.t('Saved', 'सेव हो गया')))),
        ]),
      )),
    );
  }

  /// Which listing types fit each kind of account: PG owner → PG / hostel; dealer → property / plot;
  /// owner → home / flat / room (+ roommate).
  static const pgGroups = ['pg', 'hostel', 'coliving'];
  static String kindOf(String group) => pgGroups.contains(group) ? 'pg' : group == 'property' ? 'dealer' : 'owner';
  bool allTypes = false;

  /// The types that fit how this person signed up. "List another type" shows all.
  List<Category> get shownGroups {
    final roles = AppScope.read(context).me?.roles ?? const <String>[];
    final kinds = {if (roles.contains('pg_owner')) 'pg', if (roles.contains('agent')) 'dealer', if (roles.contains('owner')) 'owner'};
    if (allTypes || kinds.isEmpty || (group.isNotEmpty && !kinds.contains(kindOf(group)))) return groups;
    return groups.where((g) => kinds.contains(kindOf(g.slug))).toList();
  }

  List<Widget> _basics() => [
        Text(context.t('What are you listing?', 'आप क्या लिस्ट कर रहे हैं?'), style: TextStyle(fontWeight: FontWeight.w600)),
        const SizedBox(height: 6),
        Wrap(spacing: 6, runSpacing: 6, children: [for (final g in shownGroups) ChoiceChip(label: Text(context.nm(g.name, g.nameHi)), selected: group == g.slug, onSelected: (_) => setState(() { group = g.slug; categoryId = g.children.length == 1 ? g.children.first.id : 0; }))]),
        if (shownGroups.length < groups.length)
          Align(alignment: Alignment.centerLeft, child: TextButton(onPressed: () => setState(() => allTypes = true), child: Text(context.t('List another type', 'कोई और प्रकार लिस्ट करें')))),
        if ((grp?.children.length ?? 0) > 1) ...[
          const SizedBox(height: 12),
          Wrap(spacing: 6, runSpacing: 6, children: [for (final c in grp!.children) ChoiceChip(label: Text(context.nm(c.name, c.nameHi)), selected: categoryId == c.id, onSelected: (_) => setState(() => categoryId = c.id))]),
        ],
        if (saleGroup) ...[
          const SizedBox(height: 12),
          choice(context.t('Sell or give on rent?', 'बेचना है या किराये पर देना है?'), purpose,
              [('sale', context.t('For sale', 'बेचना है')), ('rent', context.t('For rent', 'किराये पर'))], (v) => purpose = v),
        ],
        const SizedBox(height: 16),
        TextField(controller: title, maxLength: 150, onChanged: (_) => setState(() {}), decoration: InputDecoration(labelText: context.t('Listing title', 'लिस्टिंग का शीर्षक'), hintText: group == 'property'
            ? context.t('e.g. 1000 sq ft residential plot near main road', 'जैसे: मेन रोड के पास 1000 वर्ग फ़ुट का आवासीय प्लॉट')
            : pgGroups.contains(group)
            ? context.t('e.g. Girls PG with homely food near Kashi Nagar', 'जैसे: काशी नगर के पास घर जैसे खाने वाला गर्ल्स पीजी')
            : context.t('e.g. 2 BHK family flat in Kashi Nagar', 'जैसे: काशी नगर में 2 BHK फ़ैमिली फ़्लैट'), errorText: err('title'))),
        DropdownButtonFormField<int>(
          initialValue: localityId == 0 ? null : localityId,
          decoration: InputDecoration(labelText: context.t('Locality / mohalla', 'इलाका / मोहल्ला'), errorText: err('locality_id')),
          items: [for (final l in localities) DropdownMenuItem(value: l.id, child: Text(context.nm(l.name, l.nameHi)))],
          onChanged: (v) => setState(() => localityId = v ?? 0),
        ),
        TextButton.icon(onPressed: _addLocality, icon: const Icon(Icons.add_location_alt_outlined), label: Text(context.t('My mohalla isn\'t listed', 'मेरा मोहल्ला सूची में नहीं है'))),
      ];

  Future<void> _addLocality() async {
    final c = TextEditingController();
    final name = await showDialog<String>(context: context, builder: (d) => AlertDialog(title: Text(context.t('Add mohalla', 'मोहल्ला जोड़ें')), content: TextField(controller: c, decoration: InputDecoration(hintText: context.t('e.g. Shiv Colony', 'जैसे: शिव कॉलोनी'))),
        actions: [TextButton(onPressed: () => Navigator.pop(d), child: Text(context.t('Cancel', 'रद्द करें'))), FilledButton(onPressed: () => Navigator.pop(d, c.text.trim()), child: Text(context.t('Add', 'जोड़ें')))]));
    if (name == null || name.isEmpty || !mounted) return;
    try {
      final r = await AppScope.read(context).api.post('cities/${AppConfig.defaultCity}/localities', {'name': name});
      final l = Locality.from({...Map<String, dynamic>.from(r['data']), 'is_popular': false});
      setState(() { if (!localities.any((x) => x.id == l.id)) localities.add(l); localityId = l.id; });
      if (mounted) toast(context, r['data']['status'] == 'approved' ? context.t('Already listed — selected.', 'पहले से सूची में है — चुन लिया।') : context.t('Added. It shows publicly after a quick review.', 'जोड़ दिया। छोटी जाँच के बाद सबको दिखेगा।'));
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    }
  }

  List<Widget> _details() => [
        if (sub?.hasRooms ?? grp?.hasRooms ?? false) Text(context.t('For PGs/hostels, add room types after saving (My listings → Rooms & beds). Enter an indicative bed rent here.', 'पीजी/हॉस्टल के लिए सेव करने के बाद कमरों के प्रकार जोड़ें (मेरी लिस्टिंग → कमरे और बेड)। यहाँ एक अनुमानित बेड किराया लिखें।'), style: TextStyle(color: Brand.muted)),
        num(selling ? context.t('Total price', 'कुल कीमत') : context.t('Monthly rent', 'मासिक किराया'), rent, k: 'rent', prefix: '₹ '),
        num('${context.t('Area (sq ft)', 'क्षेत्रफल (वर्ग फ़ुट)')}${req('area_sqft') ? ' *' : ''}', area, k: 'area_sqft'),
        if (!selling) ...[
        choice(context.t('Advance rent', 'एडवांस किराया'), advance, [('0', context.t('No advance', 'कोई एडवांस नहीं')), ('1', context.t('1 month', '1 महीना')), ('2', context.t('2 months', '2 महीने')), ('3', context.t('3 months', '3 महीने')), ('6', context.t('6 months', '6 महीने'))], (v) => advance = v),
        num(context.t('Security deposit (refundable)', 'सिक्योरिटी डिपॉज़िट (वापसी योग्य)'), deposit, k: 'deposit', prefix: '₹ '),
        num(context.t('Maintenance / month', 'मेंटेनेंस / महीना'), maintenance, prefix: '₹ '),
        ListTile(contentPadding: EdgeInsets.zero, title: Text(context.t('Available from', 'कब से उपलब्ध')), subtitle: Text(dateIN(available.toIso8601String())), trailing: const Icon(Icons.calendar_today),
            onTap: () async { final d = await showDatePicker(context: context, firstDate: DateTime.now(), lastDate: DateTime.now().add(const Duration(days: 364)), initialDate: available.isBefore(DateTime.now()) ? DateTime.now() : available); if (d != null) setState(() => available = d); }),
        ],
        if (!hidden('bedrooms')) num(context.t('Bedrooms', 'बेडरूम'), bedrooms, k: 'bedrooms'),
        num(context.t('Bathrooms', 'बाथरूम'), bathrooms, k: 'bathrooms'),
        Row(children: [Expanded(child: num(context.t('Floor (0 = ground)', 'मंज़िल (0 = भूतल)'), floor, k: 'floor')), const SizedBox(width: 12), Expanded(child: num(context.t('Total floors', 'कुल मंज़िलें'), totalFloors, k: 'total_floors'))]),
        if (!hidden('furnishing')) choice('${context.t('Furnishing', 'फ़र्निशिंग')}${req('furnishing') ? ' *' : ''}', furnishing, [('unfurnished', context.t('Unfurnished', 'बिना फ़र्नीचर')), ('semi', context.t('Semi', 'सेमी')), ('full', context.t('Full', 'पूरा'))], (v) { furnishing = v; _absorbFurniture(); }),
        if (furnished && furnishingDefs.isNotEmpty) ..._furnishingPicker(),
        if (!saleGroup) choice(context.t('Available for', 'किसके लिए'), gender, [('any', context.t('Anyone', 'कोई भी')), ('male', context.t('Boys / men', 'लड़के / पुरुष')), ('female', context.t('Girls / women', 'लड़कियाँ / महिलाएँ'))], (v) => gender = v),
        if (!hidden('tenant_pref')) choice(context.t('Preferred tenants', 'पसंदीदा किरायेदार'), tenant, [('any', context.t('Any', 'कोई भी')), ('family', context.t('Family', 'परिवार')), ('bachelor', context.t('Bachelors', 'बैचलर'))], (v) => tenant = v),
        if (!hidden('food_available')) SwitchListTile(contentPadding: EdgeInsets.zero, title: Text(context.t('Food available', 'खाना उपलब्ध')), value: food, onChanged: (v) => setState(() => food = v)),
        SwitchListTile(contentPadding: EdgeInsets.zero, title: Text(context.t('Power backup', 'पावर बैकअप')), value: power, onChanged: (v) => setState(() => power = v)),
      ];

  /// context.t("What's included?", 'क्या-क्या शामिल है?') — tick items; beds, fans, ACs etc. also get a count.
  List<Widget> _furnishingPicker() => [
        Padding(padding: EdgeInsets.only(top: 12, bottom: 2), child: Text(context.t("What's included? (semi-furnished and furnished)", 'क्या-क्या शामिल है? (सेमी और पूरी तरह फ़र्निश्ड)'), style: TextStyle(fontWeight: FontWeight.w600))),
        Text(context.t('Tick the items you provide. Tenants see this list on your listing.', 'जो सामान आप देते हैं उन पर टिक करें। किरायेदार यह सूची आपकी लिस्टिंग पर देखेंगे।'), style: TextStyle(color: Brand.muted, fontSize: 12)),
        const SizedBox(height: 8),
        Wrap(spacing: 6, runSpacing: 6, children: [
          for (final d in furnishingDefs)
            FilterChip(
              label: Text(context.nm(d.name, d.nameHi)),
              selected: furnItems.containsKey(d.key),
              onSelected: (v) => setState(() => v ? furnItems[d.key] = 1 : furnItems.remove(d.key)),
            ),
        ]),
        for (final d in furnishingDefs.where((d) => d.countable && furnItems.containsKey(d.key)))
          Row(children: [
            Expanded(child: Text(context.t('How many: ${d.name}', 'कितने: ${context.nm(d.name, d.nameHi)}'))),
            IconButton(tooltip: context.t('Fewer', 'कम'), icon: const Icon(Icons.remove_circle_outline), onPressed: () => setState(() {
              final n = furnItems[d.key]! - 1;
              n <= 0 ? furnItems.remove(d.key) : furnItems[d.key] = n;
            })),
            SizedBox(width: 24, child: Text('${furnItems[d.key]}', textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.bold))),
            IconButton(tooltip: context.t('More', 'ज़्यादा'), icon: const Icon(Icons.add_circle_outline), onPressed: furnItems[d.key]! >= 20 ? null : () => setState(() => furnItems[d.key] = furnItems[d.key]! + 1)),
          ]),
        if (err('furnishing_items') != null) Text(err('furnishing_items')!, style: const TextStyle(color: Colors.red)),
        TextField(controller: furnOther, maxLength: 200, decoration: InputDecoration(labelText: context.t('Other items (optional)', 'दूसरा सामान (ज़रूरी नहीं)'),
            hintText: context.t('e.g. Shoe rack, mirror, iron', 'जैसे: जूता रैक, आईना, प्रेस'), helperText: context.t('Separate with commas. No phone numbers or links.', 'कॉमा से अलग करें। फ़ोन नंबर या लिंक न डालें।'), errorText: err('furnishing_other'))),
      ];

  List<Widget> _description() => [
        TextField(controller: description, maxLines: 5, maxLength: 5000, decoration: InputDecoration(labelText: context.t('Description *', 'जानकारी *'), hintText: context.t('What\'s nearby, who it suits… (30+ characters)', 'आसपास क्या है, किसके लिए सही है… (30+ अक्षर)'), errorText: err('description'))),
        Text(context.t('Amenities (optional)', 'सुविधाएँ (ज़रूरी नहीं)'), style: TextStyle(fontWeight: FontWeight.w600)),
        Padding(
          padding: const EdgeInsets.only(top: 2, bottom: 6),
          child: Text(
            context.hi
                ? 'सिर्फ़ वही चुनें जो आपकी जगह में है।${furnished ? ' फ़र्नीचर और उपकरण चरण 2 की फ़र्निशिंग सूची में जाते हैं।' : ''} '
                    '${amenityIds.where((id) => _amenityChoices.any((a) => a.id == id)).length} चुने गए'
                : 'Tap only the ones your place has.${furnished ? ' Furniture and appliances go in the furnishing list on step 2.' : ''} '
                    '${amenityIds.where((id) => _amenityChoices.any((a) => a.id == id)).length} selected',
            style: const TextStyle(color: Brand.muted, fontSize: 12),
          ),
        ),
        Wrap(spacing: 6, runSpacing: 6, children: [for (final a in _amenityChoices) FilterChip(label: Text(a.name), selected: amenityIds.contains(a.id), onSelected: (v) => setState(() => v ? amenityIds.add(a.id) : amenityIds.remove(a.id)))]),
        const SizedBox(height: 12),
        TextField(controller: rules, maxLines: 3, decoration: InputDecoration(labelText: context.t('House rules (optional)', 'घर के नियम (ज़रूरी नहीं)'))),
        const SizedBox(height: 12),
        TextField(controller: address, decoration: InputDecoration(labelText: context.t('Full address (private)', 'पूरा पता (निजी)'), helperText: context.t('Shared only with tenants whose visit you confirm.', 'सिर्फ़ उन्हीं किरायेदारों को दिखेगा जिनकी विज़िट आप पक्की करें।'))),
        choice(context.t('How should tenants contact you?', 'किरायेदार आपसे कैसे संपर्क करें?'), contact, [('chat', context.t('Chat only', 'सिर्फ़ चैट')), ('whatsapp', '+ WhatsApp'), ('call', '+ Call'), ('all', context.t('All', 'सब'))], (v) => contact = v),
      ];

  String _labelText(Map m) {
    final key = m['room_type'] as String?;
    if (key == null) return context.t('+ Add label', '+ नाम जोड़ें');
    if (key == 'other' && (m['caption'] as String?)?.isNotEmpty == true) return m['caption'] as String;
    return photoLabels.where((l) => l.key == key).map((l) => context.nm(l.name, l.nameHi)).firstOrNull ?? key;
  }

  /// context.t("What's in this photo?", 'इस फ़ोटो में क्या है?') — saves straight away.
  Future<void> _pickLabel(Map m) async {
    final choice = await showModalBottomSheet<String>(
      context: context,
      showDragHandle: true,
      builder: (ctx) => SafeArea(
        child: ListView(shrinkWrap: true, children: [
          Padding(padding: EdgeInsets.fromLTRB(16, 0, 16, 8), child: Text(context.t("What's in this photo?", 'इस फ़ोटो में क्या है?'), style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16))),
          for (final l in photoLabels)
            ListTile(title: Text(context.nm(l.name, l.nameHi)), trailing: m['room_type'] == l.key ? const Icon(Icons.check, color: Brand.teal) : null, onTap: () => Navigator.pop(ctx, l.key)),
          if (m['room_type'] != null) ListTile(title: Text(context.t('Remove label', 'नाम हटाएँ'), style: TextStyle(color: Colors.red)), onTap: () => Navigator.pop(ctx, '')),
        ]),
      ),
    );
    if (choice == null || !mounted) return;
    String? caption;
    if (choice == 'other') {
      final ctrl = TextEditingController(text: m['caption'] as String? ?? '');
      caption = await showDialog<String>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text(context.t('Name this photo', 'इस फ़ोटो का नाम')),
          content: TextField(controller: ctrl, autofocus: true, maxLength: 30, decoration: InputDecoration(hintText: context.t('e.g. Pooja room', 'जैसे: पूजा कमरा'))),
          actions: [TextButton(onPressed: () => Navigator.pop(ctx), child: Text(context.t('Cancel', 'रद्द करें'))), FilledButton(onPressed: () => Navigator.pop(ctx, ctrl.text.trim()), child: Text(context.t('Save', 'सेव करें')))],
        ),
      );
      if (caption == null || !mounted) return;
    }
    try {
      await AppScope.read(context).api.patch('owner/properties/$id/media/${m['id']}', {'room_type': choice.isEmpty ? null : choice, 'caption': caption});
      await reload();
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    }
  }

  List<Widget> _photos() {
    final media = ((prop?['media'] as List?) ?? []).cast<Map>().where((m) => m['type'] == 'image').toList();
    final limits = (prop?['limits'] as Map?) ?? {};
    return [
      Text(context.t('${media.length} of ${limits['max_photos'] ?? 5} photos · bright, horizontal photos of each room work best', '${media.length} / ${limits['max_photos'] ?? 5} फ़ोटो · हर कमरे की रोशनी वाली, आड़ी फ़ोटो सबसे अच्छी रहती है'), style: const TextStyle(color: Brand.muted)),
      if (photoLabels.isNotEmpty && media.any((m) => m['room_type'] == null))
        Padding(padding: EdgeInsets.only(top: 6), child: Text(context.t('Tap "Add label" under a photo to say if it\'s the bedroom, kitchen, bathroom…', 'फ़ोटो के नीचे "+ नाम जोड़ें" दबाकर बताएँ कि यह बेडरूम, रसोई, बाथरूम… है'), style: TextStyle(color: Brand.teal, fontSize: 12))),
      const SizedBox(height: 8),
      OutlinedButton.icon(onPressed: busy || media.length >= (limits['max_photos'] ?? 5) ? null : addPhotos, icon: const Icon(Icons.add_a_photo_outlined), label: Text(busy ? context.t('Uploading…', 'अपलोड हो रहा है…') : context.t('Add photos', 'फ़ोटो जोड़ें'))),
      const SizedBox(height: 12),
      GridView.count(crossAxisCount: 3, shrinkWrap: true, physics: const NeverScrollableScrollPhysics(), mainAxisSpacing: 6, crossAxisSpacing: 6, children: [
        for (final m in media)
          Stack(fit: StackFit.expand, children: [
            ClipRRect(borderRadius: BorderRadius.circular(8), child: m['status'] == 'ready' ? NetImage((m['urls'] as Map?)?['thumb'] as String?) : Container(color: const Color(0xFFF3F4F6), child: Center(child: Text(m['status'] == 'failed' ? context.t('Failed', 'असफल') : context.t('Processing…', 'तैयार हो रही है…'), style: const TextStyle(fontSize: 11))))),
            if (m['is_thumbnail'] == true) Positioned(left: 4, top: 4, child: Pill(context.t('Cover', 'कवर'), color: Brand.teal, textColor: Colors.white)),
            if (photoLabels.isNotEmpty)
              Positioned(
                left: 0, right: 0, bottom: 0,
                child: Material(
                  color: m['room_type'] == null ? Brand.teal : Colors.black54,
                  borderRadius: const BorderRadius.vertical(bottom: Radius.circular(8)),
                  child: InkWell(
                    onTap: () => _pickLabel(m),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(vertical: 4, horizontal: 4),
                      child: Text(_labelText(m), maxLines: 1, overflow: TextOverflow.ellipsis, textAlign: TextAlign.center,
                          style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w600)),
                    ),
                  ),
                ),
              ),
            Positioned(right: 0, top: 0, child: IconButton(visualDensity: VisualDensity.compact, icon: const Icon(Icons.close, size: 18), style: IconButton.styleFrom(backgroundColor: Colors.white70),
                onPressed: () async { await AppScope.read(context).api.delete('owner/properties/$id/media/${m['id']}'); reload(); })),
          ]),
      ]),
      const SizedBox(height: 16),
      Text(context.t('Before submitting: at least one photo, rent, and a description of 30+ characters. PGs/hostels also need at least one room type.', 'भेजने से पहले: कम से कम एक फ़ोटो, किराया और 30+ अक्षरों की जानकारी ज़रूरी है। पीजी/हॉस्टल में कम से कम एक कमरे का प्रकार भी चाहिए।'), style: TextStyle(color: Brand.muted, fontSize: 12)),
    ];
  }
}

class RoomsScreen extends StatefulWidget {
  const RoomsScreen({super.key, required this.id, required this.title});
  final String id, title;
  @override
  State<RoomsScreen> createState() => _RoomsScreenState();
}

class _RoomsScreenState extends State<RoomsScreen> {
  List<Room> rooms = [];
  Map<String, dynamic> meta = {};
  String get base => 'owner/properties/${widget.id}/rooms';

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  Future<void> load() async {
    final r = await AppScope.read(context).api.get(base);
    setState(() { rooms = (r['data'] as List).map((e) => Room.from(Map<String, dynamic>.from(e))).toList(); meta = Map<String, dynamic>.from(r['meta']); });
  }

  Future<void> change(Room r, int d) async {
    try { await AppScope.read(context).api.post('$base/${r.id}/occupancy', {'change': d}); load(); } catch (e) { if (mounted) toast(context, errText(e), error: true); }
  }

  Future<void> add() async {
    final label = TextEditingController(), count = TextEditingController(text: '1'), rentC = TextEditingController(), foodC = TextEditingController();
    int sharing = 2;
    final ok = await showDialog<bool>(context: context, builder: (c) => StatefulBuilder(builder: (c, set) => AlertDialog(
      title: Text(context.t('Add room type', 'कमरे का प्रकार जोड़ें')),
      content: SingleChildScrollView(child: Column(mainAxisSize: MainAxisSize.min, children: [
        TextField(controller: label, decoration: InputDecoration(labelText: context.t('Name, e.g. Double sharing AC', 'नाम, जैसे: डबल शेयरिंग AC'))),
        DropdownButtonFormField<int>(initialValue: sharing, decoration: InputDecoration(labelText: context.t('Beds per room', 'हर कमरे में बेड')), items: [for (final n in [1, 2, 3, 4, 5, 6]) DropdownMenuItem(value: n, child: Text(n == 1 ? context.t('Single', 'सिंगल') : context.t('$n sharing', '$n शेयरिंग')))], onChanged: (v) => set(() => sharing = v ?? 2)),
        TextField(controller: count, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: context.t('Number of such rooms', 'ऐसे कितने कमरे'))),
        TextField(controller: rentC, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: context.t('Rent per bed (₹/month)', 'प्रति बेड किराया (₹/महीना)'))),
        TextField(controller: foodC, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: context.t('Food charges (₹/month, optional)', 'खाने का ख़र्च (₹/महीना, ज़रूरी नहीं)'))),
      ])),
      actions: [TextButton(onPressed: () => Navigator.pop(c), child: Text(context.t('Cancel', 'रद्द करें'))), FilledButton(onPressed: () => Navigator.pop(c, true), child: Text(context.t('Add', 'जोड़ें')))],
    )));
    if (ok != true || !mounted) return;
    try {
      await AppScope.read(context).api.post(base, {'label': label.text.trim(), 'sharing': sharing, 'total_rooms': int.tryParse(count.text) ?? 1,
        'rent_per_bed': (int.tryParse(rentC.text) ?? 0) * 100, 'food_charges': (int.tryParse(foodC.text) ?? 0) * 100});
      load();
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(context.t('Rooms & beds', 'कमरे और बेड'))),
        floatingActionButton: FloatingActionButton.extended(onPressed: add, icon: const Icon(Icons.add), label: Text(context.t('Room type', 'कमरे का प्रकार'))),
        body: ListView(padding: const EdgeInsets.all(12), children: [
          Text(widget.title, style: const TextStyle(fontWeight: FontWeight.bold)),
          Text(context.t('${meta['beds_available'] ?? 0} of ${meta['beds_total'] ?? 0} beds free · from ${inr(meta['rent_from'] as int?)}', '${meta['beds_total'] ?? 0} में से ${meta['beds_available'] ?? 0} बेड खाली · ${inr(meta['rent_from'] as int?)} से'), style: const TextStyle(color: Brand.muted)),
          const SizedBox(height: 8),
          for (final r in rooms)
            Card(margin: const EdgeInsets.only(bottom: 8), child: ListTile(
              title: Text(r.label),
              subtitle: Text(context.hi
                  ? '${r.sharing == 1 ? 'सिंगल' : '${r.sharing} शेयरिंग'} · ${r.totalRooms} कमरे · ${inr(r.rentPerBed)}/बेड\n${r.totalBeds} में से ${r.occupiedBeds} भरे'
                  : '${r.sharing == 1 ? 'Single' : '${r.sharing} sharing'} · ${r.totalRooms} room(s) · ${inr(r.rentPerBed)}/bed\n${r.occupiedBeds}/${r.totalBeds} occupied'),
              isThreeLine: true,
              trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                IconButton.outlined(onPressed: (r.occupiedBeds ?? 0) == 0 ? null : () => change(r, -1), icon: const Icon(Icons.remove), tooltip: context.t('Bed vacated', 'बेड खाली हुआ')),
                IconButton.outlined(onPressed: r.availableBeds == 0 ? null : () => change(r, 1), icon: const Icon(Icons.add), tooltip: context.t('Bed filled', 'बेड भरा')),
              ]),
            )),
        ]),
      );
}
