<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/** Public listing detail. Requires card relations + amenities + media(ready) + owner. */
class PropertyDetailResource extends PropertyCardResource
{
    public function toArray(Request $request): array
    {
        $owner = $this->owner;

        return parent::toArray($request) + [
            'description' => $this->description === null ? null : \App\Support\ContactMasker::mask($this->description),
            'rules' => $this->rules === null ? null : \App\Support\ContactMasker::mask($this->rules),
            'floor' => $this->floor,
            'total_floors' => $this->total_floors,
            'parking' => $this->parking,
            'water_supply' => $this->water_supply,
            'power_backup' => $this->power_backup,
            'electricity_included' => $this->electricity_included,
            'contact_pref' => $this->contact_pref,
            'rooms' => $this->relationLoaded('pgRooms') && $this->pgRooms->isNotEmpty()
                ? $this->pgRooms->where('is_active', true)->map(fn ($r) => $r->only(['id', 'label', 'sharing', 'rent_per_bed', 'food_charges', 'ac', 'attached_bathroom'])
                    + ['available_beds' => $r->availableBeds(), 'status' => $r->availableBeds() > 0 ? 'available' : 'full'])->values()
                : null,
            'furnishing_items' => \App\Support\FurnishingItems::present($this->furnishing_items),
            'furnishing_other' => $this->furnishing_other,
            // Furnished listings show furniture in the checklist; older listings may also have it as amenities.
            'amenities' => $this->amenities
                ->reject(fn ($a) => in_array($this->furnishing, ['semi', 'full'], true) && isset(\App\Support\FurnishingItems::AMENITY_KEYS[$a->slug]))
                ->map->only(['name', 'name_hi', 'slug', 'icon', 'group'])->values(),
            'media' => $this->media->where('status', 'ready')->map(fn ($m) => [
                'id' => $m->id, 'type' => $m->type, 'urls' => $m->urls(), 'width' => $m->width, 'height' => $m->height,
            ])->values(),
            'owner' => [
                // First name + initial only; contact goes through enquiry/chat (Phase 5).
                'display_name' => $owner->displayName(),
                'type' => $owner->ownerProfile?->type,
                'business_name' => $owner->ownerProfile?->business_name,
                'verified' => $owner->ownerProfile?->verification_status === 'verified',
                'member_since' => $owner->created_at?->toDateString(),
            ],
            'verification_note' => 'A verified badge means the owner\'s identity was checked. It does not guarantee every listing detail — visit before paying.',
            'expires_at' => $this->expires_at,
        ];
    }
}
