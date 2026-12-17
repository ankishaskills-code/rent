<?php

use Database\Seeders\CategorySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Listings can be for rent (default) or for sale (property dealers' plots, shops, land, buildings).
 * For a sale listing the "rent" column holds the total asking price. Also adds the Property / Plot
 * categories and switches co-living off (the deploy script runs migrations, not seeders).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $t) {
            $t->string('purpose', 8)->default('rent')->after('category_id');
            $t->index(['city_id', 'status', 'purpose']);
        });
        (new CategorySeeder)->run();
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $t) {
            $t->dropIndex(['city_id', 'status', 'purpose']);
            $t->dropColumn('purpose');
        });
    }
};
