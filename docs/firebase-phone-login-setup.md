# Set up Firebase phone login

With Firebase, Google sends the OTP SMS, so you don't need DLT registration or an SMS company.
It takes about 20–30 minutes.

## 1. Create the Firebase project
1. Go to console.firebase.google.com and sign in with a Google account.
2. **Add project** → name it (for example `rentmatch`). Google Analytics is optional.
3. Note the **Project ID** (Project settings → General).

## 2. Turn on phone sign-in
1. **Build → Authentication → Get started**.
2. **Sign-in method → Phone → Enable → Save**.
3. **Settings → SMS region policy → Allow** only **India**. This stops SMS fraud from other countries,
   which would cost you money.
4. **Settings → Authorized domains** → add your website domain (for example `rentmyghar.com`
   and `www.rentmyghar.com`). `localhost` is there by default for testing.
5. Optional while testing: **Sign-in method → Phone → Phone numbers for testing** — add a number
   with a fixed code. Those numbers never get a real SMS and don't count towards your SMS quota.
   **Remove them before launch.**

## 3. Billing (needed for real SMS)
Phone sign-in sends real SMS only on the **Blaze (pay as you go)** plan. Upgrade from the bottom-left of
the console and add a card. Check Firebase's pricing page for the current per-SMS price for India.
Set a **budget alert** in Google Cloud billing so you get an email if costs go up.

## 4. Website
1. **Project settings → General → Your apps → Add app → Web (</>)**. Name it `RentMyGhar web`.
   Hosting is not needed.
2. Firebase shows a config. Copy these values into the **backend** `.env` on the server:
   ```
   AUTH_PHONE_PROVIDER=firebase
   FIREBASE_PROJECT_ID=<projectId>
   FIREBASE_WEB_API_KEY=<apiKey>
   FIREBASE_AUTH_DOMAIN=<authDomain>
   FIREBASE_WEB_APP_ID=<appId>
   ```
   These web values are public by design (every Firebase website sends them to browsers).
   Protection comes from Authorized domains, the SMS region policy and reCAPTCHA.
   Do **not** set `FIREBASE_AUTH_EMULATOR_HOST` on the server.
3. Run `php artisan config:cache`. The login page switches to Firebase within a minute.

## 5. Android app
1. **Project settings → Your apps → Add app → Android**. Package name: `com.rentmyghar.app`.
2. Add the **SHA-1 and SHA-256** fingerprints of the key you sign the app with
   (`keytool -list -v -keystore your-release.jks`). If you publish on Google Play, also add the
   fingerprints from **Play Console → App integrity → App signing**. Without these, phone login fails on phones.
3. Download `google-services.json` and put it in `mobile/android/app/` (it is not committed to git).
   The same file also turns on push notifications.
4. In Google Cloud console for the same project, make sure the **Play Integrity API** is enabled
   (Firebase uses it to check the request comes from your real app).
5. Build the app as usual. It reads the login mode from the server, so no other change is needed.

## 6. Check it works
- Open the website login, enter your number, you should get an SMS from Google with a code.
- New number → after the code it asks for your name and role. Existing number → logs straight in.
- Do the same in the app. On many Android phones the code is read automatically.

## Switching back to MSG91 later
Set `AUTH_PHONE_PROVIDER=server` and the MSG91 keys (see `.env.example`), then `php artisan config:cache`.
Existing accounts keep working because accounts are tied to the phone number, not to Firebase.
