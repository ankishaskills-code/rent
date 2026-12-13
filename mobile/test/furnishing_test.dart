import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/screens/owner_screens.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

const id = '01m9axxzzebdjjtkpn5ez6rm2t';

Map<String, dynamic> ownerProp({String furnishing = 'semi', Map<String, int> items = const {'bed': 2}}) => {
      'id': id, 'status': 'active', 'title': '2 BHK semi furnished flat', 'category_id': 11, 'locality_id': 3,
      'category': {'id': 11, 'name': '2 BHK', 'slug': '2-bhk', 'group': 'home'},
      'locality': {'id': 3, 'name': 'Kashi Nagar', 'slug': 'kashi-nagar', 'approved': true},
      'rent': 900000, 'deposit': 1800000, 'advance_months': 1, 'maintenance': 0, 'available_from': '2026-01-01', // in the past on purpose
      'furnishing': furnishing, 'furnishing_items': items, 'bedrooms': 2, 'bathrooms': 1, 'floor': 1, 'total_floors': 2,
      'gender_pref': 'any', 'tenant_pref': 'family', 'food_available': false, 'power_backup': false, 'contact_pref': 'chat',
      'description': null, 'rules': null, 'address': null, 'amenity_ids': <int>[], 'media': <Map>[],
    };

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('Owner ticks furnishing items with counts; unfurnished hides and clears them', (t) async {
    final be = FakeBackend()
      ..on('GET categories', (_) => (200, {'data': [
            {'id': 1, 'group': 'home', 'name': 'Home', 'slug': 'home', 'field_schema': {}, 'children': [
              {'id': 11, 'group': 'home', 'name': '2 BHK', 'slug': '2-bhk', 'field_schema': {'required': ['furnishing']}, 'children': []},
            ]},
          ]}))
      ..on('GET cities/lakhimpur-kheri/localities', (_) => (200, {'data': [{'id': 3, 'name': 'Kashi Nagar', 'slug': 'kashi-nagar'}]}))
      ..on('GET amenities', (_) => (200, {'data': <Map>[]}))
      ..on('GET config', (_) => (200, {'data': {'furnishing_items': [
            {'key': 'bed', 'name': 'Bed', 'name_hi': 'बेड', 'countable': true},
            {'key': 'fan', 'name': 'Fan', 'name_hi': 'पंखा', 'countable': true},
            {'key': 'fridge', 'name': 'Fridge', 'name_hi': 'फ्रिज', 'countable': false},
          ]}}))
      ..on('GET owner/properties/$id', (_) => (200, {'data': ownerProp()}))
      ..on('PATCH owner/properties/$id', (r) => (200, {'data': ownerProp()}));
    t.view.physicalSize = const Size(1080, 4800);
    t.view.devicePixelRatio = 3;
    addTearDown(t.view.reset);
    final state = AppState(Api(client: be.client));
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const PostPropertyScreen(id: id))));
    await t.pumpAndSettle();

    await t.tap(find.text('Save & continue')); // basics → details
    await t.pumpAndSettle();
    expect(find.text("What's included? (semi-furnished and furnished)"), findsOneWidget);
    expect(find.text('How many: Bed'), findsOneWidget); // loaded from the listing

    await t.tap(find.widgetWithText(FilterChip, 'Fan'));
    await t.pump();
    await t.tap(find.widgetWithText(FilterChip, 'Fridge'));
    await t.pump();
    expect(find.text('How many: Fridge'), findsNothing); // not countable
    final fanRow = find.ancestor(of: find.text('How many: Fan'), matching: find.byType(Row));
    await t.tap(find.descendant(of: fanRow, matching: find.byTooltip('More')));
    await t.tap(find.descendant(of: fanRow, matching: find.byTooltip('More')));
    await t.pump();

    await t.enterText(find.widgetWithText(TextField, 'Other items (optional)'), 'Shoe rack, mirror');
    await t.tap(find.text('Save & continue'));
    await t.pumpAndSettle();
    final patch = be.requests.where((r) => r.method == 'PATCH').last;
    final body = jsonDecode(patch.body) as Map<String, dynamic>;
    expect(body['furnishing_items'], {'bed': 2, 'fan': 3, 'fridge': 1});
    expect(body['furnishing_other'], 'Shoe rack, mirror');
    expect(body['advance_months'], 1); // loaded from the listing
    // A past "available from" date is moved to today so the save isn't rejected.
    expect(DateTime.parse(body['available_from'] as String).isBefore(DateTime.now().subtract(const Duration(days: 1))), isFalse);

    // Back to details, switch to unfurnished: picker hides and items are sent empty.
    await t.tap(find.text('Back'));
    await t.pumpAndSettle();
    await t.tap(find.widgetWithText(ChoiceChip, 'Unfurnished'));
    await t.pump();
    expect(find.text("What's included? (semi-furnished and furnished)"), findsNothing);
    await t.tap(find.text('Save & continue'));
    await t.pumpAndSettle();
    final body2 = jsonDecode(be.requests.where((r) => r.method == 'PATCH').last.body) as Map<String, dynamic>;
    expect(body2['furnishing'], 'unfurnished');
    expect(body2['furnishing_items'], isEmpty);
    expect(body2['furnishing_other'], isNull);
  });
}
