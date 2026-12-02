import 'dart:async';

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
  String _role = 'investor';

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    final s = context.read<AppState>();
    Map<String, dynamic>? pending; // set when the phone number still has to be confirmed with a code
    final ok = await guarded(context, () async {
      pending = _register ? await s.register(_name.text.trim(), _phone.text.trim(), _pass.text, role: _role) : await s.login(_phone.text.trim(), _pass.text);
    });
    if (ok && pending != null && mounted) {
      Navigator.push(context, MaterialPageRoute(builder: (_) => OtpScreen(phone: pending!['phone'].toString(), challenge: pending!)));
    }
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
                  if (_register) ...[
                    Text(context.tr('acct_title'), style: const TextStyle(fontWeight: FontWeight.w700)),
                    const SizedBox(height: 8),
                    SegmentedButton<String>(
                      segments: [
                        ButtonSegment(value: 'investor', icon: const Icon(Icons.trending_up), label: Text(context.tr('acct_investor'))),
                        ButtonSegment(value: 'owner', icon: const Icon(Icons.storefront), label: Text(context.tr('acct_owner'))),
                      ],
                      selected: {_role},
                      onSelectionChanged: (v) => setState(() => _role = v.first),
                    ),
                    Padding(
                      padding: const EdgeInsets.fromLTRB(4, 6, 4, 14),
                      child: Text(context.tr(_role == 'owner' ? 'acct_owner_hint' : 'acct_investor_hint'), style: const TextStyle(fontSize: 12, color: Colors.black54)),
                    ),
                    Field(_name, context.tr('name'), required: true),
                  ],
                  Field(_phone, context.tr('phone'), phone: true, required: true),
                  Field(_pass, context.tr('password'), obscure: true, required: true),
                  BusyButton(label: context.tr(_register ? 'register' : 'login'), onPressed: _submit),
                  if (!_register)
                    TextButton(
                      onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => ForgotPasswordScreen(phone: _phone.text))),
                      child: Text(context.tr('forgot_password')),
                    ),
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

/// Asks for a phone number and sends a reset code.
class ForgotPasswordScreen extends StatefulWidget {
  const ForgotPasswordScreen({super.key, this.phone = ''});
  final String phone;

  @override
  State<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends State<ForgotPasswordScreen> {
  late final _phone = TextEditingController(text: widget.phone);
  final _form = GlobalKey<FormState>();

  Future<void> _send() async {
    if (!_form.currentState!.validate()) return;
    Map<String, dynamic>? r;
    final ok = await guarded(context, () async => r = await context.read<AppState>().forgotPassword(_phone.text.trim()));
    if (ok && r != null && mounted) {
      Navigator.push(context, MaterialPageRoute(builder: (_) => OtpScreen(phone: r!['phone'].toString(), challenge: r!, reset: true)));
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.tr('reset_title'))),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(24), children: [
          Text(context.tr('reset_help')),
          const SizedBox(height: 16),
          Field(_phone, context.tr('phone'), phone: true, required: true),
          BusyButton(label: context.tr('reset_send'), onPressed: _send),
        ]),
      ),
    );
  }
}

/// "Enter the 6-digit code we sent you". Used to confirm a new phone number and to reset a password.
class OtpScreen extends StatefulWidget {
  const OtpScreen({super.key, required this.phone, required this.challenge, this.reset = false});
  final String phone;
  final Map<String, dynamic> challenge;
  final bool reset;

  @override
  State<OtpScreen> createState() => _OtpScreenState();
}

class _OtpScreenState extends State<OtpScreen> {
  final _code = TextEditingController();
  final _pass = TextEditingController();
  Timer? _timer;
  int _left = 0;
  String? _devCode;

  @override
  void initState() {
    super.initState();
    _apply(widget.challenge);
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  void _apply(Map c) {
    _left = (c['resend_in'] as num?)?.toInt() ?? 60;
    _devCode = c['dev_code'] as String?;
    _timer?.cancel();
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) {
        t.cancel();
        return;
      }
      setState(() => _left = _left > 0 ? _left - 1 : 0);
      if (_left == 0) t.cancel();
    });
  }

  Future<void> _verify() async {
    final code = _code.text.trim();
    if (code.length != 6) return toast(context, context.tr('otp_code'), error: true);
    final s = context.read<AppState>();
    if (widget.reset) {
      if (_pass.text.length < 6) return toast(context, context.tr('new_password'), error: true);
      final nav = Navigator.of(context);
      if (await guarded(context, () => s.resetPassword(widget.phone, code, _pass.text))) {
        if (mounted) toast(context, context.tr('reset_done'));
        nav.popUntil((r) => r.isFirst);
      }
    } else {
      // Success signs the person in, which replaces this whole screen stack.
      await guarded(context, () => s.verifyOtp(widget.phone, code));
    }
  }

  Future<void> _resend() async {
    final s = context.read<AppState>();
    Map<String, dynamic>? r;
    final ok = await guarded(context, () async => r = await s.resendOtp(widget.phone, widget.reset ? 'reset' : 'verify'));
    if (ok && r != null && mounted) {
      setState(() => _apply(r!));
      toast(context, context.tr('otp_resent'));
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.tr(widget.reset ? 'reset_title' : 'otp_title'))),
      body: ListView(padding: const EdgeInsets.all(24), children: [
        const Icon(Icons.sms_outlined, size: 56, color: kGreen),
        const SizedBox(height: 12),
        Text('${context.tr('otp_sent')}\n${widget.phone}', textAlign: TextAlign.center, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
        const SizedBox(height: 20),
        if (_devCode != null)
          Card(
            color: Colors.amber.shade50,
            child: ListTile(
              leading: const Icon(Icons.bug_report_outlined),
              title: Text('${context.tr('otp_test_mode')} $_devCode'),
              trailing: TextButton(onPressed: () => setState(() => _code.text = _devCode!), child: Text(context.tr('otp_use'))),
            ),
          ),
        TextField(
          controller: _code,
          autofocus: true,
          maxLength: 6,
          textAlign: TextAlign.center,
          keyboardType: TextInputType.number,
          inputFormatters: const [DigitsFormatter()],
          style: const TextStyle(fontSize: 28, letterSpacing: 10, fontWeight: FontWeight.w700),
          decoration: InputDecoration(labelText: context.tr('otp_code'), border: const OutlineInputBorder(), counterText: ''),
          onSubmitted: (_) => _verify(),
        ),
        if (widget.reset) ...[
          const SizedBox(height: 12),
          Field(_pass, context.tr('new_password'), obscure: true),
        ],
        const SizedBox(height: 4),
        BusyButton(label: context.tr(widget.reset ? 'reset_title' : 'otp_verify'), onPressed: _verify),
        const SizedBox(height: 4),
        TextButton(onPressed: _left == 0 ? _resend : null, child: Text(_left == 0 ? context.tr('otp_resend') : '${context.tr('otp_resend_in')} ${_left}s')),
        TextButton(onPressed: () => Navigator.pop(context), child: Text(context.tr('otp_wrong_number'))),
      ]),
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
