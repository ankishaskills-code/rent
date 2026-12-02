# REST API — v1

Base URL: `{APP_URL}/api/v1` · JSON only (`Accept: application/json`) · Auth: `Authorization: Bearer <token>`

Money values are **integers in paise** (₹199 = `19900`). Timestamps are ISO‑8601 UTC.
Errors: `422` validation (`errors` object) · `401` unauthenticated · `403` forbidden/suspended · `404` · `429` rate limited (`Retry-After` header).

> An OpenAPI spec will be generated once listing endpoints land (Phase 4).

## Reference data (public, cached 10 min)

| Method | Path | Notes |
|---|---|---|
| GET | `/config` | brand, currency, OTP length, **public** settings only |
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
| POST | `/auth/login` | `phone`, `password`, `device_name?` | 5 failures per phone+IP → 15 min lock |
| POST | `/auth/password/reset` | `phone`, `code` (reset OTP), `password`, `password_confirmation` | revokes all sessions |
| POST | `/auth/logout` 🔒 | — | current device |
| POST | `/auth/logout-all` 🔒 | — | all devices |
| GET | `/auth/sessions` 🔒 | — | devices with last use |
| DELETE | `/auth/sessions/{id}` 🔒 | — | own sessions only |

`otp/verify` returns `201` + `is_new_user: true` on registration, `200` on login:
```json
{ "token": "1|…", "token_type": "Bearer", "is_new_user": true, "user": { "id": 1, "roles": ["owner"], … } }
```
Phone accepts `9876543210`, `+91 98765 43210`, `09876543210`; stored as `919876543210`.
Tokens expire after 60 days (`SANCTUM_TOKEN_EXPIRATION_MINUTES`).

## Profile 🔒

| Method | Path | Notes |
|---|---|---|
| GET | `/me` | own profile; `permissions` included for admins only |
| PATCH | `/me` | `name`, `email`, `locale` (en/hi), `tenant_profile.*`, `owner_profile.*` (GSTIN validated) |
| POST | `/me/avatar` | multipart `avatar`: jpg/png/webp ≤ 3 MB |
| POST | `/me/roles` | add `owner` / `pg_owner` / `agent` / `tenant` (admin roles never self‑assignable) |
| PUT | `/me/password` | `current_password` (if one exists), `password`, `password_confirmation`; signs out other devices |
| DELETE | `/me` | deletion request; 30‑day grace; logging in again cancels it |
