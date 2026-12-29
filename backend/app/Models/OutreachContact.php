<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OutreachContact extends Model
{
    public const STATUSES = ['new', 'messaged', 'replied', 'interested', 'listed', 'not_interested', 'do_not_contact', 'invalid'];

    /** People who said no, asked not to be contacted, or are not on WhatsApp: never offered again. */
    public const CLOSED = ['not_interested', 'do_not_contact', 'invalid'];

    protected $fillable = ['phone', 'name', 'source', 'status', 'messaged_at', 'messaged_by', 'created_by'];

    protected function casts(): array
    {
        return ['messaged_at' => 'datetime'];
    }
}
