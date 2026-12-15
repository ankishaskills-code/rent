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
        if (q['sort'] == 'featured' || q['category'] == 'pg') return (200, page([]));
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

    final first = be.requests.firstWhere((r) => r.url.path.endsWith('properties') && r.url.queryParameters['sort'] == 'random').url.queryParameters;
    expect(first['seed'], isNotNull);
    expect(first['page'], '1');
    expect(find.text('Homes for you'), findsOneWidget);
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
    final p2 = be.requests.lastWhere((r) => r.url.queryParameters['page'] == '2').url.queryParameters;
    expect(p2['seed'], first['seed']);
    expect(find.text('Home 27'), findsOneWidget);

    // After the last listing comes a "View all" card that opens Search in the same order.
    await t.tap(find.text('View all').last);
    expect(viewAll, {'sort': 'random', 'seed': int.parse(first['seed']!)});
  });
}
