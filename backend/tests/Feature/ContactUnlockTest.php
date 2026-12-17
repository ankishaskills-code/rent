<?php

namespace Tests\Feature;

use App\Models\ContactUnlock;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Engagement\ContactAccess;
use App\Support\ContactMasker;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ContactUnlockTest extends TestCase
{
    protected bool $paidPlans = true;

    private const WEBHOOK_SECRET = 'test_webhook_secret_xyz';

    private User $owner;

    private User $tenant;

    private Property $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::factory()->withRole('owner')->create(['name' => 'Ramesh Gupta']);
        $this->tenant = User::factory()->withRole('tenant')->create(['name' => 'Neha Singh']);
        $this->p = Property::factory()->active()->create([
            'user_id' => $this->owner->id, 'contact_pref' => 'all', 'address' => 'House 7, Kashi Nagar', 'lat' => 27.9512345, 'lng' => 80.7812345,
        ]);
    }

    private function completeProfile(User $u): void
    {
        $u->tenantProfile()->updateOrCreate([], ['gender' => 'female', 'occupation_type' => 'working']);
        $u->unsetRelation('tenantProfile');
    }

    private function unlock(Property $p, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->tenant)->postJson("/api/v1/properties/{$p->public_id}/contact");
    }

    private function listing(array $attrs = []): Property
    {
        return Property::factory()->active()->create($attrs + ['user_id' => $this->owner->id, 'contact_pref' => 'all']);
    }

    public function test_public_listing_never_exposes_phone_or_address(): void
    {
        $json = $this->getJson("/api/v1/properties/{$this->p->public_id}")->assertOk()->getContent();
        $this->assertStringNotContainsString($this->owner->phone, $json);
        $this->assertStringNotContainsString('House 7', $json);
        $this->assertStringNotContainsString('27.9512345', $json); // only the rounded approx location

        $this->getJson("/api/v1/properties/{$this->p->public_id}/contact")->assertUnauthorized();
        $this->postJson("/api/v1/properties/{$this->p->public_id}/contact")->assertUnauthorized();
    }

    public function test_registration_must_be_complete_before_unlocking(): void
    {
        $this->unlock($this->p)->assertStatus(422)->assertJsonPath('code', 'profile_incomplete')
            ->assertJsonPath('missing_fields', ['gender', 'occupation_type']);
        $this->assertSame(0, ContactUnlock::count());

        // Profile is completed through the normal profile endpoint
        $this->actingAs($this->tenant)->patchJson('/api/v1/me', ['tenant_profile' => ['gender' => 'female', 'occupation_type' => 'student']])->assertOk();
        $this->unlock($this->p)->assertOk()->assertJsonPath('data.used', 'free');
    }

    public function test_a_roommate_is_not_asked_again_for_details_already_in_their_roommate_profile(): void
    {
        $locality = \App\Models\Locality::where('slug', 'kashi-nagar')->value('id');
        $this->actingAs($this->tenant)->putJson('/api/v1/roommate/profile', [
            'display_name' => 'Neha', 'age' => 22, 'gender' => 'female', 'looking_for_gender' => 'female', 'occupation_type' => 'student',
            'city_id' => 1, 'budget_min' => 300000, 'budget_max' => 500000, 'move_in_when' => 'next_month', 'sharing_pref' => 'shared',
            'locality_ids' => [$locality], 'lifestyle' => ['food' => 'veg', 'smoking' => 'no'],
        ])->assertSuccessful();

        $this->assertSame('female', $this->tenant->tenantProfile()->first()->gender); // copied for the unlock check
        $this->unlock($this->p)->assertOk()->assertJsonPath('data.used', 'free'); // no second form
        $this->assertSame([], app(\App\Services\Engagement\ContactAccess::class)->missingProfile($this->tenant));
    }

    public function test_roommates_who_saved_their_profile_before_this_change_are_not_asked_either(): void
    {
        \App\Models\RoommateProfile::forceCreate(['user_id' => $this->tenant->id, 'display_name' => 'Neha', 'age' => 22, 'gender' => 'female',
            'looking_for_gender' => 'any', 'occupation_type' => 'working', 'city_id' => 1, 'budget_min' => 300000, 'budget_max' => 500000,
            'move_in_date' => now()->addDays(20), 'sharing_pref' => 'any']);
        $this->unlock($this->p)->assertOk();
    }

    public function test_roommate_only_account_is_asked_to_also_register_as_tenant_then_uses_the_same_free_unlocks(): void
    {
        $this->tenant->forceFill(['signup_as' => 'roommate'])->save();
        $this->completeProfile($this->tenant);
        $this->actingAs($this->tenant)->getJson('/api/v1/me')->assertJsonPath('data.seeker_types', ['roommate'])
            ->assertJsonPath('data.needs_tenant_registration', true);
        $this->actingAs($this->tenant)->getJson("/api/v1/properties/{$this->p->public_id}/contact")->assertJsonPath('data.access.tenant_registered', false);

        // Unlock, chat and visit all ask first.
        $this->unlock($this->p)->assertStatus(409)->assertJsonPath('code', 'tenant_registration_needed');
        $this->actingAs($this->tenant)->postJson("/api/v1/properties/{$this->p->public_id}/enquiries", ['message' => 'Is this available?'])
            ->assertStatus(409)->assertJsonPath('code', 'tenant_registration_needed');
        $this->actingAs($this->tenant)->postJson("/api/v1/properties/{$this->p->public_id}/visits", ['preferred_at' => now()->addDays(2)->setTime(11, 0)->toIso8601String()])
            ->assertStatus(409);
        $this->assertSame(0, ContactUnlock::count());

        // "Yes": same account becomes roommate + tenant, with the normal free unlocks.
        $this->actingAs($this->tenant)->postJson('/api/v1/me/roles', ['role' => 'tenant'])->assertOk()
            ->assertJsonPath('data.seeker_types', ['roommate', 'tenant'])->assertJsonPath('data.needs_tenant_registration', false)
            ->assertJsonPath('data.roles', ['tenant']);
        $this->unlock($this->p)->assertOk()->assertJsonPath('data.used', 'free')->assertJsonPath('data.access.free_left', 2);
        $this->actingAs($this->tenant)->postJson("/api/v1/properties/{$this->p->public_id}/enquiries", ['message' => 'Is this available?'])->assertSuccessful();
    }

    public function test_plain_tenants_are_never_asked(): void
    {
        $this->completeProfile($this->tenant);
        $this->actingAs($this->tenant)->getJson('/api/v1/me')->assertJsonPath('data.seeker_types', ['tenant']);
        $this->unlock($this->p)->assertOk();
    }

    public function test_three_free_unlocks_then_plan_required(): void
    {
        $this->completeProfile($this->tenant);

        $res = $this->unlock($this->p)->assertOk()
            ->assertJsonPath('data.contact.phone', '+'.$this->owner->phone)
            ->assertJsonPath('data.contact.address', 'House 7, Kashi Nagar')
            ->assertJsonPath('data.contact.location.lat', 27.9512345)
            ->assertJsonPath('data.access.free_left', 2);
        $this->assertStringStartsWith('https://wa.me/'.$this->owner->phone, $res->json('data.contact.whatsapp_url'));
        $this->assertSame(1, $this->p->fresh()->contact_reveals_count);
        $this->assertDatabaseHas('audit_logs', ['action' => 'listing.contact_unlocked', 'actor_id' => $this->tenant->id]);

        // Same listing again: free, nothing spent
        $this->unlock($this->p)->assertOk()->assertJsonPath('data.access.free_left', 2);
        $this->actingAs($this->tenant)->getJson("/api/v1/properties/{$this->p->public_id}/contact")
            ->assertOk()->assertJsonPath('data.unlocked', true)->assertJsonPath('data.access.free_left', 2);

        $this->unlock($this->listing())->assertOk();
        $this->unlock($this->listing())->assertOk()->assertJsonPath('data.access.free_left', 0);

        $fourth = $this->listing();
        $this->unlock($fourth)->assertStatus(402)->assertJsonPath('code', 'plan_required');
        $this->actingAs($this->tenant)->getJson("/api/v1/properties/{$fourth->public_id}/contact")
            ->assertOk()->assertJsonPath('data.unlocked', false)->assertJsonPath('data.contact', null);
        $this->assertSame(3, ContactUnlock::where('user_id', $this->tenant->id)->count());
    }

    public function test_owner_contact_preference_is_respected_after_unlock(): void
    {
        $this->completeProfile($this->tenant);
        $wa = $this->listing(['contact_pref' => 'whatsapp', 'address' => 'Plot 3']);
        $this->unlock($wa)->assertOk()->assertJsonPath('data.contact.phone', null)->assertJsonPath('data.contact.address', 'Plot 3');

        $chat = $this->listing(['contact_pref' => 'chat', 'address' => 'Plot 9']);
        $res = $this->unlock($chat)->assertOk()->assertJsonPath('data.contact.phone', null)
            ->assertJsonPath('data.contact.whatsapp_url', null)->assertJsonPath('data.contact.address', 'Plot 9');
        $this->assertNotNull($res->json('data.contact.chat_only_note'));
    }

    public function test_free_unlock_count_comes_from_admin_setting_and_owner_never_pays(): void
    {
        Setting::where('key', 'free_contact_unlocks')->update(['value' => json_encode(0)]);
        Cache::forget('settings.all');
        $this->completeProfile($this->tenant);
        $this->unlock($this->p)->assertStatus(402);

        // The owner sees their own listing's details without spending anything
        $this->unlock($this->p, $this->owner)->assertOk()->assertJsonPath('data.used', 'owner');
        $this->assertSame(0, ContactUnlock::count());
    }

    public function test_tenant_buys_plan_and_spends_credits(): void
    {
        config(['rentmatch.razorpay' => ['key_id' => 'rzp_test_K', 'key_secret' => 'secret', 'webhook_secret' => self::WEBHOOK_SECRET]]);
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_TP1', 'amount' => 4900, 'status' => 'created'])]);
        Setting::where('key', 'free_contact_unlocks')->update(['value' => json_encode(0)]);
        Cache::forget('settings.all');

        // Incomplete registration can't buy; a plain tenant (no owner role) can once complete
        $this->actingAs($this->tenant)->postJson('/api/v1/billing/checkout', ['plan_code' => 'tenant_basic'])->assertStatus(422);
        $this->completeProfile($this->tenant);
        $this->actingAs($this->tenant)->postJson('/api/v1/billing/checkout', ['plan_code' => 'tenant_basic', 'property_id' => $this->p->public_id])->assertStatus(422);
        $this->actingAs($this->tenant)->postJson('/api/v1/billing/checkout', ['plan_code' => 'tenant_basic'])
            ->assertCreated()->assertJsonPath('data.checkout.order_id', 'order_TP1');

        // A browser saying "paid" activates nothing; only the signed webhook does
        $this->unlock($this->p)->assertStatus(402);
        $raw = json_encode(['entity' => 'event', 'event' => 'payment.captured', 'payload' => ['payment' => ['entity' => [
            'id' => 'pay_TP1', 'order_id' => 'order_TP1', 'amount' => 4900, 'status' => 'captured']]]]);
        $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $raw, self::WEBHOOK_SECRET), 'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_tp1',
        ], $raw)->assertOk();

        $sub = Subscription::where('user_id', $this->tenant->id)->firstOrFail();
        $this->assertSame('active', $sub->status);
        $this->assertSame(5, $sub->credits_total);

        $this->unlock($this->p)->assertOk()->assertJsonPath('data.used', 'plan')->assertJsonPath('data.access.plan_credits_left', 4);
        for ($i = 0; $i < 4; $i++) {
            $this->unlock($this->listing())->assertOk();
        }
        $this->assertSame(5, $sub->fresh()->credits_used);
        $this->unlock($this->listing())->assertStatus(402);

        // Unlocked listings stay unlocked after the plan ends
        $this->travel(8)->days();
        $this->artisan('billing:housekeeping');
        $this->assertSame('expired', $sub->fresh()->status);
        $this->actingAs($this->tenant)->getJson("/api/v1/properties/{$this->p->public_id}/contact")->assertJsonPath('data.unlocked', true);
        $this->actingAs($this->tenant)->getJson('/api/v1/me/contact-access')->assertOk()
            ->assertJsonPath('data.plan_credits_left', 0)->assertJsonCount(5, 'data.unlocked');
    }

    public function test_expired_plan_credits_cannot_be_used(): void
    {
        Setting::where('key', 'free_contact_unlocks')->update(['value' => json_encode(0)]);
        Cache::forget('settings.all');
        $this->completeProfile($this->tenant);
        $plan = SubscriptionPlan::where('code', 'tenant_standard')->firstOrFail();
        Subscription::create(['user_id' => $this->tenant->id, 'plan_id' => $plan->id, 'status' => 'active',
            'starts_at' => now()->subDays(31), 'ends_at' => now()->subDay(), 'credits_total' => 15, 'credits_used' => 0]);
        $this->unlock($this->p)->assertStatus(402);
    }

    public function test_chat_hides_contact_details_until_unlock(): void
    {
        $this->completeProfile($this->tenant);
        $this->actingAs($this->tenant)->postJson("/api/v1/properties/{$this->p->public_id}/enquiries",
            ['message' => 'Interested. Call me on 98765 43210 or neha@example.com'])->assertCreated();

        // Owner: enquiry, notification, chat list and messages are all masked; no tenant phone
        $enq = $this->actingAs($this->owner)->getJson('/api/v1/owner/enquiries')->assertOk();
        $this->assertStringNotContainsString('98765', $enq->json('data.0.message'));
        $this->assertStringNotContainsString('neha@', $enq->json('data.0.message'));
        $enq->assertJsonPath('data.0.with.phone', null)->assertJsonPath('data.0.contact_unlocked', false);
        $this->assertStringNotContainsString('98765', $this->owner->notifications()->first()->data['body']);

        $conv = $this->actingAs($this->owner)->getJson('/api/v1/conversations')->assertOk();
        $this->assertStringNotContainsString('98765', $conv->json('data.0.last_message.body'));
        $cid = $conv->json('data.0.id');
        $msgs = $this->actingAs($this->owner)->getJson("/api/v1/conversations/{$cid}/messages")->assertOk()
            ->assertJsonPath('meta.contact_unlocked', false);
        $this->assertStringContainsString(ContactMasker::MASK, $msgs->json('data.0.body'));

        // Owner replies with their number: the tenant can't see it either, but sees their own message in full
        $this->actingAs($this->owner)->postJson("/api/v1/conversations/{$cid}/messages", ['body' => 'Yes! WhatsApp me at +91 99887 76655'])->assertCreated();
        $t = $this->actingAs($this->tenant)->getJson("/api/v1/conversations/{$cid}/messages")->assertOk();
        $this->assertStringContainsString('98765 43210', $t->json('data.0.body'));
        $this->assertStringNotContainsString('99887', $t->json('data.1.body'));
        $this->assertStringNotContainsString('99887', $this->tenant->notifications()->latest()->first()->data['body']);

        // After the tenant unlocks, both sides see everything and the owner gets the tenant's phone
        $this->unlock($this->p)->assertOk();
        $t = $this->actingAs($this->tenant)->getJson("/api/v1/conversations/{$cid}/messages")->assertJsonPath('meta.contact_unlocked', true);
        $this->assertStringContainsString('99887 76655', $t->json('data.1.body'));
        $o = $this->actingAs($this->owner)->getJson("/api/v1/conversations/{$cid}/messages");
        $this->assertStringContainsString('98765 43210', $o->json('data.0.body'));
        $this->actingAs($this->owner)->getJson('/api/v1/owner/enquiries')
            ->assertJsonPath('data.0.with.phone', '+'.$this->tenant->phone)->assertJsonPath('data.0.contact_unlocked', true);
    }

    public function test_chat_catches_numbers_in_pieces_or_words_until_unlock(): void
    {
        $this->completeProfile($this->tenant);
        $this->actingAs($this->tenant)->postJson("/api/v1/properties/{$this->p->public_id}/enquiries", ['message' => 'Is the room still available?'])->assertCreated();
        $cid = $this->actingAs($this->owner)->getJson('/api/v1/conversations')->json('data.0.id');
        foreach (['Yes available', 'my number', '98390', '12345', 'or nau aath teen nau shunya ek do teen char paanch', 'Rent 8500', 'Deposit 17000'] as $b) {
            $this->actingAs($this->owner)->postJson("/api/v1/conversations/{$cid}/messages", ['body' => $b])->assertCreated();
        }
        $bodies = collect($this->actingAs($this->tenant)->getJson("/api/v1/conversations/{$cid}/messages")->json('data'))->pluck('body')->all();
        $all = implode(' | ', $bodies);
        $this->assertStringNotContainsString('98390', $all);
        $this->assertStringNotContainsString('12345', $all);
        $this->assertStringNotContainsString('nau aath', $all);
        $this->assertStringContainsString('Rent 8500', $all);
        $this->assertStringContainsString('Deposit 17000', $all);
        $this->assertStringContainsString('Yes available', $all);

        // After unlock everything shows.
        $this->unlock($this->p)->assertOk();
        $all = implode(' | ', collect($this->actingAs($this->tenant)->getJson("/api/v1/conversations/{$cid}/messages")->json('data'))->pluck('body')->all());
        $this->assertStringContainsString('98390', $all);
    }

    public function test_confirmed_visit_shows_address_only_after_unlock(): void
    {
        $this->completeProfile($this->tenant);
        $when = now('Asia/Kolkata')->addDays(2)->setTime(11, 0)->toIso8601String();
        $id = $this->actingAs($this->tenant)->postJson("/api/v1/properties/{$this->p->public_id}/visits", ['preferred_at' => $when, 'note' => 'My number 9876543210'])
            ->assertCreated()->json('data.id');
        $this->assertStringNotContainsString('9876543210', $this->actingAs($this->owner)->getJson('/api/v1/owner/visits')->json('data.0.note'));

        $this->actingAs($this->owner)->patchJson("/api/v1/visits/{$id}", ['status' => 'confirmed'])->assertOk();
        $this->actingAs($this->tenant)->getJson('/api/v1/visits')->assertJsonPath('data.0.address', null)->assertJsonPath('data.0.address_locked', true);

        $this->unlock($this->p)->assertOk();
        $this->actingAs($this->tenant)->getJson('/api/v1/visits')->assertJsonPath('data.0.address', 'House 7, Kashi Nagar')
            ->assertJsonPath('data.0.address_locked', false);
    }

    public function test_daily_unlock_cap_even_with_credits(): void
    {
        $this->completeProfile($this->tenant);
        $plan = SubscriptionPlan::where('code', 'tenant_plus')->firstOrFail();
        Subscription::create(['user_id' => $this->tenant->id, 'plan_id' => $plan->id, 'status' => 'active',
            'starts_at' => now()->subMinute(), 'ends_at' => now()->addDays(60), 'credits_total' => 40, 'credits_used' => 0]);
        $props = Property::factory()->active()->count(ContactAccess::DAILY_UNLOCK_LIMIT + 1)->create(['user_id' => $this->owner->id]);
        foreach ($props as $i => $p) {
            $r = $this->unlock($p);
            $i < ContactAccess::DAILY_UNLOCK_LIMIT ? $r->assertOk() : $r->assertStatus(429)->assertJsonPath('code', 'daily_limit');
        }
    }

    public function test_masker(): void
    {
        foreach (['98765 43210', '9876O4321O', '98765 432l0', '+91-98765-43210', '९८७६५४३२१०', 'a.b@gmail.com', 'ramesh (at) gmail (dot) com',
            'wa.me/919876543210', 'https://example.in/x', 'www.example.com', '@ramesh_rooms'] as $leak) {
            $this->assertStringNotContainsString($leak, ContactMasker::mask("see {$leak} ok"), $leak);
        }
        foreach (['Rent 8500, deposit 17000', 'Visit on 15-12-2026 at 5 pm', '2 BHK, 3rd floor', '₹9,500 per month'] as $safe) {
            $this->assertSame($safe, ContactMasker::mask($safe));
        }
    }
}
