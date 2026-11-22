import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/fmt.dart';
import '../core/l10n.dart';
import '../core/widgets.dart';

/// Combined portfolio report: individual projects + the user's share of every group project.
class ReportsScreen extends StatefulWidget {
  const ReportsScreen({super.key});

  @override
  State<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends State<ReportsScreen> {
  String _type = 'all';
  int? _fy;
  DateTimeRange? _range;
  int? _project;
  late Future<dynamic> _f;
  List _projects = [];

  static const _palette = [Color(0xFF0F7B4F), Color(0xFF2F6FDE), Color(0xFFE08A00), Color(0xFF8E44AD), Color(0xFFD64545), Color(0xFF00A3A3), Color(0xFF7F8C8D)];

  Map<String, dynamic> get _query => {
        'type': _type,
        if (_fy != null) 'fiscal_year': _fy,
        if (_fy == null && _range != null) 'from': ymd(_range!.start),
        if (_fy == null && _range != null) 'to': ymd(_range!.end),
        if (_project != null) 'investment_id': _project,
      };

  @override
  void initState() {
    super.initState();
    _f = Future.value(null);
    WidgetsBinding.instance.addPostFrameCallback((_) => _refresh());
  }

  void _refresh() {
    setState(() {
      _f = apiOf(context).get('/reports/portfolio', query: _query).then((d) {
        if (_project == null) _projects = (d['projects'] as List);
        return d;
      });
    });
  }

  Future<void> _export(String format) async {
    await guarded(context, () async {
      final r = await apiOf(context).get('/reports/portfolio/export-link', query: {..._query, 'format': format});
      await launchUrl(Uri.parse(r['url'].toString()), mode: LaunchMode.externalApplication);
    });
  }

  @override
  Widget build(BuildContext context) {
    final now = DateTime.now();
    final fyNow = now.month >= 7 ? now.year + 1 : now.year;
    return Scaffold(
      appBar: AppBar(title: Text(context.tr('reports')), actions: [
        PopupMenuButton<String>(icon: const Icon(Icons.ios_share), onSelected: _export, itemBuilder: (_) => [PopupMenuItem(value: 'pdf', child: Text(context.tr('export_pdf'))), PopupMenuItem(value: 'xlsx', child: Text(context.tr('export_excel')))]),
      ]),
      body: RefreshIndicator(
        onRefresh: () async => _refresh(),
        child: ListView(padding: const EdgeInsets.all(16), children: [
          Wrap(spacing: 8, runSpacing: 4, children: [
            for (final t in ['all', 'individual', 'group']) ChoiceChip(label: Text(context.tr(t)), selected: _type == t, onSelected: (_) { _type = t; _project = null; _refresh(); }),
          ]),
          const SizedBox(height: 8),
          Wrap(spacing: 8, runSpacing: 4, crossAxisAlignment: WrapCrossAlignment.center, children: [
            DropdownButton<int?>(
              value: _fy,
              hint: Text(context.tr('fiscal_year')),
              items: [DropdownMenuItem<int?>(value: null, child: Text(context.tr('all'))), for (var y = fyNow; y >= fyNow - 4; y--) DropdownMenuItem<int?>(value: y, child: Text('FY ${y - 1}-${y.toString().substring(2)}'))],
              onChanged: (v) { _fy = v; _range = null; _refresh(); },
            ),
            OutlinedButton.icon(
              icon: const Icon(Icons.date_range, size: 18),
              label: Text(_range == null ? context.tr('date') : '${ymd(_range!.start)} → ${ymd(_range!.end)}'),
              onPressed: () async {
                final r = await showDateRangePicker(context: context, firstDate: DateTime(2015), lastDate: DateTime(now.year + 2));
                if (r != null) { _range = r; _fy = null; _refresh(); }
              },
            ),
            if (_projects.isNotEmpty)
              DropdownButton<int?>(
                value: _project,
                hint: Text(context.tr('investments')),
                items: [DropdownMenuItem<int?>(value: null, child: Text(context.tr('all'))), for (final p in _projects.cast<Map>()) DropdownMenuItem<int?>(value: (p['investment_id'] as num).toInt(), child: Text(p['title'].toString()))],
                onChanged: (v) { _project = v; _refresh(); },
              ),
          ]),
          FutureBuilder<dynamic>(
            future: _f,
            builder: (c, snap) {
              if (snap.connectionState != ConnectionState.done) return const Padding(padding: EdgeInsets.all(40), child: Center(child: CircularProgressIndicator()));
              if (snap.hasError) return Padding(padding: const EdgeInsets.all(24), child: Text(snap.error.toString()));
              final d = snap.data;
              if (d == null) return const SizedBox();
              return _body(context, d as Map);
            },
          ),
        ]),
      ),
    );
  }

  Widget _body(BuildContext context, Map d) {
    final t = d['totals'] as Map;
    final projects = (d['projects'] as List).cast<Map>();
    final monthly = (d['monthly'] as List).cast<Map>();
    final overdue = (d['overdue'] as List).cast<Map>();
    final risk = d['risk_exposure'] as Map;
    final alloc = (d['allocation']['by_project'] as List).cast<Map>();
    final byType = (d['allocation']['by_type'] as List).cast<Map>();
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      const SizedBox(height: 12),
      StatGrid([
        StatCard(context.tr('total_invested'), '৳ ${money(t['total_invested'])}'),
        StatCard(context.tr('total_profit'), '৳ ${money(t['total_profit'])}', color: Colors.green.shade700, sub: '${context.tr('roi')} ${percent(t['roi_percent'], digits: 2)}'),
        StatCard(context.tr('outstanding'), '৳ ${money(t['outstanding_principal'])}'),
        StatCard(context.tr('xirr'), t['xirr_percent'] == null ? '-' : percent(t['xirr_percent'], digits: 2), sub: '${context.tr('avg_monthly')} ${percent(t['avg_monthly_return_percent'], digits: 2)}'),
        StatCard(context.tr('expected'), '৳ ${money(t['expected_profit'])}', sub: '${context.tr('shortfall')} ৳ ${money(t['shortfall'])}'),
        StatCard(context.tr('risk_exposure'), percent(risk['high_risk_percent']), color: riskColor('high'), sub: '৳ ${money(risk['high_risk_amount'])}'),
      ]),
      SectionTitle(context.tr('allocation')),
      if (alloc.isEmpty)
        EmptyState(context.tr('empty'))
      else
        Card(
          child: Padding(
            padding: const EdgeInsets.all(12),
            child: Row(children: [
              SizedBox(
                width: 130, height: 130,
                child: PieChart(PieChartData(
                  sectionsSpace: 2, centerSpaceRadius: 28,
                  sections: [for (final (i, a) in alloc.indexed) PieChartSectionData(value: toNum(a['percent']).toDouble().clamp(0.01, 100), color: _palette[i % _palette.length], title: '', radius: 24)],
                )),
              ),
              const SizedBox(width: 12),
              Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                for (final (i, a) in alloc.indexed) Padding(padding: const EdgeInsets.symmetric(vertical: 2), child: Row(children: [Container(width: 10, height: 10, color: _palette[i % _palette.length]), const SizedBox(width: 6), Expanded(child: Text('${a['title']} (${context.tr(a['kind'] as String)})', overflow: TextOverflow.ellipsis)), Text('${a['percent']}%')])),
                const Divider(),
                for (final b in byType)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 1),
                    child: Row(children: [
                      Text(context.tr(b['kind'] as String)),
                      const SizedBox(width: 6),
                      Expanded(child: Text('${b['percent']}%  •  ৳ ${money(b['amount'])}', textAlign: TextAlign.end, overflow: TextOverflow.ellipsis, maxLines: 1)),
                    ]),
                  ),
              ])),
            ]),
          ),
        ),
      SectionTitle(context.tr('monthly_profit')),
      if (monthly.isEmpty)
        EmptyState(context.tr('empty'))
      else
        Card(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(8, 16, 12, 8),
            child: Column(children: [
              SizedBox(
                height: 200,
                child: BarChart(BarChartData(
                  gridData: const FlGridData(drawVerticalLine: false),
                  borderData: FlBorderData(show: false),
                  titlesData: FlTitlesData(
                    topTitles: const AxisTitles(sideTitles: SideTitles(showTitles: false)),
                    rightTitles: const AxisTitles(sideTitles: SideTitles(showTitles: false)),
                    leftTitles: AxisTitles(sideTitles: SideTitles(showTitles: true, reservedSize: 44, getTitlesWidget: (v, meta) => Text(_short(v), style: const TextStyle(fontSize: 10)))),
                    bottomTitles: AxisTitles(sideTitles: SideTitles(showTitles: true, reservedSize: 24, getTitlesWidget: (v, meta) {
                      final i = v.toInt();
                      return i >= 0 && i < monthly.length ? Padding(padding: const EdgeInsets.only(top: 4), child: Text(monthLabel(monthly[i]['month'].toString()), style: const TextStyle(fontSize: 10))) : const SizedBox();
                    })),
                  ),
                  barGroups: [
                    for (final (i, m) in monthly.indexed)
                      BarChartGroupData(x: i, barsSpace: 3, barRods: [
                        BarChartRodData(toY: toNum(m['actual']).toDouble(), color: kGreen, width: 9, borderRadius: BorderRadius.circular(2)),
                        BarChartRodData(toY: toNum(m['expected']).toDouble(), color: Colors.blueGrey.shade200, width: 9, borderRadius: BorderRadius.circular(2)),
                      ]),
                  ],
                )),
              ),
              Row(mainAxisAlignment: MainAxisAlignment.center, children: [Container(width: 10, height: 10, color: kGreen), Text('  ${context.tr('actual')}    '), Container(width: 10, height: 10, color: Colors.blueGrey.shade200), Text('  ${context.tr('expected')}')]),
            ]),
          ),
        ),
      SectionTitle(context.tr('investments')),
      for (final p in projects)
        Card(
          child: ListTile(
            title: Text(p['title'].toString()),
            subtitle: Text('${context.tr(p['kind'] as String)}${p['kind'] == 'group' ? ' (${percent(p['share_percent'])})' : ''}  •  ${context.tr('invested')} ৳ ${money(p['metrics']['total_invested'])}\n${context.tr('roi')} ${percent(p['metrics']['roi_percent'], digits: 2)}  •  XIRR ${p['metrics']['xirr_percent'] == null ? '-' : percent(p['metrics']['xirr_percent'])}'),
            isThreeLine: true,
            trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [Text('৳ ${money(p['metrics']['total_profit'])}', style: const TextStyle(fontWeight: FontWeight.w700, color: kGreen)), Text('${p['allocation_percent']}%', style: Theme.of(context).textTheme.bodySmall)]),
          ),
        ),
      SectionTitle('${context.tr('overdue')} (${overdue.length})'),
      if (overdue.isEmpty) Card(child: ListTile(leading: const Icon(Icons.check_circle, color: Colors.green), title: Text(context.tr('no_overdue')))),
      for (final o in overdue)
        Card(child: ListTile(leading: Icon(Icons.error_outline, color: Colors.red.shade700), title: Text(o['title'].toString()), subtitle: Text('${dateText(o['due_date'])}  •  ${o['days_overdue']}d'), trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [Text('৳ ${money(o['expected_amount'])}', style: const TextStyle(fontWeight: FontWeight.w700)), StatusPill(o['status'] as String?)]))),
      const SizedBox(height: 24),
    ]);
  }

  String _short(double v) {
    if (v >= 100000) return '${(v / 100000).toStringAsFixed(1)}L';
    if (v >= 1000) return '${(v / 1000).toStringAsFixed(0)}k';
    return v.toStringAsFixed(0);
  }
}
