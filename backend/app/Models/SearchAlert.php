<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A renter's saved search. When a matching listing goes live, they get one notification for it. */
class SearchAlert extends Model
{
    public const MAX_PER_USER = 5;

    /** Search filters an alert may keep (same meaning as GET /properties). */
    public const FILTER_KEYS = ['locality', 'category', 'min_rent', 'max_rent', 'max_deposit', 'furnishing', 'bhk',
        'gender', 'tenant', 'food', 'beds_available', 'amenities', 'verified', 'q'];

    protected $fillable = ['user_id', 'city_id', 'filters', 'label', 'is_active', 'sent_count', 'last_sent_at'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'is_active' => 'boolean', 'last_sent_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** Short readable name, e.g. "1 BHK · Kashi Nagar · up to ₹6,000". */
    public static function describe(array $f, City $city): string
    {
        $parts = [];
        if (! empty($f['bhk'])) {
            $parts[] = implode('/', array_map(fn ($b) => (int) $b >= 4 ? '4+' : (string) $b, $f['bhk'])).' BHK';
        }
        if (! empty($f['category'])) {
            $parts[] = PropertyCategory::where('slug', $f['category'])->value('name') ?? $f['category'];
        }
        if (! empty($f['gender'])) {
            $parts[] = $f['gender'] === 'female' ? 'for girls' : 'for boys';
        }
        if (! empty($f['locality'])) {
            $names = Locality::where('city_id', $city->id)->whereIn('slug', $f['locality'])->pluck('name')->all();
            $parts[] = count($names) > 2 ? $names[0].' + '.(count($names) - 1).' more' : implode(', ', $names);
        } elseif (! empty($f['q'])) {
            $parts[] = '"'.mb_strimwidth($f['q'], 0, 30, '…').'"';
        }
        $money = fn ($r) => '₹'.number_format((int) $r);
        if (isset($f['min_rent'], $f['max_rent'])) {
            $parts[] = $money($f['min_rent']).'–'.$money($f['max_rent']);
        } elseif (isset($f['max_rent'])) {
            $parts[] = 'up to '.$money($f['max_rent']);
        } elseif (isset($f['min_rent'])) {
            $parts[] = 'from '.$money($f['min_rent']);
        }
        if (! empty($f['furnishing'])) {
            $parts[] = implode('/', array_map(fn ($x) => ['unfurnished' => 'unfurnished', 'semi' => 'semi-furnished', 'full' => 'furnished'][$x] ?? $x, $f['furnishing']));
        }
        if (! empty($f['tenant'])) {
            $parts[] = $f['tenant'] === 'family' ? 'family' : 'bachelors';
        }
        if (! empty($f['beds_available'])) {
            $parts[] = 'beds free';
        }

        return mb_strimwidth($parts ? implode(' · ', $parts) : 'Any new listing in '.$city->name, 0, 160, '…');
    }
}
