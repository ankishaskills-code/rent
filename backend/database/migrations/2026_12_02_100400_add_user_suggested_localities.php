<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets owners add a locality that isn't in the list yet. Such localities start inactive
 * (usable on the owner's own listing, hidden from public lists) until an admin approves them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('localities', function (Blueprint $table) {
            $table->string('source', 10)->default('admin')->after('is_popular'); // seed|admin|user
            $table->foreignId('created_by')->nullable()->after('source')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('created_by');
            $table->index(['created_by', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('localities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['source', 'approved_at']);
        });
    }
};
