<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tracks the "your listing is still a draft" reminders, so an owner gets at most a few of them. */
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $t) {
            $t->unsignedTinyInteger('draft_reminders')->default(0);
            $t->timestamp('draft_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $t) {
            $t->dropColumn(['draft_reminders', 'draft_reminded_at']);
        });
    }
};
