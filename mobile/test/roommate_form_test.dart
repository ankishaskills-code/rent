import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/contact_check.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/screens/roommate_screen.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('Roommate form sends move-in choice, exams and home town', (t) async {
    final be = FakeBackend()
      ..on('PUT roommate/profile', (_) => (201, {'data': {}}))
      ..on('GET cities/lakhimpur-kheri/localities', (_) => (200, {'data': [{'id': 4, 'name': 'Kashi Nagar', 'slug': 'kashi-nagar'}]}));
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
    expect(find.text('Choose when you want to move in.'), findsWidgets); // shown in red under the choice

    Future<void> tapText(String s) async {
      await t.tap(find.text(s));
      await t.pumpAndSettle();
    }

    await tapText('Preparing for a competitive exam');
    await tapText('SSC');
    await tapText('UP Police');
    await t.enterText(find.widgetWithText(TextField, 'District (e.g. Sitapur)'), 'Sitapur');
    await tapText('Next month');
    await tapText('Night');
    await tapText('Awadhi');
    await tapText('Kashi Nagar');
    await tapText("Don't drink");
    await tapText('I already have a place and need a flatmate');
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
    expect(body['locality_ids'], [4]);
    expect(body['has_room'], isTrue);
    expect(body['is_visible'], isTrue);
    expect(body['lifestyle']['drinking'], 'no');
    expect(body['lifestyle']['cleanliness'], 3);
  });

  test('Card lines show studies, exams and home town', () {
    expect(backgroundLines({'qualification': 'graduate', 'qualification_subject': 'BSc Maths', 'activities': ['preparing'], 'exams': ['ssc'],
      'home_district': 'Sitapur', 'home_state': 'Uttar Pradesh'}), ['🎓 Graduate · BSc Maths', '📚 Preparing for SSC', '🏠 From: Sitapur, Uttar Pradesh']);
    expect(backgroundLines({}), isEmpty);
  });

  testWidgets('Roommate screen: same-exam filter, sent tab and connect with a note', (t) async {
    final profile = {'id': 1, 'display_name': 'Rahul', 'is_visible': true, 'exams': ['ssc']};
    final amit = {'id': 2, 'display_name': 'Amit', 'age_band': '22–25', 'gender': 'male', 'occupation_type': 'student', 'budget_min': 250000, 'budget_max': 500000,
      'move_in': 'now', 'activities': ['preparing'], 'exams': ['ssc'], 'home_district': 'Bahraich', 'home_state': 'Uttar Pradesh', 'has_room': true,
      'localities': [{'id': 4, 'name': 'Kashi Nagar'}], 'lifestyle': {'food': 'veg', 'smoking': 'no', 'study_hours': 'night'},
      'match': {'score': 78, 'reasons': ['Both preparing for SSC'], 'cautions': []}, 'connection': null};
    final be = FakeBackend()
      ..on('GET roommate/profile', (_) => (200, {'data': profile}))
      ..on('GET roommate/matches', (_) => (200, {'data': [amit], 'meta': {'total': 1, 'current_page': 1, 'last_page': 1, 'disclaimer': 'Scores compare stated preferences only.'}}))
      ..on('GET roommate/connections', (r) => (200, {'data': r.url.queryParameters['type'] == 'sent'
          ? [{'id': 9, 'status': 'pending', 'direction': 'sent', 'message': 'Hi', 'with': {'user_id': 5, 'display_name': 'Vikas'}}] : []}))
      ..on('POST roommate/connections', (_) => (201, {'data': {}}))
      ..on('PATCH roommate/connections/9', (_) => (200, {'data': {}}))
      ..on('GET me', (_) => (200, {'data': {'id': 1, 'name': 'Rahul', 'phone': '919800000001', 'email': null, 'roles': ['tenant'], 'owner_profile': null}}))
      ..on('GET dashboard', (_) => (200, {'data': {'unread_messages': 0, 'unread_notifications': 0}}));
    t.view.physicalSize = const Size(1080, 6000);
    t.view.devicePixelRatio = 3;
    addTearDown(t.view.reset);
    final state = AppState(Api(client: be.client));
    await state.api.setToken('1|tok');
    await state.refreshMe();
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const RoommateScreen())));
    await t.pumpAndSettle();

    expect(find.text('Move in: Right away'), findsOneWidget);
    expect(find.text('📚 Preparing for SSC'), findsOneWidget);
    expect(find.text('Has a place'), findsOneWidget);
    await t.tap(find.text('📚 Same exam'));
    await t.pumpAndSettle();
    expect(be.requests.lastWhere((r) => r.url.path.endsWith('roommate/matches')).url.queryParameters['same_exam'], '1');

    await t.tap(find.text('Connect'));
    await t.pumpAndSettle();
    // A phone number in the note is stopped in the box itself, nothing is sent.
    await t.enterText(find.byType(TextField), 'hi pls contact me 9335375488');
    await t.tap(find.text('Send request'));
    await t.pumpAndSettle();
    expect(find.textContaining('Please remove the phone number'), findsOneWidget);
    expect(be.requests.where((r) => r.method == 'POST'), isEmpty);
    await t.enterText(find.byType(TextField), 'Namaste');
    await t.pumpAndSettle();
    expect(find.textContaining('Please remove the phone number'), findsNothing);
    await t.tap(find.text('Send request'));
    await t.pumpAndSettle();
    final post = be.requests.firstWhere((r) => r.method == 'POST');
    expect(jsonDecode(post.body), {'profile_id': 2, 'message': 'Namaste'});

    await t.ensureVisible(find.text('Sent (1)')); // tabs scroll sideways on a narrow phone
    await t.pumpAndSettle();
    await t.tap(find.text('Sent (1)'));
    await t.pumpAndSettle();
    await t.tap(find.text('Cancel'));
    await t.pumpAndSettle();
    expect(jsonDecode(be.requests.firstWhere((r) => r.method == 'PATCH').body), {'action': 'cancel'});

    // Switching the app to Hindi changes the screen straight away, including the server's English match reasons.
    await state.setHindi(true);
    await t.pumpAndSettle();
    expect(find.text('रूममेट'), findsOneWidget);
    expect(find.text('Roommates'), findsNothing);
    await t.ensureVisible(find.textContaining('मैच ('));
    await t.pumpAndSettle();
    await t.tap(find.textContaining('मैच ('));
    await t.pumpAndSettle();
    expect(find.text('शिफ़्ट होने का समय: तुरंत'), findsOneWidget);
    expect(find.text('📚 एसएससी की तैयारी'), findsOneWidget);
    expect(find.text('✓ दोनों SSC की तैयारी कर रहे हैं'), findsOneWidget);
    expect(await state.api.pref('rm_lang'), 'hi');
  });

  testWidgets('Wrong fields are shown in red with plain rupees, and the cursor goes to the first one', (t) async {
    final be = FakeBackend()
      ..on('PUT roommate/profile', (_) => (201, {'data': {}}))
      ..on('GET cities/lakhimpur-kheri/localities', (_) => (200, {'data': []}));
    t.view.physicalSize = const Size(1080, 15000);
    t.view.devicePixelRatio = 3;
    addTearDown(t.view.reset);
    final state = AppState(Api(client: be.client));
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const RoommateProfileForm())));
    await t.pumpAndSettle();

    await t.enterText(find.widgetWithText(TextField, 'Display name'), 'Raj');
    await t.enterText(find.widgetWithText(TextField, 'Budget from ₹'), '200');
    await t.tap(find.text('Next month'));
    await t.pumpAndSettle();
    await t.tap(find.text('Save & see matches'));
    await t.pumpAndSettle();

    expect(be.requests.where((r) => r.method == 'PUT'), isEmpty);
    expect(find.text('Enter your age (18 to 80).'), findsWidgets);
    expect(find.text('Enter "Budget from" between ₹500 and ₹1,00,000.'), findsOneWidget);
    // Age is the first wrong field, so the cursor is there.
    final ageField = t.widget<TextField>(find.widgetWithText(TextField, 'Age'));
    expect(ageField.focusNode!.hasFocus, isTrue);

    // Typing fixes clear the red text; "5,000" style numbers are fine.
    await t.enterText(find.widgetWithText(TextField, 'Age'), '22');
    await t.enterText(find.widgetWithText(TextField, 'Budget from ₹'), '2,500');
    await t.tap(find.text('Save & see matches'));
    await t.pumpAndSettle();
    final body = jsonDecode(be.requests.firstWhere((r) => r.method == 'PUT').body) as Map;
    expect(body['budget_min'], 250000);
    expect(body['age'], 22);
  });

  test('phone numbers, emails and links are spotted; rents and ages are not', () {
    for (final s in ['call 9335375488', '93353 75488', '+91-93353-75488', 'a.b@gmail.com', 'wa.me/919335375488', 'insta @room_mate', '९३३५३७५४८८']) {
      expect(hasContact(s), isTrue, reason: s);
    }
    for (final s in ['Rent 4500, deposit 9000', 'Age 22, SSC 2026', 'Quiet, tidy, work 9-6.', '']) {
      expect(hasContact(s), isFalse, reason: s);
    }
  });

  testWidgets('A number in the intro is pointed out before saving', (t) async {
    final be = FakeBackend()
      ..on('PUT roommate/profile', (_) => (201, {'data': {}}))
      ..on('GET cities/lakhimpur-kheri/localities', (_) => (200, {'data': []}));
    t.view.physicalSize = const Size(1080, 15000);
    t.view.devicePixelRatio = 3;
    addTearDown(t.view.reset);
    await t.pumpWidget(AppScope(state: AppState(Api(client: be.client)), child: MaterialApp(theme: buildTheme(), home: const RoommateProfileForm())));
    await t.pumpAndSettle();
    await t.enterText(find.widgetWithText(TextField, 'Display name'), 'Raj');
    await t.enterText(find.widgetWithText(TextField, 'Age'), '22');
    await t.enterText(find.widgetWithText(TextField, 'Budget from ₹'), '3000');
    await t.enterText(find.widgetWithText(TextField, 'Budget up to ₹'), '5000');
    await t.enterText(find.widgetWithText(TextField, 'Short intro'), 'whatsapp me 9335375488');
    await t.tap(find.text('Next month'));
    await t.pumpAndSettle();
    await t.tap(find.text('Save & see matches'));
    await t.pumpAndSettle();
    expect(be.requests.where((r) => r.method == 'PUT'), isEmpty);
    expect(find.textContaining("Please don't write a phone number"), findsWidgets);
  });
}
