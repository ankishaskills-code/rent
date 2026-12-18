import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/config.dart';
import '../services/app_update.dart';

import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import '../widgets/suggestion_box.dart';
import 'activity_screens.dart';
import 'alerts_screen.dart';
import 'login_screen.dart';
import 'owner_screens.dart';
import 'post_entry_screen.dart';
import 'roommate_screen.dart';
import 'help_screen.dart';
import 'settings_screen.dart';

class ProfileScreen extends StatelessWidget {
  const ProfileScreen({super.key});
  @override
  Widget build(BuildContext context) {
    final app = AppScope.of(context);
    if (!app.signedIn) return LoginScreen(reason: context.t('Log in to chat with owners, save places and manage listings.', 'मालिकों से चैट, जगहें सेव करने और लिस्टिंग संभालने के लिए लॉग इन करें।'));
    final me = app.me!;
    void go(Widget w) => Navigator.push(context, MaterialPageRoute(builder: (_) => w)).then((_) => app.refreshCounts());
    Widget item(IconData i, String t, Widget page, {int badge = 0}) => ListTile(
          leading: Icon(i, color: Brand.teal), title: Text(t),
          trailing: Row(mainAxisSize: MainAxisSize.min, children: [if (badge > 0) Badge(label: Text('$badge')), const Icon(Icons.chevron_right)]),
          onTap: () => go(page));
    return Scaffold(
      appBar: AppBar(title: Text(context.t('My account', 'मेरा खाता'))),
      body: ListView(children: [
        ListTile(
          leading: CircleAvatar(radius: 24, backgroundColor: Brand.tealLight, child: Text((me.name ?? 'U').characters.first, style: const TextStyle(color: Brand.teal, fontWeight: FontWeight.bold))),
          title: Text(me.name ?? context.t('User', 'उपयोगकर्ता'), style: const TextStyle(fontWeight: FontWeight.bold)),
          subtitle: Text('+${me.phone} · ${me.rolesText(context.hi)}${me.verificationStatus == 'verified' ? context.t(' · verified', ' · सत्यापित') : ''}'),
        ),
        ListTile(leading: const Icon(Icons.translate, color: Brand.teal), title: Text(context.t('Language', 'भाषा')), trailing: const LanguageSwitch()),
        const Divider(),
        item(Icons.chat_bubble_outline, context.t('Messages', 'संदेश'), const MessagesScreen(), badge: app.unreadMessages),
        item(Icons.notifications_none, context.t('Notifications', 'सूचनाएँ'), const NotificationsScreen(), badge: app.unreadNotifications),
        item(Icons.notifications_active_outlined, context.t('My alerts', 'मेरे अलर्ट'), const AlertsScreen()),
        item(Icons.event_outlined, context.t('My visits', 'मेरी विज़िट'), const VisitsScreen(owner: false)),
        // Owners (including renters who later listed a property) don't see roommate matching: keeps the menu simple.
        if (!me.isOwner) item(Icons.person_add_alt, context.t('Roommates', 'रूममेट'), const RoommateScreen()),
        if (me.isOwner) ...[
          Padding(padding: EdgeInsets.fromLTRB(16, 16, 16, 4), child: Text(context.t('OWNER', 'मालिक'), style: TextStyle(color: Brand.muted, fontWeight: FontWeight.bold, fontSize: 12))),
          item(Icons.apartment, context.t('My listings', 'मेरी लिस्टिंग'), const OwnerListingsScreen()),
          item(Icons.question_answer_outlined, context.t('Enquiries', 'पूछताछ'), const OwnerEnquiriesScreen()),
          item(Icons.event_available_outlined, context.t('Visit requests', 'विज़िट अनुरोध'), const VisitsScreen(owner: true)),
        ],
        if (me.isAdmin) ...[
          Padding(padding: EdgeInsets.fromLTRB(16, 16, 16, 4), child: Text(context.t('ADMIN', 'एडमिन'), style: TextStyle(color: Brand.muted, fontWeight: FontWeight.bold, fontSize: 12))),
          ListTile(
            leading: const Icon(Icons.admin_panel_settings_outlined, color: Brand.teal),
            title: Text(context.t('Admin panel', 'एडमिन पैनल')),
            subtitle: Text(context.t('Opens on the website. Log in there with this number.', 'वेबसाइट पर खुलेगा। वहाँ इसी नंबर से लॉग इन करें।')),
            trailing: const Icon(Icons.open_in_new),
            onTap: () => launchUrl(Uri.parse('${AppConfig.siteUrl}/admin'), mode: LaunchMode.externalApplication),
          ),
        ],
        if (!me.isOwner)
          ListTile(
            leading: const Icon(Icons.add_home_outlined, color: Brand.muted),
            title: Text(context.t('Own a place too? List it free', 'आपकी भी कोई जगह है? मुफ़्त में लिस्ट करें'), style: TextStyle(color: Brand.muted)),
            onTap: () => go(const PostEntryScreen()),
          ),
        const Divider(),
        item(Icons.settings_outlined, context.t('Settings & privacy', 'सेटिंग्स और प्राइवेसी'), const SettingsScreen()),
        item(Icons.support_agent, context.t('Help & contact us', 'मदद और संपर्क'), const HelpScreen()),
        ListTile(
          leading: const Icon(Icons.lightbulb_outline, color: Brand.teal),
          title: Text(context.t('Suggestion box', 'सुझाव पेटी')),
          subtitle: Text(context.t('Tell us how we can do better', 'बताइए हम क्या बेहतर करें')),
          trailing: const Icon(Icons.chevron_right),
          onTap: () => SuggestionSheet.open(context, source: 'app_account'),
        ),
        if (app.updateChecker != null) const UpdateTile(),
        ListTile(leading: const Icon(Icons.logout, color: Colors.red), title: Text(context.t('Log out', 'लॉग आउट'), style: TextStyle(color: Colors.red)), onTap: () => app.logout()),
      ]),
    );
  }
}

/// "App version 1.0.x · Check for update": the user can ask any time instead of waiting for the message.
class UpdateTile extends StatefulWidget {
  const UpdateTile({super.key});
  @override
  State<UpdateTile> createState() => _UpdateTileState();
}

class _UpdateTileState extends State<UpdateTile> {
  String? _version;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    AppScope.read(context).updateChecker?.installedVersion().then((v) { if (mounted) setState(() => _version = v); }).catchError((_) {});
  }

  Future<void> _check() async {
    final checker = AppScope.read(context).updateChecker;
    if (checker == null || _busy) return;
    setState(() => _busy = true);
    final u = await checker.check(ignoreLater: true);
    if (!mounted) return;
    setState(() => _busy = false);
    if (u != null) {
      await AppUpdateChecker.show(context, u, checker);
    } else if (checker.lastFailed) {
      toast(context, context.t('Could not check. Please check your internet and try again.', 'जाँच नहीं हो पाई। इंटरनेट देखें और फिर कोशिश करें।'), error: true);
    } else {
      toast(context, context.t('You have the latest version', 'आपके पास सबसे नया वर्ज़न है'));
    }
  }

  @override
  Widget build(BuildContext context) => ListTile(
        leading: const Icon(Icons.system_update, color: Brand.teal),
        title: Text(context.t('Check for update', 'अपडेट जाँचें')),
        subtitle: _version == null ? null : Text(context.t('App version $_version', 'ऐप वर्ज़न $_version')),
        trailing: _busy ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2)) : const Icon(Icons.chevron_right),
        onTap: _check,
      );
}
