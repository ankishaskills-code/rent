<?php

namespace Tests\Feature;

use App\Models\Favourite;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PgRoomTest extends TestCase
{
    private User $owner;
    private Property $pg;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->owner = User::factory()->withRole('pg_owner')->create();
        $this->pg = Property::factory()->active()->create([
            'user_id' => $this->owner->id, 'category_id' => PropertyCategory::where('slug', 'girls-pg')->value('id'),
            'bedrooms' => null, 'gender_pref' => 'female', 'rent' => 999900,
        ]);
    }

    private function rooms(string $suffix = ''): string
    {
        return "/api/v1/owner/properties/{$this->pg->public_id}/rooms{$suffix}";
    }

    public function test_add_rooms_syncs_beds_and_starting_rent(): void
    {
        $this->actingAs($this->owner)->postJson($this->rooms(), ['label' => 'Double sharing AC', 'sharing' => 2, 'total_rooms' => 5,
            'rent_per_bed' => 550000, 'food_charges' => 250000, 'ac' => true, 'occupied_beds' => 7])
            ->assertCreated()->assertJsonPath('data.total_beds', 10)->assertJsonPath('data.available_beds', 3);
        $this->actingAs($this->owner)->postJson($this->rooms(), ['label' => 'Triple sharing', 'sharing' => 3, 'total_rooms' => 2, 'rent_per_bed' => 400000])
            ->assertCreated()->assertJsonPath('meta.beds_total', 16)->assertJsonPath('meta.beds_available', 9)->assertJsonPath('meta.rent_from', 400000);

        $p = $this->pg->fresh();
        $this->assertSame(400000, $p->rent);
        $this->assertTrue($p->food_available);

        // Public detail shows room-wise availability
        app('auth')->forgetGuards();
        $this->getJson("/api/v1/properties/{$p->public_id}")->assertOk()
            ->assertJsonPath('data.beds.available', 9)->assertJsonCount(2, 'data.rooms')
            ->assertJsonPath('data.rooms.0.label', 'Triple sharing')->assertJsonPath('data.rooms.1.available_beds', 3);
    }

    public function test_occupancy_changes_and_full_status(): void
    {
        $id = $this->actingAs($this->owner)->postJson($this->rooms(), ['label' => 'Single', 'sharing' => 1, 'total_rooms' => 2, 'rent_per_bed' => 700000])->json('data.id');

        $this->actingAs($this->owner)->postJson($this->rooms("/{$id}/occupancy"), ['change' => 2])->assertJsonPath('meta.beds_available', 0);
        $this->actingAs($this->owner)->postJson($this->rooms("/{$id}/occupancy"), ['change' => 1])->assertJsonValidationErrors('change');
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/properties?category=pg')->assertJsonPath('data.0.beds.status', 'full');
        $this->assertCount(0, $this->getJson('/api/v1/properties?category=pg&beds_available=1')->json('data'));

        // A bed frees up → people who saved it are notified
        $tenant = User::factory()->create();
        Favourite::create(['user_id' => $tenant->id, 'property_id' => $this->pg->id]);
        $this->actingAs($this->owner)->postJson($this->rooms("/{$id}/occupancy"), ['change' => -1])->assertJsonPath('meta.beds_available', 1);
        $this->assertSame('availability_update', $tenant->notifications()->first()->data['event']);
        $this->assertCount(1, $this->getJson('/api/v1/properties?category=pg&beds_available=1')->json('data'));
    }

    public function test_update_validation_and_delete(): void
    {
        $id = $this->actingAs($this->owner)->postJson($this->rooms(), ['label' => 'Double', 'sharing' => 2, 'total_rooms' => 3, 'rent_per_bed' => 500000, 'occupied_beds' => 4])->json('data.id');

        $this->actingAs($this->owner)->patchJson($this->rooms("/{$id}"), ['total_rooms' => 1])->assertJsonValidationErrors('occupied_beds'); // 4 > 2 beds
        $this->actingAs($this->owner)->patchJson($this->rooms("/{$id}"), ['total_rooms' => 4, 'rent_per_bed' => 450000])
            ->assertOk()->assertJsonPath('data.total_beds', 8)->assertJsonPath('meta.rent_from', 450000);
        $this->actingAs($this->owner)->postJson($this->rooms(), ['label' => 'Double', 'sharing' => 2, 'total_rooms' => 1, 'rent_per_bed' => 500000])
            ->assertJsonValidationErrors('label');
        $this->actingAs($this->owner)->postJson($this->rooms(), ['label' => 'Bad', 'sharing' => 2, 'total_rooms' => 1, 'rent_per_bed' => 500000, 'occupied_beds' => 5])
            ->assertJsonValidationErrors('occupied_beds');

        $this->actingAs($this->owner)->deleteJson($this->rooms("/{$id}"))->assertOk()->assertJsonPath('meta.beds_total', 0);
    }

    public function test_rooms_only_for_pg_type_listings_and_own_listings(): void
    {
        $flat = Property::factory()->create(['user_id' => $this->owner->id]);
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$flat->public_id}/rooms", ['label' => 'X', 'sharing' => 1, 'total_rooms' => 1, 'rent_per_bed' => 500000])
            ->assertUnprocessable();

        $other = User::factory()->withRole('pg_owner')->create();
        $this->actingAs($other)->postJson($this->rooms(), ['label' => 'X', 'sharing' => 1, 'total_rooms' => 1, 'rent_per_bed' => 500000])->assertForbidden();
    }

    public function test_pg_submit_requires_rooms(): void
    {
        $draft = Property::factory()->create(['user_id' => $this->owner->id, 'category_id' => PropertyCategory::where('slug', 'boys-pg')->value('id'),
            'bedrooms' => null, 'food_available' => true]);
        $draft->media()->create(['type' => 'image', 'status' => 'ready', 'disk' => 'public', 'path' => 'x.webp', 'variants' => []]);
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$draft->public_id}/submit")->assertJsonValidationErrors('rooms');
    }
}
