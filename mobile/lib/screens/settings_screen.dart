import 'package:flutter/material.dart';

import '../state/app_state.dart';
import '../widgets/common.dart';

const _eventLabelsHi = {
  'new_enquiry': 'मेरी लिस्टिंग पर नई पूछताछ', 'new_message': 'नया चैट संदेश', 'visit_request': 'विज़िट का अनुरोध',
  'visit_confirmed': 'विज़िट पक्की हुई', 'visit_rescheduled': 'विज़िट का समय बदला', 'visit_cancelled': 'विज़िट रद्द हुई',
  'connection_request': 'रूममेट अनुरोध', 'connection_accepted': 'रूममेट अनुरोध स्वीकार हुआ',
  'subscription_purchased': 'प्लान चालू हुआ', 'subscription_expiring': 'प्लान ख़त्म होने वाला है', 'availability_update': 'सेव किए पीजी में बेड फिर खाली', 'listing_alert': 'मेरे अलर्ट की नई लिस्टिंग', 'listing_reminder': 'मेरी अधूरी लिस्टिंग की याद', 'announcement': 'घोषणाएँ',
};

const _eventLabels = {
  'new_enquiry': 'New enquiry on my listing', 'new_message': 'New chat message', 'visit_request': 'Visit requested',
  'visit_confirmed': 'Visit confirmed', 'visit_rescheduled': 'Visit rescheduled', 'visit_cancelled': 'Visit cancelled',
  'connection_request': 'Roommate request', 'connection_accepted': 'Roommate request accepted',
  'subscription_purchased': 'Plan activated', 'subscription_expiring': 'Plan expiring', 'availability_update': 'Saved PG has beds again', 'listing_alert': 'New listings for my alerts', 'listing_reminder': 'Reminders about my unfinished listings', 'announcement': 'Announcements',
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
      appBar: AppBar(title: Text(context.t('Settings & privacy', 'सेटिंग्स और प्राइवेसी'))),
      body: ListView(children: [
        Padding(padding: const EdgeInsets.fromLTRB(16, 16, 16, 4), child: Text(context.t('Language', 'भाषा'), style: const TextStyle(fontWeight: FontWeight.bold))),
        const Padding(padding: EdgeInsets.symmetric(horizontal: 16), child: Align(alignment: Alignment.centerLeft, child: LanguageSwitch())),
        Padding(padding: EdgeInsets.fromLTRB(16, 16, 16, 4), child: Text(context.t('Push notifications', 'पुश सूचनाएँ'), style: TextStyle(fontWeight: FontWeight.bold))),
        for (final p in prefs)
          SwitchListTile(
            title: Text((context.hi ? _eventLabelsHi : _eventLabels)[p['event']] ?? '${p['event']}'),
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
        if (app.me != null) const HideProfileTile(),
        ListTile(leading: Icon(Icons.shield_outlined), title: Text(context.t('Your phone number is never shown publicly', 'आपका फ़ोन नंबर कभी सार्वजनिक नहीं दिखता')), subtitle: Text(context.t('Owners and roommates see your first name and last initial. You choose when to share contact details.', 'मालिक और रूममेट सिर्फ़ आपका पहला नाम और सरनेम का पहला अक्षर देखते हैं। संपर्क जानकारी कब देनी है, यह आप तय करते हैं।'))),
        ListTile(
          leading: const Icon(Icons.delete_outline, color: Colors.red),
          title: Text(context.t('Delete my account', 'मेरा खाता हटाएँ'), style: TextStyle(color: Colors.red)),
          subtitle: Text(context.t('Listings are hidden now; data is removed after 30 days. Log in again to cancel.', 'लिस्टिंग अभी छिप जाएँगी; डेटा 30 दिन बाद हटेगा। रद्द करने के लिए दोबारा लॉग इन करें।')),
          onTap: () async {
            final ok = await showDialog<bool>(context: context, builder: (c) => AlertDialog(title: Text(context.t('Delete account?', 'खाता हटाएँ?')), content: Text(context.t('You can cancel by logging in within 30 days.', '30 दिन के अंदर लॉग इन करके इसे रद्द कर सकते हैं।')),
                actions: [TextButton(onPressed: () => Navigator.pop(c), child: Text(context.t('Keep account', 'खाता रखें'))), FilledButton(style: FilledButton.styleFrom(backgroundColor: Colors.red), onPressed: () => Navigator.pop(c, true), child: Text(context.t('Delete', 'हटाएँ')))]));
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

/// "Hide my profile": takes the user's listings and roommate profile off the site without deleting anything.
class HideProfileTile extends StatefulWidget {
  const HideProfileTile({super.key});
  @override
  State<HideProfileTile> createState() => _HideProfileTileState();
}

class _HideProfileTileState extends State<HideProfileTile> {
  bool busy = false;

  Future<void> change(bool hide) async {
    final app = AppScope.read(context);
    if (hide) {
      final ok = await showDialog<bool>(context: context, builder: (c) => AlertDialog(
        title: Text(context.t('Hide your profile?', 'अपनी प्रोफ़ाइल छिपाएँ?')),
        content: Text(context.t(
          'Your listings and roommate profile will not be shown to anyone. Nothing is deleted: you can still log in, chat and edit, and show them again any time.',
          'आपकी लिस्टिंग और रूममेट प्रोफ़ाइल किसी को नहीं दिखेगी। कुछ भी डिलीट नहीं होगा: आप लॉग इन, चैट और बदलाव कर सकते हैं, और जब चाहें फिर से दिखा सकते हैं।')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: Text(context.t('Cancel', 'रद्द करें'))),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: Text(context.t('Hide', 'छिपाएँ'))),
        ],
      ));
      if (ok != true || !mounted) return;
    }
    setState(() => busy = true);
    try {
      await app.api.patch('me', {'profile_hidden': hide});
      await app.refreshMe();
      if (mounted) {
        toast(context, hide
            ? context.t('Your profile is hidden.', 'आपकी प्रोफ़ाइल छिप गई है।')
            : context.t('Your profile is visible again.', 'आपकी प्रोफ़ाइल फिर से दिख रही है।'));
      }
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final hidden = AppScope.of(context).me?.profileHidden == true;
    return SwitchListTile(
      secondary: Icon(hidden ? Icons.visibility_off_outlined : Icons.visibility_outlined, color: hidden ? Colors.orange.shade800 : null),
      title: Text(context.t('Hide my profile', 'मेरी प्रोफ़ाइल छिपाएँ')),
      subtitle: Text(hidden
          ? context.t('Hidden: your listings and roommate profile are not shown to anyone. Nothing is deleted.', 'छिपी हुई है: आपकी लिस्टिंग और रूममेट प्रोफ़ाइल किसी को नहीं दिख रही। कुछ भी डिलीट नहीं हुआ।')
          : context.t('Take your listings and roommate profile off the site without deleting anything.', 'कुछ भी डिलीट किए बिना अपनी लिस्टिंग और रूममेट प्रोफ़ाइल साइट से हटा दें।')),
      value: hidden,
      onChanged: busy ? null : change,
    );
  }
}
