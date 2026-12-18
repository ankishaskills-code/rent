<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visitor and app-install counters for the admin dashboard. Only a hash of a random id is stored
 * (no name, phone or IP): one row per visitor per day per channel, and one row per app install.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitor_days', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->string('channel', 10); // web | app | download
            $t->char('visitor', 32);
            $t->unique(['day', 'channel', 'visitor']);
            $t->index(['channel', 'day']);
        });
        Schema::create('app_installs', function (Blueprint $t) {
            $t->id();
            $t->char('install', 32)->unique();
            $t->string('app_version', 20)->nullable();
            $t->timestamp('first_seen_at');
            $t->timestamp('last_seen_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_installs');
        Schema::dropIfExists('visitor_days');
    }
};
