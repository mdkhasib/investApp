import 'package:flutter/material.dart';

import '../core/api.dart';
import '../core/fmt.dart';
import '../core/l10n.dart';
import '../core/widgets.dart';
import 'businesses.dart';
import 'more.dart';

/// "5 min ago" style time, in the app language.
String ago(BuildContext context, dynamic iso) {
  final t = DateTime.tryParse(iso?.toString() ?? '')?.toLocal();
  if (t == null) return '';
  final d = DateTime.now().difference(t);
  final bn = Localizations.localeOf(context).languageCode == 'bn';
  String n(int v, String en, String b) => bn ? '$v $b আগে' : '$v $en ago';
  if (d.inMinutes < 1) return bn ? 'এইমাত্র' : 'just now';
  if (d.inMinutes < 60) return n(d.inMinutes, 'min', 'মিনিট');
  if (d.inHours < 24) return n(d.inHours, 'h', 'ঘণ্টা');
  if (d.inDays < 30) return n(d.inDays, 'd', 'দিন');
  return dateText(iso);
}

/// The news and offers feed: what business owners posted, newest first.
class FeedScreen extends StatefulWidget {
  const FeedScreen({super.key});

  @override
  State<FeedScreen> createState() => _FeedScreenState();
}

class _FeedScreenState extends State<FeedScreen> {
  final List<Map> _posts = [];
  String _filter = 'all'; // all | news | offer | following
  int _page = 0;
  int _last = 1;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load(reset: true));
  }

  Future<void> _load({bool reset = false}) async {
    if (reset) {
      _page = 0;
      _last = 1;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final r = await apiOf(context).get('/feed', query: {
        'page': _page + 1,
        if (_filter == 'news' || _filter == 'offer') 'kind': _filter,
        if (_filter == 'following') 'scope': 'following',
      });
      if (!mounted) return;
      setState(() {
        if (reset) _posts.clear();
        _posts.addAll((r['data'] as List).cast<Map>());
        _page = (r['meta']['current_page'] as num).toInt();
        _last = (r['meta']['last_page'] as num).toInt();
        _loading = false;
      });
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _error = e.message;
          _loading = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final chips = {'all': 'feed_all', 'news': 'feed_news', 'offer': 'feed_offers', 'following': 'feed_mine'};
    return Scaffold(
      appBar: AppBar(title: Text(context.tr('feed_title')), actions: [
        IconButton(icon: const Icon(Icons.notifications_none), onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const NotificationsScreen()))),
      ]),
      body: Column(children: [
        SizedBox(
          height: 52,
          child: ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.symmetric(horizontal: 12), children: [
            for (final e in chips.entries)
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 8),
                child: ChoiceChip(
                  label: Text(context.tr(e.value)),
                  selected: _filter == e.key,
                  onSelected: (_) {
                    setState(() => _filter = e.key);
                    _load(reset: true);
                  },
                ),
              ),
          ]),
        ),
        Expanded(
          child: RefreshIndicator(
            onRefresh: () => _load(reset: true),
            child: _posts.isEmpty
                ? ListView(children: [
                    SizedBox(
                      height: 360,
                      child: _loading
                          ? const Center(child: CircularProgressIndicator())
                          : _error != null
                              ? Center(child: Column(mainAxisSize: MainAxisSize.min, children: [Text(_error!), const SizedBox(height: 8), FilledButton.tonal(onPressed: () => _load(reset: true), child: Text(context.tr('retry')))]))
                              : EmptyState(context.tr('feed_empty'), icon: Icons.campaign_outlined),
                    ),
                  ])
                : ListView.builder(
                    padding: const EdgeInsets.fromLTRB(12, 4, 12, 24),
                    itemCount: _posts.length + (_page < _last ? 1 : 0),
                    itemBuilder: (c, i) {
                      if (i == _posts.length) {
                        return Padding(
                          padding: const EdgeInsets.all(12),
                          child: Center(child: _loading ? const CircularProgressIndicator() : OutlinedButton(onPressed: _load, child: Text(context.tr('see_all')))),
                        );
                      }
                      return PostCard(_posts[i], onChanged: () => _load(reset: true));
                    },
                  ),
          ),
        ),
      ]),
    );
  }
}

