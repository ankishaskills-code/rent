# Phase 7 report — Admin dashboard APIs & moderation

Status: **complete (backend)** — 128 automated tests passing (21 new) + live check. The admin **UI** is built with the website in Phase 9.

## Completed (21 of 23 admin modules; payments & coupons come with Phase 8)
| # | Module | What it does |
|---|---|---|
| — | Dashboard stats | users / tenants / owners / suspended / deletion requests, listings by status, pending approvals, duplicates, reported listings, open reports, pending verifications & localities, enquiries, roommate profiles, active subscriptions, revenue |
| 1–2 | User & owner management | search by name/email/phone, detail with counts, suspend/unsuspend (revokes sessions and hides listings), role changes, anonymise |
| 3, 7 | Property management & approval | queue with filters incl. "possible duplicate" and "reported", approve / reject / suspend / unsuspend / remove / feature, owner contact visible to staff |
| 4 | Categories | add sub-categories, rename, Hindi names, required/hidden fields, deactivate |
| 5–6 | Cities & localities | add cities (multi-city ready), edit localities, **approve owner-suggested mohallas**, **merge misspellings** (listings + roommate preferences move over) |
| 8 | Verification | owners upload ID/ownership documents → **encrypted at rest** on private storage → reviewers approve/reject → verified badge for 1 year → auto-expiry. Opening a document needs a separate permission and is audit-logged. |
| 9 | Roommate moderation | list, suspend with reason, remove photo |
| 10 | PG/Hostel | via listing filters (category = pg/hostel) + room data from Phase 6 |
| 11 | Enquiries | metadata only — private chat text is **not** visible to staff unless reported |
| 12 | Reports & complaints | view target (incl. reported message), resolve/dismiss with action (suspend listing / suspend user / hide roommate profile / delete message); closes all reports on that target |
| 13 (part) | Plans | edit prices, durations, limits (free plan protected) |
| 16 | Banners | upload (re-encoded WebP), placement, city, schedule; public endpoint |
| 17 | Notifications | announcements to all / tenants / owners, optionally per city (queued, in-app) |
| 18 | CMS pages | about/terms/privacy/safety…; **HTML sanitised** (no scripts, event handlers or javascript: links); public endpoint |
| 19 | SEO | per-path title/description/canonical/OG/intro/noindex; public endpoint |
| 20–21 | Website & app settings | type-checked edits of existing keys (validity days, GST, support contacts, app versions, maintenance mode…) |
| 22 | Roles & permissions | view roles, create custom staff roles (e.g. moderator), edit permissions; built-ins protected; last super admin can't be removed |
| 23 | Audit logs | searchable trail of every admin action, document view, suspension, role change |

**Scheduled jobs:** `users:purge-deleted` (daily — anonymises accounts 30 days after a deletion request; phone number is freed for re-registration) and `verifications:expire` (daily).

## Bugs found & fixed
- **Listings of suspended / deletion-requested owners were still public** — the account-deletion message promised they'd be hidden. Now hidden from search, detail pages, favourites, enquiries and contact (shared `published` scope + detail check).
- Locality merge hit a MySQL restriction (updating a table used in its own subquery) → rewritten.

## Files
- Migration: `2026_12_02_100800_add_admin_moderation_fields.php`
- Models: `Verification`, `Banner`, `Page`, `SeoMeta` (+ `Locality::properties`, `Property::published` owner check)
- Services: `Admin/AccountService.php`, `Admin/VerificationService.php`, `Support/HtmlSanitizer.php`, `Jobs/SendBroadcast.php`
- Controllers: `Admin/{Stats,User,ListingModeration,Catalog,Location,Verification,Report,RoommateModeration,EnquiryAdmin,Plan,Content,Setting,Role,AuditLog,Broadcast}Controller.php`, `ContentController` (public), `Engagement/VerificationSubmitController`
- `routes/api.php` (56 admin routes, each with its own permission), `routes/console.php`
- Tests: `tests/Feature/AdminTest.php`

## Database changes
`properties.suspension_reason`, `users.suspended_at`, `verifications.document_mime/document_size`, `roommate_profiles.moderation_reason`

## Issues remaining
- Payments, invoices, coupons and subscription management → Phase 8.
- Push/email delivery of announcements → notifications work in Phase 8/10.
- Admin UI screens → Phase 9.

## Next: Phase 8
Razorpay orders, server-verified payments (signed webhooks only), subscription activation/expiry, premium & featured flags on listings, coupons, GST invoices (sequential numbering, PDF), payment history, admin payment & coupon management, refunds.
