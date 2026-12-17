import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/screens/login_screen.dart';
import 'package:rentmatch/screens/search_screen.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

Widget host(AppState s, Widget child) => AppScope(state: s, child: MaterialApp(theme: buildTheme(), home: Scaffold(body: child)));

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('OTP sign-up: phone → code → name & role → signed in', (t) async {
    final be = FakeBackend()
      ..on('POST auth/otp/send', (_) => (200, {'message': 'OTP sent.', 'expires_in': 300, 'resend_in': 60, 'is_registered': false}))
      ..on('POST auth/otp/verify', (r) => (201, {'token': '7|tok', 'is_new_user': true, 'user': {'id': 7, 'name': 'Neha Singh', 'phone': '919839077777', 'email': null, 'roles': ['tenant'], 'owner_profile': null}}))
      ..on('GET dashboard', (_) => (200, {'data': {'unread_messages': 2, 'unread_notifications': 1}}));
    // A real phone-sized screen so the whole sign-up form is laid out.
    t.view.physicalSize = const Size(1080, 2400);
    t.view.devicePixelRatio = 3;
    addTearDown(t.view.reset);
    final state = AppState(Api(client: be.client));
    await t.pumpWidget(host(state, const LoginScreen()));

    expect(find.text('Send code'), findsOneWidget);
    await t.enterText(find.byType(TextField), '9839077777');
    await t.pump();
    await t.tap(find.text('Send code'));
    await t.pumpAndSettle();

    expect(find.text('Create your account'), findsOneWidget);
    await t.enterText(find.widgetWithText(TextField, '6-digit code'), '123456');
    await t.enterText(find.widgetWithText(TextField, 'Your name'), 'Neha Singh');
    await t.tap(find.text('I give my home / rooms on rent'));
    await t.pump();
    await t.scrollUntilVisible(find.text('Create account'), 200, scrollable: find.byType(Scrollable).first);
    await t.tap(find.text('Create account'));
    await t.pumpAndSettle();
    // One more check of the chosen account type, in English and Hindi.
    expect(find.text('Account to give your property on rent'), findsOneWidget);
    expect(find.text('अपनी प्रॉपर्टी किराये पर देने का खाता'), findsOneWidget);
    expect(state.signedIn, isFalse);
    await t.tap(find.text('Yes, create / हाँ, बनाएँ'));
    await t.pumpAndSettle();

    expect(state.signedIn, isTrue);
    expect(state.me!.name, 'Neha Singh');
    expect(state.unreadMessages, 2);
    final verify = be.requests.firstWhere((r) => r.url.path.endsWith('otp/verify'));
    expect(verify.body, contains('"role":"owner"'));
    expect(verify.body, contains('"phone":"9839077777"'));
    expect(await const FlutterSecureStorage().read(key: 'rm_token'), '7|tok');
  });

  testWidgets('Search lists results, shows count and applies filters', (t) async {
    final be = FakeBackend()
      ..on('GET cities/lakhimpur-kheri/localities', (_) => (200, {'data': [{'id': 1, 'name': 'Kashi Nagar', 'name_hi': null, 'slug': 'kashi-nagar', 'is_popular': true}]}))
      ..on('GET amenities', (_) => (200, {'data': []}))
      ..on('GET properties', (r) => (200, r.url.queryParameters['category'] == 'pg'
          ? page([card(id: '01bbbbbbbbbbbbbbbbbbbbbbbb', title: 'Girls PG with meals', beds: {'total': 8, 'available': 2, 'status': 'available'})])
          : page([card(), card(id: '01cccccccccccccccccccccccc', title: 'Room near station')], total: 2)));
    final state = AppState(Api(client: be.client));
    final key = GlobalKey<SearchScreenState>();
    await t.pumpWidget(host(state, SearchScreen(key: key)));
    await t.pumpAndSettle();

    expect(find.text('2 listings'), findsOneWidget);
    expect(find.text('2 BHK flat in Kashi Nagar'), findsOneWidget);
    expect(find.text('Featured'), findsWidgets);

    key.currentState!.apply({'category': 'pg'});
    await t.pumpAndSettle();
    expect(find.text('Girls PG with meals'), findsOneWidget);
    expect(find.text('2 beds free'), findsOneWidget);
    expect(be.requests.last.url.queryParameters['category'], 'pg');
    expect(be.requests.last.url.queryParameters['city'], 'lakhimpur-kheri');
  });

  testWidgets('Search shows an empty state with a clear-filters action', (t) async {
    final be = FakeBackend()
      ..on('GET cities/lakhimpur-kheri/localities', (_) => (200, {'data': []}))
      ..on('GET amenities', (_) => (200, {'data': []}))
      ..on('GET properties', (_) => (200, page([], total: 0)));
    await t.pumpWidget(host(AppState(Api(client: be.client)), const SearchScreen()));
    await t.pumpAndSettle();
    expect(find.text('No listings match'), findsOneWidget);
    expect(find.text('Clear filters'), findsOneWidget);
  });
}
