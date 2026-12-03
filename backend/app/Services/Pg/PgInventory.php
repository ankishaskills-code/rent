<?php

namespace App\Services\Pg;

use App\Models\Favourite;
use App\Models\Property;
use App\Models\User;
use App\Notifications\ActivityNotification;

/** Keeps a PG/hostel listing's starting rent and bed availability in sync with its rooms. */
class PgInventory
{
    public function sync(Property $property): void
    {
        $rooms = $property->pgRooms()->where('is_active', true)->get();
        $wasAvailable = (int) $property->beds_available;
        $hadBeds = (int) $property->beds_total > 0;

        $property->beds_total = $rooms->sum('total_beds');
        $property->beds_available = $rooms->sum(fn ($r) => $r->availableBeds());
        if ($rooms->isNotEmpty()) {
            $property->rent = $rooms->min('rent_per_bed'); // "starting from" price used by search
            $property->food_available = $property->food_available || $rooms->contains(fn ($r) => $r->food_charges > 0);
        }
        $property->sort_rank = $property->computeSortRank();
        $property->saveQuietly();

        // Beds freed up on a full, live PG → tell people who saved it.
        if ($hadBeds && $wasAvailable === 0 && $property->beds_available > 0 && $property->status === Property::ACTIVE) {
            $userIds = Favourite::where('property_id', $property->id)->pluck('user_id');
            User::whereIn('id', $userIds)->get()->each->notify(new ActivityNotification(
                'availability_update', 'Beds available again',
                "{$property->title} now has {$property->beds_available} bed(s) available.",
                ['property_id' => $property->public_id],
            ));
        }
    }
}
