import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import 'activity_screens.dart';
import 'login_screen.dart';

/// Saves the current search as a "Notify me" alert. Asks the user to log in first if needed.
Future<void> saveSearchAlert(BuildContext context, Map<String, dynamic> filters, String city) async {
  if (!await LoginScreen.require(context, reason: context.t('Log in to get a notification when a new listing matches.', 'नई मेल खाती लिस्टिंग आने पर सूचना पाने के लिए लॉग इन करें।'))) return;
  if (!context.mounted) return;
  final body = <String, dynamic>{'city': city};
  filters.forEach((k, v) {
    if (const ['sort', 'seed', 'page', 'per_page', 'view'].contains(k) || v == null || v == '' || (v is List && v.isEmpty)) return;
    body[k] = v;
  });
  try {
    final r = await AppScope.read(context).api.post('me/alerts', body);
    if (!context.mounted) return;
    toast(context, (r['message'] as String?) ?? context.t('Alert saved.', 'अलर्ट सेव हो गया।'));
  } catch (e) {
    if (context.mounted) toast(context, errText(e), error: true);
  }
}

/// My alerts: pause, turn on or delete saved searches.
class AlertsScreen extends StatelessWidget {
  const AlertsScreen({super.key});

  @override
  Widget build(BuildContext context) => ApiList(
        title: context.t('My alerts', 'मेरे अलर्ट'), path: 'me/alerts',
        empty: EmptyState(icon: Icons.notifications_active_outlined, title: context.t('No alerts yet', 'अभी कोई अलर्ट नहीं'),
            text: context.t('Go to Search, choose area, budget and type, then tap the bell to get notified about new listings.', 'खोजें में जाएँ, इलाका, बजट और प्रकार चुनें, फिर घंटी दबाएँ — नई लिस्टिंग आने पर सूचना मिलेगी।')),
        itemBuilder: (c, a, reload) {
          final active = a['is_active'] == true;
          final sent = a['sent_count'] as int? ?? 0;
          return Card(
            child: ListTile(
              leading: Icon(active ? Icons.notifications_active : Icons.notifications_off_outlined, color: active ? Brand.teal : Brand.muted),
              title: Text('${a['label']}', style: const TextStyle(fontWeight: FontWeight.w600)),
              subtitle: Text(context.hi
                  ? '${active ? 'चालू' : 'रुका हुआ'} · ${sent == 0 ? 'अभी कोई मिलान नहीं' : '$sent नई लिस्टिंग भेजी गईं'}'
                  : '${active ? 'On' : 'Paused'} · ${sent == 0 ? 'No matches yet' : '$sent new listing${sent > 1 ? 's' : ''} sent'}'),
              trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                Switch(value: active, onChanged: (v) async {
                  try { await AppScope.read(c).api.patch('me/alerts/${a['id']}', {'is_active': v}); reload(); } catch (e) { if (c.mounted) toast(c, errText(e), error: true); }
                }),
                IconButton(
                  tooltip: context.t('Delete', 'हटाएँ'), icon: const Icon(Icons.delete_outline),
                  onPressed: () async {
                    final ok = await showDialog<bool>(context: c, builder: (d) => AlertDialog(
                      title: Text(context.t('Delete this alert?', 'यह अलर्ट हटाएँ?')),
                      actions: [TextButton(onPressed: () => Navigator.pop(d, false), child: Text(context.t('Cancel', 'रद्द करें'))), TextButton(onPressed: () => Navigator.pop(d, true), child: Text(context.t('Delete', 'हटाएँ')))],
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
