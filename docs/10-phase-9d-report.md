# Phase 9d report — Admin panel UI · Phase 9 complete

Status: **Phase 9 (website) complete** — public site (9a), tenant & owner dashboards (9b), roommate UI (9c), admin panel (9d).

## Admin panel (`/admin`)
Visible only to staff (`dashboard.view`); every menu item and button is shown only with the matching permission, and every action is still checked by the API.

| Screen | What admins can do |
|---|---|
| Dashboard | Action queue (listings to approve, open reports, verifications, new localities, possible duplicates), users, listings, enquiries, roommate profiles, paid plans, revenue |
| Listings | Pending / live / rejected / suspended tabs, "possible duplicates" and "reported" filters, search by title or ID, photo strip, preview, approve, reject with reason, suspend, unsuspend, feature for N days / unfeature, remove |
| Reports | Reported content shown in place (listing, message text, roommate intro, user), count of reports on the same item, resolve or dismiss with an action (suspend listing, suspend user, hide profile, delete message) |
| Verification | Pending / verified / rejected / expired, open the decrypted document (separate permission, logged), approve, reject with reason |
| Users | Search by name / email / phone, role & status filters, detail with counts, suspend / unsuspend, role assignment (roles.manage), anonymise (super admin) |
| Localities | Approve owner-suggested mohallas, merge misspellings, mark popular, deactivate; add locality; add / launch a new city |
| Roommates | Suspend with reason, remove photo, reactivate |
| Enquiries | Metadata only — chat text stays private unless reported |
| Payments | Paid / started / failed / refunded, revenue & GST totals, invoice PDFs, refunds (payments.refund) |
| Plans | Edit price, duration, photo / listing limits, video, on-sale |
| Coupons | Create (percent / flat, plan restriction, limits, end date), enable / disable |
| Categories | Add sub-categories, activate / deactivate, add amenities |
| CMS pages | Create / edit About, Terms, Privacy, Safety, Contact… (HTML sanitised by the API); missing footer pages flagged |
| Banners | Upload (re-encoded), link, placement, end date, show / hide, delete |
| SEO | Per-path title, description, intro, noindex |
| Announcements | In-app notification to everyone / tenants / owners, optionally per city |
| Settings | Grouped, type-checked editor (GSTIN note: GST applies only when set) |
| Roles | View roles & user counts, edit custom staff roles' permissions, create roles (e.g. moderator) |
| Audit log | Filterable trail of who did what and when |

## Bugs found & fixed in this milestone
- **Roles API crashed (500)**: counting users through Spatie's `Role::users()` resolves the user model from the *current* guard (`sanctum`), which has no provider. Now counted from the pivot table; a token-based test was added.
- **Coupon end date** couldn't be set without a start date (`after:valid_from` rule) → now "today or later", plus "after start" only when a start date is given. Tests added.
- **Admin couldn't open unpublished CMS pages for editing** → added `GET /admin/pages/{id}`.
- **Signed-out visits to private pages** triggered a background API call (layouts and pages render in parallel) → private fetches without a token now redirect to login immediately; no more server errors in logs.

## Verified (real browser, super admin)
Login → dashboard counts → approve a pending listing (now live) → feature it → create a coupon with an end date → change the Premium price (API returns the new price) → save a setting → create a CMS page whose `<script>` is stripped → all 13 other admin screens load (200) → audit log shows the actions → signed-out `/admin` redirects to login. No console errors; no server errors in the Next.js log. Backend: **148 tests passing**.

## Phase 9 summary
- Next.js 15.5 website with 60+ routes: public SEO site, tenant, owner, roommate and admin areas.
- Security: HttpOnly token cookie, same-origin proxy with CSRF header, per-visitor rate limits via trusted proxy, no phone numbers or exact addresses in public or chat payloads.
- Every area was exercised in a real browser (Playwright) on desktop and mobile widths.

## Remaining for later phases
- Phase 10: Android app (Flutter) — needs the Android SDK host (`dl.google.com`) allowed in this environment to build an APK.
- Phase 11: security review, load testing, performance tuning.
- Phase 12: deployment (server, domain, SSL, queue worker, scheduler, backups), Razorpay test keys, SMS provider keys.
