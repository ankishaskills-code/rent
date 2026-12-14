# Phase 2 — Architecture, Database Schema & UI/UX Plan

Brand: **RentMyGhar** (rentmyghar.com). Launch city: **Lakhimpur Kheri, Uttar Pradesh**.

## 1. System overview

```
 ┌──────────────┐   ┌──────────────┐   ┌──────────────┐
 │ Next.js Web  │   │ Flutter App  │   │ Admin Panel  │
 │ (SSR + SEO)  │   │ (Android)    │   │ (Next.js /admin, RBAC)
 └──────┬───────┘   └──────┬───────┘   └──────┬───────┘
        │  HTTPS JSON  /api/v1  (Sanctum tokens)
        └──────────────────┬──────────────────┘
                   ┌───────▼────────┐
                   │  Laravel API   │── Razorpay (webhooks, HMAC verified)
                   │  (single core) │── SMS driver (MSG91/Twilio/log)
                   └─┬──────┬─────┬─┘── FCM / Mail
              ┌──────▼┐ ┌───▼───┐ ┌▼──────────────┐
              │MySQL 8│ │ Redis │ │ S3/R2 + CDN   │
              │(single│ │cache, │ │ media (public)│
              │source)│ │queues │ │ docs (private,│
              └───────┘ │limits │ │  encrypted)   │
                        └───────┘ └───────────────┘
```

One backend, one database, shared by web, app and admin.

### Repository layout (monorepo)

```
rentmatch/
├── backend/        Laravel 12 API (+ queue workers, scheduler)
├── web/            Next.js 15 (public site + /dashboard + /admin)
├── mobile/         Flutter app (Android)
├── docs/           Architecture, API (OpenAPI), deployment, backup guides
└── .github/        CI (tests on every push)
```

**Admin choice:** Admin lives inside the Next.js app under `/admin`, protected by role + permission checks enforced **on the API** (UI hiding is cosmetic only). This avoids a second frontend stack. (Alternative: Filament inside Laravel — faster to build, but a different UI stack.)

## 2. Backend design (Laravel)

- **Auth:** Laravel Sanctum bearer tokens (app) + HttpOnly cookie sessions (web). OTP via `SmsGateway` interface → drivers `msg91`, `twilio`, `log` (log is refused when `APP_ENV=production`). OTPs hashed, 5‑min expiry, max 5 attempts, resend cooldown, per‑phone + per‑IP rate limits.
- **RBAC:** `spatie/laravel-permission` — roles: tenant, owner, pg_owner, agent, admin, super_admin; granular permissions (e.g. `listings.approve`, `verifications.view_documents`).
- **Modules (domain folders):** Auth, Users, Locations, Listings, Search, Media, Roommates, PG, Enquiries, Messaging, Visits, Favourites, Verification, Reports, Billing, Notifications, CMS/SEO, Settings, Audit.
- **Policies** on every model; FormRequests for all input; API Resources hide private fields (phone shown only after consent/enquiry rules).
- **Queues (Redis):** image resizing (WebP, 3 sizes), notifications, sitemap rebuild, subscription expiry.
- **Scheduler:** expire subscriptions, expire listings (renewal reminder), expire verifications, clean OTPs.
- **Money:** stored as integer **paise**; display in ₹ with `en-IN` formatting. Timezone Asia/Kolkata.
- **i18n:** all UI strings via translation keys (`en` now, `hi` ready); category/amenity names have translatable columns.

## 3. Database schema (MySQL 8, InnoDB, utf8mb4)

All tables have `id` (BIGINT), `created_at`, `updated_at`; ⓢ = soft deletes.

