import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/fmt.dart';
import '../core/l10n.dart';
import '../core/widgets.dart';
import 'businesses.dart';
import 'groups.dart';

/// "My Investments": individual and group tabs.
class InvestmentsScreen extends StatelessWidget {
  const InvestmentsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: Text(context.tr('investments')),
          actions: [IconButton(tooltip: context.tr('invitations'), icon: const Icon(Icons.mail_outline), onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const InvitationsScreen())))],
          bottom: TabBar(tabs: [Tab(text: context.tr('individual')), Tab(text: context.tr('group'))]),
        ),
        floatingActionButton: FloatingActionButton(heroTag: null, 
          child: const Icon(Icons.add),
          onPressed: () => showModalBottomSheet<void>(
            context: context,
            builder: (ctx) => SafeArea(
              child: Column(mainAxisSize: MainAxisSize.min, children: [
                ListTile(
                  leading: const Icon(Icons.person_outline),
                  title: Text(ctx.tr('add_investment')),
                  onTap: () {
                    Navigator.pop(ctx);
                    Navigator.push(context, MaterialPageRoute(builder: (_) => const AddInvestmentScreen()));
                  },
                ),
                ListTile(
                  leading: const Icon(Icons.groups_outlined),
                  title: Text(ctx.tr('create_group')),
                  onTap: () {
                    Navigator.pop(ctx);
                    Navigator.push(context, MaterialPageRoute(builder: (_) => const GroupCreateScreen()));
                  },
                ),
              ]),
            ),
          ),
        ),
        body: TabBarView(children: [_List(type: 'individual'), _List(type: 'group')]),
      ),
    );
  }
}

class _List extends StatelessWidget {
  const _List({required this.type});
  final String type;

  @override
  Widget build(BuildContext context) {
    return Loader(
      load: () => apiOf(context).get('/investments', query: {'type': type}),
      builder: (context, d, reload) {
        final list = d['data'] as List;
        if (list.isEmpty) return EmptyState(context.tr('empty'));
        return RefreshIndicator(
          onRefresh: reload,
          child: ListView.builder(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 90),
            itemCount: list.length,
            itemBuilder: (c, i) {
              final p = list[i] as Map;
              final m = p['metrics'] as Map;
              final biz = p['business'] as Map?;
              return Card(
                child: ListTile(
                  onTap: () => Navigator.push(
                    context,
                    MaterialPageRoute(builder: (_) => p['kind'] == 'group' ? GroupDetailScreen(id: (p['group_id'] as num).toInt()) : InvestmentDetailScreen(id: (p['investment_id'] as num).toInt())),
                  ).then((_) => reload()),
                  title: Text(p['title'].toString(), style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    if (biz != null) Row(children: [Flexible(child: Text(biz['name'].toString(), overflow: TextOverflow.ellipsis)), const SizedBox(width: 6), RiskPill(biz['risk_level'] as String?)]),
                    Text('${context.tr('profit')}: ৳ ${money(m['total_profit'])}  •  ${context.tr('roi')} ${percent(m['roi_percent'])}'),
                    if (p['kind'] == 'group') Text('${context.tr('share')}: ${percent(p['share_percent'])}'),
                  ]),
                  trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                    Text('৳ ${money(m['total_invested'])}', style: const TextStyle(fontWeight: FontWeight.w700)),
                    Text('${p['allocation_percent']}%', style: Theme.of(context).textTheme.bodySmall),
                  ]),
                ),
              );
            },
          ),
        );
      },
    );
  }
}

/// Deal terms inputs shared by the individual and the group forms.
class DealController {
  String type = 'fixed_percent';
  final rate = TextEditingController();
  final fixed = TextEditingController();
  final maturity = TextEditingController();
  final installments = TextEditingController();
  final expectedMonthly = TextEditingController();

  Map<String, dynamic> toMap() => {
        'type': type,
        if (rate.text.isNotEmpty) 'rate_percent': rate.text,
        if (fixed.text.isNotEmpty) 'fixed_amount': fixed.text,
        if (maturity.text.isNotEmpty) 'maturity_amount': maturity.text,
        if (installments.text.isNotEmpty) 'installments': installments.text,
        if (expectedMonthly.text.isNotEmpty) 'expected_monthly_profit': expectedMonthly.text,
      };

