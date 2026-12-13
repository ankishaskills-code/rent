<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            // {"bed":2,"fan":3,"fridge":1} — keys from App\Support\FurnishingItems
            $table->json('furnishing_items')->nullable()->after('furnishing');
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn('furnishing_items');
        });
    }
};
