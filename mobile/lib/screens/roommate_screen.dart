import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/api.dart';
import '../core/contact_check.dart';
import '../core/config.dart';
import '../core/format.dart';
import '../core/roommate_labels.dart';
import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import 'chat_screen.dart';
import 'listing_screen.dart';
import 'login_screen.dart';

class RoommateScreen extends StatefulWidget {
  const RoommateScreen({super.key, this.openForm = false});
  /// Right after signing up as "looking for a roommate": open the profile form straight away.
  final bool openForm;
  @override
  State<RoommateScreen> createState() => _RoommateScreenState();
}

class _RoommateScreenState extends State<RoommateScreen> {
  Map<String, dynamic>? mine;
  List<Map<String, dynamic>> matches = [], requests = [], sent = [], connected = [];
  String? disclaimer;
  bool loading = true, loadingMore = false, sameExam = false;
  /// Owners, PG owners and agents can't use roommate matching (the server says so in meta.allowed).
  bool notAllowed = false;
  int minScore = 0, page = 1, lastPage = 1, total = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      if (!await LoginScreen.require(context, reason: context.t('Log in to find a roommate.', 'रूममेट ढूँढने के लिए लॉग इन करें।'))) { if (mounted) Navigator.pop(context); return; }
      await load();
      if (widget.openForm && mounted && mine == null && !notAllowed) {
        await Navigator.push(context, MaterialPageRoute(builder: (_) => const RoommateProfileForm()));
        if (mounted) load();
      }
    });
  }

  List<Map<String, dynamic>> _list(dynamic r) => (r['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList();
  Map<String, dynamic> get _matchQuery => {'min_score': minScore, 'page': page, if (sameExam) 'same_exam': 1};

  Future<void> load() async {
    final api = AppScope.read(context).api;
    setState(() => loading = true);
    try {
      final p = await api.get('roommate/profile');
      mine = p['data'] == null ? null : Map<String, dynamic>.from(p['data']);
      notAllowed = (p['meta'] as Map?)?['allowed'] == false;
      if (mine != null && !notAllowed) {
        page = 1;
        final r = await Future.wait([api.get('roommate/matches', _matchQuery), api.get('roommate/connections', {'type': 'received'}),
          api.get('roommate/connections', {'type': 'sent'}), api.get('roommate/connections', {'type': 'accepted'})]);
        matches = _list(r[0]);
        disclaimer = r[0]['meta']['disclaimer'] as String?;
        lastPage = r[0]['meta']['last_page'] as int? ?? 1;
        total = r[0]['meta']['total'] as int? ?? matches.length;
        requests = _list(r[1]);
        sent = _list(r[2]);
        connected = _list(r[3]);
      }
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  Future<void> loadMore() async {
    setState(() { loadingMore = true; page++; });
    try {
      final r = await AppScope.read(context).api.get('roommate/matches', _matchQuery);
      matches.addAll(_list(r));
    } catch (e) {
      page--;
      if (mounted) toast(context, errText(e), error: true);
    } finally {
      if (mounted) setState(() => loadingMore = false);
    }
  }

  /// A connection both people accepted: their number (call / WhatsApp), home town and the chat.
  Widget _connectedCard(Map c) {
    final w = c['with'] as Map;
    final phone = w['phone'] as String?;
    final wa = w['whatsapp_url'] as String?;
    void openChat() => Navigator.push(context, MaterialPageRoute(builder: (_) => ChatScreen(conversationId: c['conversation_id'] as int, title: '${w['display_name']}', otherUserId: w['user_id'] as int?)));
    return Card(child: Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 8, 8),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text('${w['display_name']}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
        if (phone != null) Text(phone, style: const TextStyle(color: Brand.muted)),
        if (w['home'] != null) Text('🏠 ${w['home']}', style: const TextStyle(color: Brand.muted)),
        Wrap(spacing: 8, children: [
          if (phone != null) TextButton.icon(onPressed: () => launchUrl(Uri.parse('tel:$phone')), icon: const Icon(Icons.call, size: 18), label: Text(context.t('Call', 'कॉल'))),
          if (wa != null) TextButton.icon(onPressed: () => launchUrl(Uri.parse(wa), mode: LaunchMode.externalApplication), icon: const Icon(Icons.chat, size: 18), label: const Text('WhatsApp')),
          if (c['conversation_id'] != null) TextButton.icon(onPressed: openChat, icon: const Icon(Icons.chat_bubble_outline, size: 18), label: Text(context.t('Chat', 'चैट'))),
        ]),
      ]),
    ));
  }

  Future<void> connect(Map m) async {
    final note = TextEditingController();
    String? noteError;
    final ok = await showDialog<bool>(context: context, builder: (d) => StatefulBuilder(builder: (d, setD) => AlertDialog(
      title: Text(context.t('Connect with ${m['display_name']}?', '${m['display_name']} से जुड़ें?')),
      content: Column(mainAxisSize: MainAxisSize.min, children: [
        TextField(controller: note, maxLength: 300, maxLines: 3, autofocus: false, onChanged: (_) { if (noteError != null) setD(() => noteError = null); },
            decoration: InputDecoration(hintText: context.t('Say hi (optional)', 'नमस्ते लिखें (ज़रूरी नहीं)'), errorText: noteError, errorMaxLines: 4)),
        Text(context.t("Don't write your phone number. It is shared automatically, only if they accept.", 'अपना फ़ोन नंबर न लिखें। स्वीकार होने पर ही नंबर अपने-आप दिखेगा।'),
            style: const TextStyle(fontSize: 12, color: Brand.muted)),
      ]),
      actions: [
        TextButton(onPressed: () => Navigator.pop(d, false), child: Text(context.t('Cancel', 'रद्द करें'))),
        FilledButton(
          onPressed: () {
            if (hasContact(note.text)) {
              setD(() => noteError = context.t("Please remove the phone number, email or link. Your number is shared automatically once they accept.",
                  'कृपया फ़ोन नंबर, ईमेल या लिंक हटाएँ। स्वीकार होने पर आपका नंबर अपने-आप दिख जाएगा।'));
              return;
            }
            Navigator.pop(d, true);
          },
          child: Text(context.t('Send request', 'अनुरोध भेजें'))),
      ],
    )));
    if (ok != true || !mounted) return;
    try {
      await AppScope.read(context).api.post('roommate/connections', {'profile_id': m['id'], if (note.text.trim().isNotEmpty) 'message': note.text.trim()});
      if (mounted) toast(context, context.t('Request sent. If they accept, you will both see each other\'s number and can chat.', 'अनुरोध भेज दिया। स्वीकार होने पर आप दोनों एक-दूसरे का नंबर देख पाएँगे और चैट कर पाएँगे।'));
      load();
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    }
  }

  Future<void> report(Map m) async {
    final ctrl = TextEditingController();
    final d = await showDialog<String>(context: context, builder: (c) => AlertDialog(title: Text(context.t('Report profile', 'प्रोफ़ाइल की शिकायत करें')),
        content: TextField(controller: ctrl, maxLength: 500, decoration: InputDecoration(hintText: context.t("What's wrong with this profile?", 'इस प्रोफ़ाइल में क्या गलत है?'))),
        actions: [TextButton(onPressed: () => Navigator.pop(c), child: Text(context.t('Cancel', 'रद्द करें'))), FilledButton(onPressed: () => Navigator.pop(c, ctrl.text.trim()), child: Text(context.t('Report', 'शिकायत करें')))]));
    if (d == null || d.isEmpty || !mounted) return;
    try {
      await AppScope.read(context).api.post('reports', {'type': 'roommate_profile', 'id': '${m['id']}', 'reason': 'other', 'details': d});
      if (mounted) toast(context, context.t('Reported. Thank you.', 'शिकायत भेज दी गई। धन्यवाद।'));
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    }
  }

  Future<void> respond(int id, String action, {String? name}) async {
    if (action == 'accept') {
      final ok = await showDialog<bool>(context: context, builder: (d) => AlertDialog(
        title: Text(context.t('Accept request?', 'अनुरोध स्वीकार करें?')),
        content: Text(context.t('${name ?? 'They'} and you will see each other\'s mobile number and can chat. Accept only if you are comfortable.', 'आप और ${name ?? 'वे'} एक-दूसरे का मोबाइल नंबर देख पाएँगे और चैट कर पाएँगे। तभी स्वीकार करें जब आप सहज हों।')),
        actions: [TextButton(onPressed: () => Navigator.pop(d, false), child: Text(context.t('Cancel', 'रद्द करें'))), FilledButton(onPressed: () => Navigator.pop(d, true), child: Text(context.t('Accept', 'स्वीकार करें')))],
      ));
      if (ok != true) return;
    }
    if (!mounted) return;
    try { await AppScope.read(context).api.patch('roommate/connections/$id', {'action': action}); load(); }
    catch (e) { if (mounted) toast(context, errText(e), error: true); }
  }

  Widget _filters() => Wrap(spacing: 6, runSpacing: 6, crossAxisAlignment: WrapCrossAlignment.center, children: [
        Text(context.t('$total ${total == 1 ? 'person' : 'people'}', '$total लोग'), style: const TextStyle(color: Brand.muted)),
        for (final (v, l) in [(0, context.t('All', 'सभी')), (50, '50+'), (75, '75+')])
          ChoiceChip(label: Text(l), selected: minScore == v, onSelected: (_) { minScore = v; load(); }),
        if (((mine?['exams'] as List?) ?? []).isNotEmpty)
          FilterChip(label: Text(context.t('📚 Same exam', '📚 एक ही परीक्षा')), selected: sameExam, onSelected: (v) { sameExam = v; load(); }),
      ]);

  @override
  Widget build(BuildContext context) {
    if (notAllowed) {
      return Scaffold(appBar: AppBar(title: Text(context.t('Roommates', 'रूममेट'))), body: EmptyState(icon: Icons.block, title: context.t('Not for property owners', 'प्रॉपर्टी मालिकों के लिए नहीं'),
          text: context.t('Roommate matching is only for people looking for a place to stay. Owners, PG owners and agents can\'t use it — tenants contact you through your listing.',
              'रूममेट खोज सिर्फ़ उनके लिए है जिन्हें रहने की जगह चाहिए। मालिक, पीजी मालिक और एजेंट इसका इस्तेमाल नहीं कर सकते — किरायेदार आपसे आपकी लिस्टिंग के ज़रिए संपर्क करेंगे।')));
    }
    if (loading && mine == null) return Scaffold(appBar: AppBar(title: Text(context.t('Roommates', 'रूममेट'))), body: const Center(child: CircularProgressIndicator()));
    if (mine == null) {
      return Scaffold(appBar: AppBar(title: Text(context.t('Roommates', 'रूममेट'))), body: EmptyState(icon: Icons.person_add_alt, title: context.t('Create your roommate profile', 'अपनी रूममेट प्रोफ़ाइल बनाएँ'), text: context.t('Tell us your budget, mohallas, move-in time and habits.', 'अपना बजट, मोहल्ले, शिफ़्ट होने का समय और आदतें बताएँ।'),
          action: FilledButton(onPressed: () async { await Navigator.push(context, MaterialPageRoute(builder: (_) => const RoommateProfileForm())); load(); }, child: Text(context.t('Create profile', 'प्रोफ़ाइल बनाएँ')))));
    }
    return DefaultTabController(
      length: 4,
      child: Scaffold(
        appBar: AppBar(title: Text(context.t('Roommates', 'रूममेट')), actions: [IconButton(onPressed: () async { await Navigator.push(context, MaterialPageRoute(builder: (_) => RoommateProfileForm(initial: mine))); load(); }, icon: const Icon(Icons.edit_outlined), tooltip: context.t('Edit profile', 'प्रोफ़ाइल बदलें'))],
            bottom: TabBar(isScrollable: true, tabAlignment: TabAlignment.start, tabs: [Tab(text: context.t('Matches ($total)', 'मैच ($total)')), Tab(text: context.t('Requests (${requests.length})', 'अनुरोध (${requests.length})')), Tab(text: context.t('Sent (${sent.length})', 'भेजे गए (${sent.length})')), Tab(text: context.t('Connected (${connected.length})', 'जुड़े हुए (${connected.length})'))])),
        body: TabBarView(children: [
          RefreshIndicator(onRefresh: load, child: ListView(padding: const EdgeInsets.all(12), children: [
            Text(context.t('Your profile: ${mine!['display_name']} · ${mine!['is_visible'] == false ? 'hidden' : 'visible'}', 'आपकी प्रोफ़ाइल: ${mine!['display_name']} · ${mine!['is_visible'] == false ? 'छिपी हुई' : 'दिख रही है'}'), style: const TextStyle(color: Brand.muted, fontSize: 12)),
            const SizedBox(height: 6),
            _filters(),
            const SizedBox(height: 8),
            if (loading) const LinearProgressIndicator(),
            if (matches.isEmpty && !loading) EmptyState(icon: Icons.people_outline, title: context.t('No matches yet', 'अभी कोई मैच नहीं'), text: context.t('Try widening your budget, move-in time or localities. New people join every day.', 'बजट, शिफ़्ट होने का समय या मोहल्ले थोड़े बढ़ाकर देखें। रोज़ नए लोग जुड़ते हैं।')),
            for (final m in matches) _matchCard(m),
            if (page < lastPage) Center(child: OutlinedButton(onPressed: loadingMore ? null : loadMore, child: Text(loadingMore ? context.t('Loading…', 'लोड हो रहा है…') : context.t('Show more', 'और देखें')))),
            if (disclaimer != null) Padding(padding: const EdgeInsets.all(8), child: Text(disclaimer!, style: const TextStyle(fontSize: 12, color: Brand.muted))),
          ])),
          RefreshIndicator(onRefresh: load, child: ListView(padding: const EdgeInsets.all(12), children: [
            if (requests.isEmpty) EmptyState(icon: Icons.inbox_outlined, title: context.t('No requests', 'कोई अनुरोध नहीं')),
            for (final r in requests) Card(child: ListTile(title: Text('${(r['with'] as Map)['display_name']}'), subtitle: Text('${r['message'] ?? ''}'),
                trailing: Wrap(spacing: 4, children: [IconButton.filled(onPressed: () => respond(r['id'] as int, 'accept', name: '${(r['with'] as Map)['display_name']}'), icon: const Icon(Icons.check), tooltip: context.t('Accept', 'स्वीकार करें')), IconButton.outlined(onPressed: () => respond(r['id'] as int, 'reject'), icon: const Icon(Icons.close), tooltip: context.t('Decline', 'मना करें'))]))),
          ])),
          RefreshIndicator(onRefresh: load, child: ListView(padding: const EdgeInsets.all(12), children: [
            if (sent.isEmpty) EmptyState(icon: Icons.send_outlined, title: context.t('No requests sent', 'कोई अनुरोध नहीं भेजा')),
            for (final r in sent) Card(child: ListTile(title: Text('${(r['with'] as Map)['display_name']}'), subtitle: Text(r['message'] == null ? context.t('Waiting for reply', 'जवाब का इंतज़ार') : '“${r['message']}” · ${context.t('waiting for reply', 'जवाब का इंतज़ार')}'),
                trailing: TextButton(onPressed: () => respond(r['id'] as int, 'cancel'), child: Text(context.t('Cancel', 'रद्द करें'))))),
          ])),
          RefreshIndicator(onRefresh: load, child: ListView(padding: const EdgeInsets.all(12), children: [
            if (connected.isEmpty) EmptyState(icon: Icons.chat_bubble_outline, title: context.t('No connections yet', 'अभी कोई जुड़ाव नहीं')),
            for (final c in connected) _connectedCard(c),
          ])),
        ]),
      ),
    );
  }

  Widget _matchCard(Map<String, dynamic> m) {
    final match = m['match'] as Map; final score = match['score'] as int; final conn = m['connection'] as Map?;
    final l = (m['lifestyle'] as Map?) ?? {};
    final link = m['linked_listing'] as Map?;
    final hi = context.hi;
    final chips = <String>[
      for (final x in ((m['localities'] as List?) ?? []).take(3)) context.nm('${(x as Map)['name']}', x['name_hi'] as String?),
      if (l['food'] != null && l['food'] != 'any') switch (l['food']) { 'veg' => context.t('Veg', 'शाकाहारी'), 'nonveg' => context.t('Non-veg', 'मांसाहारी'), _ => context.t('Eggetarian', 'अंडा खाते हैं') },
      if (l['smoking'] == 'no') context.t('Non-smoker', 'धूम्रपान नहीं'),
      if (l['sleep_schedule'] == 'early') context.t('Early sleeper', 'जल्दी सोते हैं') else if (l['sleep_schedule'] == 'late') context.t('Night owl', 'देर रात तक जागते हैं'),
      if (l['study_hours'] != null) '${context.t('Studies/works', 'पढ़ाई/काम')}: ${rmLabelIn(rmStudyHours, l['study_hours'] as String, hi)}',
      if (((l['languages'] as List?) ?? []).isNotEmpty) ((l['languages'] as List).take(3).map((x) => rmLabelIn(rmLanguages, '$x', hi)).join(', ')),
      if (m['has_room'] == true) context.t('Has a place', 'जगह है'),
    ];
    return Card(margin: const EdgeInsets.only(bottom: 10), child: Padding(padding: const EdgeInsets.all(12), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Row(children: [
        CircleAvatar(backgroundColor: Brand.tealLight, backgroundImage: m['photo_url'] != null ? NetworkImage(m['photo_url'] as String) : null,
            child: m['photo_url'] == null ? Text('${m['display_name']}'.characters.first, style: const TextStyle(color: Brand.teal)) : null),
        const SizedBox(width: 10),
        Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('${m['display_name']}', style: const TextStyle(fontWeight: FontWeight.bold)),
          Text('${m['age_band']} · ${switch (m['gender']) { 'male' => context.t('Male', 'पुरुष'), 'female' => context.t('Female', 'महिला'), _ => context.t('Other', 'अन्य') }} · ${hi ? (_occHi[m['occupation_type']] ?? m['occupation_type']) : m['occupation_type']} · ${inr(m['budget_min'] as int)}–${inr(m['budget_max'] as int)}', style: const TextStyle(color: Brand.muted, fontSize: 12)),
        ])),
        Container(padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6), decoration: BoxDecoration(color: score >= 75 ? Brand.tealLight : const Color(0xFFFEF3C7), borderRadius: BorderRadius.circular(10)),
            child: Text('$score', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w900, color: score >= 75 ? Brand.teal : const Color(0xFFD97706)))),
      ]),
      Padding(padding: const EdgeInsets.only(top: 4), child: Text('${context.t('Move in', 'शिफ़्ट होने का समय')}: ${m['move_in'] != null ? rmLabelIn(rmMoveIn, m['move_in'] as String, hi) : m['move_in_month']}', style: const TextStyle(color: Brand.muted, fontSize: 12))),
      ...backgroundLines(m, hi: hi).map((t) => Padding(padding: const EdgeInsets.only(top: 4), child: Text(t))),
      if (m['intro'] != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text('${m['intro']}')),
      const SizedBox(height: 6),
      for (final r in (match['reasons'] as List).take(4)) Text('✓ ${rmReason('$r', hi)}', style: const TextStyle(color: Brand.teal)),
      for (final c in (match['cautions'] as List).take(2)) Text('! ${rmReason('$c', hi)}', style: const TextStyle(color: Color(0xFFD97706))),
      if (chips.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 8), child: Wrap(spacing: 6, runSpacing: 6, children: [for (final c in chips) Pill(c)])),
      if (link != null) TextButton(style: TextButton.styleFrom(padding: EdgeInsets.zero), onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => ListingScreen(id: '${link['id']}'))),
          child: Text('${context.t('See their room', 'उनका कमरा देखें')}: ${link['title']}', overflow: TextOverflow.ellipsis)),
      const SizedBox(height: 8),
      if (conn == null) SizedBox(width: double.infinity, child: FilledButton(onPressed: () => connect(m), child: Text(context.t('Connect', 'जुड़ें'))))
      else Text(switch (conn['status']) { 'accepted' => context.t('Connected — number in Connected tab', 'जुड़ गए — नंबर "जुड़े हुए" टैब में'), 'pending_sent' => context.t('Request sent · waiting for reply', 'अनुरोध भेजा · जवाब का इंतज़ार'), 'pending_received' => context.t('They want to connect — see Requests', 'वे जुड़ना चाहते हैं — "अनुरोध" टैब देखें'), _ => context.t('Not available', 'उपलब्ध नहीं') }, style: const TextStyle(color: Brand.muted)),
      Center(child: TextButton(onPressed: () => report(m), child: Text(context.t('Report profile', 'प्रोफ़ाइल की शिकायत करें'), style: const TextStyle(fontSize: 12, color: Brand.muted)))),
    ])));
  }
}

