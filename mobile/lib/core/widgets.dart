import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import 'api.dart';
import 'fmt.dart';
import 'l10n.dart';
import 'state.dart';

const kGreen = Color(0xFF0F7B4F);

ApiClient apiOf(BuildContext c) => Provider.of<AppState>(c, listen: false).api;

void toast(BuildContext c, String msg, {bool error = false}) {
  ScaffoldMessenger.of(c)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(msg), backgroundColor: error ? Colors.red.shade700 : null));
}

/// Runs [job], shows any error as a snackbar and returns whether it succeeded.
Future<bool> guarded(BuildContext c, Future<void> Function() job) async {
  try {
    await job();
    return true;
  } on ApiException catch (e) {
    if (c.mounted) toast(c, e.message, error: true);
  } catch (e) {
    if (c.mounted) toast(c, e.toString(), error: true);
  }
  return false;
}

Color riskColor(String? level) => switch (level) {
      'low' => Colors.green.shade700,
      'medium' => Colors.orange.shade800,
      'high' => Colors.deepOrange.shade700,
      'very_high' => Colors.red.shade800,
      _ => Colors.blueGrey,
    };

Color statusColor(String? s) => switch (s) {
      'paid' => Colors.green.shade700,
      'late' => Colors.orange.shade800,
      'partial' => Colors.amber.shade800,
      'overdue' => Colors.deepOrange.shade700,
      'missed' => Colors.red.shade800,
      _ => Colors.blueGrey,
    };

class Pill extends StatelessWidget {
  const Pill(this.text, this.color, {super.key});
  final String text;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
        decoration: BoxDecoration(color: color.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(99)),
        child: Text(text, style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w600)),
      );
}

class RiskPill extends StatelessWidget {
  const RiskPill(this.level, {super.key});
  final String? level;

  @override
  Widget build(BuildContext context) => Pill(context.tr('risk_${level ?? 'unrated'}'), riskColor(level));
}

class StatusPill extends StatelessWidget {
  const StatusPill(this.status, {super.key});
  final String? status;

  @override
  Widget build(BuildContext context) => Pill(context.tr('status_${status ?? 'upcoming'}'), statusColor(status));
}

class StatCard extends StatelessWidget {
  const StatCard(this.label, this.value, {super.key, this.sub, this.color, this.icon});
  final String label;
  final String value;
  final String? sub;
  final Color? color;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    final c = color ?? Theme.of(context).colorScheme.primary;
    return Card(
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            if (icon != null) ...[Icon(icon, size: 16, color: c), const SizedBox(width: 4)],
            Expanded(child: Text(label, style: Theme.of(context).textTheme.bodySmall, maxLines: 1, overflow: TextOverflow.ellipsis)),
          ]),
          const SizedBox(height: 6),
          FittedBox(fit: BoxFit.scaleDown, alignment: Alignment.centerLeft, child: Text(value, style: TextStyle(fontSize: 19, fontWeight: FontWeight.w700, color: c))),
          if (sub != null) Text(sub!, style: Theme.of(context).textTheme.bodySmall),
        ]),
      ),
    );
  }
}

/// Two-column grid of stat cards that does not need a fixed height.
class StatGrid extends StatelessWidget {
  const StatGrid(this.cards, {super.key});
  final List<Widget> cards;

  @override
  Widget build(BuildContext context) {
    final rows = <Widget>[];
    for (var i = 0; i < cards.length; i += 2) {
      rows.add(Padding(
        padding: const EdgeInsets.only(bottom: 8),
        child: IntrinsicHeight(
          child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Expanded(child: cards[i]),
            const SizedBox(width: 8),
            Expanded(child: i + 1 < cards.length ? cards[i + 1] : const SizedBox()),
          ]),
        ),
      ));
    }
    return Column(children: rows);
  }
}

class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key, this.trailing});
  final String text;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(0, 14, 0, 6),
        child: Row(children: [
          Expanded(child: Text(text, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700))),
          ?trailing,
        ]),
      );
}

class EmptyState extends StatelessWidget {
  const EmptyState(this.text, {super.key, this.icon = Icons.inbox_outlined});
  final String text;
  final IconData icon;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.all(32),
        child: Center(child: Column(mainAxisSize: MainAxisSize.min, children: [Icon(icon, size: 44, color: Colors.black26), const SizedBox(height: 8), Text(text, textAlign: TextAlign.center, style: const TextStyle(color: Colors.black54))])),
      );
}

/// Loads data once, shows a spinner / error with retry, and lets the child reload.
///
/// A reload keeps showing the current content (and the selected tab) until the new data arrives,
/// so the screen never flashes to a spinner. Set [standalone] when the loader is a whole screen: its
/// loading / error states then get an app bar with a back button, so the user is never stuck.
class Loader extends StatefulWidget {
  const Loader({super.key, required this.load, required this.builder, this.standalone = false});
  final Future<dynamic> Function() load;
  final Widget Function(BuildContext context, dynamic data, Future<void> Function() reload) builder;
  final bool standalone;

  @override
  State<Loader> createState() => _LoaderState();
}

class _LoaderState extends State<Loader> {
  dynamic _data;
  Object? _error;
  bool _loaded = false;
  int _ticket = 0;

  @override
  void initState() {
    super.initState();
    _fetch();
  }

