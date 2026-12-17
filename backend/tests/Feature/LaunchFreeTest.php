<?php

namespace Tests\Feature;

use App\Models\ContactUnlock;
use App\Models\Property;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** At launch paid plans are off: everything is free, and nothing can be bought. */
class LaunchFreeTest extends TestCase
{
    public function test_contacts_are_free_without_a_count_and_free_unlocks_stay_for_later(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::factory()->withRole('owner')->create();
        $tenant = User::factory()->withRole('tenant')->create(['name' => 'Neha Singh']);
        $tenant->tenantProfile()->updateOrCreate([], ['gender' => 'female', 'occupation_type' => 'working']);
        $listings = Property::factory()->active()->count(5)->create(['user_id' => $owner->id, 'contact_pref' => 'all']);

        $this->actingAs($tenant)->getJson('/api/v1/me/contact-access')->assertOk()->assertJsonPath('data.all_free', true);
        foreach ($listings as $p) { // more than the 3 free unlocks, no plan needed
            $this->actingAs($tenant)->postJson("/api/v1/properties/{$p->public_id}/contact")->assertOk()->assertJsonPath('data.used', 'launch')->assertJsonPath('data.unlocked', true);
        }
        $this->assertSame(5, ContactUnlock::where('source', 'launch')->count());

        // Nothing to buy.
        $this->actingAs($tenant)->postJson('/api/v1/billing/checkout', ['plan_code' => 'tenant_basic'])->assertForbidden();
        $this->actingAs($tenant)->postJson('/api/v1/billing/quote', ['plan_code' => 'tenant_basic'])->assertForbidden();

        // When paid plans are switched on later, launch unlocks don't use up the 3 free ones.
        Setting::updateOrCreate(['key' => 'paid_plans_enabled'], ['group' => 'billing', 'value' => true, 'is_public' => true]);
        $this->actingAs($tenant)->getJson('/api/v1/me/contact-access')
            ->assertJsonPath('data.all_free', false)->assertJsonPath('data.free_left', 3);
    }

    public function test_owners_get_the_best_listing_limits_and_the_faq_says_free(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        Property::factory()->active()->count(4)->create(['user_id' => $owner->id]); // more than the paid-mode free 3
        $this->actingAs($owner)->getJson('/api/v1/owner/properties')->assertOk()->assertJsonPath('meta.active_listings_limit', 25);
        $p = \App\Models\Property::where('user_id', $owner->id)->first();
        $this->actingAs($owner)->getJson("/api/v1/owner/properties/{$p->public_id}/analytics")->assertOk()
            ->assertJsonPath('data.advanced_analytics', true)->assertJsonPath('data.upgrade_hint', null);

        $faq = collect($this->getJson('/api/v1/faq')->json('data'));
        $charges = $faq->firstWhere('key', 'premium');
        $this->assertSame('शुल्क', $charges['title_hi']);
        $this->assertStringContainsString('completely free', $charges['items'][0]['a']);
        $this->assertStringNotContainsString('₹', json_encode($faq->all(), JSON_UNESCAPED_UNICODE));
        $this->getJson('/api/v1/config')->assertJsonPath('data.settings.paid_plans_enabled', false);
    }
}
