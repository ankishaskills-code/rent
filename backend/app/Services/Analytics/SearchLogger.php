<?php

namespace App\Services\Analytics;

use App\Models\City;
use App\Models\Locality;
use Illuminate\Support\Facades\DB;

/** Records one row per visitor, per day, per distinct search (filters + result count). Nothing personal. */
class SearchLogger
{
    public const SOURCES = ['web', 'app'];

    public function record(string $source, string $visitorId, array $f, int $results): void
    {
        $city = City::where('slug', $f['city'] ?? '')->first();
        $locality = ($city && ! empty($f['locality'])) ? Locality::where('city_id', $city->id)->where('slug', $f['locality'])->first() : null;
        $q = isset($f['q']) ? mb_substr(trim(mb_strtolower(preg_replace('/\s+/u', ' ', $f['q']))), 0, 60) : null;
        $row = [
            'city_id' => $city?->id,
            'locality_id' => $locality?->id,
            'category' => isset($f['category']) ? mb_substr($f['category'], 0, 60) : null,
            'purpose' => $f['purpose'] ?? null,
            'max_rent' => isset($f['max_rent']) ? (int) $f['max_rent'] : null,
            'q' => $q !== '' ? $q : null,
        ];
        DB::table('search_logs')->insertOrIgnore($row + [
            'day' => today()->toDateString(),
            'source' => $source,
            'visitor' => VisitorCounter::hash($visitorId),
            'signature' => md5(json_encode($row)),
            'results' => max(0, $results),
            'created_at' => now(),
        ]);
    }
}
