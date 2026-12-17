<?php

namespace App\Services\Listings;

use App\Models\Amenity;
use App\Models\Property;
use App\Models\Setting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\FurnishingItems;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Listing lifecycle: draft → pending → active → paused / rented / expired; pending → rejected. */
class ListingService
{
    public function __construct(private Entitlements $entitlements) {}

    /** Gender implied by sub-category (e.g. Boys PG ⇒ male). */
    public const CATEGORY_GENDER = [
        'boys-pg' => 'male', 'boys-hostel' => 'male', 'male-roommate' => 'male',
        'girls-pg' => 'female', 'girls-hostel' => 'female', 'female-roommate' => 'female',
    ];

    public function save(Property $property, array $data, ?array $amenityIds, User $owner): Property
    {
        return DB::transaction(function () use ($property, $data, $amenityIds, $owner) {
            $isNew = ! $property->exists;
            $property->fill($data);
            if ($isNew) {
                $property->user_id = $owner->id;
                $property->status = Property::DRAFT;
            }

            $property->loadMissing('category', 'locality');
            $this->applyCategoryRules($property);
            // Item details only make sense for semi / fully furnished; keep them clean and ordered.
            $property->advance_months = (int) ($property->advance_months ?? 0);
            $furnished = in_array($property->furnishing, ['semi', 'full'], true);
            if ($furnished && $amenityIds !== null) {
                // Furniture ticked as an amenity goes into the checklist instead (no "Bed" twice on the page).
                $items = $property->furnishing_items ?? [];
                foreach (Amenity::whereIn('id', $amenityIds)->pluck('slug', 'id') as $id => $slug) {
                    if ($key = FurnishingItems::AMENITY_KEYS[$slug] ?? null) {
                        $items[$key] = max(1, (int) ($items[$key] ?? 0));
                        $amenityIds = array_values(array_diff($amenityIds, [$id]));
                    }
                }
                $property->furnishing_items = $items;
            }
            $property->furnishing_items = $furnished ? FurnishingItems::normalize($property->furnishing_items) : null;
            $other = $furnished ? trim(preg_replace('/\s+/u', ' ', (string) $property->furnishing_other)) : '';
            $property->furnishing_other = $other === '' ? null : $other;
            $property->city_id = $property->locality->city_id;

            // Material edits to a live listing go back to moderation.
            $needsReview = ! $isNew && $property->status === Property::ACTIVE
                && $property->isDirty(Property::REVIEW_FIELDS) && $this->needsApproval($property);
            if ($needsReview) {
                $property->status = Property::PENDING;
                $property->submitted_at = now();
            }

            $property->dedupe_hash = $this->dedupeHash($property);
            $property->save();

            if ($amenityIds !== null) {
                $property->amenities()->sync($amenityIds);
            }

            AuditLogger::log($isNew ? 'listing.created' : ($needsReview ? 'listing.edited_resubmitted' : 'listing.updated'), $property);

            return $property;
        });
    }

    public function submit(Property $property): Property
    {
        $this->assertStatus($property, [Property::DRAFT, Property::REJECTED]);
        $this->assertComplete($property);
        $this->flagDuplicates($property);
        $this->assertQuota($property);

        $property->rejection_reason = null;
        $property->submitted_at = now();

        if ($this->needsApproval($property)) {
            $property->status = Property::PENDING;
            $property->save();
        } else {
            $this->publish($property);
        }
        AuditLogger::log('listing.submitted', $property);

        return $property;
    }

    public function approve(Property $property, User $admin): Property
    {
        $this->assertStatus($property, [Property::PENDING]);
        $property->approved_by = $admin->id;
        $property->approved_at = now();
        $this->publish($property);
        AuditLogger::log('listing.approved', $property, ['status' => Property::PENDING], ['status' => Property::ACTIVE]);

        return $property;
    }

    public function reject(Property $property, string $reason): Property
    {
        $this->assertStatus($property, [Property::PENDING]);
        $property->status = Property::REJECTED;
        $property->rejection_reason = $reason;
        $property->save();
        AuditLogger::log('listing.rejected', $property, ['status' => Property::PENDING], ['status' => Property::REJECTED, 'reason' => $reason]);

        return $property;
    }

