<?php

namespace App\Services\Engagement;

use App\Models\Property;
use Illuminate\Support\Facades\DB;

/** Increments a listing's lifetime counter and today's analytics row atomically. */
class PropertyStats
{
    private const COLUMNS = [
        'views' => 'views_count', 'saves' => 'saves_count', 'enquiries' => 'enquiries_count',
        'contact_reveals' => 'contact_reveals_count', 'visit_requests' => null,
    ];

    public static function bump(Property|int $property, string $metric, int $by = 1): void
    {
        $id = $property instanceof Property ? $property->id : $property;
        $total = self::COLUMNS[$metric];

        // toBase(): counters must not touch updated_at ("recently updated" sort, sitemap lastmod).
        DB::transaction(function () use ($id, $metric, $total, $by) {
            if ($total) {
                $by >= 0
                    ? Property::whereKey($id)->toBase()->increment($total, $by)
                    : Property::whereKey($id)->where($total, '>', 0)->toBase()->decrement($total, -$by);
            }
            if ($by > 0) {
                DB::statement(
                    "INSERT INTO property_daily_stats (property_id, date, {$metric}) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE {$metric} = {$metric} + VALUES({$metric})",
                    [$id, now()->toDateString(), $by],
                );
            }
        });
    }
}
