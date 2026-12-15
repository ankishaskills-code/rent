import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/config.dart';

import '../core/theme.dart';
import '../state/app_state.dart';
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
    if (!app.signedIn) return const LoginScreen(reason: 'Log in to chat with owners, save places and manage listings.');
    final me = app.me!;
    void go(Widget w) => Navigator.push(context, MaterialPageRoute(builder: (_) => w)).then((_) => app.refreshCounts());
    Widget item(IconData i, String t, Widget page, {int badge = 0}) => ListTile(
          leading: Icon(i, color: Brand.teal), title: Text(t),
          trailing: Row(mainAxisSize: MainAxisSize.min, children: [if (badge > 0) Badge(label: Text('$badge')), const Icon(Icons.chevron_right)]),
          onTap: () => go(page));
    return Scaffold(
      appBar: AppBar(title: const Text('My account')),
      body: ListView(children: [
        ListTile(
          leading: CircleAvatar(radius: 24, backgroundColor: Brand.tealLight, child: Text((me.name ?? 'U').characters.first, style: const TextStyle(color: Brand.teal, fontWeight: FontWeight.bold))),
          title: Text(me.name ?? 'User', style: const TextStyle(fontWeight: FontWeight.bold)),
          subtitle: Text('+${me.phone} · ${me.rolesLabel}${me.verificationStatus == 'verified' ? ' · verified' : ''}'),
        ),
        const Divider(),
        item(Icons.chat_bubble_outline, 'Messages', const MessagesScreen(), badge: app.unreadMessages),
        item(Icons.notifications_none, 'Notifications', const NotificationsScreen(), badge: app.unreadNotifications),
        item(Icons.notifications_active_outlined, 'My alerts', const AlertsScreen()),
        item(Icons.event_outlined, 'My visits', const VisitsScreen(owner: false)),
        // Owners don't look for roommates; an account that is also a renter still sees it.
        if (!me.isOwner || me.roles.contains('tenant')) item(Icons.person_add_alt, 'Roommates', const RoommateScreen()),
        if (me.isOwner) ...[
          const Padding(padding: EdgeInsets.fromLTRB(16, 16, 16, 4), child: Text('OWNER', style: TextStyle(color: Brand.muted, fontWeight: FontWeight.bold, fontSize: 12))),
          item(Icons.apartment, 'My listings', const OwnerListingsScreen()),
          item(Icons.question_answer_outlined, 'Enquiries', const OwnerEnquiriesScreen()),
          item(Icons.event_available_outlined, 'Visit requests', const VisitsScreen(owner: true)),
        ],
        if (me.isAdmin) ...[
          const Padding(padding: EdgeInsets.fromLTRB(16, 16, 16, 4), child: Text('ADMIN', style: TextStyle(color: Brand.muted, fontWeight: FontWeight.bold, fontSize: 12))),
          ListTile(
            leading: const Icon(Icons.admin_panel_settings_outlined, color: Brand.teal),
            title: const Text('Admin panel'),
            subtitle: const Text('Opens on the website. Log in there with this number.'),
            trailing: const Icon(Icons.open_in_new),
            onTap: () => launchUrl(Uri.parse('${AppConfig.siteUrl}/admin'), mode: LaunchMode.externalApplication),
          ),
        ],
        if (!me.isOwner)
          ListTile(
            leading: const Icon(Icons.add_home_outlined, color: Brand.muted),
            title: const Text('Own a place too? List it free', style: TextStyle(color: Brand.muted)),
            onTap: () => go(const PostEntryScreen()),
          ),
        const Divider(),
        item(Icons.settings_outlined, 'Settings & privacy', const SettingsScreen()),
        item(Icons.support_agent, 'Help & contact us', const HelpScreen()),
        ListTile(leading: const Icon(Icons.logout, color: Colors.red), title: const Text('Log out', style: TextStyle(color: Colors.red)), onTap: () => app.logout()),
      ]),
    );
  }
}
