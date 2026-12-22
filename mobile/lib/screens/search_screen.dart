import 'dart:async';

import 'package:flutter/material.dart';

import '../core/config.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import 'alerts_screen.dart';
import 'listing_screen.dart';

class SearchScreen extends StatefulWidget {
  const SearchScreen({super.key});
  @override
  State<SearchScreen> createState() => SearchScreenState();
}

class SearchScreenState extends State<SearchScreen> {
  Map<String, dynamic> filters = {};
  final items = <PropertyCard>[];
  int page = 1, lastPage = 1, total = 0;
  bool loading = false;
  String? error;
  List<Locality> localities = [];
  List<Amenity> amenities = [];
  final _q = TextEditingController();
  final _scroll = ScrollController();
  Timer? _debounce;
  Timer? _logTimer;

  @override
  void dispose() {
    _debounce?.cancel();
    _logTimer?.cancel();
    _q.dispose();
    _scroll.dispose();
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() {
      if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 400 && !loading && page < lastPage) fetch(more: true);
    });
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      final api = AppScope.read(context).api;
      try {
        final r = await Future.wait([api.get('cities/${AppConfig.defaultCity}/localities'), api.get('amenities')]);
        setState(() {
          localities = (r[0]['data'] as List).map((e) => Locality.from(Map<String, dynamic>.from(e))).toList();
          amenities = (r[1]['data'] as List).map((e) => Amenity.from(Map<String, dynamic>.from(e))).toList();
        });
      } catch (_) {}
      fetch();
    });
  }

  void apply(Map<String, dynamic> f) {
    setState(() => filters = Map.of(f));
    _q.text = (f['q'] ?? '') as String;
    fetch();
  }

  Future<void> fetch({bool more = false}) async {
    final api = AppScope.read(context).api;
    setState(() { loading = true; error = null; if (!more) { items.clear(); page = 1; } });
    try {
      final r = await api.get('properties', {...filters, 'city': AppConfig.defaultCity, 'per_page': 12, 'page': more ? page + 1 : 1});
      setState(() {
        items.addAll((r['data'] as List).map((e) => PropertyCard.from(Map<String, dynamic>.from(e))));
        page = r['meta']['current_page'];
        lastPage = r['meta']['last_page'];
        total = r['meta']['total'];
      });
      if (!more) _logSearch(Map.of(filters), total);
    } catch (e) {
      setState(() => error = errText(e));
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  /// Tells the admin analytics what was searched (filters and result count) once the person stops
  /// typing for a few seconds. Uses the same random install id as the visit counter; nothing personal.
  void _logSearch(Map<String, dynamic> f, int results) {
    _logTimer?.cancel();
    _logTimer = Timer(const Duration(seconds: 3), () async {
      if (!mounted) return;
      final api = AppScope.read(context).api;
      try {
        final id = await api.pref('rm_install');
        if (id == null) return;
        String? one(dynamic v) => v is List ? (v.isEmpty ? null : '${v.first}') : (v == null || '$v'.isEmpty ? null : '$v');
        await api.post('track/search', {
          'source': 'app', 'id': id, 'results': results, 'city': AppConfig.defaultCity,
          if (one(f['locality']) != null) 'locality': one(f['locality']),
          if (one(f['category']) != null) 'category': one(f['category']),
          if (one(f['purpose']) != null) 'purpose': one(f['purpose']),
          if (int.tryParse(one(f['max_rent']) ?? '') != null) 'max_rent': int.parse(one(f['max_rent'])!),
          if (one(f['q']) != null) 'q': one(f['q']),
        });
      } catch (_) {/* counting must never get in the way */}
    });
  }

  int get activeCount => filters.keys.where((k) => !const ['sort', 'seed', 'q'].contains(k)).length;

  Future<void> openFilters() async {
    final res = await showModalBottomSheet<Map<String, dynamic>>(
      context: context, isScrollControlled: true, useSafeArea: true,
      builder: (_) => FilterSheet(initial: filters, localities: localities, amenities: amenities),
    );
    if (res != null) apply({...res, if (_q.text.isNotEmpty) 'q': _q.text});
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: TextField(
          controller: _q,
          decoration: InputDecoration(hintText: context.t('Search keyword or locality', 'शब्द या मोहल्ला खोजें'), prefixIcon: Icon(Icons.search), border: InputBorder.none, enabledBorder: InputBorder.none, filled: false),
          textInputAction: TextInputAction.search,
          onChanged: (v) { _debounce?.cancel(); _debounce = Timer(const Duration(milliseconds: 500), () => apply({...filters, 'q': v.trim()})); },
        ),
        actions: [
          IconButton(onPressed: () => saveSearchAlert(context, filters, AppConfig.defaultCity), icon: const Icon(Icons.notifications_active_outlined), tooltip: context.t('Notify me about new listings', 'नई लिस्टिंग की सूचना पाएँ')),
          IconButton(onPressed: openFilters, icon: Badge(isLabelVisible: activeCount > 0, label: Text('$activeCount'), child: const Icon(Icons.tune)), tooltip: context.t('Filters', 'फ़िल्टर')),
          PopupMenuButton<String>(
            icon: const Icon(Icons.sort), tooltip: context.t('Sort', 'क्रम'),
            initialValue: filters['sort'] as String? ?? 'relevance',
            onSelected: (s) => apply({...filters, 'sort': s}),
            itemBuilder: (_) => [
              PopupMenuItem(value: 'relevance', child: Text(context.t('Recommended', 'सुझाए गए'))), PopupMenuItem(value: 'latest', child: Text(context.t('Newest', 'सबसे नए'))),
              PopupMenuItem(value: 'rent_asc', child: Text(context.t('Rent: low to high', 'किराया: कम से ज़्यादा'))), PopupMenuItem(value: 'rent_desc', child: Text(context.t('Rent: high to low', 'किराया: ज़्यादा से कम'))),
            ],
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () => fetch(),
        child: CustomScrollView(controller: _scroll, slivers: [
          SliverToBoxAdapter(child: Padding(padding: const EdgeInsets.fromLTRB(16, 4, 8, 0), child: Row(children: [
            Expanded(child: Text(loading && items.isEmpty ? context.t('Searching…', 'खोज रहे हैं…') : context.t('$total listings', '$total लिस्टिंग'), style: const TextStyle(color: Brand.muted))),
            TextButton.icon(onPressed: () => saveSearchAlert(context, filters, AppConfig.defaultCity), icon: const Icon(Icons.notifications_active_outlined, size: 18), label: Text(context.t('Notify me', 'सूचना दें'))),
          ]))),
          if (error != null) SliverFillRemaining(child: EmptyState(icon: Icons.wifi_off, title: context.t('Couldn\'t load listings', 'लिस्टिंग लोड नहीं हो सकीं'), text: error, action: OutlinedButton(onPressed: fetch, child: Text(context.t('Retry', 'फिर कोशिश करें'))))),
          if (!loading && error == null && items.isEmpty)
            SliverFillRemaining(child: EmptyState(icon: Icons.search_off, title: context.t('No listings match', 'कोई लिस्टिंग मेल नहीं खाती'), text: context.t('Try a wider budget or fewer filters.', 'बजट बढ़ाकर या कम फ़िल्टर लगाकर देखें।'), action: OutlinedButton(onPressed: () => apply({}), child: Text(context.t('Clear filters', 'फ़िल्टर हटाएँ'))))),
          SliverPadding(
            padding: const EdgeInsets.all(16),
            sliver: SliverList.separated(
              itemCount: items.length,
              separatorBuilder: (_, _) => const SizedBox(height: 12),
              itemBuilder: (_, i) => PropertyTile(items[i], onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => ListingScreen(id: items[i].id)))),
            ),
          ),
          if (loading && items.isNotEmpty) const SliverToBoxAdapter(child: Padding(padding: EdgeInsets.all(16), child: Center(child: CircularProgressIndicator()))),
        ]),
      ),
    );
  }
}

