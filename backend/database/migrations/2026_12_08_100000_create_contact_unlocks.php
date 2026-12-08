<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant contact access: a tenant sees an owner's phone, WhatsApp and exact address only after unlocking that
 * listing — with one of the free unlocks given after full registration, or a credit from a paid tenant plan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->unsignedSmallInteger('contact_credits')->nullable()->after('max_photos'); // tenant plans only
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedSmallInteger('credits_total')->nullable()->after('ends_at');
            $table->unsignedSmallInteger('credits_used')->default(0)->after('credits_total');
        });
        Schema::create('contact_unlocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('source', 10); // free|plan
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'property_id']);
            $table->index(['user_id', 'source']);
            $table->index(['property_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_unlocks');
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropColumn(['credits_total', 'credits_used']));
        Schema::table('subscription_plans', fn (Blueprint $t) => $t->dropColumn('contact_credits'));
    }
};
