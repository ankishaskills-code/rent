import 'package:flutter/widgets.dart';

import '../core/api.dart';
import '../core/models.dart';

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

  bool get signedIn => me != null;

  Future<void> init() async {
    await api.load();
    if (api.hasToken) await refreshMe();
    ready = true;
    notifyListeners();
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

  Future<Map<String, dynamic>> sendOtp(String phone) async => Map<String, dynamic>.from(await api.post('auth/otp/send', {'phone': phone}));

  Future<void> verifyOtp(String phone, String code, {String? name, String? role}) async {
    final r = await api.post('auth/otp/verify', {
      'phone': phone, 'code': code, 'device_name': 'Android app',
      'name': ?name,
      'role': ?role,
    });
    await api.setToken(r['token'] as String);
    me = Me.from(Map<String, dynamic>.from(r['user']));
    notifyListeners();
    await refreshCounts();
    onSignedIn?.call();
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