| Table | Key columns | Indexes / constraints |
|---|---|---|
| **users** ⓢ | name, phone (unique), email (unique, null), password (bcrypt, null), phone_verified_at, status (active/suspended/deletion_requested), last_login_at, locale | unique(phone) |
| roles / permissions / model_has_* | spatie standard | |
| **otp_codes** | phone, code_hash, purpose, attempts, expires_at, ip | idx(phone,purpose) |
| **owner_profiles** | user_id, type (owner/pg_owner/agent), business_name, rera_no, verification_status | unique(user_id) |
| **tenant_profiles** | user_id, occupation, gender, preferred_city_id | unique(user_id) |
| **states / cities / localities** | name, slug, is_active, lat/lng; locality → city → state | unique(city_id, slug) |
| **property_categories** | parent_id (HOME/FLAT/ROOM/PG/HOSTEL/ROOMMATE), name, slug, field_schema (JSON — which fields apply) | unique(slug) |
| **properties** ⓢ | public_id (ULID), user_id, category_id, city_id, locality_id, title, slug, description, address, lat, lng, rent, deposit, maintenance (paise), available_from, furnishing, bedrooms, bathrooms, floor, total_floors, parking, power_backup, water_supply, gender_pref, tenant_pref (family/bachelor/any), food_available, rules, contact_pref, status (draft/pending/active/paused/rented/rejected/expired/suspended), is_premium, is_featured, featured_until, expires_at, views_count, saves_count, approved_by, approved_at, rejection_reason, dedupe_hash | idx(city_id,status,category_id,rent), idx(locality_id,status), idx(status,is_featured,created_at), FULLTEXT(title,description), SPATIAL/lat-lng idx |
| **amenities** + **property_amenity** | name, icon | unique(property_id, amenity_id) |
| **property_media** | property_id, type (image/video), path, variants JSON, sort, is_thumbnail | idx(property_id,sort) |
| **pg_rooms** | property_id, room_label, sharing (1–6), capacity, occupied_beds, rent_per_bed, food_charges, ac, attached_bath | check(occupied ≤ capacity) |
| **roommate_profiles** ⓢ | user_id, display_name, photo, age_min/max, gender, occupation, occupation_type, city_id, budget_min/max, move_in_date, food (veg/nonveg/any), smoking, drinking, sleep_schedule, sharing_pref, cleanliness, guests, pets, intro, is_visible | unique(user_id), idx(city_id,is_visible,budget_max) |
| **roommate_preferred_localities** | roommate_profile_id, locality_id | unique pair |
| **roommate_connections** | requester_id, receiver_id, status (pending/accepted/rejected/cancelled), message | unique(requester_id, receiver_id) |
| **blocks** | blocker_id, blocked_id | unique pair |
| **favourites** | user_id, property_id | unique pair |
| **recently_viewed** | user_id, property_id, viewed_at | unique pair |
| **enquiries** | property_id, tenant_id, owner_id, message, status (new/responded/closed/spam) | idx(owner_id,status) |
| **visit_requests** | property_id, tenant_id, preferred_at, status (requested/confirmed/rescheduled/cancelled/done) | |
| **conversations** + **conversation_participants** | context_type (enquiry/roommate), context_id | |
| **messages** ⓢ | conversation_id, sender_id, body, read_at | idx(conversation_id,id) |
| **verifications** | user_id, type (identity/ownership/authorisation), document_path (private, encrypted), status (not_submitted/pending/verified/rejected/expired), reviewed_by, reviewed_at, expires_at, notes | doc access logged in audit_logs |
| **reports** | reporter_id, reportable_type/id (property/user/roommate/message), reason, details, status, handled_by | |
| **subscription_plans** | code (free/premium/featured/business), name, price (paise), duration_days, max_listings, max_photos, allow_video, priority_weight, is_active | unique(code) |
| **subscriptions** | user_id, plan_id, property_id (null for business), status (pending/active/expired/cancelled), starts_at, ends_at, payment_id | idx(status,ends_at) |
| **coupons** + **coupon_redemptions** | code, type (flat/percent), value, max_uses, per_user_limit, valid_from/until | unique(code) |
| **payments** | user_id, subscription_id, gateway, gateway_order_id, gateway_payment_id, amount, status (created/authorized/captured/failed/refunded), raw_payload JSON | unique(gateway_order_id) |
| **webhook_events** | gateway, event_id, signature_valid, payload, processed_at | unique(event_id) — idempotency |
| **invoices** | payment_id, number (sequential, FY-based), gstin fields, pdf_path | unique(number) |
| **notifications** | Laravel standard (database channel) | |
| **notification_preferences** | user_id, event, channel, enabled | unique triple |
| **device_tokens** | user_id, fcm_token, platform | unique(fcm_token) |
| **banners**, **pages** (CMS), **seo_meta** (path → title/desc/canonical), **settings** (key/value, cached) | | |
| **audit_logs** | actor_id, action, subject_type/id, before JSON, after JSON, ip, user_agent | idx(subject_type,subject_id) |

## 4. Key business rules

