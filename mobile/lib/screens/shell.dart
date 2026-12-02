import 'package:flutter/material.dart';

import 'package:provider/provider.dart';

import '../core/fmt.dart';
import '../core/l10n.dart';
import '../core/state.dart';
import '../core/widgets.dart';
import 'businesses.dart';
import 'feed.dart';
import 'groups.dart';
import 'investments.dart';
import 'more.dart';
import 'owner.dart';
import 'reports.dart';

class Shell extends StatefulWidget {
  const Shell({super.key});

  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> {
  int _i = 0;

  @override
  Widget build(BuildContext context) {
    final owner = context.watch<AppState>().isOwnerAccount;
    // Business owners get their own home; investors keep the portfolio tabs.
    final tabs = owner
        ? <(Widget, IconData, IconData, String)>[
            (const OwnerHomeScreen(), Icons.storefront_outlined, Icons.storefront, 'owner_tab'),
            (const FeedScreen(), Icons.campaign_outlined, Icons.campaign, 'feed_tab'),
            (const BusinessSearchScreen(), Icons.search, Icons.search, 'businesses'),
            (const ProfileScreen(), Icons.person_outline, Icons.person, 'profile'),
          ]
        : <(Widget, IconData, IconData, String)>[
            (const DashboardScreen(), Icons.home_outlined, Icons.home, 'home'),
            (const InvestmentsScreen(), Icons.trending_up, Icons.trending_up, 'investments'),
            (const FeedScreen(), Icons.campaign_outlined, Icons.campaign, 'feed_tab'),
            (const BusinessSearchScreen(), Icons.storefront_outlined, Icons.storefront, 'businesses'),
            (const ProfileScreen(), Icons.person_outline, Icons.person, 'profile'),
          ];
    if (_i >= tabs.length) _i = 0;
    return Scaffold(
      body: IndexedStack(index: _i, children: [for (final t in tabs) t.$1]),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _i,
        onDestinationSelected: (v) => setState(() => _i = v),
        destinations: [for (final t in tabs) NavigationDestination(icon: Icon(t.$2), selectedIcon: Icon(t.$3), label: context.tr(t.$4))],
      ),
    );
  }
}

class DashboardScreen extends StatelessWidget {
  const DashboardScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.tr('app_name')), actions: [
        IconButton(tooltip: context.tr('reports'), icon: const Icon(Icons.insert_chart_outlined), onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const ReportsScreen()))),
        IconButton(icon: const Icon(Icons.notifications_none), onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const NotificationsScreen()))),
      ]),
      body: Loader(
        load: () => apiOf(context).get('/dashboard'),
        builder: (context, d, reload) {
          final upcoming = (d['upcoming'] as List);
          final overdue = (d['overdue'] as List);
          final risk = d['risk_exposure'] as Map;
          return RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              StatGrid([
                StatCard(context.tr('total_invested'), '৳ ${money(d['total_invested'])}', icon: Icons.account_balance_wallet_outlined),
                StatCard(context.tr('profit_this_month'), '৳ ${money(d['profit_this_month'])}', color: Colors.green.shade700, icon: Icons.trending_up),
                StatCard(context.tr('total_profit'), '৳ ${money(d['total_profit'])}', sub: '${context.tr('roi')} ${percent(d['roi_percent'])}'),
                StatCard(context.tr('outstanding'), '৳ ${money(d['outstanding_principal'])}', sub: 'XIRR ${d['xirr_percent'] == null ? '-' : percent(d['xirr_percent'])}'),
              ]),
              Row(children: [
                Expanded(child: OutlinedButton.icon(onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const AddInvestmentScreen())).then((_) => reload()), icon: const Icon(Icons.add), label: Text(context.tr('add_investment')))),
                const SizedBox(width: 8),
                Expanded(child: OutlinedButton.icon(onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GroupCreateScreen())).then((_) => reload()), icon: const Icon(Icons.group_add_outlined), label: Text(context.tr('create_group')))),
              ]),
              SectionTitle('${context.tr('overdue')} (${d['overdue_count']})'),
              if (overdue.isEmpty) Card(child: ListTile(leading: const Icon(Icons.check_circle, color: Colors.green), title: Text(context.tr('no_overdue')))),
              for (final o in overdue) _dueTile(context, o as Map, reload),
              SectionTitle(context.tr('upcoming')),
              if (upcoming.isEmpty) Card(child: ListTile(title: Text(context.tr('no_upcoming')))),
              for (final u in upcoming) _dueTile(context, u as Map, reload),
              if (toNum(risk['high_risk_percent']) > 0) ...[
                SectionTitle(context.tr('risk_exposure')),
                Card(child: ListTile(leading: Icon(Icons.warning_amber_rounded, color: riskColor('high')), title: Text('৳ ${money(risk['high_risk_amount'])}'), trailing: Text(percent(risk['high_risk_percent']), style: const TextStyle(fontWeight: FontWeight.w700)))),
              ],
            ]),
          );
        },
      ),
    );
  }

  Widget _dueTile(BuildContext context, Map p, Future<void> Function() reload) {
    final late = p['status'] == 'overdue' || p['status'] == 'missed';
    return Card(
      child: ListTile(
        onTap: () {
          if (p['kind'] == 'group') {
            Navigator.push(context, MaterialPageRoute(builder: (_) => GroupDetailScreen(id: (p['group_id'] as num).toInt()))).then((_) => reload());
          } else {
            Navigator.push(context, MaterialPageRoute(builder: (_) => InvestmentDetailScreen(id: (p['investment_id'] as num).toInt()))).then((_) => reload());
          }
        },
        leading: Icon(late ? Icons.error_outline : Icons.event, color: late ? Colors.red.shade700 : Colors.blueGrey),
        title: Text(p['title'].toString()),
        subtitle: Text('${context.tr('due')}: ${dateText(p['due_date'])}${late ? '  •  ${p['days_overdue']}d' : ''}'),
        trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
          Text('৳ ${money(p['expected_amount'])}', style: const TextStyle(fontWeight: FontWeight.w700)),
          StatusPill(p['status'] as String?),
        ]),
      ),
    );
  }
}
