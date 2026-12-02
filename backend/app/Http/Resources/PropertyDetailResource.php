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
            'description' => $this->description,
            'rules' => $this->rules,
            'floor' => $this->floor,
            'total_floors' => $this->total_floors,
            'parking' => $this->parking,
            'water_supply' => $this->water_supply,
            'power_backup' => $this->power_backup,
            'electricity_included' => $this->electricity_included,
            'contact_pref' => $this->contact_pref,
            'amenities' => $this->amenities->map->only(['name', 'name_hi', 'slug', 'icon', 'group'])->values(),
            'media' => $this->media->where('status', 'ready')->map(fn ($m) => [
                'id' => $m->id, 'type' => $m->type, 'urls' => $m->urls(), 'width' => $m->width, 'height' => $m->height,
            ])->values(),
            'owner' => [
                // First name + initial only; contact goes through enquiry/chat (Phase 5).
                'display_name' => $this->displayName($owner->name),
                'type' => $owner->ownerProfile?->type,
                'business_name' => $owner->ownerProfile?->business_name,
                'verified' => $owner->ownerProfile?->verification_status === 'verified',
                'member_since' => $owner->created_at?->toDateString(),
            ],
            'verification_note' => 'A verified badge means the owner\'s identity was checked. It does not guarantee every listing detail — visit before paying.',
            'expires_at' => $this->expires_at,
        ];
    }

    private function displayName(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        if (! $parts || $parts[0] === '') {
            return 'Owner';
        }

        return $parts[0].(isset($parts[1]) ? ' '.mb_substr($parts[1], 0, 1).'.' : '');
    }
}
