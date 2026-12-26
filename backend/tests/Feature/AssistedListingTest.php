<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Staff can post a listing for an owner who sent details on WhatsApp; it belongs to the owner. */
class AssistedListingTest extends TestCase
{
    private User $owner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Cache::forget('settings.all');
        $this->owner = User::factory()->withRole('owner')->create(['name' => 'Ram Owner']);
        $this->admin = User::factory()->withRole('admin')->create();
    }

    private function payload(): array
    {
        return [
            'category_id' => PropertyCategory::where('slug', '2-bhk')->value('id'),
            'locality_id' => Locality::where('slug', 'kashi-nagar')->value('id'),
            'title' => '2 BHK floor near Kashi Nagar market',
            'description' => 'Spacious 2 BHK with balcony, 24x7 water, near the main market and schools.',
            'address' => 'House 12, Kashi Nagar main road',
            'rent' => 900000, 'furnishing' => 'unfurnished', 'bedrooms' => 2, 'bathrooms' => 1, 'available_from' => now()->addDay()->toDateString(),
        ];
    }

    public function test_admin_posts_listing_for_owner_through_review_flow(): void
    {
        $id = $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$this->owner->id}/properties", $this->payload())
            ->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $p = Property::where('public_id', $id)->sole();
        $this->assertSame($this->owner->id, $p->user_id);
        $this->assertTrue(AuditLog::where('action', 'listing.created_for_owner')->where('actor_id', $this->admin->id)->exists());

        $base = "/api/v1/admin/assist/properties/{$id}";
        $this->actingAs($this->admin)->getJson($base)->assertOk();
        $this->actingAs($this->admin)->patchJson($base, ['rent' => 950000])->assertOk();
        $this->actingAs($this->admin)->post("{$base}/media", ['file' => UploadedFile::fake()->image('a.jpg', 1200, 800)])->assertCreated();
        $this->actingAs($this->admin)->postJson("{$base}/submit")->assertOk();
        $this->assertContains($p->fresh()->status, ['active', 'pending']);
        $this->assertSame(1, $this->owner->notifications()->count());
        $this->assertTrue(AuditLog::where('action', 'listing.submitted_for_owner')->where('actor_id', $this->admin->id)->exists());
        $this->assertSame(950000, (int) $p->fresh()->rent);

        // Once submitted, only the owner manages it; staff cannot edit it through the assist routes.
        $this->actingAs($this->admin)->patchJson($base, ['rent' => 960000])->assertForbidden();
        // The owner sees it among their listings.
        $this->actingAs($this->owner)->getJson('/api/v1/owner/properties')->assertJsonPath('data.0.id', $id);
    }

    public function test_assist_rules(): void
    {
        // Not for tenants or suspended owners.
        $tenant = User::factory()->withRole('tenant')->create();
        $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$tenant->id}/properties", $this->payload())->assertStatus(422);
        $sus = User::factory()->withRole('owner')->create(['status' => 'suspended']);
        $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$sus->id}/properties", $this->payload())->assertStatus(422);

        // Staff without listings.manage cannot, nor can owners use the admin routes.
        $this->actingAs($this->owner)->postJson("/api/v1/admin/users/{$this->owner->id}/properties", $this->payload())->assertForbidden();
        $other = User::factory()->withRole('owner')->create();
        $draft = $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$this->owner->id}/properties", $this->payload())->json('data.id');
        $this->actingAs($other)->getJson("/api/v1/owner/properties/{$draft}")->assertForbidden();

        // Staff cannot touch an owner's own listing outside the assist routes, nor any non-draft listing.
        $this->actingAs($this->admin)->getJson("/api/v1/owner/properties/{$draft}")->assertForbidden();
        // Super admins pass every policy, but the draft-only rule still applies to them.
        $super = User::factory()->withRole('super_admin')->create();
        $this->actingAs($super)->patchJson("/api/v1/admin/assist/properties/{$draft}", ['rent' => 960000])->assertOk();
        $live0 = Property::factory()->for($this->owner, 'owner')->create(['status' => 'active']);
        $this->actingAs($super)->getJson("/api/v1/admin/assist/properties/{$live0->public_id}")->assertForbidden()->assertJsonPath('code', 'not_a_draft');
        $live = Property::factory()->for($this->owner, 'owner')->create(['status' => 'active']);
        $this->actingAs($this->admin)->patchJson("/api/v1/admin/assist/properties/{$live->public_id}", ['rent' => 960000])->assertForbidden();
    }
}