    public function pause(Property $property): Property
    {
        $this->assertStatus($property, [Property::ACTIVE]);

        return $this->transition($property, Property::PAUSED, 'listing.paused');
    }

    public function resume(Property $property): Property
    {
        $this->assertStatus($property, [Property::PAUSED]);
        if ($property->expires_at?->isPast()) {
            return $this->transition($property, Property::EXPIRED, 'listing.expired');
        }
        $this->assertQuota($property);

        return $this->transition($property, Property::ACTIVE, 'listing.resumed');
    }

    public function markRented(Property $property): Property
    {
        $this->assertStatus($property, [Property::ACTIVE, Property::PAUSED]);

        return $this->transition($property, Property::RENTED, 'listing.rented');
    }

    /** Re-list an expired or rented listing (goes through moderation again), or extend one about to expire. */
    public function renew(Property $property): Property
    {
        if ($property->status === Property::ACTIVE) {
            if ($property->expires_at && $property->expires_at->gt(now()->addDays(7))) {
                throw ValidationException::withMessages(['status' => 'Listing can be renewed in the last 7 days before expiry.']);
            }
            $property->expires_at = now()->addDays($this->validityDays());
            $property->save();
            AuditLogger::log('listing.renewed', $property);

            return $property;
        }

        $this->assertStatus($property, [Property::EXPIRED, Property::RENTED]);
        $this->assertQuota($property);
        $property->submitted_at = now();
        if ($this->approvalRequired()) {
            $property->status = Property::PENDING;
            $property->save();
        } else {
            $this->publish($property);
        }
        AuditLogger::log('listing.renewal_submitted', $property);

        return $property;
    }

    /** Scheduled: expire listings past their validity. Returns count. */
    public function expireDue(): int
    {
        $ids = Property::where('status', Property::ACTIVE)->where('expires_at', '<=', now())->pluck('id');
        if ($ids->isNotEmpty()) {
            Property::whereIn('id', $ids)->update(['status' => Property::EXPIRED, 'updated_at' => now()]);
        }

        return $ids->count();
    }

    /** Hidden fields are cleared; category-implied gender is enforced. */
    private function applyCategoryRules(Property $property): void
    {
        // Only Property / Plot listings can be for sale; a sale has no deposit, advance or maintenance.
        if (! ($property->category->field_schema['sale'] ?? false)) {
            $property->purpose = 'rent';
        }
        if ($property->forSale()) {
            $property->deposit = 0;
            $property->advance_months = 0;
            $property->maintenance = 0;
        }
        foreach ($property->category->field_schema['hidden'] ?? [] as $field) {
            if (in_array($field, Property::OWNER_FIELDS, true)) {
                $property->{$field} = in_array($field, ['food_available', 'power_backup', 'electricity_included'], true) ? false : null;
            }
        }
        if ($gender = self::CATEGORY_GENDER[$property->category->slug] ?? null) {
            $property->gender_pref = $gender;
        }
        if (in_array('tenant_pref', $property->category->field_schema['hidden'] ?? [], true)) {
            $property->tenant_pref = 'any';
        }
    }

    private function assertComplete(Property $property): void
    {
        $property->loadMissing('category');
        $missing = [];
        foreach ($property->category->field_schema['required'] ?? [] as $field) {
            if ($property->{$field} === null || $property->{$field} === '') {
                $missing[$field] = "The {$field} field is required for {$property->category->name}.";
            }
        }
        foreach (['title', 'description', 'rent', 'available_from'] as $field) {
            if ($field === 'available_from' && $property->forSale()) {
                continue; // a sale has no "available from" date
            }
            if (blank($property->{$field})) {
                $missing[$field] = $field === 'rent' && $property->forSale() ? 'Enter the price before submitting.' : "The {$field} field is required before submitting.";
            }
        }
        if (mb_strlen((string) $property->description) < 30) {
            $missing['description'] ??= 'Description must be at least 30 characters before submitting.';
        }
        if (! $property->images()->where('status', 'ready')->exists()) {
            $missing['photos'] = 'Add at least one photo before submitting.';
        }
        if ($property->hasRooms() && ! $property->pgRooms()->where('is_active', true)->exists()) {
            $missing['rooms'] = 'Add at least one room type with beds and rent before submitting.';
        }
        if ($missing) {
            throw ValidationException::withMessages($missing);
        }
    }

