import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/fmt.dart';
import '../core/l10n.dart';
import '../core/state.dart';
import '../core/widgets.dart';
import 'businesses.dart';
import 'investments.dart';

class InvitationsScreen extends StatelessWidget {
  const InvitationsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.tr('invitations'))),
      body: Loader(
        load: () => apiOf(context).get('/invitations'),
        builder: (context, d, reload) {
          final list = d['data'] as List;
          if (list.isEmpty) return EmptyState(context.tr('empty'), icon: Icons.mail_outline);
          return ListView(padding: const EdgeInsets.all(16), children: [
            for (final i in list)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(i['group_name'].toString(), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                    Text('${i['invited_by']}  •  ${context.tr('contribution')}: ৳ ${money(i['contribution'])}  •  ${context.tr('admin_fee')}: ${i['admin_fee_percent']}'),
                    const SizedBox(height: 8),
                    Row(children: [
                      FilledButton(onPressed: () async { if (await guarded(context, () => apiOf(context).post('/groups/${i['group_id']}/respond', {'accept': true}))) reload(); }, child: Text(context.tr('accept'))),
                      const SizedBox(width: 8),
                      TextButton(onPressed: () async { if (await guarded(context, () => apiOf(context).post('/groups/${i['group_id']}/respond', {'accept': false}))) reload(); }, child: Text(context.tr('decline'))),
                    ]),
                  ]),
                ),
              ),
          ]);
        },
      ),
    );
  }
}

class GroupCreateScreen extends StatefulWidget {
  const GroupCreateScreen({super.key});

  @override
  State<GroupCreateScreen> createState() => _GroupCreateScreenState();
}

class _MemberRow {
  final phone = TextEditingController();
  final name = TextEditingController();
  final amount = TextEditingController();
}

class _GroupCreateScreenState extends State<GroupCreateScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _mine = TextEditingController();
  final _fee = TextEditingController(text: '0');
  final _duration = TextEditingController(text: '12');
  final _day = TextEditingController(text: '10');
  final _contactName = TextEditingController();
  final _contactPhone = TextEditingController();
  final _deal = DealController();
  final List<_MemberRow> _members = [];
  Map? _biz;
  DateTime _start = DateTime.now();

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.tr('create_group'))),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          Field(_name, context.tr('title'), required: true),
          OutlinedButton.icon(
            onPressed: () async {
              final b = await Navigator.push<Map>(context, MaterialPageRoute(builder: (_) => const BusinessSearchScreen(pickMode: true)));
              if (b != null) setState(() => _biz = b);
            },
            icon: const Icon(Icons.storefront_outlined),
            label: Text(_biz == null ? context.tr('pick_business') : _biz!['name'].toString()),
          ),
          if (_biz != null) Padding(padding: const EdgeInsets.only(top: 6), child: Row(children: [RiskPill(_biz!['risk_level'] as String?), const SizedBox(width: 8), Text(context.tr('rec_${_biz!['recommendation']}'))])),
          const SizedBox(height: 12),
          Field(_mine, '${context.tr('contribution')} (${context.tr('admin')})', number: true, required: true),
          Field(_fee, context.tr('admin_fee'), number: true, suffix: '%'),
          DateField(label: context.tr('date'), value: _start, onChanged: (d) => setState(() => _start = d)),
          Field(_duration, context.tr('duration_months'), number: true, decimal: false, required: true),
          Field(_day, context.tr('payment_day'), number: true, decimal: false, required: true),
          Field(_contactName, context.tr('contact_name')),
          Field(_contactPhone, context.tr('contact_phone'), phone: true),
          DealForm(_deal),
          SectionTitle('${context.tr('members')} (${_members.length + 1}/5)', trailing: _members.length < 4 ? TextButton.icon(onPressed: () => setState(() => _members.add(_MemberRow())), icon: const Icon(Icons.person_add_alt), label: Text(context.tr('add_member'))) : null),
          for (final (i, m) in _members.indexed)
            Card(
              child: Padding(
                padding: const EdgeInsets.all(10),
                child: Column(children: [
                  Row(children: [Expanded(child: Field(m.phone, context.tr('phone'), phone: true, required: true)), IconButton(icon: const Icon(Icons.close), onPressed: () => setState(() => _members.removeAt(i)))]),
                  Field(m.name, context.tr('name')),
                  Field(m.amount, context.tr('contribution'), number: true, required: true),
                ]),
              ),
            ),
          const SizedBox(height: 12),
          BusyButton(label: context.tr('save'), onPressed: () async {
            if (!_form.currentState!.validate()) return;
            if (_biz == null) {
              toast(context, context.tr('pick_business'), error: true);
              return;
            }
            if (_deal.validate() != null) {
              toast(context, context.tr('deal_type'), error: true);
              return;
            }
            int? id;
            final ok = await guarded(context, () async {
              final r = await apiOf(context).post('/groups', {
                'name': _name.text.trim(),
                'business_id': _biz!['id'],
                'my_contribution': _mine.text,
                'admin_fee_percent': _fee.text.isEmpty ? 0 : _fee.text,
                'start_date': ymd(_start),
                'duration_months': int.parse(_duration.text),
                'payment_day': int.parse(_day.text),
                if (_contactName.text.isNotEmpty) 'contact_name': _contactName.text,
                if (_contactPhone.text.isNotEmpty) 'contact_phone': _contactPhone.text,
                'deal': _deal.toMap(),
                'members': [for (final m in _members) {'phone': m.phone.text, 'name': m.name.text, 'contribution': m.amount.text}],
              });
              id = (r['group']['id'] as num).toInt();
            });
            if (ok && context.mounted) {
              Navigator.pushReplacement(context, MaterialPageRoute(builder: (_) => GroupDetailScreen(id: id!)));
            }
          }),
        ]),
      ),
    );
  }
}

