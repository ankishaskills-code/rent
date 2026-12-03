<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Search performance: denormalise the two things every public query filters/sorts on, so MySQL can walk an index
 * and stop after one page instead of joining users and filesorting every live listing.
 *  - owner_hidden: owner suspended / pending deletion / deleted (kept in sync by the User model)
 *  - sort_rank:    2 featured (until featured_until), 1 premium, 0 other (kept in sync by Property + billing housekeeping)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->boolean('owner_hidden')->default(false)->after('status');
            $table->unsignedTinyInteger('sort_rank')->default(0)->after('owner_hidden');
            // expires_at + deleted_at trail the sort columns so result counts are index-only (no row lookups).
            $table->index(['city_id', 'status', 'owner_hidden', 'sort_rank', 'published_at', 'id', 'expires_at', 'deleted_at'], 'properties_public_rank_idx');
            $table->index(['city_id', 'status', 'owner_hidden', 'rent', 'id', 'expires_at', 'deleted_at'], 'properties_public_rent_idx');
            $table->index(['city_id', 'status', 'owner_hidden', 'updated_at'], 'properties_public_updated_idx');
        });
        Schema::table('property_media', function (Blueprint $table) {
            $table->index(['property_id', 'type', 'status'], 'property_media_lookup_idx');
        });

        DB::statement("UPDATE properties p LEFT JOIN users u ON u.id = p.user_id
            SET p.owner_hidden = (u.id IS NULL OR u.status <> 'active' OR u.deleted_at IS NOT NULL)");
        DB::statement('UPDATE properties SET sort_rank = CASE WHEN is_featured = 1 AND featured_until > NOW() THEN 2 WHEN is_premium = 1 THEN 1 ELSE 0 END');
    }

    public function down(): void
    {
        Schema::table('property_media', fn (Blueprint $t) => $t->dropIndex('property_media_lookup_idx'));
        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex('properties_public_rank_idx');
            $table->dropIndex('properties_public_rent_idx');
            $table->dropIndex('properties_public_updated_idx');
            $table->dropColumn(['owner_hidden', 'sort_rank']);
        });
    }
};