  String? validate() {
    bool empty(TextEditingController c) => c.text.trim().isEmpty;
    switch (type) {
      case 'fixed_percent':
      case 'profit_share':
        return empty(rate) ? 'rate' : null;
      case 'fixed_amount':
        return empty(fixed) ? 'amount' : null;
      case 'lump_sum':
        return empty(maturity) ? 'maturity' : null;
      case 'installment':
        return (empty(maturity) || empty(installments)) ? 'maturity' : null;
    }
    return null;
  }
}

class DealForm extends StatefulWidget {
  const DealForm(this.c, {super.key});
  final DealController c;

  @override
  State<DealForm> createState() => _DealFormState();
}

class _DealFormState extends State<DealForm> {
  static const types = ['fixed_percent', 'fixed_amount', 'profit_share', 'lump_sum', 'installment'];

  @override
  Widget build(BuildContext context) {
    final c = widget.c;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(context.tr('deal_type'), style: Theme.of(context).textTheme.labelLarge),
      const SizedBox(height: 6),
      Wrap(spacing: 8, runSpacing: 4, children: [for (final t in types) ChoiceChip(label: Text(context.tr(t)), selected: c.type == t, onSelected: (_) => setState(() => c.type = t))]),
      const SizedBox(height: 12),
      if (c.type == 'fixed_percent' || c.type == 'profit_share') Field(c.rate, context.tr('rate_percent'), number: true, suffix: '%'),
      if (c.type == 'profit_share') Field(c.expectedMonthly, context.tr('expected_monthly_profit'), number: true),
      if (c.type == 'fixed_amount') Field(c.fixed, context.tr('amount'), number: true),
      if (c.type == 'lump_sum' || c.type == 'installment') Field(c.maturity, context.tr('maturity_amount'), number: true),
      if (c.type == 'installment') Field(c.installments, context.tr('installments'), number: true, decimal: false),
    ]);
  }
}

/// Step-by-step form: business (with its rating shown first) -> money & dates -> deal terms -> review.
class AddInvestmentScreen extends StatefulWidget {
  const AddInvestmentScreen({super.key, this.business});
  final Map? business;

  @override
  State<AddInvestmentScreen> createState() => _AddInvestmentScreenState();
}

class _AddInvestmentScreenState extends State<AddInvestmentScreen> {
  int _step = 0;
  Map? _biz;
  Map? _bizDetail;
  final _title = TextEditingController();
  final _amount = TextEditingController();
  final _duration = TextEditingController(text: '12');
  final _day = TextEditingController(text: '${DateTime.now().day > 28 ? 28 : DateTime.now().day}');
  final _contactName = TextEditingController();
  final _contactPhone = TextEditingController();
  final _deal = DealController();
  DateTime _date = DateTime.now();

  @override
  void initState() {
    super.initState();
    if (widget.business != null) _selectBusiness(widget.business!);
  }

  Future<void> _selectBusiness(Map b) async {
    setState(() {
      _biz = b;
      _bizDetail = null;
    });
    try {
      final d = await apiOf(context).get('/businesses/${b['id']}');
      if (mounted) setState(() => _bizDetail = d as Map);
    } catch (_) {}
  }

  Future<void> _pick() async {
    final b = await Navigator.push<Map>(context, MaterialPageRoute(builder: (_) => const BusinessSearchScreen(pickMode: true)));
    if (b != null) _selectBusiness(b);
  }

  /// What is missing on the current step, or null when it is complete. Checked when "Next" is pressed,
  /// so the button never looks dead after the user types.
  String? _stepError() {
    if (_step == 0 && _biz == null) return context.tr('pick_business');
    if (_step == 1) {
      if ((num.tryParse(_amount.text.trim()) ?? 0) <= 0) return '${context.tr('amount')}: ${context.tr('required')}';
      final months = int.tryParse(_duration.text.trim()) ?? 0;
      if (months < 1 || months > 360) return '${context.tr('duration_months')}: 1-360';
      final day = int.tryParse(_day.text.trim()) ?? 0;
      if (day < 1 || day > 31) return '${context.tr('payment_day')}: 1-31';
    }
    if (_step == 2 && _deal.validate() != null) return '${context.tr('deal_type')}: ${context.tr('required')}';
    return null;
  }

