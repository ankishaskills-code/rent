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
                'max_active_listings' => 3, 'max_photos' => 5, 'sort' => 0,
                'features' => ['3 active listings', 'Up to 5 photos', 'Standard visibility', 'Receive enquiries']],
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
            // Tenant plans: unlock owners' phone, WhatsApp and exact address. One credit = one listing, kept for good.
            ['code' => 'tenant_basic', 'name' => 'Tenant Basic', 'scope' => 'tenant', 'price' => 4900, 'duration_days' => 7,
                'contact_credits' => 5, 'sort' => 10,
                'features' => ['Unlock 5 owner contacts', 'Phone, WhatsApp and exact address', 'Valid for 7 days']],
            ['code' => 'tenant_standard', 'name' => 'Tenant Standard', 'scope' => 'tenant', 'price' => 9900, 'duration_days' => 30,
                'contact_credits' => 15, 'sort' => 11,
                'features' => ['Unlock 15 owner contacts', 'Phone, WhatsApp and exact address', 'Valid for 30 days']],
            ['code' => 'tenant_plus', 'name' => 'Tenant Plus', 'scope' => 'tenant', 'price' => 19900, 'duration_days' => 60,
                'contact_credits' => 40, 'sort' => 12,
                'features' => ['Unlock 40 owner contacts', 'Phone, WhatsApp and exact address', 'Valid for 60 days']],
        ];

        foreach ($plans as $p) {
            SubscriptionPlan::updateOrCreate(['code' => $p['code']], $p + ['is_active' => true]);
        }
    }
}
