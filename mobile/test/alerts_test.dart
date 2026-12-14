import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/models.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/screens/alerts_screen.dart';
import 'package:rentmatch/screens/search_screen.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

Widget host(AppState s, Widget child) => AppScope(state: s, child: MaterialApp(theme: buildTheme(), home: Scaffold(body: child)));

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('Notify me saves the current search as an alert', (t) async {
    final be = FakeBackend()
      ..on('GET cities/lakhimpur-kheri/localities', (_) => (200, {'data': []}))
      ..on('GET amenities', (_) => (200, {'data': []}))
      ..on('GET properties', (_) => (200, page([card()])))
      ..on('POST me/alerts', (_) => (201, {'message': 'Alert saved. We will notify you when a matching listing goes live.'}));
    final state = AppState(Api(client: be.client))
      ..me = Me.from({'id': 7, 'name': 'Neha', 'phone': '919839077777', 'email': null, 'roles': ['tenant'], 'owner_profile': null});
    final key = GlobalKey<SearchScreenState>();
    await t.pumpWidget(host(state, SearchScreen(key: key)));
    await t.pumpAndSettle();

    key.currentState!.apply({'bhk': [2], 'max_rent': 9000, 'sort': 'latest'});
    await t.pumpAndSettle();
    await t.tap(find.text('Notify me'));
    await t.pumpAndSettle();

    final sent = jsonDecode(be.requests.lastWhere((r) => r.url.path.endsWith('me/alerts')).body) as Map;
    expect(sent, {'city': 'lakhimpur-kheri', 'bhk': [2], 'max_rent': 9000});
    expect(find.textContaining('Alert saved'), findsOneWidget);
  });

  testWidgets('My alerts lists, pauses and shows counts', (t) async {
    var active = true;
    final be = FakeBackend()
      ..on('GET me/alerts', (_) => (200, {'data': [{'id': 3, 'label': '2 BHK · up to ₹9,000', 'is_active': active, 'sent_count': 2}], 'meta': {'max': 5}}))
      ..on('PATCH me/alerts/3', (r) { active = (jsonDecode(r.body) as Map)['is_active'] as bool; return (200, {'data': {}}); });
    final state = AppState(Api(client: be.client));
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const AlertsScreen())));
    await t.pumpAndSettle();

    expect(find.text('2 BHK · up to ₹9,000'), findsOneWidget);
    expect(find.text('On · 2 new listings sent'), findsOneWidget);
    await t.tap(find.byType(Switch));
    await t.pumpAndSettle();
    expect(active, isFalse);
    expect(find.text('Paused · 2 new listings sent'), findsOneWidget);
  });
}
