<?php

namespace Database\Factories;

use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Property> — for tests only; never seeded as real inventory. */
class PropertyFactory extends Factory
{
    protected $model = Property::class;

    public function definition(): array
    {
        $locality = Locality::where('is_active', true)->inRandomOrder()->first();

        return [
            'user_id' => User::factory()->withRole('owner'),
            'category_id' => PropertyCategory::where('slug', '2-bhk')->value('id'),
            'locality_id' => $locality->id,
            'city_id' => $locality->city_id,
            'title' => '2 BHK flat in '.$locality->name,
            'description' => 'Well ventilated two bedroom home close to market, school and hospital. Water 24x7.',
            'address' => fake()->buildingNumber().', '.$locality->name,
            'rent' => 800000, 'deposit' => 1600000, 'maintenance' => 0,
            'available_from' => now()->addWeek()->toDateString(),
            'furnishing' => 'semi', 'bedrooms' => 2, 'bathrooms' => 2,
            'gender_pref' => 'any', 'tenant_pref' => 'any', 'contact_pref' => 'chat',
            'status' => Property::DRAFT,
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => ['status' => Property::ACTIVE, 'published_at' => now(), 'expires_at' => now()->addDays(60)]);
    }
}
