import 'package:flutter/material.dart';

import '../core/l10n.dart';
import '../core/widgets.dart';
import 'businesses.dart';
import 'feed.dart';
import 'more.dart';

Color _claimColor(String? s) => switch (s) {
      'approved' => Colors.green.shade700,
      'pending' => Colors.orange.shade800,
      _ => Colors.red.shade700,
    };

/// Everything a business owner manages: the businesses they own or asked to own.
class OwnerHomeScreen extends StatelessWidget {
  const OwnerHomeScreen({super.key});

  Future<void> _claim(BuildContext context, Map business, Future<void> Function() reload) async {
    if (await guarded(context, () => apiOf(context).post('/businesses/${business['id']}/claim'))) {
      if (context.mounted) toast(context, context.tr('owner_claim_sent'));
      reload();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.tr('owner_title')), actions: [
        IconButton(icon: const Icon(Icons.notifications_none), onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const NotificationsScreen()))),
      ]),
      body: Loader(
        load: () => apiOf(context).get('/my/businesses'),
        builder: (context, d, reload) {
          final list = (d['data'] as List).cast<Map>();
          return RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              if (list.isEmpty) EmptyState(context.tr('owner_empty'), icon: Icons.storefront_outlined),
              for (final b in list) _BusinessTile(b, onOpen: () => Navigator.push(context, MaterialPageRoute(builder: (_) => OwnerBusinessScreen(id: (b['id'] as num).toInt()))).then((_) => reload())),
              const SizedBox(height: 8),
              FilledButton.icon(
                onPressed: () async {
                  final created = await Navigator.push<Map>(context, MaterialPageRoute(builder: (_) => const AddBusinessScreen()));
                  if (created != null && context.mounted) await _claim(context, created, reload);
                },
                icon: const Icon(Icons.add_business_outlined),
                label: Text(context.tr('owner_add')),
              ),
              const SizedBox(height: 8),
              OutlinedButton.icon(
                onPressed: () async {
                  final picked = await Navigator.push<Map>(context, MaterialPageRoute(builder: (_) => const BusinessSearchScreen(pickMode: true)));
                  if (picked != null && context.mounted) await _claim(context, picked, reload);
                },
                icon: const Icon(Icons.search),
                label: Text(context.tr('owner_claim')),
              ),
            ]),
          );
        },
      ),
    );
  }
}

class _BusinessTile extends StatelessWidget {
  const _BusinessTile(this.b, {required this.onOpen});
  final Map b;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final state = b['claim_status']?.toString();
    return Card(
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: onOpen,
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Expanded(child: Text(b['name'].toString(), style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800))),
              Pill(context.tr('claim_state_$state'), _claimColor(state)),
            ]),
            Text([b['category'], b['area']].where((e) => e != null && e.toString().isNotEmpty).join(' • '), style: const TextStyle(color: Colors.black54)),
            const SizedBox(height: 10),
            Row(children: [
              _Stat(Icons.campaign_outlined, '${b['posts_count']}', context.tr('owner_posts')),
              _Stat(Icons.chat_bubble_outline, '${b['comments_count']}', context.tr('owner_comments')),
              _Stat(Icons.groups_outlined, '${b['investors_tracking']}', context.tr('owner_investors')),
              _Stat(Icons.star_border, '${b['review_count']}', context.tr('owner_reviews')),
            ]),
          ]),
        ),
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat(this.icon, this.value, this.label);
  final IconData icon;
  final String value;
  final String label;

  @override
  Widget build(BuildContext context) => Expanded(
        child: Column(children: [
          Icon(icon, size: 20, color: kGreen),
          Text(value, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
          Text(label, style: const TextStyle(fontSize: 11, color: Colors.black54), overflow: TextOverflow.ellipsis),
        ]),
      );
}

/// One business: its approval state, its posts, and the button to write a new one.
class OwnerBusinessScreen extends StatelessWidget {
  const OwnerBusinessScreen({super.key, required this.id});
  final int id;

  @override
  Widget build(BuildContext context) {
    return Loader(
      standalone: true,
      load: () async {
        final api = apiOf(context);
        final results = await Future.wait([api.get('/businesses/$id'), api.get('/feed', query: {'business_id': id})]);
        return {'business': results[0]['business'], 'posts': results[1]['data']};
      },
      builder: (context, d, reload) {
        final b = d['business'] as Map;
        final posts = (d['posts'] as List).cast<Map>();
        final approved = b['claim_status'] == 'approved' && b['is_owner'] == true;
        final state = b['claim_status']?.toString();
        return Scaffold(
          appBar: AppBar(title: Text(b['name'].toString()), actions: [
            IconButton(
              tooltip: context.tr('businesses'),
              icon: const Icon(Icons.open_in_new),
              onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => BusinessProfileScreen(id: id))),
            ),
          ]),
          floatingActionButton: approved
              ? FloatingActionButton.extended(
                  heroTag: null,
                  onPressed: () async {
                    final saved = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => PostEditorScreen(businessId: id)));
                    if (saved == true) reload();
                  },
                  icon: const Icon(Icons.edit_note),
                  label: Text(context.tr('post_new')),
                )
              : null,
          body: RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.fromLTRB(16, 16, 16, 90), children: [
              Card(
                child: ListTile(
                  leading: Icon(state == 'approved' ? Icons.verified : Icons.hourglass_top, color: _claimColor(state)),
                  title: Text(context.tr('claim_state_$state'), style: TextStyle(fontWeight: FontWeight.w700, color: _claimColor(state))),
                  subtitle: state == 'approved' ? null : Text(context.tr('owner_pending_help')),
                ),
              ),
              SectionTitle('${context.tr('owner_posts')} (${posts.length})'),
              if (posts.isEmpty) EmptyState(context.tr('owner_no_posts'), icon: Icons.campaign_outlined),
              for (final p in posts) PostCard(p, showBusiness: false, onChanged: reload),
            ]),
          ),
        );
      },
    );
  }
}