class KindPill extends StatelessWidget {
  const KindPill(this.post, {super.key});
  final Map post;

  @override
  Widget build(BuildContext context) {
    final offer = post['kind'] == 'offer';
    final ended = offer && post['offer_active'] == false;
    return Pill(ended ? context.tr('offer_ended') : context.tr(offer ? 'kind_offer' : 'kind_news'), ended ? Colors.grey : (offer ? Colors.deepOrange.shade700 : Colors.blue.shade700));
  }
}

class PostCard extends StatelessWidget {
  const PostCard(this.post, {super.key, this.onChanged, this.showBusiness = true});
  final Map post;
  final VoidCallback? onChanged;
  final bool showBusiness;

  @override
  Widget build(BuildContext context) {
    final b = post['business'] as Map;
    final hidden = post['status'] == 'hidden';
    return Card(
      margin: const EdgeInsets.only(top: 10),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => PostDetailScreen(id: (post['id'] as num).toInt()))).then((_) => onChanged?.call()),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              if (showBusiness)
                Expanded(
                  child: InkWell(
                    onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => BusinessProfileScreen(id: (b['id'] as num).toInt()))),
                    child: Row(children: [
                      CircleAvatar(radius: 16, backgroundColor: kGreen.withValues(alpha: 0.12), child: Text(b['name'].toString().characters.first.toUpperCase(), style: const TextStyle(color: kGreen, fontWeight: FontWeight.w800))),
                      const SizedBox(width: 8),
                      Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Row(children: [Flexible(child: Text(b['name'].toString(), maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700))), if (b['is_verified'] == true) const Padding(padding: EdgeInsets.only(left: 4), child: Icon(Icons.verified, size: 14, color: Colors.green))]),
                        Text(ago(context, post['created_at']), style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Colors.black54)),
                      ])),
                    ]),
                  ),
                )
              else
                Expanded(child: Text(ago(context, post['created_at']), style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Colors.black54))),
              KindPill(post),
            ]),
            const SizedBox(height: 10),
            Text(post['title'].toString(), style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
            const SizedBox(height: 4),
            Text(post['body'].toString(), maxLines: 4, overflow: TextOverflow.ellipsis),
            if (post['kind'] == 'offer' && post['offer_ends_on'] != null)
              Padding(padding: const EdgeInsets.only(top: 6), child: Row(children: [const Icon(Icons.timer_outlined, size: 16, color: Colors.deepOrange), const SizedBox(width: 4), Text('${context.tr('offer_ends')} ${dateText(post['offer_ends_on'])}', style: const TextStyle(color: Colors.deepOrange, fontWeight: FontWeight.w600))])),
            if (hidden) Padding(padding: const EdgeInsets.only(top: 6), child: Text(context.tr('post_hidden'), style: TextStyle(color: Colors.red.shade700, fontWeight: FontWeight.w600))),
            const Divider(height: 20),
            Row(children: [
              const Icon(Icons.chat_bubble_outline, size: 18, color: Colors.black54),
              const SizedBox(width: 6),
              Text('${post['comment_count']} ${context.tr('cmt_title')}', style: const TextStyle(color: Colors.black54)),
              const Spacer(),
              const Icon(Icons.chevron_right, color: Colors.black38),
            ]),
          ]),
        ),
      ),
    );
  }
}

/// One post with its comments, and a box to write a new comment.
class PostDetailScreen extends StatelessWidget {
  const PostDetailScreen({super.key, required this.id});
  final int id;

