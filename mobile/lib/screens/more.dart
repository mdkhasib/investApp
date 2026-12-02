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
import 'owner.dart';
import 'reports.dart';

class NotificationsScreen extends StatelessWidget {
  const NotificationsScreen({super.key});

  Future<void> _open(BuildContext context, Map n) async {
    final data = (n['data'] as Map?) ?? const {};
    Widget? page;
    if (data['group_id'] != null) {
      page = n['type'] == 'group_invite' ? const InvitationsScreen() : GroupDetailScreen(id: (data['group_id'] as num).toInt());
    } else if (data['investment_id'] != null) {
      page = InvestmentDetailScreen(id: (data['investment_id'] as num).toInt());
    } else if (data['post_id'] != null) {
      page = PostDetailScreen(id: (data['post_id'] as num).toInt());
    } else if (data['business_id'] != null) {
      page = BusinessProfileScreen(id: (data['business_id'] as num).toInt());
    }
    if (n['read'] != true) {
      try {
        await apiOf(context).post('/notifications/${n['id']}/read');
      } catch (_) {}
    }
    if (page != null && context.mounted) {
      Navigator.push(context, MaterialPageRoute(builder: (_) => page!));
    }
  }

  @override
  Widget build(BuildContext context) {
    return Loader(standalone: true,
      load: () => apiOf(context).get('/notifications'),
      builder: (context, d, reload) {
        final list = (d['data'] as List).cast<Map>();
        return Scaffold(
          appBar: AppBar(title: Text(context.tr('notifications')), actions: [TextButton(onPressed: () async { if (await guarded(context, () => apiOf(context).post('/notifications/read-all'))) reload(); }, child: Text(context.tr('mark_all_read')))]),
          body: list.isEmpty
              ? EmptyState(context.tr('empty'), icon: Icons.notifications_none)
              : RefreshIndicator(
                  onRefresh: reload,
                  child: ListView.separated(
                    itemCount: list.length,
                    separatorBuilder: (_, _) => const Divider(height: 1),
                    itemBuilder: (c, i) {
                      final n = list[i];
                      final unread = n['read'] != true;
                      return ListTile(
                        tileColor: unread ? kGreen.withValues(alpha: 0.06) : null,
                        leading: Icon(_icon(n['type'].toString()), color: unread ? kGreen : Colors.blueGrey),
                        title: Text(n['title'].toString(), style: TextStyle(fontWeight: unread ? FontWeight.w700 : FontWeight.w400)),
                        subtitle: Text('${n['body'] ?? ''}\n${dateText(n['created_at'])}'),
                        isThreeLine: true,
                        onTap: () => _open(context, n),
                      );
                    },
                  ),
                ),
        );
      },
    );
  }

  IconData _icon(String type) {
    if (type.startsWith('payment')) return Icons.event_available_outlined;
    if (type.startsWith('group')) return Icons.groups_outlined;
    if (type.startsWith('review') || type == 'business_warning') return Icons.rate_review_outlined;
    if (type.startsWith('post')) return Icons.campaign_outlined;
    if (type.startsWith('claim')) return Icons.verified_outlined;
    return Icons.notifications_none;
  }
}

