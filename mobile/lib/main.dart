import 'package:flutter/material.dart';

import 'core/api.dart';
import 'core/theme.dart';
import 'screens/shell.dart';
import 'services/phone_auth.dart';
import 'services/push.dart';
import 'state/app_state.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final state = AppState(Api());
  await state.init();
  await PushService.init(state); // no-op unless Firebase is configured
  if (PushService.enabled) state.phoneVerifier = FirebasePhoneVerifier(); // Firebase is initialised
  runApp(RentMatchApp(state: state));
}

class RentMatchApp extends StatelessWidget {
  const RentMatchApp({super.key, required this.state});
  final AppState state;
  @override
  Widget build(BuildContext context) => AppScope(
        state: state,
        child: MaterialApp(
          title: 'RentMatch',
          debugShowCheckedModeBanner: false,
          scaffoldMessengerKey: PushService.messengerKey,
          theme: buildTheme(),
          home: const Shell(),
        ),
      );
}
