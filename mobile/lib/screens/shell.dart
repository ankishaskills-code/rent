import 'package:flutter/material.dart';

import '../services/app_update.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import 'activity_screens.dart';
import 'home_screen.dart';
import 'login_screen.dart';
import 'post_entry_screen.dart';
import 'profile_screen.dart';
import 'saved_screen.dart';
import 'search_screen.dart';

/// Bottom navigation: Home · Search · Post (owners and guests) or Chats (renters) · Saved · Profile.
class Shell extends StatefulWidget {
  const Shell({super.key});
  static void goTo(BuildContext context, int tab) => context.findAncestorStateOfType<_ShellState>()?.setTab(tab);
  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> with WidgetsBindingObserver {
  int _tab = 0;
  DateTime? _lastUpdateCheck;
  final _searchKey = GlobalKey<SearchScreenState>();
  void setTab(int i) => setState(() => _tab = i);

  @override
  void initState() {
    super.initState();
    // Offer a newer app version (the app is installed from the website, so nothing else tells users).
    WidgetsBinding.instance.addObserver(this);
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      // First launch: ask English or Hindi before anything else.
      if (!AppScope.read(context).langChosen) await askLanguage(context);
      _checkForUpdate(fresh: true);
    });
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  /// Most people don't close the app, they switch back to it — so check again every time it comes
  /// back to the screen (at most once a minute, so quick switches don't spam the website).
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state != AppLifecycleState.resumed) return;
    final last = _lastUpdateCheck;
    if (last == null || DateTime.now().difference(last) > const Duration(minutes: 1)) _checkForUpdate();
  }

  bool _checking = false;
  Future<void> _checkForUpdate({bool fresh = false}) async {
    if (_checking || !mounted) return;
    _checking = true;
    _lastUpdateCheck = DateTime.now();
    try {
      final checker = AppScope.read(context).updateChecker;
      final update = await checker?.check(ignoreLater: fresh);
      if (update != null && mounted) await AppUpdateChecker.show(context, update, checker!);
    } finally {
      _checking = false;
    }
  }

  @override
  Widget build(BuildContext context) {
    final app = AppScope.of(context);
    // A renter has nothing to post: their third tab is their chats with owners instead.
    final renter = app.signedIn && !app.me!.isOwner && !app.me!.isAdmin;
    final pages = [
      HomeScreen(onSearch: (filters) { setState(() => _tab = 1); _searchKey.currentState?.apply(filters); }),
      SearchScreen(key: _searchKey),
      // Keyed on the unread count so the list reloads when a new message arrives.
      renter ? MessagesScreen(key: ValueKey('chats-${app.unreadMessages}')) : const PostEntryScreen(),
      app.signedIn ? const SavedScreen() : LoginScreen(reason: context.t('Log in to see your saved places.', 'अपनी सेव की गई जगहें देखने के लिए लॉग इन करें।')),
      const ProfileScreen(),
    ];
    return Scaffold(
      body: IndexedStack(index: _tab, children: pages),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _tab,
        onDestinationSelected: (i) { setState(() => _tab = i); if (app.signedIn) app.refreshCounts(); },
        destinations: [
          NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home), label: context.t('Home', 'होम')),
          NavigationDestination(icon: Icon(Icons.search), label: context.t('Search', 'खोजें')),
          renter
              ? NavigationDestination(
                  icon: Badge(isLabelVisible: app.unreadMessages > 0, label: Text('${app.unreadMessages}'), child: const Icon(Icons.chat_bubble_outline)),
                  selectedIcon: const Icon(Icons.chat_bubble), label: context.t('Chats', 'चैट'))
              : NavigationDestination(icon: Icon(Icons.add_circle_outline), selectedIcon: Icon(Icons.add_circle), label: context.t('Post', 'पोस्ट')),
          NavigationDestination(icon: Icon(Icons.favorite_border), selectedIcon: Icon(Icons.favorite), label: context.t('Saved', 'सेव')),
          NavigationDestination(
            icon: Badge(isLabelVisible: (renter ? 0 : app.unreadMessages) + app.unreadNotifications > 0, label: Text('${(renter ? 0 : app.unreadMessages) + app.unreadNotifications}'), child: const Icon(Icons.person_outline)),
            selectedIcon: const Icon(Icons.person), label: context.t('Profile', 'प्रोफ़ाइल')),
        ],
      ),
    );
  }
}
