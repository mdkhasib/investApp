import 'package:flutter/material.dart';

import '../core/fmt.dart';
import '../core/l10n.dart';
import '../core/widgets.dart';
import 'feed.dart';
import 'investments.dart';
import 'owner.dart';

/// Business search by name, phone, area or category with risk-level filters.
/// In [pickMode] tapping a result returns it to the caller (used by Add Investment / Create Group).
class BusinessSearchScreen extends StatefulWidget {
  const BusinessSearchScreen({super.key, this.pickMode = false});
  final bool pickMode;

  @override
  State<BusinessSearchScreen> createState() => _BusinessSearchScreenState();
}

class _BusinessSearchScreenState extends State<BusinessSearchScreen> {
  final _q = TextEditingController();
  final Set<String> _risk = {};
  late Future<dynamic> _f = _load();

  Future<dynamic> _load() => apiOf(context).get('/businesses', query: {'q': _q.text.trim(), if (_risk.isNotEmpty) 'risk_level': _risk.join(',')});

  void _search() {
    setState(() {
      _f = _load();
    });
  }

  @override
  void initState() {
    super.initState();
    _f = Future.value({'data': []});
    WidgetsBinding.instance.addPostFrameCallback((_) => _search());
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.tr(widget.pickMode ? 'pick_business' : 'businesses'))),
      floatingActionButton: FloatingActionButton(heroTag: null, 
        onPressed: () async {
          final nav = Navigator.of(context);
          final b = await nav.push<Map>(MaterialPageRoute(builder: (_) => const AddBusinessScreen()));
          if (b != null && mounted) {
            if (widget.pickMode) {
              nav.pop(b);
            } else {
              _search();
            }
          }
        },
        tooltip: context.tr('add_business'),
        child: const Icon(Icons.add_business_outlined),
      ),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
          child: TextField(
            controller: _q,
            textInputAction: TextInputAction.search,
            onSubmitted: (_) => _search(),
            decoration: InputDecoration(hintText: '${context.tr('search')}: name, phone, area', prefixIcon: const Icon(Icons.search), border: const OutlineInputBorder(), suffixIcon: IconButton(icon: const Icon(Icons.arrow_forward), onPressed: _search)),
          ),
        ),
        SizedBox(
          height: 48,
          child: ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.symmetric(horizontal: 12), children: [
            for (final l in ['low', 'medium', 'high', 'very_high'])
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 6),
                child: FilterChip(
                  label: Text(context.tr('risk_$l')),
                  selected: _risk.contains(l),
                  onSelected: (v) {
                    setState(() => v ? _risk.add(l) : _risk.remove(l));
                    _search();
                  },
                ),
              ),
          ]),
        ),
        Expanded(
          child: FutureBuilder<dynamic>(
            future: _f,
            builder: (c, snap) {
              if (snap.connectionState != ConnectionState.done) return const Center(child: CircularProgressIndicator());
              if (snap.hasError) return Center(child: Text(snap.error.toString()));
              final list = (snap.data['data'] as List);
              if (list.isEmpty) return EmptyState(context.tr('empty'), icon: Icons.storefront_outlined);
              return ListView.builder(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 90),
                itemCount: list.length,
                itemBuilder: (c, i) {
                  final b = list[i] as Map;
                  return Card(
                    child: ListTile(
                      onTap: () {
                        if (widget.pickMode) {
                          Navigator.pop(context, b);
                        } else {
                          Navigator.push(context, MaterialPageRoute(builder: (_) => BusinessProfileScreen(id: (b['id'] as num).toInt())));
                        }
                      },
                      title: Text(b['name'].toString(), style: const TextStyle(fontWeight: FontWeight.w700)),
                      subtitle: Text([b['category'], b['area'], b['phone']].where((e) => e != null && e.toString().isNotEmpty).join(' • ')),
                      trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                        RiskPill(b['risk_level'] as String?),
                        if (b['risk_score'] != null) Text('${toNum(b['risk_score']).toStringAsFixed(0)}/100', style: Theme.of(context).textTheme.bodySmall),
                      ]),
                    ),
                  );
                },
              );
            },
          ),
        ),
      ]),
    );
  }
}

class AddBusinessScreen extends StatefulWidget {
  const AddBusinessScreen({super.key});

  @override
  State<AddBusinessScreen> createState() => _AddBusinessScreenState();
}

