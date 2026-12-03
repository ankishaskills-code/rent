<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Report extends Model
{
    public const REASONS = ['fake', 'duplicate', 'wrong_info', 'already_rented', 'spam', 'abuse', 'fraud', 'inappropriate', 'other'];

    protected $fillable = ['reporter_id', 'reportable_type', 'reportable_id', 'reason', 'details'];

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
