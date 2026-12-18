import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/state/app_state.dart';

import 'fakes.dart';

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  test('App sends one anonymous visit a day with the same install id', () async {
    final be = FakeBackend()..on('POST track', (_) => (204, null));
    final state = AppState(Api(client: be.client))..appVersion = () async => '1.0.44';
    await state.countVisit();
    await state.countVisit(); // same day: not sent again
    final sent = be.requests.where((r) => r.url.path.endsWith('/track')).toList();
    expect(sent, hasLength(1));
    final body = jsonDecode(sent.single.body) as Map;
    expect(body['channel'], 'app');
    expect(body['app_version'], '1.0.44');
    expect(body['id'], matches(RegExp(r'^[a-f0-9]{32}$')));
    expect(await state.api.pref('rm_install'), body['id']);
  });

  test('Nothing is sent when counting is not set up (tests, old builds)', () async {
    final be = FakeBackend();
    await AppState(Api(client: be.client)).countVisit();
    expect(be.requests, isEmpty);
  });
}
