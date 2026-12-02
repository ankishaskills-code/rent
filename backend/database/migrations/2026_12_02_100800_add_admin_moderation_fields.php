<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->string('suspension_reason')->nullable()->after('rejection_reason');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('suspension_reason');
        });
        Schema::table('verifications', function (Blueprint $table) {
            $table->string('document_mime', 60)->nullable()->after('document_path');
            $table->unsignedInteger('document_size')->nullable()->after('document_mime');
        });
        Schema::table('roommate_profiles', function (Blueprint $table) {
            $table->string('moderation_reason')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('roommate_profiles', fn (Blueprint $t) => $t->dropColumn('moderation_reason'));
        Schema::table('verifications', fn (Blueprint $t) => $t->dropColumn(['document_mime', 'document_size']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('suspended_at'));
        Schema::table('properties', fn (Blueprint $t) => $t->dropColumn('suspension_reason'));
    }
};