class GroupDetailScreen extends StatelessWidget {
  const GroupDetailScreen({super.key, required this.id});
  final int id;

  @override
  Widget build(BuildContext context) {
    return Loader(standalone: true,
      load: () => apiOf(context).get('/groups/$id'),
      builder: (context, d, reload) {
        final g = d['group'] as Map;
        return DefaultTabController(
          length: 6,
          child: Scaffold(
            appBar: AppBar(
              title: Text(g['name'].toString()),
              bottom: TabBar(isScrollable: true, tabAlignment: TabAlignment.start, tabs: [
                Tab(text: context.tr('overview')),
                Tab(text: context.tr('members')),
                Tab(text: context.tr('ledger')),
                Tab(text: context.tr('chat')),
                Tab(text: context.tr('documents')),
                Tab(text: context.tr('report')),
              ]),
            ),
            body: TabBarView(children: [
              _Overview(d, reload),
              _Members(id, d, reload),
              _LedgerTab(id, d),
              _ChatTab(id, isAdmin: g['is_admin'] == true),
              _DocsTab(id, d, reload),
              _ReportTab(id),
            ]),
          ),
        );
      },
    );
  }
}

class _Overview extends StatelessWidget {
  const _Overview(this.d, this.reload);
  final Map d;
  final Future<void> Function() reload;

