import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../state/app_state.dart';
import 'common.dart';

/// "Suggestion box": a card on the home screen and a row in My account. Opens a sheet where anyone can
/// rate the app (optional) and write a suggestion. Messages reach Admin → Help & suggestions.
class SuggestionCard extends StatelessWidget {
  const SuggestionCard({super.key});
  @override
  Widget build(BuildContext context) => Card(
        child: ListTile(
          contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          leading: const CircleAvatar(backgroundColor: Brand.tealLight, child: Icon(Icons.lightbulb_outline, color: Brand.teal)),
          title: Text(context.t('Suggestion box', 'सुझाव पेटी'), style: const TextStyle(fontWeight: FontWeight.bold)),
          subtitle: Text(context.t('How was your experience? Tell us what we should improve.', 'आपका अनुभव कैसा रहा? बताइए हम क्या बेहतर करें।')),
          trailing: const Icon(Icons.chevron_right),
          onTap: () => SuggestionSheet.open(context, source: 'app_home'),
        ),
      );
}

class SuggestionSheet extends StatefulWidget {
  const SuggestionSheet({super.key, required this.source});
  final String source;

  static Future<void> open(BuildContext context, {required String source}) => showModalBottomSheet(
        context: context,
        isScrollControlled: true,
        showDragHandle: true,
        builder: (_) => SuggestionSheet(source: source),
      );

  @override
  State<SuggestionSheet> createState() => _SuggestionSheetState();
}

class _SuggestionSheetState extends State<SuggestionSheet> {
  final form = GlobalKey<FormState>();
  final message = TextEditingController();
  final phone = TextEditingController();
  int rating = 0;
  bool sending = false;
  bool sent = false;

  @override
  void dispose() {
    message.dispose();
    phone.dispose();
    super.dispose();
  }

  Future<void> send() async {
    if (!form.currentState!.validate()) return;
    setState(() => sending = true);
    try {
      await AppScope.read(context).api.post('suggestions', {
        'message': message.text.trim(),
        'source': widget.source,
        if (rating > 0) 'rating': rating,
        if (phone.text.trim().isNotEmpty) 'phone': phone.text.trim(),
      });
      if (mounted) setState(() => sent = true);
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    } finally {
      if (mounted) setState(() => sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final signedIn = AppScope.of(context).signedIn;
    final labels = [context.t('Poor', 'ख़राब'), context.t('Okay', 'ठीक-ठाक'), context.t('Good', 'अच्छा'), context.t('Very good', 'बहुत अच्छा'), context.t('Excellent', 'शानदार')];
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 0, 20, 20 + MediaQuery.viewInsetsOf(context).bottom),
      child: sent
          ? Column(mainAxisSize: MainAxisSize.min, children: [
              const Icon(Icons.check_circle, color: Brand.teal, size: 48),
              const SizedBox(height: 8),
              Text(context.t('Thank you!', 'धन्यवाद!'), style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
              const SizedBox(height: 4),
              Text(context.t('Your suggestion helps us make RentMyGhar better.', 'आपके सुझाव से हम RentMyGhar को और बेहतर बनाएँगे।'), textAlign: TextAlign.center),
              const SizedBox(height: 16),
              SizedBox(width: double.infinity, child: FilledButton(onPressed: () => Navigator.pop(context), child: Text(context.t('Done', 'ठीक है')))),
            ])
          : Form(
              key: form,
              child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(context.t('Suggestion box', 'सुझाव पेटी'), style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                const SizedBox(height: 4),
                Text(context.t('How was your experience? Tell us what we should improve.', 'आपका अनुभव कैसा रहा? बताइए हम क्या बेहतर करें।'), style: const TextStyle(color: Brand.muted)),
                const SizedBox(height: 12),
                Row(children: [
                  for (var n = 1; n <= 5; n++)
                    IconButton(
                      tooltip: labels[n - 1],
                      visualDensity: VisualDensity.compact,
                      onPressed: () => setState(() => rating = rating == n ? 0 : n),
                      icon: Icon(n <= rating ? Icons.star : Icons.star_border, color: n <= rating ? Colors.amber.shade600 : Brand.muted, size: 30),
                    ),
                  if (rating > 0) Padding(padding: const EdgeInsets.only(left: 4), child: Text(labels[rating - 1])),
                ]),
                const SizedBox(height: 8),
                TextFormField(
                  controller: message,
                  maxLines: 4,
                  maxLength: 1000,
                  autofocus: true,
                  decoration: InputDecoration(hintText: context.t('Write your suggestion or problem here…', 'अपना सुझाव या समस्या यहाँ लिखें…'), border: const OutlineInputBorder()),
                  validator: (v) => (v ?? '').trim().length < 5 ? context.t('Please write a little more.', 'थोड़ा और लिखें।') : null,
                ),
                if (!signedIn) ...[
                  const SizedBox(height: 8),
                  TextFormField(
                    controller: phone,
                    keyboardType: TextInputType.phone,
                    maxLength: 13,
                    decoration: InputDecoration(
                      labelText: context.t('Mobile number (optional, if you want a reply)', 'मोबाइल नंबर (ज़रूरी नहीं, जवाब चाहिए तो)'),
                      border: const OutlineInputBorder(), counterText: ''),
                  ),
                ],
                const SizedBox(height: 12),
                SizedBox(
                  width: double.infinity,
                  child: FilledButton(
                    onPressed: sending ? null : send,
                    child: Text(sending ? context.t('Sending…', 'भेजा जा रहा है…') : context.t('Send suggestion', 'सुझाव भेजें')),
                  ),
                ),
              ]),
            ),
    );
  }
}