  void _next() {
    FocusScope.of(context).unfocus();
    final err = _stepError();
    if (err != null) {
      toast(context, err, error: true);
      return;
    }
    setState(() => _step++);
  }

  Future<void> _save() async {
    final ok = await guarded(context, () async {
      await apiOf(context).post('/investments', {
        'business_id': _biz!['id'],
        if (_title.text.trim().isNotEmpty) 'title': _title.text.trim(),
        'amount': _amount.text,
        'invested_on': ymd(_date),
        'duration_months': int.parse(_duration.text),
        'payment_day': int.parse(_day.text),
        if (_contactName.text.isNotEmpty) 'contact_name': _contactName.text,
        if (_contactPhone.text.isNotEmpty) 'contact_phone': _contactPhone.text,
        'deal': _deal.toMap(),
      });
    });
    if (ok && mounted) {
      toast(context, context.tr('saved'));
      Navigator.pop(context);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.tr('add_investment'))),
      body: Stepper(
        currentStep: _step,
        onStepTapped: (i) => setState(() => _step = i < _step ? i : _step),
        controlsBuilder: (c, d) => Padding(
          padding: const EdgeInsets.only(top: 12),
          child: Row(children: [
            if (_step < 3) FilledButton(onPressed: _next, child: Text(context.tr('next'))),
            if (_step == 3) BusyButton(label: context.tr('save'), onPressed: _save),
            const SizedBox(width: 8),
            if (_step > 0) TextButton(onPressed: () => setState(() => _step--), child: Text(context.tr('back'))),
          ]),
        ),
        steps: [
          Step(
            title: Text(context.tr('step_business')),
            isActive: _step >= 0,
            content: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              OutlinedButton.icon(onPressed: _pick, icon: const Icon(Icons.search), label: Text(_biz == null ? context.tr('pick_business') : _biz!['name'].toString())),
              if (_biz != null) _RatingPreview(_biz!, _bizDetail),
            ]),
          ),
          Step(
            title: Text(context.tr('step_money')),
            isActive: _step >= 1,
            content: Column(children: [
              Field(_title, context.tr('title')),
              Field(_amount, context.tr('amount'), number: true),
              DateField(label: context.tr('date'), value: _date, onChanged: (d) => setState(() => _date = d)),
              Field(_duration, context.tr('duration_months'), number: true, decimal: false),
              Field(_day, context.tr('payment_day'), number: true, decimal: false),
              Field(_contactName, context.tr('contact_name')),
              Field(_contactPhone, context.tr('contact_phone'), phone: true),
            ]),
          ),
          Step(title: Text(context.tr('step_deal')), isActive: _step >= 2, content: DealForm(_deal)),
          Step(
            title: Text(context.tr('step_review')),
            isActive: _step >= 3,
            content: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(_biz?['name']?.toString() ?? '-', style: const TextStyle(fontWeight: FontWeight.w700)),
              Text('${context.tr('amount')}: ৳ ${money(_amount.text)}'),
              Text('${context.tr('date')}: ${dateText(ymd(_date))}'),
              Text('${context.tr('duration_months')}: ${_duration.text}'),
              Text('${context.tr('deal_type')}: ${context.tr(_deal.type)}'),
            ]),
          ),
        ],
      ),
    );
  }
}

class _RatingPreview extends StatelessWidget {
  const _RatingPreview(this.biz, this.detail);
  final Map biz;
  final Map? detail;

