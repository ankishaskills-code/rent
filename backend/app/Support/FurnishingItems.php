<?php

namespace App\Support;

/**
 * Items an owner can tick for a semi-furnished / furnished listing.
 * Stored on properties.furnishing_items as {key: count}. "countable" items can have 1–20; others are always 1.
 * Keep keys stable: they are stored in the database and used by the website and app.
 */
final class FurnishingItems
{
    public const MAX_COUNT = 20;

    /** key => [English, Hindi, countable] — order is the display order. */
    public const ITEMS = [
        'bed' => ['Bed', 'बेड', true],
        'wardrobe' => ['Wardrobe', 'अलमारी', true],
        'fan' => ['Fan', 'पंखा', true],
        'light' => ['Light', 'लाइट', true],
        'ac' => ['AC', 'एसी', true],
        'cooler' => ['Cooler', 'कूलर', true],
        'geyser' => ['Geyser', 'गीज़र', true],
        'tv' => ['TV', 'टीवी', true],
        'sofa' => ['Sofa', 'सोफ़ा', true],
        'study_table' => ['Study table', 'स्टडी टेबल', true],
        'dining_table' => ['Dining table', 'डाइनिंग टेबल', false],
        'fridge' => ['Fridge', 'फ्रिज', false],
        'washing_machine' => ['Washing machine', 'वॉशिंग मशीन', false],
        'microwave' => ['Microwave', 'माइक्रोवेव', false],
        'water_purifier' => ['Water purifier (RO)', 'वाटर प्यूरीफायर (RO)', false],
        'gas_stove' => ['Gas stove', 'गैस चूल्हा', false],
        'chimney' => ['Kitchen chimney', 'किचन चिमनी', false],
        'modular_kitchen' => ['Modular kitchen', 'मॉड्यूलर किचन', false],
        'curtains' => ['Curtains', 'पर्दे', false],
        'inverter' => ['Inverter', 'इन्वर्टर', false],
    ];

    /**
     * Amenities that are really furniture or appliances (amenity slug => item key). For a semi / fully
     * furnished listing these belong in the furnishing checklist, so the amenity pickers hide them.
     */
    public const AMENITY_KEYS = [
        'bed' => 'bed', 'wardrobe' => 'wardrobe', 'study-table' => 'study_table', 'air-conditioner' => 'ac',
        'cooler' => 'cooler', 'geyser' => 'geyser', 'tv' => 'tv', 'refrigerator' => 'fridge',
        'microwave' => 'microwave', 'washing-machine' => 'washing_machine', 'ro-water' => 'water_purifier',
        'modular-kitchen' => 'modular_kitchen', 'inverter' => 'inverter',
    ];

    /** For /config: the list the website and app build the checklist from. */
    public static function catalog(): array
    {
        return collect(self::ITEMS)->map(fn ($v, $k) => ['key' => $k, 'name' => $v[0], 'name_hi' => $v[1], 'countable' => $v[2]])->values()->all();
    }

    /** Validates a submitted {key: count} map; returns an error message or null. */
    public static function error(mixed $value): ?string
    {
        if (! is_array($value)) {
            return 'Furnishing details must be a list of items.';
        }
        foreach ($value as $key => $count) {
            if (! is_string($key) || ! isset(self::ITEMS[$key])) {
                return 'Unknown furnishing item.';
            }
            if (! is_int($count) && ! (is_string($count) && ctype_digit($count))) {
                return 'Item counts must be whole numbers.';
            }
            if ((int) $count < 0 || (int) $count > self::MAX_COUNT) {
                return 'Item counts must be between 1 and '.self::MAX_COUNT.'.';
            }
        }

        return null;
    }

    /** Cleans a validated map: drops zero counts, caps non-countable items at 1, sorts by display order. Empty → null. */
    public static function normalize(?array $value): ?array
    {
        if (! $value) {
            return null;
        }
        $out = [];
        foreach (self::ITEMS as $key => [, , $countable]) {
            $n = (int) ($value[$key] ?? 0);
            if ($n > 0) {
                $out[$key] = $countable ? min($n, self::MAX_COUNT) : 1;
            }
        }

        return $out ?: null;
    }

    /** For the public listing page: [{key, name, name_hi, count}] in display order. */
    public static function present(?array $value): array
    {
        return collect(self::normalize($value) ?? [])->map(fn ($n, $k) => [
            'key' => $k, 'name' => self::ITEMS[$k][0], 'name_hi' => self::ITEMS[$k][1], 'count' => $n,
        ])->values()->all();
    }
}
