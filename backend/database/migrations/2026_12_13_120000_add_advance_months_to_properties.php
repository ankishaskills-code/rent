<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            // Months of rent paid in advance at move-in (0 = none). Separate from the refundable security deposit.
            $table->unsignedTinyInteger('advance_months')->default(0)->after('deposit');
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn('advance_months');
        });
    }
};
