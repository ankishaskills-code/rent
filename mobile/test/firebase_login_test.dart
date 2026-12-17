import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/screens/login_screen.dart';
import 'package:rentmatch/services/phone_auth.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

class FakeVerifier implements PhoneVerifier {
  FakeVerifier({this.autoToken});
  final String? autoToken;
  String? sentTo;
  @override
  Future<void> sendCode(String phone10, {required void Function(String idToken) onAutoVerified}) async {
    sentTo = phone10;
    if (autoToken != null) onAutoVerified(autoToken!);
  }

  @override
  Future<String> confirm(String code) async {
    if (code != '123456') throw PhoneAuthError('That code is not correct. Please check and try again.');
    return 'fb-token';
  }
}

/// Firebase that never answers until the test says so.
class HangingVerifier implements PhoneVerifier {
  final sends = <String, Completer<void>>{};
  @override
  Future<void> sendCode(String phone10, {required void Function(String idToken) onAutoVerified}) {
    final c = Completer<void>();
    sends[phone10] = c;
    return c.future;
  }

  @override
  Future<String> confirm(String code) async => 'fb-token';
}

const user = {'id': 7, 'name': 'Neha Singh', 'phone': '919839077777', 'email': null, 'roles': ['owner'], 'owner_profile': null};

Future<AppState> pump(WidgetTester t, FakeBackend be, PhoneVerifier v) async {
  t.view.physicalSize = const Size(1080, 2400);
  t.view.devicePixelRatio = 3;
  addTearDown(t.view.reset);
  final state = AppState(Api(client: be.client))..phoneProvider = 'firebase'..webPhoneCheck = false..phoneVerifier = v;
  await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const Scaffold(body: LoginScreen()))));
  await t.enterText(find.byType(TextField), '9839077777');
  await t.pump();
  await t.tap(find.text('Send code'));
  await t.pumpAndSettle();
  return state;
}

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('Firebase: wrong code, right code, new user gives name and role, signed in', (t) async {
    final bodies = <String>[];
    final be = FakeBackend()
      ..on('POST auth/firebase', (r) {
        bodies.add(r.body);
        return r.body.contains('"name"') ? (201, {'token': '7|tok', 'is_new_user': true, 'user': user}) : (200, {'needs_signup': true, 'phone': '+919839077777'});
      })
      ..on('GET dashboard', (_) => (200, {'data': {'unread_messages': 0, 'unread_notifications': 0}}));
    final v = FakeVerifier();
    final state = await pump(t, be, v);

    expect(v.sentTo, '9839077777');
    expect(be.requests.where((r) => r.url.path.contains('otp')), isEmpty, reason: 'server OTP is not used');
    // Six digits are checked straight away (no button tap needed), as with SMS autofill.
    await t.enterText(find.widgetWithText(TextField, '6-digit code'), '000000');
    await t.pumpAndSettle();
    expect(find.text('That code is not correct. Please check and try again.'), findsOneWidget);

    // Six digits are checked straight away (no button tap needed), as with SMS autofill.
    await t.enterText(find.widgetWithText(TextField, '6-digit code'), '123456');
    await t.pumpAndSettle();
    expect(find.text('Create your account'), findsOneWidget);
    expect(find.text('+91 9839077777 is verified. Tell us a little about you.'), findsOneWidget);
    expect(state.signedIn, isFalse);

    await t.enterText(find.widgetWithText(TextField, 'Your name'), 'Neha Singh');
    await t.tap(find.text('I give my home / rooms on rent'));
    await t.pump();
    await t.tap(find.text('Create account'));
    await t.pumpAndSettle();
    // One more check of the chosen account type, in English and Hindi.
    expect(find.text('Account to give your property on rent'), findsOneWidget);
    expect(find.text('अपनी प्रॉपर्टी किराये पर देने का खाता'), findsOneWidget);
    expect(state.signedIn, isFalse);
    await t.tap(find.text('Yes, create / हाँ, बनाएँ'));
    await t.pumpAndSettle();

    expect(state.signedIn, isTrue);
    expect(bodies.last, contains('"id_token":"fb-token"'));
    expect(bodies.last, contains('"role":"owner"'));
    expect(await const FlutterSecureStorage().read(key: 'rm_token'), '7|tok');
  });

  testWidgets('Firebase: SMS read automatically signs in an existing user', (t) async {
    final be = FakeBackend()
      ..on('POST auth/firebase', (_) => (200, {'token': '8|tok', 'is_new_user': false, 'user': user}))
      ..on('GET dashboard', (_) => (200, {'data': {'unread_messages': 0, 'unread_notifications': 0}}));
    final state = await pump(t, be, FakeVerifier(autoToken: 'auto-token'));
    expect(state.signedIn, isTrue);
    expect(be.requests.where((r) => r.url.path.endsWith('auth/firebase')).single.body, contains('auto-token'));
  });

  testWidgets('Stuck on Sending: Cancel and Back stop it, a late answer is ignored, a new number can be sent', (t) async {
    t.view.physicalSize = const Size(1080, 2400);
    t.view.devicePixelRatio = 3;
    addTearDown(t.view.reset);
    final v = HangingVerifier();
    final state = AppState(Api(client: FakeBackend().client))..phoneProvider = 'firebase'..webPhoneCheck = false..phoneVerifier = v;
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const Scaffold(body: LoginScreen()))));
    await t.enterText(find.byType(TextField), '9839077777');
    await t.pump();
    await t.tap(find.text('Send code'));
    await t.pump(const Duration(seconds: 3));
    expect(find.text('Sending… 3s'), findsOneWidget);

    // Cancel button
    await t.tap(find.text('Cancel'));
    await t.pump();
    expect(find.text('Send code'), findsOneWidget);
    expect(find.text('Cancel'), findsNothing);

    // The cancelled request answers late: must not jump to the code screen.
    v.sends['9839077777']!.complete();
    await t.pump();
    expect(find.text('Enter the code'), findsNothing);

    // New number, send again, then the phone's Back button cancels it too.
    await t.enterText(find.byType(TextField), '9839088888');
    await t.pump();
    await t.tap(find.text('Send code'));
    await t.pump(const Duration(seconds: 1));
    expect(v.sends.keys, contains('9839088888'));
    await t.binding.handlePopRoute();
    await t.pump();
    expect(find.text('Send code'), findsOneWidget);

    // Send once more and let it succeed: the code screen appears; Back returns to the number box.
    await t.tap(find.text('Send code'));
    await t.pump();
    v.sends['9839088888']!.complete();
    await t.pump();
    expect(find.text('Enter the code'), findsOneWidget);
    await t.binding.handlePopRoute();
    await t.pump();
    expect(find.text('Log in or sign up'), findsOneWidget);
    await t.pump(const Duration(seconds: 61)); // let the resend cooldown timer finish
  });

  testWidgets('Firebase required but not set up in this build shows a clear message', (t) async {
    final be = FakeBackend();
    final state = AppState(Api(client: be.client))..phoneProvider = 'firebase'..webPhoneCheck = false;
    t.view.physicalSize = const Size(1080, 2400);
    addTearDown(t.view.reset);
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const Scaffold(body: LoginScreen()))));
    await t.enterText(find.byType(TextField), '9839077777');
    await t.pump();
    await t.tap(find.text('Send code'));
    await t.pumpAndSettle();
    expect(find.textContaining('Login is not set up in this version of the app'), findsOneWidget);
    expect(be.requests, isEmpty);
  });

  testWidgets('By default the app uses the tick-box page, not Google\'s native check', (t) async {
    final be = FakeBackend()
      ..on('POST auth/firebase', (_) => (200, {'token': '7|tok', 'is_new_user': false, 'user': user}))
      ..on('GET dashboard', (_) => (200, {'data': {'unread_messages': 0, 'unread_notifications': 0}}));
    final v = FakeVerifier();
    String? pageFor;
    final state = AppState(Api(client: be.client))
      ..phoneProvider = 'firebase'
      ..phoneVerifier = v
      ..openWebCheck = (_, phone) async { pageFor = phone; return 'web-token'; };
    t.view.physicalSize = const Size(1080, 2400);
    addTearDown(t.view.reset);
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const Scaffold(body: LoginScreen()))));
    await t.enterText(find.byType(TextField), '9839077777');
    await t.pump();
    await t.tap(find.text('Send code'));
    await t.pumpAndSettle();
    expect(pageFor, '9839077777');
    expect(v.sentTo, isNull, reason: 'native check not used');
    expect(be.requests.singleWhere((r) => r.url.path.endsWith('auth/firebase')).body, contains('web-token'));
    expect(state.me?.name, 'Neha Singh');
  });
}
