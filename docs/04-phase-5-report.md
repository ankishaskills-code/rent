# Phase 5 report — Tenant & owner dashboards, enquiries, messaging

Status: **complete** — 91 automated tests passing (17 new) + live run of the tenant ↔ owner flow.

## Completed
- **Favourites & recently viewed** — idempotent save/unsave with save counters; saved listings that are rented/removed stay visible as "not available" instead of disappearing.
- **Enquiries** — open a private chat with the owner; repeat enquiries continue the same thread; owner inbox with filters; replying auto-marks "responded"; owner can close or mark spam (closed threads are read-only). 15 new enquiries per user per day.
- **In-app messaging** — conversation list with unread counts, paginated history, read receipts ("seen"), flood control (20 msgs/min, no identical repeats within 2 min). Strictly private: only participants can read or post.
- **Visit requests** — 7 AM–9 PM IST, 1 hour to 60 days ahead; owner confirms / reschedules / cancels / completes; tenant can cancel; **exact address is shared only after the owner confirms**.
- **Contact options** — call / WhatsApp revealed only to logged-in users and only as the owner allows (`chat`-only owners stay private). 20 listings/day per user, every reveal is audit-logged, with a pre-filled WhatsApp message and a safety tip.
- **Block user** — stops messages, new enquiries, visit requests and contact reveal in both directions.
- **In-app notifications** — new enquiry, new message, visit requested/confirmed/rescheduled/cancelled; list + mark read.
- **Tenant dashboard** — saved, recently viewed, open enquiries, upcoming visits, unread messages & notifications, roommate requests.
- **Owner dashboard** — listings by status, available properties, views, saves, contact reveals, enquiries (total/new), upcoming visits, unread messages, plan usage.
- **Listing analytics** — daily stats table; lifetime + 7-day totals for everyone; 30-day day-by-day series for Premium/Featured/Business (freemium upsell).
- **Privacy** — other users appear as "First L." everywhere; no phone numbers in enquiry, chat or dashboard payloads (tested).

## Files
- Migration: `2026_12_02_100600_create_property_daily_stats_table.php`
- Models: `Favourite`, `Enquiry`, `VisitRequest`, `Conversation`, `ConversationParticipant`, `Message`, `Block` (+ `User::displayName()`)
- Services: `Services/Engagement/{PropertyStats,MessagingService}.php`, `Notifications/ActivityNotification.php`
- Controllers: `Engagement/{Favourite,Enquiry,Visit,Conversation,Block,Contact,Notification,Dashboard}Controller.php`
- Updated: `PropertySearchController` (stats, `is_saved`, `is_own`), `PropertyDetailResource`, `routes/api.php`, `AppServiceProvider` (engage/messages rate limits)
- Tests: `tests/Feature/EngagementTest.php`

## Database changes
- New `property_daily_stats` (property × date: views, saves, enquiries, visit_requests, contact_reveals)
- `properties.contact_reveals_count`

## Tested
Favourites (idempotent, counters, unavailable listings, drafts refused), recently viewed, enquiry → chat → owner reply → status/notifications, thread reuse, closed thread, no phone leakage, own-listing/guest/draft/validation rules, daily enquiry cap, private conversations, flood control, blocking (chat/enquiry/contact), contact preferences + counting + audit + daily cap, visit lifecycle + address privacy + tenant permissions, visiting-hour rules, dashboards, basic vs premium analytics, notifications.

## Issues remaining
- Real-time delivery (WebSocket) not added yet — apps poll `/conversations` and `/notifications`. Push notifications (FCM) arrive with the notifications phase.
- Reporting a user/listing (`reports` table) is built with admin moderation in Phase 7.

## Next: Phase 6
Roommate matching (profiles, preferences, rule-based compatibility score with reasons, connection requests, consent-based chat, report/block) and PG/Hostel management (rooms, beds, per-bed rent, food charges, live vacancy).
