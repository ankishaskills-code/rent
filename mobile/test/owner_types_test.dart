import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/format.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/screens/owner_screens.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

Map<String, dynamic> grp(int id, String slug, String name, {Map<String, dynamic> schema = const {}}) => {
      'id': id, 'parent_id': null, 'group': slug, 'name': name, 'name_hi': null, 'slug': slug, 'icon': null, 'field_schema': schema,
      'children': [{'id': id + 1, 'parent_id': id, 'group': slug, 'name': '$name A', 'name_hi': null, 'slug': '$slug-a', 'icon': null, 'field_schema': schema}],
    };

Future<FakeBackend> open(WidgetTester t, List<String> roles) async {
  final be = FakeBackend()
    ..on('GET categories', (_) => (200, {'data': [grp(1, 'home', 'Home'), grp(3, 'flat', 'Flat'), grp(5, 'room', 'Room'), grp(7, 'pg', 'PG'), grp(9, 'hostel', 'Hostel'),
      grp(11, 'property', 'Property / Plot', schema: {'required': ['area_sqft'], 'hidden': ['food_available', 'tenant_pref', 'furnishing'], 'sale': true})]}))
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
  return be;
}

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('A PG owner sees PG / hostel / co-living first', (t) async {
    await open(t, ['pg_owner']);
    expect(find.widgetWithText(ChoiceChip, 'PG'), findsOneWidget);
    expect(find.widgetWithText(ChoiceChip, 'Hostel'), findsOneWidget);
    expect(find.widgetWithText(ChoiceChip, 'Home / flat / room'), findsNothing);
    await t.tap(find.text('List another type'));
    await t.pumpAndSettle();
    expect(find.widgetWithText(ChoiceChip, 'Home / flat / room'), findsOneWidget);
  });

  testWidgets('An owner sees one "Home / flat / room" choice with all the exact types inside', (t) async {
    await open(t, ['owner']);
    expect(find.widgetWithText(ChoiceChip, 'Home / flat / room'), findsOneWidget);
    expect(find.widgetWithText(ChoiceChip, 'Flat'), findsNothing);
    expect(find.widgetWithText(ChoiceChip, 'PG'), findsNothing);
    await t.tap(find.widgetWithText(ChoiceChip, 'Home / flat / room'));
    await t.pumpAndSettle();
    for (final sub in ['Home A', 'Flat A', 'Room A']) {
      expect(find.widgetWithText(ChoiceChip, sub), findsOneWidget);
    }
  });

  testWidgets('A property dealer sees Property / Plot and can sell it', (t) async {
    final be = await open(t, ['agent']);
    expect(find.widgetWithText(ChoiceChip, 'Property / Plot'), findsOneWidget);
    expect(find.widgetWithText(ChoiceChip, 'Home / flat / room'), findsNothing);
    expect(find.widgetWithText(ChoiceChip, 'PG'), findsNothing);
    await t.tap(find.widgetWithText(ChoiceChip, 'Property / Plot'));
    await t.pumpAndSettle();
    expect(find.text('Sell or give on rent?'), findsOneWidget);
    expect(find.widgetWithText(ChoiceChip, 'For sale'), findsOneWidget);
    be.on('POST owner/properties', (_) => (201, {'data': {'id': '01aaaaaaaaaaaaaaaaaaaaaaaa'}}));
  });

  test('sale prices read the Indian way', () {
    expect(inrShort(250000000), '₹25 lakh');
    expect(inrShort(255000000, hi: true), '₹25.5 लाख');
    expect(inrShort(1200000000), '₹1.2 crore');
    expect(inrShort(950000), '₹9,500');
  });
}
