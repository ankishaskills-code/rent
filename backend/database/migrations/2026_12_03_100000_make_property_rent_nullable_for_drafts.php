<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Drafts may be saved before the rent is entered; submit-time validation still requires it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', fn (Blueprint $t) => $t->unsignedBigInteger('rent')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('properties', fn (Blueprint $t) => $t->unsignedBigInteger('rent')->nullable(false)->change());
    }
};