class FilterSheet extends StatefulWidget {
  const FilterSheet({super.key, required this.initial, required this.localities, required this.amenities});
  final Map<String, dynamic> initial;
  final List<Locality> localities;
  final List<Amenity> amenities;
  @override
  State<FilterSheet> createState() => _FilterSheetState();
}

class _FilterSheetState extends State<FilterSheet> {
  late Map<String, dynamic> f = Map.of(widget.initial)..remove('q');
  final _min = TextEditingController(), _max = TextEditingController();

  @override
  void initState() {
    super.initState();
    _min.text = '${f['min_rent'] ?? ''}';
    _max.text = '${f['max_rent'] ?? ''}';
  }

  List<String> list(String k) => ((f[k] as List?) ?? []).map((e) => '$e').toList();
  void toggle(String k, String v) => setState(() { final l = list(k); l.contains(v) ? l.remove(v) : l.add(v); f[k] = l; });
  Widget chips(String k, List<(String, String)> opts) => Wrap(spacing: 6, runSpacing: 6, children: [for (final o in opts) FilterChip(label: Text(o.$2), selected: list(k).contains(o.$1), onSelected: (_) => toggle(k, o.$1))]);
  Widget single(String k, List<(String, String)> opts) => Wrap(spacing: 6, children: [for (final o in opts) ChoiceChip(label: Text(o.$2), selected: (f[k] ?? '') == o.$1, onSelected: (_) => setState(() { o.$1.isEmpty ? f.remove(k) : f[k] = o.$1; if (k == 'category') f.remove('purpose'); }))]);
  Widget h(String t) => Padding(padding: const EdgeInsets.only(top: 16, bottom: 8), child: Text(t, style: const TextStyle(fontWeight: FontWeight.w600)));

