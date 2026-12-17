<?php

namespace Database\Seeders;

use App\Models\PropertyCategory;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * field_schema: 'required' fields must be filled for that category; 'hidden' fields are not shown.
     * Everything else in the listing form is optional.
     */
    private const SCHEMAS = [
        'home' => ['required' => ['bedrooms', 'bathrooms', 'furnishing', 'deposit'], 'hidden' => ['food_available']],
        'flat' => ['required' => ['bedrooms', 'bathrooms', 'furnishing', 'floor'], 'hidden' => []],
        'room' => ['required' => ['furnishing', 'gender_pref'], 'hidden' => ['bedrooms']],
        'pg' => ['required' => ['gender_pref', 'food_available'], 'hidden' => ['bedrooms', 'tenant_pref'], 'has_rooms' => true],
        'hostel' => ['required' => ['gender_pref', 'food_available'], 'hidden' => ['bedrooms', 'tenant_pref'], 'has_rooms' => true],
        'coliving' => ['required' => ['gender_pref', 'furnishing'], 'hidden' => ['tenant_pref'], 'has_rooms' => true],
        'roommate' => ['required' => ['gender_pref'], 'hidden' => ['tenant_pref'], 'roommate' => true],
        // Posted by property dealers: for sale or for rent (listing "purpose"). Size matters, food / tenant type don't.
        'property' => ['required' => ['area_sqft'], 'hidden' => ['food_available', 'tenant_pref', 'furnishing'], 'sale' => true],
    ];

    /** Groups no longer offered: kept in the table (old links keep working) but switched off. */
    private const RETIRED = ['coliving'];

    private const TREE = [
        ['home', 'Home', 'घर', 'home', [
            ['1 BHK', '1-bhk'], ['2 BHK', '2-bhk'], ['3 BHK', '3-bhk'], ['4 BHK', '4-bhk'],
            ['Independent House', 'independent-house'], ['Villa', 'villa'],
        ]],
        ['flat', 'Flat', 'फ्लैट', 'apartment', [['Single Flat', 'single-flat'], ['Shared Flat', 'shared-flat']]],
        ['room', 'Room', 'कमरा', 'bed', [
            ['Single Room', 'single-room'], ['Double Sharing', 'double-sharing-room'],
            ['Triple Sharing', 'triple-sharing-room'], ['Multiple Sharing', 'multiple-sharing-room'],
        ]],
        ['pg', 'PG', 'पीजी', 'building', [
            ['Boys PG', 'boys-pg'], ['Girls PG', 'girls-pg'], ['Co-living PG', 'coliving-pg'],
            ['Working Professionals PG', 'working-professionals-pg'], ['Student PG', 'student-pg'],
        ]],
        ['hostel', 'Hostel', 'हॉस्टल', 'hostel', [['Boys Hostel', 'boys-hostel'], ['Girls Hostel', 'girls-hostel']]],
        ['coliving', 'Co-living', 'को-लिविंग', 'users', [['Co-living Space', 'coliving-space']]],
        ['roommate', 'Roommate', 'रूममेट', 'user-plus', [
            ['Find Male Roommate', 'male-roommate'], ['Find Female Roommate', 'female-roommate'],
            ['Find Any Compatible Roommate', 'any-roommate'],
        ]],
        ['property', 'Property / Plot', 'प्रॉपर्टी / प्लॉट', 'map', [
            ['Residential Plot', 'residential-plot'], ['Commercial Plot', 'commercial-plot'], ['Agricultural Land', 'agricultural-land'],
            ['House / Building', 'house-building'], ['Shop / Showroom', 'shop-showroom'], ['Office Space', 'office-space'],
            ['Warehouse / Godown', 'warehouse-godown'],
        ]],
    ];

    public function run(): void
    {
        foreach (self::TREE as $i => [$group, $name, $nameHi, $icon, $children]) {
            $parent = PropertyCategory::updateOrCreate(['slug' => $group], [
                'group' => $group, 'name' => $name, 'name_hi' => $nameHi, 'icon' => $icon,
                'field_schema' => self::SCHEMAS[$group], 'sort' => $i, 'is_active' => ! in_array($group, self::RETIRED, true),
            ]);

            foreach ($children as $j => [$childName, $slug]) {
                PropertyCategory::updateOrCreate(['slug' => $slug], [
                    'parent_id' => $parent->id, 'group' => $group, 'name' => $childName, 'name_hi' => \App\Support\HindiNames::CATEGORIES[$slug] ?? null,
                    'field_schema' => self::SCHEMAS[$group], 'sort' => $j, 'is_active' => ! in_array($group, self::RETIRED, true),
                ]);
            }
        }
    }
}
