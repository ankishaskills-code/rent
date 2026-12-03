import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import 'login_screen.dart';
import 'owner_screens.dart';

/// The "Post" tab: sign in → become an owner (one tap) → my listings with "Add listing".
class PostEntryScreen extends StatelessWidget {
  const PostEntryScreen({super.key});
  @override
  Widget build(BuildContext context) {
    final app = AppScope.of(context);
    if (!app.signedIn) return const LoginScreen(reason: 'Log in to list your room, flat or PG — it\'s free.', ownerIntent: true);
    if (!app.me!.isOwner) {
      Future<void> become(String role) async {
        try {
          await app.api.post('me/roles', {'role': role});
          await app.refreshMe();
        } catch (e) {
          if (context.mounted) toast(context, errText(e), error: true);
        }
      }
      return Scaffold(
        appBar: AppBar(title: const Text('List your property')),
        body: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            const Icon(Icons.add_home_outlined, size: 56, color: Brand.teal),
            const SizedBox(height: 12),
            const Text('List free in minutes', textAlign: TextAlign.center, style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
            const SizedBox(height: 6),
            const Text('Get enquiries on chat, WhatsApp or call — your number stays private unless you choose.', textAlign: TextAlign.center, style: TextStyle(color: Brand.muted)),
            const SizedBox(height: 24),
            FilledButton(onPressed: () => become('owner'), child: const Text('I own a home / flat / room')),
            const SizedBox(height: 8),
            OutlinedButton(onPressed: () => become('pg_owner'), child: const Text('I run a PG / hostel')),
            TextButton(onPressed: () => become('agent'), child: const Text('I\'m an agent')),
          ]),
        ),
      );
    }
    return const OwnerListingsScreen(embedded: true);
  }
}
