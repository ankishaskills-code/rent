# REST API — v1

Base URL: `{APP_URL}/api/v1` · JSON only (`Accept: application/json`) · Auth: `Authorization: Bearer <token>`

Money values are **integers in paise** (₹199 = `19900`). Timestamps are ISO‑8601 UTC.
Errors: `422` validation (`errors` object) · `401` unauthenticated · `403` forbidden/suspended · `404` · `429` rate limited (`Retry-After` header).

> An OpenAPI spec will be generated once listing endpoints land (Phase 4).

## Reference data (public, cached 10 min)

| Method | Path | Notes |
|---|---|---|
| GET | `/config` | brand, currency, OTP length, **public** settings only, `furnishing_items` catalog (`key, name, name_hi, countable`) |
| GET | `/cities` | active cities |
| GET | `/cities/{citySlug}/localities?q=` | approved localities, popular first; `q` = autocomplete (English or Hindi) |
| POST | `/cities/{citySlug}/localities` 🔒 | owner/pg_owner/agent suggests a missing mohalla: `name`, `name_hi?`. Returns existing (`200`, `created:false`) or creates **pending approval** (`201`). Max 5/day. |
| GET | `/categories` | 7 groups with sub‑categories and `field_schema` |
| GET | `/amenities` | grouped |
| GET | `/plans` | active subscription plans |

## Authentication

| Method | Path | Body | Limits |
|---|---|---|---|
| POST | `/auth/otp/send` | `phone`, `purpose?` = `auth` \| `reset_password` | 3/min & 20/hr per IP · 5/hr per phone · 60 s resend cooldown |
| POST | `/auth/otp/verify` | `phone`, `code`, `name?`, `role?` (tenant/owner/pg_owner/agent), `device_name?` | 10/min per IP, 5/min per phone · 5 wrong attempts locks the OTP |
| POST | `/auth/firebase` | `id_token` (Firebase ID token from phone sign-in), `name?`, `role?`, `device_name?` | 10/min per IP. Only when `AUTH_PHONE_PROVIDER=firebase` (else 404). New number without `name` → `200 { needs_signup: true, phone }` and no account is created; send the same token again with `name` and `role`. |
| POST | `/auth/login` | `phone`, `password`, `device_name?` | 5 failures per phone+IP → 15 min lock |
| POST | `/auth/password/reset` | `phone`, `code` (reset OTP) — or `id_token` in Firebase mode, which must prove the same number — `password`, `password_confirmation` | revokes all sessions |
| POST | `/auth/logout` 🔒 | — | current device |
| POST | `/auth/logout-all` 🔒 | — | all devices |
| GET | `/auth/sessions` 🔒 | — | devices with last use |
| DELETE | `/auth/sessions/{id}` 🔒 | — | own sessions only |

`otp/verify` returns `201` + `is_new_user: true` on registration, `200` on login:
```json
{ "token": "1|…", "token_type": "Bearer", "is_new_user": true, "user": { "id": 1, "roles": ["owner"], … } }
```
**Phone verification mode.** `GET /config` → `data.auth.phone_provider` is `server` (use `otp/send` + `otp/verify`) or `firebase` (use the Firebase SDK, then `auth/firebase`; `otp/*` return `409 use_firebase`). In Firebase mode `data.auth.firebase` carries the public web config (`apiKey, authDomain, projectId, appId`). The server checks the token's RS256 signature against Google's published keys, `aud`/`iss` = the project, expiry, and that it came from phone sign-in. Only Indian mobile numbers are accepted.

Phone accepts `9876543210`, `+91 98765 43210`, `09876543210`; stored as `919876543210`.
Tokens expire after 60 days (`SANCTUM_TOKEN_EXPIRATION_MINUTES`).

## Profile 🔒

| Method | Path | Notes |
|---|---|---|
| GET | `/me` | own profile; `permissions` included for admins only |
| PATCH | `/me` | `name`, `email`, `locale` (en/hi), `tenant_profile.*`, `owner_profile.*` (GSTIN validated) |
| POST | `/me/avatar` | multipart `avatar`: jpg/png/webp ≤ 3 MB; re-encoded to WebP (EXIF/GPS removed) |
| POST | `/me/roles` | add `owner` / `pg_owner` / `agent` / `tenant` (admin roles never self‑assignable) |
| PUT | `/me/password` | `current_password` (if one exists), `password`, `password_confirmation`; signs out other devices |
| DELETE | `/me` | deletion request; 30‑day grace; logging in again cancels it |
| GET | `/me/export` | JSON copy of all of the user's own data (DPDP right of access); audit‑logged; throttled |

