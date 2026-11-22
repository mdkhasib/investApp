import 'package:intl/intl.dart';

final _money = NumberFormat.decimalPatternDigits(locale: 'en_IN', decimalDigits: 2);

num toNum(dynamic v) {
  if (v == null) return 0;
  if (v is num) return v;
  return num.tryParse(v.toString()) ?? 0;
}

/// Taka amount in the South Asian grouping (1,00,000.00); ".00" is dropped.
String money(dynamic v) {
  final s = _money.format(toNum(v));
  return s.endsWith('.00') ? s.substring(0, s.length - 3) : s;
}

String percent(dynamic v, {int digits = 1}) {
  if (v == null) return '-';
  return '${toNum(v).toStringAsFixed(digits)}%';
}

String dateText(dynamic iso) {
  if (iso == null) return '-';
  final d = DateTime.tryParse(iso.toString());
  return d == null ? iso.toString() : DateFormat('d MMM y').format(d.toLocal());
}

String ymd(DateTime d) => DateFormat('yyyy-MM-dd').format(d);

String monthLabel(String ym) {
  final d = DateTime.tryParse('$ym-01');
  return d == null ? ym : DateFormat('MMM yy').format(d);
}
