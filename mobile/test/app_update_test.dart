import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/screens/profile_screen.dart';
import 'package:rentmatch/services/app_update.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

AppUpdateChecker checker(String current, Map<String, dynamic>? site, {int status = 200, DateTime? now}) => AppUpdateChecker(
      client: MockClient((r) async {
        expect(r.url.path, '/app/version');
        return http.Response(jsonEncode(site ?? {}), status);
      }),
      currentVersion: () async => current,
      now: now == null ? null : () => now,
    );

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  test('version numbers compare as numbers', () {
    expect(compareVersions('1.0.10', '1.0.9'), greaterThan(0));
    expect(compareVersions('1.0.9', '1.0.9'), 0);
    expect(compareVersions('1.0.8', '1.1.0'), lessThan(0));
  });

  test('offers a newer version, not the same or older one', () async {
    final u = await checker('1.0.8', {'version': '1.0.9', 'size': '59 MB', 'download_path': '/app/download'}).check();
    expect(u?.latest, '1.0.9');
    expect(u?.required, isFalse);
    expect(u?.downloadUrl.path, '/app/download');
    expect(await checker('1.0.9', {'version': '1.0.9'}).check(), isNull);
    expect(await checker('1.1.0', {'version': '1.0.9'}).check(), isNull);
  });

  test('offline or no app published: no message', () async {
    expect(await checker('1.0.8', {'version': null}, status: 404).check(), isNull);
    final failing = AppUpdateChecker(client: MockClient((_) async => throw Exception('offline')), currentVersion: () async => '1.0.8');
    expect(await failing.check(), isNull);
    expect(failing.lastFailed, isTrue);
    final ok = checker('1.0.9', {'version': '1.0.9'});
    expect(await ok.check(), isNull);
    expect(ok.lastFailed, isFalse);
  });

  test('asks the website fresh every time, not a cached copy', () async {
    late http.Request seen;
    final c = AppUpdateChecker(client: MockClient((r) async { seen = r; return http.Response(jsonEncode({'version': '1.0.9'}), 200); }), currentVersion: () async => '1.0.8');
    await c.check();
    expect(seen.url.queryParameters['t'], isNotNull);
    expect(seen.headers['Cache-Control'], 'no-cache');
  });

  test('"Later" waits an hour for the same version; app open, Check button or a newer version ask again', () async {
    final t0 = DateTime(2026, 12, 14, 10);
    final c = checker('1.0.8', {'version': '1.0.9'}, now: t0);
    await c.later((await c.check())!);
    expect(await checker('1.0.8', {'version': '1.0.9'}, now: t0.add(const Duration(minutes: 30))).check(), isNull);
    expect(await checker('1.0.8', {'version': '1.0.9'}, now: t0.add(const Duration(minutes: 30))).check(ignoreLater: true), isNotNull);
    expect(await checker('1.0.8', {'version': '1.0.9'}, now: t0.add(const Duration(minutes: 61))).check(), isNotNull);
    expect(await checker('1.0.8', {'version': '1.0.10'}, now: t0.add(const Duration(minutes: 30))).check(), isNotNull);
  });

  test('too-old version must update, even after "Later"', () async {
    final c = checker('1.0.5', {'version': '1.0.9', 'min_supported': '1.0.7'});
    final u = (await c.check())!;
    expect(u.required, isTrue);
    await c.later(u);
    expect((await c.check())?.required, isTrue);
  });

  testWidgets('message: optional has Later, required cannot be closed', (t) async {
    final c = checker('1.0.8', {'version': '1.0.9'});
    Future<void> open(AppUpdate u) async {
      await t.pumpWidget(MaterialApp(home: Builder(builder: (ctx) => TextButton(onPressed: () => AppUpdateChecker.show(ctx, u, c), child: const Text('go')))));
      await t.tap(find.text('go'));
      await t.pumpAndSettle();
    }

    await open(AppUpdate(latest: '1.0.9', current: '1.0.8', required: false, size: '59 MB', downloadUrl: Uri.parse('https://rentmyghar.com/app/download')));
    expect(find.text('New version available'), findsOneWidget);
    expect(find.textContaining('RentMyGhar 1.0.9 is ready (59 MB)'), findsOneWidget);
    await t.tap(find.text('Later'));
    await t.pumpAndSettle();
    expect(find.text('New version available'), findsNothing);

    await open(AppUpdate(latest: '1.0.9', current: '1.0.5', required: true, size: '', downloadUrl: Uri.parse('https://rentmyghar.com/app/download')));
    expect(find.text('Please update the app'), findsOneWidget);
    expect(find.text('Later'), findsNothing);
    await t.tapAt(const Offset(5, 5)); // outside the box
    await t.pumpAndSettle();
    expect(find.text('Please update the app'), findsOneWidget);
  });

  testWidgets('Profile "Check for update" shows the version and answers every tap', (t) async {
    var site = '1.0.9';
    final c = AppUpdateChecker(client: MockClient((_) async => http.Response(jsonEncode({'version': site}), 200)), currentVersion: () async => '1.0.9');
    final state = AppState(Api(client: FakeBackend().client))..updateChecker = c;
    await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: const Scaffold(body: UpdateTile()))));
    await t.pumpAndSettle();
    expect(find.text('App version 1.0.9'), findsOneWidget);
    await t.tap(find.text('Check for update'));
    await t.pumpAndSettle();
    expect(find.text('You have the latest version'), findsOneWidget);
    site = '1.0.10';
    await t.tap(find.text('Check for update'));
    await t.pumpAndSettle();
    expect(find.text('New version available'), findsOneWidget);
  });
}
