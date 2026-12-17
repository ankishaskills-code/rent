import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/screens/home_screen.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  String id(int n) => '01${'$n'.padLeft(24, 'a')}';

  testWidgets('Home shows shuffled listings, loads more when swiped, moves by itself and View all keeps the shuffle', (t) async {
    final be = FakeBackend()
      ..on('GET cities/lakhimpur-kheri/localities', (_) => (200, {'data': []}))
      ..on('GET properties', (r) {
        final q = r.url.queryParameters;
        if (q['sort'] == 'featured' || q['category'] != 'home,flat,room') return (200, page([])); // only homes / rooms are listed
        final p = int.parse(q['page'] ?? '1');
        return (200, {
          'data': [for (var i = 0; i < 8; i++) card(id: id(p * 10 + i), title: 'Home ${p * 10 + i}')],
          'meta': {'current_page': p, 'last_page': 2, 'total': 16, 'per_page': 8},
        });
      });
    Map<String, dynamic>? viewAll;
    t.view.physicalSize = const Size(2400, 6000); // wide for the blocky test font, tall enough to show the strip without scrolling the page
    t.view.devicePixelRatio = 3;
    addTearDown(t.view.reset);
    final state = AppState(Api(client: be.client));
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: HomeScreen(onSearch: (f) => viewAll = f))));
    await t.pumpAndSettle();

    // Each kind of place gets its own section; empty ones stay hidden.
    final cats = be.requests.where((r) => r.url.queryParameters['sort'] == 'random').map((r) => r.url.queryParameters['category']).toSet();
    expect(cats, {'home,flat,room', 'pg,hostel', 'property'});
    final first = be.requests.firstWhere((r) => r.url.path.endsWith('properties') && r.url.queryParameters['category'] == 'home,flat,room').url.queryParameters;
    expect(first['seed'], isNotNull);
    expect(first['page'], '1');
    expect(find.text('Homes & rooms for rent'), findsOneWidget);
    expect(find.text('PGs & hostels'), findsNothing);
    expect(find.text('Property / plots'), findsNothing);
    expect(find.text('Home 10'), findsOneWidget);

    // It glides to the next card on its own.
    final strip = find.byType(ListView).last;
    double offset() => t.widget<ListView>(strip).controller!.offset;
    await t.pump(const Duration(seconds: 4));
    await t.pumpAndSettle();
    expect(offset(), greaterThan(200));

    // Swiping to the end loads page 2 with the same seed (same shuffle, no repeats).
    await t.drag(strip, const Offset(-3000, 0));
    await t.pumpAndSettle();
    await t.drag(strip, const Offset(-3000, 0));
    await t.pumpAndSettle();
    final p2 = be.requests.lastWhere((r) => r.url.queryParameters['page'] == '2' && r.url.queryParameters['category'] == 'home,flat,room').url.queryParameters;
    expect(p2['seed'], first['seed']);
    expect(find.text('Home 27'), findsOneWidget);

    // After the last listing comes a "View all" card that opens Search in the same order.
    await t.tap(find.text('View all').last);
    expect(viewAll, {'category': 'home,flat,room', 'sort': 'random', 'seed': int.parse(first['seed']!)});
  });

  testWidgets('Home has a Need help? card and button that open Help', (t) async {
    final be = FakeBackend()
      ..on('GET cities/lakhimpur-kheri/localities', (_) => (200, {'data': []}))
      ..on('GET properties', (_) => (200, page([])))
      ..on('GET config', (_) => (200, {'data': {'settings': {'support_whatsapp': '919000000000'}}}))
      ..on('GET contact/topics', (_) => (200, {'data': []}));
    t.view.physicalSize = const Size(1600, 6000);
    t.view.devicePixelRatio = 2;
    addTearDown(t.view.reset);
    await t.pumpWidget(AppScope(state: AppState(Api(client: be.client)), child: MaterialApp(theme: buildTheme(), home: HomeScreen(onSearch: (_) {}))));
    await t.pumpAndSettle();
    expect(find.byTooltip('Need help?'), findsOneWidget);
    await t.tap(find.text('Need help?'));
    await t.pumpAndSettle();
    expect(be.requests.any((r) => r.url.path.endsWith('contact/topics')), isTrue); // the Help screen opened and loaded
  });

  testWidgets('Logged-out visitors see Log in at the top of home, and it opens the login screen', (t) async {
    final be = FakeBackend()
      ..on('GET cities/lakhimpur-kheri/localities', (_) => (200, {'data': []}))
      ..on('GET properties', (_) => (200, page([])));
    t.view.physicalSize = const Size(2400, 4000); // wide for the blocky test font
    t.view.devicePixelRatio = 3;
    addTearDown(t.view.reset);
    final state = AppState(Api(client: be.client));
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: HomeScreen(onSearch: (_) {}))));
    await t.pumpAndSettle();
    expect(find.widgetWithText(FilledButton, 'Log in'), findsOneWidget);
    await t.tap(find.widgetWithText(FilledButton, 'Log in'));
    await t.pumpAndSettle();
    expect(find.text('Log in or create your free account.'), findsOneWidget);
  });
}
