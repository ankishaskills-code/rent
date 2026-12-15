import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:webview_flutter/webview_flutter.dart';
import 'package:webview_flutter_android/webview_flutter_android.dart';

import '../state/app_state.dart';
import '../core/config.dart';
import '../services/diagnostics.dart';

/// Fallback phone check for networks where Firebase's native check can't reach Google (seen on some Wi-Fi).
/// Opens rentmyghar.com/app-login inside the app: the browser engine gets through, the user ticks
/// "I'm not a robot" and types the SMS code, and the page hands back a Firebase ID token.
class WebLoginScreen extends StatefulWidget {
  const WebLoginScreen({super.key, required this.phone10});
  final String phone10;

  /// Returns the Firebase ID token, or null if the user went back.
  static Future<String?> open(BuildContext context, String phone10) => Navigator.of(context).push<String>(MaterialPageRoute(builder: (_) => WebLoginScreen(phone10: phone10)));

  @override
  State<WebLoginScreen> createState() => _WebLoginScreenState();
}

class _WebLoginScreenState extends State<WebLoginScreen> {
  late final WebViewController _web;
  bool loading = true;
  String? error;
  final _site = Uri.parse(AppConfig.siteUrl);

  bool _isOurSite(Uri u) => u.scheme == 'https' && (u.host == _site.host || u.host == 'www.${_site.host}');

  @override
  void initState() {
    super.initState();
    Diagnostics.pageLog.clear();
    _web = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..addJavaScriptChannel('RMApp', onMessageReceived: _onMessage)
      ..setNavigationDelegate(
        NavigationDelegate(
          // Google's reCAPTCHA runs in frames; the page itself must stay on our site.
          onNavigationRequest: (r) => !r.isMainFrame || _isOurSite(Uri.parse(r.url)) ? NavigationDecision.navigate : NavigationDecision.prevent,
          onPageFinished: (_) {
            if (mounted) setState(() => loading = false);
          },
          onWebResourceError: (e) {
            Diagnostics.addPageStep('load error (${e.isForMainFrame == true ? 'page' : 'part'}): ${e.errorCode} ${e.description} ${e.url ?? ''}');
            if (e.isForMainFrame == true && mounted) {
              setState(() {
                loading = false;
                error = context.t('The page could not load. Please check your internet and try again.', 'पेज लोड नहीं हो सका। इंटरनेट जाँचें और फिर कोशिश करें।');
              });
            }
          },
        ),
      )
      ..setOnConsoleMessage((m) {
        if (m.level == JavaScriptLogLevel.error || m.level == JavaScriptLogLevel.warning) Diagnostics.addPageStep('console ${m.level.name}: ${m.message}');
      });
    // Google's robot check runs in its own frames; Android blocks their cookies by default, which makes
    // the check harder (more picture puzzles) or fail.
    final platform = _web.platform;
    if (platform is AndroidWebViewController) {
      AndroidWebViewCookieManager(const PlatformWebViewCookieManagerCreationParams()).setAcceptThirdPartyCookies(platform, true);
    }
    _web.loadRequest(_site.replace(path: '/app-login', queryParameters: {'phone': widget.phone10}));
  }

  Future<void> _onMessage(JavaScriptMessage m) async {
    // Accept the token only from our own page.
    final url = await _web.currentUrl();
    if (url == null || !_isOurSite(Uri.parse(url))) return;
    try {
      final data = jsonDecode(m.message);
      if (data is Map && data['type'] == 'log' && data['msg'] is String) {
        Diagnostics.addPageStep(data['msg'] as String);
        return;
      }
      if (data is Map && data['type'] == 'firebase_token' && data['token'] is String && mounted) {
        Navigator.of(context).pop(data['token'] as String);
      }
    } catch (_) {
      /* ignore anything else */
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(context.t('Verify your number', 'अपना नंबर सत्यापित करें')),
        actions: [
          IconButton(
            tooltip: context.t('Copy error details', 'गड़बड़ी का विवरण कॉपी करें'),
            icon: const Icon(Icons.copy_all_outlined),
            onPressed: () async {
              await Clipboard.setData(ClipboardData(text: await Diagnostics.report(null)));
              if (context.mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(context.t('Copied. Paste it in your message to RentMyGhar support.', 'कॉपी हो गया। इसे RentMyGhar सहायता को भेजे संदेश में पेस्ट करें।'))));
            },
          ),
        ],
      ),
      body: Column(
        children: [
          if (loading) const LinearProgressIndicator(minHeight: 2),
          if (error != null)
            Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                children: [
                  Text(error!, style: TextStyle(color: Colors.red.shade700)),
                  TextButton(
                    onPressed: () {
                      setState(() {
                        error = null;
                        loading = true;
                      });
                      _web.reload();
                    },
                    child: Text(context.t('Try again', 'फिर कोशिश करें')),
                  ),
                ],
              ),
            ),
          Expanded(child: WebViewWidget(controller: _web)),
        ],
      ),
    );
  }
}
