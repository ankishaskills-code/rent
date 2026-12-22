<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Property extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    public const DRAFT = 'draft';
    public const PENDING = 'pending';
    public const ACTIVE = 'active';
    public const PAUSED = 'paused';
    public const RENTED = 'rented';
    public const REJECTED = 'rejected';
    public const EXPIRED = 'expired';
    public const SUSPENDED = 'suspended';

    /** Statuses that count against the plan's active-listing quota. */
    public const QUOTA_STATUSES = [self::PENDING, self::ACTIVE];

    /** Fields an owner may set. Everything else (status, flags, counters) is system-controlled. */
    public const OWNER_FIELDS = ['category_id', 'purpose', 'locality_id', 'title', 'description', 'address', 'lat', 'lng',
        'rent', 'deposit', 'advance_months', 'maintenance', 'available_from', 'furnishing', 'furnishing_items', 'furnishing_other', 'bedrooms', 'bathrooms', 'floor',
        'total_floors', 'area_sqft', 'parking', 'water_supply', 'power_backup', 'electricity_included',
        'gender_pref', 'tenant_pref', 'food_available', 'rules', 'contact_pref'];

    /** rent: monthly rent. sale: the "rent" column holds the total asking price (Property / Plot listings only). */
    public const PURPOSES = ['rent', 'sale'];

    public function forSale(): bool
    {
        return $this->purpose === 'sale';
    }

    /** Allowed "advance rent" choices, in months (0 = no advance). */
    public const ADVANCE_MONTHS = [0, 1, 2, 3, 6];

    /** Changing these on a live listing sends it back for review. */
    public const REVIEW_FIELDS = ['category_id', 'purpose', 'locality_id', 'title', 'description', 'address', 'rent', 'deposit', 'advance_months', 'rules'];

    protected $fillable = self::OWNER_FIELDS;

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return [
            'lat' => 'float', 'lng' => 'float',
            'rent' => 'integer', 'deposit' => 'integer', 'advance_months' => 'integer', 'maintenance' => 'integer',
            'available_from' => 'date',
            'furnishing_items' => 'array',
            'power_backup' => 'boolean', 'electricity_included' => 'boolean', 'food_available' => 'boolean',
            'is_premium' => 'boolean', 'is_featured' => 'boolean',
            'featured_until' => 'datetime', 'published_at' => 'datetime', 'expires_at' => 'datetime', 'draft_reminded_at' => 'datetime',
            'approved_at' => 'datetime', 'submitted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A listing added by someone whose profile is hidden (or account suspended) starts hidden too.
        static::creating(function (Property $p) {
            if ($p->user_id && ($owner = User::withTrashed()->find($p->user_id))) {
                $p->owner_hidden = $owner->hidesListings();
            }
        });
        static::saving(function (Property $p) {
            $p->sort_rank = $p->computeSortRank();
            if ($p->isDirty('title') || ! $p->slug) {
                $p->slug = Str::limit(Str::slug($p->title ?: 'property'), 170, '');
            }
        });

        // Went live (new, approved, or turned back on): check renters' "Notify me" alerts after the save commits.
        static::saved(function (Property $p) {
            if ($p->status === self::ACTIVE && ($p->wasRecentlyCreated || $p->wasChanged('status'))) {
                \App\Jobs\NotifySearchAlerts::dispatch($p->id)->afterCommit();
            }
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PropertyCategory::class, 'category_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function locality(): BelongsTo
    {
        return $this->belongsTo(Locality::class);
    }

    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class, 'property_amenity');
    }

    public function media(): HasMany
    {
        return $this->hasMany(PropertyMedia::class)->orderBy('sort')->orderBy('id');
    }

    public function images(): HasMany
    {
        return $this->media()->where('type', 'image');
    }

    public function pgRooms(): HasMany
    {
        return $this->hasMany(PgRoom::class)->orderBy('rent_per_bed');
    }

    public function hasRooms(): bool
    {
        return (bool) ($this->category->field_schema['has_rooms'] ?? false);
    }

    public function thumbnail(): HasOne
    {
        return $this->hasOne(PropertyMedia::class)->where('type', 'image')->where('status', 'ready')
            ->orderByDesc('is_thumbnail')->orderBy('sort')->orderBy('id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('properties.status', self::ACTIVE)
            // Listings of suspended accounts or accounts pending deletion are hidden (synced by User::booted).
            ->where('properties.owner_hidden', false)
            ->where(fn ($w) => $w->whereNull('properties.expires_at')->orWhere('properties.expires_at', '>', now()));
    }

    /** 2 = featured (until featured_until), 1 = premium, 0 = other. Used for index-ordered search. */
    public function computeSortRank(): int
    {
        return $this->isFeaturedNow() ? 2 : ($this->is_premium ? 1 : 0);
    }

    public function isFeaturedNow(): bool
    {
        return $this->is_featured && $this->featured_until?->isFuture();
    }

    /** SEO-friendly public path, e.g. /lakhimpur-kheri/property/2-bhk-in-kashi-nagar-01jf...  */
    public function publicPath(): string
    {
        return '/'.$this->city->slug.'/property/'.$this->slug.'-'.strtolower($this->public_id);
    }
}
