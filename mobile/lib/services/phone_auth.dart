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

  @override
  Future<void> sendCode(String phone10, {required void Function(String idToken) onAutoVerified}) {
    final sent = Completer<void>();
    debugPrint('RM phone: verifyPhoneNumber started');
    void fail(Object e) {
      if (sent.isCompleted) return;
      final code = e is FirebaseAuthException ? e.code : e.runtimeType.toString();
      debugPrint('Firebase verifyPhoneNumber failed: $e');
      sent.completeError(PhoneAuthError(message(code)));
    }
    _auth.verifyPhoneNumber(
      phoneNumber: '+91$phone10',
      forceResendingToken: _resendToken,
      timeout: const Duration(seconds: 60),
      verificationCompleted: (cred) async {
        debugPrint('RM phone: verificationCompleted (auto)');
        try {
          onAutoVerified(await _tokenFor(cred));
        } catch (_) {/* the user can still type the code */}
        if (!sent.isCompleted) sent.complete();
      },
      verificationFailed: fail,
      codeSent: (id, resendToken) {
        debugPrint('RM phone: codeSent');
        _verificationId = id;
        _resendToken = resendToken;
        if (!sent.isCompleted) sent.complete();
      },
      codeAutoRetrievalTimeout: (id) => _verificationId = id,
    ).catchError(fail);
    // Firebase sometimes never answers (for example when its security check can't finish).
    // Stop waiting so the screen never sits on "Sending…" forever.
    return sent.future.timeout(const Duration(seconds: 75), onTimeout: () {
      throw PhoneAuthError('The code could not be sent (no answer from the security check). '
          'Please check your internet and try again. (timeout)');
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

class PhoneAuthError implements Exception {
  PhoneAuthError(this.message);
  final String message;
  @override
  String toString() => message;
}
