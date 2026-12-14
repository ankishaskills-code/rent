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
}