## Public listings & search

| Method | Path | Notes |
|---|---|---|
| GET | `/properties` | search (see filters below), paginated (`per_page` ≤ 50) |
| GET | `/properties/{id}` | detail + `meta.similar`; counts a view (once per viewer / 6 h). Owner and moderators can preview non-public listings (`meta.is_public: false`). |
| GET | `/search/suggest?q=&city=` | localities + categories for the search box (English or Hindi) |

**Search filters** — rent/deposit filters are in **rupees** (responses are in paise):

| Param | Example | Meaning |
|---|---|---|
| `city` | `lakhimpur-kheri` | defaults to the `default_city` setting |
| `locality[]` | `kashi-nagar` | up to 10 |
| `category` | `pg` or `boys-pg` | a group (all sub-categories) or one sub-category |
| `min_rent`, `max_rent`, `max_deposit` | `3000` | rupees |
| `furnishing[]` | `unfurnished` \| `semi` \| `full` | |
| `bhk[]` | `1`–`4` | `4` means 4+ |
| `gender` | `male` \| `female` | includes "any" listings |
| `tenant` | `family` \| `bachelor` | includes "any" listings |
| `food` | `1` | |
| `available_by` | `2027-01-15` | |
| `amenities[]` | `wi-fi`, `cctv` | all must match |
| `verified` | `1` | verified owners only |
| `q` | `railway` | keyword (title/description full-text, locality name) |
| `bounds` | `south,west,north,east` | map area |
| `sort` | `relevance` (default: featured → premium → newest), `latest`, `rent_asc`, `rent_desc`, `updated`, `featured` | |
| `view` | `map` | compact markers (max 300) instead of cards |

Public payloads never include the street address, exact coordinates (rounded to ~110 m) or owner phone.

## Owner listings 🔒 (owner / pg_owner / agent)

| Method | Path | Notes |
|---|---|---|
| GET | `/owner/properties?status=` | own listings + `meta` plan usage |
| POST | `/owner/properties` | create **draft** (only `category_id`, `locality_id`, `title` required) |
| GET / PATCH / DELETE | `/owner/properties/{id}` | edit is blocked while `pending`; editing rent/title/description/address/rules of a live listing sends it back to review; delete is soft |
| — | `advance_months` field | months of rent paid in advance at move-in: `0` (none), `1`, `2`, `3` or `6`. Separate from `deposit` (refundable, paise; `0` = none); both can be set. Returned on cards and detail. Changing it on a live listing sends it back to review. |
| — | `furnishing_items` field | on create/PATCH: `{ "bed": 2, "fan": 3, "fridge": 1 }` — keys from `/config` → `furnishing_items`, counts 1–20 (non-countable items are stored as 1, zero drops the item). Kept only when `furnishing` is `semi` or `full`; cleared otherwise. Optional `furnishing_other` (text ≤ 200, e.g. "Shoe rack, mirror"; phone numbers, emails and links are refused), also cleared when unfurnished. Owner view returns the same object; public detail returns `[{key, name, name_hi, count}]` in display order. Not a review field. |
| POST | `/owner/properties/{id}/submit` | checks category-required fields, ≥ 1 processed photo, duplicates, plan quota → `pending` |
| POST | `/owner/properties/{id}/pause` · `resume` · `rented` · `renew` | lifecycle; `renew` re-lists expired/rented (re-review) or extends a live one in its last 7 days |
| POST | `/owner/properties/{id}/media` | multipart `file`, `type=image\|video`. Images: jpg/png/webp ≤ 8 MB, ≥ 400×300 → WebP `thumb`/`medium`/`large` (processed in the queue, `status: processing → ready`). Video: mp4/mov/webm ≤ 50 MB, Premium/Featured only, one per listing. 30 uploads/min. |
| PATCH | `/owner/properties/{id}/media/{mediaId}` | `{ "is_thumbnail": true }` |
| PUT | `/owner/properties/{id}/media-order` | `{ "ids": [..] }` |
| DELETE | `/owner/properties/{id}/media/{mediaId}` | |

Errors specific to listings: `402` plan limit (listings/photos/video) · `409` wrong state for the action, or duplicate of your own live listing.

**Plan limits:** Free = 1 live listing (pending + active), 5 photos. Premium/Featured (per listing) = 15 photos + video. Business = 25 live listings, 15 photos, video.

