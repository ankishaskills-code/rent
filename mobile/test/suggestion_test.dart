import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/state/app_state.dart';
import 'package:rentmatch/widgets/suggestion_box.dart';

import 'fakes.dart';

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('Visitor rates, writes a suggestion with a phone number and sees thanks', (t) async {
    t.view.physicalSize = const Size(1440, 2600);
    t.view.devicePixelRatio = 2;
    addTearDown(t.view.reset);
    final be = FakeBackend()..on('POST suggestions', (_) => (201, {'message': 'Thank you!'}));
    final state = AppState(Api(client: be.client));
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const Scaffold(body: SuggestionCard()))));

    await t.tap(find.text('Suggestion box'));
    await t.pumpAndSettle();
    await t.tap(find.text('Send suggestion'));
    await t.pumpAndSettle();
    expect(find.text('Please write a little more.'), findsOneWidget);
    expect(be.requests.where((r) => r.method == 'POST'), isEmpty);

    await t.tap(find.byIcon(Icons.star_border).at(3));
    await t.pump();
    expect(find.text('Very good'), findsOneWidget);
    await t.enterText(find.byType(TextFormField).first, 'Please add more PGs near the station');
    await t.enterText(find.byType(TextFormField).last, '9876543210');
    await t.tap(find.text('Send suggestion'));
    await t.pumpAndSettle();

    final body = jsonDecode(be.requests.singleWhere((r) => r.method == 'POST').body) as Map;
    expect(body, {'message': 'Please add more PGs near the station', 'source': 'app_home', 'rating': 4, 'phone': '9876543210'});
    expect(find.text('Thank you!'), findsOneWidget);
  });
}
