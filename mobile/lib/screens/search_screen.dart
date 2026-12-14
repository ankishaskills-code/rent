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
    } catch (e) {
      setState(() => error = errText(e));
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  int get activeCount => filters.keys.where((k) => !const ['sort', 'q'].contains(k)).length;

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
          decoration: const InputDecoration(hintText: 'Search keyword or locality', prefixIcon: Icon(Icons.search), border: InputBorder.none, enabledBorder: InputBorder.none, filled: false),
          textInputAction: TextInputAction.search,
          onChanged: (v) { _debounce?.cancel(); _debounce = Timer(const Duration(milliseconds: 500), () => apply({...filters, 'q': v.trim()})); },
        ),
        actions: [
          IconButton(onPressed: () => saveSearchAlert(context, filters, AppConfig.defaultCity), icon: const Icon(Icons.notifications_active_outlined), tooltip: 'Notify me about new listings'),
          IconButton(onPressed: openFilters, icon: Badge(isLabelVisible: activeCount > 0, label: Text('$activeCount'), child: const Icon(Icons.tune)), tooltip: 'Filters'),
          PopupMenuButton<String>(
            icon: const Icon(Icons.sort), tooltip: 'Sort',
            initialValue: filters['sort'] as String? ?? 'relevance',
            onSelected: (s) => apply({...filters, 'sort': s}),
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'relevance', child: Text('Recommended')), PopupMenuItem(value: 'latest', child: Text('Newest')),
              PopupMenuItem(value: 'rent_asc', child: Text('Rent: low to high')), PopupMenuItem(value: 'rent_desc', child: Text('Rent: high to low')),
            ],
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () => fetch(),
        child: CustomScrollView(controller: _scroll, slivers: [
          SliverToBoxAdapter(child: Padding(padding: const EdgeInsets.fromLTRB(16, 4, 8, 0), child: Row(children: [
            Expanded(child: Text(loading && items.isEmpty ? 'Searching…' : '$total listings', style: const TextStyle(color: Brand.muted))),
            TextButton.icon(onPressed: () => saveSearchAlert(context, filters, AppConfig.defaultCity), icon: const Icon(Icons.notifications_active_outlined, size: 18), label: const Text('Notify me')),
          ]))),
          if (error != null) SliverFillRemaining(child: EmptyState(icon: Icons.wifi_off, title: 'Couldn\'t load listings', text: error, action: OutlinedButton(onPressed: fetch, child: const Text('Retry')))),
          if (!loading && error == null && items.isEmpty)
            SliverFillRemaining(child: EmptyState(icon: Icons.search_off, title: 'No listings match', text: 'Try a wider budget or fewer filters.', action: OutlinedButton(onPressed: () => apply({}), child: const Text('Clear filters')))),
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
  Widget single(String k, List<(String, String)> opts) => Wrap(spacing: 6, children: [for (final o in opts) ChoiceChip(label: Text(o.$2), selected: (f[k] ?? '') == o.$1, onSelected: (_) => setState(() => o.$1.isEmpty ? f.remove(k) : f[k] = o.$1))]);
  Widget h(String t) => Padding(padding: const EdgeInsets.only(top: 16, bottom: 8), child: Text(t, style: const TextStyle(fontWeight: FontWeight.w600)));

  @override
  Widget build(BuildContext context) {
    return Column(children: [
      ListTile(title: const Text('Filters', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 18)), trailing: TextButton(onPressed: () => Navigator.pop(context, <String, dynamic>{}), child: const Text('Clear all'))),
      Expanded(
        child: ListView(padding: const EdgeInsets.symmetric(horizontal: 16), children: [
          h('Type'),
          single('category', const [('', 'Any'), ('home', 'Home'), ('flat', 'Flat'), ('room', 'Room'), ('pg', 'PG'), ('hostel', 'Hostel'), ('coliving', 'Co-living')]),
          h('Locality'),
          chips('locality', widget.localities.map((l) => (l.slug, l.name)).toList()),
          h('Monthly rent (₹)'),
          Row(children: [
            Expanded(child: TextField(controller: _min, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Min'))),
            const SizedBox(width: 12),
            Expanded(child: TextField(controller: _max, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Max'))),
          ]),
          h('BHK'), chips('bhk', const [('1', '1 BHK'), ('2', '2 BHK'), ('3', '3 BHK'), ('4', '4+ BHK')]),
          h('Furnishing'), chips('furnishing', const [('unfurnished', 'Unfurnished'), ('semi', 'Semi'), ('full', 'Full')]),
          h('For'), single('gender', const [('', 'Anyone'), ('male', 'Boys / men'), ('female', 'Girls / women')]),
          h('Tenants'), single('tenant', const [('', 'Any'), ('family', 'Family'), ('bachelor', 'Bachelor')]),
          SwitchListTile(contentPadding: EdgeInsets.zero, title: const Text('Beds available (PG/hostel)'), value: f['beds_available'] == 1, onChanged: (v) => setState(() => v ? f['beds_available'] = 1 : f.remove('beds_available'))),
          SwitchListTile(contentPadding: EdgeInsets.zero, title: const Text('Food included'), value: f['food'] == 1, onChanged: (v) => setState(() => v ? f['food'] = 1 : f.remove('food'))),
          SwitchListTile(contentPadding: EdgeInsets.zero, title: const Text('Verified owners only'), value: f['verified'] == 1, onChanged: (v) => setState(() => v ? f['verified'] = 1 : f.remove('verified'))),
          h('Amenities'), chips('amenities', widget.amenities.map((a) => (a.slug, a.name)).toList()),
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
            child: const Text('Show results'),
          ),
        ),
      ),
    ]);
  }
}