## Admin moderation 🔒 (`listings.approve`)

| Method | Path | Notes |
|---|---|---|
| GET | `/admin/listings?status=pending` | oldest first; includes `flags.possible_duplicate` |
| POST | `/admin/listings/{id}/approve` | → `active`, sets expiry (`listing_validity_days`, default 60) |
| POST | `/admin/listings/{id}/reject` | `{ "reason": "…" }` |

## Tenant actions 🔒

| Method | Path | Notes |
|---|---|---|
| GET | `/dashboard` | saved, recently viewed, open enquiries, upcoming visits, unread messages/notifications, pending roommate requests |
| GET | `/favourites` | saved listings; listings no longer live stay listed with `available: false` |
| PUT / DELETE | `/favourites/{id}` | save (idempotent) / unsave |
| GET | `/recently-viewed` | last 30 live listings viewed |
| POST | `/properties/{id}/enquiries` | `{ message }` → private chat with the owner. A second enquiry on the same listing continues the same thread. 15 new enquiries/day. |
| GET | `/enquiries` | enquiries I sent |
| POST | `/properties/{id}/visits` | `{ preferred_at, note? }` — 1 h to 60 days ahead, 7 AM–9 PM IST |
| GET | `/visits` · PATCH `/visits/{id}` | tenant may `cancelled`; the exact address appears only after the owner confirms |
| GET | `/properties/{id}/contact` | `{ unlocked, contact (only if unlocked), access }`. Never spends anything. |
| POST | `/properties/{id}/contact` | Unlock the owner's phone, WhatsApp link and exact address. Idempotent per listing. Requires a complete registration (name, gender, student/working) → else 422 `profile_incomplete` with `missing_fields`. Uses a free unlock first (`free_contact_unlocks` setting, default 3), then 1 credit from the active tenant plan that expires soonest; none left → 402 `plan_required`. 30 new unlocks/day → 429. The owner always sees their own contact. Returns `{ unlocked, used: free|plan|owner, contact, access }`. `contact`: `owner_name, contact_pref, phone?, whatsapp_url?, chat_only_note?, address, locality, city, location?, safety_tip` |
| GET | `/me/contact-access` | `profile_complete, missing_fields, free_total, free_used, free_left, plan_credits_left, plans[] (active tenant plans), unlocked_count, unlocked[]` |

**Contact privacy.** Until a tenant unlocks a listing, phone numbers, emails, links and @handles inside that tenant's chat messages, enquiry text and visit notes are shown to the owner as `•••••` (and the owner's to the tenant). Stored text is unchanged; masking happens when the message is shown. Enquiries, visits and chat meta carry `contact_unlocked`; after unlock the owner also sees the tenant's phone (`with.phone` on enquiries). Visit addresses are shown only when the visit is confirmed **and** the tenant has unlocked the listing (`address_locked: true` otherwise). Roommate chats are not masked.

## Messaging, safety, notifications 🔒

| Method | Path | Notes |
|---|---|---|
| GET | `/conversations` | with `unread` per chat and `meta.unread_total`. Other users are shown as "First L." — no phone numbers. |
| GET | `/conversations/{id}/messages?before=` | 50 per page, oldest→newest; marks as read; `seen` on my messages |
| POST | `/conversations/{id}/messages` | `{ body }` ≤ 2000 chars; 20/min; identical message within 2 min rejected; blocked users can't message; closed/spam enquiries are read-only |
| GET / POST | `/blocks` | `{ user_id }` — blocks chat, enquiries, visits and contact both ways |
| DELETE | `/blocks/{userId}` | unblock |
| GET | `/notifications?unread=1` | in-app notifications (push/email/SMS come later) |
| POST | `/notifications/read` | `{ ids?: [...] }` — omit to mark all |

## Owner dashboard 🔒

| Method | Path | Notes |
|---|---|---|
| GET | `/owner/dashboard` | listings by status, available properties, views, saves, contact reveals, enquiries (total/new), upcoming visits, unread messages, plan usage |
| GET | `/owner/properties/{id}/analytics` | lifetime + last 7 days for all plans; 30-day daily series on Premium / Featured / Business |
| GET | `/owner/enquiries?status=&property=` · PATCH `/owner/enquiries/{id}` | `responded` / `closed` / `spam` (replying in chat auto-marks `responded`) |
| GET | `/owner/visits?upcoming=1` · PATCH `/visits/{id}` | `confirmed` / `rescheduled` (+`confirmed_at`) / `cancelled` / `completed` (only after the visit time) |

