import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rentmatch/core/api.dart';
import 'package:rentmatch/core/theme.dart';
import 'package:rentmatch/state/app_state.dart';
import 'package:rentmatch/widgets/contact_unlock.dart';

import 'fakes.dart';

const id = '01aaaaaaaaaaaaaaaaaaaaaaaa';

Map<String, dynamic> access({bool complete = true, int freeLeft = 3, int credits = 0}) => {
      'profile_complete': complete, 'missing_fields': complete ? [] : ['gender', 'occupation_type'],
      'free_total': 3, 'free_used': 3 - freeLeft, 'free_left': freeLeft, 'plan_credits_left': credits, 'plans': [], 'unlocked_count': 0,
    };

const contact = {
  'owner_name': 'Ramesh Verma', 'contact_pref': 'all', 'phone': '+919839011111', 'whatsapp_url': 'https://wa.me/919839011111',
  'chat_only_note': null, 'address': 'House 12, Lane 3', 'locality': 'Kashi Nagar', 'city': 'Lakhimpur Kheri',
  'location': {'lat': 27.95, 'lng': 80.78}, 'safety_tip': 'Never pay before visiting.',
};

Future<void> pumpHost(WidgetTester t, FakeBackend be, {bool signedIn = false}) async {
  t.view.physicalSize = const Size(1080, 2400);
  t.view.devicePixelRatio = 3;
  addTearDown(t.view.reset);
  final state = AppState(Api(client: be.client));
  if (signedIn) {
    await state.api.setToken('1|tok');
    await state.refreshMe();
  }
  await t.pumpWidget(AppScope(state: state, child: MaterialApp(theme: buildTheme(), home: Scaffold(
    body: Builder(builder: (c) => Center(child: FilledButton(onPressed: () => ContactUnlock.open(c, id), child: const Text('Open')))),
  ))));
  await t.tap(find.text('Open'));
  await t.pumpAndSettle();
}

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('Incomplete registration → form → confirm free unlock → shows phone and address', (t) async {
    var saved = false;
    final be = FakeBackend()
      ..on('GET properties/$id/contact', (_) => (200, {'data': {'unlocked': false, 'contact': null, 'access': access(complete: false)}}))
      ..on('PATCH me', (_) { saved = true; return (200, {'data': {}}); })
      ..on('GET me/contact-access', (_) => (200, {'data': access()}))
      ..on('POST properties/$id/contact', (_) => (200, {'data': {'unlocked': true, 'used': 'free', 'contact': contact, 'access': access(freeLeft: 2)}}));
    await pumpHost(t, be);

    expect(find.text('Complete your registration'), findsOneWidget);
    expect(find.text('Save and continue'), findsOneWidget);
    await t.tap(find.text('Gender'));
    await t.pumpAndSettle();
    await t.tap(find.text('Female').last);
    await t.pumpAndSettle();
    await t.tap(find.text('You are'));
    await t.pumpAndSettle();
    await t.tap(find.text('Student').last);
    await t.pumpAndSettle();
    await t.tap(find.text('Save and continue'));
    await t.pumpAndSettle();

    expect(saved, isTrue);
    final patch = be.requests.firstWhere((r) => r.method == 'PATCH');
    expect(patch.body, contains('"gender":"female"'));
    expect(patch.body, contains('"occupation_type":"student"'));

    expect(find.text('This uses 1 of your 3 free unlocks. You have 3 left.'), findsOneWidget);
    // Nothing is revealed before the user confirms.
    expect(be.requests.where((r) => r.method == 'POST'), isEmpty);
    await t.tap(find.text('Unlock'));
    await t.pumpAndSettle();

    expect(find.text('Call +919839011111'), findsOneWidget);
    expect(find.text('Open WhatsApp'), findsOneWidget);
    expect(find.text('Address: House 12, Lane 3, Kashi Nagar, Lakhimpur Kheri'), findsOneWidget);
    expect(find.text('Open exact location in Maps'), findsOneWidget);
  });

  testWidgets('Already unlocked → shows details without spending again', (t) async {
    final be = FakeBackend()
      ..on('GET properties/$id/contact', (_) => (200, {'data': {'unlocked': true, 'contact': contact, 'access': access(freeLeft: 2)}}));
    await pumpHost(t, be);
    expect(find.text('Call +919839011111'), findsOneWidget);
    expect(be.requests.where((r) => r.method == 'POST'), isEmpty);
  });

  testWidgets('No free unlocks and no plan → shows tenant plans only, never unlocks', (t) async {
    final be = FakeBackend()
      ..on('GET properties/$id/contact', (_) => (200, {'data': {'unlocked': false, 'contact': null, 'access': access(freeLeft: 0)}}))
      ..on('GET plans', (_) => (200, {'data': [
        {'code': 'premium_listing', 'name': 'Premium Listing', 'scope': 'listing', 'price': 19900, 'duration_days': 30, 'contact_credits': null},
        {'code': 'tenant_basic', 'name': 'Basic', 'scope': 'tenant', 'price': 4900, 'duration_days': 7, 'contact_credits': 5},
        {'code': 'tenant_standard', 'name': 'Standard', 'scope': 'tenant', 'price': 9900, 'duration_days': 30, 'contact_credits': 15},
      ]}));
    await pumpHost(t, be);

    expect(find.text('Your free unlocks are used'), findsOneWidget);
    expect(find.text('₹49'), findsOneWidget);
    expect(find.text('5 owner contacts · 7 days'), findsOneWidget);
    expect(find.text('₹99'), findsOneWidget);
    expect(find.text('Premium Listing'), findsNothing);
    expect(find.text('Buy a plan on the website'), findsOneWidget);
    expect(be.requests.where((r) => r.method == 'POST'), isEmpty);
  });

  testWidgets('Server says plan required at unlock time → plan sheet, no details', (t) async {
    final be = FakeBackend()
      ..on('GET properties/$id/contact', (_) => (200, {'data': {'unlocked': false, 'contact': null, 'access': access(freeLeft: 1)}}))
      ..on('POST properties/$id/contact', (_) => (402, {'message': 'Choose a contact plan to unlock more owners.', 'code': 'plan_required'}))
      ..on('GET plans', (_) => (200, {'data': []}));
    await pumpHost(t, be);
    await t.tap(find.text('Unlock'));
    await t.pumpAndSettle();
    expect(find.text('Your free unlocks are used'), findsOneWidget);
    expect(find.textContaining('Call +'), findsNothing);
  });

  testWidgets('A roommate-only account is asked to also register as a tenant; yes keeps the same account', (t) async {
    var registered = false;
    Map<String, dynamic> me() => {'data': {'id': 1, 'name': 'Raj', 'phone': '+916000000001', 'roles': ['tenant'],
          'seeker_types': registered ? ['roommate', 'tenant'] : ['roommate'], 'needs_tenant_registration': !registered}};
    final be = FakeBackend()
      ..on('GET me', (_) => (200, me()))
      ..on('POST me/roles', (r) { registered = true; return (200, me()); })
      ..on('GET properties/$id/contact', (_) => (200, {'data': {'unlocked': false, 'contact': null, 'access': access()}}))
      ..on('POST properties/$id/contact', (_) => (200, {'data': {'unlocked': true, 'used': 'free', 'contact': contact, 'access': access(freeLeft: 2)}}));

    // "No" stops before anything is spent.
    await pumpHost(t, be, signedIn: true);
    expect(find.text('Register as a tenant too?'), findsOneWidget);
    await t.tap(find.text('No'));
    await t.pumpAndSettle();
    expect(be.requests.where((r) => r.method == 'POST'), isEmpty);

    // "Yes" registers the same account as a tenant too and carries on to the normal free unlock.
    await t.tap(find.text('Open'));
    await t.pumpAndSettle();
    await t.tap(find.text('Yes, register'));
    await t.pumpAndSettle();
    expect(registered, isTrue);
    expect(be.requests.firstWhere((r) => r.method == 'POST').body, contains('"role":"tenant"'));
    expect(find.text('Unlock owner contact?'), findsOneWidget);
    await t.tap(find.text('Unlock'));
    await t.pumpAndSettle();
    expect(find.text('Call +919839011111'), findsOneWidget);
    expect(AppScope.read(t.element(find.byType(Scaffold).first)).me!.rolesText(false), 'Roommate, Tenant');
  });

  testWidgets('Everything free (launch): unlocks straight away, no confirm or plans', (t) async {
    final free = {...access(), 'all_free': true};
    final be = FakeBackend()
      ..on('GET properties/$id/contact', (_) => (200, {'data': {'unlocked': false, 'contact': null, 'access': free}}))
      ..on('GET me/contact-access', (_) => (200, {'data': free}))
      ..on('POST properties/$id/contact', (_) => (200, {'data': {'unlocked': true, 'used': 'launch', 'contact': contact, 'access': free}}));
    await pumpHost(t, be);

    expect(find.text('Unlock'), findsNothing);
    expect(find.textContaining('plan'), findsNothing);
    expect(be.requests.where((r) => r.method == 'POST'), hasLength(1));
    expect(find.text('Call +919839011111'), findsOneWidget);
  });
}
