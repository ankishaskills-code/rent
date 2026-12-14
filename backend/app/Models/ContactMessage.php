<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message sent from the "Contact us" form. */
class ContactMessage extends Model
{
    public const TOPICS = [
        'general' => 'General question',
        'listing' => 'Problem with a listing',
        'account' => 'Login or account',
        'payment' => 'Payment or plan',
        'fraud' => 'Report fraud or a fake listing',
        'feedback' => 'Idea or feedback',
    ];

    protected $fillable = ['user_id', 'name', 'phone', 'email', 'topic', 'message', 'status', 'reply_note', 'handled_by', 'handled_at'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
