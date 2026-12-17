<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            // [group, key, value, public]
            ['general', 'site_name', config('rentmatch.brand'), true],
            ['general', 'support_email', null, true],
            ['general', 'support_phone', null, true],
            ['general', 'support_whatsapp', '919839099630', true],
            ['general', 'default_city', 'lakhimpur-kheri', true],
            ['listings', 'listing_validity_days', 60, false],
            ['listings', 'require_approval', true, false],
            ['listings', 'listings_without_approval', 3, false],
            ['listings', 'seo_min_listings_per_page', 3, false],
            ['billing', 'gst_percent', 18, true],
            ['billing', 'invoice_prefix', 'RM', false],
            ['billing', 'seller_gstin', null, false],
            ['billing', 'seller_legal_name', null, false],
            ['billing', 'seller_address', null, false],
            ['contacts', 'free_contact_unlocks', 3, true],
            ['billing', 'paid_plans_enabled', false, true], // off = everything free (launch)
            ['app', 'android_min_version', '1.0.0', true],
            ['app', 'android_latest_version', '1.0.0', true],
            ['app', 'maintenance_mode', false, true],
            ['safety', 'account_deletion_grace_days', 30, false],
        ];

        foreach ($settings as [$group, $key, $value, $public]) {
            Setting::firstOrCreate(['key' => $key], ['group' => $group, 'value' => $value, 'is_public' => $public]);
        }
    }
}
