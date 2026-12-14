import 'package:flutter/material.dart';

import '../state/app_state.dart';
import '../widgets/common.dart';

const _eventLabels = {
  'new_enquiry': 'New enquiry on my listing', 'new_message': 'New chat message', 'visit_request': 'Visit requested',
  'visit_confirmed': 'Visit confirmed', 'visit_rescheduled': 'Visit rescheduled', 'visit_cancelled': 'Visit cancelled',
  'connection_request': 'Roommate request', 'connection_accepted': 'Roommate request accepted',
  'subscription_purchased': 'Plan activated', 'subscription_expiring': 'Plan expiring', 'availability_update': 'Saved PG has beds again', 'listing_alert': 'New listings for my alerts', 'announcement': 'Announcements',
};

class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key});
  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  List<Map<String, dynamic>> prefs = [];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      final r = await AppScope.read(context).api.get('me/notification-preferences');
      setState(() => prefs = (r['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList());
    });
  }

  @override
  Widget build(BuildContext context) {
    final app = AppScope.of(context);
    return Scaffold(
      appBar: AppBar(title: const Text('Settings & privacy')),
      body: ListView(children: [
        const Padding(padding: EdgeInsets.fromLTRB(16, 16, 16, 4), child: Text('Push notifications', style: TextStyle(fontWeight: FontWeight.bold))),
        for (final p in prefs)
          SwitchListTile(
            title: Text(_eventLabels[p['event']] ?? '${p['event']}'),
            value: p['push'] == true,
            onChanged: (v) async {
              try {
                final r = await app.api.put('me/notification-preferences', {'event': p['event'], 'channel': 'push', 'enabled': v});
                setState(() => prefs = (r['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList());
              } catch (e) {
                if (context.mounted) toast(context, errText(e), error: true);
              }
            },
          ),
        const Divider(),
        const ListTile(leading: Icon(Icons.shield_outlined), title: Text('Your phone number is never shown publicly'), subtitle: Text('Owners and roommates see your first name and last initial. You choose when to share contact details.')),
        ListTile(
          leading: const Icon(Icons.delete_outline, color: Colors.red),
          title: const Text('Delete my account', style: TextStyle(color: Colors.red)),
          subtitle: const Text('Listings are hidden now; data is removed after 30 days. Log in again to cancel.'),
          onTap: () async {
            final ok = await showDialog<bool>(context: context, builder: (c) => AlertDialog(title: const Text('Delete account?'), content: const Text('You can cancel by logging in within 30 days.'),
                actions: [TextButton(onPressed: () => Navigator.pop(c), child: const Text('Keep account')), FilledButton(style: FilledButton.styleFrom(backgroundColor: Colors.red), onPressed: () => Navigator.pop(c, true), child: const Text('Delete'))]));
            if (ok != true) return;
            await app.api.delete('me');
            await app.logout();
            if (context.mounted) Navigator.popUntil(context, (r) => r.isFirst);
          },
        ),
      ]),
    );
  }
}
