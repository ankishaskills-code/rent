<?php

namespace Tests\Feature;

use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use Tests\TestCase;

class AdvanceRentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Review every listing (the first-3-free rule has its own tests).
        \App\Models\Setting::where('key', 'listings_without_approval')->update(['value' => json_encode(0)]);
        \Illuminate\Support\Facades\Cache::forget('settings.all');
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'category_id' => PropertyCategory::where('slug', '2-bhk')->value('id'),
            'locality_id' => Locality::where('slug', 'kashi-nagar')->value('id'),
            'title' => '2 BHK flat with one month advance',
            'rent' => 900000, 'deposit' => 0, 'furnishing' => 'unfurnished', 'bedrooms' => 2, 'bathrooms' => 1,
        ], $over);
    }

    public function test_advance_and_deposit_are_separate(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        $id = $this->actingAs($owner)->postJson('/api/v1/owner/properties', $this->payload(['advance_months' => 1]))
            ->assertCreated()->assertJsonPath('data.advance_months', 1)->assertJsonPath('data.deposit', 0)->json('data.id');

        $this->actingAs($owner)->patchJson("/api/v1/owner/properties/{$id}", ['advance_months' => 2, 'deposit' => 1800000])
            ->assertOk()->assertJsonPath('data.advance_months', 2)->assertJsonPath('data.deposit', 1800000);

        $p = Property::sole();
        $p->forceFill(['status' => Property::ACTIVE, 'published_at' => now(), 'expires_at' => now()->addDays(30)])->save();
        app('auth')->forgetGuards();
        $this->getJson("/api/v1/properties/{$id}")->assertOk()->assertJsonPath('data.advance_months', 2)->assertJsonPath('data.deposit', 1800000);
    }

    public function test_defaults_to_none_and_rejects_odd_values(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        $this->actingAs($owner)->postJson('/api/v1/owner/properties', $this->payload())->assertCreated()->assertJsonPath('data.advance_months', 0);
        foreach ([4, 12, -1, 'one'] as $bad) {
            $this->actingAs($owner)->postJson('/api/v1/owner/properties', $this->payload(['advance_months' => $bad]))
                ->assertUnprocessable()->assertJsonValidationErrors('advance_months');
        }
    }

    public function test_changing_advance_on_live_listing_goes_back_to_review(): void
    {
        \App\Models\Setting::updateOrCreate(['key' => 'listing_approval_required'], ['value' => true, 'group' => 'listings']);
        $owner = User::factory()->withRole('owner')->create();
        $p = Property::factory()->for($owner, 'owner')->create(['advance_months' => 0]);
        $p->forceFill(['status' => Property::ACTIVE, 'published_at' => now(), 'expires_at' => now()->addDays(30)])->save();

        $this->actingAs($owner)->patchJson('/api/v1/owner/properties/'.strtolower($p->public_id), ['advance_months' => 1])
            ->assertOk()->assertJsonPath('data.status', 'pending');
    }
}