class _AddBusinessScreenState extends State<AddBusinessScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _owner = TextEditingController();
  final _phone = TextEditingController();
  final _category = TextEditingController();
  final _area = TextEditingController();
  final _years = TextEditingController();
  String _type = 'business';

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.tr('add_business'))),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          Wrap(spacing: 8, children: [for (final t in ['business', 'individual', 'shop']) ChoiceChip(label: Text(t), selected: _type == t, onSelected: (_) => setState(() => _type = t))]),
          const SizedBox(height: 12),
          Field(_name, context.tr('name'), required: true),
          Field(_owner, 'Owner'),
          Field(_phone, context.tr('phone'), phone: true),
          Field(_category, 'Category'),
          Field(_area, 'Area'),
          Field(_years, 'Years in operation', number: true, decimal: false),
          BusyButton(label: context.tr('save'), onPressed: () async {
            if (!_form.currentState!.validate()) return;
            Map? created;
            final ok = await guarded(context, () async {
              final r = await apiOf(context).post('/businesses', {
                'name': _name.text.trim(), 'type': _type,
                if (_owner.text.isNotEmpty) 'owner_name': _owner.text,
                if (_phone.text.isNotEmpty) 'phone': _phone.text,
                if (_category.text.isNotEmpty) 'category': _category.text,
                if (_area.text.isNotEmpty) 'area': _area.text,
                if (_years.text.isNotEmpty) 'years_in_operation': int.parse(_years.text),
              });
              created = r['business'] as Map;
            });
            if (ok && context.mounted) Navigator.pop(context, created);
          }),
        ]),
      ),
    );
  }
}

class BusinessProfileScreen extends StatelessWidget {
  const BusinessProfileScreen({super.key, required this.id});
  final int id;

