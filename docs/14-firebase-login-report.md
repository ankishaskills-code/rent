# Firebase phone login

Why: SMS through MSG91 needs DLT registration first. With Firebase, Google sends the SMS, so the site
can launch without DLT. The old OTP system is kept and can be switched back with one setting.

## How it works
1. The website or app asks Firebase to send a code to `+91XXXXXXXXXX` (website: invisible reCAPTCHA;
   Android: Play Integrity, and the code is often read automatically).
2. After the right code, Firebase gives a signed **ID token**.
3. The app sends the token to `POST /auth/firebase`. The server checks Google's signature, project,
   issuer, expiry and that it was a phone login, then logs the user in with our normal session.
4. A new number gets `needs_signup` first; the user adds name and role, and only then is the account made.

The server never trusts a phone number sent by the browser; it only trusts the signed token.
Firebase's own browser session is signed out right away; our HttpOnly cookie / app token is the session.

## Settings
`AUTH_PHONE_PROVIDER=firebase|server` plus `FIREBASE_*` values (see `docs/firebase-phone-login-setup.md`).
In Firebase mode the old `/auth/otp/*` endpoints answer `409 use_firebase`. Password reset uses a
Firebase token for the same number.

## Found and fixed while testing
The login rate limit keyed every request without a `phone` field into one shared bucket, so in
Firebase mode only 5 people per minute could log in across the whole site. It now limits by IP,
and by number only when a number is sent. A test covers it.

## Tests
- Backend `tests/Feature/FirebaseAuthTest.php` (9 tests): real RSA-signed tokens against a faked Google key
  endpoint; rejects wrong key, unknown key, `alg: none`, expired, future-dated, wrong project/issuer,
  empty subject, non-phone login, edited phone number, garbage, non-Indian numbers; emulator tokens
  refused in production. Full suite: 180 passed.
- App `test/firebase_login_test.dart` (3 tests). `flutter analyze` clean; 14 tests pass; release APK builds.
- Website checked in a real browser against the official Firebase Auth emulator: wrong code message,
  new user sign-up with role, returning user login, HttpOnly session cookie, no console errors.
- Not yet tested: real SMS from Google and a real Android phone. That needs your Firebase project
  (Blaze plan) and `google-services.json`.

## Content-Security-Policy
Allows Google's Identity Toolkit, Secure Token and reCAPTCHA hosts. The local emulator host is allowed
only in development builds.
