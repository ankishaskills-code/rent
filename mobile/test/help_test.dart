import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/screens/help_screen.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('Help screen shows WhatsApp and sends a message', (t) async {
    final be = FakeBackend()
      ..on('GET config', (_) => (200, {'data': {'settings': {'support_whatsapp': '919839099630'}}}))
      ..on('GET contact/topics', (_) => (200, {'data': [{'key': 'general', 'name': 'General question'}, {'key': 'listing', 'name': 'Problem with a listing'}]}))
      ..on('POST contact', (_) => (201, {'message': 'Thanks! We got your message.'}));
    t.view.physicalSize = const Size(1080, 2400);
    t.view.devicePixelRatio = 3;
    addTearDown(t.view.reset);
    final state = AppState(Api(client: be.client));
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const HelpScreen())));
    await t.pumpAndSettle();

    expect(find.text('Chat on WhatsApp'), findsOneWidget);
    expect(find.textContaining('+91 98390 99630'), findsOneWidget);

    await t.tap(find.text('Send message'));
    await t.pump();
    expect(find.text('Please enter your name'), findsOneWidget);

    await t.enterText(find.widgetWithText(TextFormField, 'Your name'), 'Ravi');
    await t.enterText(find.widgetWithText(TextFormField, 'Mobile number'), '9876543210');
    await t.enterText(find.widgetWithText(TextFormField, 'Your message'), 'Owner is not replying to my chat.');
    await t.tap(find.text('Send message'));
    await t.pumpAndSettle();

    expect(find.text('Thanks! We got your message.'), findsOneWidget);
    final sent = jsonDecode(be.requests.last.body) as Map;
    expect(sent['phone'], '9876543210');
    expect(sent['topic'], 'general');
  });

  testWidgets('Help screen shows the FAQ fully in the chosen language', (t) async {
    final be = FakeBackend()
      ..on('GET config', (_) => (200, {'data': {'settings': {}}}))
      ..on('GET contact/topics', (_) => (200, {'data': []}))
      ..on('GET faq', (_) => (200, {'data': [
            {'key': 'premium', 'title': 'Premium and payments', 'title_hi': 'प्रीमियम और भुगतान', 'items': [
              {'q': 'What do contact plans cost?', 'q_hi': 'संपर्क प्लान कितने का है?', 'a': '₹49 for 5 contacts (7 days).', 'a_hi': '₹49 में 5 संपर्क (7 दिन)।'},
            ]},
          ]}));
    t.view.physicalSize = const Size(2400, 4000);
    t.view.devicePixelRatio = 3;
    addTearDown(t.view.reset);
    final state = AppState(Api(client: be.client));
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const HelpScreen())));
    await t.pumpAndSettle();

    expect(find.text('Common questions'), findsOneWidget);
    await t.tap(find.text('Premium and payments'));
    await t.pumpAndSettle();
    await t.tap(find.text('What do contact plans cost?'));
    await t.pumpAndSettle();
    expect(find.text('₹49 for 5 contacts (7 days).'), findsOneWidget);

    await state.setHindi(true);
    await t.pumpAndSettle();
    expect(find.text('आम सवाल'), findsOneWidget);
    expect(find.text('प्रीमियम और भुगतान'), findsOneWidget);
    expect(find.text('₹49 में 5 संपर्क (7 दिन)।'), findsOneWidget);
    expect(find.text('Premium and payments'), findsNothing);
    expect(find.text('₹49 for 5 contacts (7 days).'), findsNothing);
    expect(find.textContaining(r'\n'), findsNothing); // no stray "\n" in Hindi text
  });
}
