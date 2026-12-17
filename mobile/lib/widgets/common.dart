import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../state/app_state.dart';

void toast(BuildContext context, String msg, {bool error = false}) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(msg), backgroundColor: error ? Colors.red.shade700 : null, behavior: SnackBarBehavior.floating));
}

String errText(Object e, {bool hi = false}) => e is ApiException ? e.message : (hi ? 'कुछ गड़बड़ हो गई। कृपया फिर कोशिश करें।' : 'Something went wrong. Please try again.');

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

List<String> facts(PropertyCard p, {bool hi = false}) => [
      if (p.bedrooms != null) '${p.bedrooms} BHK' else (hi ? p.categoryNameHi ?? p.categoryName : p.categoryName),
      if (p.isPg) (p.bedsAvailable ?? 0) > 0 ? (hi ? '${p.bedsAvailable} बेड खाली' : '${p.bedsAvailable} beds free') : (hi ? 'भरा हुआ' : 'Full'),
      if (p.furnishing != null) furnishingText(p.furnishing, hi),
      if (p.genderPref != 'any') p.genderPref == 'male' ? (hi ? 'लड़के' : 'Boys') : (hi ? 'लड़कियाँ' : 'Girls'),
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
                if (p.featured) Pill(context.t('Featured', 'फ़ीचर्ड'), color: Brand.amber, textColor: Brand.ink),
                if (!p.featured && p.premium) Pill(context.t('Premium', 'प्रीमियम'), color: Colors.black87, textColor: Colors.white),
                if (p.isPg && (p.bedsAvailable ?? 0) == 0) Padding(padding: const EdgeInsets.only(left: 4), child: Pill(context.t('Full', 'भरा हुआ'), color: Colors.red, textColor: Colors.white)),
              ])),
            ]),
          ),
          Padding(
            padding: const EdgeInsets.all(12),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Expanded(child: Text.rich(maxLines: 1, overflow: TextOverflow.ellipsis, TextSpan(children: [
                  if (p.isPg) TextSpan(text: context.t('from ', 'शुरुआत '), style: const TextStyle(fontSize: 12, color: Brand.muted)),
                  TextSpan(text: p.forSale ? inrShort(p.rent, hi: context.hi) : inr(p.rent), style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                  TextSpan(text: p.forSale ? context.t(' · for sale', ' · बिक्री') : p.isPg ? context.t('/bed', '/बेड') : context.t('/mo', '/महीना'), style: const TextStyle(fontSize: 12, color: Brand.muted)),
                ]))),
                if (p.verifiedOwner) Row(children: [const Icon(Icons.verified_user_outlined, size: 14, color: Brand.teal), const SizedBox(width: 2), Text(context.t('Verified', 'सत्यापित'), style: const TextStyle(fontSize: 12, color: Brand.teal, fontWeight: FontWeight.w600))]),
              ]),
              const SizedBox(height: 2),
              Text(p.title, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w600)),
              const SizedBox(height: 2),
              Row(children: [const Icon(Icons.place_outlined, size: 14, color: Brand.muted), const SizedBox(width: 2), Expanded(child: Text('${context.nm(p.locality, p.localityHi)}, ${context.nm(p.city, p.cityHi)}', style: const TextStyle(color: Brand.muted, fontSize: 13), overflow: TextOverflow.ellipsis))]),
              const SizedBox(height: 8),
              Wrap(spacing: 6, runSpacing: 6, children: facts(p, hi: context.hi).take(4).map((f) => Pill(f)).toList()),
            ]),
          ),
        ]),
      ),
    );
  }
}

const statusHi = {
  'active': 'सक्रिय', 'confirmed': 'पक्का', 'captured': 'भुगतान हुआ', 'accepted': 'स्वीकार', 'verified': 'सत्यापित', 'responded': 'जवाब मिला', 'ready': 'तैयार', 'completed': 'पूरा',
  'pending': 'बाकी', 'requested': 'अनुरोध भेजा', 'new': 'नया', 'rescheduled': 'समय बदला', 'processing': 'प्रक्रिया में', 'created': 'बनाया गया', 'open': 'खुला', 'draft': 'ड्राफ़्ट',
  'rejected': 'अस्वीकार', 'suspended': 'निलंबित', 'failed': 'असफल', 'spam': 'स्पैम', 'cancelled': 'रद्द', 'expired': 'समाप्त',
  'paused': 'रुका हुआ', 'rented': 'किराये पर गई', 'closed': 'बंद', 'declined': 'मना किया', 'sold_out': 'भरा हुआ',
};

class StatusChip extends StatelessWidget {
  const StatusChip(this.status, {super.key});
  final String status;
  @override
  Widget build(BuildContext context) {
    final good = {'active', 'confirmed', 'captured', 'accepted', 'verified', 'responded', 'completed'}.contains(status);
    final bad = {'rejected', 'suspended', 'failed', 'spam', 'cancelled', 'expired'}.contains(status);
    return Pill(context.hi ? (statusHi[status] ?? status.replaceAll('_', ' ')) : status.replaceAll('_', ' '),
        color: good ? const Color(0xFFDCFCE7) : bad ? const Color(0xFFFEE2E2) : const Color(0xFFFEF3C7),
        textColor: good ? const Color(0xFF166534) : bad ? const Color(0xFF991B1B) : const Color(0xFF92400E));
  }
}

/// English | हिंदी switch (saved on the phone; the whole app changes at once).
class LanguageSwitch extends StatelessWidget {
  const LanguageSwitch({super.key});
  @override
  Widget build(BuildContext context) {
    final app = AppScope.of(context);
    return SegmentedButton<bool>(
      showSelectedIcon: false,
      segments: const [ButtonSegment(value: false, label: Text('English')), ButtonSegment(value: true, label: Text('हिंदी'))],
      selected: {app.hindi},
      onSelectionChanged: (v) => app.setHindi(v.first),
    );
  }
}

/// Asked once, on first launch: which language should the app use?
Future<void> askLanguage(BuildContext context) async {
  final app = AppScope.read(context);
  final hi = await showDialog<bool>(
    context: context,
    barrierDismissible: false,
    builder: (d) => AlertDialog(
      title: const Text('Choose language / भाषा चुनें'),
      content: const Text('You can change it later in Profile → Settings.\nबाद में प्रोफ़ाइल → सेटिंग्स में बदल सकते हैं।'),
      actions: [
        OutlinedButton(onPressed: () => Navigator.pop(d, false), child: const Text('English')),
        FilledButton(onPressed: () => Navigator.pop(d, true), child: const Text('हिंदी')),
      ],
    ),
  );
  await app.setHindi(hi ?? false);
}