  @override
  Widget build(BuildContext context) {
    return Column(children: [
      ListTile(title: Text(context.t('Filters', 'फ़िल्टर'), style: TextStyle(fontWeight: FontWeight.bold, fontSize: 18)), trailing: TextButton(onPressed: () => Navigator.pop(context, <String, dynamic>{}), child: Text(context.t('Clear all', 'सब हटाएँ')))),
      Expanded(
        child: ListView(padding: const EdgeInsets.symmetric(horizontal: 16), children: [
          h(context.t('Type', 'प्रकार')),
          single('category', [('', context.t('Any', 'कोई भी')), (homeTypes, context.t('Homes & rooms', 'घर / कमरे')), (pgTypes, context.t('PG / hostel', 'पीजी / हॉस्टल')), ('property', context.t('Property / plot', 'प्रॉपर्टी / प्लॉट'))]),
          // Property dealers' listings can be for sale or for rent.
          if (f['category'] == 'property') single('purpose', [('', context.t('Sale or rent', 'बिक्री या किराया')), ('sale', context.t('For sale', 'बिक्री')), ('rent', context.t('For rent', 'किराया'))]),
          h(context.t('Locality', 'मोहल्ला')),
          chips('locality', widget.localities.map((l) => (l.slug, context.nm(l.name, l.nameHi))).toList()),
          h(context.t('Monthly rent (₹)', 'मासिक किराया (₹)')),
          Row(children: [
            Expanded(child: TextField(controller: _min, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: context.t('Min', 'कम से कम')))),
            const SizedBox(width: 12),
            Expanded(child: TextField(controller: _max, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: context.t('Max', 'ज़्यादा से ज़्यादा')))),
          ]),
          h(context.t('BHK', 'BHK')), chips('bhk', const [('1', '1 BHK'), ('2', '2 BHK'), ('3', '3 BHK'), ('4', '4+ BHK')]),
          h(context.t('Furnishing', 'फ़र्निशिंग')), chips('furnishing', [('unfurnished', context.t('Unfurnished', 'बिना फ़र्नीचर')), ('semi', context.t('Semi', 'सेमी')), ('full', context.t('Full', 'पूरा'))]),
          h(context.t('For', 'किसके लिए')), single('gender', [('', context.t('Anyone', 'कोई भी')), ('male', context.t('Boys / men', 'लड़के / पुरुष')), ('female', context.t('Girls / women', 'लड़कियाँ / महिलाएँ'))]),
          h(context.t('Tenants', 'किरायेदार')), single('tenant', [('', context.t('Any', 'कोई भी')), ('family', context.t('Family', 'परिवार')), ('bachelor', context.t('Bachelor', 'बैचलर'))]),
          SwitchListTile(contentPadding: EdgeInsets.zero, title: Text(context.t('Beds available (PG/hostel)', 'बेड खाली (पीजी/हॉस्टल)')), value: f['beds_available'] == 1, onChanged: (v) => setState(() => v ? f['beds_available'] = 1 : f.remove('beds_available'))),
          SwitchListTile(contentPadding: EdgeInsets.zero, title: Text(context.t('Food included', 'खाना शामिल')), value: f['food'] == 1, onChanged: (v) => setState(() => v ? f['food'] = 1 : f.remove('food'))),
          SwitchListTile(contentPadding: EdgeInsets.zero, title: Text(context.t('Verified owners only', 'सिर्फ़ सत्यापित मालिक')), value: f['verified'] == 1, onChanged: (v) => setState(() => v ? f['verified'] = 1 : f.remove('verified'))),
          h(context.t('Amenities', 'सुविधाएँ')), chips('amenities', widget.amenities.map((a) => (a.slug, context.nm(a.name, a.nameHi))).toList()),
          const SizedBox(height: 24),
        ]),
      ),
      SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: FilledButton(
            style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
            onPressed: () {
              final out = Map<String, dynamic>.from(f)..removeWhere((k, v) => v is List && v.isEmpty);
              final mn = _min.text.replaceAll(RegExp(r'\D'), ''), mx = _max.text.replaceAll(RegExp(r'\D'), '');
              mn.isEmpty ? out.remove('min_rent') : out['min_rent'] = mn;
              mx.isEmpty ? out.remove('max_rent') : out['max_rent'] = mx;
              Navigator.pop(context, out);
            },
            child: Text(context.t('Show results', 'नतीजे दिखाएँ')),
          ),
        ),
      ),
    ]);
  }
}
