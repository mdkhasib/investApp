import 'package:flutter_test/flutter_test.dart';
import 'package:investor_app/core/apk_meta.dart';

void main() {
  test('reads the server address the website wrote into an APK (made by the PHP injector)', () {
    final meta = readApkMetaFromFile('test/fixtures/injected.apk');
    expect(meta, isNotNull);
    expect(meta!['api'], 'https://invest.example.com/api/v1');
    expect(meta['abi'], 'arm64');
  });

  test('an APK that was not personalised, or a missing file, gives null', () {
    expect(readApkMetaFromFile('test/fixtures/plain.apk'), isNull);
    expect(readApkMetaFromFile('test/fixtures/nope.apk'), isNull);
  });
}
