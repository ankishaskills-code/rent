import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/screens/roommate_screen.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('Roommate form sends move-in choice, exams and home town', (t) async {
    final be = FakeBackend()..on('PUT roommate/profile', (_) => (201, {'data': {}}));
    t.view.physicalSize = const Size(1080, 15000); // tall enough for the whole form, no scrolling
    t.view.devicePixelRatio = 3;
    addTearDown(t.view.reset);
    final state = AppState(Api(client: be.client));
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: Builder(builder: (c) => Scaffold(body: Center(child: FilledButton(
        onPressed: () => Navigator.push(c, MaterialPageRoute(builder: (_) => const RoommateProfileForm())), child: const Text('open'))))))));
    await t.tap(find.text('open'));
    await t.pumpAndSettle();

    await t.enterText(find.widgetWithText(TextField, 'Display name'), 'Rahul');
    await t.enterText(find.widgetWithText(TextField, 'Age'), '21');
    // Saving without a move-in choice is stopped with a clear message.
    await t.tap(find.text('Save & see matches'));
    await t.pump();
    expect(be.requests.where((r) => r.method == 'PUT'), isEmpty);

    Future<void> tapText(String s) async {
      await t.tap(find.text(s));
      await t.pumpAndSettle();
    }

    await tapText('Preparing for a competitive exam');
    await tapText('SSC');
    await tapText('UP Police');
    await t.enterText(find.widgetWithText(TextField, 'District / ज़िला (e.g. Sitapur)'), 'Sitapur');
    await tapText('Next month / अगले महीने');
    await tapText('Night / रात में');
    await tapText('Awadhi / अवधी');
    await t.tap(find.text('Save & see matches'));
    await t.pumpAndSettle();

    final body = jsonDecode(be.requests.firstWhere((r) => r.method == 'PUT').body) as Map;
    expect(body['move_in_when'], 'next_month');
    expect(body.containsKey('move_in_date'), isFalse);
    expect(body['activities'], ['preparing']);
    expect(body['exams'], ['ssc', 'up_police']);
    expect(body['occupation_type'], 'student');
    expect(body['home_state'], 'Uttar Pradesh');
    expect(body['home_district'], 'Sitapur');
    expect(body['lifestyle']['study_hours'], 'night');
    expect(body['lifestyle']['languages'], ['awadhi']);
  });

  test('Card lines show studies, exams and home town', () {
    expect(backgroundLines({'qualification': 'graduate', 'qualification_subject': 'BSc Maths', 'activities': ['preparing'], 'exams': ['ssc'],
      'home_district': 'Sitapur', 'home_state': 'Uttar Pradesh'}), ['🎓 Graduate · BSc Maths', '📚 Preparing for SSC', '🏠 From: Sitapur, Uttar Pradesh']);
    expect(backgroundLines({}), isEmpty);
  });
}
