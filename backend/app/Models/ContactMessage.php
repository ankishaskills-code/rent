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
        'suggestion' => 'Suggestion box',
    ];

    /** Where a suggestion-box message was sent from. */
    public const SOURCES = [
        'web_home' => 'Website home', 'web_account' => 'Website account',
        'app_home' => 'App home', 'app_account' => 'App account',
    ];

    protected $fillable = ['user_id', 'name', 'phone', 'email', 'topic', 'message', 'rating', 'source', 'status', 'reply_note', 'handled_by', 'handled_at'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime', 'rating' => 'integer'];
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
