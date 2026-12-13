<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            // Free text for items not in the checklist, e.g. "Shoe rack, mirror, iron"
            $table->string('furnishing_other', 200)->nullable()->after('furnishing_items');
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn('furnishing_other');
        });
    }
};
