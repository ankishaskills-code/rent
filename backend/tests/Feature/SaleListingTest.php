<?php

namespace Tests\Feature;

use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use Tests\TestCase;

/** Property dealers post plots, shops, land and buildings — for sale or for rent. */
class SaleListingTest extends TestCase
{
    private function payload(array $over = []): array
    {
        return array_merge([
            'category_id' => PropertyCategory::where('slug', 'residential-plot')->value('id'),
            'locality_id' => Locality::where('slug', 'kashi-nagar')->value('id'),
            'title' => '1000 sq ft residential plot near main road',
            'purpose' => 'sale', 'rent' => 250000000, 'area_sqft' => 1000, // ₹25 lakh
        ], $over);
    }

    public function test_dealer_posts_a_plot_for_sale_and_buyers_can_find_it(): void
    {
        $dealer = User::factory()->withRole('agent')->create();
        $id = $this->actingAs($dealer)->postJson('/api/v1/owner/properties', $this->payload(['deposit' => 5000000, 'advance_months' => 2]))
            ->assertCreated()->assertJsonPath('data.purpose', 'sale')->assertJsonPath('data.rent', 250000000)
            ->assertJsonPath('data.deposit', 0)->assertJsonPath('data.advance_months', 0)
            ->assertJsonPath('data.category.sale', true)->json('data.id');

        // Editing the price later keeps the sale limits.
        $this->actingAs($dealer)->patchJson("/api/v1/owner/properties/{$id}", ['rent' => 300000000])->assertOk();

        Property::sole()->forceFill(['status' => Property::ACTIVE, 'published_at' => now(), 'expires_at' => now()->addDays(30), 'description' => str_repeat('Good plot. ', 5)])->save();
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/properties?city=lakhimpur-kheri&category=property')->assertOk()
            ->assertJsonPath('data.0.purpose', 'sale')->assertJsonPath('data.0.rent', 300000000);
        $this->getJson('/api/v1/properties?city=lakhimpur-kheri&purpose=sale')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/properties?city=lakhimpur-kheri&purpose=rent')->assertJsonCount(0, 'data');
    }

    public function test_price_limits_and_sale_only_for_property_types(): void
    {
        $dealer = User::factory()->withRole('agent')->create();
        $this->actingAs($dealer)->postJson('/api/v1/owner/properties', $this->payload(['rent' => 500000]))   // ₹5,000
            ->assertUnprocessable()->assertJsonPath('errors.rent.0', 'Price must be between ₹10,000 and ₹500 crore.');
        // The same plot for rent uses the monthly-rent limits.
        $this->actingAs($dealer)->postJson('/api/v1/owner/properties', $this->payload(['purpose' => 'rent', 'rent' => 800000]))
            ->assertCreated()->assertJsonPath('data.purpose', 'rent');

        // A home can't be "for sale": the sale price limits don't apply and it stays a rental.
        $owner = User::factory()->withRole('owner')->create();
        $this->actingAs($owner)->postJson('/api/v1/owner/properties', $this->payload([
            'category_id' => PropertyCategory::where('slug', '2-bhk')->value('id'), 'title' => '2 BHK house for families here', 'rent' => 250000000,
        ]))->assertUnprocessable()->assertJsonValidationErrors('rent');
        $this->actingAs($owner)->postJson('/api/v1/owner/properties', $this->payload([
            'category_id' => PropertyCategory::where('slug', '2-bhk')->value('id'), 'title' => '2 BHK house for families here', 'rent' => 900000,
        ]))->assertCreated()->assertJsonPath('data.purpose', 'rent');
    }

    public function test_coliving_is_switched_off_and_plots_are_offered(): void
    {
        $slugs = collect($this->getJson('/api/v1/categories')->assertOk()->json('data'))->pluck('slug');
        $this->assertContains('property', $slugs);
        $this->assertNotContains('coliving', $slugs);
    }
}
