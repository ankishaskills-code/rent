import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/theme.dart';

void toast(BuildContext context, String msg, {bool error = false}) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(msg), backgroundColor: error ? Colors.red.shade700 : null, behavior: SnackBarBehavior.floating));
}

String errText(Object e) => e is ApiException ? e.message : 'Something went wrong. Please try again.';

class NetImage extends StatelessWidget {
  const NetImage(this.url, {super.key, this.fit = BoxFit.cover});
  final String? url;
  final BoxFit fit;
  @override
  Widget build(BuildContext context) {
    final placeholder = Container(color: const Color(0xFFF3F4F6), child: const Center(child: Icon(Icons.home_outlined, color: Color(0xFFD1D5DB), size: 40)));
    if (url == null) return placeholder;
    return CachedNetworkImage(imageUrl: url!, fit: fit, placeholder: (_, _) => placeholder, errorWidget: (_, _, _) => placeholder);
  }
}

class EmptyState extends StatelessWidget {
  const EmptyState({super.key, required this.icon, required this.title, this.text, this.action});
  final IconData icon;
  final String title;
  final String? text;
  final Widget? action;
  @override
  Widget build(BuildContext context) => Center(
        child: Padding(
          padding: const EdgeInsets.all(32),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            CircleAvatar(radius: 28, backgroundColor: Brand.tealLight, child: Icon(icon, color: Brand.teal)),
            const SizedBox(height: 12),
            Text(title, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.bold), textAlign: TextAlign.center),
            if (text != null) ...[const SizedBox(height: 6), Text(text!, textAlign: TextAlign.center, style: const TextStyle(color: Brand.muted))],
            if (action != null) ...[const SizedBox(height: 16), action!],
          ]),
        ),
      );
}

class Pill extends StatelessWidget {
  const Pill(this.text, {super.key, this.color, this.textColor});
  final String text;
  final Color? color, textColor;
  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
        decoration: BoxDecoration(color: color ?? const Color(0xFFF3F4F6), borderRadius: BorderRadius.circular(999)),
        child: Text(text, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: textColor ?? const Color(0xFF374151))),
      );
}

List<String> facts(PropertyCard p) => [
      if (p.bedrooms != null) '${p.bedrooms} BHK' else p.categoryName,
      if (p.isPg) (p.bedsAvailable ?? 0) > 0 ? '${p.bedsAvailable} beds free' : 'Full',
      if (p.furnishing != null) furnishingLabel[p.furnishing] ?? p.furnishing!,
      if (p.genderPref != 'any') p.genderPref == 'male' ? 'Boys' : 'Girls',
    ];

class PropertyTile extends StatelessWidget {
  const PropertyTile(this.p, {super.key, required this.onTap});
  final PropertyCard p;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          AspectRatio(
            aspectRatio: 16 / 10,
            child: Stack(fit: StackFit.expand, children: [
              NetImage(p.thumbnail?.medium ?? p.thumbnail?.thumb),
              Positioned(left: 8, top: 8, child: Row(children: [
                if (p.featured) const Pill('Featured', color: Brand.amber, textColor: Brand.ink),
                if (!p.featured && p.premium) const Pill('Premium', color: Colors.black87, textColor: Colors.white),
                if (p.isPg && (p.bedsAvailable ?? 0) == 0) const Padding(padding: EdgeInsets.only(left: 4), child: Pill('Full', color: Colors.red, textColor: Colors.white)),
              ])),
            ]),
          ),
          Padding(
            padding: const EdgeInsets.all(12),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Text.rich(TextSpan(children: [
                  if (p.isPg) const TextSpan(text: 'from ', style: TextStyle(fontSize: 12, color: Brand.muted)),
                  TextSpan(text: inr(p.rent), style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                  TextSpan(text: p.isPg ? '/bed' : '/mo', style: const TextStyle(fontSize: 12, color: Brand.muted)),
                ])),
                const Spacer(),
                if (p.verifiedOwner) const Row(children: [Icon(Icons.verified_user_outlined, size: 14, color: Brand.teal), SizedBox(width: 2), Text('Verified', style: TextStyle(fontSize: 12, color: Brand.teal, fontWeight: FontWeight.w600))]),
              ]),
              const SizedBox(height: 2),
              Text(p.title, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w600)),
              const SizedBox(height: 2),
              Row(children: [const Icon(Icons.place_outlined, size: 14, color: Brand.muted), const SizedBox(width: 2), Expanded(child: Text('${p.locality}, ${p.city}', style: const TextStyle(color: Brand.muted, fontSize: 13), overflow: TextOverflow.ellipsis))]),
              const SizedBox(height: 8),
              Wrap(spacing: 6, runSpacing: 6, children: facts(p).take(4).map((f) => Pill(f)).toList()),
            ]),
          ),
        ]),
      ),
    );
  }
}

class StatusChip extends StatelessWidget {
  const StatusChip(this.status, {super.key});
  final String status;
  @override
  Widget build(BuildContext context) {
    final good = {'active', 'confirmed', 'captured', 'accepted', 'verified', 'responded', 'completed'}.contains(status);
    final bad = {'rejected', 'suspended', 'failed', 'spam', 'cancelled', 'expired'}.contains(status);
    return Pill(status.replaceAll('_', ' '),
        color: good ? const Color(0xFFDCFCE7) : bad ? const Color(0xFFFEE2E2) : const Color(0xFFFEF3C7),
        textColor: good ? const Color(0xFF166534) : bad ? const Color(0xFF991B1B) : const Color(0xFF92400E));
  }
}