  @override
  Widget build(BuildContext context) {
    final g = d['group'] as Map;
    final inv = d['investment'] as Map?;
    final m = d['my_metrics'] as Map?;
    final terms = inv?['terms'] as Map?;
    final biz = inv?['business'] as Map?;
    return RefreshIndicator(
      onRefresh: reload,
      child: ListView(padding: const EdgeInsets.all(16), children: [
        StatGrid([
          StatCard(context.tr('pool'), '৳ ${money(g['pool'])}', icon: Icons.savings_outlined),
          StatCard(context.tr('my_share'), m == null ? '-' : percent(m['share_percent'], digits: 2), sub: m == null ? null : '৳ ${money(m['total_invested'])}'),
          if (m != null) StatCard(context.tr('total_profit'), '৳ ${money(m['total_profit'])}', color: Colors.green.shade700, sub: '${context.tr('roi')} ${percent(m['roi_percent'], digits: 2)}'),
          if (m != null) StatCard(context.tr('xirr'), m['xirr_percent'] == null ? '-' : percent(m['xirr_percent'], digits: 2), sub: '${context.tr('outstanding')} ৳ ${money(m['outstanding_principal'])}'),
        ]),
        if (biz != null)
          Card(child: ListTile(onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => BusinessProfileScreen(id: (biz['id'] as num).toInt()))), title: Text(biz['name'].toString()), subtitle: Text(context.tr('rec_${biz['recommendation']}')), trailing: RiskPill(biz['risk_level'] as String?))),
        if (terms != null)
          Card(
            child: ListTile(
              title: Text(context.tr(terms['deal_type'] as String)),
              subtitle: Text([
                if (terms['rate_percent'] != null) '${terms['rate_percent']}%',
                if (terms['fixed_amount'] != null) '৳ ${money(terms['fixed_amount'])}',
                if (terms['maturity_amount'] != null) '৳ ${money(terms['maturity_amount'])}',
                '${inv!['duration_months']} mo',
                '${context.tr('admin_fee')}: ${g['admin_fee_percent']}%',
              ].join('  •  ')),
            ),
          ),
        if (inv?['contact_phone'] != null)
          Card(child: ListTile(leading: const Icon(Icons.person_pin_circle_outlined), title: Text(inv!['contact_name']?.toString() ?? '-'), subtitle: Text(inv['contact_phone'].toString()), trailing: IconButton(icon: const Icon(Icons.call), onPressed: () => launchUrl(Uri.parse('tel:${inv['contact_phone']}'))))),
        SectionTitle(context.tr('schedule')),
        for (final r in (d['schedule'] as List))
          Card(
            child: ListTile(
              dense: true,
              title: Text('${r['seq']}.  ${dateText(r['due_date'])}'),
              subtitle: Text('${context.tr('expected')} ৳ ${money(r['expected_amount'])}  •  ${context.tr('received')} ৳ ${money(r['received_amount'])}'),
              trailing: StatusPill(r['status'] as String?),
            ),
          ),
      ]),
    );
  }
}

class _Members extends StatelessWidget {
  const _Members(this.groupId, this.d, this.reload);
  final int groupId;
  final Map d;
  final Future<void> Function() reload;

