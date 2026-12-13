import 'package:flutter/material.dart';

import '../core/theme.dart';

/// RentMyGhar logo: teal tile with a white house and an amber keyhole door,
/// followed by the wordmark "RentMyGhar". Drawn in code, so no image asset.
class BrandLogo extends StatelessWidget {
  const BrandLogo({super.key, this.size = 30, this.showName = true});
  final double size;
  final bool showName;

  @override
  Widget build(BuildContext context) {
    final mark = SizedBox.square(dimension: size, child: const CustomPaint(painter: _MarkPainter()));
    if (!showName) return Semantics(label: 'RentMyGhar', child: mark);
    return Semantics(
      label: 'RentMyGhar',
      excludeSemantics: true,
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        mark,
        const SizedBox(width: 8),
        Text.rich(
          TextSpan(children: [
            TextSpan(text: 'RentMy', style: TextStyle(color: Brand.tealDark)),
            TextSpan(text: 'Ghar', style: TextStyle(color: Brand.teal)),
          ]),
          style: TextStyle(fontWeight: FontWeight.w800, fontSize: size * 0.62, letterSpacing: -0.3),
        ),
      ]),
    );
  }
}

class _MarkPainter extends CustomPainter {
  const _MarkPainter();

  @override
  void paint(Canvas canvas, Size size) {
    canvas.scale(size.width / 64);
    canvas.drawRRect(RRect.fromRectAndRadius(const Rect.fromLTWH(0, 0, 64, 64), const Radius.circular(15)),
        Paint()..color = const Color(0xFF0F766E));
    final house = Path()
      ..moveTo(32, 10.5)
      ..lineTo(54, 29.5)
      ..lineTo(48, 29.5)
      ..lineTo(48, 50)
      ..arcToPoint(const Offset(45, 53), radius: const Radius.circular(3))
      ..lineTo(19, 53)
      ..arcToPoint(const Offset(16, 50), radius: const Radius.circular(3))
      ..lineTo(16, 29.5)
      ..lineTo(10, 29.5)
      ..close();
    final white = Paint()..color = Colors.white;
    canvas.drawPath(house, white);
    canvas.drawPath(house, Paint()
      ..color = Colors.white
      ..style = PaintingStyle.stroke
      ..strokeWidth = 2
      ..strokeJoin = StrokeJoin.round);
    final amber = Paint()..color = const Color(0xFFF59E0B);
    canvas.drawCircle(const Offset(32, 35.5), 5.2, amber);
    canvas.drawPath(
        Path()
          ..moveTo(29.4, 38.5)
          ..lineTo(27.8, 47.5)
          ..lineTo(36.2, 47.5)
          ..lineTo(34.6, 38.5)
          ..close(),
        amber);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}
