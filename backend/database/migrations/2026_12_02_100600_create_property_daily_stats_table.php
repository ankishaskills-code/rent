<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-listing daily counters for owner analytics (one row per listing per day). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('saves')->default(0);
            $table->unsignedInteger('enquiries')->default(0);
            $table->unsignedInteger('visit_requests')->default(0);
            $table->unsignedInteger('contact_reveals')->default(0);
            $table->unique(['property_id', 'date']);
            $table->index('date');
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->unsignedInteger('contact_reveals_count')->default(0)->after('enquiries_count');
        });
    }

    public function down(): void
    {
        Schema::table('properties', fn (Blueprint $t) => $t->dropColumn('contact_reveals_count'));
        Schema::dropIfExists('property_daily_stats');
    }
};
