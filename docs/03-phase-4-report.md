# Phase 4 report — Listings, media & search

Status: **complete** — 74 automated tests passing (34 new) + end-to-end run against a live server with a Redis queue worker.

## Completed
- **Listing CRUD** for owners, PG owners and agents: drafts can be partial; full validation (India-only coordinates, rent ₹500–₹10 lakh, future availability date, floor ≤ total floors, leaf category, active or own-pending locality).
- **Category-aware rules:** each category's required fields are enforced on submit; irrelevant fields are cleared (e.g. bedrooms for PG); Boys/Girls PG, hostel and roommate categories force the gender preference.
- **Lifecycle:** draft → pending → active → paused / rented / expired, rejected → edit → resubmit, renew. Material edits to a live listing go back to review. Hourly `listings:expire` scheduler job. Soft delete. Every transition is audit-logged.
- **Freemium limits (server-enforced):** Free = 1 live listing & 5 photos; Premium/Featured listing = 15 photos + video; Business = 25 live listings. Expired subscriptions don't count. Upload limit is race-safe (row lock).
- **Media pipeline:** raw uploads go to private storage → queued job re-encodes to WebP (400/960/1600 px), fixes phone rotation, strips EXIF/GPS, deletes the raw file. Example: 120 KB JPEG → 1 KB thumbnail. Cover photo, reorder, delete (files removed). One video for premium listings.
- **Duplicate detection:** same owner + same address → blocked; another user listing the same address → allowed but flagged for moderators; identical photos on another owner's listing → flagged (perceptual hash).
- **Search:** city, locality (multi), category group or sub-category, rent range, deposit, furnishing, BHK (4+), gender, family/bachelor, food, available-by, amenities (all must match), verified owners, keyword (MySQL full-text + locality names, Hindi included), map bounds. Sorts: relevance (featured → premium → newest), latest, rent ↑/↓, recently updated, featured. Pagination, map markers view, search suggestions, similar listings, empty results.
- **Listing detail:** amenities, photos, owner shown as "First L." with verified badge and a clear note that verification ≠ guarantee. View counter (once per viewer per 6 h) and recently-viewed history.
- **Privacy:** public responses never contain the street address, owner phone or exact coordinates (rounded to ~110 m). Verified by test and live check.
- **Admin moderation (minimal):** pending queue, approve, reject with reason. Full admin panel in Phase 7.
- SEO-ready paths: `/lakhimpur-kheri/property/2-bhk-family-flat-in-bajpai-colony-<id>`.

## Files
- Migration: `2026_12_02_100500_add_listing_moderation_fields.php`
- Models: `Property`, `PropertyMedia`, `Subscription` (+ `User` relations), `PropertyFactory` (tests only)
- Services: `Services/Listings/{Entitlements,ListingService,ImageProcessor}.php`, `Jobs/ProcessPropertyImage.php`
- HTTP: `Requests/PropertyRequest.php`, `Resources/{PropertyCard,PropertyDetail,OwnerProperty}Resource.php`, `Policies/PropertyPolicy.php`, controllers `Owner/PropertyController`, `Owner/PropertyMediaController`, `PropertySearchController`, `Admin/ListingModerationController`
- `routes/api.php`, `routes/console.php` (scheduler), `AppServiceProvider` (upload rate limit)
- Tests: `ListingLifecycleTest`, `ListingMediaTest`, `PropertySearchTest`

## Database changes
- `properties`: `duplicate_of_id`, `submitted_at`
- `property_media`: `status`, `mime`, `width`, `height`, `duplicate_of_media_id`

## Tested
Create → submit → approve → search → detail (guest); reject → edit → resubmit; edit-triggers-review; pause/resume/rented/renew; plan quota (free vs business, expired subscription); category rules; validation; authorisation (other owner, tenant, non-admin); mass-assignment of system fields; duplicates (same owner blocked, other owner flagged, identical photo flagged); own pending locality; expiry job; soft delete; WebP variants + temp cleanup; bad/fake/small/oversize files; photo & video limits; cover/reorder/delete; all search filters, amenity AND-match, sort order incl. expired featured, keyword, pagination, empty result, unknown city, map bounds, suggestions (incl. Hindi), similar, owner preview, no N+1 queries.

## Issues remaining
- Production needs a running **queue worker** (Supervisor) and **scheduler** (cron) — covered in the Phase 12 deployment guide.
- Video is stored as uploaded (no transcoding/compression). A transcoding step (ffmpeg) can be added later if videos get heavy.
- Media is on the local `public` disk; switching to S3/R2 + CDN is a config change (`FILESYSTEM_DISK`) planned for deployment.
- Premium/featured flags on listings are set by the payment flow in Phase 8.

## Next: Phase 5
Tenant & owner dashboards: favourites, recently viewed, enquiries, visit requests, in-app messaging (with privacy and rate limits), contact reveal / WhatsApp / call per owner preference, owner listing analytics and dashboard stats.
