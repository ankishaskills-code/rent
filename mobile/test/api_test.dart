import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/format.dart';
import 'package:rentmatch/core/models.dart';

import 'fakes.dart';

void main() {
  test('A roommate sign-up shows as Roommate, not Tenant', () {
    Me me(bool roommate, List<String> roles) => Me.from({'id': 1, 'phone': '+916000000001', 'roles': roles, 'looking_for_roommate': roommate});
    expect(me(true, ['tenant']).rolesText(false), 'Roommate');
    expect(me(true, ['tenant']).rolesText(true), 'रूममेट');
    expect(me(false, ['tenant']).rolesText(false), 'Tenant');
    expect(me(true, ['tenant', 'owner']).rolesText(false), 'Roommate, Owner');
  });

  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  test('query arrays use the API\'s name[] convention and empty values are dropped', () {
    final api = Api(client: FakeBackend().client);
    final u = api.uri('properties', {'locality': ['kashi-nagar', 'bahadur-nagar'], 'max_rent': '6000', 'q': '', 'bhk': []});
    expect(u.queryParametersAll['locality[]'], ['kashi-nagar', 'bahadur-nagar']);
    expect(u.queryParameters['max_rent'], '6000');
    expect(u.queryParameters.containsKey('q'), isFalse);
    expect(u.queryParameters.containsKey('bhk[]'), isFalse);
  });

  test('bearer token is stored securely and sent; 401 clears it', () async {
    final be = FakeBackend()
      ..on('GET me', (_) => (401, {'message': 'Unauthenticated.'}));
    final api = Api(client: be.client);
    var signedOut = false;
    api.onUnauthorized = () => signedOut = true;
    await api.setToken('1|secret');
    await expectLater(api.get('me'), throwsA(isA<ApiException>().having((e) => e.status, 'status', 401)));
    expect(be.requests.single.headers['Authorization'], 'Bearer 1|secret');
    expect(api.hasToken, isFalse);
    expect(signedOut, isTrue);
    expect(await const FlutterSecureStorage().read(key: 'rm_token'), isNull);
  });

  test('validation errors surface the first field message', () async {
    final be = FakeBackend()..on('POST auth/otp/send', (_) => (422, {'message': 'The given data was invalid.', 'errors': {'phone': ['Enter a valid 10-digit Indian mobile number.']}}));
    final api = Api(client: be.client);
    try {
      await api.post('auth/otp/send', {'phone': '123'});
      fail('should throw');
    } on ApiException catch (e) {
      expect(e.message, 'Enter a valid 10-digit Indian mobile number.');
      expect(e.errors['phone'], isNotNull);
    }
  });

  test('models parse API payloads; money is paise', () {
    final p = PropertyCard.from(card(beds: {'total': 8, 'available': 0, 'status': 'full'}));
    expect(p.isPg, isTrue);
    expect(p.bedsAvailable, 0);
    expect(p.featured && p.verifiedOwner, isTrue);
    expect(inr(850000), '₹8,500');
    expect(inr(12345600), '₹1,23,456'); // Indian grouping
  });
}