- **Approval**: each owner's first 3 listings (setting `listings_without_approval`) go live without review; later ones, rejected ones and possible duplicates wait for an admin. `require_approval` off = no review at all.
- **Listing quota** enforced on API from active plan: Free = 3 active listings / 5 photos; Premium = 15 photos + video; Business = multiple listings. Prices come from `subscription_plans` (admin-editable).
- **Paid activation only via verified Razorpay webhook** (`payment.captured` / `order.paid`, HMAC‑SHA256 with webhook secret) — frontend callback only shows "processing". Idempotent via `webhook_events.event_id`.
- **Search ranking:** featured (active) → premium → recency, with filters on indexed columns; MySQL FULLTEXT for keyword; Meilisearch can be added later without API change.
- **Roommate score (0–100), rule-based:** budget overlap 30, locality overlap 20, move-in within ±15 days 15, sharing pref 10, lifestyle (food, smoking, sleep, cleanliness, guests) 25. Shown as score + reasons ("Budget overlaps ₹6k–8k", "Both vegetarian"). Disclaimer: not a guarantee of compatibility or safety. Hard filters: same city, gender preference respected, blocked users excluded.
- **Privacy:** phone numbers never in public payloads; revealed per owner contact preference and only to logged‑in users, rate limited. Chat opens only after enquiry or accepted roommate connection.
- **Duplicate detection:** `dedupe_hash` (normalised address + rent + owner phone) and perceptual image hash → flagged for admin.
- **SEO pages** generated only when inventory ≥ threshold (setting, e.g. 3 active listings).

## 5. API outline (`/api/v1`, documented in OpenAPI)

```
POST auth/otp/send · auth/otp/verify · auth/login · auth/logout · auth/password/forgot
GET  me · PATCH me · DELETE me (deletion request)
GET  cities · cities/{slug}/localities · categories · amenities
GET  properties (filters, sort, page) · properties/{public_id} · search/suggest
POST|PATCH|DELETE owner/properties · owner/properties/{id}/{submit|pause|rented|renew} · /media
GET|POST favourites · recently-viewed
POST properties/{id}/enquiries · properties/{id}/visits · properties/{id}/contact (reveal)
GET  conversations · conversations/{id}/messages · POST messages
GET|PUT roommate/profile · GET roommate/matches · POST roommate/connections · PATCH .../{id}
POST blocks · reports
CRUD owner/pg/{id}/rooms
GET  plans · POST billing/orders · POST webhooks/razorpay · GET billing/invoices/{id}
GET  notifications · PUT notification-preferences · POST devices
admin/* (users, properties approval, categories, cities, localities, verifications, reports,
         plans, payments, coupons, banners, pages, seo, settings, roles, audit-logs, stats)
```

## 6. UI/UX plan

- **Visual direction:** clean, trustworthy, original. Primary deep teal, warm accent for CTAs, neutral greys; Inter/Plus Jakarta Sans; 8‑pt spacing; rounded 12px cards; WCAG AA contrast; dark-mode‑ready tokens.
- **Website homepage:** header + city selector → hero search (city, locality, category, budget) → category shortcuts (Home, Flat, Room, PG, Hostel, Roommate, Co‑living) → featured → latest → PG & hostel strip → roommate CTA → popular localities → "List your property" → how it works → safety & verification → footer.
- **Search page:** sticky filter bar (bottom sheet on mobile), grid/list/map toggle, sort, pagination, empty state with "save search / widen filters".
- **Listing page:** gallery, price block (rent/deposit/maintenance), key facts chips, amenities, rules, map (approx. location until enquiry), owner card with verified badge + "what verification means", enquiry / visit / chat / WhatsApp / call buttons, report link, similar listings.
- **Post property:** multi-step wizard (category → location → details → pricing → photos → review), draft autosave.
- **Android tabs:** Home · Search · Post (+) · Favourites · Profile.

## 7. Implementation phases & milestones

| Phase | Deliverable | Verified by |
|---|---|---|
| 3 | Laravel skeleton, MySQL, all migrations/seeders, OTP auth, RBAC | Feature tests (auth, rate limit, roles) |
| 4 | Listings CRUD, media pipeline, search & filters | Tests: create→approve→search |
| 5 | Tenant & owner dashboard APIs (favourites, enquiries, visits, stats) | Tests |
| 6 | Roommate matching + connections/chat; PG rooms & beds | Score unit tests, flows |
| 7 | Admin APIs: moderation, verification, reports, CMS, settings, audit | Permission tests |
| 8 | Plans, Razorpay orders, signed webhooks, invoices, expiry job | Signed-webhook tests, failure paths |
| 9 | Next.js website + dashboards + admin UI, SEO (sitemap, schema, OG) | Playwright, Lighthouse |
| 10 | Flutter Android app + FCM | Widget tests; APK build (needs Android SDK host) |
| 11 | Security review, load test, query optimisation | Report |
| 12 | Deployment guide (Nginx, PHP‑FPM, Supervisor, MySQL backups), `.env.example` | Docs |

Each phase ends with a report: completed work, files, DB changes, tests run, open issues, next phase.