class RoommateProfileForm extends StatefulWidget {
  const RoommateProfileForm({super.key, this.initial});
  final Map<String, dynamic>? initial;
  @override
  State<RoommateProfileForm> createState() => _RoommateProfileFormState();
}

class _RoommateProfileFormState extends State<RoommateProfileForm> {
  late final i = widget.initial ?? {};
  late final l = Map<String, dynamic>.from((i['lifestyle'] as Map?) ?? {});
  late final name = TextEditingController(text: i['display_name'] ?? AppScope.read(context).me?.name?.split(' ').first ?? '');
  late final age = TextEditingController(text: '${i['age'] ?? ''}');
  late final bmin = TextEditingController(text: i['budget_min'] == null ? '3000' : '${(i['budget_min'] as int) ~/ 100}');
  late final bmax = TextEditingController(text: i['budget_max'] == null ? '6000' : '${(i['budget_max'] as int) ~/ 100}');
  late final intro = TextEditingController(text: i['intro'] ?? '');
  late String gender = i['gender'] ?? 'male', looking = i['looking_for_gender'] ?? 'any', occ = i['occupation_type'] ?? 'working', sharing = i['sharing_pref'] ?? 'any';
  late String food = l['food'] ?? 'any', smoking = l['smoking'] ?? 'no', sleep = l['sleep_schedule'] ?? 'flexible',
      drinking = l['drinking'] ?? 'no', guests = l['guests'] ?? 'sometimes';
  late int cleanliness = (l['cleanliness'] as int?) ?? 3;
  late bool petsOk = l['pets_ok'] == true, hasRoom = i['has_room'] == true, visible = i['is_visible'] != false;
  late final Set<int> localityIds = {...((i['localities'] as List?) ?? []).map((x) => (x as Map)['id'] as int)};
  List<Map<String, dynamic>> localities = [];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      try {
        final r = await AppScope.read(context).api.get('cities/${AppConfig.defaultCity}/localities');
        if (mounted) setState(() => localities = (r['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList());
      } catch (_) {/* mohallas just won't show; the rest of the form still works */}
    });
  }
  late String? moveIn = (i['move_in_when'] ?? i['move_in']) as String?;
  late String? qualification = i['qualification'] as String?, studyHours = l['study_hours'] as String?;
  late final Set<String> activities = {...((i['activities'] as List?) ?? []).cast<String>()};
  late final Set<String> exams = {...((i['exams'] as List?) ?? []).cast<String>()};
  late final Set<String> languages = {...((l['languages'] as List?) ?? []).cast<String>()};
  late final subject = TextEditingController(text: i['qualification_subject'] ?? '');
  late final course = TextEditingController(text: i['course'] ?? '');
  late final college = TextEditingController(text: i['college'] ?? '');
  late final examOther = TextEditingController(text: i['exam_other'] ?? '');
  late final coaching = TextEditingController(text: i['coaching'] ?? '');
  late final occupation = TextEditingController(text: i['occupation'] ?? '');
  late final homeState = TextEditingController(text: i['home_state'] ?? (widget.initial == null ? 'Uttar Pradesh' : ''));
  late final homeDistrict = TextEditingController(text: i['home_district'] ?? '');
  late final homeVillage = TextEditingController(text: i['home_village'] ?? '');
  bool busy = false;

