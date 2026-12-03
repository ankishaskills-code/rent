<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitRequest extends Model
{
    public const STATUSES = ['requested', 'confirmed', 'rescheduled', 'cancelled', 'completed'];

    protected $fillable = ['property_id', 'tenant_id', 'owner_id', 'preferred_at', 'confirmed_at', 'status', 'note'];

    protected function casts(): array
    {
        return ['preferred_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
