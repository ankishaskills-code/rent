import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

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
  int minScore = 0, page = 1, lastPage = 1, total = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      if (!await LoginScreen.require(context, reason: 'Log in to find a roommate.')) { if (mounted) Navigator.pop(context); return; }
      await load();
      if (widget.openForm && mounted && mine == null) {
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
      if (mine != null) {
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
          if (phone != null) TextButton.icon(onPressed: () => launchUrl(Uri.parse('tel:$phone')), icon: const Icon(Icons.call, size: 18), label: const Text('Call')),
          if (wa != null) TextButton.icon(onPressed: () => launchUrl(Uri.parse(wa), mode: LaunchMode.externalApplication), icon: const Icon(Icons.chat, size: 18), label: const Text('WhatsApp')),
          if (c['conversation_id'] != null) TextButton.icon(onPressed: openChat, icon: const Icon(Icons.chat_bubble_outline, size: 18), label: const Text('Chat')),
        ]),
      ]),
    ));
  }

  Future<void> connect(Map m) async {
    final note = TextEditingController();
    final ok = await showDialog<bool>(context: context, builder: (d) => AlertDialog(
      title: Text('Connect with ${m['display_name']}?'),
      content: Column(mainAxisSize: MainAxisSize.min, children: [
        TextField(controller: note, maxLength: 300, maxLines: 3, decoration: const InputDecoration(hintText: 'Say hi (optional) / नमस्ते लिखें')),
        const Text('Your mobile number stays hidden. It is shared only if they accept.\nआपका नंबर छिपा रहेगा, स्वीकार करने पर ही दिखेगा।', style: TextStyle(fontSize: 12, color: Brand.muted)),
      ]),
      actions: [TextButton(onPressed: () => Navigator.pop(d, false), child: const Text('Cancel')), FilledButton(onPressed: () => Navigator.pop(d, true), child: const Text('Send request'))],
    ));
    if (ok != true || !mounted) return;
    try {
      await AppScope.read(context).api.post('roommate/connections', {'profile_id': m['id'], if (note.text.trim().isNotEmpty) 'message': note.text.trim()});
      if (mounted) toast(context, 'Request sent. If they accept, you will both see each other\'s number and can chat.');
      load();
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    }
  }

  Future<void> report(Map m) async {
    final ctrl = TextEditingController();
    final d = await showDialog<String>(context: context, builder: (c) => AlertDialog(title: const Text('Report profile'),
        content: TextField(controller: ctrl, maxLength: 500, decoration: const InputDecoration(hintText: "What's wrong with this profile?")),
        actions: [TextButton(onPressed: () => Navigator.pop(c), child: const Text('Cancel')), FilledButton(onPressed: () => Navigator.pop(c, ctrl.text.trim()), child: const Text('Report'))]));
    if (d == null || d.isEmpty || !mounted) return;
    try {
      await AppScope.read(context).api.post('reports', {'type': 'roommate_profile', 'id': '${m['id']}', 'reason': 'other', 'details': d});
      if (mounted) toast(context, 'Reported. Thank you.');
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    }
  }

  Future<void> respond(int id, String action, {String? name}) async {
    if (action == 'accept') {
      final ok = await showDialog<bool>(context: context, builder: (d) => AlertDialog(
        title: const Text('Accept request?'),
        content: Text('${name ?? 'They'} and you will see each other\'s mobile number and can chat. Accept only if you are comfortable.'),
        actions: [TextButton(onPressed: () => Navigator.pop(d, false), child: const Text('Cancel')), FilledButton(onPressed: () => Navigator.pop(d, true), child: const Text('Accept'))],
      ));
      if (ok != true) return;
    }
    if (!mounted) return;
    try { await AppScope.read(context).api.patch('roommate/connections/$id', {'action': action}); load(); }
    catch (e) { if (mounted) toast(context, errText(e), error: true); }
  }

  Widget _filters() => Wrap(spacing: 6, runSpacing: 6, crossAxisAlignment: WrapCrossAlignment.center, children: [
        Text('$total ${total == 1 ? 'person' : 'people'}', style: const TextStyle(color: Brand.muted)),
        for (final (v, l) in const [(0, 'All'), (50, '50+'), (75, '75+')])
          ChoiceChip(label: Text(l), selected: minScore == v, onSelected: (_) { minScore = v; load(); }),
        if (((mine?['exams'] as List?) ?? []).isNotEmpty)
          FilterChip(label: const Text('📚 Same exam / एक ही परीक्षा'), selected: sameExam, onSelected: (v) { sameExam = v; load(); }),
      ]);

  @override
  Widget build(BuildContext context) {
    if (loading && mine == null) return Scaffold(appBar: AppBar(title: const Text('Roommates')), body: const Center(child: CircularProgressIndicator()));
    if (mine == null) {
      return Scaffold(appBar: AppBar(title: const Text('Roommates')), body: EmptyState(icon: Icons.person_add_alt, title: 'Create your roommate profile', text: 'Tell us your budget, mohallas, move-in time and habits.',
          action: FilledButton(onPressed: () async { await Navigator.push(context, MaterialPageRoute(builder: (_) => const RoommateProfileForm())); load(); }, child: const Text('Create profile'))));
    }
    return DefaultTabController(
      length: 4,
      child: Scaffold(
        appBar: AppBar(title: const Text('Roommates'), actions: [IconButton(onPressed: () async { await Navigator.push(context, MaterialPageRoute(builder: (_) => RoommateProfileForm(initial: mine))); load(); }, icon: const Icon(Icons.edit_outlined), tooltip: 'Edit profile')],
            bottom: TabBar(isScrollable: true, tabAlignment: TabAlignment.start, tabs: [Tab(text: 'Matches ($total)'), Tab(text: 'Requests (${requests.length})'), Tab(text: 'Sent (${sent.length})'), Tab(text: 'Connected (${connected.length})')])),
        body: TabBarView(children: [
          RefreshIndicator(onRefresh: load, child: ListView(padding: const EdgeInsets.all(12), children: [
            Text('Your profile: ${mine!['display_name']} · ${mine!['is_visible'] == false ? 'hidden' : 'visible'}', style: const TextStyle(color: Brand.muted, fontSize: 12)),
            const SizedBox(height: 6),
            _filters(),
            const SizedBox(height: 8),
            if (loading) const LinearProgressIndicator(),
            if (matches.isEmpty && !loading) const EmptyState(icon: Icons.people_outline, title: 'No matches yet', text: 'Try widening your budget, move-in time or localities. New people join every day.'),
            for (final m in matches) _matchCard(m),
            if (page < lastPage) Center(child: OutlinedButton(onPressed: loadingMore ? null : loadMore, child: Text(loadingMore ? 'Loading…' : 'Show more'))),
            if (disclaimer != null) Padding(padding: const EdgeInsets.all(8), child: Text(disclaimer!, style: const TextStyle(fontSize: 12, color: Brand.muted))),
          ])),
          RefreshIndicator(onRefresh: load, child: ListView(padding: const EdgeInsets.all(12), children: [
            if (requests.isEmpty) const EmptyState(icon: Icons.inbox_outlined, title: 'No requests'),
            for (final r in requests) Card(child: ListTile(title: Text('${(r['with'] as Map)['display_name']}'), subtitle: Text('${r['message'] ?? ''}'),
                trailing: Wrap(spacing: 4, children: [IconButton.filled(onPressed: () => respond(r['id'] as int, 'accept', name: '${(r['with'] as Map)['display_name']}'), icon: const Icon(Icons.check), tooltip: 'Accept'), IconButton.outlined(onPressed: () => respond(r['id'] as int, 'reject'), icon: const Icon(Icons.close), tooltip: 'Decline')]))),
          ])),
          RefreshIndicator(onRefresh: load, child: ListView(padding: const EdgeInsets.all(12), children: [
            if (sent.isEmpty) const EmptyState(icon: Icons.send_outlined, title: 'No requests sent'),
            for (final r in sent) Card(child: ListTile(title: Text('${(r['with'] as Map)['display_name']}'), subtitle: Text(r['message'] == null ? 'Waiting for reply' : '“${r['message']}” · waiting for reply'),
                trailing: TextButton(onPressed: () => respond(r['id'] as int, 'cancel'), child: const Text('Cancel')))),
          ])),
          RefreshIndicator(onRefresh: load, child: ListView(padding: const EdgeInsets.all(12), children: [
            if (connected.isEmpty) const EmptyState(icon: Icons.chat_bubble_outline, title: 'No connections yet'),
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
    final chips = <String>[
      for (final x in ((m['localities'] as List?) ?? []).take(3)) '${(x as Map)['name']}',
      if (l['food'] != null && l['food'] != 'any') switch (l['food']) { 'veg' => 'Veg', 'nonveg' => 'Non-veg', _ => 'Eggetarian' },
      if (l['smoking'] == 'no') 'Non-smoker',
      if (l['sleep_schedule'] == 'early') 'Early sleeper' else if (l['sleep_schedule'] == 'late') 'Night owl',
      if (l['study_hours'] != null) 'Studies/works: ${rmLabel(rmStudyHours, l['study_hours'] as String)}',
      if (((l['languages'] as List?) ?? []).isNotEmpty) ((l['languages'] as List).take(3).map((x) => rmLabel(rmLanguages, '$x')).join(', ')),
      if (m['has_room'] == true) 'Has a place',
    ];
    return Card(margin: const EdgeInsets.only(bottom: 10), child: Padding(padding: const EdgeInsets.all(12), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Row(children: [
        CircleAvatar(backgroundColor: Brand.tealLight, backgroundImage: m['photo_url'] != null ? NetworkImage(m['photo_url'] as String) : null,
            child: m['photo_url'] == null ? Text('${m['display_name']}'.characters.first, style: const TextStyle(color: Brand.teal)) : null),
        const SizedBox(width: 10),
        Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('${m['display_name']}', style: const TextStyle(fontWeight: FontWeight.bold)),
          Text('${m['age_band']} · ${m['gender']} · ${m['occupation_type']} · ${inr(m['budget_min'] as int)}–${inr(m['budget_max'] as int)}', style: const TextStyle(color: Brand.muted, fontSize: 12)),
        ])),
        Container(padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6), decoration: BoxDecoration(color: score >= 75 ? Brand.tealLight : const Color(0xFFFEF3C7), borderRadius: BorderRadius.circular(10)),
            child: Text('$score', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w900, color: score >= 75 ? Brand.teal : const Color(0xFFD97706)))),
      ]),
      Padding(padding: const EdgeInsets.only(top: 4), child: Text('Move in: ${m['move_in'] != null ? rmLabel(rmMoveIn, m['move_in'] as String, both: true) : m['move_in_month']}', style: const TextStyle(color: Brand.muted, fontSize: 12))),
      ...backgroundLines(m).map((t) => Padding(padding: const EdgeInsets.only(top: 4), child: Text(t))),
      if (m['intro'] != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text('${m['intro']}')),
      const SizedBox(height: 6),
      for (final r in (match['reasons'] as List).take(4)) Text('✓ $r', style: const TextStyle(color: Brand.teal)),
      for (final c in (match['cautions'] as List).take(2)) Text('! $c', style: const TextStyle(color: Color(0xFFD97706))),
      if (chips.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 8), child: Wrap(spacing: 6, runSpacing: 6, children: [for (final c in chips) Pill(c)])),
      if (link != null) TextButton(style: TextButton.styleFrom(padding: EdgeInsets.zero), onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => ListingScreen(id: '${link['id']}'))),
          child: Text('See their room: ${link['title']}', overflow: TextOverflow.ellipsis)),
      const SizedBox(height: 8),
      if (conn == null) SizedBox(width: double.infinity, child: FilledButton(onPressed: () => connect(m), child: const Text('Connect')))
      else Text(switch (conn['status']) { 'accepted' => 'Connected — number in Connected tab', 'pending_sent' => 'Request sent · waiting for reply', 'pending_received' => 'They want to connect — see Requests', _ => 'Not available' }, style: const TextStyle(color: Brand.muted)),
      Center(child: TextButton(onPressed: () => report(m), child: const Text('Report profile', style: TextStyle(fontSize: 12, color: Brand.muted)))),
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

  Widget choice(String label, String v, List<(String, String)> o, void Function(String) on) => Padding(padding: const EdgeInsets.only(top: 12), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: const TextStyle(fontWeight: FontWeight.w600)), const SizedBox(height: 6),
        Wrap(spacing: 6, runSpacing: 6, children: [for (final x in o) ChoiceChip(label: Text(x.$2), selected: v == x.$1, onSelected: (_) => setState(() => on(x.$1)))]),
      ]));

  Widget multi(String label, Set<String> on, List<(String, String, String)> o, {bool both = true, int max = 5}) => Padding(padding: const EdgeInsets.only(top: 12), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: const TextStyle(fontWeight: FontWeight.w600)), const SizedBox(height: 6),
        Wrap(spacing: 6, runSpacing: 6, children: [for (final x in o) FilterChip(label: Text(both ? '${x.$2} / ${x.$3}' : x.$2), selected: on.contains(x.$1),
            onSelected: (v) => setState(() { if (!v) { on.remove(x.$1); } else if (on.length < max) { on.add(x.$1); } }))]),
      ]));

  String? _t(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();

  Future<void> save() async {
    if (moveIn == null) { toast(context, 'Please choose when you want to move in. / कृपया शिफ़्ट होने का समय चुनें।', error: true); return; }
    final working = activities.contains('working') || activities.isEmpty, preparing = activities.contains('preparing'), studying = activities.contains('studying');
    final occType = activities.contains('working') ? 'working' : (studying || preparing) ? 'student' : activities.isNotEmpty ? 'other' : occ;
    setState(() => busy = true);
    try {
      await AppScope.read(context).api.put('roommate/profile', {
        'display_name': name.text.trim(), 'age': int.tryParse(age.text) ?? 0, 'gender': gender, 'looking_for_gender': looking, 'occupation_type': occType,
        'occupation': working ? _t(occupation) : null, 'qualification': qualification, 'qualification_subject': _t(subject), 'activities': activities.toList(),
        'course': studying ? _t(course) : null, 'college': studying ? _t(college) : null,
        'exams': preparing ? exams.toList() : <String>[], 'exam_other': preparing && exams.contains('other') ? _t(examOther) : null, 'coaching': preparing ? _t(coaching) : null,
        'home_state': _t(homeState), 'home_district': _t(homeDistrict), 'home_village': _t(homeVillage),
        'city_id': (i['city'] as Map?)?['id'] ?? 1, 'budget_min': (int.tryParse(bmin.text) ?? 0) * 100, 'budget_max': (int.tryParse(bmax.text) ?? 0) * 100,
        'move_in_when': moveIn, 'sharing_pref': sharing, 'intro': intro.text.trim().isEmpty ? null : intro.text.trim(),
        'has_room': hasRoom, 'is_visible': visible, 'locality_ids': localityIds.toList(),
        'lifestyle': {'food': food, 'smoking': smoking, 'drinking': drinking, 'sleep_schedule': sleep, 'study_hours': studyHours, 'languages': languages.toList(),
          'guests': guests, 'cleanliness': cleanliness, 'pets_ok': petsOk},
      });
      if (mounted) Navigator.pop(context);
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(widget.initial == null ? 'Create profile' : 'Edit profile')),
        body: ListView(padding: const EdgeInsets.all(16), children: [
          TextField(controller: name, decoration: const InputDecoration(labelText: 'Display name')),
          const SizedBox(height: 8),
          TextField(controller: age, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Age', helperText: 'Others see an age band only')),
          choice('Gender', gender, const [('male', 'Male'), ('female', 'Female'), ('other', 'Other')], (v) => gender = v),
          choice('Live with', looking, const [('any', 'Anyone'), ('male', 'Male only'), ('female', 'Female only')], (v) => looking = v),
          const _Section('Studies & work / पढ़ाई और काम', optional: true),
          DropdownButtonFormField<String>(initialValue: qualification, isExpanded: true, decoration: const InputDecoration(labelText: 'Highest qualification / सबसे ऊँची पढ़ाई'),
              items: [for (final q in rmQualifications) DropdownMenuItem(value: q.$1, child: Text('${q.$2} / ${q.$3}', overflow: TextOverflow.ellipsis))], onChanged: (v) => setState(() => qualification = v)),
          TextField(controller: subject, maxLength: 80, decoration: const InputDecoration(labelText: 'Subject / stream (e.g. BSc Maths)')),
          const Padding(padding: EdgeInsets.only(top: 12), child: Text('What are you doing now? (tick all that apply)\nअभी क्या कर रहे हैं? (जितने लागू हों, सब चुनें)', style: TextStyle(fontWeight: FontWeight.w600))),
          for (final a in rmActivities) CheckboxListTile(dense: true, contentPadding: EdgeInsets.zero, controlAffinity: ListTileControlAffinity.leading,
              title: Text(a.$2), subtitle: Text(a.$3), value: activities.contains(a.$1),
              onChanged: (v) => setState(() => v == true ? activities.add(a.$1) : activities.remove(a.$1))),
          if (activities.contains('studying')) ...[
            TextField(controller: course, maxLength: 80, decoration: const InputDecoration(labelText: 'Course (e.g. BA 2nd year)')),
            TextField(controller: college, maxLength: 120, decoration: const InputDecoration(labelText: 'College')),
          ],
          if (activities.contains('preparing')) ...[
            multi('Which exam? (up to 5) / कौन सी परीक्षा?', exams, rmExams, both: false),
            if (exams.contains('other')) TextField(controller: examOther, maxLength: 60, decoration: const InputDecoration(labelText: 'Other exam')),
            TextField(controller: coaching, maxLength: 120, decoration: const InputDecoration(labelText: 'Coaching (optional)')),
          ],
          if (activities.contains('working') || activities.isEmpty) TextField(controller: occupation, maxLength: 100, decoration: const InputDecoration(labelText: 'Job / business (optional)')),
          const _Section('Home town / आप कहाँ के रहने वाले हैं', optional: true),
          TextField(controller: homeState, maxLength: 60, decoration: const InputDecoration(labelText: 'State / राज्य')),
          TextField(controller: homeDistrict, maxLength: 80, decoration: const InputDecoration(labelText: 'District / ज़िला (e.g. Sitapur)')),
          TextField(controller: homeVillage, maxLength: 80, decoration: const InputDecoration(labelText: 'Village / town / गाँव या कस्बा')),
          const Text('🔒 Others see only your district and state. Your village shows only after you both accept the connection.\n🔒 दूसरों को सिर्फ़ ज़िला और राज्य दिखेगा। गाँव का नाम तभी दिखेगा जब आप दोनों जुड़ना स्वीकार करें।', style: TextStyle(color: Brand.muted, fontSize: 12)),
          const _Section('What you are looking for / आपको क्या चाहिए'),
          const SizedBox(height: 12),
          Row(children: [Expanded(child: TextField(controller: bmin, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Budget from ₹'))), const SizedBox(width: 12), Expanded(child: TextField(controller: bmax, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Budget up to ₹')))]),
          choice('When do you want to move in? / कब शिफ़्ट होना है?', moveIn ?? '', [for (final x in rmMoveIn) (x.$1, '${x.$2} / ${x.$3}')], (v) => moveIn = v),
          choice('Room', sharing, const [('any', 'Either'), ('shared', 'Shared OK'), ('private', 'Private only')], (v) => sharing = v),
          if (localities.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 12), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Text('Preferred localities (up to 5 — leave empty for any)\nपसंदीदा मोहल्ले (5 तक — कोई भी चलेगा तो खाली छोड़ें)', style: TextStyle(fontWeight: FontWeight.w600)),
            const SizedBox(height: 6),
            Wrap(spacing: 6, runSpacing: 6, children: [for (final x in localities) FilterChip(label: Text('${x['name']}'), selected: localityIds.contains(x['id']),
                onSelected: (v) => setState(() { if (!v) { localityIds.remove(x['id']); } else if (localityIds.length < 5) { localityIds.add(x['id'] as int); } }))]),
          ])),
          CheckboxListTile(contentPadding: EdgeInsets.zero, controlAffinity: ListTileControlAffinity.leading, value: hasRoom, onChanged: (v) => setState(() => hasRoom = v == true),
              title: const Text('I already have a place and need a flatmate'), subtitle: const Text('मेरे पास जगह है, मुझे साथी चाहिए')),
          const _Section('Lifestyle / रहन-सहन'),
          choice('Food', food, const [('veg', 'Veg'), ('eggetarian', 'Eggetarian'), ('nonveg', 'Non-veg'), ('any', 'No preference')], (v) => food = v),
          choice('Smoking', smoking, const [('no', 'Non-smoker'), ('outside', 'Outside only'), ('yes', 'Smoker')], (v) => smoking = v),
          choice('Drinking', drinking, const [('no', "Don't drink"), ('socially', 'Socially'), ('yes', 'Regularly')], (v) => drinking = v),
          choice('Sleep', sleep, const [('early', 'Early'), ('late', 'Night owl'), ('flexible', 'Flexible')], (v) => sleep = v),
          choice('Study / work hours / पढ़ाई-काम का समय', studyHours ?? '', [for (final x in rmStudyHours) (x.$1, '${x.$2} / ${x.$3}')], (v) => studyHours = v),
          choice('Guests over', guests, const [('rarely', 'Rarely'), ('sometimes', 'Sometimes'), ('often', 'Often')], (v) => guests = v),
          Padding(padding: const EdgeInsets.only(top: 12), child: Text('Cleanliness: ${const ['', 'Relaxed', 'Easy-going', 'Average', 'Tidy', 'Very tidy'][cleanliness]}', style: const TextStyle(fontWeight: FontWeight.w600))),
          Slider(value: cleanliness.toDouble(), min: 1, max: 5, divisions: 4, label: '$cleanliness', onChanged: (v) => setState(() => cleanliness = v.round())),
          multi('Languages you speak / भाषाएँ', languages, rmLanguages, max: 5),
          SwitchListTile(contentPadding: EdgeInsets.zero, value: petsOk, onChanged: (v) => setState(() => petsOk = v), title: const Text('Okay with pets / पालतू जानवर चलेंगे')),
          SwitchListTile(contentPadding: EdgeInsets.zero, value: visible, onChanged: (v) => setState(() => visible = v),
              title: const Text('Show my profile to others'), subtitle: const Text('मेरी प्रोफ़ाइल दूसरों को दिखाएँ')),
          const SizedBox(height: 12),
          TextField(controller: intro, maxLines: 3, maxLength: 600, decoration: const InputDecoration(labelText: 'Short intro')),
        ]),
        bottomNavigationBar: SafeArea(child: Padding(padding: const EdgeInsets.all(12), child: FilledButton(onPressed: busy ? null : save, child: Text(busy ? 'Saving…' : 'Save & see matches')))),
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
          if (optional) const TextSpan(text: '  (optional / ज़रूरी नहीं)', style: TextStyle(fontWeight: FontWeight.w400, fontSize: 12, color: Brand.muted)),
        ])),
      );
}

