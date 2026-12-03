# Phase 3 report — Backend foundation, database & authentication

Status: **complete** (45 automated tests passing on MySQL 8)

## Completed
- Laravel 13 API in `backend/` (PHP 8.3), MySQL 8, Redis cache/queue, Asia/Kolkata timezone.
- **Full database schema** — 56 tables via migrations (all domains from the architecture doc, incl. listings, roommates, PG rooms, messaging, verification, billing, notifications, CMS, audit logs) with foreign keys, indexes, unique constraints, FULLTEXT on listings and soft deletes.
- **Seeders (reference data only, re-runnable):** 6 roles + 30 admin permissions, Uttar Pradesh → **Lakhimpur Kheri** (launch city) + 12 areas with Hindi names (mohallas: Kashi Nagar, Bahadur Nagar, Bajpai Colony; plus district towns), 7 category groups / 23 sub‑categories with per‑category field rules, 34 amenities, 4 plans (Free, ₹199 Premium, ₹399 Featured, ₹799 Business — editable), 16 settings, super admin from env.
- **Authentication:** mobile OTP register/login, password login, forgot password via OTP, logout / logout‑all, device sessions list & revoke, account deletion request with grace period, suspended‑account blocking.
- **OTP security:** HMAC‑hashed codes, 5‑min expiry, single use, 5 attempts, 60 s resend cooldown, per‑phone/hour and per‑IP limits, previous codes invalidated. Pluggable SMS driver (MSG91 / Twilio / log). The `log` driver throws in production — no fixed OTPs.
- **RBAC:** spatie/laravel-permission; admin cannot manage roles/settings/refunds; super admin passes all checks; admin roles can't be self‑assigned.
- Profile API (tenant/owner details, avatar upload with type/size validation, add role, change password).
- Public reference APIs (cities, localities, categories, amenities, plans, config) with caching; private settings never exposed.
- API docs: `docs/api/README.md`. GitHub Actions CI runs the test suite on every push.

## Files
- `backend/database/migrations/*` (4 domain migrations + Laravel/Sanctum/Spatie tables)
- `backend/database/seeders/*`
- `backend/app/Models/*` (User, OtpCode, State, City, Locality, OwnerProfile, TenantProfile, PropertyCategory, Amenity, SubscriptionPlan, Setting, AuditLog)
- `backend/app/Services/{Auth,Sms,Audit}/*`, `backend/app/Exceptions/OtpException.php`
- `backend/app/Http/Controllers/Api/V1/{Auth,Profile,Meta}Controller.php`, `Middleware/EnsureUserIsActive.php`, `Resources/UserResource.php`
- `backend/routes/api.php`, `backend/bootstrap/app.php`, `backend/app/Providers/AppServiceProvider.php`, `backend/config/rentmatch.php`
- `backend/tests/**` (Unit + Feature), `.github/workflows/backend-tests.yml`

## Tested
OTP register/login, single‑use, wrong‑attempt lockout, expiry, resend cooldown, hourly cap, route throttling, invalid phone, production refusal of log driver, password login + lockout, hashed passwords, forgot‑password (no number enumeration, revokes tokens, purpose separation), change password, sessions (incl. can't revoke another user's), suspension, deletion + cancel, profile validation (email unique, GSTIN, mass‑assignment protection), avatar file validation, RBAC, reference endpoints. Manual smoke test on a running server: send → verify → /me → logout → 401.

## Issues remaining / decisions pending
- **Launch city: Lakhimpur Kheri** (confirmed). Seeded areas are the district's towns/tehsils (Lakhimpur City, Kheri, Oel, Gola Gokarannath, Mohammadi, Mitauli, Palia Kalan, Nighasan, Dhaurahra). Other mohallas are **dynamic**: owners add them while listing (pending admin approval, hidden publicly until approved); admins can add directly. Per-locality coordinates/pincodes pending.
- Brand name still "RentMatch" placeholder.
- Real SMS needs provider keys + DLT template (not reachable from this environment).
- Account‑deletion purge job (after 30 days) is scheduled for Phase 7 with admin tools.

## Next: Phase 4
Listing CRUD with category‑aware validation, plan quotas, media upload pipeline (WebP variants, limits), listing lifecycle (draft → pending → active → paused/rented/expired), public listing API, search with filters/sorting/pagination/suggestions, duplicate detection.