  Future<void> _fetch() async {
    final ticket = ++_ticket;
    try {
      final d = await widget.load();
      if (!mounted || ticket != _ticket) return;
      setState(() {
        _data = d;
        _error = null;
        _loaded = true;
      });
    } catch (e) {
      if (!mounted || ticket != _ticket) return;
      if (_loaded) {
        // keep the old content and just tell the user the refresh failed
        toast(context, e.toString(), error: true);
      } else {
        setState(() => _error = e);
      }
    }
  }

  Future<void> _reload() async {
    if (!_loaded) {
      setState(() => _error = null);
    }
    await _fetch();
  }

  Widget _wrap(Widget child) => widget.standalone ? Scaffold(appBar: AppBar(), body: child) : child;

  @override
  Widget build(BuildContext context) {
    if (_loaded) return widget.builder(context, _data, _reload);
    if (_error != null) {
      return _wrap(Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Text(_error.toString(), textAlign: TextAlign.center),
            const SizedBox(height: 12),
            FilledButton.tonal(onPressed: _reload, child: Text(context.tr('retry'))),
          ]),
        ),
      ));
    }
    return _wrap(const Center(child: CircularProgressIndicator()));
  }
}

class BusyButton extends StatefulWidget {
  const BusyButton({super.key, required this.label, required this.onPressed, this.tonal = false, this.icon});
  final String label;
  final Future<void> Function() onPressed;
  final bool tonal;
  final IconData? icon;

  @override
  State<BusyButton> createState() => _BusyButtonState();
}

class _BusyButtonState extends State<BusyButton> {
  bool _busy = false;

  Future<void> _go() async {
    setState(() => _busy = true);
    try {
      await widget.onPressed();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final child = _busy
        ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
        : Row(mainAxisSize: MainAxisSize.min, children: [if (widget.icon != null) ...[Icon(widget.icon, size: 18), const SizedBox(width: 6)], Text(widget.label)]);
    return widget.tonal ? FilledButton.tonal(onPressed: _busy ? null : _go, child: child) : FilledButton(onPressed: _busy ? null : _go, child: child);
  }
}

/// Keeps only digits (Bangla digits are converted to 0-9) plus the characters in [extra].
/// Thousands separators, spaces and currency signs typed by the user are dropped, so "1,00,000" or "১০০০০" parse correctly.
class DigitsFormatter extends TextInputFormatter {
  const DigitsFormatter({this.extra = ''});
  final String extra;
  static const _bangla = '০১২৩৪৫৬৭৮৯';

  @override
  TextEditingValue formatEditUpdate(TextEditingValue oldValue, TextEditingValue newValue) {
    final out = StringBuffer();
    var dotSeen = false;
    for (final ch in newValue.text.split('')) {
      final i = _bangla.indexOf(ch);
      if (i >= 0) {
        out.write(i);
      } else if (RegExp(r'[0-9]').hasMatch(ch)) {
        out.write(ch);
      } else if (ch == '.' && extra.contains('.') && !dotSeen) {
        dotSeen = true;
        out.write(ch);
      } else if (ch != '.' && extra.contains(ch)) {
        out.write(ch);
      }
    }
    final text = out.toString();
    if (text == newValue.text) return newValue;
    return TextEditingValue(text: text, selection: TextSelection.collapsed(offset: text.length));
  }
}

/// A labelled text field with the usual keyboard for money / numbers.
class Field extends StatelessWidget {
  const Field(this.controller, this.label, {super.key, this.number = false, this.decimal = true, this.required = false, this.lines = 1, this.obscure = false, this.phone = false, this.suffix});
  final TextEditingController controller;
  final String label;
  final bool number;
  final bool decimal;
  final bool required;
  final int lines;
  final bool obscure;
  final bool phone;
  final String? suffix;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: TextFormField(
          controller: controller,
          maxLines: obscure ? 1 : lines,
          obscureText: obscure,
          keyboardType: phone ? TextInputType.phone : number ? TextInputType.numberWithOptions(decimal: decimal) : (lines > 1 ? TextInputType.multiline : TextInputType.text),
          inputFormatters: phone ? const [DigitsFormatter(extra: '+')] : (number ? [DigitsFormatter(extra: decimal ? '.' : '')] : null),
          decoration: InputDecoration(labelText: label, suffixText: suffix, border: const OutlineInputBorder()),
          validator: required ? (v) => (v == null || v.trim().isEmpty) ? context.tr('required') : null : null,
        ),
      );
}

class DateField extends StatelessWidget {
  const DateField({super.key, required this.label, required this.value, required this.onChanged, this.first, this.last});
  final String label;
  final DateTime value;
  final ValueChanged<DateTime> onChanged;
  final DateTime? first;
  final DateTime? last;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: InkWell(
          onTap: () async {
            final d = await showDatePicker(context: context, initialDate: value, firstDate: first ?? DateTime(2000), lastDate: last ?? DateTime(2100));
            if (d != null) onChanged(d);
          },
          child: InputDecorator(
            decoration: InputDecoration(labelText: label, border: const OutlineInputBorder(), suffixIcon: const Icon(Icons.calendar_today, size: 18)),
            child: Text(dateText(ymd(value))),
          ),
        ),
      );
}

/// Picks a file and returns its local path, or null if cancelled.
Future<String?> pickFilePath({bool imagesOnly = false}) async {
  final f = await FilePicker.pickFile(type: imagesOnly ? FileType.image : FileType.custom, allowedExtensions: imagesOnly ? null : const ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx']);
  return f?.path;
}

Future<List<String>> pickManyPaths() async {
  final files = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: const ['jpg', 'jpeg', 'png', 'pdf']);
  return files.map((f) => f.path).whereType<String>().toList();
}