/// Studies, exam preparation and home town — one short line each, only what they filled in.
List<String> backgroundLines(Map m) {
  final acts = ((m['activities'] as List?) ?? []).cast<String>();
  final q = m['qualification'] == null ? null : rmLabel(rmQualifications, m['qualification'] as String).replaceAll(RegExp(r' \(.*\)$'), '');
  final study = [q, m['qualification_subject']].whereType<String>().join(' · ');
  final exams = ((m['exams'] as List?) ?? []).cast<String>().map((e) => e == 'other' ? (m['exam_other'] as String? ?? 'Other') : rmLabel(rmExams, e)).join(', ');
  final now = [
    if (acts.contains('studying')) [m['course'], m['college']].whereType<String>().join(', ').isEmpty ? 'Studying in college' : [m['course'], m['college']].whereType<String>().join(', '),
    if (acts.contains('preparing')) exams.isEmpty ? 'Preparing for a competitive exam' : 'Preparing for $exams',
    if (acts.contains('working')) (m['occupation'] as String?) ?? 'Working',
    if (acts.contains('job_seeking')) 'Looking for a job',
  ].join(' · ');
  final home = [m['home_village'], m['home_district'], m['home_state']].whereType<String>().join(', ');
  return [if (study.isNotEmpty) '🎓 $study', if (now.isNotEmpty) '📚 $now', if (home.isNotEmpty) '🏠 From: $home'];
}
