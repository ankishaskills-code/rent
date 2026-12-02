<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roommate_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('display_name', 60);
            $table->string('photo_path')->nullable();
            $table->unsignedTinyInteger('age');
            $table->string('gender', 8); // male|female|other
            $table->string('looking_for_gender', 8)->default('any'); // male|female|any
            $table->string('occupation', 100)->nullable();
            $table->string('occupation_type', 20); // student|working|other
            $table->foreignId('city_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('budget_min'); // paise
            $table->unsignedBigInteger('budget_max');
            $table->date('move_in_date');
            $table->string('sharing_pref', 12)->default('any'); // private|shared|any
            $table->boolean('has_room')->default(false); // already has a place, looking for flatmate
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->text('intro')->nullable();
            $table->boolean('is_visible')->default(true);
            $table->string('status', 16)->default('active'); // active|hidden|suspended
            $table->timestamps();
            $table->softDeletes();
            $table->index(['city_id', 'is_visible', 'status', 'gender']);
            $table->index(['city_id', 'budget_min', 'budget_max']);
        });

        // Lifestyle preferences, 1:1 with profile (kept separate so new criteria don't touch the profile table)
        Schema::create('roommate_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('roommate_profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('food', 10)->default('any'); // veg|nonveg|eggetarian|any
            $table->string('smoking', 10)->default('no'); // no|yes|outside
            $table->string('drinking', 12)->default('no'); // no|socially|yes
            $table->string('sleep_schedule', 12)->default('flexible'); // early|late|flexible
            $table->unsignedTinyInteger('cleanliness')->default(3); // 1-5
            $table->string('guests', 12)->default('sometimes'); // rarely|sometimes|often
            $table->boolean('pets_ok')->default(false);
            $table->json('languages')->nullable();
            $table->timestamps();
        });

        Schema::create('roommate_preferred_localities', function (Blueprint $table) {
            $table->foreignId('roommate_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('locality_id')->constrained()->cascadeOnDelete();
            $table->primary(['roommate_profile_id', 'locality_id']);
            $table->index('locality_id');
        });

        Schema::create('roommate_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('receiver_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 12)->default('pending'); // pending|accepted|rejected|cancelled
            $table->string('message', 500)->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->unique(['requester_id', 'receiver_id']);
            $table->index(['receiver_id', 'status']);
        });

        Schema::create('blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['blocker_id', 'blocked_id']);
            $table->index('blocked_id');
        });

        Schema::create('favourites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'property_id']);
            $table->index('property_id');
        });

        Schema::create('recently_viewed', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->timestamp('viewed_at');
            $table->unique(['user_id', 'property_id']);
            $table->index(['user_id', 'viewed_at']);
        });

        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->text('message');
            $table->string('status', 12)->default('new'); // new|responded|closed|spam
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['owner_id', 'status', 'created_at']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['property_id', 'tenant_id']);
        });

        Schema::create('visit_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('preferred_at');
            $table->dateTime('confirmed_at')->nullable();
            $table->string('status', 12)->default('requested'); // requested|confirmed|rescheduled|cancelled|completed
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index(['owner_id', 'status', 'preferred_at']);
            $table->index(['tenant_id', 'preferred_at']);
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->string('context_type', 20); // enquiry|roommate
            $table->unsignedBigInteger('context_id');
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->unique(['context_type', 'context_id']);
        });

        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_message_id')->nullable();
            $table->timestamp('muted_at')->nullable();
            $table->timestamps();
            $table->unique(['conversation_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['messages', 'conversation_participants', 'conversations', 'visit_requests', 'enquiries',
            'recently_viewed', 'favourites', 'blocks', 'roommate_connections', 'roommate_preferred_localities',
            'roommate_preferences', 'roommate_profiles'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