  @override
  Widget build(BuildContext context) {
    final g = d['group'] as Map;
    final isAdmin = g['is_admin'] == true;
    final members = d['members'] as List;
    final me = Provider.of<AppState>(context, listen: false).userId;
    final mine = members.cast<Map>().where((m) => m['user_id'] == me && m['status'] == 'accepted').firstOrNull;
    return Scaffold(
      backgroundColor: Colors.transparent,
      floatingActionButton: isAdmin && members.length < 5 ? FloatingActionButton.extended(heroTag: null, onPressed: () => _add(context), icon: const Icon(Icons.person_add_alt), label: Text(context.tr('add_member'))) : null,
      body: RefreshIndicator(
        onRefresh: reload,
        child: ListView(padding: const EdgeInsets.fromLTRB(16, 12, 16, 90), children: [
          for (final m in members.cast<Map>())
            Card(
              child: ListTile(
                title: Row(children: [Flexible(child: Text(m['name'].toString(), style: const TextStyle(fontWeight: FontWeight.w700))), if (m['is_admin'] == true) ...[const SizedBox(width: 6), Pill(context.tr('admin'), kGreen)]]),
                subtitle: Text('${m['phone']}\n${context.tr('contribution')}: ৳ ${money(m['contribution'])}  •  ${m['status'] == 'accepted' ? (m['contribution_confirmed'] == true ? context.tr('confirmed') : '...') : m['status']}'),
                isThreeLine: true,
                trailing: Column(mainAxisAlignment: MainAxisAlignment.center, children: [Text(percent(m['share_percent'], digits: 2), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)), Text(context.tr('share'), style: Theme.of(context).textTheme.bodySmall)]),
                onTap: isAdmin ? () => _edit(context, m) : null,
              ),
            ),
          if (mine != null && mine['contribution_confirmed'] != true)
            Padding(padding: const EdgeInsets.symmetric(vertical: 8), child: FilledButton.icon(onPressed: () async { if (await guarded(context, () => apiOf(context).post('/groups/$groupId/confirm-contribution'))) reload(); }, icon: const Icon(Icons.check_circle_outline), label: Text(context.tr('confirm_contribution')))),
          if (mine != null && mine['is_admin'] != true)
            TextButton(onPressed: () async { if (await guarded(context, () => apiOf(context).post('/groups/$groupId/leave'))) { if (context.mounted) Navigator.pop(context); } }, child: Text(context.tr('leave_group'))),
          SectionTitle('Share versions'),
          for (final v in (d['share_versions'] as List).reversed)
            Card(
              child: ExpansionTile(
                title: Text('v${v['version']}  •  ${dateText(v['effective_from'])}'),
                subtitle: Text(v['reason']?.toString() ?? ''),
                children: [for (final x in (v['members'] as List)) ListTile(dense: true, title: Text('${members.cast<Map>().where((m) => m['id'] == x['group_member_id']).firstOrNull?['name'] ?? '#${x['group_member_id']}'}'), trailing: Text('${percent(x['share_percent'], digits: 2)}  •  ৳ ${money(x['contribution'])}'))],
              ),
            ),
        ]),
      ),
    );
  }

  Future<void> _add(BuildContext context) async {
    final phone = TextEditingController();
    final name = TextEditingController();
    final amount = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(ctx.tr('add_member')),
        content: SingleChildScrollView(child: Column(mainAxisSize: MainAxisSize.min, children: [Field(phone, ctx.tr('phone'), phone: true), Field(name, ctx.tr('name')), Field(amount, ctx.tr('contribution'), number: true)])),
        actions: [TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(ctx.tr('cancel'))), FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(ctx.tr('save')))],
      ),
    );
    if (ok == true && context.mounted) {
      if (await guarded(context, () => apiOf(context).post('/groups/$groupId/members', {'phone': phone.text, 'name': name.text, 'contribution': amount.text}))) reload();
    }
  }

  Future<void> _edit(BuildContext context, Map m) async {
    final amount = TextEditingController(text: toNum(m['contribution']).toString());
    final action = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(m['name'].toString()),
        content: Field(amount, ctx.tr('contribution'), number: true),
        actions: [
          if (m['is_admin'] != true) TextButton(onPressed: () => Navigator.pop(ctx, 'remove'), child: Text(ctx.tr('delete'), style: const TextStyle(color: Colors.red))),
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text(ctx.tr('cancel'))),
          FilledButton(onPressed: () => Navigator.pop(ctx, 'save'), child: Text(ctx.tr('save'))),
        ],
      ),
    );
    if (action == null || !context.mounted) return;
    final ok = await guarded(context, () => action == 'remove' ? apiOf(context).delete('/groups/$groupId/members/${m['id']}') : apiOf(context).put('/groups/$groupId/members/${m['id']}', {'contribution': amount.text}));
    if (ok) reload();
  }
}

class _LedgerTab extends StatelessWidget {
  const _LedgerTab(this.groupId, this.d);
  final int groupId;
  final Map d;

