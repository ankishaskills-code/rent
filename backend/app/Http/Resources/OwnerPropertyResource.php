<?php

namespace App\Http\Resources;

use App\Services\Listings\Entitlements;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The owner's own view of a listing (full data incl. address, moderation status, media processing state). */
class OwnerPropertyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $ent = app(Entitlements::class);

        return [
            'id' => strtolower($this->public_id),
            'url_path' => $this->publicPath(),
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'category_id' => $this->category_id,
            'category' => $this->category->only(['id', 'name', 'slug', 'group']) + ['sale' => (bool) ($this->category->field_schema['sale'] ?? false)],
            'locality_id' => $this->locality_id,
            'locality' => $this->locality->only(['id', 'name', 'slug']) + ['approved' => $this->locality->is_active],
            'city' => $this->city->only(['id', 'name', 'slug']),
            ...collect(\App\Models\Property::OWNER_FIELDS)->reject(fn ($f) => in_array($f, ['category_id', 'locality_id'], true))->mapWithKeys(fn ($f) => [$f => $this->{$f}])->all(),
            'available_from' => $this->available_from?->toDateString(),
            'furnishing_items' => (object) ($this->furnishing_items ?? []),   // always a JSON object
            'amenity_ids' => $this->amenities->pluck('id'),
            'media' => $this->media->map(fn ($m) => [
                'id' => $m->id, 'type' => $m->type, 'status' => $m->status, 'is_thumbnail' => $m->is_thumbnail,
                'sort' => $m->sort, 'urls' => $m->urls(), 'room_type' => $m->room_type, 'caption' => $m->caption,
            ])->values(),
            'limits' => ['max_photos' => $ent->maxPhotos($this->resource), 'allow_video' => $ent->allowsVideo($this->resource)],
            'beds_total' => $this->beds_total,
            'beds_available' => $this->beds_available,
            'is_premium' => $this->is_premium,
            'is_featured' => $this->isFeaturedNow(),
            'flags' => ['possible_duplicate' => $this->duplicate_of_id !== null],
            'stats' => ['views' => $this->views_count, 'saves' => $this->saves_count, 'enquiries' => $this->enquiries_count],
            'submitted_at' => $this->submitted_at,
            'published_at' => $this->published_at,
            'expires_at' => $this->expires_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
