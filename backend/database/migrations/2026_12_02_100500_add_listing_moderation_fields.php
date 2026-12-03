<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->foreignId('duplicate_of_id')->nullable()->after('dedupe_hash')->constrained('properties')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->after('status');
        });

        Schema::table('property_media', function (Blueprint $table) {
            $table->string('status', 12)->default('processing')->after('type'); // processing|ready|failed
            $table->string('mime', 40)->nullable()->after('path');
            $table->unsignedSmallInteger('width')->nullable()->after('mime');
            $table->unsignedSmallInteger('height')->nullable()->after('width');
            $table->foreignId('duplicate_of_media_id')->nullable()->after('phash')->constrained('property_media')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('property_media', function (Blueprint $table) {
            $table->dropConstrainedForeignId('duplicate_of_media_id');
            $table->dropColumn(['status', 'mime', 'width', 'height']);
        });
        Schema::table('properties', function (Blueprint $table) {
            $table->dropConstrainedForeignId('duplicate_of_id');
            $table->dropColumn('submitted_at');
        });
    }
};
