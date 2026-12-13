# RentMyGhar Android app (Flutter)

Talks to the same Laravel API as the website (`/api/v1`) with a bearer token stored in the Android Keystore (flutter_secure_storage).

**Tabs:** Home · Search · Post · Saved · Profile.
**Features:** OTP sign-up/login, home sections, search with filters (locality, type, rent, BHK, furnishing, gender, tenants, beds available, food, verified owners, amenities) and sorting with infinite scroll, listing detail (photos, PG rooms & free beds, details, amenities, owner card), chat with owner, visit request, call/WhatsApp per owner preference, save, report; messages (6 s polling while open), notifications, visits, roommate matches/requests/chat and profile form; owner: become owner, my listings with lifecycle actions, 4-step post/edit with photo upload and "add mohalla", PG rooms & beds; settings (per-event push switches, account deletion); push notifications via Firebase (optional).

## Requirements
- Flutter 3.47.x (Dart 3.13), Android SDK 36, JDK 17+.

## Run against a local API
```bash
cd backend && php artisan serve --host 0.0.0.0 --port 8000      # API
cd mobile && flutter run                                         # emulator → http://10.0.2.2:8000 by default
flutter run --dart-define=API_BASE_URL=http://192.168.1.20:8000  # physical phone on the same Wi-Fi
```
Plain `http://` works only in debug builds; release builds require HTTPS.

## Release build
```bash
flutter build apk --release --dart-define=API_BASE_URL=https://api.your-domain.in --dart-define=SITE_URL=https://your-domain.in
flutter build appbundle --release --dart-define=API_BASE_URL=https://api.your-domain.in   # for Google Play
```
**Signing:** create `android/key.properties` (git-ignored):
```
storeFile=/absolute/path/rentmatch-release.jks
storePassword=…
keyAlias=rentmatch
keyPassword=…
```
Generate the keystore once with `keytool -genkey -v -keystore rentmatch-release.jks -keyalg RSA -keysize 2048 -validity 10000 -alias rentmatch` and **back it up** — Play Store updates need the same key. Without `key.properties` the release is signed with debug keys (fine for testing, not for the Play Store).

## Push notifications (optional)
1. Firebase console → add an Android app with package `com.rentmyghar.app` → download `google-services.json` into `android/app/` (git-ignored).
2. Backend `.env`: `FCM_PROJECT_ID` and `FCM_CREDENTIALS_PATH` (service-account JSON stored outside the repo).
Without these, the app runs normally and notifications stay in-app.

## Tests
```bash
flutter analyze
flutter test
```
