<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A person who signed up for a roommate and later said yes to also looking for a place as a tenant. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('also_tenant')->default(false)->after('signup_as');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('also_tenant'));
    }
};
