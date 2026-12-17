import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/screens/owner_screens.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

Map<String, dynamic> grp(int id, String slug, String name) => {
      'id': id, 'parent_id': null, 'group': slug, 'name': name, 'name_hi': null, 'slug': slug, 'icon': null, 'field_schema': {},
      'children': [{'id': id + 1, 'parent_id': id, 'group': slug, 'name': '$name A', 'name_hi': null, 'slug': '$slug-a', 'icon': null, 'field_schema': {}}],
    };

Future<void> open(WidgetTester t, List<String> roles) async {
  final be = FakeBackend()
    ..on('GET categories', (_) => (200, {'data': [grp(1, 'home', 'Home'), grp(3, 'flat', 'Flat'), grp(5, 'room', 'Room'), grp(7, 'pg', 'PG'), grp(9, 'hostel', 'Hostel'), grp(11, 'coliving', 'Co-living')]}))
    ..on('GET cities/lakhimpur-kheri/localities', (_) => (200, {'data': []}))
    ..on('GET amenities', (_) => (200, {'data': []}))
    ..on('GET config', (_) => (200, {'data': {}}))
    ..on('GET me', (_) => (200, {'data': {'id': 1, 'name': 'A', 'phone': '919800000001', 'email': null, 'roles': roles, 'owner_profile': null}}))
    ..on('GET dashboard', (_) => (200, {'data': {'unread_messages': 0, 'unread_notifications': 0}}));
  final state = AppState(Api(client: be.client));
  await state.api.setToken('1|tok');
  await state.refreshMe();
  t.view.physicalSize = const Size(1600, 4000);
  t.view.devicePixelRatio = 2;
  addTearDown(t.view.reset);
  await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const PostPropertyScreen())));
  await t.pumpAndSettle();
}

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('A PG owner sees PG / hostel / co-living first', (t) async {
    await open(t, ['pg_owner']);
    expect(find.widgetWithText(ChoiceChip, 'PG'), findsOneWidget);
    expect(find.widgetWithText(ChoiceChip, 'Hostel'), findsOneWidget);
    expect(find.widgetWithText(ChoiceChip, 'Home'), findsNothing);
    await t.tap(find.text('List another type'));
    await t.pumpAndSettle();
    expect(find.widgetWithText(ChoiceChip, 'Home'), findsOneWidget);
  });

  testWidgets('A property owner sees home / flat / room first', (t) async {
    await open(t, ['owner']);
    expect(find.widgetWithText(ChoiceChip, 'Flat'), findsOneWidget);
    expect(find.widgetWithText(ChoiceChip, 'PG'), findsNothing);
  });
}
