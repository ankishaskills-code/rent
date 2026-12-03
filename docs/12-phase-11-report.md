# Phase 11 report — security, performance & accessibility

Status: **complete** for everything that can be checked without a real server. Server-level work (TLS, firewall, backups) is Phase 12.

## Security

### Audits
- `composer audit`: no advisories. `npm audit` (web): **0 vulnerabilities**. A moderate `postcss` advisory (bundled inside Next.js) was fixed by pinning `postcss@8.5.34` through `overrides`.
- **Route sweep test** (`tests/Feature/SecurityTest.php`) walks the *live route table*, so any route added later is covered automatically:
  - every `auth:sanctum` route returns **401** to anonymous callers;
  - every `/admin/*` route carries a `permission:` middleware and returns **403/404** to tenants and owners;
  - every `/owner/*` route refuses tenants.
- OTP, payments, webhooks, file uploads and ownership checks were already covered by earlier phases' tests (no fixed OTP, HMAC-hashed codes, server-side payment verification, webhook signature check).

### Fixes made in this phase
| Issue | Fix |
|---|---|
| Avatars kept EXIF data (phone photos carry **GPS home location**) | Avatars are re-encoded to WebP via the image pipeline; metadata stripped. Test proves GPS is gone. |
| API had no security headers | `SecurityHeaders` middleware: `nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, CSP `default-src 'none'`, HSTS on HTTPS, `Cache-Control: no-store, private` on every authenticated response (so personal data is never cached by a proxy). |
| CORS was Laravel's default (`*`) | Origins now come from `CORS_ALLOWED_ORIGINS` (empty by default — the website calls the API server-side and the app is not a browser, so nothing needs CORS today). |
| Website had no CSP | Full Content-Security-Policy in `next.config.ts` (self + Razorpay checkout + map tiles + media origin only), HSTS in production, `Permissions-Policy`, `frame-ancestors 'none'`. |
| No way for a user to get a copy of their data (DPDP Act) | `GET /me/export` — JSON of the user's own profile, listings, enquiries, messages, payments etc.; audit-logged and throttled. |
| Homepage crashed if one API call failed | Homepage sections load independently; a failed section shows "Listings couldn't be loaded" instead of an error page. |

## Performance

Measured on a **local development database seeded with 20,000 active listings** (not real data), on the 4-CPU cloud container where MySQL, Redis, PHP-FPM, Next.js and the load generator all share the same CPUs. Real servers will do better; the before/after ratio is what matters.

### Database work
- Every public search used to join `users` (to hide suspended owners) and sort all live listings in memory. Two denormalised columns — `owner_hidden` and `sort_rank` (featured › premium › normal) — are now kept in sync by the models and billing housekeeping, with indexes that match each sort order.
- Indexes are *covering* for result counts (`expires_at`, `deleted_at` included), so "N results found" is read from the index instead of 20,000 table rows (34 ms → 8 ms).
- "Price: low to high" now reads `(rent, id)` straight off an index instead of sorting all rows (61 ms → under 1 ms, even on page 50).
- Large result counts (≥ 1,000) are cached for one minute per filter set; small counts (the normal case for one city) are always exact.
- "Similar listings" on the detail page: only the chosen ids are cached (15 min); cards are always re-checked as published, so a listing that goes offline disappears at once (tested).
- Keyword search: FULLTEXT for words of 3+ characters, plus title and locality-name matching.

### Load test (autocannon, 20 concurrent connections, 20 s each, random filters and listings, random visitor IPs)
| Endpoint | Before | After |
|---|---|---|
| API search (random filters) | 43 req/s, p99 1,250 ms | **135 req/s, p99 308 ms** |
| API listing detail | 37 req/s, p99 1,041 ms | **116 req/s, p99 614 ms** |
| Website homepage (server-rendered) | — | 69 req/s, p99 517 ms, 0 errors |
| Website listing page | — | 68 req/s, p99 639 ms, 0 errors |
| Website search/locality page | — | 65 req/s, p99 614 ms, 0 errors |

For scale: 100 requests per second is about 360,000 page loads an hour — far above what a one-city launch needs.

## Bugs found & fixed in this phase
- **Nginx rate limit would have throttled the whole website.** The Next.js server calls the API from `127.0.0.1` for *every* visitor, so a per-IP limit of 20 req/s on the API vhost would have treated all website visitors as one person — the first load test returned ~99 % errors. Localhost is now exempt in nginx; Laravel still limits each real visitor using the forwarded IP.
- **Every listing view changed `updated_at`**, which would have pushed popular old listings to the top of "Recently updated" and given the sitemap wrong dates. View/save/enquiry counters no longer touch it (tested).
- **Featured ranking after expiry** — with the new `sort_rank` column, billing housekeeping drops a listing back to normal rank as soon as its featured period ends (tested).
- **Suspended owners' listings**: now hidden through the indexed `owner_hidden` flag, kept in sync when an owner is suspended, reactivated, deleted or restored (tested).

## Accessibility (WCAG 2.1 AA)
- Automated axe-core audit of **47 page views**: all public pages on desktop and mobile, plus 29 signed-in tenant / owner / admin pages. Result: **0 violations**.
- Fixed along the way: low-contrast header chip, table headers and "Boost" link; map attribution links not distinguishable from text; scrollable tables not keyboard-reachable (now focusable regions with labels); unlabeled admin filters and photo links.

## Deployment configs added (`deploy/`)
- `nginx/api.conf` — API vhost: static media cached 30 days and never executed, only `index.php` runs PHP, per-IP limit for direct clients (app), 60 MB uploads.
- `nginx/web.conf` — Next.js reverse proxy that passes the real visitor IP (`X-Real-IP`).
- `php/rentmatch-fpm.conf` — PHP-FPM pool with OPcache.
- Tested locally behind nginx + PHP-FPM. Note: after editing nginx config, confirm the change took effect (`nginx -T`, or a full restart) — in this container a reload did not replace the workers.

## Tests
- Backend: **162 passing** (1,386 assertions) — new: route sweep, headers, CORS, avatar EXIF, data export, owner-hidden sync, rank housekeeping, view counter vs `updated_at`, similar-listing freshness.
- Web: type-check and production build pass; 0 npm vulnerabilities. (ESLint is not configured for the web app yet — CI runs the type-check and build.)

## Still to do (Phase 12)
- Server, domain + subdomain, TLS, firewall, queue worker, scheduler (cron), daily database + media backups.
- Real keys: Razorpay (test then live), SMS provider, Firebase, Android release keystore and app icon.
- Admin must create the footer pages (About, Terms, Privacy, Contact) from the CMS before launch.
- `CORS_ALLOWED_ORIGINS` stays empty unless a browser-based client on another domain is added.
