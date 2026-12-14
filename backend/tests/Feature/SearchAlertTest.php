<?php

namespace Tests\Feature;

use App\Models\Locality;
use App\Models\Property;
use App\Models\SearchAlert;
use App\Models\User;
use Tests\TestCase;

class SearchAlertTest extends TestCase
{
    private function alertsFor(User $u): array
    {
        return $u->notifications()->get()->filter(fn ($n) => $n->data['event'] === 'listing_alert')->values()->all();
    }

    public function test_renter_saves_an_alert_with_a_readable_name(): void
    {
        $u = User::factory()->withRole('tenant')->create();
        $loc = Locality::where('is_active', true)->first();

        $this->postJson('/api/v1/me/alerts', ['max_rent' => 9000])->assertUnauthorized();
        $r = $this->actingAs($u)->postJson('/api/v1/me/alerts', ['locality' => [$loc->slug], 'bhk' => [2], 'max_rent' => '9000', 'sort' => 'latest'])->assertCreated();
        $this->assertSame("2 BHK · {$loc->name} · up to ₹9,000", $r->json('data.label'));
        $this->assertSame(['bhk' => [2], 'locality' => [$loc->slug], 'max_rent' => 9000], $r->json('data.filters'));

        // Same search again doesn't make a second alert.
        $this->actingAs($u)->postJson('/api/v1/me/alerts', ['max_rent' => 9000, 'bhk' => ['2'], 'locality' => [$loc->slug]])->assertOk();
        $this->assertSame(1, SearchAlert::count());
        $this->actingAs($u)->getJson('/api/v1/me/alerts')->assertJsonCount(1, 'data');
    }

    public function test_alert_limit_and_only_owner_can_change_it(): void
    {
        $u = User::factory()->create();
        foreach ([5000, 6000, 7000, 8000, 9000] as $max) {
            $this->actingAs($u)->postJson('/api/v1/me/alerts', ['max_rent' => $max])->assertCreated();
        }
        $this->actingAs($u)->postJson('/api/v1/me/alerts', ['max_rent' => 10000])->assertUnprocessable();

        $id = SearchAlert::first()->id;
        $other = User::factory()->create();
        $this->actingAs($other)->patchJson("/api/v1/me/alerts/{$id}", ['is_active' => false])->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/v1/me/alerts/{$id}")->assertNotFound();
        $this->actingAs($u)->patchJson("/api/v1/me/alerts/{$id}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->actingAs($u)->deleteJson("/api/v1/me/alerts/{$id}")->assertOk();
        $this->assertSame(4, SearchAlert::count());
    }

    public function test_matching_listing_going_live_notifies_once(): void
    {
        $renter = User::factory()->withRole('tenant')->create();
        $picky = User::factory()->withRole('tenant')->create();
        $paused = User::factory()->withRole('tenant')->create();
        $p = Property::factory()->create(); // draft: 2 BHK, ₹8,000
        $loc = $p->locality;

        $this->actingAs($renter)->postJson('/api/v1/me/alerts', ['locality' => [$loc->slug], 'max_rent' => 9000])->assertCreated();
        $this->actingAs($renter)->postJson('/api/v1/me/alerts', ['bhk' => [2]])->assertCreated(); // also matches
        $this->actingAs($picky)->postJson('/api/v1/me/alerts', ['max_rent' => 5000])->assertCreated();   // too cheap
        $this->actingAs($paused)->postJson('/api/v1/me/alerts', ['bhk' => [2]])->assertCreated();
        SearchAlert::where('user_id', $paused->id)->update(['is_active' => false]);
        $this->actingAs($p->owner)->postJson('/api/v1/me/alerts', ['bhk' => [2]])->assertCreated();     // own listing

        $p->forceFill(['status' => Property::ACTIVE, 'published_at' => now(), 'expires_at' => now()->addDays(60)])->save();

        $got = $this->alertsFor($renter);
        $this->assertCount(1, $got, 'one notification even though two alerts match');
        $this->assertSame(strtolower($p->public_id), $got[0]->data['property_id']);
        $this->assertStringContainsString($loc->name, $got[0]->data['body']);
        $this->assertSame(1, substr_count($got[0]->data['body'], $loc->name), 'area name not repeated');
        $this->assertCount(0, $this->alertsFor($picky));
        $this->assertCount(0, $this->alertsFor($paused));
        $this->assertCount(0, $this->alertsFor($p->owner));

        // Paused and turned back on: no second notification for the same listing.
        $p->forceFill(['status' => Property::PAUSED])->save();
        $p->forceFill(['status' => Property::ACTIVE])->save();
        $this->assertCount(1, $this->alertsFor($renter->fresh()));
        $this->assertSame(1, (int) SearchAlert::where('user_id', $renter->id)->sum('sent_count'));
    }

    public function test_listing_waiting_for_approval_does_not_notify_until_approved(): void
    {
        $renter = User::factory()->create();
        $this->actingAs($renter)->postJson('/api/v1/me/alerts', ['bhk' => [2]])->assertCreated();
        $p = Property::factory()->create(['status' => Property::PENDING]);
        $this->assertCount(0, $this->alertsFor($renter));

        $p->forceFill(['status' => Property::ACTIVE, 'published_at' => now(), 'expires_at' => now()->addDays(60)])->save();
        $this->assertCount(1, $this->alertsFor($renter->fresh()));
    }
}
