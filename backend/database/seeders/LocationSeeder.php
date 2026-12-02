<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Locality;
use App\Models\State;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Launch city: Lakhimpur Kheri (Uttar Pradesh). More cities can be added from the admin panel later.
 *
 * Localities below are the district's tehsil / town names, which are well established.
 * Further mohallas are added dynamically: owners can suggest one while listing (pending admin approval),
 * and admins can add them directly. We do not invent locality names.
 * Coordinates are approximate city-centre values; refine per locality later.
 */
class LocationSeeder extends Seeder
{
    private const STATE = ['name' => 'Uttar Pradesh', 'code' => 'UP'];

    private const CITY = ['name' => 'Lakhimpur Kheri', 'name_hi' => 'लखीमपुर खीरी', 'lat' => 27.9479, 'lng' => 80.7820];

    private const LOCALITIES = [
        // name => [name_hi, popular]
        // Mohallas / colonies in Lakhimpur city (provided by the founder)
        'Kashi Nagar' => ['काशी नगर', true],
        'Bahadur Nagar' => ['बहादुर नगर', true],
        'Bajpai Colony' => ['बाजपेई कॉलोनी', true],
        // District towns / tehsils
        'Lakhimpur City' => ['लखीमपुर शहर', true],
        'Kheri' => ['खीरी', true],
        'Oel' => ['ओयल', false],
        'Gola Gokarannath' => ['गोला गोकर्णनाथ', true],
        'Mohammadi' => ['मोहम्मदी', false],
        'Mitauli' => ['मितौली', false],
        'Palia Kalan' => ['पलिया कलां', false],
        'Nighasan' => ['निघासन', false],
        'Dhaurahra' => ['धौरहरा', false],
    ];

    public function run(): void
    {
        $state = State::updateOrCreate(['slug' => Str::slug(self::STATE['name'])], self::STATE);

        $city = City::updateOrCreate(['slug' => Str::slug(self::CITY['name'])], self::CITY + [
            'state_id' => $state->id, 'is_active' => true, 'is_launched' => true,
        ]);

        foreach (self::LOCALITIES as $name => [$nameHi, $popular]) {
            Locality::updateOrCreate(
                ['city_id' => $city->id, 'slug' => Str::slug($name)],
                ['name' => $name, 'name_hi' => $nameHi, 'is_popular' => $popular, 'is_active' => true, 'source' => 'seed', 'approved_at' => now()],
            );
        }
    }
}