  @override
  Widget build(BuildContext context) {
    final b = (detail?['business'] as Map?) ?? biz;
    final reviews = (detail?['reviews'] as List?) ?? const [];
    return Card(
      margin: const EdgeInsets.only(top: 12),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(context.tr('risk_before_invest'), style: Theme.of(context).textTheme.labelMedium),
          const SizedBox(height: 6),
          Row(children: [RiskPill(b['risk_level'] as String?), const SizedBox(width: 8), if (b['risk_score'] != null) Text('${context.tr('risk_score')}: ${toNum(b['risk_score']).toStringAsFixed(0)}/100')]),
          const SizedBox(height: 6),
          Text(context.tr('rec_${b['recommendation']}'), style: const TextStyle(fontWeight: FontWeight.w600)),
          if (b['recommendation_reason'] != null) Text(b['recommendation_reason'].toString()),
          if (detail == null) const Padding(padding: EdgeInsets.only(top: 8), child: LinearProgressIndicator()),
          for (final r in reviews.take(3)) ListTile(contentPadding: EdgeInsets.zero, dense: true, leading: Icon(Icons.circle, size: 10, color: r['type'] == 'positive' ? Colors.green : Colors.red), title: Text((r['title'] ?? r['body']).toString(), maxLines: 2, overflow: TextOverflow.ellipsis), subtitle: Text('${r['reviewer']} • ${r['ratings']['overall']}★')),
        ]),
      ),
    );
  }
}

class InvestmentDetailScreen extends StatelessWidget {
  const InvestmentDetailScreen({super.key, required this.id});
  final int id;

