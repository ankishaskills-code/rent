import 'dart:async';

import 'package:flutter/material.dart';

import '../core/models.dart';
import '../core/theme.dart';
import '../state/app_state.dart';
import 'common.dart';

/// A sideways strip of listings for the home screen.
///
/// It loads its own pages: swiping to the end fetches the next page, and the last card opens the full list.
/// With `sort: random` and a seed the order is shuffled per visitor, while every page of the same seed
/// continues the same order (no repeats). It also glides forward on its own every few seconds, and stops
/// doing so for a while as soon as the person touches it.
class ListingCarousel extends StatefulWidget {
  const ListingCarousel({super.key, required this.title, required this.query, required this.onViewAll, required this.onOpen, this.autoMove = true});
  final String title;
  final Map<String, dynamic> query;
  final VoidCallback onViewAll;
  final void Function(PropertyCard) onOpen;
  final bool autoMove;

  @override
  State<ListingCarousel> createState() => _ListingCarouselState();
}

class _ListingCarouselState extends State<ListingCarousel> {
  static const cardWidth = 260.0, gap = 12.0, perPage = 8;
  static const moveEvery = Duration(seconds: 4), pauseAfterTouch = Duration(seconds: 10);

  final _scroll = ScrollController();
  final items = <PropertyCard>[];
  int page = 0, lastPage = 1;
  bool loading = false, loaded = false;
  DateTime _heldUntil = DateTime.fromMillisecondsSinceEpoch(0);
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() {
      if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 2 * (cardWidth + gap)) loadMore();
    });
    WidgetsBinding.instance.addPostFrameCallback((_) => loadMore());
    if (widget.autoMove) _timer = Timer.periodic(moveEvery, (_) => _tick());
  }

  @override
  void dispose() {
    _timer?.cancel();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> loadMore() async {
    if (loading || !mounted || page >= lastPage) return;
    setState(() => loading = true);
    try {
      final r = await AppScope.read(context).api.get('properties', {...widget.query, 'per_page': perPage, 'page': page + 1});
      final seen = items.map((p) => p.id).toSet();
      items.addAll((r['data'] as List).map((e) => PropertyCard.from(Map<String, dynamic>.from(e))).where((p) => !seen.contains(p.id)));
      page++;
      lastPage = (r['meta']?['last_page'] as int?) ?? page;
    } catch (_) {
      lastPage = page; // stop asking; the strip keeps what it has (or hides if empty)
    } finally {
      if (mounted) setState(() { loading = false; loaded = true; });
    }
  }

  void _tick() {
    if (!mounted || !_scroll.hasClients || items.length < 2 || loading) return;
    if (DateTime.now().isBefore(_heldUntil)) return;
    // Not on screen (another tab or a pushed page), or the phone asks for less motion: stay still.
    if (!TickerMode.valuesOf(context).enabled || !(ModalRoute.of(context)?.isCurrent ?? true) || MediaQuery.of(context).disableAnimations) return;
    final pos = _scroll.position;
    final atEnd = pos.pixels >= pos.maxScrollExtent - 4;
    final target = atEnd ? 0.0 : (pos.pixels + cardWidth + gap).clamp(0.0, pos.maxScrollExtent);
    _scroll.animateTo(target, duration: Duration(milliseconds: atEnd ? 900 : 600), curve: Curves.easeInOut);
  }

  bool _onScroll(ScrollNotification n) {
    // A finger on the strip: let the person browse in peace for a while.
    if ((n is ScrollStartNotification && n.dragDetails != null) || n is UserScrollNotification) {
      _heldUntil = DateTime.now().add(pauseAfterTouch);
    }
    return false;
  }

  @override
  Widget build(BuildContext context) {
    if (!loaded || items.isEmpty) return const SizedBox.shrink(); // nothing to show yet, or nothing at all
    final more = page < lastPage;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Padding(
        padding: const EdgeInsets.fromLTRB(16, 20, 8, 8),
        child: Row(children: [
          Expanded(child: Text(widget.title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold))),
          TextButton(onPressed: widget.onViewAll, child: Text(context.t('View all', 'सब देखें'))),
        ]),
      ),
      SizedBox(
        height: 330,
        child: NotificationListener<ScrollNotification>(
          onNotification: _onScroll,
          child: ListView.separated(
            controller: _scroll,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            scrollDirection: Axis.horizontal,
            itemCount: items.length + 1,
            separatorBuilder: (_, _) => const SizedBox(width: gap),
            itemBuilder: (_, i) {
              if (i < items.length) return SizedBox(width: cardWidth, child: PropertyTile(items[i], onTap: () => widget.onOpen(items[i])));
              // Last slot: a spinner while the next page loads, otherwise a card that opens the full list.
              if (more) return const SizedBox(width: 80, child: Center(child: CircularProgressIndicator()));
              return SizedBox(width: 150, child: Card(child: InkWell(
                onTap: widget.onViewAll,
                child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                  const CircleAvatar(backgroundColor: Brand.tealLight, child: Icon(Icons.arrow_forward, color: Brand.teal)),
                  const SizedBox(height: 10),
                  Text(context.t('View all', 'सब देखें'), style: const TextStyle(fontWeight: FontWeight.w700)),
                ]),
              )));
            },
          ),
        ),
      ),
    ]);
  }
}
