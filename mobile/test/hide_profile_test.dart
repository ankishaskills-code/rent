import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/screens/settings_screen.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('Hide my profile asks first, then hides; turning it off shows it again', (t) async {
    t.view.physicalSize = const Size(1440, 2800);
    t.view.devicePixelRatio = 2;
    addTearDown(t.view.reset);
    var hidden = false;
    final be = FakeBackend()
      ..on('GET me', (_) => (200, {'data': {'id': 1, 'name': 'Ravi', 'phone': '919876543210', 'roles': ['owner'], 'profile_hidden': hidden}}))
      ..on('GET me/notification-preferences', (_) => (200, {'data': []}))
      ..on('PATCH me', (r) { hidden = (jsonDecode(r.body) as Map)['profile_hidden'] == true; return (200, {'data': {}}); });
    final state = AppState(Api(client: be.client));
    await state.api.setToken('1|tok');
    await state.refreshMe();
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const SettingsScreen())));
    await t.pumpAndSettle();

    expect(find.text('Hide my profile'), findsOneWidget);
    await t.tap(find.byType(Switch).last);
    await t.pumpAndSettle();
    expect(find.text('Hide your profile?'), findsOneWidget);
    await t.tap(find.text('Cancel'));
    await t.pumpAndSettle();
    expect(be.requests.where((r) => r.method == 'PATCH'), isEmpty);

    await t.tap(find.byType(Switch).last);
    await t.pumpAndSettle();
    await t.tap(find.text('Hide'));
    await t.pumpAndSettle();
    expect(hidden, isTrue);
    expect(find.textContaining('Hidden: your listings'), findsOneWidget);

    await t.tap(find.byType(Switch).last);
    await t.pumpAndSettle();
    expect(hidden, isFalse);
    expect(find.textContaining('Take your listings'), findsOneWidget);
  });
}