  @override
  Widget build(BuildContext context) {
    final isAdmin = (d['group'] as Map)['is_admin'] == true;
    return Loader(
      load: () => apiOf(context).get('/groups/$groupId/ledger'),
      builder: (context, data, reload) {
        final list = data['data'] as List;
        return Scaffold(
          backgroundColor: Colors.transparent,
          floatingActionButton: isAdmin ? FloatingActionButton.extended(heroTag: null, onPressed: () => _record(context, reload), icon: const Icon(Icons.add), label: Text(context.tr('record_entry'))) : null,
          body: list.isEmpty
              ? EmptyState(context.tr('empty'))
              : RefreshIndicator(
                  onRefresh: reload,
                  child: ListView.builder(
                    padding: const EdgeInsets.fromLTRB(16, 12, 16, 90),
                    itemCount: list.length,
                    itemBuilder: (c, i) {
                      final e = list[i] as Map;
                      final mine = e['my_share'] as Map?;
                      final isRev = e['reverses_id'] != null;
                      final good = e['type'] == 'profit' || e['type'] == 'principal_return';
                      return Card(
                        child: ListTile(
                          onTap: () => _open(context, e, isAdmin, reload),
                          leading: Icon(good ? Icons.south_west : (e['type'] == 'investment' ? Icons.north_east : Icons.receipt_long_outlined), color: good ? Colors.green.shade700 : Colors.blueGrey),
                          title: Text('${context.tr(e['type'] as String)}${isRev ? '  (${context.tr('reverse')})' : ''}', style: TextStyle(fontWeight: FontWeight.w700, decoration: e['is_reversed'] == true ? TextDecoration.lineThrough : null)),
                          subtitle: Text('${dateText(e['entry_date'])}  •  ${e['description'] ?? ''}${mine != null && toNum(mine['profit']) != 0 ? '\n${context.tr('my_share')}: ৳ ${money(mine['profit'])}' : ''}'),
                          isThreeLine: mine != null && toNum(mine['profit']) != 0,
                          trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                            Text('৳ ${money(e['amount'])}', style: const TextStyle(fontWeight: FontWeight.w700)),
                            if ((e['comment_count'] as num) > 0) Row(mainAxisSize: MainAxisSize.min, children: [const Icon(Icons.chat_bubble_outline, size: 12), Text(' ${e['comment_count']}', style: const TextStyle(fontSize: 12))]),
                          ]),
                        ),
                      );
                    },
                  ),
                ),
        );
      },
    );
  }

  Future<void> _record(BuildContext context, Future<void> Function() reload) async {
    final amount = TextEditingController();
    final desc = TextEditingController();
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
              Text(ctx.tr('record_entry'), style: Theme.of(ctx).textTheme.titleMedium),
              const SizedBox(height: 4),
              const Text('Entries cannot be edited or deleted. Mistakes are fixed with a reversal.', style: TextStyle(fontSize: 12, color: Colors.black54)),
              const SizedBox(height: 8),
              Wrap(spacing: 8, children: [for (final t in ['investment', 'profit', 'principal_return', 'expense', 'loss']) ChoiceChip(label: Text(ctx.tr(t)), selected: type == t, onSelected: (_) => setS(() => type = t))]),
              const SizedBox(height: 12),
              Field(amount, ctx.tr('amount'), number: true),
              DateField(label: ctx.tr('date'), value: date, last: DateTime.now(), onChanged: (v) => setS(() => date = v)),
              Field(desc, ctx.tr('note')),
              SizedBox(width: double.infinity, child: BusyButton(label: ctx.tr('save'), onPressed: () async {
                if (await guarded(ctx, () => apiOf(ctx).post('/groups/$groupId/ledger', {'type': type, 'amount': amount.text, 'entry_date': ymd(date), if (desc.text.isNotEmpty) 'description': desc.text}))) {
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

  Future<void> _open(BuildContext context, Map e, bool isAdmin, Future<void> Function() reload) async {
    final comment = TextEditingController();
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => Padding(
        padding: EdgeInsets.fromLTRB(16, 16, 16, MediaQuery.of(ctx).viewInsets.bottom + 16),
        child: Loader(
          load: () => apiOf(ctx).get('/groups/$groupId/ledger/${e['id']}/comments'),
          builder: (ctx, data, reloadC) {
            final cs = data['data'] as List;
            final mine = e['my_share'] as Map?;
            return SingleChildScrollView(
              child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${ctx.tr(e['type'] as String)}  ৳ ${money(e['amount'])}', style: Theme.of(ctx).textTheme.titleMedium),
                Text('${dateText(e['entry_date'])}  •  ${e['recorded_by'] ?? ''}'),
                if (e['description'] != null) Text(e['description'].toString()),
                if (toNum(e['admin_fee']) > 0) Text('${ctx.tr('admin_fee')}: ৳ ${money(e['admin_fee'])}'),
                if (mine != null) Padding(padding: const EdgeInsets.only(top: 6), child: Text('${ctx.tr('my_share')}: ৳ ${money(toNum(mine['profit']) + toNum(mine['principal']) + toNum(mine['admin_fee']))}', style: const TextStyle(fontWeight: FontWeight.w700))),
                Wrap(spacing: 8, children: [
                  if (mine != null && mine['confirmed'] != true && (toNum(mine['profit']) != 0 || toNum(mine['principal']) != 0))
                    FilledButton.tonal(onPressed: () async { if (await guarded(ctx, () => apiOf(ctx).post('/groups/$groupId/ledger/${e['id']}/confirm'))) { if (ctx.mounted) Navigator.pop(ctx); reload(); } }, child: Text(ctx.tr('confirm_payout'))),
                  if (isAdmin && e['reverses_id'] == null && e['is_reversed'] != true)
                    TextButton(onPressed: () async { if (await guarded(ctx, () => apiOf(ctx).post('/groups/$groupId/ledger/${e['id']}/reverse', {}))) { if (ctx.mounted) Navigator.pop(ctx); reload(); } }, child: Text(ctx.tr('reverse'))),
                ]),
                SectionTitle(ctx.tr('comments')),
                for (final c in cs) ListTile(dense: true, contentPadding: EdgeInsets.zero, title: Text(c['body'].toString()), subtitle: Text(c['user']?.toString() ?? '')),
                Row(children: [
                  Expanded(child: TextField(controller: comment, decoration: InputDecoration(hintText: ctx.tr('comment'), border: const OutlineInputBorder()))),
                  IconButton(icon: const Icon(Icons.send), onPressed: () async {
                    if (comment.text.trim().isEmpty) return;
                    if (await guarded(ctx, () => apiOf(ctx).post('/groups/$groupId/ledger/${e['id']}/comments', {'body': comment.text.trim()}))) {
                      comment.clear();
                      await reloadC();
                    }
                  }),
                ]),
              ]),
            );
          },
        ),
      ),
    );
    reload();
  }
}

class _ChatTab extends StatefulWidget {
  const _ChatTab(this.groupId, {required this.isAdmin});
  final int groupId;
  final bool isAdmin;

  @override
  State<_ChatTab> createState() => _ChatTabState();
}

class _ChatTabState extends State<_ChatTab> {
  final List<Map> _msgs = [];
  final _text = TextEditingController();
  final _scroll = ScrollController();
  Timer? _timer;
  String? _error;

  @override
  void initState() {
    super.initState();
    _fetch();
    _timer = Timer.periodic(const Duration(seconds: 6), (_) => _fetch());
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _fetch() async {
    try {
      final after = _msgs.isEmpty ? 0 : (_msgs.last['id'] as num).toInt();
      final r = await apiOf(context).get('/groups/${widget.groupId}/messages', query: {'after_id': after});
      final fresh = (r['data'] as List).cast<Map>();
      if (fresh.isNotEmpty && mounted) {
        setState(() => _msgs.addAll(fresh));
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (_scroll.hasClients) _scroll.jumpTo(_scroll.position.maxScrollExtent);
        });
      }
      if (_error != null && mounted) setState(() => _error = null);
    } catch (e) {
      if (mounted && _msgs.isEmpty) setState(() => _error = e.toString());
    }
  }

  Future<void> _send() async {
    final t = _text.text.trim();
    if (t.isEmpty) return;
    _text.clear();
    if (await guarded(context, () => apiOf(context).post('/groups/${widget.groupId}/messages', {'body': t}))) _fetch();
  }

  @override
  Widget build(BuildContext context) {
    final me = Provider.of<AppState>(context, listen: false).userId;
    return Column(children: [
      ListTile(dense: true, leading: const Icon(Icons.poll_outlined), title: Text(context.tr('polls')), trailing: const Icon(Icons.chevron_right), onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => PollsScreen(groupId: widget.groupId, isAdmin: widget.isAdmin)))),
      const Divider(height: 1),
      Expanded(
        child: _error != null
            ? Center(child: Text(_error!))
            : _msgs.isEmpty
                ? EmptyState(context.tr('empty'), icon: Icons.forum_outlined)
                : ListView.builder(
                    controller: _scroll,
                    padding: const EdgeInsets.all(12),
                    itemCount: _msgs.length,
                    itemBuilder: (c, i) {
                      final m = _msgs[i];
                      final mine = m['user_id'] == me;
                      return Align(
                        alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
                        child: Container(
                          margin: const EdgeInsets.symmetric(vertical: 3),
                          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                          constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * 0.75),
                          decoration: BoxDecoration(color: mine ? kGreen.withValues(alpha: 0.15) : Colors.white, borderRadius: BorderRadius.circular(12), border: Border.all(color: const Color(0xFFE3E8E5))),
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [if (!mine) Text(m['user']?.toString() ?? '', style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700)), Text(m['body'].toString())]),
                        ),
                      );
                    },
                  ),
      ),
      SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(12, 4, 4, 8),
          child: Row(children: [
            Expanded(child: TextField(controller: _text, onSubmitted: (_) => _send(), decoration: InputDecoration(hintText: context.tr('chat'), border: const OutlineInputBorder(), isDense: true))),
            IconButton(icon: const Icon(Icons.send), onPressed: _send),
          ]),
        ),
      ),
    ]);
  }
}