  // Fields that can be wrong, in the order they appear on the form. A wrong one is scrolled to, focused and
  // shown in red with a plain message, so the person sees exactly what to fix.
  static const _order = ['display_name', 'age', 'budget_min', 'budget_max', 'move_in_when', 'intro'];
  final _keys = {for (final k in _order) k: GlobalKey()};
  final _focus = {for (final k in ['display_name', 'age', 'budget_min', 'budget_max', 'intro']) k: FocusNode()};
  final errors = <String, String>{};

  @override
  void dispose() {
    for (final f in _focus.values) {
      f.dispose();
    }
    super.dispose();
  }

  /// Digits only, so "5,000" or "₹5000" still read as 5000.
  int? _num(TextEditingController c) => int.tryParse(c.text.replaceAll(RegExp(r'[^0-9]'), ''));

  String _msg(String field) => switch (field) {
        'no_contact' => context.t("Please don't write a phone number, email or link here. Your number is shared automatically once a request is accepted.",
            'यहाँ फ़ोन नंबर, ईमेल या लिंक न लिखें। अनुरोध स्वीकार होने पर आपका नंबर अपने-आप दिख जाएगा।'),
        'display_name' => context.t('Enter your name (at least 2 letters).', 'अपना नाम लिखें (कम से कम 2 अक्षर)।'),
        'age' => context.t('Enter your age (18 to 80).', 'अपनी उम्र लिखें (18 से 80)।'),
        'budget_min' => context.t('Enter "Budget from" between ₹500 and ₹1,00,000.', '"बजट कम से कम" ₹500 से ₹1,00,000 के बीच लिखें।'),
        'budget_max' => context.t('Enter "Budget up to" between ₹500 and ₹1,00,000.', '"बजट ज़्यादा से ज़्यादा" ₹500 से ₹1,00,000 के बीच लिखें।'),
        'budget_order' => context.t('"Budget up to" must be the same as or more than "Budget from".', '"बजट ज़्यादा से ज़्यादा", "बजट कम से कम" से कम नहीं हो सकता।'),
        'move_in_when' => context.t('Choose when you want to move in.', 'कब शिफ़्ट होना है, यह चुनें।'),
        'intro' => context.t('Keep the short intro under 600 letters.', 'अपने बारे में 600 अक्षरों से कम लिखें।'),
        _ => context.t('Please check this field.', 'कृपया यह खाना देखें।'),
      };

