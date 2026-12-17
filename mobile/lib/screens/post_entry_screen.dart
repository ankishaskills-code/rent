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
    if (!app.signedIn) return LoginScreen(reason: context.t('Log in to list your room, flat or PG — it\'s free.', 'अपना कमरा, फ़्लैट या पीजी लिस्ट करने के लिए लॉग इन करें — यह मुफ़्त है।'), ownerIntent: true);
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
        appBar: AppBar(title: Text(context.t('List your property', 'अपनी प्रॉपर्टी लिस्ट करें'))),
        body: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            const Icon(Icons.add_home_outlined, size: 56, color: Brand.teal),
            const SizedBox(height: 12),
            Text(context.t('List free in minutes', 'मिनटों में मुफ़्त लिस्ट करें'), textAlign: TextAlign.center, style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
            const SizedBox(height: 6),
            Text(context.t('Get enquiries on chat, WhatsApp or call — your number stays private unless you choose.', 'चैट, WhatsApp या कॉल पर पूछताछ पाएँ — आपका नंबर तब तक छिपा रहता है जब तक आप न चाहें।'), textAlign: TextAlign.center, style: TextStyle(color: Brand.muted)),
            const SizedBox(height: 24),
            FilledButton(onPressed: () => become('owner'), child: Text(context.t('Post your home / rooms', 'अपना घर / कमरे डालें'))),
            const SizedBox(height: 8),
            OutlinedButton(onPressed: () => become('pg_owner'), child: Text(context.t('Post your PG or hostel', 'अपना पीजी या हॉस्टल डालें'))),
            const SizedBox(height: 8),
            OutlinedButton(onPressed: () => become('agent'), child: Text(context.t('Post property / plot (dealer)', 'प्रॉपर्टी / प्लॉट डालें (डीलर)'))),
          ]),
        ),
      );
    }
    return const OwnerListingsScreen(embedded: true);
  }
}