class PollsScreen extends StatelessWidget {
  const PollsScreen({super.key, required this.groupId, required this.isAdmin});
  final int groupId;
  final bool isAdmin;

  @override
  Widget build(BuildContext context) {
    return Loader(standalone: true,
      load: () => apiOf(context).get('/groups/$groupId/polls'),
      builder: (context, d, reload) {
        final polls = d['data'] as List;
        return Scaffold(
          appBar: AppBar(title: Text(context.tr('polls'))),
          floatingActionButton: isAdmin ? FloatingActionButton.extended(heroTag: null, onPressed: () => _create(context, reload), icon: const Icon(Icons.add), label: Text(context.tr('new_poll'))) : null,
          body: polls.isEmpty
              ? EmptyState(context.tr('empty'), icon: Icons.poll_outlined)
              : ListView(padding: const EdgeInsets.fromLTRB(16, 12, 16, 90), children: [
                  for (final p in polls.cast<Map>())
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Row(children: [Expanded(child: Text(p['question'].toString(), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16))), Pill(p['status'].toString(), p['status'] == 'open' ? Colors.green.shade700 : Colors.blueGrey)]),
                          const SizedBox(height: 8),
                          for (final o in (p['options'] as List).cast<Map>())
                            Padding(
                              padding: const EdgeInsets.only(bottom: 6),
                              child: InkWell(
                                onTap: p['status'] == 'open' ? () async { if (await guarded(context, () => apiOf(context).post('/groups/$groupId/polls/${p['id']}/vote', {'option_id': o['id']}))) reload(); } : null,
                                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                                  Row(children: [
                                    Icon(p['my_vote'] == o['id'] ? Icons.radio_button_checked : Icons.radio_button_unchecked, size: 18, color: kGreen),
                                    const SizedBox(width: 8),
                                    Expanded(child: Text(o['label'].toString())),
                                    Text('${o['votes']}'),
                                  ]),
                                  const SizedBox(height: 3),
                                  LinearProgressIndicator(value: (p['total_votes'] as num) == 0 ? 0 : (o['votes'] as num) / (p['total_votes'] as num), minHeight: 5, borderRadius: BorderRadius.circular(3)),
                                ]),
                              ),
                            ),
                          if (isAdmin && p['status'] == 'open') TextButton(onPressed: () async { if (await guarded(context, () => apiOf(context).post('/groups/$groupId/polls/${p['id']}/close'))) reload(); }, child: Text(context.tr('close_poll'))),
                        ]),
                      ),
                    ),
                ]),
        );
      },
    );
  }

  Future<void> _create(BuildContext context, Future<void> Function() reload) async {
    final q = TextEditingController();
    final o = TextEditingController(text: 'Yes\nNo');
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(ctx.tr('new_poll')),
        content: SingleChildScrollView(child: Column(mainAxisSize: MainAxisSize.min, children: [Field(q, ctx.tr('question')), Field(o, ctx.tr('options'), lines: 4)])),
        actions: [TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(ctx.tr('cancel'))), FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(ctx.tr('save')))],
      ),
    );
    if (ok == true && context.mounted) {
      final opts = o.text.split('\n').map((e) => e.trim()).where((e) => e.isNotEmpty).toList();
      if (await guarded(context, () => apiOf(context).post('/groups/$groupId/polls', {'question': q.text.trim(), 'options': opts}))) reload();
    }
  }
}

