<?php

namespace Tests\Feature;

use App\Models\Amenity;
use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use Tests\TestCase;

class FurnishingItemsTest extends TestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withRole('owner')->create();
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'category_id' => PropertyCategory::where('slug', '2-bhk')->value('id'),
            'locality_id' => Locality::where('slug', 'kashi-nagar')->value('id'),
            'title' => '2 BHK semi furnished in Kashi Nagar',
            'rent' => 900000, 'furnishing' => 'semi', 'bedrooms' => 2, 'bathrooms' => 2,
        ], $over);
    }

    public function test_config_lists_items_with_hindi_names(): void
    {
        $items = $this->getJson('/api/v1/config')->assertOk()->json('data.furnishing_items');
        $this->assertSame('bed', $items[0]['key']);
        $this->assertSame('बेड', $items[0]['name_hi']);
        $this->assertTrue($items[0]['countable']);
        $fridge = collect($items)->firstWhere('key', 'fridge');
        $this->assertFalse($fridge['countable']);
    }

    public function test_owner_saves_items_cleaned_and_ordered(): void
    {
        $res = $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload([
            'furnishing_items' => ['fridge' => 3, 'fan' => 3, 'bed' => 2, 'ac' => 0],
        ]))->assertCreated();

        // zero dropped, non-countable capped at 1, catalog order
        $this->assertSame(['bed' => 2, 'fan' => 3, 'fridge' => 1], $res->json('data.furnishing_items'));
        $p = Property::sole();
        $this->assertSame(['bed' => 2, 'fan' => 3, 'fridge' => 1], $p->furnishing_items);
    }

    public function test_empty_items_come_back_as_object(): void
    {
        $res = $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload())->assertCreated();
        $this->assertStringContainsString('"furnishing_items":{}', $res->getContent());
    }

    public function test_unknown_item_or_bad_count_rejected(): void
    {
        $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload(['furnishing_items' => ['jacuzzi' => 1]]))
            ->assertUnprocessable()->assertJsonValidationErrors('furnishing_items');
        $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload(['furnishing_items' => ['bed' => 50]]))
            ->assertUnprocessable()->assertJsonValidationErrors('furnishing_items');
        $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload(['furnishing_items' => ['bed' => 'two']]))
            ->assertUnprocessable()->assertJsonValidationErrors('furnishing_items');
        $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload(['furnishing_items' => ['bed', 'fan']]))
            ->assertUnprocessable()->assertJsonValidationErrors('furnishing_items');
    }

    public function test_switching_to_unfurnished_clears_items(): void
    {
        $id = $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload([
            'furnishing_items' => ['bed' => 1, 'fan' => 2],
        ]))->assertCreated()->json('data.id');

        $this->actingAs($this->owner)->patchJson("/api/v1/owner/properties/{$id}", ['furnishing' => 'unfurnished'])
            ->assertOk()->assertJsonPath('data.furnishing_items', []);
        $this->assertNull(Property::first()->furnishing_items);
    }

    public function test_public_detail_shows_items_with_names(): void
    {
        $p = Property::factory()->create(['furnishing' => 'full', 'furnishing_items' => ['fan' => 2, 'bed' => 1]]);
        $p->forceFill(['status' => Property::ACTIVE, 'published_at' => now(), 'expires_at' => now()->addDays(30)])->save();

        $items = $this->getJson('/api/v1/properties/'.strtolower($p->public_id))->assertOk()->json('data.furnishing_items');
        $this->assertSame([
            ['key' => 'bed', 'name' => 'Bed', 'name_hi' => 'बेड', 'count' => 1],
            ['key' => 'fan', 'name' => 'Fan', 'name_hi' => 'पंखा', 'count' => 2],
        ], $items);
    }

    public function test_amenity_list_marks_furniture(): void
    {
        $list = collect($this->getJson('/api/v1/amenities')->assertOk()->json('data'))->keyBy('slug');
        $this->assertSame('bed', $list['bed']['furnishing_key']);
        $this->assertSame('ac', $list['air-conditioner']['furnishing_key']);
        $this->assertNull($list['lift']['furnishing_key']);
    }

    public function test_furniture_picked_as_amenity_moves_into_checklist_for_furnished_listing(): void
    {
        $bed = Amenity::where('slug', 'bed')->value('id');
        $lift = Amenity::where('slug', 'lift')->value('id');
        $res = $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload([
            'furnishing_items' => ['fan' => 2], 'amenity_ids' => [$bed, $lift],
        ]))->assertCreated();
        $this->assertSame(['bed' => 1, 'fan' => 2], $res->json('data.furnishing_items'));
        $this->assertEquals([$lift], $res->json('data.amenity_ids'));
    }

    public function test_unfurnished_listing_keeps_furniture_amenities(): void
    {
        $geyser = Amenity::where('slug', 'geyser')->value('id');
        $res = $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload([
            'furnishing' => 'unfurnished', 'amenity_ids' => [$geyser],
        ]))->assertCreated();
        $this->assertEquals([$geyser], $res->json('data.amenity_ids'));
    }

    public function test_public_detail_does_not_show_furniture_twice(): void
    {
        $p = Property::factory()->create(['furnishing' => 'full', 'furnishing_items' => ['bed' => 1]]);
        $p->amenities()->sync(Amenity::whereIn('slug', ['bed', 'lift'])->pluck('id'));
        $p->forceFill(['status' => Property::ACTIVE, 'published_at' => now(), 'expires_at' => now()->addDays(30)])->save();

        $slugs = collect($this->getJson('/api/v1/properties/'.strtolower($p->public_id))->assertOk()->json('data.amenities'))->pluck('slug')->all();
        $this->assertSame(['lift'], $slugs);
    }

    public function test_other_items_saved_trimmed_and_shown(): void
    {
        $id = $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload([
            'furnishing_other' => "  Shoe rack,   mirror\n and iron  ",
        ]))->assertCreated()->assertJsonPath('data.furnishing_other', 'Shoe rack, mirror and iron')->json('data.id');

        $p = Property::sole();
        $p->forceFill(['status' => Property::ACTIVE, 'published_at' => now(), 'expires_at' => now()->addDays(30)])->save();
        app('auth')->forgetGuards();
        $this->getJson("/api/v1/properties/{$id}")->assertOk()->assertJsonPath('data.furnishing_other', 'Shoe rack, mirror and iron');

        // Cleared together with the checklist when the home is unfurnished
        $this->actingAs($this->owner)->patchJson("/api/v1/owner/properties/{$id}", ['furnishing' => 'unfurnished'])
            ->assertOk()->assertJsonPath('data.furnishing_other', null);
    }

    public function test_other_items_reject_contact_details(): void
    {
        foreach (['Call 98390 12345 for more', 'see wa.me/919839012345', 'mail me at ram@gmail.com', 'insta @ramflats'] as $text) {
            $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload(['furnishing_other' => $text]))
                ->assertUnprocessable()->assertJsonValidationErrors('furnishing_other');
        }
        $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload(['furnishing_other' => str_repeat('a', 201)]))
            ->assertUnprocessable()->assertJsonValidationErrors('furnishing_other');
    }

    public function test_title_description_and_rules_reject_contact_details(): void
    {
        foreach (['title' => '2 BHK call 98390 12345', 'description' => 'Nice room near market. WhatsApp 9839012345 for details please.', 'rules' => 'Mail ram@gmail.com before visiting'] as $field => $text) {
            $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload([$field => $text]))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        // Rent and deposit amounts are not phone numbers.
        $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', $this->payload([
            'description' => 'Rent 8500 per month, deposit 17000. Near the main market and bus stand.',
        ]))->assertCreated();
    }

    public function test_old_listing_text_with_numbers_is_hidden_publicly(): void
    {
        $p = Property::factory()->create(['description' => 'Good room. Call 9839012345 anytime for a visit.', 'rules' => 'No smoking']);
        $p->forceFill(['status' => Property::ACTIVE, 'published_at' => now(), 'expires_at' => now()->addDays(30)])->save();
        $d = $this->getJson('/api/v1/properties/'.strtolower($p->public_id))->assertOk()->json('data');
        $this->assertStringNotContainsString('9839012345', $d['description']);
        $this->assertSame('No smoking', $d['rules']);
    }
}