## Roommates 🔒

| Method | Path | Notes |
|---|---|---|
| GET / PUT / DELETE | `/roommate/profile` | my profile. PUT body: `display_name, age (18–80), gender, looking_for_gender, occupation?, occupation_type, city_id, budget_min/max (paise), move_in_date, sharing_pref (private/shared/any), has_room?, property_id? (own listing), intro?, is_visible?, locality_ids[] (≤5, same city), lifestyle{food, smoking, drinking, sleep_schedule, cleanliness 1–5, guests, pets_ok, languages[]}` |
| POST | `/roommate/profile/photo` | optional; re-encoded, EXIF stripped |
| GET | `/roommate/matches?min_score=&page=` | ranked profiles in my city with `match{score, breakdown, reasons, cautions}` and my `connection` status. Hard filters: same city, mutual gender preference, budget/date window, visible & active, not blocked. |
| GET | `/roommate/profiles/{id}` | another profile + my score |
| GET | `/roommate/connections?type=received\|sent\|accepted` | |
| POST | `/roommate/connections` | `{ profile_id, message? }` — 10/day. If they already requested me, it auto-accepts. Rejected → 30-day cooldown. |
| PATCH | `/roommate/connections/{id}` | `{ action: accept\|reject\|cancel }` — **chat opens only on accept** (`conversation_id`) |

Score (0–100) = budget 30 + locality 20 + move-in 15 + sharing 10 + lifestyle 25. Others see an **age band** and **move-in month**, never exact age, date or phone. Every response carries a disclaimer that scores don't guarantee compatibility or safety.

## PG / hostel rooms 🔒 (listing owner; PG, hostel, co-living only)

| Method | Path | Notes |
|---|---|---|
| GET / POST | `/owner/properties/{id}/rooms` | `{ label, sharing (beds/room), total_rooms, rent_per_bed, food_charges?, occupied_beds?, ac?, attached_bathroom?, is_active? }` — `total_beds = sharing × total_rooms` |
| PATCH / DELETE | `/owner/properties/{id}/rooms/{roomId}` | |
| POST | `/owner/properties/{id}/rooms/{roomId}/occupancy` | `{ change: +1 \| -1 … }` quick check-in/out, can't exceed capacity |

The listing's `rent` becomes the lowest per-bed rent ("starting from"); `beds_total` / `beds_available` stay in sync. Search: `beds_available=1`. Cards show `beds{total, available, status: available|full}`; detail shows room-wise availability. When a full, live PG frees a bed, users who saved it get an `availability_update` notification. Submitting a PG/hostel listing requires at least one room.

## Reports 🔒

| Method | Path | Notes |
|---|---|---|
| POST | `/reports` | `{ type: property\|user\|roommate_profile\|message, id, reason: fake\|duplicate\|wrong_info\|already_rented\|spam\|abuse\|fraud\|inappropriate\|other, details? (required for other) }` — once per item while open; 10/day; messages only by a participant who didn't send it |

## Owner verification 🔒

| Method | Path | Notes |
|---|---|---|
| GET | `/owner/verifications` | my submissions and their status |
| POST | `/owner/verifications` | multipart: `type` identity\|ownership\|authorisation, `document_type`, `document_last4?`, `property_id` (for ownership/authorisation), `file` pdf/jpg/png ≤ 5 MB. Encrypted at rest on private storage. |

## Public content

| GET | `/pages/{slug}` · `/banners?placement=home&city=` · `/seo?path=` |
|---|---|

## Admin 🔒 (`dashboard.view` + the permission shown)

