import 'package:flutter/material.dart';
import 'package:package_info_plus/package_info_plus.dart';

import 'core/api.dart';
import 'core/config.dart';
import 'core/theme.dart';
import 'screens/shell.dart';
import 'services/app_update.dart';
import 'services/phone_auth.dart';
import 'services/push.dart';
import 'state/app_state.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final state = AppState(Api())
    ..updateChecker = AppUpdateChecker()
    ..appVersion = (() async => (await PackageInfo.fromPlatform()).version);
  await state.init();
  await PushService.init(state); // no-op unless Firebase is configured
  if (PushService.enabled) state.phoneVerifier = FirebasePhoneVerifier(); // Firebase is initialised
  runApp(RentMyGharApp(state: state));
}

class RentMyGharApp extends StatelessWidget {
  const RentMyGharApp({super.key, required this.state});
  final AppState state;
  @override
  Widget build(BuildContext context) => AppScope(
        state: state,
        child: MaterialApp(
          title: AppConfig.brand,
          debugShowCheckedModeBanner: false,
          scaffoldMessengerKey: PushService.messengerKey,
          navigatorKey: PushService.navigatorKey,
          theme: buildTheme(),
          home: const Shell(),
        ),
      );
}
