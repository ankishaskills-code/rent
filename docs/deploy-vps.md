# Put RentMyGhar live on your VPS

This guide is for a VPS running **Ubuntu 24.04** with **nginx** that may already host other sites
(for example ankisha.in). RentMyGhar is added next to them. The other sites' files and settings are not touched.

| Address | What it serves |
|---|---|
| `https://rentmyghar.com` | Website (`www.` redirects here) |
| `https://api.rentmyghar.com` | API for the website and the Android app, plus uploaded photos |

What the script sets up on the server:

- the `rentmyghar` Linux user
- the code in `/var/www/rentmyghar/app`
- the `rentmyghar` database and DB user
- its own PHP-FPM pool
- two new nginx sites
- the `rentmyghar-web` and `rentmyghar-queue` services
- the scheduler, run by cron
- daily database backups in `/var/backups/rentmyghar`

## Step 1: Cloudflare DNS (2 minutes)

Cloudflare → **rentmyghar.com** → **DNS** → **Records** → add 3 records. Use your VPS IP, and keep the
cloud **grey (DNS only)** for now:

| Type | Name | Content | Proxy |
|---|---|---|---|
| A | `@` | your VPS IP | DNS only (grey) |
| A | `www` | your VPS IP | DNS only (grey) |
| A | `api` | your VPS IP | DNS only (grey) |

The cloud stays grey during setup so the SSL certificate can be issued. You'll turn it orange in Step 4.

## Step 2: Run the installer on the VPS (10–15 minutes)

Log in to the VPS as root, then run:

```bash
curl -fsSL https://raw.githubusercontent.com/ankishaskills-code/rent/rename-rentmyghar/deploy/install.sh -o install.sh
```

```bash
sudo bash install.sh
```

It asks you two things:

- **your mobile number:** this becomes the admin account
- **an email address:** for SSL expiry notices

Then it does everything else and prints a summary. It first backs up `/etc/nginx` to `/root/rentmyghar-backups/`.
It also checks `nginx -t`: if the new config fails, it removes it again, so your other sites keep working.

You can run it again safely. It never overwrites the `.env` file.

## Step 3: Add your keys

Open the settings file on the server:

```bash
sudo nano /var/www/rentmyghar/app/backend/.env
```

Fill these in. Never put them in git, and never paste them in a chat.

- `FIREBASE_PROJECT_ID`, `FIREBASE_WEB_API_KEY`, `FIREBASE_AUTH_DOMAIN`, `FIREBASE_WEB_APP_ID`.
  These are needed for login. See [firebase-phone-login-setup.md](firebase-phone-login-setup.md).
  In Firebase → Authentication → Settings → Authorized domains, add `rentmyghar.com`.
- `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`. Use TEST keys first.
  The webhook URL is `https://api.rentmyghar.com/api/v1/webhooks/razorpay`.
- `FCM_PROJECT_ID`, `FCM_CREDENTIALS_PATH`. These are for push notifications (optional). Keep the JSON key
  file outside the app folder, readable by the `rentmyghar` user only.

Then apply the changes:

```bash
sudo bash /var/www/rentmyghar/app/deploy/update.sh
```

## Step 4: Turn on Cloudflare protection

1. In **DNS**, switch the 3 records to **Proxied (orange cloud)**.
2. **SSL/TLS → Overview → Full (strict)**. Do not use "Flexible", because it causes redirect loops.
3. **SSL/TLS → Edge Certificates**: turn on **Always Use HTTPS**, and set **Minimum TLS** to 1.2.
4. **Caching → Cache Rules → Create rule** called "Bypass API". Set it to: *Hostname equals `api.rentmyghar.com`*
   and URI path does **not** start with `/storage/` → **Bypass cache**. Cloudflare's default caching already
   leaves website pages alone and only caches static files (`/_next/static`, images).
5. Optional: **Email → Email Routing**. This forwards `support@rentmyghar.com` to your Gmail.

The server reads the visitor's real IP from Cloudflare (`CF-Connecting-IP`), so login limits and
rate limits work per visitor.

## Step 5: First login and launch checklist

1. Open `https://rentmyghar.com/login` and log in with the admin mobile number from Step 2.
2. Admin → **CMS pages**: create About, Terms, Privacy and Contact. The footer links to them.
3. Admin → **Settings**: check the contact price, plans and free unlocks.
4. Do a test payment with Razorpay TEST keys. Then switch to LIVE keys and run `update.sh`.

## Everyday commands

| Task | Command |
|---|---|
| Install new code | `sudo bash /var/www/rentmyghar/app/deploy/update.sh` |
| Website logs | `sudo journalctl -u rentmyghar-web -n 100` |
| API errors | `sudo tail -n 100 /var/www/rentmyghar/app/backend/storage/logs/laravel-$(date +%F).log` |
| Restart | `sudo systemctl restart rentmyghar-web rentmyghar-queue` |
| Backups | `ls -lh /var/backups/rentmyghar` (DB daily, 14 days; photos weekly) |
| Restore a DB backup | `gunzip -c FILE.sql.gz \| sudo mysql rentmyghar` |

## Android app download (rentmyghar.com/app)

The website offers the Android app at `/app` (with a QR code for computer visitors, a banner for Android phone
visitors, and links in the header, footer and homepage). These only appear once an app is published.

- The latest APK lives on the repository's `app-releases` branch (`RentMyGhar.apk` + `app.json` with its version and SHA-256).
- `update.sh` copies a newer version to `/var/www/rentmyghar/downloads` automatically. To do it by hand:
  `sudo bash /var/www/rentmyghar/app/deploy/publish-app.sh`
- To publish an APK file you copied to the server yourself:
  `sudo bash /var/www/rentmyghar/app/deploy/publish-app.sh /root/RentMyGhar-1.0.1.apk`
- No restart is needed: the website reads that folder on every request.
- Update message in the app (1.0.10 and later): when the app opens it asks `rentmyghar.com/app/version` and, if a newer
  version is published, shows "New version available" with **Update now** / **Later** (Later waits a day).
- To force very old versions to update, add `"min_supported": "1.0.10"` to `app.json` on the `app-releases` branch
  together with a new version. Apps older than that then show "Please update the app" with no Later button.

## Remove RentMyGhar from the server (if ever needed)

```bash
sudo systemctl disable --now rentmyghar-web rentmyghar-queue
sudo rm /etc/nginx/sites-enabled/rentmyghar-*.conf /etc/php/8.3/fpm/pool.d/rentmyghar.conf /etc/cron.d/rentmyghar
sudo systemctl reload nginx php8.3-fpm
```

These commands keep the database, the backups and `/var/www/rentmyghar` in place. Delete them by hand
only if you are sure.
