<?php

namespace Tests\Feature;

use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class FaqTest extends TestCase
{
    protected bool $paidPlans = true; // prices are quoted only once paid plans are on

    public function test_faq_in_both_languages_with_live_prices(): void
    {
        $r = $this->getJson('/api/v1/faq')->assertOk();
        $sections = collect($r->json('data'));
        $this->assertSame(['general', 'renters', 'owners', 'roommates', 'premium', 'account'], $sections->pluck('key')->all());
        foreach ($sections->flatMap(fn ($s) => $s['items']) as $i) {
            foreach (['q', 'q_hi', 'a', 'a_hi'] as $k) {
                $this->assertNotEmpty($i[$k]);
            }
            $this->assertMatchesRegularExpression('/\p{Devanagari}/u', $i['a_hi']);
        }
        $premium = collect($sections->firstWhere('key', 'premium')['items']);
        $this->assertStringContainsString('₹49 for 5 contacts (7 days)', $premium->first()['a']);
        $this->assertStringContainsString('₹49 में 5 संपर्क (7 दिन)', $premium->first()['a_hi']);

        // An admin price change shows up straight away.
        $admin = User::factory()->withRole('super_admin')->create();
        $plan = SubscriptionPlan::where('code', 'tenant_basic')->first();
        $this->actingAs($admin)->patchJson("/api/v1/admin/plans/{$plan->id}", ['price' => 5900])->assertOk();
        app('auth')->forgetGuards();
        $this->assertStringContainsString('₹59 for 5 contacts', collect($this->getJson('/api/v1/faq')->json('data'))->firstWhere('key', 'premium')['items'][0]['a']);
        Cache::flush();
    }
}
