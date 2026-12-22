import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';

import '../screens/listing_screen.dart';
import '../screens/owner_screens.dart';
import '../state/app_state.dart';

// ignore_for_file: deprecated_member_use
// getToken/onTokenRefresh/deleteToken are deprecated in favour of register()/onRegistered, which yield a
// Firebase Installation ID for FCM "direct send". Our backend uses the HTTP v1 messages:send API, which
// targets registration tokens, so the token API is the correct one here. Revisit when moving to direct send.

/// Firebase Cloud Messaging. Enabled only when the Android build includes google-services.json;
/// otherwise Firebase.initializeApp() fails and the app simply runs without push.
class PushService {
  static bool enabled = false;
  static String? _token;
  static final messengerKey = GlobalKey<ScaffoldMessengerState>();
  static final navigatorKey = GlobalKey<NavigatorState>();

  /// Tapping a "new listing" notification opens that listing.
  static void _openFrom(RemoteMessage m, AppState state) {
    state.refreshCounts();
    final id = m.data['property_id'];
    if (id is String && id.isNotEmpty) {
      navigatorKey.currentState?.push(MaterialPageRoute(builder: (_) => ListingScreen(id: id)));
    } else if (m.data['link'] == '/owner/listings') {
      navigatorKey.currentState?.push(MaterialPageRoute(builder: (_) => const OwnerListingsScreen()));
    }
  }

  static Future<void> init(AppState state) async {
    if (kIsWeb) return; // web build is only used for previews
    try {
      await Firebase.initializeApp();
    } catch (_) {
      return; // not configured
    }
    enabled = true;
    final fm = FirebaseMessaging.instance;

    Future<void> register() async {
      if (!state.signedIn) return;
      final settings = await fm.requestPermission(); // Android 13+ runtime prompt
      if (settings.authorizationStatus == AuthorizationStatus.denied) return;
      _token = await fm.getToken();
      if (_token != null) await state.api.post('devices', {'token': _token, 'platform': 'android'});
    }

    state.onSignedIn = register;
    state.beforeSignOut = () async {
      if (_token != null) await state.api.delete('devices', {'token': _token});
      await fm.deleteToken();
      _token = null;
    };
    fm.onTokenRefresh.listen((t) async {
      _token = t;
      if (state.signedIn) await state.api.post('devices', {'token': t, 'platform': 'android'});
    });
    // App in foreground: the OS doesn't show the notification, so show a snackbar and refresh badges.
    FirebaseMessaging.onMessage.listen((m) {
      state.refreshCounts();
      final n = m.notification;
      if (n != null) messengerKey.currentState?.showSnackBar(SnackBar(content: Text('${n.title ?? ''}\n${n.body ?? ''}'.trim()), behavior: SnackBarBehavior.floating));
    });
    FirebaseMessaging.onMessageOpenedApp.listen((m) => _openFrom(m, state));
    // App was closed and opened by tapping the notification.
    final first = await fm.getInitialMessage();
    if (first != null) WidgetsBinding.instance.addPostFrameCallback((_) => _openFrom(first, state));
    unawaited(register());
  }
}
