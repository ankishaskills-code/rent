<?php

namespace Tests\Feature;

use App\Models\Block;
use App\Models\Enquiry;
use App\Models\Property;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Api\V1\Engagement\ContactController;
use App\Http\Controllers\Api\V1\Engagement\EnquiryController;
use Tests\TestCase;

class EngagementTest extends TestCase
{
    private User $owner;
    private User $tenant;
    private Property $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withRole('owner')->create(['name' => 'Ramesh Gupta']);
        $this->tenant = User::factory()->withRole('tenant')->create(['name' => 'Priya Sharma']);
        $this->p = Property::factory()->active()->create(['user_id' => $this->owner->id, 'contact_pref' => 'all', 'address' => 'House 7, Kashi Nagar']);
    }

    private function url(string $suffix = ''): string
    {
        return "/api/v1/properties/{$this->p->public_id}{$suffix}";
    }

    // ---------- Favourites ----------

    public function test_save_unsave_and_list_favourites(): void
    {
        $this->actingAs($this->tenant)->putJson("/api/v1/favourites/{$this->p->public_id}")->assertCreated();
        $this->actingAs($this->tenant)->putJson("/api/v1/favourites/{$this->p->public_id}")->assertOk(); // idempotent
        $this->assertSame(1, $this->p->fresh()->saves_count);

        $this->actingAs($this->tenant)->getJson($this->url())->assertJsonPath('meta.is_saved', true);
        $this->actingAs($this->tenant)->getJson('/api/v1/favourites')->assertOk()
            ->assertJsonPath('data.0.available', true)->assertJsonPath('data.0.property.id', $this->p->public_id);

        // Rented listing stays in favourites but is marked unavailable (no card details leaked)
        $this->p->forceFill(['status' => 'rented'])->save();
        $this->actingAs($this->tenant)->getJson('/api/v1/favourites')->assertJsonPath('data.0.available', false)
            ->assertJsonPath('data.0.property.status', 'rented');

        $this->actingAs($this->tenant)->deleteJson("/api/v1/favourites/{$this->p->public_id}")->assertOk();
        $this->assertSame(0, $this->p->fresh()->saves_count);
    }

    public function test_cannot_save_draft_listing(): void
    {
        $draft = Property::factory()->create();
        $this->actingAs($this->tenant)->putJson("/api/v1/favourites/{$draft->public_id}")->assertNotFound();
    }

    public function test_recently_viewed(): void
    {
        $this->actingAs($this->tenant)->getJson($this->url())->assertOk();
        $this->actingAs($this->tenant)->getJson('/api/v1/recently-viewed')->assertOk()->assertJsonPath('data.0.id', $this->p->public_id);
    }

    // ---------- Enquiries & chat ----------

    public function test_enquiry_opens_chat_owner_replies_and_status_updates(): void
    {
        $res = $this->actingAs($this->tenant)->postJson($this->url('/enquiries'), ['message' => 'Is this available from next month?'])
            ->assertCreated()->assertJsonPath('data.status', 'new')->assertJsonPath('data.with.display_name', 'Ramesh G.');
        $convId = $res->json('data.conversation_id');

        $this->assertSame(1, $this->p->fresh()->enquiries_count);
        $this->assertSame(1, $this->owner->unreadNotifications()->count());
        $this->assertSame('new_enquiry', $this->owner->notifications()->first()->data['event']);

        // Owner sees it, with unread message
        $this->actingAs($this->owner)->getJson('/api/v1/owner/enquiries?status=new')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.with.display_name', 'Priya S.');
        $this->actingAs($this->owner)->getJson('/api/v1/conversations')->assertJsonPath('data.0.unread', 1)
            ->assertJsonPath('meta.unread_total', 1);

        // Reading marks read; replying marks enquiry responded and notifies tenant
        $this->actingAs($this->owner)->getJson("/api/v1/conversations/{$convId}/messages")->assertJsonCount(1, 'data');
        $this->actingAs($this->owner)->getJson('/api/v1/conversations')->assertJsonPath('data.0.unread', 0);
        $this->actingAs($this->owner)->postJson("/api/v1/conversations/{$convId}/messages", ['body' => 'Yes, available from the 1st.'])->assertCreated();
        $this->assertSame('responded', Enquiry::first()->status);
        $this->assertSame(1, $this->tenant->unreadNotifications()->count());

        $msgs = $this->actingAs($this->tenant)->getJson("/api/v1/conversations/{$convId}/messages")->json('data');
        $this->assertSame([true, false], array_column($msgs, 'mine'));
        $this->assertTrue($msgs[0]['seen']); // owner read the tenant's message

        // Second enquiry on same listing continues the same thread
        $this->actingAs($this->tenant)->postJson($this->url('/enquiries'), ['message' => 'Can I visit on Sunday?'])
            ->assertOk()->assertJsonPath('created', false)->assertJsonPath('data.conversation_id', $convId);
        $this->assertSame(1, Enquiry::count());

        // Closed enquiry blocks further messages
        $this->actingAs($this->owner)->patchJson('/api/v1/owner/enquiries/'.Enquiry::first()->id, ['status' => 'closed'])->assertOk();
        $this->actingAs($this->tenant)->postJson("/api/v1/conversations/{$convId}/messages", ['body' => 'Hello?'])->assertStatus(409);
    }

    public function test_enquiry_payloads_never_expose_phone_numbers(): void
    {
        $res = $this->actingAs($this->tenant)->postJson($this->url('/enquiries'), ['message' => 'Is parking available here?']);
        $convId = $res->json('data.conversation_id');
        foreach ([$res->getContent(),
            $this->actingAs($this->owner)->getJson('/api/v1/owner/enquiries')->getContent(),
            $this->actingAs($this->owner)->getJson('/api/v1/conversations')->getContent(),
            $this->actingAs($this->owner)->getJson("/api/v1/conversations/{$convId}/messages")->getContent()] as $json) {
            $this->assertStringNotContainsString($this->tenant->phone, $json);
            $this->assertStringNotContainsString($this->owner->phone, $json);
        }
    }

    public function test_enquiry_rules(): void
    {
        $this->actingAs($this->owner)->postJson($this->url('/enquiries'), ['message' => 'My own listing'])->assertUnprocessable();
        $this->actingAs($this->tenant)->postJson($this->url('/enquiries'), ['message' => 'hi'])->assertJsonValidationErrors('message');
        $draft = Property::factory()->create();
        $this->actingAs($this->tenant)->postJson("/api/v1/properties/{$draft->public_id}/enquiries", ['message' => 'Is it available?'])->assertNotFound();
        app('auth')->forgetGuards();
        $this->postJson($this->url('/enquiries'), ['message' => 'guest enquiry'])->assertUnauthorized();
    }

    public function test_daily_enquiry_limit(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $props = Property::factory()->active()->count(EnquiryController::DAILY_LIMIT + 1)->create();
        foreach ($props as $i => $p) {
            $r = $this->actingAs($this->tenant)->postJson("/api/v1/properties/{$p->public_id}/enquiries", ['message' => 'Is this still available?']);
            $i < EnquiryController::DAILY_LIMIT ? $r->assertCreated() : $r->assertStatus(429);
        }
    }

    public function test_conversation_access_is_private(): void
    {
        $convId = $this->actingAs($this->tenant)->postJson($this->url('/enquiries'), ['message' => 'Is this available?'])->json('data.conversation_id');
        $stranger = User::factory()->withRole('tenant')->create();
        $this->actingAs($stranger)->getJson("/api/v1/conversations/{$convId}/messages")->assertNotFound();
        $this->actingAs($stranger)->postJson("/api/v1/conversations/{$convId}/messages", ['body' => 'hi'])->assertNotFound();
        $this->actingAs($stranger)->patchJson('/api/v1/owner/enquiries/'.Enquiry::first()->id, ['status' => 'spam'])->assertForbidden(); // not an owner role
        $otherOwner = User::factory()->withRole('owner')->create();
        $this->actingAs($otherOwner)->patchJson('/api/v1/owner/enquiries/'.Enquiry::first()->id, ['status' => 'spam'])->assertNotFound();
    }

    public function test_duplicate_message_flood_blocked(): void
    {
        $convId = $this->actingAs($this->tenant)->postJson($this->url('/enquiries'), ['message' => 'Is this available?'])->json('data.conversation_id');
        $this->actingAs($this->tenant)->postJson("/api/v1/conversations/{$convId}/messages", ['body' => 'Please reply'])->assertCreated();
        $this->actingAs($this->tenant)->postJson("/api/v1/conversations/{$convId}/messages", ['body' => 'Please reply'])->assertStatus(429);
    }

    public function test_blocking_stops_messages_enquiries_and_contact(): void
    {
        $convId = $this->actingAs($this->tenant)->postJson($this->url('/enquiries'), ['message' => 'Is this available?'])->json('data.conversation_id');
        $this->actingAs($this->owner)->postJson('/api/v1/blocks', ['user_id' => $this->tenant->id])->assertCreated();
        $this->actingAs($this->owner)->getJson('/api/v1/blocks')->assertJsonPath('data.0.display_name', 'Priya S.');

        $this->actingAs($this->tenant)->postJson("/api/v1/conversations/{$convId}/messages", ['body' => 'Hello again'])->assertForbidden();
        $this->actingAs($this->tenant)->postJson($this->url('/contact'))->assertForbidden();
        Enquiry::query()->update(['status' => 'closed']);
        $this->actingAs($this->tenant)->postJson($this->url('/enquiries'), ['message' => 'New enquiry please'])->assertForbidden();

        $this->actingAs($this->owner)->deleteJson("/api/v1/blocks/{$this->tenant->id}")->assertOk();
        $this->assertFalse(Block::between($this->owner->id, $this->tenant->id));
        $this->actingAs($this->owner)->postJson('/api/v1/blocks', ['user_id' => $this->owner->id])->assertUnprocessable();
    }

    // ---------- Contact reveal ----------

    public function test_contact_reveal_follows_owner_preference(): void
    {
        $res = $this->actingAs($this->tenant)->postJson($this->url('/contact'))->assertOk();
        $res->assertJsonPath('data.phone', '+'.$this->owner->phone);
        $this->assertStringStartsWith('https://wa.me/'.$this->owner->phone.'?text=', $res->json('data.whatsapp_url'));
        $this->assertSame(1, $this->p->fresh()->contact_reveals_count);
        $this->assertDatabaseHas('audit_logs', ['action' => 'listing.contact_revealed', 'actor_id' => $this->tenant->id]);

        // Repeat reveal of same listing doesn't double count
        $this->actingAs($this->tenant)->postJson($this->url('/contact'))->assertOk();
        $this->assertSame(1, $this->p->fresh()->contact_reveals_count);

        $this->p->update(['contact_pref' => 'whatsapp']);
        $this->actingAs($this->tenant)->postJson($this->url('/contact'))->assertJsonPath('data.phone', null);
        $this->p->update(['contact_pref' => 'chat']);
        $this->actingAs($this->tenant)->postJson($this->url('/contact'))->assertForbidden()->assertJsonPath('contact_pref', 'chat');

        app('auth')->forgetGuards();
        $this->postJson($this->url('/contact'))->assertUnauthorized();
    }

    public function test_contact_reveal_daily_limit(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $props = Property::factory()->active()->count(ContactController::DAILY_LIMIT + 1)->create(['contact_pref' => 'call']);
        foreach ($props as $i => $p) {
            $r = $this->actingAs($this->tenant)->postJson("/api/v1/properties/{$p->public_id}/contact");
            $i < ContactController::DAILY_LIMIT ? $r->assertOk() : $r->assertStatus(429);
        }
    }

    // ---------- Visits ----------

    public function test_visit_request_confirm_reschedule_and_address_privacy(): void
    {
        $when = now('Asia/Kolkata')->addDays(2)->setTime(11, 0);
        $res = $this->actingAs($this->tenant)->postJson($this->url('/visits'), ['preferred_at' => $when->toIso8601String(), 'note' => 'Morning works'])
            ->assertCreated()->assertJsonPath('data.status', 'requested')->assertJsonPath('data.address', null);
        $id = $res->json('data.id');
        $this->assertSame('visit_request', $this->owner->notifications()->first()->data['event']);

        $this->actingAs($this->owner)->getJson('/api/v1/owner/visits?upcoming=1')->assertJsonCount(1, 'data');
        $this->actingAs($this->owner)->patchJson("/api/v1/visits/{$id}", ['status' => 'confirmed'])->assertOk()
            ->assertJsonPath('data.status', 'confirmed');
        // Address shared with the tenant only after confirmation
        $this->actingAs($this->tenant)->getJson('/api/v1/visits')->assertJsonPath('data.0.address', 'House 7, Kashi Nagar');

        $new = now('Asia/Kolkata')->addDays(3)->setTime(17, 30)->toIso8601String();
        $this->actingAs($this->owner)->patchJson("/api/v1/visits/{$id}", ['status' => 'rescheduled', 'confirmed_at' => $new])->assertOk();

        // Tenant can only cancel
        $this->actingAs($this->tenant)->patchJson("/api/v1/visits/{$id}", ['status' => 'confirmed'])->assertJsonValidationErrors('status');
        $this->actingAs($this->tenant)->patchJson("/api/v1/visits/{$id}", ['status' => 'cancelled'])->assertOk();
        $this->actingAs($this->owner)->patchJson("/api/v1/visits/{$id}", ['status' => 'confirmed'])->assertStatus(409);
    }

    public function test_visit_time_rules(): void
    {
        $night = now('Asia/Kolkata')->addDays(2)->setTime(23, 0)->toIso8601String();
        $this->actingAs($this->tenant)->postJson($this->url('/visits'), ['preferred_at' => $night])->assertJsonValidationErrors('preferred_at');
        $this->actingAs($this->tenant)->postJson($this->url('/visits'), ['preferred_at' => now()->subDay()->toIso8601String()])->assertJsonValidationErrors('preferred_at');
        $this->actingAs($this->tenant)->postJson($this->url('/visits'), ['preferred_at' => now()->addDays(90)->toIso8601String()])->assertJsonValidationErrors('preferred_at');

        $ok = now('Asia/Kolkata')->addDays(1)->setTime(10, 0)->toIso8601String();
        $id = $this->actingAs($this->tenant)->postJson($this->url('/visits'), ['preferred_at' => $ok])->json('data.id');
        $this->actingAs($this->owner)->patchJson("/api/v1/visits/{$id}", ['status' => 'completed'])->assertUnprocessable(); // not yet happened
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->patchJson("/api/v1/visits/{$id}", ['status' => 'cancelled'])->assertNotFound();
    }

    // ---------- Dashboards & analytics ----------

    public function test_dashboards(): void
    {
        $this->actingAs($this->tenant)->putJson("/api/v1/favourites/{$this->p->public_id}");
        $this->actingAs($this->tenant)->postJson($this->url('/enquiries'), ['message' => 'Is this available?']);
        Property::factory()->create(['user_id' => $this->owner->id]); // a draft

        $this->actingAs($this->tenant)->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.saved', 1)->assertJsonPath('data.open_enquiries', 1);

        $this->actingAs($this->owner)->getJson('/api/v1/owner/dashboard')->assertOk()
            ->assertJsonPath('data.listings.total', 2)->assertJsonPath('data.listings.active', 1)
            ->assertJsonPath('data.listings.draft', 1)->assertJsonPath('data.saves', 1)
            ->assertJsonPath('data.enquiries.total', 1)->assertJsonPath('data.enquiries.new', 1)
            ->assertJsonPath('data.unread_messages', 1)->assertJsonPath('data.plan.code', 'free');

        $this->actingAs($this->tenant)->getJson('/api/v1/owner/dashboard')->assertForbidden();
    }

    public function test_listing_analytics_basic_vs_premium(): void
    {
        $this->actingAs($this->tenant)->getJson($this->url());
        $this->actingAs($this->tenant)->putJson("/api/v1/favourites/{$this->p->public_id}");
        $a = "/api/v1/owner/properties/{$this->p->public_id}/analytics";

        $this->actingAs($this->owner)->getJson($a)->assertOk()
            ->assertJsonPath('data.lifetime.views', 1)->assertJsonPath('data.last_7_days.saves', 1)
            ->assertJsonPath('data.daily', null)->assertJsonPath('data.advanced_analytics', false);

        Subscription::create(['user_id' => $this->owner->id, 'property_id' => $this->p->id,
            'plan_id' => SubscriptionPlan::where('code', 'premium_listing')->value('id'),
            'status' => 'active', 'starts_at' => now()->subMinute(), 'ends_at' => now()->addDays(30)]);
        $daily = $this->actingAs($this->owner)->getJson($a)->assertJsonPath('data.advanced_analytics', true)->json('data.daily');
        $this->assertCount(30, $daily);
        $this->assertSame(1, end($daily)['views']);

        $this->actingAs(User::factory()->withRole('owner')->create())->getJson($a)->assertForbidden();
    }

    // ---------- Notifications ----------

    public function test_notifications_list_and_mark_read(): void
    {
        $this->actingAs($this->tenant)->postJson($this->url('/enquiries'), ['message' => 'Is this available?']);
        $res = $this->actingAs($this->owner)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.unread', 1);
        $id = $res->json('data.0.id');
        $this->actingAs($this->owner)->postJson('/api/v1/notifications/read', ['ids' => [$id]])->assertJsonPath('unread', 0);
        $this->actingAs($this->tenant)->postJson('/api/v1/notifications/read')->assertOk();
    }
}
