<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What people search for, for the admin analytics page. No name, phone or IP: only a hash of the
 * browser/app's random id (to count each search once per visitor per day) and the filters used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_logs', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->string('source', 10); // web | app
            $t->char('visitor', 32);
            $t->char('signature', 32); // hash of the filters
            $t->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('locality_id')->nullable()->constrained()->nullOnDelete();
            $t->string('category', 60)->nullable();
            $t->string('purpose', 10)->nullable();
            $t->unsignedInteger('max_rent')->nullable(); // rupees
            $t->string('q', 60)->nullable();
            $t->unsignedInteger('results');
            $t->timestamp('created_at')->nullable();
            $t->unique(['day', 'visitor', 'signature']);
            $t->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_logs');
    }
};
