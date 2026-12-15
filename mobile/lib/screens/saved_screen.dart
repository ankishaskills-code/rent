import 'package:flutter/material.dart';

import '../core/models.dart';
import '../state/app_state.dart';
import '../widgets/common.dart';
import 'listing_screen.dart';

class SavedScreen extends StatefulWidget {
  const SavedScreen({super.key});
  @override
  State<SavedScreen> createState() => _SavedScreenState();
}

class _SavedScreenState extends State<SavedScreen> {
  List<Map<String, dynamic>> rows = [];
  bool loading = true;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  Future<void> load() async {
    try {
      final r = await AppScope.read(context).api.get('favourites');
      setState(() => rows = (r['data'] as List).map((e) => Map<String, dynamic>.from(e)).toList());
    } catch (e) {
      if (mounted) toast(context, errText(e), error: true);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(context.t('Saved places', 'सेव की गई जगहें'))),
      body: RefreshIndicator(
        onRefresh: load,
        child: loading
            ? const Center(child: CircularProgressIndicator())
            : rows.isEmpty
                ? ListView(children: [SizedBox(height: 120), EmptyState(icon: Icons.favorite_border, title: context.t('Nothing saved yet', 'अभी कुछ सेव नहीं किया'), text: context.t('Tap ♡ on a listing to keep it here.', 'किसी लिस्टिंग पर ♡ दबाएँ, वह यहाँ आ जाएगी।'))])
                : ListView.separated(
                    padding: const EdgeInsets.all(16),
                    itemCount: rows.length,
                    separatorBuilder: (_, _) => const SizedBox(height: 12),
                    itemBuilder: (_, i) {
                      final r = rows[i];
                      final prop = Map<String, dynamic>.from(r['property']);
                      if (r['available'] != true) {
                        return Card(child: ListTile(title: Text(prop['title'] as String), subtitle: Text(context.t('No longer available', 'अब उपलब्ध नहीं')), trailing: IconButton(icon: const Icon(Icons.delete_outline), onPressed: () async {
                          await AppScope.read(context).api.delete('favourites/${prop['id']}');
                          load();
                        })));
                      }
                      final p = PropertyCard.from(prop);
                      return PropertyTile(p, onTap: () async { await Navigator.push(context, MaterialPageRoute(builder: (_) => ListingScreen(id: p.id))); load(); });
                    },
                  ),
      ),
    );
  }
}
