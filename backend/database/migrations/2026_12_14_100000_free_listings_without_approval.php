<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Every owner's first 3 listings go live without admin approval (setting listings_without_approval),
 * and the Free plan allows 3 live listings instead of 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('settings')->where('key', 'listings_without_approval')->exists()) {
            DB::table('settings')->insert([
                'key' => 'listings_without_approval', 'group' => 'listings', 'value' => json_encode(3), 'is_public' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        // Only change the Free plan if it still has the original limit (don't undo an admin's own change).
        DB::table('subscription_plans')->where('code', 'free')->where('max_active_listings', 1)->update([
            'max_active_listings' => 3,
            'features' => json_encode(['3 active listings', 'Up to 5 photos', 'Standard visibility', 'Receive enquiries']),
            'updated_at' => now(),
        ]);
        Cache::forget('settings.all');
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'listings_without_approval')->delete();
        DB::table('subscription_plans')->where('code', 'free')->where('max_active_listings', 3)->update([
            'max_active_listings' => 1,
            'features' => json_encode(['1 active listing', 'Up to 5 photos', 'Standard visibility', 'Receive enquiries']),
        ]);
        Cache::forget('settings.all');
    }
};