  Map<String, String> _check() {
    final e = <String, String>{};
    if (name.text.trim().length < 2) {
      e['display_name'] = _msg('display_name');
    } else if (hasContact(name.text)) {
      e['display_name'] = _msg('no_contact');
    }
    final a = _num(age);
    if (a == null || a < 18 || a > 80) e['age'] = _msg('age');
    final lo = _num(bmin), hi = _num(bmax);
    if (lo == null || lo < 500 || lo > 100000) e['budget_min'] = _msg('budget_min');
    if (hi == null || hi < 500 || hi > 100000) {
      e['budget_max'] = _msg('budget_max');
    } else if (lo != null && hi < lo) {
      e['budget_max'] = _msg('budget_order');
    }
    if (moveIn == null) e['move_in_when'] = _msg('move_in_when');
    if (hasContact(intro.text)) e['intro'] = _msg('no_contact');
    return e;
  }

  /// Show the errors in red, scroll to the first one, put the cursor there and say what is wrong.
  void _showErrors(Map<String, String> e) {
    setState(() => errors..clear()..addAll(e));
    final first = _order.firstWhere(e.containsKey, orElse: () => '');
    if (first.isEmpty) return;
    toast(context, e[first]!, error: true);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final ctx = _keys[first]?.currentContext;
      if (ctx != null) Scrollable.ensureVisible(ctx, duration: const Duration(milliseconds: 350), alignment: 0.2);
      _focus[first]?.requestFocus();
    });
  }

  void _clear(String k) {
    if (errors.containsKey(k)) setState(() => errors.remove(k));
  }

  Widget choice(String label, String v, List<(String, String)> o, void Function(String) on) => Padding(padding: const EdgeInsets.only(top: 12), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: const TextStyle(fontWeight: FontWeight.w600)), const SizedBox(height: 6),
        Wrap(spacing: 6, runSpacing: 6, children: [for (final x in o) ChoiceChip(label: Text(x.$2), selected: v == x.$1, onSelected: (_) => setState(() => on(x.$1)))]),
      ]));

  Widget multi(String label, Set<String> on, List<(String, String, String)> o, {bool both = true, int max = 5}) => Padding(padding: const EdgeInsets.only(top: 12), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: const TextStyle(fontWeight: FontWeight.w600)), const SizedBox(height: 6),
        Wrap(spacing: 6, runSpacing: 6, children: [for (final x in o) FilterChip(label: Text(context.hi && both ? x.$3 : x.$2), selected: on.contains(x.$1),
            onSelected: (v) => setState(() { if (!v) { on.remove(x.$1); } else if (on.length < max) { on.add(x.$1); } }))]),
      ]));

  String? _t(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();

  Future<void> save() async {
    final problems = _check();
    if (problems.isNotEmpty) return _showErrors(problems);
    final working = activities.contains('working') || activities.isEmpty, preparing = activities.contains('preparing'), studying = activities.contains('studying');
    final occType = activities.contains('working') ? 'working' : (studying || preparing) ? 'student' : activities.isNotEmpty ? 'other' : occ;
    setState(() => busy = true);
    try {
      await AppScope.read(context).api.put('roommate/profile', {
        'display_name': name.text.trim(), 'age': _num(age) ?? 0, 'gender': gender, 'looking_for_gender': looking, 'occupation_type': occType,
        'occupation': working ? _t(occupation) : null, 'qualification': qualification, 'qualification_subject': _t(subject), 'activities': activities.toList(),
        'course': studying ? _t(course) : null, 'college': studying ? _t(college) : null,
        'exams': preparing ? exams.toList() : <String>[], 'exam_other': preparing && exams.contains('other') ? _t(examOther) : null, 'coaching': preparing ? _t(coaching) : null,
        'home_state': _t(homeState), 'home_district': _t(homeDistrict), 'home_village': _t(homeVillage),
        'city_id': (i['city'] as Map?)?['id'] ?? 1, 'budget_min': (_num(bmin) ?? 0) * 100, 'budget_max': (_num(bmax) ?? 0) * 100,
        'move_in_when': moveIn, 'sharing_pref': sharing, 'intro': intro.text.trim().isEmpty ? null : intro.text.trim(),
        'has_room': hasRoom, 'is_visible': visible, 'locality_ids': localityIds.toList(),
        'lifestyle': {'food': food, 'smoking': smoking, 'drinking': drinking, 'sleep_schedule': sleep, 'study_hours': studyHours, 'languages': languages.toList(),
          'guests': guests, 'cleanliness': cleanliness, 'pets_ok': petsOk},
      });
      if (mounted) Navigator.pop(context);
    } on ApiException catch (e) {
      // The server's own check failed: point at the same fields (in the app's language) when we know them.
      final known = {for (final k in e.errors.keys) if (_keys.containsKey(k)) k: (e.errors[k]?.first ?? '').contains('phone number')
          ? _msg('no_contact')
          : k == 'budget_max' && (e.errors[k]?.first ?? '').contains('more than') ? _msg('budget_order') : _msg(k)};
      if (!mounted) return;
      if (known.isNotEmpty) {
        _showErrors(known);
      } else {
        toast(context, errText(e), error: true);
      }
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(widget.initial == null ? context.t('Create profile', 'प्रोफ़ाइल बनाएँ') : context.t('Edit profile', 'प्रोफ़ाइल बदलें'))),
        body: ListView(padding: const EdgeInsets.all(16), children: [
          TextField(key: _keys['display_name'], focusNode: _focus['display_name'], controller: name, onChanged: (_) => _clear('display_name'),
              decoration: InputDecoration(labelText: context.t('Display name', 'दिखने वाला नाम'), errorText: errors['display_name'])),
          const SizedBox(height: 8),
          TextField(key: _keys['age'], focusNode: _focus['age'], controller: age, keyboardType: TextInputType.number, onChanged: (_) => _clear('age'),
              decoration: InputDecoration(labelText: context.t('Age', 'उम्र'), errorText: errors['age'], helperText: context.t('Others see an age band only', 'दूसरों को सिर्फ़ उम्र का दायरा (जैसे 21-25) दिखेगा'))),
          choice(context.t('Gender', 'लिंग'), gender, [('male', context.t('Male', 'पुरुष')), ('female', context.t('Female', 'महिला')), ('other', context.t('Other', 'अन्य'))], (v) => gender = v),
          choice(context.t('Live with', 'किसके साथ रहना है'), looking, [('any', context.t('Anyone', 'कोई भी')), ('male', context.t('Male only', 'सिर्फ़ पुरुष')), ('female', context.t('Female only', 'सिर्फ़ महिला'))], (v) => looking = v),
          _Section(context.t('Studies & work', 'पढ़ाई और काम'), optional: true),
          DropdownButtonFormField<String>(initialValue: qualification, isExpanded: true, decoration: InputDecoration(labelText: context.t('Highest qualification', 'सबसे ऊँची पढ़ाई')),
              items: [for (final q in rmQualifications) DropdownMenuItem(value: q.$1, child: Text(context.hi ? q.$3 : q.$2, overflow: TextOverflow.ellipsis))], onChanged: (v) => setState(() => qualification = v)),
          TextField(controller: subject, maxLength: 80, decoration: InputDecoration(labelText: context.t('Subject / stream (e.g. BSc Maths)', 'विषय / स्ट्रीम (जैसे BSc गणित)'))),
          Padding(padding: const EdgeInsets.only(top: 12), child: Text(context.t('What are you doing now? (tick all that apply)', 'अभी क्या कर रहे हैं? (जितने लागू हों, सब चुनें)'), style: const TextStyle(fontWeight: FontWeight.w600))),
          for (final a in rmActivities) CheckboxListTile(dense: true, contentPadding: EdgeInsets.zero, controlAffinity: ListTileControlAffinity.leading,
              title: Text(context.hi ? a.$3 : a.$2), value: activities.contains(a.$1),
              onChanged: (v) => setState(() => v == true ? activities.add(a.$1) : activities.remove(a.$1))),
          if (activities.contains('studying')) ...[
            TextField(controller: course, maxLength: 80, decoration: InputDecoration(labelText: context.t('Course (e.g. BA 2nd year)', 'कोर्स (जैसे BA द्वितीय वर्ष)'))),
            TextField(controller: college, maxLength: 120, decoration: InputDecoration(labelText: context.t('College', 'कॉलेज'))),
          ],
          if (activities.contains('preparing')) ...[
            multi(context.t('Which exam? (up to 5)', 'कौन सी परीक्षा? (5 तक)'), exams, rmExams),
            if (exams.contains('other')) TextField(controller: examOther, maxLength: 60, decoration: InputDecoration(labelText: context.t('Other exam', 'दूसरी परीक्षा'))),
            TextField(controller: coaching, maxLength: 120, decoration: InputDecoration(labelText: context.t('Coaching (optional)', 'कोचिंग (ज़रूरी नहीं)'))),
          ],
          if (activities.contains('working') || activities.isEmpty) TextField(controller: occupation, maxLength: 100, decoration: InputDecoration(labelText: context.t('Job / business (optional)', 'नौकरी / व्यापार (ज़रूरी नहीं)'))),
          _Section(context.t('Home town', 'आप कहाँ के रहने वाले हैं'), optional: true),
          TextField(controller: homeState, maxLength: 60, decoration: InputDecoration(labelText: context.t('State', 'राज्य'))),
          TextField(controller: homeDistrict, maxLength: 80, decoration: InputDecoration(labelText: context.t('District (e.g. Sitapur)', 'ज़िला (जैसे सीतापुर)'))),
          TextField(controller: homeVillage, maxLength: 80, decoration: InputDecoration(labelText: context.t('Village / town', 'गाँव या कस्बा'))),
          Text(context.t('🔒 Others see only your district and state. Your village shows only after you both accept the connection.', '🔒 दूसरों को सिर्फ़ ज़िला और राज्य दिखेगा। गाँव का नाम तभी दिखेगा जब आप दोनों जुड़ना स्वीकार करें।'), style: const TextStyle(color: Brand.muted, fontSize: 12)),
          _Section(context.t('What you are looking for', 'आपको क्या चाहिए')),
          const SizedBox(height: 12),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(child: TextField(key: _keys['budget_min'], focusNode: _focus['budget_min'], controller: bmin, keyboardType: TextInputType.number, onChanged: (_) => _clear('budget_min'),
                decoration: InputDecoration(labelText: context.t('Budget from ₹', 'बजट कम से कम ₹'), errorText: errors['budget_min'], errorMaxLines: 3))),
            const SizedBox(width: 12),
            Expanded(child: TextField(key: _keys['budget_max'], focusNode: _focus['budget_max'], controller: bmax, keyboardType: TextInputType.number, onChanged: (_) => _clear('budget_max'),
                decoration: InputDecoration(labelText: context.t('Budget up to ₹', 'बजट ज़्यादा से ज़्यादा ₹'), errorText: errors['budget_max'], errorMaxLines: 3))),
          ]),
          Padding(padding: const EdgeInsets.only(top: 4), child: Text(context.t('Monthly rent you can pay, ₹500 to ₹1,00,000', 'महीने का किराया जो आप दे सकते हैं, ₹500 से ₹1,00,000'), style: const TextStyle(fontSize: 12, color: Brand.muted))),
          KeyedSubtree(key: _keys['move_in_when'], child: choice(context.t('When do you want to move in?', 'कब शिफ़्ट होना है?'), moveIn ?? '', [for (final x in rmMoveIn) (x.$1, context.hi ? x.$3 : x.$2)], (v) { moveIn = v; errors.remove('move_in_when'); })),
          if (errors['move_in_when'] != null) Padding(padding: const EdgeInsets.only(top: 4), child: Text(errors['move_in_when']!, style: TextStyle(color: Theme.of(context).colorScheme.error, fontSize: 12))),
          choice(context.t('Room', 'कमरा'), sharing, [('any', context.t('Either', 'कोई भी')), ('shared', context.t('Shared OK', 'साझा चलेगा')), ('private', context.t('Private only', 'सिर्फ़ अलग कमरा'))], (v) => sharing = v),
          if (localities.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 12), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(context.t('Preferred localities (up to 5 — leave empty for any)', 'पसंदीदा मोहल्ले (5 तक — कोई भी चलेगा तो खाली छोड़ें)'), style: const TextStyle(fontWeight: FontWeight.w600)),
            const SizedBox(height: 6),
            Wrap(spacing: 6, runSpacing: 6, children: [for (final x in localities) FilterChip(label: Text(context.nm('${x['name']}', x['name_hi'] as String?)), selected: localityIds.contains(x['id']),
                onSelected: (v) => setState(() { if (!v) { localityIds.remove(x['id']); } else if (localityIds.length < 5) { localityIds.add(x['id'] as int); } }))]),
          ])),
          CheckboxListTile(contentPadding: EdgeInsets.zero, controlAffinity: ListTileControlAffinity.leading, value: hasRoom, onChanged: (v) => setState(() => hasRoom = v == true),
              title: Text(context.t('I already have a place and need a flatmate', 'मेरे पास जगह है, मुझे साथी चाहिए'))),
          _Section(context.t('Lifestyle', 'रहन-सहन')),
          choice(context.t('Food', 'खाना'), food, [('veg', context.t('Veg', 'शाकाहारी')), ('eggetarian', context.t('Eggetarian', 'अंडा चलेगा')), ('nonveg', context.t('Non-veg', 'मांसाहारी')), ('any', context.t('No preference', 'कुछ भी'))], (v) => food = v),
          choice(context.t('Smoking', 'धूम्रपान'), smoking, [('no', context.t('Non-smoker', 'नहीं करते')), ('outside', context.t('Outside only', 'सिर्फ़ बाहर')), ('yes', context.t('Smoker', 'करते हैं'))], (v) => smoking = v),
          choice(context.t('Drinking', 'शराब'), drinking, [('no', context.t("Don't drink", 'नहीं पीते')), ('socially', context.t('Socially', 'कभी-कभी')), ('yes', context.t('Regularly', 'नियमित'))], (v) => drinking = v),
          choice(context.t('Sleep', 'सोने का समय'), sleep, [('early', context.t('Early', 'जल्दी')), ('late', context.t('Night owl', 'देर रात')), ('flexible', context.t('Flexible', 'कोई भी'))], (v) => sleep = v),
          choice(context.t('Study / work hours', 'पढ़ाई-काम का समय'), studyHours ?? '', [for (final x in rmStudyHours) (x.$1, context.hi ? x.$3 : x.$2)], (v) => studyHours = v),
          choice(context.t('Guests over', 'मेहमान आना'), guests, [('rarely', context.t('Rarely', 'बहुत कम')), ('sometimes', context.t('Sometimes', 'कभी-कभी')), ('often', context.t('Often', 'अक्सर'))], (v) => guests = v),
          Padding(padding: const EdgeInsets.only(top: 12), child: Text(context.hi ? 'साफ़-सफ़ाई: ${const ['', 'आराम से', 'थोड़ा ध्यान', 'सामान्य', 'साफ़-सुथरे', 'बहुत साफ़-सुथरे'][cleanliness]}' : 'Cleanliness: ${const ['', 'Relaxed', 'Easy-going', 'Average', 'Tidy', 'Very tidy'][cleanliness]}', style: const TextStyle(fontWeight: FontWeight.w600))),
          Slider(value: cleanliness.toDouble(), min: 1, max: 5, divisions: 4, label: '$cleanliness', onChanged: (v) => setState(() => cleanliness = v.round())),
          multi(context.t('Languages you speak', 'आप कौन सी भाषाएँ बोलते हैं'), languages, rmLanguages, max: 5),
          SwitchListTile(contentPadding: EdgeInsets.zero, value: petsOk, onChanged: (v) => setState(() => petsOk = v), title: Text(context.t('Okay with pets', 'पालतू जानवर चलेंगे'))),
          SwitchListTile(contentPadding: EdgeInsets.zero, value: visible, onChanged: (v) => setState(() => visible = v),
              title: Text(context.t('Show my profile to others', 'मेरी प्रोफ़ाइल दूसरों को दिखाएँ'))),
          const SizedBox(height: 12),
          TextField(key: _keys['intro'], focusNode: _focus['intro'], controller: intro, maxLines: 3, maxLength: 600, onChanged: (_) => _clear('intro'),
              decoration: InputDecoration(labelText: context.t('Short intro', 'अपने बारे में थोड़ा'), errorText: errors['intro'])),
        ]),
        bottomNavigationBar: SafeArea(child: Padding(padding: const EdgeInsets.all(12), child: FilledButton(onPressed: busy ? null : save, child: Text(busy ? context.t('Saving…', 'सेव हो रहा है…') : context.t('Save & see matches', 'सेव करें और मैच देखें'))))),
      );
}

