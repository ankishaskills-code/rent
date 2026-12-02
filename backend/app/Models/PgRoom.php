<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PgRoom extends Model
{
    protected $fillable = ['label', 'sharing', 'total_rooms', 'total_beds', 'occupied_beds', 'rent_per_bed',
        'food_charges', 'ac', 'attached_bathroom', 'is_active'];

    protected function casts(): array
    {
        return ['ac' => 'boolean', 'attached_bathroom' => 'boolean', 'is_active' => 'boolean',
            'rent_per_bed' => 'integer', 'food_charges' => 'integer'];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function availableBeds(): int
    {
        return max(0, $this->total_beds - $this->occupied_beds);
    }
}
