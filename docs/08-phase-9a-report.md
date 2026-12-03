# Phase 9a report — Public website & login (Next.js)

Status: **milestone complete** (Phase 9 continues with 9b dashboards, 9c roommate UI, 9d admin UI).

## Completed
- **Next.js 15.5 (App Router, TypeScript, Tailwind v4)** in `web/`, server-rendered against the Laravel API. One backend, one database.
- **Secure auth (BFF pattern):** OTP login/sign-up with role choice; the API token is kept in an **HttpOnly, SameSite=Lax** cookie and never reaches browser JavaScript. Browser calls go through a same-origin proxy (`/api/proxy/v1/...`) that adds the token; mutations require a custom header + same-origin check (CSRF). Auth and webhook endpoints aren't reachable through the proxy. Safe `next=` redirects only.
- **Homepage:** hero + search (locality autocomplete in English/Hindi, type, budget), category shortcuts, featured, just listed, PGs with free beds, roommate section, popular localities, list-your-property CTA, how it works, safety, banners from admin.
- **Search:** URL-driven filters (locality, rent range, BHK, furnishing, gender, tenant type, beds available, food, verified owners, amenities), sorting, grid / list / **map** (Leaflet, approximate pins), pagination, empty state, mobile filter sheet.
- **SEO landing pages** with real inventory only: `/lakhimpur-kheri`, `/lakhimpur-kheri/pg-for-girls`, `/lakhimpur-kheri/rooms-for-rent`, `/lakhimpur-kheri/kashi-nagar`, `/lakhimpur-kheri/kashi-nagar/2-bhk` …; pages under 3 live listings are `noindex`; admin SEO overrides (title, description, canonical, intro) applied; breadcrumbs + BreadcrumbList JSON-LD.
- **Listing page:** gallery (full-screen, thumbnails, video), price block, PG room-wise beds table, details, amenities, rules, owner card with verified badge and its honest meaning, similar places, RealEstateListing JSON-LD, canonical redirect for old slugs, owner preview of non-public listings.
- **Actions:** chat with owner (enquiry), request a visit (7 AM–9 PM), call / WhatsApp per owner preference with safety tip, save, report (with reasons).
- **Sitemap** (only pages with ≥ 3 live listings, plus all live listings), **robots.txt** (private areas disallowed), Open Graph, 404/error pages, skip link, accessible labels.
- **Hindi-ready:** message dictionaries (`src/messages/en.ts`, `hi.ts`), language toggle (cookie), Hindi locality/category names where available.
- **CI:** `Website build` workflow (typecheck + production build, no API needed).

## Fixed during this milestone
- **Rate limits would have treated every visitor as one** (all API traffic comes from the Next.js server). Laravel now trusts only the configured proxy IPs (`TRUSTED_PROXIES`), and Next.js forwards the visitor IP from our own proxy (`X-Real-IP` / last `X-Forwarded-For` hop — the client-controlled first hop is ignored). Backend tests added.
- **Listing views wouldn't have counted** through server rendering (shared visitor identity + caching). Listing pages are now uncached and forward visitor IP/user-agent; the fetch is de-duplicated per render.
- Tailwind v4 component classes, icon sizing, ground-floor label.

## Verified
- `next build` clean; typecheck clean.
- Status codes for home, city, segment, locality, locality+category, search, login, roommates, robots, sitemap (200) and unknown city/segment (404).
- Playwright screenshots desktop + Pixel 7: no console errors, **no horizontal overflow**.
- Browser flow: OTP sign-up → back to listing → token cookie HttpOnly and invisible to JS → enquiry sent → saved → contact revealed → a mutation without the CSRF header is rejected (403).

## Dev-only demo data
`php artisan db:seed --class=DevDemoSeeder` adds sample listings with illustrative images for local development. It is **not** part of the default seeder and refuses to run in production.

## Running locally
```bash
cd backend && php artisan serve            # API on :8000
cd web && cp .env.example .env.local && npm install && npm run dev   # site on :3000
```

## Next: 9b
Tenant dashboard (saved, recently viewed, enquiries, messages/chat, visits, notifications, profile/settings) and owner dashboard (overview stats, post-property wizard with photo upload, my listings & lifecycle actions, PG rooms & beds, enquiries, visits, analytics, plans & Razorpay checkout, payments & invoices, verification).
