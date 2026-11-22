// Not a real test: renders the app logo to PNG files used by flutter_launcher_icons.
//   flutter test test_live/make_icons_test.dart
import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter_test/flutter_test.dart';
import 'package:investor_app/core/logo.dart';

Future<void> render(String path, LogoPainter painter, {int size = 1024}) async {
  final recorder = ui.PictureRecorder();
  final canvas = ui.Canvas(recorder);
  painter.paint(canvas, ui.Size(size.toDouble(), size.toDouble()));
  final image = await recorder.endRecording().toImage(size, size);
  final data = await image.toByteData(format: ui.ImageByteFormat.png);
  File(path)
    ..createSync(recursive: true)
    ..writeAsBytesSync(data!.buffer.asUint8List());
}

void main() {
  testWidgets('render logo PNGs', (t) async {
    await t.runAsync(() async {
      await render('assets/icon/logo.png', const LogoPainter());
      await render('assets/icon/logo_square.png', const LogoPainter(rounded: false));
      await render('assets/icon/logo_foreground.png', const LogoPainter(background: false, artScale: 0.62));
    });
    expect(File('assets/icon/logo.png').lengthSync(), greaterThan(5000));
  });
}