  @override
  Widget build(BuildContext context) {
    return Loader(
      standalone: true,
      load: () => apiOf(context).get('/posts/$id'),
      builder: (context, d, reload) {
        final post = d['post'] as Map;
        final comments = (d['comments'] as List).cast<Map>();
        final b = post['business'] as Map;
        final canManage = post['can_manage'] == true;
        return Scaffold(
          appBar: AppBar(title: Text(b['name'].toString()), actions: [
            if (canManage)
              PopupMenuButton<String>(
                onSelected: (v) async {
                  if (v == 'edit') {
                    final changed = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => PostEditorScreen(businessId: (b['id'] as num).toInt(), post: post)));
                    if (changed == true) reload();
                  } else if (v == 'delete') {
                    final nav = Navigator.of(context);
                    if (await _confirm(context, context.tr('post_delete_q')) && context.mounted && await guarded(context, () => apiOf(context).delete('/posts/$id'))) {
                      nav.pop();
                    }
                  }
                },
                itemBuilder: (_) => [PopupMenuItem(value: 'edit', child: Text(context.tr('edit'))), PopupMenuItem(value: 'delete', child: Text(context.tr('delete')))],
              ),
          ]),
          bottomNavigationBar: post['status'] == 'hidden' ? null : _CommentBox(onSend: (text) async {
            final ok = await guarded(context, () => apiOf(context).post('/posts/$id/comments', {'body': text}));
            if (ok) await reload();
            return ok;
          }),
          body: RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              Row(children: [
                Expanded(child: InkWell(onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => BusinessProfileScreen(id: (b['id'] as num).toInt()))), child: Text('${b['name']}  •  ${ago(context, post['created_at'])}', style: const TextStyle(color: Colors.black54)))),
                KindPill(post),
              ]),
              const SizedBox(height: 10),
              Text(post['title'].toString(), style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
              const SizedBox(height: 10),
              Text(post['body'].toString(), style: const TextStyle(fontSize: 16, height: 1.4)),
              if (post['kind'] == 'offer' && post['offer_ends_on'] != null)
                Padding(padding: const EdgeInsets.only(top: 12), child: Chip(avatar: const Icon(Icons.timer_outlined, size: 18), label: Text('${context.tr('offer_ends')} ${dateText(post['offer_ends_on'])}'))),
              SectionTitle('${context.tr('cmt_title')} (${comments.length})'),
              if (comments.isEmpty) EmptyState(context.tr('cmt_none'), icon: Icons.chat_bubble_outline),
              for (final c in comments)
                Card(
                  child: ListTile(
                    title: Row(children: [
                      Flexible(child: Text((c['user'] as Map)['name'].toString(), style: const TextStyle(fontWeight: FontWeight.w700))),
                      if ((c['user'] as Map)['is_business_owner'] == true) Padding(padding: const EdgeInsets.only(left: 6), child: Pill(context.tr('cmt_owner'), kGreen)),
                      const SizedBox(width: 8),
                      Text(ago(context, c['created_at']), style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Colors.black45)),
                    ]),
                    subtitle: Padding(padding: const EdgeInsets.only(top: 4), child: Text(c['body'].toString(), style: const TextStyle(color: Colors.black87))),
                    trailing: c['can_delete'] == true
                        ? IconButton(
                            icon: const Icon(Icons.delete_outline),
                            tooltip: context.tr('delete'),
                            onPressed: () async {
                              if (await _confirm(context, context.tr('cmt_delete_q')) && context.mounted && await guarded(context, () => apiOf(context).delete('/post-comments/${c['id']}'))) reload();
                            },
                          )
                        : null,
                  ),
                ),
              const SizedBox(height: 20),
            ]),
          ),
        );
      },
    );
  }
}

Future<bool> _confirm(BuildContext context, String question) async {
  final r = await showDialog<bool>(
    context: context,
    builder: (ctx) => AlertDialog(
      content: Text(question),
      actions: [TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text(ctx.tr('cancel'))), FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text(ctx.tr('delete')))],
    ),
  );
  return r == true;
}

class _CommentBox extends StatefulWidget {
  const _CommentBox({required this.onSend});
  final Future<bool> Function(String text) onSend;

  @override
  State<_CommentBox> createState() => _CommentBoxState();
}

class _CommentBoxState extends State<_CommentBox> {
  final _text = TextEditingController();
  bool _busy = false;

