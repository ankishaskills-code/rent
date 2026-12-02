<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class RoommateProfile extends Model
{
    use SoftDeletes;

    protected $fillable = ['display_name', 'age', 'gender', 'looking_for_gender', 'occupation', 'occupation_type',
        'city_id', 'budget_min', 'budget_max', 'move_in_date', 'sharing_pref', 'has_room', 'property_id', 'intro', 'is_visible'];

    protected function casts(): array
    {
        return ['move_in_date' => 'date', 'has_room' => 'boolean', 'is_visible' => 'boolean',
            'budget_min' => 'integer', 'budget_max' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function preferences(): HasOne
    {
        return $this->hasOne(RoommatePreference::class);
    }

    public function localities(): BelongsToMany
    {
        return $this->belongsToMany(Locality::class, 'roommate_preferred_localities');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function scopeDiscoverable(Builder $q): Builder
    {
        return $q->where('is_visible', true)->where('status', 'active')
            ->whereHas('user', fn ($u) => $u->where('status', User::STATUS_ACTIVE));
    }

    /** Age shown to others as a band, never the exact age. */
    public function ageBand(): string
    {
        return match (true) {
            $this->age < 22 => '18–21',
            $this->age < 26 => '22–25',
            $this->age < 31 => '26–30',
            $this->age < 36 => '31–35',
            $this->age < 46 => '36–45',
            default => '46+',
        };
    }
}
