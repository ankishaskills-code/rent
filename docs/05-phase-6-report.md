# Phase 6 report — Roommate matching & PG / hostel management

Status: **complete** — 107 automated tests passing (16 new) + live matching demo.

## Completed
**Roommate matching (core differentiator)**
- Roommate profile with all requested fields: display name, optional photo, age, gender, who they want to live with, occupation & type, city, up to 5 preferred localities, budget range, move-in date, sharing preference, lifestyle (food, smoking, drinking, sleep, cleanliness 1–5, guests, pets, languages), intro, optional link to their own listing, visibility toggle.
- **Rule-based compatibility score 0–100** with breakdown, positive reasons and cautions — budget 30, locality 20, move-in 15, sharing 10, lifestyle 25.
- Matches: same city, mutual gender preference, sensible budget/date window, only visible/active users, blocked users excluded both ways; ranked by score; `min_score` filter; pagination.
- **Consent-based contact:** connection request → receiver accepts/rejects (sender can cancel); chat opens only after acceptance; crossing requests auto-accept; 30-day cooldown after rejection; 10 requests/day; notifications for request and acceptance.
- **Privacy:** others see an age band (e.g. 22–25) and move-in month — never exact age, date, or phone. Disclaimer on every match response that scores don't guarantee compatibility or safety.
- Block (existing) and **report** (new) for profiles.

**PG / hostel management**
- Room types per PG/hostel/co-living listing: label, beds per room, number of rooms, occupied beds, rent per bed, food charges, AC, attached bathroom, active flag. Total beds derived automatically.
- Quick occupancy +/- (race-safe), capacity can never be exceeded.
- Listing keeps "rent from" (lowest bed rent), total & available beds, food flag in sync → search filter "beds available", "Full" badge on cards, room-wise availability on detail page.
- Users who saved a full PG get an "availability update" notification when a bed frees up.
- PG/hostel listings can't be submitted without at least one room.

**Reporting (shared)**
- Report listings, users, roommate profiles and chat messages with reasons; duplicate-report guard; daily cap; message reports only by the recipient. Admin review in Phase 7.

## Live demo (Lakhimpur Kheri)
```
Aman ke matches:
  Rohit (26–30, student) -> score 99/100
     + Budgets overlap (₹3,500–₹4,500); Both prefer Kashi Nagar; Move-in dates match; Both vegetarian; Both non-smokers; Similar sleep schedule
  Sahil (26–30, working) -> score 67/100
     + Budgets overlap (₹4,500–₹5,000); Both prefer Bahadur Nagar; Move-in dates match
     - Different food habits; Different sleep schedules
```

## Files
- Migration: `2026_12_02_100700_add_pg_availability_to_properties.php`
- Models: `RoommateProfile`, `RoommatePreference`, `RoommateConnection`, `PgRoom`, `Report` (+ relations on `User`, `Property`)
- Services: `Roommates/{CompatibilityScorer,MatchFinder}.php`, `Pg/PgInventory.php`
- Controllers: `Roommates/{RoommateProfile,RoommateConnection}Controller.php`, `Owner/PgRoomController.php`, `Engagement/ReportController.php`
- Updated: search (beds filter, rooms on detail), card/detail/owner resources, `ListingService` (rooms required on submit), routes
- Tests: `RoommateTest`, `PgRoomTest`, `ReportTest`

## Database changes
- `properties.beds_total`, `properties.beds_available` (+ index with city/status)

## Bugs found & fixed during this phase
- Roommate profile/preference upsert tried to mass-assign foreign keys (blocked by model protection) → now set safely.
- Match list lazy-loaded the city → now eager-loaded (no N+1).

## Issues remaining
- Matching ranks in PHP over a capped pool of 500 candidates per city — fine for launch; move scoring into SQL or a search engine if a city grows past a few thousand active profiles.
- Roommate photos aren't moderated automatically; admins will review via reports (Phase 7).

## Next: Phase 7
Admin dashboard APIs & moderation: stats, user/owner management (suspend, deletion purge), listing moderation (approve/reject/suspend/remove/feature), categories, cities & localities (incl. approving owner-suggested mohallas), verification documents (private, encrypted, access-logged), reports & complaints, roommate moderation, CMS pages, banners, SEO meta, settings, roles & permissions, audit log viewer.