  Future<void> _send() async {
    final t = _text.text.trim();
    if (t.isEmpty || _busy) return;
    setState(() => _busy = true);
    final ok = await widget.onSend(t);
    if (mounted) {
      setState(() => _busy = false);
      if (ok) _text.clear();
    }
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: EdgeInsets.fromLTRB(12, 8, 8, 8 + MediaQuery.of(context).viewInsets.bottom),
        child: Row(children: [
          Expanded(
            child: TextField(
              controller: _text,
              minLines: 1,
              maxLines: 4,
              maxLength: 1000,
              textInputAction: TextInputAction.send,
              onSubmitted: (_) => _send(),
              decoration: InputDecoration(hintText: context.tr('cmt_write'), border: const OutlineInputBorder(), isDense: true, counterText: ''),
            ),
          ),
          IconButton.filled(
            onPressed: _busy ? null : _send,
            tooltip: context.tr('send'),
            icon: _busy ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : const Icon(Icons.send),
          ),
        ]),
      ),
    );
  }
}

/// Write or edit a news item or an offer. Pops `true` when something was saved.
class PostEditorScreen extends StatefulWidget {
  const PostEditorScreen({super.key, required this.businessId, this.post});
  final int businessId;
  final Map? post;

  @override
  State<PostEditorScreen> createState() => _PostEditorScreenState();
}

class _PostEditorScreenState extends State<PostEditorScreen> {
  final _form = GlobalKey<FormState>();
  late final _title = TextEditingController(text: widget.post?['title']?.toString() ?? '');
  late final _body = TextEditingController(text: widget.post?['body']?.toString() ?? '');
  late String _kind = widget.post?['kind']?.toString() ?? 'news';
  late DateTime? _ends = DateTime.tryParse(widget.post?['offer_ends_on']?.toString() ?? '');

  Future<void> _pickDate() async {
    final now = DateTime.now();
    final d = await showDatePicker(context: context, initialDate: _ends ?? now.add(const Duration(days: 7)), firstDate: DateTime(now.year, now.month, now.day), lastDate: now.add(const Duration(days: 730)));
    if (d != null) setState(() => _ends = d);
  }

  String _ymd(DateTime d) => '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    final body = {'kind': _kind, 'title': _title.text.trim(), 'body': _body.text.trim(), 'offer_ends_on': _kind == 'offer' && _ends != null ? _ymd(_ends!) : null};
    final api = apiOf(context);
    final editing = widget.post != null;
    final nav = Navigator.of(context);
    if (await guarded(context, () => editing ? api.put('/posts/${widget.post!['id']}', body) : api.post('/businesses/${widget.businessId}/posts', body))) {
      if (mounted && !editing) toast(context, context.tr('post_published'));
      nav.pop(true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.tr(widget.post == null ? 'post_new' : 'post_edit'))),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          Text(context.tr('post_kind'), style: const TextStyle(fontWeight: FontWeight.w700)),
          const SizedBox(height: 8),
          SegmentedButton<String>(
            segments: [
              ButtonSegment(value: 'news', icon: const Icon(Icons.article_outlined), label: Text(context.tr('kind_news'))),
              ButtonSegment(value: 'offer', icon: const Icon(Icons.local_offer_outlined), label: Text(context.tr('kind_offer'))),
            ],
            selected: {_kind},
            onSelectionChanged: (v) => setState(() => _kind = v.first),
          ),
          const SizedBox(height: 16),
          Field(_title, context.tr('post_title'), required: true),
          Field(_body, context.tr('post_body'), required: true, lines: 6),
          if (_kind == 'offer')
            Card(
              child: ListTile(
                leading: const Icon(Icons.event_outlined),
                title: Text(context.tr('post_end')),
                subtitle: Text(_ends == null ? '-' : _ymd(_ends!)),
                trailing: _ends == null ? null : IconButton(icon: const Icon(Icons.clear), onPressed: () => setState(() => _ends = null)),
                onTap: _pickDate,
              ),
            ),
          const SizedBox(height: 8),
          BusyButton(label: context.tr('post_publish'), icon: Icons.send, onPressed: _save),
        ]),
      ),
    );
  }
}
