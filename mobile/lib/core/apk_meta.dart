import 'dart:convert';
import 'dart:io';
import 'dart:math';
import 'dart:typed_data';

import 'package:flutter/services.dart';

/// ID of the key/value pair the website writes into the APK Signing Block when someone downloads the app.
/// The pair carries JSON such as {"api":"https://example.com/api/v1","site":"https://example.com"}.
/// Android ignores unknown pairs, so the APK signature stays valid.
const apkMetaId = 0x1A2B3C4D;

const _eocdSignature = 0x06054b50;
const _blockMagic = 'APK Sig Block 42';

/// Reads the website-injected settings from an APK file, or null when the file has none.
Map<String, dynamic>? readApkMetaFromFile(String path) {
  final file = File(path);
  if (!file.existsSync()) return null;
  final f = file.openSync();
  try {
    final length = f.lengthSync();
    final tailLength = min(length, 65557);
    f.setPositionSync(length - tailLength);
    final tail = f.readSync(tailLength);
    final bd = ByteData.sublistView(tail);

    var eocd = -1;
    for (var i = tailLength - 22; i >= 0; i--) {
      if (bd.getUint32(i, Endian.little) == _eocdSignature && i + 22 + bd.getUint16(i + 20, Endian.little) == tailLength) {
        eocd = i;
        break;
      }
    }
    if (eocd < 0) return null;

    final cdOffset = bd.getUint32(eocd + 16, Endian.little);
    if (cdOffset < 32) return null;
    f.setPositionSync(cdOffset - 24);
    final footer = f.readSync(24);
    if (ascii.decode(footer.sublist(8), allowInvalid: true) != _blockMagic) return null;

    final blockSize = ByteData.sublistView(footer).getUint64(0, Endian.little);
    final start = cdOffset - blockSize - 8;
    if (start < 0 || blockSize < 24) return null;
    f.setPositionSync(start + 8);
    final pairs = f.readSync(blockSize - 24);
    final pd = ByteData.sublistView(pairs);

    var pos = 0;
    while (pos + 12 <= pairs.length) {
      final pairLength = pd.getUint64(pos, Endian.little);
      final id = pd.getUint32(pos + 8, Endian.little);
      if (pairLength < 4 || pos + 8 + pairLength > pairs.length) return null;
      if (id == apkMetaId) {
        final value = pairs.sublist(pos + 12, pos + 8 + pairLength);
        final decoded = jsonDecode(utf8.decode(value));
        return decoded is Map ? Map<String, dynamic>.from(decoded) : null;
      }
      pos += 8 + pairLength;
    }
    return null;
  } catch (_) {
    return null;
  } finally {
    f.closeSync();
  }
}

/// The settings baked into the installed app by the website (Android only), or null.
Future<Map<String, dynamic>?> readInstalledApkMeta() async {
  if (!Platform.isAndroid) return null;
  try {
    final path = await const MethodChannel('investor/apk').invokeMethod<String>('apkPath');
    return path == null ? null : readApkMetaFromFile(path);
  } catch (_) {
    return null;
  }
}
