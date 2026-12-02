# Phase 1 — Environment Inspection Report

Inspected: 2026-12-01 · Cloud container (Ubuntu 24.04.5, 4 vCPU, 15 GB RAM, ~60 GB free disk)

## A. Existing project

| Check | Result |
|---|---|
| Existing source code | **None** — `/home/user` was empty. No framework, no database, no git repo. |
| Existing database | **None** |
| Consequence | Greenfield build. Nothing to preserve. A new repo was initialised at `rentmatch/`. |

> ⚠️ This container is **ephemeral**. Work survives only if it is pushed to a GitHub repository. A remote repo is required before Phase 3.

## B. Installed software

| Tool | Status | Needed for |
|---|---|---|
| PHP 8.3.6 (pdo_mysql, redis, gd, intl, sodium, zip, bcmath‑less) | ✅ Installed | Laravel 11/12 backend |
| Composer 2.8.12 | ✅ Installed | PHP dependencies |
| Node 22.23 / npm 10.9 | ✅ Installed | Next.js website + admin |
| Redis 7.0.15 | ✅ Installed | Cache, queues, rate limits |
| MySQL 8.0.46 | ⚙️ Not installed, **available via apt** | Primary database |
| PostgreSQL client 16 | Installed (not used) | — |
| Java 21, Gradle 8.14 | ✅ Installed | Android build toolchain |
| Flutter / Dart SDK | ❌ Missing — download host reachable | Android app |
| Android SDK | ❌ Missing — **`dl.google.com` blocked** by network policy | Building the APK |
| Docker | CLI only, no daemon | Not required |
| Chromium + Playwright | ✅ Pre-installed | E2E / responsive UI tests |

Note: `bcmath` is not listed among PHP modules; money is stored as integer paise, so it is not required.

## C. Network reachability (through the session proxy)

| Host | Result | Impact |
|---|---|---|
| repo.packagist.org, registry.npmjs.org, pub.dev | ✅ | Dependency installs work |
| storage.googleapis.com | ✅ | Flutter SDK download possible |
| dl.google.com | ❌ Blocked | **Cannot build Android APK** until allowed |
| api.razorpay.com | ❌ Blocked | Live payment calls blocked; webhook signature logic can still be built and unit-tested |
| SMS provider (e.g. api.msg91.com) | ❌ Blocked | Live OTP blocked; a `log` SMS driver is used in dev only |
| fcm.googleapis.com | reachable | Push notifications (needs Firebase credentials) |

## D. Missing services / credentials (needed before production)

| Item | Needed by phase | Who provides |
|---|---|---|
| GitHub repository to push code | **Phase 3 (now)** | You |
| Launch city name (e.g. Lucknow) + 10–20 real localities | Phase 3 seeders | You |
| Brand name / domain | Phase 9 | You |
| SMS/OTP provider keys (MSG91 / Twilio / 2Factor) + DLT template ID | Phase 3 (prod) | You |
| Razorpay Key ID, Key Secret, Webhook Secret (test mode first) | Phase 8 | You |
| Firebase project (FCM server key + `google-services.json`) | Phase 10 | You |
| Object storage (AWS S3 / Cloudflare R2 / DigitalOcean Spaces) | Phase 12 (local disk until then) | You |
| Google Maps / OpenStreetMap choice + API key | Phase 4/9 | You |
| SMTP / email provider | Phase 7 | You |
| Production server (VPS) + domain DNS | Phase 12 | You |
| Network allowance for `dl.google.com` (Android SDK) | Phase 10 | Environment setting |

## E. Capability summary

- **Can build & test fully here:** Laravel API, MySQL schema, auth, listings, search, roommate matching, PG module, admin panel, subscriptions (with signed-webhook tests), Next.js website, automated tests, Playwright UI checks.
- **Can write but not compile here (yet):** Flutter Android app — needs Android SDK host allowed.
- **Cannot do from here:** real SMS, real payments, real push, production deployment — these need your credentials/server.
