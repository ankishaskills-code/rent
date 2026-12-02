<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Denormalised bed availability (kept in sync from pg_rooms) so search can filter without joins. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->unsignedSmallInteger('beds_total')->nullable()->after('area_sqft');
            $table->unsignedSmallInteger('beds_available')->nullable()->after('beds_total');
            $table->index(['city_id', 'status', 'beds_available']);
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex(['city_id', 'status', 'beds_available']);
            $table->dropColumn(['beds_total', 'beds_available']);
        });
    }
};