class ProfileScreen extends StatelessWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    final u = s.user ?? {};
    return Scaffold(
      appBar: AppBar(title: Text(context.tr('profile'))),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Card(child: ListTile(leading: const CircleAvatar(backgroundColor: kGreen, child: Icon(Icons.person, color: Colors.white)), title: Text(u['name']?.toString() ?? ''), subtitle: Text(u['phone']?.toString() ?? ''))),
        const SizedBox(height: 8),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(12),
            child: Row(children: [
              Expanded(child: Text(context.tr('language'))),
              SegmentedButton<String>(segments: const [ButtonSegment(value: 'bn', label: Text('বাংলা')), ButtonSegment(value: 'en', label: Text('EN'))], selected: {s.lang}, onSelectionChanged: (v) => s.setLang(v.first)),
            ]),
          ),
        ),
        Card(child: ListTile(leading: const Icon(Icons.notifications_none), title: Text(context.tr('notifications')), onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const NotificationsScreen())))),
        if (!s.isOwnerAccount) Card(child: ListTile(leading: const Icon(Icons.insert_chart_outlined), title: Text(context.tr('reports')), onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const ReportsScreen())))),
        if (!s.isOwnerAccount) Card(child: ListTile(leading: const Icon(Icons.storefront_outlined), title: Text(context.tr('owner_title')), subtitle: Text(context.tr('acct_owner_hint')), onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const OwnerHomeScreen())))),
        Card(child: ListTile(leading: const Icon(Icons.mail_outline), title: Text(context.tr('invitations')), onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const InvitationsScreen())))),
        Card(child: ListTile(leading: const Icon(Icons.rate_review_outlined), title: Text(context.tr('my_reviews')), onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const MyReviewsScreen())))),
        Card(
          child: ListTile(
            leading: const Icon(Icons.settings_ethernet),
            title: Text(context.tr('server')),
            subtitle: Text(s.baseUrl),
            onTap: () async {
              final c = TextEditingController(text: s.baseUrl);
              final ok = await showDialog<bool>(
                context: context,
                builder: (ctx) => AlertDialog(
                  title: Text(ctx.tr('server')),
                  content: TextField(controller: c, decoration: const InputDecoration(border: OutlineInputBorder())),
                  actions: [TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(ctx.tr('cancel'))), FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(ctx.tr('save')))],
                ),
              );
              if (ok == true) await s.setBaseUrl(c.text);
            },
          ),
        ),
        const SizedBox(height: 8),
        OutlinedButton.icon(onPressed: s.logout, icon: const Icon(Icons.logout), label: Text(context.tr('logout'))),
      ]),
    );
  }
}

class MyReviewsScreen extends StatelessWidget {
  const MyReviewsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.tr('my_reviews'))),
      body: Loader(
        load: () => apiOf(context).get('/my/reviews'),
        builder: (context, d, reload) {
          final list = (d['data'] as List).cast<Map>();
          if (list.isEmpty) return EmptyState(context.tr('empty'));
          return ListView(padding: const EdgeInsets.all(16), children: [
            for (final r in list)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Row(children: [Expanded(child: Text(r['business_name']?.toString() ?? '', style: const TextStyle(fontWeight: FontWeight.w700))), Pill(r['status'].toString(), r['status'] == 'approved' ? Colors.green.shade700 : (r['status'] == 'rejected' ? Colors.red.shade700 : Colors.orange.shade800))]),
                    Text(r['body'].toString(), maxLines: 3, overflow: TextOverflow.ellipsis),
                    if (r['moderator_note'] != null) Padding(padding: const EdgeInsets.only(top: 6), child: Text('Moderator: ${r['moderator_note']}', style: const TextStyle(color: Colors.black54))),
                    if (r['status'] == 'needs_info') TextButton(onPressed: () => _reply(context, (r['id'] as num).toInt(), reload), child: const Text('Send more information')),
                  ]),
                ),
              ),
          ]);
        },
      ),
    );
  }

  Future<void> _reply(BuildContext context, int id, Future<void> Function() reload) async {
    final msg = TextEditingController();
    final files = <String>[];
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setS) => AlertDialog(
          title: const Text('More information'),
          content: SingleChildScrollView(child: Column(mainAxisSize: MainAxisSize.min, children: [
            Field(msg, ctx.tr('comment'), lines: 3),
            for (final f in files) Text(f.split(RegExp(r'[\\/]')).last, style: const TextStyle(fontSize: 12)),
            TextButton.icon(onPressed: () async { final p = await pickManyPaths(); setS(() => files.addAll(p)); }, icon: const Icon(Icons.attach_file), label: Text(ctx.tr('add_evidence'))),
          ])),
          actions: [TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(ctx.tr('cancel'))), FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(ctx.tr('send')))],
        ),
      ),
    );
    if (ok == true && context.mounted) {
      if (await guarded(context, () => apiOf(context).upload('/reviews/$id/info', fields: {'message': msg.text}, files: {'evidence[]': files}))) reload();
    }
  }
}
