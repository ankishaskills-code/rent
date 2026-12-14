<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What each listing photo shows (bedroom, kitchen…) and an optional short caption for "other". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_media', function (Blueprint $table) {
            $table->string('room_type', 20)->nullable()->after('sort');
            $table->string('caption', 30)->nullable()->after('room_type');
        });
    }

    public function down(): void
    {
        Schema::table('property_media', function (Blueprint $table) {
            $table->dropColumn(['room_type', 'caption']);
        });
    }
};
