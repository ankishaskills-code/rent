<?php

namespace Tests\Feature;

use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ListingLifecycleTest extends TestCase
{
    protected bool $paidPlans = true;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->owner = User::factory()->withRole('owner')->create(['name' => 'Ramesh Kumar Gupta']);
        // These tests cover the "review every listing" mode; the first-3-free rule has its own tests.
        \App\Models\Setting::where('key', 'listings_without_approval')->update(['value' => json_encode(0)]);
        \Illuminate\Support\Facades\Cache::forget('settings.all');
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'category_id' => PropertyCategory::where('slug', '2-bhk')->value('id'),
            'locality_id' => Locality::where('slug', 'kashi-nagar')->value('id'),
            'title' => '2 BHK independent floor in Kashi Nagar',
            'description' => 'Spacious 2 BHK with balcony, 24x7 water, near the main market and schools.',
            'address' => 'House 12, Lane 3, Kashi Nagar',
            'lat' => 27.9481, 'lng' => 80.7811,
            'rent' => 900000, 'deposit' => 1800000, 'maintenance' => 50000,
            'available_from' => now()->addDays(5)->toDateString(),
            'furnishing' => 'semi', 'bedrooms' => 2, 'bathrooms' => 2, 'floor' => 1, 'total_floors' => 2,
            'tenant_pref' => 'family', 'amenity_ids' => \App\Models\Amenity::whereIn('slug', ['lift', 'power-backup'])->pluck('id')->all(),
        ], $over);
    }

    private function createDraft(array $over = []): string
    {
        return $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload($over))
            ->assertCreated()->json('data.id');
    }

    private function addPhoto(string $id): void
    {
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$id}/media", [
            'file' => UploadedFile::fake()->image('room.jpg', 1200, 900),
        ])->assertCreated();
    }

    public function test_full_flow_create_submit_approve_search_view(): void
    {
        $id = $this->createDraft();
        $this->assertDatabaseHas('properties', ['public_id' => $id, 'status' => 'draft']);

        // Draft not public
        app('auth')->forgetGuards();
        $this->getJson("/api/v1/properties/{$id}")->assertNotFound();

        // Submitting without photos fails
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$id}/submit")
            ->assertUnprocessable()->assertJsonValidationErrors('photos');

        $this->addPhoto($id);
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$id}/submit")
            ->assertOk()->assertJsonPath('data.status', 'pending');

        // Owner can't edit while under review
        $this->actingAs($this->owner)->patchJson("/api/v1/owner/properties/{$id}", ['title' => 'Changed title here ok'])->assertStatus(409);

        // Admin approves
        $admin = User::factory()->withRole('admin')->create();
        $this->actingAs($admin)->getJson('/api/v1/admin/listings')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->actingAs($admin)->postJson("/api/v1/admin/listings/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertDatabaseHas('audit_logs', ['action' => 'listing.approved', 'actor_id' => $admin->id]);

        // Appears in search and detail (as guest)
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/properties?locality[]=kashi-nagar')->assertOk()->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.rent', 900000)->assertJsonPath('data.0.photos_count', 1);

        $detail = $this->getJson("/api/v1/properties/{$id}")->assertOk();
        $detail->assertJsonPath('data.owner.display_name', 'Ramesh K.')
            ->assertJsonPath('data.approx_location.lat', 27.948)
            ->assertJsonCount(2, 'data.amenities');

        // Privacy: no address, phone or exact coordinates in public payload
        $json = $detail->getContent();
        $this->assertStringNotContainsString('House 12', $json);
        $this->assertStringNotContainsString($this->owner->phone, $json);
        $this->assertStringNotContainsString('27.9481', $json);
        $this->assertSame(1, Property::first()->views_count);

        // Second view from same viewer doesn't double count
        $this->getJson("/api/v1/properties/{$id}");
        $this->assertSame(1, Property::first()->views_count);
    }

    public function test_minimal_draft_without_rent_then_submit_requires_rent(): void
    {
        $id = $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', [
            'category_id' => PropertyCategory::where('slug', 'single-flat')->value('id'),
            'locality_id' => Locality::where('slug', 'kashi-nagar')->value('id'),
            'title' => 'Flat near the main market road',
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.rent', null)->json('data.id');

        $this->addPhoto($id);
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$id}/submit")->assertJsonValidationErrors('rent');
    }

    public function test_reject_then_edit_and_resubmit(): void
    {
        $id = $this->createDraft();
        $this->addPhoto($id);
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$id}/submit");
        $admin = User::factory()->withRole('admin')->create();

        $this->actingAs($admin)->postJson("/api/v1/admin/listings/{$id}/reject", ['reason' => 'Photos are blurry'])
            ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.rejection_reason', 'Photos are blurry');

        $this->actingAs($this->owner)->patchJson("/api/v1/owner/properties/{$id}", ['title' => '2 BHK with new clear photos'])->assertOk();
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$id}/submit")->assertOk()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.rejection_reason', null);
    }

    public function test_material_edit_on_live_listing_goes_back_to_review(): void
    {
        $p = Property::factory()->active()->create(['user_id' => $this->owner->id]);
        $this->actingAs($this->owner)->patchJson("/api/v1/owner/properties/{$p->public_id}", ['furnishing' => 'full'])
            ->assertOk()->assertJsonPath('data.status', 'active');
        $this->actingAs($this->owner)->patchJson("/api/v1/owner/properties/{$p->public_id}", ['rent' => 950000])
            ->assertOk()->assertJsonPath('data.status', 'pending');
    }

    public function test_pause_resume_rented_renew(): void
    {
        $p = Property::factory()->active()->create(['user_id' => $this->owner->id]);
        $url = "/api/v1/owner/properties/{$p->public_id}";

        $this->actingAs($this->owner)->postJson("{$url}/pause")->assertJsonPath('data.status', 'paused');
        $this->getJson("/api/v1/properties/{$p->public_id}");
        app('auth')->forgetGuards();
        $this->getJson("/api/v1/properties/{$p->public_id}")->assertNotFound();

        $this->actingAs($this->owner)->postJson("{$url}/resume")->assertJsonPath('data.status', 'active');
        $this->actingAs($this->owner)->postJson("{$url}/rented")->assertJsonPath('data.status', 'rented');
        $this->actingAs($this->owner)->postJson("{$url}/pause")->assertStatus(409);
        $this->actingAs($this->owner)->postJson("{$url}/renew")->assertJsonPath('data.status', 'pending');
    }

    public function test_free_plan_allows_three_active_listings_business_plan_more(): void
    {
        Property::factory()->active()->count(3)->create(['user_id' => $this->owner->id]);
        $id = $this->createDraft(['address' => 'Plot 99, Bahadur Nagar main road', 'locality_id' => Locality::where('slug', 'bahadur-nagar')->value('id')]);
        $this->addPhoto($id);

        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$id}/submit")
            ->assertStatus(402)->assertJsonValidationErrors('plan');

        Subscription::create(['user_id' => $this->owner->id, 'plan_id' => SubscriptionPlan::where('code', 'business')->value('id'),
            'status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29)]);
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$id}/submit")->assertOk();
    }

    public function test_expired_business_subscription_does_not_count(): void
    {
        Subscription::create(['user_id' => $this->owner->id, 'plan_id' => SubscriptionPlan::where('code', 'business')->value('id'),
            'status' => 'active', 'starts_at' => now()->subDays(40), 'ends_at' => now()->subDays(10)]);
        Property::factory()->active()->create(['user_id' => $this->owner->id]);
        $this->actingAs($this->owner)->getJson('/api/v1/owner/properties')
            ->assertJsonPath('meta.plan', 'free')->assertJsonPath('meta.active_listings_limit', 3);
    }

    public function test_category_rules_enforced(): void
    {
        // Boys PG forces male, hides bedrooms
        $id = $this->createDraft([
            'category_id' => PropertyCategory::where('slug', 'boys-pg')->value('id'),
            'title' => 'Boys PG near Gola road with meals', 'gender_pref' => 'female', 'bedrooms' => 3, 'food_available' => true,
        ]);
        $this->assertDatabaseHas('properties', ['public_id' => $id, 'gender_pref' => 'male', 'bedrooms' => null]);

        // 2 BHK requires bedrooms on submit
        $id2 = $this->createDraft(['bedrooms' => null, 'address' => 'Some other address 45']);
        $this->addPhoto($id2);
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$id2}/submit")->assertJsonValidationErrors('bedrooms');
    }

    public function test_validation_rejects_bad_input(): void
    {
        $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload([
            'category_id' => PropertyCategory::where('slug', 'home')->value('id'), // parent, not leaf
            'rent' => 100, 'lat' => 51.5, 'lng' => -0.12, 'available_from' => now()->subDay()->toDateString(),
            'floor' => 5, 'total_floors' => 2,
        ]))->assertJsonValidationErrors(['category_id', 'rent', 'lat', 'lng', 'available_from', 'total_floors']);
    }

    public function test_owner_cannot_touch_others_listings_and_tenant_cannot_list(): void
    {
        $other = Property::factory()->active()->create();
        $this->actingAs($this->owner)->patchJson("/api/v1/owner/properties/{$other->public_id}", ['title' => 'Hijacked listing title'])->assertForbidden();
        $this->actingAs($this->owner)->deleteJson("/api/v1/owner/properties/{$other->public_id}")->assertForbidden();
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$other->public_id}/pause")->assertForbidden();

        $tenant = User::factory()->withRole('tenant')->create();
        $this->actingAs($tenant)->postJson('/api/v1/owner/properties', $this->payload())->assertForbidden();
        $this->actingAs($this->owner)->postJson("/api/v1/admin/listings/{$other->public_id}/approve")->assertForbidden();
    }

    public function test_system_fields_cannot_be_set_by_owner(): void
    {
        $id = $this->createDraft(['status' => 'active', 'is_featured' => true, 'views_count' => 999]);
        $this->assertDatabaseHas('properties', ['public_id' => $id, 'status' => 'draft', 'is_featured' => false, 'views_count' => 0]);
    }

    public function test_duplicate_listing_detection(): void
    {
        $id = $this->createDraft();
        $this->addPhoto($id);
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$id}/submit")->assertOk();

        // Same owner, same address → blocked
        $owner2Id = $this->createDraft(['address' => 'house 12 lane 3 kashi nagar']);
        $this->addPhoto($owner2Id);
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$owner2Id}/submit")->assertStatus(409);

        // Different owner, same address → allowed but flagged
        $agent = User::factory()->withRole('agent')->create();
        $aid = $this->actingAs($agent)->postJson('/api/v1/owner/properties', $this->payload())->json('data.id');
        $this->actingAs($agent)->postJson("/api/v1/owner/properties/{$aid}/media", ['file' => UploadedFile::fake()->image('x.jpg', 800, 600)]);
        $this->actingAs($agent)->postJson("/api/v1/owner/properties/{$aid}/submit")->assertOk()->assertJsonPath('data.flags.possible_duplicate', true);
    }

    public function test_owner_can_use_own_pending_locality_but_not_others(): void
    {
        $mine = Locality::create(['city_id' => 1, 'name' => 'Shiv Colony', 'slug' => 'shiv-colony', 'is_active' => false, 'source' => 'user', 'created_by' => $this->owner->id]);
        $theirs = Locality::create(['city_id' => 1, 'name' => 'Other Colony', 'slug' => 'other-colony', 'is_active' => false, 'source' => 'user', 'created_by' => User::factory()->create()->id]);

        $this->createDraft(['locality_id' => $mine->id]);
        $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload(['locality_id' => $theirs->id]))
            ->assertJsonValidationErrors('locality_id');
    }

    public function test_expire_command(): void
    {
        $p = Property::factory()->active()->create(['expires_at' => now()->subMinute()]);
        $this->artisan('listings:expire')->assertSuccessful();
        $this->assertSame('expired', $p->fresh()->status);
    }

    public function test_deleted_listing_is_soft_deleted_and_hidden(): void
    {
        $p = Property::factory()->active()->create(['user_id' => $this->owner->id]);
        $this->actingAs($this->owner)->deleteJson("/api/v1/owner/properties/{$p->public_id}")->assertOk();
        $this->assertSoftDeleted($p);
        app('auth')->forgetGuards();
        $this->getJson("/api/v1/properties/{$p->public_id}")->assertNotFound();
    }
}
