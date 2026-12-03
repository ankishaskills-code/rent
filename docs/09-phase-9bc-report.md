# Phase 9b + 9c report — Dashboards, listing wizard & roommate UI

Status: **milestones complete**. Remaining in Phase 9: 9d admin panel UI.

## 9b — Tenant dashboard (`/dashboard`)
- Overview with live counts; sidebar badges for unread messages, upcoming visits, roommate requests and notifications.
- **Messages:** inbox with unread counts; chat thread with 6-second polling (pauses in background tabs), Enter-to-send, load earlier, "Sent/Seen" receipts, report a message, block the user, safety reminder. No phone numbers anywhere.
- Saved (unavailable listings stay with a Remove button), recently viewed, my enquiries (open chat), visits (cancel; address appears after confirmation), notifications (deep links, mark all read).
- **Profile & settings:** name, email, language, occupation, gender; business name & GSTIN for owners; photo; add owner/PG role; set/change password; logged-in devices with sign-out; blocked users with unblock; account deletion request.

## 9b — Owner dashboard (`/owner`)
- Non-owners see a one-click "become an owner / PG owner / agent" screen.
- Overview: listings by status, views, saves, contact reveals, enquiries, visits, unread messages, plan usage bar, "needs attention" (rejected / drafts / expired).
- **Add / edit listing wizard (5 steps):** type → details & rent → description, amenities, rules, private address, optional map location ("use my location"), contact preference → photos → review & submit.
  - Fields follow each category's rules (required/hidden), money entered in rupees.
  - Draft saved at every step; live-listing edits warn about re-review; pending listings locked.
  - Add a missing mohalla inline (pending admin approval).
  - Photos: multi-upload, processing status with auto-refresh, set cover, reorder, delete, plan limit shown with upgrade link; video upload on Premium.
  - Review checklist (photo, description, rent, rooms for PGs) and submit with clear error messages (incl. plan limit → upgrade hint).
- **My listings:** status tabs; submit / pause / resume / mark rented / renew / delete / view / analytics / boost; rejection reason shown.
- **Rooms & beds** (PG/hostel/co-living): totals, add room types, +/− occupancy, remove.
- **Analytics:** lifetime and 7-day stats; 30-day daily views chart on paid plans, upgrade prompt otherwise.
- Enquiries (status tabs, reply in chat, close, mark spam) and visit requests (confirm, reschedule, complete, cancel).
- **Premium plans & checkout:** plan cards, listing picker, coupon with live quote (GST shown only when applicable), Razorpay Checkout loaded on demand; after payment the server verifies before activation, with polling fallback.
- Payments & invoices (PDF download through the proxy), active plans.
- **Verification:** submit identity / ownership / authorisation documents (encrypted on the server), badge status, submission history with rejection reasons.

## 9c — Roommates (`/dashboard/roommate`)
- Profile form: about you, what you're looking for (live-with, city, move-in, budget, room, up to 5 localities, "I have a place"), lifestyle (food, smoking, drinking, sleep, guests, cleanliness slider, pets), visibility.
- Matches with score badge, reasons and cautions, filters (all / 50+ / 75+), pagination, connect with a note, report profile, disclaimer.
- Tabs: requests (accept / decline), sent (cancel), connected (open chat).

## Bugs found & fixed
- **Drafts without rent failed** (`rent` column was NOT NULL) — the backend promised partial drafts. Migration makes rent nullable; submit still requires it. Backend test added (148 passing).
- Session sign-out from the website was blocked by the proxy's auth filter → now only token-issuing auth routes are blocked.
- Plans page layout cramped at laptop width.

## Verified (real browser, Playwright)
- **Owner:** OTP sign-up as owner → wizard steps 1–4 → photo uploaded and processed by the queue worker → submitted → "Pending"; all 11 owner/tenant pages return 200 with no console errors.
- **Chat:** owner replies in a thread; tenant inbox shows the unread message; tenant opens and sees it.
- **Roommates:** profile created through the form → match shown at 99/100 with reasons → request sent → other user accepts on mobile → chat works.
- Production build and typecheck clean.
