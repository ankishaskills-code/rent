import 'package:flutter/material.dart';

import '../core/config.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import 'listing_screen.dart';
import 'roommate_screen.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key, required this.onSearch});
  final void Function(Map<String, dynamic> filters) onSearch;
  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  List<PropertyCard> featured = [], latest = [], pgs = [];
  List<Locality> popular = [];
  bool loading = true;
  String? error;

  static const _types = [('home', 'Home', Icons.home_outlined), ('flat', 'Flat', Icons.apartment), ('room', 'Room', Icons.bed_outlined), ('pg', 'PG', Icons.business_outlined),
    ('hostel', 'Hostel', Icons.house_siding), ('coliving', 'Co-living', Icons.groups_outlined)];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  Future<void> load() async {
    final api = AppScope.read(context).api;
    setState(() { loading = true; error = null; });
    try {
      final r = await Future.wait([
        api.get('properties', {'city': AppConfig.defaultCity, 'sort': 'featured', 'per_page': 6}),
        api.get('properties', {'city': AppConfig.defaultCity, 'sort': 'latest', 'per_page': 6}),
        api.get('properties', {'city': AppConfig.defaultCity, 'category': 'pg', 'beds_available': 1, 'per_page': 4}),
        api.get('cities/${AppConfig.defaultCity}/localities'),
      ]);
      List<PropertyCard> cards(dynamic x) => (x['data'] as List).map((e) => PropertyCard.from(Map<String, dynamic>.from(e))).toList();
      setState(() {
        featured = cards(r[0]).where((p) => p.featured).toList();
        latest = cards(r[1]);
        pgs = cards(r[2]);
        popular = (r[3]['data'] as List).map((e) => Locality.from(Map<String, dynamic>.from(e))).where((l) => l.popular).toList();
      });
    } catch (e) {
      setState(() => error = errText(e));
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  void open(PropertyCard p) => Navigator.push(context, MaterialPageRoute(builder: (_) => ListingScreen(id: p.id)));

  Widget strip(String title, List<PropertyCard> items, Map<String, dynamic> filters) {
    if (items.isEmpty) return const SizedBox.shrink();
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Padding(
        padding: const EdgeInsets.fromLTRB(16, 20, 8, 8),
        child: Row(children: [Expanded(child: Text(title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold))), TextButton(onPressed: () => widget.onSearch(filters), child: const Text('View all'))]),
      ),
      SizedBox(
        height: 330,
        child: ListView.separated(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          scrollDirection: Axis.horizontal,
          itemCount: items.length,
          separatorBuilder: (_, _) => const SizedBox(width: 12),
          itemBuilder: (_, i) => SizedBox(width: 260, child: PropertyTile(items[i], onTap: () => open(items[i]))),
        ),
      ),
    ]);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: RefreshIndicator(
        onRefresh: load,
        child: ListView(padding: EdgeInsets.zero, children: [
          Container(
            color: Brand.tealLight,
            padding: EdgeInsets.fromLTRB(16, MediaQuery.of(context).padding.top + 16, 16, 20),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Row(children: [Icon(Icons.home_rounded, color: Brand.teal), SizedBox(width: 6), Text('RentMatch', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 18, color: Brand.tealDark))]),
              const SizedBox(height: 14),
              const Text('Find a home, PG or roommate in Lakhimpur Kheri', style: TextStyle(fontSize: 24, fontWeight: FontWeight.w800, height: 1.2)),
              const SizedBox(height: 6),
              const Text('Verified owners · No brokerage · Private chat', style: TextStyle(color: Brand.muted)),
              const SizedBox(height: 14),
              GestureDetector(
                onTap: () => widget.onSearch({}),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
                  decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(12), border: Border.all(color: Brand.line)),
                  child: const Row(children: [Icon(Icons.search, color: Brand.muted), SizedBox(width: 8), Text('Search locality, e.g. Kashi Nagar', style: TextStyle(color: Brand.muted))]),
                ),
              ),
            ]),
          ),
          if (error != null) Padding(padding: const EdgeInsets.all(16), child: EmptyState(icon: Icons.wifi_off, title: 'Couldn\'t load', text: error, action: OutlinedButton(onPressed: load, child: const Text('Retry')))),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
            child: GridView.count(
              crossAxisCount: 3, shrinkWrap: true, physics: const NeverScrollableScrollPhysics(), mainAxisSpacing: 10, crossAxisSpacing: 10, childAspectRatio: 1.25,
              children: [
                for (final t in _types)
                  Card(child: InkWell(onTap: () => widget.onSearch({'category': t.$1}), child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [Icon(t.$3, color: Brand.teal), const SizedBox(height: 6), Text(t.$2, style: const TextStyle(fontWeight: FontWeight.w600))]))),
              ],
            ),
          ),
          if (loading) const Padding(padding: EdgeInsets.all(32), child: Center(child: CircularProgressIndicator())),
          strip('Featured', featured, {'sort': 'featured'}),
          strip('Just listed', latest, {'sort': 'latest'}),
          strip('PGs with beds free', pgs, {'category': 'pg', 'beds_available': 1}),
          Padding(
            padding: const EdgeInsets.all(16),
            child: Card(
              color: const Color(0xFF0A3B38),
              child: Padding(
                padding: const EdgeInsets.all(18),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const Text('Looking for a roommate?', style: TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 6),
                  const Text('See who matches your budget, locality and lifestyle — with the reasons behind every score.', style: TextStyle(color: Color(0xFFAAE4DC))),
                  const SizedBox(height: 12),
                  FilledButton.icon(style: FilledButton.styleFrom(backgroundColor: Brand.amber, foregroundColor: Brand.ink), onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const RoommateScreen())), icon: const Icon(Icons.person_add_alt), label: const Text('Find a roommate')),
                ]),
              ),
            ),
          ),
          if (popular.isNotEmpty) ...[
            const Padding(padding: EdgeInsets.fromLTRB(16, 4, 16, 8), child: Text('Popular localities', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold))),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Wrap(spacing: 8, runSpacing: 8, children: popular.map((l) => ActionChip(avatar: const Icon(Icons.place_outlined, size: 16), label: Text(l.name), onPressed: () => widget.onSearch({'locality': [l.slug]}))).toList()),
            ),
          ],
          const Padding(
            padding: EdgeInsets.all(16),
            child: Card(child: Padding(padding: EdgeInsets.all(16), child: Text('🛡️  Never pay a token or deposit before visiting and meeting the owner. A Verified badge confirms identity only.', style: TextStyle(color: Color(0xFF374151))))),
          ),
        ]),
      ),
    );
  }
}