    private function assertQuota(Property $property): void
    {
        $owner = $property->owner;
        if (! $this->entitlements->canActivateAnother($owner, $property)) {
            $max = $this->entitlements->maxActiveListings($owner);
            $msg = \App\Support\Billing::paidPlansEnabled()
                ? "Your plan allows {$max} active listing(s). Pause or mark another listing as rented, or upgrade your plan."
                : "You can have {$max} active listings. Pause or mark another listing as rented to post a new one.";
            if (count(\App\Services\Devices\DeviceLinks::sharedUserIds($owner)) > 1 && $owner->properties()->whereIn('status', Property::QUOTA_STATUSES)->count() < (int) $max) {
                $msg = "The {$max} free listings are counted per phone, and another account on this phone is already using them. Upgrade your plan to post more.";
            }
            throw ValidationException::withMessages(['plan' => $msg])
                ->status(402);
        }
    }

    private function assertStatus(Property $property, array $allowed): void
    {
        if (! in_array($property->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => "This action isn't available while the listing is {$property->status}."])->status(409);
        }
    }

    private function publish(Property $property): void
    {
        $property->status = Property::ACTIVE;
        $property->published_at ??= now();
        $property->expires_at = now()->addDays($this->validityDays());
        $property->save();
    }

    private function transition(Property $property, string $to, string $action): Property
    {
        $from = $property->status;
        $property->status = $to;
        $property->save();
        AuditLogger::log($action, $property, ['status' => $from], ['status' => $to]);

        return $property;
    }

    private function flagDuplicates(Property $property): void
    {
        if (! $property->dedupe_hash) {
            return;
        }
        $dupes = Property::where('dedupe_hash', $property->dedupe_hash)->whereKeyNot($property->id)
            ->whereIn('status', [Property::PENDING, Property::ACTIVE, Property::PAUSED])->get(['id', 'user_id']);

        if ($dupes->firstWhere('user_id', $property->user_id)) {
            throw ValidationException::withMessages(['duplicate' => 'You already have a live listing for this property. Edit that listing instead.'])->status(409);
        }
        // Same property listed by someone else → keep, but flag for moderators.
        $property->duplicate_of_id = $dupes->first()?->id;
    }

    /** Normalised identity of the physical unit: locality + address + category group + bedrooms. */
    public function dedupeHash(Property $property): ?string
    {
        $address = preg_replace('/[^a-z0-9\x{0900}-\x{097F}]+/u', '', mb_strtolower((string) $property->address));
        if (mb_strlen($address) < 8) {
            return null; // too little information to call two listings the same
        }

        return hash('sha256', implode('|', [$property->locality_id, $address, $property->category->group, $property->bedrooms]));
    }

    private function approvalRequired(): bool
    {
        return (bool) Setting::get('require_approval', true);
    }

    /**
     * Each owner's first few listings (setting listings_without_approval, default 3) go live without review;
     * later ones wait for an admin. Rejected listings and possible duplicates are always reviewed.
     */
    private function needsApproval(Property $property): bool
    {
        if (! $this->approvalRequired()) {
            return false;
        }
        if ($property->status === Property::REJECTED || $property->duplicate_of_id) {
            return true;
        }

        return ! $this->withinFreeApprovals($property);
    }

    /**
     * Is this among the owner's first N listings ever published? Deleted listings count, so re-posting doesn't reset it.
     * Counted per phone: listings by other accounts seen on the same phone count too.
     */
    private function withinFreeApprovals(Property $property): bool
    {
        $free = (int) Setting::get('listings_without_approval', 3);
        if ($free <= 0) {
            return false;
        }
        $owners = $property->owner ? \App\Services\Devices\DeviceLinks::sharedUserIds($property->owner) : [$property->user_id];
        $earlier = Property::withTrashed()->whereIn('user_id', $owners)->whereNotNull('published_at')->whereKeyNot($property->getKey());
        if ($property->published_at) {
            $earlier->where(fn ($q) => $q->where('published_at', '<', $property->published_at)
                ->orWhere(fn ($q) => $q->where('published_at', $property->published_at)->where($property->getKeyName(), '<', $property->getKey())));
        }

        return $earlier->count() < $free;
    }

    private function validityDays(): int
    {
        return (int) Setting::get('listing_validity_days', 60);
    }
}
