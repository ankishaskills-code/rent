<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Notify me" alerts: a renter saves a search and gets a push when a matching listing goes live. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('city_id')->constrained()->cascadeOnDelete();
            $t->json('filters');
            $t->string('label', 160);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sent_count')->default(0);
            $t->timestamp('last_sent_at')->nullable();
            $t->timestamps();
            $t->index(['city_id', 'is_active']);
        });

        // One alert per renter per listing, even if several of their alerts match it.
        Schema::create('search_alert_sends', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('property_id')->constrained()->cascadeOnDelete();
            $t->foreignId('search_alert_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->unique(['user_id', 'property_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_alert_sends');
        Schema::dropIfExists('search_alerts');
    }
};
