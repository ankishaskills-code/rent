<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Locality;
use App\Models\State;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Launch city. Change LAUNCH_* below (or add cities from the admin panel) to launch elsewhere.
 * Localities are names only; coordinates/pincodes should be filled in by admins with verified data.
 */
class LocationSeeder extends Seeder
{
    private const STATE = ['name' => 'Uttar Pradesh', 'code' => 'UP'];

    private const CITY = ['name' => 'Lucknow', 'name_hi' => 'लखनऊ', 'lat' => 26.8467, 'lng' => 80.9462];

    private const LOCALITIES = [
        // name => popular
        'Gomti Nagar' => true, 'Gomti Nagar Extension' => true, 'Indira Nagar' => true, 'Hazratganj' => true,
        'Aliganj' => true, 'Alambagh' => true, 'Mahanagar' => true, 'Jankipuram' => true, 'Vikas Nagar' => false,
        'Chinhat' => false, 'Ashiyana' => false, 'Rajajipuram' => false, 'Kapoorthala' => false, 'Charbagh' => false,
        'Vibhuti Khand' => true, 'Sushant Golf City' => false, 'Telibagh' => false, 'Nishatganj' => false,
        'Aminabad' => false, 'Chowk' => false, 'Faizabad Road' => false, 'Sitapur Road' => false,
    ];

    public function run(): void
    {
        $state = State::updateOrCreate(['slug' => Str::slug(self::STATE['name'])], self::STATE);

        $city = City::updateOrCreate(['slug' => Str::slug(self::CITY['name'])], self::CITY + [
            'state_id' => $state->id, 'is_active' => true, 'is_launched' => true,
        ]);

        foreach (self::LOCALITIES as $name => $popular) {
            Locality::updateOrCreate(
                ['city_id' => $city->id, 'slug' => Str::slug($name)],
                ['name' => $name, 'is_popular' => $popular, 'is_active' => true],
            );
        }
    }
}
