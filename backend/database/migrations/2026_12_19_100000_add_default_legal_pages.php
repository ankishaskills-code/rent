<?php

use Illuminate\Database\Migrations\Migration;

/** Adds About, Terms, Privacy, Refund and Safety pages if they are missing (never overwrites admin edits). */
return new class extends Migration
{
    public function up(): void
    {
        // The pages are now added (in English and Hindi) by 2026_12_20_100000_add_hindi_to_pages,
        // which needs the Hindi columns; nothing to do here.
    }

    public function down(): void
    {
        // Pages may have been edited in the admin panel since; keep them.
    }
};