class _DocsTab extends StatelessWidget {
  const _DocsTab(this.groupId, this.d, this.reload);
  final int groupId;
  final Map d;
  final Future<void> Function() reload;

  @override
  Widget build(BuildContext context) {
    final isAdmin = (d['group'] as Map)['is_admin'] == true;
    final docs = d['documents'] as List;
    return Scaffold(
      backgroundColor: Colors.transparent,
      floatingActionButton: isAdmin
          ? FloatingActionButton.extended(heroTag: null, 
              onPressed: () async {
                final path = await pickFilePath();
                if (path == null || !context.mounted) return;
                if (await guarded(context, () => apiOf(context).upload('/groups/$groupId/documents', files: {'file': [path]}))) reload();
              },
              icon: const Icon(Icons.upload_file),
              label: Text(context.tr('upload')),
            )
          : null,
      body: docs.isEmpty
          ? EmptyState(context.tr('empty'), icon: Icons.description_outlined)
          : ListView(padding: const EdgeInsets.all(16), children: [for (final doc in docs.cast<Map>()) Card(child: ListTile(leading: const Icon(Icons.description_outlined), title: Text(doc['name'].toString()), subtitle: Text(dateText(doc['created_at'])), onTap: () => launchUrl(Uri.parse(doc['url'].toString()), mode: LaunchMode.externalApplication)))]),
    );
  }
}

