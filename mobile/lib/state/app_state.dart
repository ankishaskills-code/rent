import 'dart:math';

import 'package:flutter/widgets.dart';

import '../core/api.dart';
import '../core/models.dart';
import '../services/app_update.dart';
import '../services/phone_auth.dart';

/// App-wide session state: API client, signed-in user and badge counts.
class AppState extends ChangeNotifier {
  AppState(this.api) {
    api.onUnauthorized = () {
      me = null;
      notifyListeners();
    };
  }
  final Api api;
  Me? me;
  int unreadMessages = 0;
  int unreadNotifications = 0;
  bool ready = false;

  /// App language: false = English, true = Hindi (हिंदी). Saved on the phone.
  bool hindi = false;
  /// False until the person has picked a language once (we ask on first launch).
  bool langChosen = true;

  Future<void> setHindi(bool v) async {
    hindi = v;
    langChosen = true;
    notifyListeners();
    await api.setPref('rm_lang', v ? 'hi' : 'en');
  }

  /// 'server' (our OTP by SMS) or 'firebase' (Firebase sends the SMS). Comes from GET /config.
  String phoneProvider = 'server';
  /// Firebase login in the app uses our "I'm not a robot" page (server setting APP_PHONE_CHECK).
  bool webPhoneCheck = true;
  /// Set in main(); tests leave it null so no network check runs.
  AppUpdateChecker? updateChecker;
  /// Tests replace the in-app web page (a WebView can't run in widget tests).
  Future<String?> Function(BuildContext context, String phone10)? openWebCheck;
  /// Set when Firebase is configured in this build (google-services.json present).
  PhoneVerifier? phoneVerifier;

  bool get signedIn => me != null;

  /// Set in main() to count app users for the admin dashboard; tests leave it null so nothing is sent.
  Future<String> Function()? appVersion;

  /// Once a day, send a random id kept on this phone (no name or number) so admins can see installs and daily users.
  Future<void> countVisit() async {
    final version = appVersion;
    if (version == null) return;
    try {
      final today = DateTime.now().toIso8601String().substring(0, 10);
      if (await api.pref('rm_vday') == today) return;
      var id = await api.pref('rm_install');
      if (id == null || !RegExp(r'^[a-f0-9]{32}$').hasMatch(id)) {
        final r = Random.secure();
        id = List.generate(16, (_) => r.nextInt(256).toRadixString(16).padLeft(2, '0')).join();
        await api.setPref('rm_install', id);
      }
      await api.post('track', {'channel': 'app', 'id': id, 'app_version': await version()});
      await api.setPref('rm_vday', today);
    } catch (_) {/* counting must never get in the way */}
  }

  Future<void> init() async {
    await api.load();
    final lang = await api.pref('rm_lang');
    hindi = lang == 'hi';
    langChosen = lang != null;
    await loadAuthConfig();
    if (api.hasToken) await refreshMe();
    ready = true;
    notifyListeners();
    countVisit();
  }

  Future<void> refreshMe() async {
    try {
      me = Me.from(Map<String, dynamic>.from((await api.get('me'))['data']));
      await refreshCounts();
    } on ApiException catch (e) {
      if (e.status == 401 || e.status == 403) me = null;
    }
    notifyListeners();
  }

  Future<void> refreshCounts() async {
    if (!api.hasToken) return;
    try {
      final d = (await api.get('dashboard'))['data'];
      unreadMessages = d['unread_messages'] ?? 0;
      unreadNotifications = d['unread_notifications'] ?? 0;
      notifyListeners();
    } catch (_) {}
  }

  Future<void> loadAuthConfig() async {
    try {
      final d = (await api.get('config'))['data'];
      phoneProvider = (d['auth']?['phone_provider'] as String?) ?? 'server';
      webPhoneCheck = d['auth']?['app_phone_check'] != 'native';
    } catch (_) {/* offline: keep the default; login will report the error */}
  }

  /// Logs in with a Firebase ID token. Returns false when this is a new number and
  /// we still need the user's name and role (call again with them, same token).
  Future<bool> firebaseLogin(String idToken, {String? name, String? role, String? signupAs}) async {
    final r = await api.post('auth/firebase', {'id_token': idToken, 'device_name': 'Android app', 'name': ?name, 'role': ?role, 'signup_as': ?signupAs});
    if (r['needs_signup'] == true) return false;
    await _signedIn(r);
    return true;
  }

  Future<void> _signedIn(dynamic r) async {
    await api.setToken(r['token'] as String);
    me = Me.from(Map<String, dynamic>.from(r['user']));
    notifyListeners();
    await refreshCounts();
    onSignedIn?.call();
  }

  Future<Map<String, dynamic>> sendOtp(String phone) async => Map<String, dynamic>.from(await api.post('auth/otp/send', {'phone': phone}));

  Future<void> verifyOtp(String phone, String code, {String? name, String? role, String? signupAs}) async {
    final r = await api.post('auth/otp/verify', {
      'phone': phone, 'code': code, 'device_name': 'Android app',
      'name': ?name,
      'role': ?role,
      'signup_as': ?signupAs,
    });
    await _signedIn(r);
  }

  /// Hook for push registration (set by the push service).
  Future<void> Function()? onSignedIn;
  Future<void> Function()? beforeSignOut;

  Future<void> logout() async {
    try {
      await beforeSignOut?.call();
      await api.post('auth/logout');
    } catch (_) {}
    await api.setToken(null);
    me = null;
    unreadMessages = unreadNotifications = 0;
    notifyListeners();
  }
}

class AppScope extends InheritedNotifier<AppState> {
  const AppScope({super.key, required AppState state, required super.child}) : super(notifier: state);
  static AppState of(BuildContext context) => context.dependOnInheritedWidgetOfExactType<AppScope>()!.notifier!;
  static AppState read(BuildContext context) => context.getInheritedWidgetOfExactType<AppScope>()!.notifier!;
}

/// `context.t('English', 'हिंदी')` — the text in the app's current language (rebuilds when it changes).
extension Tx on BuildContext {
  /// English when there is no app state above (e.g. a widget shown on its own in a test).
  bool get hi => dependOnInheritedWidgetOfExactType<AppScope>()?.notifier?.hindi ?? false;
  String t(String en, String hi) => this.hi ? hi : en;
  /// A name from the server in the current language (Hindi when we have it).
  String nm(String en, String? hi) => this.hi && hi != null && hi.isNotEmpty ? hi : en;
}