class _Section extends StatelessWidget {
  const _Section(this.title, {this.optional = false});
  final String title;
  final bool optional;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: 24, bottom: 4),
        child: Text.rich(TextSpan(text: title, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16), children: [
          if (optional) TextSpan(text: context.t('  (optional)', '  (ज़रूरी नहीं)'), style: const TextStyle(fontWeight: FontWeight.w400, fontSize: 12, color: Brand.muted)),
        ])),
      );
}

const _occHi = {'student': 'विद्यार्थी', 'working': 'नौकरी/काम', 'other': 'अन्य'};

/// Studies, exam preparation and home town — one short line each, only what they filled in.
List<String> backgroundLines(Map m, {bool hi = false}) {
  final acts = ((m['activities'] as List?) ?? []).cast<String>();
  final q = m['qualification'] == null ? null : rmLabelIn(rmQualifications, m['qualification'] as String, hi).replaceAll(RegExp(r' \(.*\)$'), '');
  final study = [q, m['qualification_subject']].whereType<String>().join(' · ');
  final exams = ((m['exams'] as List?) ?? []).cast<String>().map((e) => e == 'other' ? (m['exam_other'] as String? ?? (hi ? 'अन्य' : 'Other')) : rmLabelIn(rmExams, e, hi)).join(', ');
  final place = [m['course'], m['college']].whereType<String>().join(', ');
  final now = [
    if (acts.contains('studying')) place.isEmpty ? (hi ? 'कॉलेज में पढ़ाई' : 'Studying in college') : place,
    if (acts.contains('preparing')) exams.isEmpty ? (hi ? 'प्रतियोगी परीक्षा की तैयारी' : 'Preparing for a competitive exam') : (hi ? '$exams की तैयारी' : 'Preparing for $exams'),
    if (acts.contains('working')) (m['occupation'] as String?) ?? (hi ? 'नौकरी/काम' : 'Working'),
    if (acts.contains('job_seeking')) hi ? 'नौकरी की तलाश' : 'Looking for a job',
  ].join(' · ');
  final home = [m['home_village'], m['home_district'], m['home_state']].whereType<String>().join(', ');
  return [if (study.isNotEmpty) '🎓 $study', if (now.isNotEmpty) '📚 $now', if (home.isNotEmpty) '🏠 ${hi ? 'कहाँ से' : 'From'}: $home'];
}
