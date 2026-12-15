import 'dart:async';

import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';

class ChatScreen extends StatefulWidget {
  const ChatScreen({super.key, required this.conversationId, required this.title, this.otherUserId, this.subtitle});
  final int conversationId;
  final String title;
  final String? subtitle;
  final int? otherUserId;
  @override
  State<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends State<ChatScreen> with WidgetsBindingObserver {
  final msgs = <Map<String, dynamic>>[];
  final _text = TextEditingController();
  final _scroll = ScrollController();
  Timer? _poll;
  bool sending = false, active = true;
  String? maskingNote;

  String get base => 'conversations/${widget.conversationId}/messages';

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    WidgetsBinding.instance.addPostFrameCallback((_) => refresh());
    // Poll every 6 s while the app is in the foreground; push notifications cover the background.
    _poll = Timer.periodic(const Duration(seconds: 6), (_) { if (active) refresh(); });
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState s) => active = s == AppLifecycleState.resumed;

  @override
  void dispose() {
    _poll?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  Future<void> refresh() async {
    try {
      final r = await AppScope.read(context).api.get(base);
      final data = (r['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList();
      final grew = data.length != msgs.length;
      final meta = r['meta'] is Map ? Map<String, dynamic>.from(r['meta']) : const <String, dynamic>{};
      setState(() { msgs..clear()..addAll(data); maskingNote = meta['contact_unlocked'] == false ? meta['masking_note'] as String? : null; });
      if (grew) WidgetsBinding.instance.addPostFrameCallback((_) { if (_scroll.hasClients) _scroll.jumpTo(_scroll.position.maxScrollExtent); });
    } catch (_) {}
  }

  Future<void> send() async {
    final t = _text.text.trim();
    if (t.isEmpty) return;
    setState(() => sending = true);
    try {
      final r = await AppScope.read(context).api.post(base, {'body': t});
      _text.clear();
      setState(() => msgs.add(Map<String, dynamic>.from(r['data'])));
      WidgetsBinding.instance.addPostFrameCallback((_) => _scroll.jumpTo(_scroll.position.maxScrollExtent));
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    } finally {
      if (mounted) setState(() => sending = false);
    }
  }

  Future<void> report(int id) async {
    final ctrl = TextEditingController();
    final d = await showDialog<String>(context: context, builder: (c) => AlertDialog(title: Text(context.t('Report message', 'संदेश की शिकायत करें')), content: TextField(controller: ctrl, decoration: InputDecoration(hintText: context.t('e.g. asked for advance payment', 'जैसे: एडवांस पैसे माँगे'))),
        actions: [TextButton(onPressed: () => Navigator.pop(c), child: Text(context.t('Cancel', 'रद्द करें'))), FilledButton(onPressed: () => Navigator.pop(c, ctrl.text), child: Text(context.t('Report', 'शिकायत करें')))]));
    if (d == null || d.isEmpty || !mounted) return;
    try {
      await AppScope.read(context).api.post('reports', {'type': 'message', 'id': '$id', 'reason': 'other', 'details': d});
      if (mounted) toast(context, context.t('Reported. Thank you.', 'शिकायत भेज दी। धन्यवाद।'));
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    }
  }

  Future<void> block() async {
    if (widget.otherUserId == null) return;
    final ok = await showDialog<bool>(context: context, builder: (c) => AlertDialog(title: Text(context.t('Block this user?', 'इस व्यक्ति को ब्लॉक करें?')), content: Text(context.t('They won\'t be able to message or contact you.', 'वे आपको संदेश या संपर्क नहीं कर पाएँगे।')),
        actions: [TextButton(onPressed: () => Navigator.pop(c), child: Text(context.t('Cancel', 'रद्द करें'))), FilledButton(onPressed: () => Navigator.pop(c, true), child: Text(context.t('Block', 'ब्लॉक करें')))]));
    if (ok != true || !mounted) return;
    try {
      await AppScope.read(context).api.post('blocks', {'user_id': widget.otherUserId});
      if (mounted) toast(context, context.t('User blocked', 'ब्लॉक कर दिया'));
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(widget.title), if (widget.subtitle != null) Text(widget.subtitle!, style: const TextStyle(fontSize: 12, color: Brand.teal))]),
        actions: [if (widget.otherUserId != null) PopupMenuButton(itemBuilder: (_) => [PopupMenuItem(onTap: block, child: Text(context.t('Block user', 'ब्लॉक करें')))])],
      ),
      body: Column(children: [
        if (maskingNote != null) Container(width: double.infinity, color: const Color(0xFFE0F2FE), padding: const EdgeInsets.all(8), child: Text(maskingNote!, textAlign: TextAlign.center, style: const TextStyle(fontSize: 12))),
        Container(width: double.infinity, color: const Color(0xFFFEF3C7), padding: const EdgeInsets.all(8), child: Text(context.t('Never pay a token or deposit before visiting the property.', 'प्रॉपर्टी देखे बिना कभी टोकन या डिपॉज़िट न दें।'), textAlign: TextAlign.center, style: TextStyle(fontSize: 12))),
        Expanded(
          child: ListView.builder(
            controller: _scroll, padding: const EdgeInsets.all(12), itemCount: msgs.length,
            itemBuilder: (_, i) {
              final m = msgs[i];
              final mine = m['mine'] == true;
              final at = DateTime.tryParse('${m['at']}')?.toLocal();
              return Align(
                alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
                child: GestureDetector(
                  onLongPress: mine ? null : () => report(m['id'] as int),
                  child: Container(
                    margin: const EdgeInsets.symmetric(vertical: 3),
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                    constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * .78),
                    decoration: BoxDecoration(color: mine ? Brand.teal : Colors.white, borderRadius: BorderRadius.circular(16), border: mine ? null : Border.all(color: Brand.line)),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
                      Text('${m['body']}', style: TextStyle(color: mine ? Colors.white : Brand.ink)),
                      Text('${at == null ? '' : TimeOfDay.fromDateTime(at).format(context)}${mine ? (m['seen'] == true ? context.t(' · Seen', ' · देखा गया') : context.t(' · Sent', ' · भेजा गया')) : ''}', style: TextStyle(fontSize: 10, color: mine ? const Color(0xFFD5F2EE) : Brand.muted)),
                    ]),
                  ),
                ),
              );
            },
          ),
        ),
        SafeArea(
          child: Padding(
            padding: const EdgeInsets.all(8),
            child: Row(children: [
              Expanded(child: TextField(controller: _text, minLines: 1, maxLines: 4, maxLength: 2000, decoration: InputDecoration(hintText: context.t('Type a message…', 'संदेश लिखें…'), counterText: ''), onSubmitted: (_) => send())),
              const SizedBox(width: 8),
              IconButton.filled(onPressed: sending ? null : send, icon: const Icon(Icons.send), tooltip: context.t('Send', 'भेजें')),
            ]),
          ),
        ),
      ]),
    );
  }
}
