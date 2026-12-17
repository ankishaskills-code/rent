<?php

use Database\Seeders\PageSeeder;
use Illuminate\Database\Migrations\Migration;

/** Adds About, Terms, Privacy, Refund and Safety pages if they are missing (never overwrites admin edits). */
return new class extends Migration
{
    public function up(): void
    {
        (new PageSeeder)->run();
    }

    public function down(): void
    {
        // Pages may have been edited in the admin panel since; keep them.
    }
};
