<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * What a listing photo shows ("Bedroom", "Kitchen"…). Stored on property_media.room_type; "other" can carry a
 * short caption typed by the owner. Keep keys stable: the website and app use them.
 */
final class PhotoLabels
{
    public const CAPTION_MAX = 30;

    /** key => [English, Hindi] — order is the order of the buttons. */
    public const ROOMS = [
        'bedroom' => ['Bedroom', 'बेडरूम'],
        'kitchen' => ['Kitchen', 'किचन'],
        'bathroom' => ['Bathroom', 'बाथरूम'],
        'living' => ['Hall / Living room', 'हॉल'],
        'balcony' => ['Balcony', 'बालकनी'],
        'dining' => ['Dining', 'डाइनिंग'],
        'study' => ['Study room', 'स्टडी रूम'],
        'exterior' => ['Building / Outside', 'बिल्डिंग / बाहर'],
        'parking' => ['Parking', 'पार्किंग'],
        'terrace' => ['Terrace / Roof', 'छत'],
        'other' => ['Other', 'अन्य'],
    ];

    /** For /config. */
    public static function catalog(): array
    {
        return collect(self::ROOMS)->map(fn ($v, $k) => ['key' => $k, 'name' => $v[0], 'name_hi' => $v[1]])->values()->all();
    }

    /**
     * Display labels for a listing's photos, in the given order. Repeated rooms get numbers
     * ("Bedroom 1", "Bedroom 2"); "other" shows the owner's caption. Photos without a label get null.
     *
     * @param  Collection<int, \App\Models\PropertyMedia>  $photos
     * @return array<int, array{name: string, name_hi: string}|null> media id => label
     */
    public static function labels(Collection $photos): array
    {
        $totals = $photos->whereNotNull('room_type')->where('room_type', '!=', 'other')->countBy('room_type');
        $seen = [];
        $out = [];
        foreach ($photos as $m) {
            $key = $m->room_type;
            if (! $key || ! isset(self::ROOMS[$key])) {
                $out[$m->id] = null;

                continue;
            }
            if ($key === 'other') {
                $text = $m->caption ?: self::ROOMS['other'][0];
                $out[$m->id] = ['name' => $text, 'name_hi' => $m->caption ?: self::ROOMS['other'][1]];

                continue;
            }
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $n = ($totals[$key] ?? 0) > 1 ? ' '.$seen[$key] : '';
            $out[$m->id] = ['name' => self::ROOMS[$key][0].$n, 'name_hi' => self::ROOMS[$key][1].$n];
        }

        return $out;
    }
}