class _ReportTab extends StatelessWidget {
  const _ReportTab(this.groupId);
  final int groupId;

  @override
  Widget build(BuildContext context) {
    return Loader(
      load: () => apiOf(context).get('/groups/$groupId/report'),
      builder: (context, d, reload) {
        final t = d['totals'] as Map;
        final members = (d['members'] as List).cast<Map>();
        final history = (d['distribution_history'] as List).cast<Map>();
        final names = {for (final m in members) m['member_id']: m['name']};
        return RefreshIndicator(
          onRefresh: reload,
          child: ListView(padding: const EdgeInsets.all(16), children: [
            StatGrid([
              StatCard(context.tr('pool'), '৳ ${money(d['pool'])}'),
              StatCard(context.tr('group_roi'), percent(t['group_roi_percent'], digits: 2), sub: t['group_xirr_percent'] == null ? null : 'XIRR ${percent(t['group_xirr_percent'])}'),
              StatCard(context.tr('profit'), '৳ ${money(t['profit_received'])}', color: Colors.green.shade700),
              StatCard(context.tr('expense'), '৳ ${money(t['expenses'])}', sub: '${context.tr('admin_fee')}: ৳ ${money(t['admin_fee'])}'),
              StatCard(context.tr('principal_returned'), '৳ ${money(t['principal_returned'])}'),
              StatCard(context.tr('investment'), '৳ ${money(t['invested_to_business'])}'),
            ]),
            SectionTitle(context.tr('members')),
            for (final m in members)
              Card(
                child: ListTile(
                  title: Text(m['name'].toString(), style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Text('${context.tr('share')} ${percent(m['share_percent'], digits: 2)}  •  ${context.tr('invested')} ৳ ${money(m['metrics']['total_invested'])}'),
                  trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [Text('৳ ${money(m['metrics']['profit_all_time'])}', style: const TextStyle(fontWeight: FontWeight.w700)), Text('${context.tr('roi')} ${percent(m['metrics']['roi_percent'], digits: 2)}', style: Theme.of(context).textTheme.bodySmall)]),
                ),
              ),
            SectionTitle('Distribution history'),
            if (history.isEmpty) EmptyState(context.tr('empty')),
            for (final h in history.reversed)
              ListTile(
                dense: true,
                contentPadding: EdgeInsets.zero,
                title: Text('${names[h['member_id']] ?? '#${h['member_id']}'} • ${context.tr(h['type'] as String)}'),
                subtitle: Text(dateText(h['date'])),
                trailing: Text('৳ ${money(toNum(h['profit']) + toNum(h['principal']) + toNum(h['admin_fee']) - toNum(h['writeoff']))}'),
              ),
          ]),
        );
      },
    );
  }
}
