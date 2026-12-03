<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantProfile extends Model
{
    protected $fillable = ['user_id', 'gender', 'occupation', 'occupation_type', 'preferred_city_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function preferredCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'preferred_city_id');
    }
}
