<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What the person chose at sign-up when it is more than their role (e.g. "roommate" is a tenant account). */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('signup_as', 20)->nullable()->after('locale');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('signup_as'));
    }
};
