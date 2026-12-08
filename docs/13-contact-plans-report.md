# Owner contact unlock and tenant contact plans

Goal: earn money from tenants. The property, photos and rent stay public, but the
owner's phone number, WhatsApp and exact address are locked. A tenant must finish
registration to unlock, gets a few free unlocks, and then buys a contact plan.

## How it works

| Step | What happens |
|---|---|
| Visitor (not logged in) | Sees the listing. No phone, no WhatsApp, no exact address. Button "Unlock owner contact" goes to login. |
| Signed in, registration not complete | Asked for name, gender and student/working first (server returns 422 `profile_incomplete`). |
| Registration complete | First **3 unlocks free** (admin setting `free_contact_unlocks`). The user confirms before each one is used. |
| Free unlocks used | Must buy a tenant plan (server returns 402 `plan_required`). |
| Already unlocked listing | Opening it again is free and shows the details again. |

Tenant plans (seeded, editable in Admin → Plans):

| Plan | Price | Contacts | Valid for |
|---|---|---|---|
| Basic | ₹49 | 5 | 7 days |
| Standard | ₹99 | 15 | 30 days |
| Plus | ₹199 | 40 | 60 days |

Payment uses the existing Razorpay flow. A plan becomes active only after the server
verifies the payment (signature + captured status, or the signed webhook), never from
the browser alone. Unused contacts expire with the plan.

## No sharing numbers in chat

Until the tenant unlocks a listing, phone numbers, emails, links, WhatsApp/Telegram/
Instagram links and @handles in chat messages, enquiry text and visit notes are shown
as `•••••` to the other side. Dates and rent amounts are kept. The stored text is not
changed, so after the unlock both sides see the full messages. After the unlock the owner
also sees the tenant's phone number. The exact visit address shows only when the visit is
confirmed **and** the tenant has unlocked the listing. Roommate chats are not masked.

Known limit: numbers written in words ("nine eight three…") are not masked.

## Safety and limits

- Unlocks run inside a database transaction with a row lock, so two taps cannot spend twice.
- At most 30 new unlocks per user per day (stops scraping).
- Each unlock is logged (`listing.contact_unlocked`) and counted in listing stats.
- Blocked users cannot unlock each other.
- The unlock list is included in the user's data export.

## Where it is

- API: `GET/POST /properties/{id}/contact`, `GET /me/contact-access` (see `docs/api/README.md`).
- Website: listing page unlock button, `Dashboard → Contact plan` page, owner enquiries show the
  tenant phone after unlock, chat banner, admin plan fields and the `free_contact_unlocks` setting.
- Android app: "Contact" button on a listing runs the same flow (registration form, confirm,
  details). When a plan is needed the app lists the tenant plans and opens the website plan page
  to pay; the app has no payment screen of its own. Chat shows the "contact hidden" banner.
- Fixed on the way: dashboard pages overflowed on phones (content column grew to the nav width).

## Tests

- Backend: `tests/Feature/ContactUnlockTest.php` (11 tests). Full suite: 171 passed.
- App: `mobile/test/contact_unlock_test.dart` (4 widget tests). `flutter analyze` clean, 11 tests pass.
- Checked in a real browser: visitor locked, registration, 3 free unlocks, 4th asks for a plan,
  owner sees masked chat, then the tenant phone after unlock.
- Not checked end to end: a real Razorpay payment for a tenant plan (no Razorpay keys yet).
  Plan activation is covered by a test that sends a signed webhook.
