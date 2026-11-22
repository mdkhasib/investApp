import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/l10n.dart';
import '../core/logo.dart';
import '../core/state.dart';
import '../core/widgets.dart';

class AuthScreen extends StatefulWidget {
  const AuthScreen({super.key});

  @override
  State<AuthScreen> createState() => _AuthScreenState();
}

class _AuthScreenState extends State<AuthScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _phone = TextEditingController();
  final _pass = TextEditingController();
  bool _register = false;

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    final s = context.read<AppState>();
    await guarded(context, () => _register ? s.register(_name.text.trim(), _phone.text.trim(), _pass.text) : s.login(_phone.text.trim(), _pass.text));
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Form(
                key: _form,
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  const Center(child: LogoMark(size: 84)),
                  const SizedBox(height: 10),
                  Text(context.tr('app_name'), textAlign: TextAlign.center, style: Theme.of(context).textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w800)),
                  const SizedBox(height: 18),
                  const ServerStatus(),
                  const SizedBox(height: 18),
                  if (_register) Field(_name, context.tr('name'), required: true),
                  Field(_phone, context.tr('phone'), phone: true, required: true),
                  Field(_pass, context.tr('password'), obscure: true, required: true),
                  BusyButton(label: context.tr(_register ? 'register' : 'login'), onPressed: _submit),
                  TextButton(onPressed: () => setState(() => _register = !_register), child: Text(context.tr(_register ? 'have_account' : 'no_account'))),
                  const SizedBox(height: 8),
                  Center(
                    child: SegmentedButton<String>(
                      segments: const [ButtonSegment(value: 'bn', label: Text('বাংলা')), ButtonSegment(value: 'en', label: Text('English'))],
                      selected: {s.lang},
                      onSelectionChanged: (v) => s.setLang(v.first),
                    ),
                  ),
                ]),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Shows whether the app can reach its server, where the address came from, and lets the user fix it.
class ServerStatus extends StatefulWidget {
  const ServerStatus({super.key});

  @override
  State<ServerStatus> createState() => _ServerStatusState();
}

class _ServerStatusState extends State<ServerStatus> {
  bool? _ok; // null while checking
  String _checkedUrl = '';

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _check());
  }

  Future<void> _check() async {
    final s = context.read<AppState>();
    setState(() => _ok = null);
    final url = s.baseUrl;
    final ok = await s.pingServer();
    if (mounted) {
      setState(() {
        _ok = ok;
        _checkedUrl = url;
      });
    }
  }

  Future<void> _edit() async {
    final s = context.read<AppState>();
    final c = TextEditingController(text: s.baseUrl);
    final choice = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(ctx.tr('server')),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          TextField(controller: c, keyboardType: TextInputType.url, decoration: const InputDecoration(border: OutlineInputBorder())),
          const SizedBox(height: 8),
          Text(ctx.tr('server_help_body'), style: const TextStyle(fontSize: 12, color: Colors.black54)),
        ]),
        actions: [
          if (s.serverSource == 'manual') TextButton(onPressed: () => Navigator.pop(ctx, 'reset'), child: Text(ctx.tr('server_reset'))),
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text(ctx.tr('cancel'))),
          FilledButton(onPressed: () => Navigator.pop(ctx, 'save'), child: Text(ctx.tr('save'))),
        ],
      ),
    );
    if (choice == 'save') await s.setBaseUrl(c.text);
    if (choice == 'reset') await s.resetServer();
    if (choice != null) _check();
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    final stale = _checkedUrl.isNotEmpty && _checkedUrl != s.baseUrl;
    final ok = stale ? null : _ok;
    final color = ok == null ? Colors.blueGrey : (ok ? Colors.green.shade700 : Colors.red.shade700);
    final host = Uri.tryParse(s.baseUrl)?.authority ?? s.baseUrl;
    return Card(
      margin: EdgeInsets.zero,
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: _edit,
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Row(children: [
            ok == null ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2)) : Icon(ok ? Icons.check_circle : Icons.error_outline, color: color),
            const SizedBox(width: 10),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(context.tr(ok == null ? 'server_checking' : (ok ? 'server_ok' : 'server_bad')), style: TextStyle(fontWeight: FontWeight.w700, color: color)),
                Text(host, style: Theme.of(context).textTheme.bodySmall, overflow: TextOverflow.ellipsis),
                Text(context.tr('server_${s.serverSource == 'website' ? 'auto' : s.serverSource}'), style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Colors.black45)),
                if (ok == false) Text(context.tr('server_help_body'), style: const TextStyle(fontSize: 12, color: Colors.black54)),
              ]),
            ),
            Column(children: [
              IconButton(visualDensity: VisualDensity.compact, tooltip: context.tr('check_again'), icon: const Icon(Icons.refresh), onPressed: _check),
              IconButton(visualDensity: VisualDensity.compact, tooltip: context.tr('change_address'), icon: const Icon(Icons.edit_outlined), onPressed: _edit),
            ]),
          ]),
        ),
      ),
    );
  }
}
