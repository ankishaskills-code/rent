import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import 'activity_screens.dart';
import 'login_screen.dart';

/// Saves the current search as a "Notify me" alert. Asks the user to log in first if needed.
Future<void> saveSearchAlert(BuildContext context, Map<String, dynamic> filters, String city) async {
  if (!await LoginScreen.require(context, reason: 'Log in to get a notification when a new listing matches.')) return;
  if (!context.mounted) return;
  final body = <String, dynamic>{'city': city};
  filters.forEach((k, v) {
    if (const ['sort', 'page', 'per_page', 'view'].contains(k) || v == null || v == '' || (v is List && v.isEmpty)) return;
    body[k] = v;
  });
  try {
    final r = await AppScope.read(context).api.post('me/alerts', body);
    if (!context.mounted) return;
    toast(context, (r['message'] as String?) ?? 'Alert saved.');
  } catch (e) {
    if (context.mounted) toast(context, errText(e), error: true);
  }
}

/// My alerts: pause, turn on or delete saved searches.
class AlertsScreen extends StatelessWidget {
  const AlertsScreen({super.key});

  @override
  Widget build(BuildContext context) => ApiList(
        title: 'My alerts', path: 'me/alerts',
        empty: const EmptyState(icon: Icons.notifications_active_outlined, title: 'No alerts yet',
            text: 'Go to Search, choose area, budget and type, then tap the bell to get notified about new listings.'),
        itemBuilder: (c, a, reload) {
          final active = a['is_active'] == true;
          final sent = a['sent_count'] as int? ?? 0;
          return Card(
            child: ListTile(
              leading: Icon(active ? Icons.notifications_active : Icons.notifications_off_outlined, color: active ? Brand.teal : Brand.muted),
              title: Text('${a['label']}', style: const TextStyle(fontWeight: FontWeight.w600)),
              subtitle: Text('${active ? 'On' : 'Paused'} · ${sent == 0 ? 'No matches yet' : '$sent new listing${sent > 1 ? 's' : ''} sent'}'),
              trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                Switch(value: active, onChanged: (v) async {
                  try { await AppScope.read(c).api.patch('me/alerts/${a['id']}', {'is_active': v}); reload(); } catch (e) { if (c.mounted) toast(c, errText(e), error: true); }
                }),
                IconButton(
                  tooltip: 'Delete', icon: const Icon(Icons.delete_outline),
                  onPressed: () async {
                    final ok = await showDialog<bool>(context: c, builder: (d) => AlertDialog(
                      title: const Text('Delete this alert?'),
                      actions: [TextButton(onPressed: () => Navigator.pop(d, false), child: const Text('Cancel')), TextButton(onPressed: () => Navigator.pop(d, true), child: const Text('Delete'))],
                    ));
                    if (ok != true || !c.mounted) return;
                    try { await AppScope.read(c).api.delete('me/alerts/${a['id']}'); reload(); } catch (e) { if (c.mounted) toast(c, errText(e), error: true); }
                  },
                ),
              ]),
            ),
          );
        },
      );
}
