<?php

namespace Database\Seeders;

use App\Models\Amenity;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AmenitySeeder extends Seeder
{
    private const AMENITIES = [
        'room' => ['Air Conditioner', 'Cooler', 'Geyser', 'Wardrobe', 'Bed', 'Study Table', 'Attached Bathroom', 'Balcony'],
        'kitchen' => ['Modular Kitchen', 'Refrigerator', 'Microwave', 'RO Water', 'Gas Connection', 'Meals Included'],
        'building' => ['Lift', 'Power Backup', 'Covered Parking', 'Gym', 'Garden', 'Housekeeping', 'Laundry', 'Wi-Fi'],
        'safety' => ['CCTV', 'Security Guard', 'Gated Society', 'Fire Safety', 'Biometric Entry', 'Warden'],
        'general' => ['TV', 'Washing Machine', 'Inverter', 'Pet Friendly', 'Near Metro', 'Near Market'],
    ];

    public function run(): void
    {
        foreach (self::AMENITIES as $group => $names) {
            foreach ($names as $i => $name) {
                Amenity::updateOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'name_hi' => \App\Support\HindiNames::AMENITIES[Str::slug($name)] ?? null, 'group' => $group, 'sort' => $i, 'is_active' => true]);
            }
        }
    }
}
