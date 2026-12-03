# Phase 10 report — Android app (Flutter) & push notifications

Status: **complete** (see "Verified" for what was run).

## Environment
- A personal cloud environment **`rent`** was created for this repository (approved by you) allowing the Android SDK / Flutter / Gradle hosts. Your Default environment was not changed.
- Toolchain: Flutter 3.47.9 (Dart 3.13), Android SDK 36 + build-tools 36.0.0, JDK 21.

## Backend additions (10a)
- `POST /devices`, `DELETE /devices` — register/unregister a phone for push (a token moves to whoever registers it last; max 10 devices per user).
- `GET/PUT /me/notification-preferences` — per-event push on/off.
- **FCM HTTP v1** channel: service-account JWT (RS256) → OAuth token (cached) → `messages:send`; uninstalled/rotated tokens are deleted automatically.
- `ActivityNotification` now queued, dispatched after DB commit, stored in-app and pushed unless the user turned that event off. Nothing is sent until `FCM_PROJECT_ID` + `FCM_CREDENTIALS_PATH` are configured.
- 4 new backend tests (152 total).

## The app (10b, 10c)
- Bottom navigation: **Home · Search · Post · Saved · Profile**, same teal/amber design as the website.
- Token in Android Keystore (flutter_secure_storage); 401 signs out automatically.
- Everything listed in `mobile/README.md` — browsing, search & filters, listing actions, chat, visits, notifications, roommates, owner listings with 4-step post/edit and photo upload, PG rooms & beds, settings with per-event push switches, account deletion.
- Push: Firebase is initialised only if `google-services.json` is present; the device registers after login, re-registers on token refresh, unregisters on logout; foreground messages show a snackbar.

## Bugs found & fixed
- **Backend: cached reference data broke on the second request** — Laravel 13 disables object unserialization from cache (`serializable_classes = false`, a good security default), but cities, localities, categories, amenities, config, banners, CMS pages and SEO meta were cached as Eloquent objects and came back as `__PHP_Incomplete_Class` from Redis. Production would have lost cities/localities/categories (website city pages 404, app home "couldn't load") after the first cache fill. Now only plain arrays are cached, and a regression test uses a real serializing cache store. Found while running the app against the live API.
- **Android package `in.rentmatch…` couldn't compile** (`in` is a Java keyword) → `com.rentmatch.app`.
- **Release builds had no INTERNET permission** (Flutter's template only adds it to the debug manifest) — the released app would have failed every API call. Added to the main manifest.
- Cleartext HTTP limited to debug builds; release requires HTTPS.
- OTP screen overflowed by 110 px on 360-dp phones — caught by a widget test at real phone size; fixed.
- Save/unsave toggle logic and a variable-shadowing compile error found by `flutter analyze`.

## Verified
- `flutter analyze`: no issues. `flutter test`: 7 unit/widget tests (API client query/token/errors, model parsing & ₹ formatting, OTP sign-up flow at phone size, search results/filters, empty state).
- **Release APK built** (R8-minified, 57 MB universal; arm64 / armv7 / x86_64): package `com.rentmatch.app`, label "RentMatch", targetSdk 36, permissions INTERNET, POST_NOTIFICATIONS and FCM's own.
- The same Dart code built for web and driven at Pixel 7 size against the live local API: home sections, search (11 listings), listing detail with gallery, price block, details and Chat / Visit / Call bar — no runtime errors.
- Backend: **153 tests passing**. CI now also builds the Android app (`.github/workflows/mobile.yml`).

## What you need to do for a real release
1. A live HTTPS API URL (Phase 12), then build with `--dart-define=API_BASE_URL=https://…`.
2. A release keystore (`android/key.properties`) — keep a backup; Play Store updates require the same key.
3. Optional push: Firebase project → `google-services.json` in `android/app/`, and `FCM_PROJECT_ID` / `FCM_CREDENTIALS_PATH` on the server.
4. App icon & store listing (screenshots, privacy policy URL) before Play Store submission. The launcher icon is still Flutter's default.

## Notes
- The APK built here points to a placeholder API domain, so it isn't useful to install yet.
- For the web preview only, images were served with CORS by a dev router; production Nginx should add `Access-Control-Allow-Origin` for `/storage` only if a browser canvas client needs it (the website and Android app don't).

## Next: Phase 11
Security review (incl. tightening CORS to the site's domain), performance (query plans, caching, load test), accessibility pass.
