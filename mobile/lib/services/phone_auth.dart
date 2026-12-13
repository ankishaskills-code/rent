import 'dart:async';

import 'package:firebase_auth/firebase_auth.dart';
import 'package:flutter/foundation.dart';

/// Proves the user owns a phone number and returns a Firebase ID token for our server to verify.
/// An interface so screens can be tested without Firebase.
abstract class PhoneVerifier {
  /// Sends the SMS. On many Android phones the code is read automatically;
  /// then [onAutoVerified] receives the ID token and the user doesn't need to type anything.
  Future<void> sendCode(String phone10, {required void Function(String idToken) onAutoVerified});

  /// Checks the code the user typed and returns the ID token.
  Future<String> confirm(String code);
}

class FirebasePhoneVerifier implements PhoneVerifier {
  FirebasePhoneVerifier({FirebaseAuth? auth}) : _auth = auth ?? FirebaseAuth.instance;
  final FirebaseAuth _auth;
  String? _verificationId;
  int? _resendToken;

  int _attempt = 0;

  /// On some Wi-Fi networks Firebase's native requests to Google hang for a minute or more. If nothing
  /// comes back in 15 seconds we throw [PhoneAuthNoAnswer]; the login screen then uses the in-app web check.
  @override
  Future<void> sendCode(String phone10, {required void Function(String idToken) onAutoVerified}) async {
    final attempt = ++_attempt; // answers from an earlier, abandoned attempt are ignored
    bool current() => attempt == _attempt;
    final sent = Completer<void>();
    debugPrint('RM phone: verifyPhoneNumber started');
    void fail(Object e) {
      if (sent.isCompleted || !current()) return;
      final code = e is FirebaseAuthException ? e.code : e.runtimeType.toString();
      debugPrint('RM phone: verifyPhoneNumber failed: $e');
      sent.completeError(PhoneAuthError(message(code)));
    }
    _auth.verifyPhoneNumber(
      phoneNumber: '+91$phone10',
      forceResendingToken: _resendToken,
      timeout: const Duration(seconds: 60),
      verificationCompleted: (cred) async {
        if (!current()) return;
        debugPrint('RM phone: verificationCompleted (auto)');
        try {
          onAutoVerified(await _tokenFor(cred));
        } catch (_) {/* the user can still type the code */}
        if (!sent.isCompleted) sent.complete();
      },
      verificationFailed: fail,
      codeSent: (id, resendToken) {
        if (!current()) return;
        debugPrint('RM phone: codeSent');
        _verificationId = id;
        _resendToken = resendToken;
        if (!sent.isCompleted) sent.complete();
      },
      codeAutoRetrievalTimeout: (id) { if (current()) _verificationId = id; },
    ).catchError(fail);
    // Firebase sometimes never answers. Stop waiting so the screen never sits on "Sending…" forever.
    return sent.future.timeout(const Duration(seconds: 15), onTimeout: () {
      debugPrint('RM phone: no answer in 15s');
      throw PhoneAuthNoAnswer();
    });
  }

  @override
  Future<String> confirm(String code) async {
    final id = _verificationId;
    if (id == null) throw PhoneAuthError('Please ask for a new code.');
    try {
      return await _tokenFor(PhoneAuthProvider.credential(verificationId: id, smsCode: code));
    } on FirebaseAuthException catch (e) {
      throw PhoneAuthError(message(e.code));
    }
  }

  Future<String> _tokenFor(PhoneAuthCredential cred) async {
    final result = await _auth.signInWithCredential(cred);
    final token = await result.user!.getIdToken();
    await _auth.signOut(); // our own API token is the session; Firebase is only used to prove the number
    return token!;
  }

  static String message(String code) => switch (code) {
        'invalid-verification-code' => 'That code is not correct. Please check and try again.',
        'session-expired' || 'code-expired' => 'This code has expired. Please ask for a new one.',
        'invalid-phone-number' => 'Enter a valid 10-digit mobile number.',
        'too-many-requests' => 'Too many tries from this phone. Please try again later.',
        'quota-exceeded' => 'We can\'t send SMS right now. Please try again in a while.',
        'network-request-failed' => 'No internet connection. Please try again.',
        'app-not-authorized' || 'missing-client-identifier' || 'invalid-app-credential' || 'missing-app-credential' =>
          'This app copy could not be verified by Google. Please download the app again from rentmyghar.com/app. ($code)',
        'captcha-check-failed' || 'web-context-cancelled' || 'web-context-already-presented' || 'web-network-request-failed' =>
          'The security check was not finished. Please tap Send code again. ($code)',
        'billing-not-enabled' || 'operation-not-allowed' => 'SMS login is not active yet. Please try again later. ($code)',
        'user-disabled' => 'This number has been blocked. Contact support.',
        _ => 'Something went wrong. Please try again. ($code)',
      };
}

/// Firebase's native check gave no answer in time (slow or blocked network path to Google).
class PhoneAuthNoAnswer implements Exception {}

class PhoneAuthError implements Exception {
  PhoneAuthError(this.message);
  final String message;
  @override
  String toString() => message;
}
