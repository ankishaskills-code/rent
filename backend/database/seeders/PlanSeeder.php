<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/** Suggested launch prices (GST-exclusive, in paise). Editable later from the admin panel. */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['code' => 'free', 'name' => 'Free', 'scope' => 'account', 'price' => 0, 'duration_days' => 30,
                'max_active_listings' => 1, 'max_photos' => 5, 'sort' => 0,
                'features' => ['1 active listing', 'Up to 5 photos', 'Standard visibility', 'Receive enquiries']],
            ['code' => 'premium_listing', 'name' => 'Premium Listing', 'scope' => 'listing', 'price' => 19900, 'duration_days' => 30,
                'max_photos' => 15, 'allow_video' => true, 'is_premium_badge' => true, 'priority_weight' => 10, 'has_analytics' => true, 'sort' => 1,
                'features' => ['Up to 15 photos', 'Video upload', 'Priority visibility', 'Premium badge', 'Listing analytics']],
            ['code' => 'featured_listing', 'name' => 'Featured Listing', 'scope' => 'listing', 'price' => 39900, 'duration_days' => 30,
                'max_photos' => 15, 'allow_video' => true, 'is_premium_badge' => true, 'is_featured' => true, 'priority_weight' => 20, 'has_analytics' => true, 'sort' => 2,
                'features' => ['Homepage featured placement', 'Locality highlight', 'Featured badge', 'Top of search results', 'Everything in Premium']],
            ['code' => 'business', 'name' => 'PG / Property Business', 'scope' => 'account', 'price' => 79900, 'duration_days' => 30,
                'max_active_listings' => 25, 'max_photos' => 15, 'allow_video' => true, 'priority_weight' => 5,
                'has_analytics' => true, 'has_lead_management' => true, 'sort' => 3,
                'features' => ['Up to 25 active listings', 'Lead management', 'Analytics', 'Priority support']],
        ];

        foreach ($plans as $p) {
            SubscriptionPlan::updateOrCreate(['code' => $p['code']], $p + ['is_active' => true]);
        }
    }
}
