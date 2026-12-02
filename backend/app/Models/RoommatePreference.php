<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoommatePreference extends Model
{
    protected $fillable = ['food', 'smoking', 'drinking', 'sleep_schedule', 'cleanliness', 'guests', 'pets_ok', 'languages'];

    protected function casts(): array
    {
        return ['pets_ok' => 'boolean', 'languages' => 'array', 'cleanliness' => 'integer'];
    }
}
