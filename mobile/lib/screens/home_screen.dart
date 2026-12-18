import 'dart:math';

import 'package:flutter/material.dart';

import '../core/config.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/brand_logo.dart';
import '../widgets/common.dart';
import '../widgets/listing_carousel.dart';
import '../widgets/suggestion_box.dart';
import 'listing_screen.dart';
import 'help_screen.dart';
import 'login_screen.dart';
import 'roommate_screen.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key, required this.onSearch});
  final void Function(Map<String, dynamic> filters) onSearch;
  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  List<PropertyCard> featured = [];
  /// A new shuffle on every app start and every pull-to-refresh, so each visitor sees different listings first.
  int seed = Random().nextInt(1 << 30) + 1;
  List<Locality> popular = [];
  bool loading = true;
  String? error;

  /// The same three kinds as the sections below and the three kinds of accounts that post.
  static const _types = [(homeTypes, 'Homes & rooms', Icons.bed_outlined, 'घर / कमरे'), (pgTypes, 'PG / Hostel', Icons.business_outlined, 'पीजी / हॉस्टल'),
    ('property', 'Property / Plot', Icons.map_outlined, 'प्रॉपर्टी / प्लॉट')];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  Future<void> load() async {
    final api = AppScope.read(context).api;
    setState(() { loading = true; error = null; seed = Random().nextInt(1 << 30) + 1; });
    try {
      final r = await Future.wait([
        api.get('properties', {'city': AppConfig.defaultCity, 'sort': 'featured', 'per_page': 6}),
        api.get('cities/${AppConfig.defaultCity}/localities'),
      ]);
      List<PropertyCard> cards(dynamic x) => (x['data'] as List).map((e) => PropertyCard.from(Map<String, dynamic>.from(e))).toList();
      setState(() {
        featured = cards(r[0]).where((p) => p.featured).toList();
        popular = (r[1]['data'] as List).map((e) => Locality.from(Map<String, dynamic>.from(e))).where((l) => l.popular).toList();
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
        child: Row(children: [Expanded(child: Text(title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold))), TextButton(onPressed: () => widget.onSearch(filters), child: Text(context.t('View all', 'सब देखें')))]),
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

  /// Shuffled with this visit's seed; "View all" opens the same shuffled order in Search.
  Widget carousel(String title, Map<String, dynamic> filters) {
    final f = {...filters, 'sort': 'random', 'seed': seed};
    return ListingCarousel(key: ValueKey('$title$seed'), title: title, query: {'city': AppConfig.defaultCity, ...f}, onViewAll: () => widget.onSearch(f), onOpen: open);
  }

  @override
  Widget build(BuildContext context) {
    final signedIn = AppScope.of(context).signedIn;
    return Scaffold(
      body: RefreshIndicator(
        onRefresh: load,
        child: ListView(padding: EdgeInsets.zero, children: [
          Container(
            color: Brand.tealLight,
            padding: EdgeInsets.fromLTRB(16, MediaQuery.of(context).padding.top + 16, 16, 20),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                // The logo shrinks a little on narrow phones so the buttons always fit.
                const Expanded(child: Align(alignment: Alignment.centerLeft, child: FittedBox(fit: BoxFit.scaleDown, child: BrandLogo()))),
                // Help is one tap away for everyone, logged in or not.
                IconButton(
                  tooltip: context.t('Need help?', 'मदद चाहिए?'),
                  visualDensity: VisualDensity.compact,
                  onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const HelpScreen())),
                  icon: const Icon(Icons.support_agent, color: Brand.teal),
                ),
                // One tap to switch the whole app between English and Hindi.
                if (signedIn)
                  OutlinedButton.icon(
                    onPressed: () => AppScope.read(context).setHindi(!context.hi),
                    icon: const Icon(Icons.translate, size: 18),
                    label: Text(context.hi ? 'English' : 'हिंदी'),
                    style: OutlinedButton.styleFrom(visualDensity: VisualDensity.compact, backgroundColor: Colors.white),
                  )
                else ...[
                  OutlinedButton(
                    onPressed: () => AppScope.read(context).setHindi(!context.hi),
                    style: OutlinedButton.styleFrom(visualDensity: VisualDensity.compact, backgroundColor: Colors.white, padding: const EdgeInsets.symmetric(horizontal: 10)),
                    child: Text(context.hi ? 'English' : 'हिंदी'),
                  ),
                  const SizedBox(width: 6),
                  // Logged-out visitors see Log in right at the top, like on the website.
                  FilledButton(
                    onPressed: () => LoginScreen.require(context, reason: context.t('Log in or create your free account.', 'लॉग इन करें या अपना मुफ़्त खाता बनाएँ।')),
                    style: FilledButton.styleFrom(visualDensity: VisualDensity.compact, padding: const EdgeInsets.symmetric(horizontal: 14)),
                    child: Text(context.t('Log in', 'लॉग इन')),
                  ),
                ],
              ]),
              const SizedBox(height: 14),
              Text(context.t('Find a home, PG or roommate in Lakhimpur Kheri', 'लखीमपुर खीरी में मकान, पीजी या रूममेट खोजें'), style: TextStyle(fontSize: 24, fontWeight: FontWeight.w800, height: 1.2)),
              const SizedBox(height: 6),
              Text(context.t('Verified owners · No brokerage · Private chat', 'सत्यापित मालिक · कोई दलाली नहीं · प्राइवेट चैट'), style: TextStyle(color: Brand.muted)),
              const SizedBox(height: 14),
              GestureDetector(
                onTap: () => widget.onSearch({}),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
                  decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(12), border: Border.all(color: Brand.line)),
                  child: Row(children: [Icon(Icons.search, color: Brand.muted), SizedBox(width: 8), Text(context.t('Search locality, e.g. Kashi Nagar', 'मोहल्ला खोजें, जैसे काशी नगर'), style: TextStyle(color: Brand.muted))]),
                ),
              ),
            ]),
          ),
          if (error != null) Padding(padding: const EdgeInsets.all(16), child: EmptyState(icon: Icons.wifi_off, title: context.t('Couldn\'t load', 'लोड नहीं हो सका'), text: error, action: OutlinedButton(onPressed: load, child: Text(context.t('Retry', 'फिर कोशिश करें'))))),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
            child: GridView.count(
              crossAxisCount: 3, shrinkWrap: true, physics: const NeverScrollableScrollPhysics(), mainAxisSpacing: 10, crossAxisSpacing: 10, childAspectRatio: 1.25,
              children: [
                for (final t in _types)
                  Card(child: InkWell(onTap: () => widget.onSearch({'category': t.$1}), child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [Icon(t.$3, color: Brand.teal), const SizedBox(height: 6), Text(context.t(t.$2, t.$4), style: const TextStyle(fontWeight: FontWeight.w600))]))),
              ],
            ),
          ),
          if (loading) const Padding(padding: EdgeInsets.all(32), child: Center(child: CircularProgressIndicator())),
          strip(context.t('Featured', 'फ़ीचर्ड'), featured, {'sort': 'featured'}),
          if (!loading) ...[
            // One section per kind of place, so a room, a PG and a whole house are never mixed together.
            // A section with nothing listed yet hides itself.
            // Three sections, matching the three kinds of accounts that post: owners (home / rooms),
            // PG owners (PG / hostel) and property dealers (plots, land, shops — for sale or rent).
            carousel(context.t('Homes & rooms for rent', 'किराये के घर / कमरे'), {'category': homeTypes}),
            carousel(context.t('PGs & hostels', 'पीजी / हॉस्टल'), {'category': pgTypes}),
            carousel(context.t('Property / plots', 'प्रॉपर्टी / प्लॉट'), {'category': 'property'}),
          ],
          Padding(
            padding: const EdgeInsets.all(16),
            child: Card(
              color: const Color(0xFF0A3B38),
              child: Padding(
                padding: const EdgeInsets.all(18),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(context.t('Looking for a roommate?', 'रूममेट ढूँढ रहे हैं?'), style: TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 6),
                  Text(context.t('See who matches your budget, locality and lifestyle — with the reasons behind every score.', 'देखें कौन आपके बजट, मोहल्ले और रहन-सहन से मेल खाता है — हर स्कोर की वजह के साथ।'), style: TextStyle(color: Color(0xFFAAE4DC))),
                  const SizedBox(height: 12),
                  FilledButton.icon(style: FilledButton.styleFrom(backgroundColor: Brand.amber, foregroundColor: Brand.ink), onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const RoommateScreen())), icon: const Icon(Icons.person_add_alt), label: Text(context.t('Find a roommate', 'रूममेट खोजें'))),
                ]),
              ),
            ),
          ),
          if (popular.isNotEmpty) ...[
            Padding(padding: EdgeInsets.fromLTRB(16, 4, 16, 8), child: Text(context.t('Popular localities', 'लोकप्रिय मोहल्ले'), style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold))),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Wrap(spacing: 8, runSpacing: 8, children: popular.map((l) => ActionChip(avatar: const Icon(Icons.place_outlined, size: 16), label: Text(context.nm(l.name, l.nameHi)), onPressed: () => widget.onSearch({'locality': [l.slug]}))).toList()),
            ),
          ],
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
            child: Card(
              child: ListTile(
                contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                leading: const CircleAvatar(backgroundColor: Brand.tealLight, child: Icon(Icons.support_agent, color: Brand.teal)),
                title: Text(context.t('Need help?', 'मदद चाहिए?'), style: const TextStyle(fontWeight: FontWeight.bold)),
                subtitle: Text(context.t('Chat with us on WhatsApp or send us a message. We reply in Hindi or English.', 'व्हाट्सऐप पर बात करें या हमें संदेश भेजें। हम हिंदी या अंग्रेज़ी में जवाब देते हैं।')),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const HelpScreen())),
              ),
            ),
          ),
          const Padding(padding: EdgeInsets.fromLTRB(16, 8, 16, 0), child: SuggestionCard()),
          Padding(
            padding: EdgeInsets.all(16),
            child: Card(child: Padding(padding: EdgeInsets.all(16), child: Text(context.t('🛡️  Never pay a token or deposit before visiting and meeting the owner. A Verified badge confirms identity only.', '🛡️  जगह देखे और मालिक से मिले बिना कभी टोकन या डिपॉज़िट न दें। \'सत्यापित\' बैज सिर्फ़ पहचान की पुष्टि करता है।'), style: TextStyle(color: Color(0xFF374151))))),
          ),
        ]),
      ),
    );
  }
}