  @override
  Widget build(BuildContext context) {
    return Loader(standalone: true,
      load: () async {
        final api = apiOf(context);
        final r = await api.get('/businesses/$id') as Map;
        try {
          r['updates'] = (await api.get('/feed', query: {'business_id': id}))['data'];
        } catch (_) {
          r['updates'] = [];
        }
        return r;
      },
      builder: (context, d, reload) {
        final b = d['business'] as Map;
        final updates = ((d['updates'] as List?) ?? const []).cast<Map>();
        final stats = d['stats'] as Map;
        final reviews = d['reviews'] as List;
        final factors = stats['risk_factors'] as Map?;
        final isOwner = b['is_owner'] == true;
        return Scaffold(
          appBar: AppBar(title: Text(b['name'].toString())),
          bottomNavigationBar: SafeArea(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Row(children: [
                Expanded(child: OutlinedButton.icon(onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => WriteReviewScreen(businessId: id, businessName: b['name'].toString()))).then((_) => reload()), icon: const Icon(Icons.rate_review_outlined), label: Text(context.tr('write_review')))),
                const SizedBox(width: 8),
                Expanded(child: FilledButton.icon(onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => AddInvestmentScreen(business: b))), icon: const Icon(Icons.add_chart), label: Text(context.tr('invest_here')))),
              ]),
            ),
          ),
          body: RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Row(children: [
                      Container(
                        width: 64, height: 64, alignment: Alignment.center,
                        decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: riskColor(b['risk_level'] as String?), width: 4)),
                        child: Text(b['risk_score'] == null ? '-' : toNum(b['risk_score']).toStringAsFixed(0), style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
                      ),
                      const SizedBox(width: 14),
                      Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        RiskPill(b['risk_level'] as String?),
                        const SizedBox(height: 4),
                        Text(context.tr('rec_${b['recommendation']}'), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                        if (b['is_verified'] == true) const Row(children: [Icon(Icons.verified, size: 16, color: Colors.green), SizedBox(width: 4), Text('Verified documents')]),
                      ])),
                    ]),
                    if (b['recommendation_reason'] != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text(b['recommendation_reason'].toString())),
                    const Divider(height: 24),
                    Text([b['type'], b['category'], b['area']].where((e) => e != null && e.toString().isNotEmpty).join(' • ')),
                    if (b['owner_name'] != null) Text('Owner: ${b['owner_name']}'),
                    if (b['years_in_operation'] != null) Text('${b['years_in_operation']} years in operation'),
                    Text('${stats['investors_tracking']} investors tracking  •  ${stats['review_count']} ${context.tr('reviews').toLowerCase()}'
                        '${stats['average_rating'] != null ? '  •  ${stats['average_rating']}★' : ''}'),
                  ]),
                ),
              ),
              if (factors != null) ...[
                SectionTitle(context.tr('risk_score')),
                for (final f in ['payment', 'negative', 'documents', 'rating', 'history'])
                  if (factors[f] != null)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [Text('${_factorName(f)}  (${factors[f]['weight']}%)'), Text(toNum(factors[f]['value']).toStringAsFixed(0))]),
                        const SizedBox(height: 3),
                        LinearProgressIndicator(value: (toNum(factors[f]['value']) / 100).clamp(0, 1).toDouble(), minHeight: 6, borderRadius: BorderRadius.circular(4)),
                      ]),
                    ),
              ],
              if (updates.isNotEmpty) ...[
                SectionTitle(context.tr('latest_updates')),
                for (final p in updates.take(3)) PostCard(p, showBusiness: false, onChanged: reload),
              ],
              if (isOwner && b['claim_status'] == 'approved')
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: FilledButton.tonalIcon(onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => OwnerBusinessScreen(id: id))).then((_) => reload()), icon: const Icon(Icons.campaign_outlined), label: Text(context.tr('post_new'))),
                ),
              SectionTitle(context.tr('reviews')),
              if (reviews.isEmpty) EmptyState(context.tr('no_reviews'), icon: Icons.rate_review_outlined),
              for (final r in reviews) _ReviewCard(r as Map, isOwner: isOwner, reload: reload),
              if (!isOwner && (b['claim_status'] == 'none' || b['claim_status'] == 'rejected'))
                TextButton.icon(
                  onPressed: () async {
                    if (await guarded(context, () => apiOf(context).post('/businesses/$id/claim'))) {
                      if (context.mounted) toast(context, 'Claim sent to the admin');
                      reload();
                    }
                  },
                  icon: const Icon(Icons.badge_outlined),
                  label: Text(context.tr('claim_profile')),
                ),
              if (isOwner)
                TextButton.icon(
                  onPressed: () async {
                    final path = await pickFilePath();
                    if (path == null || !context.mounted) return;
                    final type = await showDialog<String>(
                      context: context,
                      builder: (ctx) => SimpleDialog(title: const Text('Document type'), children: [for (final t in ['trade_license', 'tin', 'address', 'ownership', 'other']) SimpleDialogOption(onPressed: () => Navigator.pop(ctx, t), child: Text(t))]),
                    );
                    if (type == null || !context.mounted) return;
                    if (await guarded(context, () => apiOf(context).upload('/businesses/$id/documents', fields: {'type': type}, files: {'file': [path]}))) {
                      if (context.mounted) toast(context, context.tr('saved'));
                    }
                  },
                  icon: const Icon(Icons.upload_file),
                  label: const Text('Upload verification document'),
                ),
              const SizedBox(height: 60),
            ]),
          ),
        );
      },
    );
  }

  String _factorName(String f) => switch (f) {
        'payment' => 'Payment track record',
        'negative' => 'Verified negative reports',
        'documents' => 'Document verification',
        'rating' => 'Average verified rating',
        _ => 'Time in business',
      };
}

class _ReviewCard extends StatelessWidget {
  const _ReviewCard(this.r, {required this.isOwner, required this.reload});
  final Map r;
  final bool isOwner;
  final Future<void> Function() reload;

  @override
  Widget build(BuildContext context) {
    final type = r['type'] as String;
    final color = type == 'positive' ? Colors.green.shade700 : (type == 'general' ? Colors.blueGrey : Colors.red.shade700);
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [Pill(context.tr(type), color), const SizedBox(width: 8), Text('${r['ratings']['overall']}★', style: const TextStyle(fontWeight: FontWeight.w700)), const Spacer(), Text(dateText(r['published_at']), style: Theme.of(context).textTheme.bodySmall)]),
          if (r['title'] != null) Padding(padding: const EdgeInsets.only(top: 6), child: Text(r['title'].toString(), style: const TextStyle(fontWeight: FontWeight.w700))),
          const SizedBox(height: 4),
          Text(r['body'].toString()),
          const SizedBox(height: 6),
          Row(children: [
            Text(r['reviewer'].toString(), style: Theme.of(context).textTheme.bodySmall),
            const Spacer(),
            if (r['evidence_verified'] == true) Row(children: [const Icon(Icons.verified, size: 14, color: Colors.green), const SizedBox(width: 3), Text(context.tr('evidence_verified'), style: const TextStyle(fontSize: 12, color: Colors.green))]),
          ]),
          for (final rep in (r['replies'] as List))
            Container(
              margin: const EdgeInsets.only(top: 8),
              padding: const EdgeInsets.all(8),
              decoration: BoxDecoration(color: Colors.black.withValues(alpha: 0.04), borderRadius: BorderRadius.circular(8)),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(context.tr('owner_reply'), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)), Text(rep['body'].toString())]),
            ),
          Align(
            alignment: Alignment.centerRight,
            child: Wrap(children: [
              if (isOwner) TextButton(onPressed: () => _text(context, 'Reply', (t) => apiOf(context).post('/reviews/${r['id']}/reply', {'body': t})), child: const Text('Reply')),
              // only the reviewer or the claimed owner may dispute; the server enforces it too
              if (isOwner || r['mine'] == true) TextButton(onPressed: () => _text(context, 'Dispute', (t) => apiOf(context).post('/reviews/${r['id']}/disputes', {'reason': t})), child: const Text('Dispute')),
            ]),
          ),
        ]),
      ),
    );
  }

  Future<void> _text(BuildContext context, String title, Future<dynamic> Function(String) send) async {
    final c = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(title),
        content: TextField(controller: c, maxLines: 4, decoration: const InputDecoration(border: OutlineInputBorder())),
        actions: [TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(ctx.tr('cancel'))), FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(ctx.tr('send')))],
      ),
    );
    if (ok == true && context.mounted) {
      if (await guarded(context, () => send(c.text.trim()))) {
        if (context.mounted) toast(context, context.tr('saved'));
        reload();
      }
    }
  }
}

