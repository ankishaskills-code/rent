<?php

namespace Tests\Feature;

use App\Models\Enquiry;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    private function search(array $extra): void
    {
        $this->postJson('/api/v1/track/search', $extra + ['source' => 'web', 'id' => str_repeat('a', 22), 'city' => 'lakhimpur-kheri'])->assertNoContent();
    }

    public function test_searches_are_logged_once_per_visitor_without_personal_data(): void
    {
        $loc = Property::factory()->active()->create()->locality;
        $this->search(['locality' => $loc->slug, 'category' => 'room', 'max_rent' => 3000, 'results' => 0]);
        $this->search(['locality' => $loc->slug, 'category' => 'room', 'max_rent' => 3000, 'results' => 0]); // repeat, same day
        $this->search(['q' => '  Near   BUS Stand ', 'results' => 4]);
        $this->search(['category' => 'home,flat,room', 'results' => 1]);
        $this->postJson('/api/v1/track/search', ['source' => 'web', 'id' => str_repeat('b', 22), 'results' => 2, 'locality' => $loc->slug, 'city' => 'lakhimpur-kheri'])->assertNoContent();

        $this->assertSame(4, DB::table('search_logs')->count());
        $this->assertSame('near bus stand', DB::table('search_logs')->whereNotNull('q')->value('q'));
        $this->assertSame(0, DB::table('search_logs')->where('visitor', str_repeat('a', 22))->count(), 'visitor ids are hashed');
        $this->assertSame($loc->id, DB::table('search_logs')->where('category', 'room')->value('locality_id'));

        $this->postJson('/api/v1/track/search', ['source' => 'tv', 'id' => str_repeat('a', 22), 'results' => 1])->assertJsonValidationErrors('source');
        $this->postJson('/api/v1/track/search', ['source' => 'web', 'id' => 'short', 'results' => 1])->assertJsonValidationErrors('id');
        $this->postJson('/api/v1/track/search', ['source' => 'web', 'id' => str_repeat('a', 22)])->assertJsonValidationErrors('results');
    }

    public function test_admin_analytics_shows_funnel_replies_and_demand_but_no_message_text(): void
    {
        $owner = User::factory()->withRole('owner')->create(['name' => 'Slow Owner']);
        $tenant = User::factory()->withRole('tenant')->create();
        $p = Property::factory()->active()->create(['user_id' => $owner->id]);
        $q = Property::factory()->active()->create();

        $this->postJson('/api/v1/track', ['channel' => 'web', 'id' => str_repeat('v', 22)])->assertNoContent();
        $this->search(['locality' => $p->locality->slug, 'results' => 0]);
        DB::table('property_daily_stats')->insert([
            ['property_id' => $p->id, 'date' => today()->toDateString(), 'views' => 12, 'saves' => 1, 'enquiries' => 0, 'visit_requests' => 0, 'contact_reveals' => 0],
            ['property_id' => $q->id, 'date' => today()->toDateString(), 'views' => 3, 'saves' => 0, 'enquiries' => 1, 'visit_requests' => 0, 'contact_reveals' => 0],
        ]);

        // One enquiry answered in chat, one left unanswered for two days.
        $this->actingAs($tenant)->postJson("/api/v1/properties/{$q->public_id}/enquiries", ['message' => 'Secret question about the room'])->assertCreated();
        $conv = DB::table('conversations')->value('id');
        $this->actingAs($q->owner)->postJson("/api/v1/conversations/{$conv}/messages", ['body' => 'Private reply text'])->assertCreated();
        $old = Enquiry::create(['property_id' => $p->id, 'tenant_id' => $tenant->id, 'owner_id' => $owner->id, 'message' => 'Hidden text']);
        $old->forceFill(['created_at' => now()->subDays(2)])->save();

        app('auth')->forgetGuards();
        $this->actingAs($tenant)->getJson('/api/v1/admin/analytics')->assertForbidden();
        app('auth')->forgetGuards();
        Cache::flush();
        $res = $this->actingAs(User::factory()->withRole('admin')->create())->getJson('/api/v1/admin/analytics?days=7')->assertOk();
        $d = $res->json('data');

        $this->assertCount(7, $d['daily']);
        $this->assertSame(1, $d['funnel']['visitors']);
        $this->assertSame(1, $d['funnel']['searchers']);
        $this->assertSame(15, $d['funnel']['listing_views']);
        $this->assertSame(2, $d['funnel']['enquiries']);
        $this->assertSame(1, $d['funnel']['owner_replied']);
        $this->assertSame(50, $d['replies']['rate']);
        $this->assertCount(1, $d['replies']['unanswered']);
        $this->assertSame('Slow Owner', $d['replies']['unanswered'][0]['owner']['name']);
        $this->assertGreaterThanOrEqual(47, $d['replies']['unanswered'][0]['hours']);
        $this->assertSame($p->public_id, $d['listings']['top'][0]['id']);
        $this->assertSame($p->public_id, $d['listings']['no_enquiries'][0]['id']);
        $this->assertSame(1, $d['searches']['zero_results']);
        $this->assertSame(1, $d['searches']['localities'][0]['zero']);
        $this->assertGreaterThanOrEqual(1, $d['searches']['localities'][0]['live_listings']);

        foreach (['Secret question', 'Private reply', 'Hidden text', $tenant->phone, $owner->phone] as $private) {
            $this->assertStringNotContainsString($private, $res->getContent());
        }
        $this->actingAs(User::factory()->withRole('admin')->create())->getJson('/api/v1/admin/analytics?days=5')->assertJsonValidationErrors('days');
    }
}
