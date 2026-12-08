<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    protected $fillable = ['code', 'name', 'scope', 'description', 'price', 'duration_days', 'max_active_listings',
        'max_photos', 'contact_credits', 'allow_video', 'is_premium_badge', 'is_featured', 'priority_weight', 'has_analytics',
        'has_lead_management', 'features', 'is_active', 'sort'];

    protected function casts(): array
    {
        return [
            'features' => 'array', 'allow_video' => 'boolean', 'is_premium_badge' => 'boolean',
            'is_featured' => 'boolean', 'has_analytics' => 'boolean', 'has_lead_management' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
