import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import 'chat_screen.dart';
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
  List<Map<String, dynamic>> matches = [], requests = [], connected = [];
  String? disclaimer;
  bool loading = true;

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

  Future<void> load() async {
    final api = AppScope.read(context).api;
    setState(() => loading = true);
    try {
      final p = await api.get('roommate/profile');
      mine = p['data'] == null ? null : Map<String, dynamic>.from(p['data']);
      if (mine != null) {
        final r = await Future.wait([api.get('roommate/matches'), api.get('roommate/connections', {'type': 'received'}), api.get('roommate/connections', {'type': 'accepted'})]);
        matches = (r[0]['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList();
        disclaimer = r[0]['meta']['disclaimer'] as String?;
        requests = (r[1]['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList();
        connected = (r[2]['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList();
      }
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  /// A connection both people accepted: their number (call / WhatsApp) and the chat.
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
        Wrap(spacing: 8, children: [
          if (phone != null) TextButton.icon(onPressed: () => launchUrl(Uri.parse('tel:$phone')), icon: const Icon(Icons.call, size: 18), label: const Text('Call')),
          if (wa != null) TextButton.icon(onPressed: () => launchUrl(Uri.parse(wa), mode: LaunchMode.externalApplication), icon: const Icon(Icons.chat, size: 18), label: const Text('WhatsApp')),
          if (c['conversation_id'] != null) TextButton.icon(onPressed: openChat, icon: const Icon(Icons.chat_bubble_outline, size: 18), label: const Text('Chat')),
        ]),
      ]),
    ));
  }

  Future<void> connect(int profileId) async {
    try { await AppScope.read(context).api.post('roommate/connections', {'profile_id': profileId}); if (mounted) toast(context, 'Request sent. Your number stays hidden; it is shared only if they accept.'); load(); }
    catch (e) { if (mounted) toast(context, errText(e), error: true); }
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

  @override
  Widget build(BuildContext context) {
    if (loading && mine == null) return Scaffold(appBar: AppBar(title: const Text('Roommates')), body: const Center(child: CircularProgressIndicator()));
    if (mine == null) {
      return Scaffold(appBar: AppBar(title: const Text('Roommates')), body: EmptyState(icon: Icons.person_add_alt, title: 'Create your roommate profile', text: 'Tell us your budget, mohallas, move-in date and habits.',
          action: FilledButton(onPressed: () async { await Navigator.push(context, MaterialPageRoute(builder: (_) => const RoommateProfileForm())); load(); }, child: const Text('Create profile'))));
    }
    return DefaultTabController(
      length: 3,
      child: Scaffold(
        appBar: AppBar(title: const Text('Roommates'), actions: [IconButton(onPressed: () async { await Navigator.push(context, MaterialPageRoute(builder: (_) => RoommateProfileForm(initial: mine))); load(); }, icon: const Icon(Icons.edit_outlined), tooltip: 'Edit profile')],
            bottom: TabBar(tabs: [Tab(text: 'Matches (${matches.length})'), Tab(text: 'Requests (${requests.length})'), Tab(text: 'Connected (${connected.length})')])),
        body: TabBarView(children: [
          RefreshIndicator(onRefresh: load, child: ListView(padding: const EdgeInsets.all(12), children: [
            if (matches.isEmpty) const EmptyState(icon: Icons.people_outline, title: 'No matches yet', text: 'Try widening your budget or move-in window.'),
            for (final m in matches) _matchCard(m),
            if (disclaimer != null) Padding(padding: const EdgeInsets.all(8), child: Text(disclaimer!, style: const TextStyle(fontSize: 12, color: Brand.muted))),
          ])),
          ListView(padding: const EdgeInsets.all(12), children: [
            if (requests.isEmpty) const EmptyState(icon: Icons.inbox_outlined, title: 'No requests'),
            for (final r in requests) Card(child: ListTile(title: Text('${(r['with'] as Map)['display_name']}'), subtitle: Text('${r['message'] ?? ''}'),
                trailing: Wrap(spacing: 4, children: [IconButton.filled(onPressed: () => respond(r['id'] as int, 'accept', name: '${(r['with'] as Map)['display_name']}'), icon: const Icon(Icons.check), tooltip: 'Accept'), IconButton.outlined(onPressed: () => respond(r['id'] as int, 'reject'), icon: const Icon(Icons.close), tooltip: 'Decline')]))),
          ]),
          ListView(padding: const EdgeInsets.all(12), children: [
            if (connected.isEmpty) const EmptyState(icon: Icons.chat_bubble_outline, title: 'No connections yet'),
            for (final c in connected) _connectedCard(c),
          ]),
        ]),
      ),
    );
  }

  Widget _matchCard(Map<String, dynamic> m) {
    final match = m['match'] as Map; final score = match['score'] as int; final conn = m['connection'] as Map?;
    return Card(margin: const EdgeInsets.only(bottom: 10), child: Padding(padding: const EdgeInsets.all(12), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Row(children: [
        CircleAvatar(backgroundColor: Brand.tealLight, child: Text('${m['display_name']}'.characters.first, style: const TextStyle(color: Brand.teal))),
        const SizedBox(width: 10),
        Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('${m['display_name']}', style: const TextStyle(fontWeight: FontWeight.bold)),
          Text('${m['age_band']} · ${m['gender']} · ${m['occupation_type']} · ${inr(m['budget_min'] as int)}–${inr(m['budget_max'] as int)}', style: const TextStyle(color: Brand.muted, fontSize: 12)),
        ])),
        Container(padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6), decoration: BoxDecoration(color: score >= 75 ? Brand.tealLight : const Color(0xFFFEF3C7), borderRadius: BorderRadius.circular(10)),
            child: Text('$score', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w900, color: score >= 75 ? Brand.teal : const Color(0xFFD97706)))),
      ]),
      if (m['intro'] != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text('${m['intro']}')),
      const SizedBox(height: 6),
      for (final r in (match['reasons'] as List).take(4)) Text('✓ $r', style: const TextStyle(color: Brand.teal)),
      for (final c in (match['cautions'] as List).take(2)) Text('! $c', style: const TextStyle(color: Color(0xFFD97706))),
      const SizedBox(height: 8),
      if (conn == null) FilledButton(onPressed: () => connect(m['id'] as int), child: const Text('Connect'))
      else Text(switch (conn['status']) { 'accepted' => 'Connected — number in Connected tab', 'pending_sent' => 'Request sent', 'pending_received' => 'They want to connect — see Requests', _ => 'Not available' }, style: const TextStyle(color: Brand.muted)),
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
  late String food = l['food'] ?? 'any', smoking = l['smoking'] ?? 'no', sleep = l['sleep_schedule'] ?? 'flexible';
  late DateTime moveIn = DateTime.tryParse('${i['move_in_date']}') ?? DateTime.now().add(const Duration(days: 14));
  bool busy = false;

  Widget choice(String label, String v, List<(String, String)> o, void Function(String) on) => Padding(padding: const EdgeInsets.only(top: 12), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: const TextStyle(fontWeight: FontWeight.w600)), const SizedBox(height: 6),
        Wrap(spacing: 6, runSpacing: 6, children: [for (final x in o) ChoiceChip(label: Text(x.$2), selected: v == x.$1, onSelected: (_) => setState(() => on(x.$1)))]),
      ]));

  Future<void> save() async {
    setState(() => busy = true);
    try {
      await AppScope.read(context).api.put('roommate/profile', {
        'display_name': name.text.trim(), 'age': int.tryParse(age.text) ?? 0, 'gender': gender, 'looking_for_gender': looking, 'occupation_type': occ,
        'city_id': (i['city'] as Map?)?['id'] ?? 1, 'budget_min': (int.tryParse(bmin.text) ?? 0) * 100, 'budget_max': (int.tryParse(bmax.text) ?? 0) * 100,
        'move_in_date': moveIn.toIso8601String().substring(0, 10), 'sharing_pref': sharing, 'intro': intro.text.trim().isEmpty ? null : intro.text.trim(),
        'lifestyle': {'food': food, 'smoking': smoking, 'sleep_schedule': sleep},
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
          choice('I am', occ, const [('working', 'Working'), ('student', 'Student'), ('other', 'Other')], (v) => occ = v),
          const SizedBox(height: 12),
          Row(children: [Expanded(child: TextField(controller: bmin, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Budget from ₹'))), const SizedBox(width: 12), Expanded(child: TextField(controller: bmax, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Budget up to ₹')))]),
          ListTile(contentPadding: EdgeInsets.zero, title: const Text('Move-in date'), subtitle: Text(dateIN(moveIn.toIso8601String())), trailing: const Icon(Icons.calendar_today),
              onTap: () async { final d = await showDatePicker(context: context, firstDate: DateTime.now(), lastDate: DateTime.now().add(const Duration(days: 364)), initialDate: moveIn.isBefore(DateTime.now()) ? DateTime.now() : moveIn); if (d != null) setState(() => moveIn = d); }),
          choice('Room', sharing, const [('any', 'Either'), ('shared', 'Shared OK'), ('private', 'Private only')], (v) => sharing = v),
          choice('Food', food, const [('veg', 'Veg'), ('eggetarian', 'Eggetarian'), ('nonveg', 'Non-veg'), ('any', 'No preference')], (v) => food = v),
          choice('Smoking', smoking, const [('no', 'Non-smoker'), ('outside', 'Outside only'), ('yes', 'Smoker')], (v) => smoking = v),
          choice('Sleep', sleep, const [('early', 'Early'), ('late', 'Night owl'), ('flexible', 'Flexible')], (v) => sleep = v),
          const SizedBox(height: 12),
          TextField(controller: intro, maxLines: 3, maxLength: 600, decoration: const InputDecoration(labelText: 'Short intro')),
          const Text('Preferred localities and more lifestyle details can be set on the website.', style: TextStyle(color: Brand.muted, fontSize: 12)),
        ]),
        bottomNavigationBar: SafeArea(child: Padding(padding: const EdgeInsets.all(12), child: FilledButton(onPressed: busy ? null : save, child: Text(busy ? 'Saving…' : 'Save & see matches')))),
      );
}