class WriteReviewScreen extends StatefulWidget {
  const WriteReviewScreen({super.key, required this.businessId, required this.businessName});
  final int businessId;
  final String businessName;

  @override
  State<WriteReviewScreen> createState() => _WriteReviewScreenState();
}

class _WriteReviewScreenState extends State<WriteReviewScreen> {
  String _type = 'positive';
  final _ratings = {'payment': 0, 'honesty': 0, 'communication': 0, 'documentation': 0, 'overall': 0};
  final _title = TextEditingController();
  final _body = TextEditingController();
  final List<String> _files = [];

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.businessName)),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Text(context.tr('review_type'), style: Theme.of(context).textTheme.labelLarge),
        Wrap(spacing: 8, children: [for (final t in ['positive', 'negative', 'warning', 'general']) ChoiceChip(label: Text(context.tr(t)), selected: _type == t, onSelected: (_) => setState(() => _type = t))]),
        const SizedBox(height: 12),
        for (final k in _ratings.keys)
          Row(children: [
            Expanded(child: Text(context.tr('rate_$k'))),
            for (var s = 1; s <= 5; s++) IconButton(visualDensity: VisualDensity.compact, icon: Icon(s <= _ratings[k]! ? Icons.star : Icons.star_border, color: Colors.amber.shade700), onPressed: () => setState(() => _ratings[k] = s)),
          ]),
        const SizedBox(height: 8),
        Field(_title, context.tr('title')),
        Field(_body, context.tr('comment'), lines: 5),
        Text(context.tr('evidence'), style: Theme.of(context).textTheme.labelLarge),
        for (final f in _files) ListTile(dense: true, leading: const Icon(Icons.attach_file), title: Text(f.split(RegExp(r'[\\/]')).last), trailing: IconButton(icon: const Icon(Icons.close), onPressed: () => setState(() => _files.remove(f)))),
        Align(alignment: Alignment.centerLeft, child: TextButton.icon(onPressed: () async { final p = await pickManyPaths(); setState(() => _files.addAll(p.where((e) => !_files.contains(e)))); }, icon: const Icon(Icons.add_photo_alternate_outlined), label: Text(context.tr('add_evidence')))),
        const SizedBox(height: 8),
        BusyButton(label: context.tr('submit'), onPressed: () async {
          if (_ratings['overall'] == 0) {
            toast(context, '${context.tr('rate_overall')}: ${context.tr('required')}', error: true);
            return;
          }
          if (_body.text.trim().length < 10) {
            toast(context, '${context.tr('comment')}: min 10', error: true);
            return;
          }
          final ok = await guarded(context, () => apiOf(context).upload('/businesses/${widget.businessId}/reviews', fields: {
                'type': _type,
                for (final e in _ratings.entries) if (e.value > 0) 'rating_${e.key}': e.value,
                if (_title.text.isNotEmpty) 'title': _title.text,
                'body': _body.text.trim(),
              }, files: {'evidence[]': _files}));
          if (ok && context.mounted) {
            toast(context, context.tr('review_sent'));
            Navigator.pop(context);
          }
        }),
      ]),
    );
  }
}
