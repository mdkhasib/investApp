import 'package:flutter/material.dart';

/// The Investor App mark: three rising bars with a gold growth arrow. Same geometry as
/// backend/public/images/logo.svg (a 512 x 512 design).
class LogoPainter extends CustomPainter {
  const LogoPainter({this.background = true, this.rounded = true, this.artScale = 1.0});

  /// Paint the green gradient tile behind the art.
  final bool background;

  /// Rounded corners on the tile (false = full square, used for the iOS icon).
  final bool rounded;

  /// Shrinks only the art (used for the adaptive Android icon foreground safe zone).
  final double artScale;

  @override
  void paint(Canvas canvas, Size size) {
    final s = size.width / 512;
    canvas.save();
    canvas.scale(s);

    if (background) {
      final rect = Rect.fromLTWH(0, 0, 512, 512);
      final paint = Paint()
        ..shader = const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF094D32), Color(0xFF19B96F)]).createShader(rect);
      canvas.drawRRect(RRect.fromRectAndRadius(rect, Radius.circular(rounded ? 116 : 0)), paint);
    }

    canvas.save();
    canvas.translate(256, 256);
    canvas.scale(artScale);
    canvas.translate(-256, -256);

    final white = Paint()..color = Colors.white;
    void bar(double x, double y, double h, double opacity) {
      canvas.drawRRect(RRect.fromRectAndRadius(Rect.fromLTWH(x, y, 70, h), const Radius.circular(20)), white..color = Colors.white.withValues(alpha: opacity));
    }

    bar(104, 316, 92, 0.5);
    bar(221, 256, 152, 0.78);
    bar(338, 184, 224, 1);

    final goldShader = const LinearGradient(begin: Alignment.bottomLeft, end: Alignment.topRight, colors: [Color(0xFFFFAA00), Color(0xFFFFE27A)]).createShader(const Rect.fromLTWH(100, 90, 320, 170));
    final line = Path()
      ..moveTo(110, 250)
      ..lineTo(212, 182)
      ..lineTo(270, 220)
      ..lineTo(368, 128);
    canvas.drawPath(
      line,
      Paint()
        ..shader = goldShader
        ..style = PaintingStyle.stroke
        ..strokeWidth = 28
        ..strokeCap = StrokeCap.round
        ..strokeJoin = StrokeJoin.round,
    );
    final head = Path()
      ..moveTo(338, 106)
      ..lineTo(412, 92)
      ..lineTo(400, 168)
      ..close();
    canvas.drawPath(head, Paint()..shader = goldShader);
    canvas.drawPath(
      head,
      Paint()
        ..shader = goldShader
        ..style = PaintingStyle.stroke
        ..strokeWidth = 14
        ..strokeJoin = StrokeJoin.round,
    );
    canvas.restore();
    canvas.restore();
  }

  @override
  bool shouldRepaint(covariant LogoPainter old) => old.background != background || old.rounded != rounded || old.artScale != artScale;
}

class LogoMark extends StatelessWidget {
  const LogoMark({super.key, this.size = 64});
  final double size;

  @override
  Widget build(BuildContext context) => SizedBox(width: size, height: size, child: const CustomPaint(painter: LogoPainter()));
}
