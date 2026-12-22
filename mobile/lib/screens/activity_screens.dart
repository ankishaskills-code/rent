import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import 'chat_screen.dart';
import 'listing_screen.dart';
import 'owner_screens.dart';

/// Generic "load a list from the API and render it" screen with pull-to-refresh.
class ApiList extends StatefulWidget {
  const ApiList({super.key, required this.title, required this.path, this.query, required this.itemBuilder, required this.empty, this.actions});
  final String title, path;
  final Map<String, dynamic>? query;
  final Widget Function(BuildContext, Map<String, dynamic>, VoidCallback reload) itemBuilder;
  final EmptyState empty;
  final List<Widget> Function(VoidCallback reload)? actions;
  @override
  State<ApiList> createState() => _ApiListState();
}

class _ApiListState extends State<ApiList> {
  List<Map<String, dynamic>>? rows;
  String? error;
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  Future<void> load() async {
    try {
      final r = await AppScope.read(context).api.get(widget.path, widget.query);
      setState(() { rows = (r['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList(); error = null; });
    } catch (e) {
      setState(() => error = errText(e));
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(widget.title), actions: widget.actions?.call(load)),
        body: RefreshIndicator(
          onRefresh: load,
          child: error != null
              ? ListView(children: [EmptyState(icon: Icons.wifi_off, title: context.t('Couldn\'t load', 'लोड नहीं हो सका'), text: error)])
              : rows == null
                  ? const Center(child: CircularProgressIndicator())
                  : rows!.isEmpty
                      ? ListView(children: [const SizedBox(height: 100), widget.empty])
                      : ListView.separated(padding: const EdgeInsets.all(12), itemCount: rows!.length, separatorBuilder: (_, _) => const SizedBox(height: 8), itemBuilder: (c, i) => widget.itemBuilder(c, rows![i], load)),
        ),
      );
}

class MessagesScreen extends StatelessWidget {
  const MessagesScreen({super.key});
  @override
  Widget build(BuildContext context) => ApiList(
        title: context.t('Messages', 'संदेश'), path: 'conversations',
        empty: EmptyState(icon: Icons.chat_bubble_outline, title: context.t('No conversations yet', 'अभी कोई बातचीत नहीं'), text: context.t('Message an owner from a listing, or accept a roommate request.', 'किसी लिस्टिंग से मालिक को संदेश भेजें, या रूममेट अनुरोध स्वीकार करें।')),
        itemBuilder: (c, r, reload) {
          final w = r['with'] as Map; final last = r['last_message'] as Map?; final prop = r['property'] as Map?; final unread = r['unread'] as int? ?? 0;
          return Card(child: ListTile(
            leading: CircleAvatar(backgroundColor: Brand.tealLight, child: Text('${w['display_name'] ?? '?'}'.characters.first, style: const TextStyle(color: Brand.teal))),
            title: Text('${w['display_name']}', style: TextStyle(fontWeight: unread > 0 ? FontWeight.bold : FontWeight.w600)),
            subtitle: Text('${r['context'] == 'roommate' ? context.t('Roommate', 'रूममेट') : prop?['title'] ?? ''}\n${last == null ? '' : '${last['mine'] == true ? context.t('You: ', 'आप: ') : ''}${last['body']}'}', maxLines: 2, overflow: TextOverflow.ellipsis),
            isThreeLine: true,
            trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [Text(ago(last?['at'] as String?, hi: context.hi), style: const TextStyle(fontSize: 11, color: Brand.muted)), if (unread > 0) Badge(label: Text('$unread'))]),
            onTap: () async {
              await Navigator.push(c, MaterialPageRoute(builder: (_) => ChatScreen(conversationId: r['id'] as int, title: '${w['display_name']}', subtitle: prop?['title'] as String?, otherUserId: w['user_id'] as int?)));
              reload();
            },
          ));
        },
      );
}

class NotificationsScreen extends StatelessWidget {
  const NotificationsScreen({super.key});
  @override
  Widget build(BuildContext context) => ApiList(
        title: context.t('Notifications', 'सूचनाएँ'), path: 'notifications',
        actions: (reload) => [TextButton(onPressed: () async { await AppScope.read(context).api.post('notifications/read'); reload(); }, child: Text(context.t('Mark all read', 'सब पढ़ा हुआ करें')))],
        empty: EmptyState(icon: Icons.notifications_none, title: context.t('You\'re all caught up', 'कोई नई सूचना नहीं')),
        itemBuilder: (c, n, _) {
          final d = n['data'] as Map;
          return Card(child: ListTile(
            leading: Icon(n['read'] == true ? Icons.notifications_none : Icons.notifications_active, color: Brand.teal),
            title: Text('${d['title']}', style: TextStyle(fontWeight: n['read'] == true ? FontWeight.normal : FontWeight.bold)),
            subtitle: Text('${d['body']}\n${ago(n['at'] as String?, hi: context.hi)}'), isThreeLine: true,
            onTap: d['conversation_id'] != null
                ? () => Navigator.push(c, MaterialPageRoute(builder: (_) => ChatScreen(conversationId: d['conversation_id'] as int, title: context.t('Chat', 'चैट'))))
                : d['property_id'] != null
                    ? () => Navigator.push(c, MaterialPageRoute(builder: (_) => ListingScreen(id: d['property_id'] as String)))
                    : d['link'] == '/owner/listings'
                        ? () => Navigator.push(c, MaterialPageRoute(builder: (_) => const OwnerListingsScreen()))
                        : null,
          ));
        },
      );
}

class VisitsScreen extends StatelessWidget {
  const VisitsScreen({super.key, required this.owner});
  final bool owner;

  Future<void> _update(BuildContext c, int id, Map<String, dynamic> body, VoidCallback reload) async {
    try { await AppScope.read(c).api.patch('visits/$id', body); reload(); } catch (e) { if (c.mounted) toast(c, errText(e), error: true); }
  }

  @override
  Widget build(BuildContext context) => ApiList(
        title: owner ? context.t('Visit requests', 'विज़िट अनुरोध') : context.t('My visits', 'मेरी विज़िट'), path: owner ? 'owner/visits' : 'visits',
        empty: EmptyState(icon: Icons.event_outlined, title: context.t('No visits yet', 'अभी कोई विज़िट नहीं'), text: owner ? context.t('Tenants\' visit requests will appear here.', 'किरायेदारों के विज़िट अनुरोध यहाँ दिखेंगे।') : context.t('Request a visit from any listing.', 'किसी भी लिस्टिंग से विज़िट का अनुरोध करें।')),
        itemBuilder: (c, v, reload) {
          final open = const ['requested', 'confirmed', 'rescheduled'].contains(v['status']);
          final when = (v['confirmed_at'] ?? v['preferred_at']) as String;
          final past = DateTime.parse(when).isBefore(DateTime.now());
          return Card(child: Padding(padding: const EdgeInsets.all(12), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [StatusChip('${v['status']}'), const SizedBox(width: 8), Text(dateIN(when, time: true, hi: context.hi), style: const TextStyle(fontWeight: FontWeight.bold))]),
            const SizedBox(height: 6),
            Text('${(v['property'] as Map)['title']}', style: const TextStyle(fontWeight: FontWeight.w600)),
            Text('${owner ? context.t('Tenant', 'किरायेदार') : context.t('Owner', 'मालिक')}: ${(v['with'] as Map)['display_name']}', style: const TextStyle(color: Brand.muted)),
            if (v['address'] != null) Padding(padding: const EdgeInsets.only(top: 6), child: Text('📍 ${v['address']}', style: const TextStyle(fontWeight: FontWeight.w600))),
            if (open) Wrap(spacing: 8, children: [
              if (owner && v['status'] == 'requested') FilledButton(onPressed: () => _update(c, v['id'] as int, {'status': 'confirmed'}, reload), child: Text(context.t('Confirm', 'पक्का करें'))),
              if (owner && past) OutlinedButton(onPressed: () => _update(c, v['id'] as int, {'status': 'completed'}, reload), child: Text(context.t('Completed', 'पूरी हुई'))),
              TextButton(onPressed: () => _update(c, v['id'] as int, {'status': 'cancelled'}, reload), child: Text(context.t('Cancel', 'रद्द करें'), style: TextStyle(color: Colors.red))),
            ]),
          ])));
        },
      );
}

class OwnerEnquiriesScreen extends StatelessWidget {
  const OwnerEnquiriesScreen({super.key});
  @override
  Widget build(BuildContext context) => ApiList(
        title: context.t('Enquiries', 'पूछताछ'), path: 'owner/enquiries',
        empty: EmptyState(icon: Icons.question_answer_outlined, title: context.t('No enquiries yet', 'अभी कोई पूछताछ नहीं')),
        itemBuilder: (c, e, reload) => Card(child: ListTile(
          title: Row(children: [Text('${(e['with'] as Map)['display_name']}'), const SizedBox(width: 8), StatusChip('${e['status']}')]),
          subtitle: Text('${(e['property'] as Map?)?['title'] ?? ''}\n“${e['message']}”', maxLines: 3),
          isThreeLine: true,
          trailing: const Icon(Icons.chevron_right),
          onTap: e['conversation_id'] == null ? null : () async {
            await Navigator.push(c, MaterialPageRoute(builder: (_) => ChatScreen(conversationId: e['conversation_id'] as int, title: '${(e['with'] as Map)['display_name']}', subtitle: (e['property'] as Map?)?['title'] as String?)));
            reload();
          },
        )),
      );
}