| Area | Endpoints | Permission |
|---|---|---|
| Stats | `GET /admin/stats` | dashboard.view |
| Users | `GET /admin/users?q=&role=&status=` · `GET /admin/users/{id}` | users.view |
| | `POST /admin/users/{id}/suspend {reason}` · `/unsuspend` (revokes sessions, hides listings) | users.suspend |
| | `PUT /admin/users/{id}/roles {roles[]}` (super_admin only for staff/super; last super admin protected) | roles.manage |
| | `DELETE /admin/users/{id}` anonymise now (super admin) | users.manage |
| Listings | `GET /admin/listings?status=&city=&category=&q=&flag=duplicate\|reported` · `GET /admin/listings/{id}` | listings.view / listings.approve |
| | `POST …/approve` · `POST …/reject {reason}` | listings.approve |
| | `POST …/suspend {reason}` · `POST …/unsuspend` (→ review) · `DELETE … {reason}` | listings.manage |
| | `POST …/feature {days}` (0 = unfeature) | listings.feature |
| Categories / amenities | `GET/POST /admin/categories`, `PATCH /admin/categories/{id}` · `GET/POST /admin/amenities`, `PATCH …/{id}` | categories.manage / amenities.manage |
| Cities & localities | `GET/POST /admin/cities`, `PATCH …/{id}` · `GET /admin/localities?status=pending` · `POST/PATCH /admin/localities` · `POST …/{id}/approve` · `POST …/{id}/merge {into_id}` | locations.manage |
| Verification | `GET /admin/verifications?status=&type=` | verifications.view |
| | `GET /admin/verifications/{id}/document` (decrypted stream, `no-store`, every view logged) | verifications.view_documents |
| | `POST /admin/verifications/{id}/decide {decision, reason?, notes?}` (1-year validity) | verifications.decide |
| Reports | `GET /admin/reports?status=&type=` · `GET /admin/reports/{id}` | reports.view |
| | `POST /admin/reports/{id}/resolve {status, resolution, action: none\|suspend_listing\|suspend_user\|hide_roommate_profile\|delete_message}` — closes all open reports on the same target | reports.resolve |
| Roommates | `GET /admin/roommates` · `POST /admin/roommates/{id}/status {status, reason, remove_photo?}` | roommates.view / roommates.moderate |
| Enquiries | `GET /admin/enquiries?status=&user=` (metadata only — chat text is never exposed here) | enquiries.view |
| Plans | `GET /admin/plans` · `PATCH /admin/plans/{id}` (price, limits; free plan stays free) | plans.manage |
| CMS | `GET/POST /admin/pages`, `PATCH …/{id}` (HTML sanitised) | pages.manage |
| Banners | `GET/POST /admin/banners`, `POST …/{id}` (multipart update), `DELETE …/{id}` | banners.manage |
| SEO | `GET /admin/seo` · `PUT /admin/seo {path, title, …}` | seo.manage |
| Settings | `GET /admin/settings` · `PATCH /admin/settings {settings:{key:value}}` (existing keys, type-checked) | settings.manage |
| Roles | `GET /admin/roles` · `POST /admin/roles {name, permissions[]}` · `PUT /admin/roles/{id}` | roles.manage |
| Audit | `GET /admin/audit-logs?action=&actor=&subject_type=&subject_id=&from=&to=` | audit.view |
| Announcements | `POST /admin/broadcasts {title, body, audience: all\|tenants\|owners, city_id?, link?}` (queued) | notifications.send |

Default roles: **admin** has everything except roles, settings and refunds; **super_admin** has everything. Custom staff roles (e.g. "moderator") can be created with any subset.

## Billing 🔒

| Method | Path | Notes |
|---|---|---|
| POST | `/billing/quote` | `{ plan_code, coupon? }` → `subtotal, discount, gst_percent, tax, total` (paise). GST is added only once a seller GSTIN is configured. |
| POST | `/billing/checkout` | `{ plan_code, property_id? (premium/featured), coupon? }`. Owner plans: owners/PG owners/agents only. Tenant contact plans (`scope: tenant`, `contact_credits`): any signed-in user with a complete registration; start now, no stacking. → `checkout` object for Razorpay Checkout (`key`, `order_id`, `amount`, `prefill`…). 100 % coupons activate immediately (`status: captured`, `checkout: null`). 10/min. |
| POST | `/billing/verify` | Checkout handler result `{ razorpay_order_id, razorpay_payment_id, razorpay_signature }` → `captured` / `processing` / `failed`. Activates only if the signature is valid **and** Razorpay reports the payment captured for this order. |
| GET | `/billing/payments` · `/billing/payments/{id}` | history / poll status |
| GET | `/billing/subscriptions` | current & past plans |
| GET | `/billing/invoices/{id}/pdf` | GST invoice (or receipt when not GST-registered) |
| POST | `/webhooks/razorpay` | **Razorpay only.** HMAC-verified (`X-Razorpay-Signature`), idempotent on `X-Razorpay-Event-Id`. Handles `payment.captured`, `order.paid`, `payment.failed`. |

Admin: `GET /admin/payments?status=&user=&from=&to=` (+ revenue & GST totals) and `GET /admin/subscriptions` (payments.view) · `POST /admin/payments/{id}/refund {reason}` (payments.refund — super admin by default) · `GET/POST /admin/coupons`, `PATCH /admin/coupons/{id}` (coupons.manage).