  @override
  Widget build(BuildContext context) {
    return Loader(standalone: true,
      load: () => apiOf(context).get('/investments/$id'),
      builder: (context, d, reload) {
        final inv = d['investment'] as Map;
        final m = d['metrics'] as Map;
        final schedule = d['schedule'] as List;
        final txs = d['transactions'] as List;
        final docs = d['documents'] as List;
        final biz = inv['business'] as Map?;
        return Scaffold(
          appBar: AppBar(title: Text(inv['title'].toString()), actions: [
            if (inv['status'] == 'active') TextButton(onPressed: () async { if (await guarded(context, () => apiOf(context).put('/investments/$id', {'status': 'completed'}))) reload(); }, child: Text(context.tr('mark_completed'))),
          ]),
          floatingActionButton: FloatingActionButton.extended(heroTag: null, onPressed: () => _recordPayment(context, id, schedule, reload), icon: const Icon(Icons.add), label: Text(context.tr('record_payment'))),
          body: RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.fromLTRB(16, 12, 16, 90), children: [
              if (biz != null)
                Card(
                  child: ListTile(
                    onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => BusinessProfileScreen(id: (biz['id'] as num).toInt()))),
                    title: Text(biz['name'].toString()),
                    subtitle: Text(context.tr('rec_${biz['recommendation']}')),
                    trailing: RiskPill(biz['risk_level'] as String?),
                  ),
                ),
              const SizedBox(height: 8),
              StatGrid([
                StatCard(context.tr('invested'), '৳ ${money(m['total_invested'])}'),
                StatCard(context.tr('outstanding'), '৳ ${money(m['outstanding_principal'])}'),
                StatCard(context.tr('total_profit'), '৳ ${money(m['total_profit'])}', color: Colors.green.shade700, sub: '${context.tr('roi')} ${percent(m['roi_percent'], digits: 2)}'),
                StatCard(context.tr('principal_returned'), '৳ ${money(m['principal_returned'])}'),
                StatCard(context.tr('monthly_return'), percent(m['monthly_return_percent'], digits: 2), sub: '৳ ${money(m['profit_this_month'])}'),
                StatCard(context.tr('avg_monthly'), percent(m['avg_monthly_return_percent'], digits: 2), sub: '${m['months_running']} mo'),
                StatCard(context.tr('xirr'), m['xirr_percent'] == null ? '-' : percent(m['xirr_percent'], digits: 2)),
                StatCard(context.tr('payback'), percent(m['payback_progress_percent'])),
              ]),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(context.tr('expected_vs_actual'), style: Theme.of(context).textTheme.titleSmall),
                    const SizedBox(height: 6),
                    Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [Text(context.tr('expected')), Text('৳ ${money(m['expected_profit'])}')]),
                    Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [Text(context.tr('received')), Text('৳ ${money(m['total_profit'])}')]),
                    Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [Text(context.tr('shortfall'), style: TextStyle(color: Colors.red.shade700)), Text('৳ ${money(m['shortfall'])}', style: TextStyle(color: Colors.red.shade700, fontWeight: FontWeight.w700))]),
                  ]),
                ),
              ),
              if (inv['contact_name'] != null || inv['contact_phone'] != null)
                Card(
                  child: ListTile(
                    leading: const Icon(Icons.person_pin_circle_outlined),
                    title: Text(inv['contact_name']?.toString() ?? '-'),
                    subtitle: Text('${inv['contact_phone'] ?? ''}  •  ${context.tr('payment_day')}: ${inv['payment_day']}'),
                    trailing: inv['contact_phone'] == null ? null : IconButton(icon: const Icon(Icons.call), onPressed: () => launchUrl(Uri.parse('tel:${inv['contact_phone']}'))),
                  ),
                ),
              SectionTitle(context.tr('schedule')),
              for (final r in schedule)
                Card(
                  child: ListTile(
                    dense: true,
                    title: Text('${r['seq']}.  ${dateText(r['due_date'])}'),
                    subtitle: Text('${context.tr('expected')} ৳ ${money(r['expected_amount'])}  •  ${context.tr('received')} ৳ ${money(r['received_amount'])}'),
                    trailing: StatusPill(r['status'] as String?),
                  ),
                ),
              SectionTitle(context.tr('payments')),
              if (txs.isEmpty) EmptyState(context.tr('empty')),
              for (final t in txs)
                Card(
                  child: ListTile(
                    dense: true,
                    title: Text(context.tr(t['type'] as String)),
                    subtitle: Text('${dateText(t['paid_on'])}${t['note'] != null ? '  •  ${t['note']}' : ''}'),
                    trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                      Text('৳ ${money(t['amount'])}', style: const TextStyle(fontWeight: FontWeight.w700)),
                      IconButton(icon: const Icon(Icons.delete_outline, size: 20), onPressed: () async {
                        if (await guarded(context, () => apiOf(context).delete('/investments/$id/transactions/${t['id']}'))) reload();
                      }),
                    ]),
                  ),
                ),
              SectionTitle(context.tr('documents'), trailing: TextButton.icon(
                onPressed: () async {
                  final path = await pickFilePath();
                  if (path == null || !context.mounted) return;
                  if (await guarded(context, () => apiOf(context).upload('/investments/$id/documents', files: {'file': [path]}))) reload();
                },
                icon: const Icon(Icons.upload_file),
                label: Text(context.tr('upload')),
              )),
              for (final doc in docs) Card(child: ListTile(dense: true, leading: const Icon(Icons.description_outlined), title: Text(doc['name'].toString()), onTap: () => launchUrl(Uri.parse(doc['url'].toString()), mode: LaunchMode.externalApplication))),
            ]),
          ),
        );
      },
    );
  }

  Future<void> _recordPayment(BuildContext context, int id, List schedule, Future<void> Function() reload) async {
    final amount = TextEditingController();
    final note = TextEditingController();
    var type = 'profit';
    var date = DateTime.now();
    final ok = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => Padding(
          padding: EdgeInsets.fromLTRB(16, 16, 16, MediaQuery.of(ctx).viewInsets.bottom + 16),
          child: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(ctx.tr('record_payment'), style: Theme.of(ctx).textTheme.titleMedium),
              const SizedBox(height: 8),
              Wrap(spacing: 8, children: [for (final t in ['profit', 'principal_return', 'penalty_bonus', 'loss_writeoff', 'investment']) ChoiceChip(label: Text(ctx.tr(t)), selected: type == t, onSelected: (_) => setS(() => type = t))]),
              const SizedBox(height: 12),
              Field(amount, ctx.tr('amount'), number: true),
              DateField(label: ctx.tr('date'), value: date, last: DateTime.now(), onChanged: (d) => setS(() => date = d)),
              Field(note, ctx.tr('note')),
              SizedBox(width: double.infinity, child: BusyButton(label: ctx.tr('save'), onPressed: () async {
                if (await guarded(ctx, () => apiOf(ctx).post('/investments/$id/transactions', {'type': type, 'amount': amount.text, 'paid_on': ymd(date), if (note.text.isNotEmpty) 'note': note.text}))) {
                  if (ctx.mounted) Navigator.pop(ctx, true);
                }
              })),
            ]),
          ),
        ),
      ),
    );
    if (ok == true) reload();
  }
}
