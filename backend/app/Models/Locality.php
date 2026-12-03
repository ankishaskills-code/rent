<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Locality extends Model
{
    protected $fillable = ['city_id', 'name', 'name_hi', 'slug', 'pincode', 'lat', 'lng', 'is_active', 'is_popular', 'source', 'created_by', 'approved_at'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_popular' => 'boolean', 'lat' => 'float', 'lng' => 'float', 'approved_at' => 'datetime'];
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }
}
