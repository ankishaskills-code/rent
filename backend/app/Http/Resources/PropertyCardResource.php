<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public listing card. No street address, no exact coordinates, no owner phone.
 * Requires: category, locality, city, owner.ownerProfile, thumbnail; images_count.
 */
class PropertyCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => strtolower($this->public_id),
            'title' => \App\Support\ContactMasker::mask($this->title),
            'url_path' => $this->publicPath(),
            'category' => ['name' => $this->category->name, 'name_hi' => $this->category->name_hi, 'slug' => $this->category->slug, 'group' => $this->category->group],
            'locality' => ['name' => $this->locality->name, 'name_hi' => $this->locality->name_hi, 'slug' => $this->locality->slug],
            'city' => ['name' => $this->city->name, 'name_hi' => $this->city->name_hi, 'slug' => $this->city->slug],
            'purpose' => $this->purpose ?? 'rent', // sale: "rent" is the total asking price
            'rent' => $this->rent,
            'deposit' => $this->deposit,
            'advance_months' => (int) ($this->advance_months ?? 0),
            'maintenance' => $this->maintenance,
            'furnishing' => $this->furnishing,
            'bedrooms' => $this->bedrooms,
            'bathrooms' => $this->bathrooms,
            'area_sqft' => $this->area_sqft,
            'gender_pref' => $this->gender_pref,
            'tenant_pref' => $this->tenant_pref,
            'food_available' => $this->food_available,
            'available_from' => $this->available_from?->toDateString(),
            'beds' => $this->beds_total !== null ? ['total' => $this->beds_total, 'available' => $this->beds_available,
                'status' => $this->beds_available > 0 ? 'available' : 'full'] : null,
            'thumbnail' => $this->thumbnail?->urls(),
            'photos_count' => $this->images_count ?? null,
            // ~110 m precision: enough for a map pin, not enough to find the door.
            'approx_location' => $this->lat !== null ? ['lat' => round($this->lat, 3), 'lng' => round($this->lng, 3)] : null,
            'badges' => [
                'featured' => $this->isFeaturedNow(),
                'premium' => (bool) $this->is_premium,
                'verified_owner' => $this->owner->ownerProfile?->verification_status === 'verified',
            ],
            'published_at' => $this->published_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
