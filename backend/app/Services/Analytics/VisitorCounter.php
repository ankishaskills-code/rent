<?php

namespace App\Services\Analytics;

use Illuminate\Support\Facades\DB;

/** Counts visitors (website, app, APK downloads) without storing who they are: only a hash of a random id. */
class VisitorCounter
{
    public const CHANNELS = ['web', 'app', 'download'];

    public static function hash(string $id): string
    {
        return substr(hash_hmac('sha256', $id, (string) config('app.key')), 0, 32);
    }

    public function record(string $channel, string $id, ?string $appVersion = null): void
    {
        $h = self::hash($id);
        DB::table('visitor_days')->insertOrIgnore(['day' => today()->toDateString(), 'channel' => $channel, 'visitor' => $h]);

        if ($channel === 'app') {
            $now = now();
            DB::table('app_installs')->upsert(
                [['install' => $h, 'app_version' => $appVersion, 'first_seen_at' => $now, 'last_seen_at' => $now]],
                ['install'], ['app_version', 'last_seen_at'],
            );
        }
    }

    /** Figures for the admin dashboard. */
    public function summary(): array
    {
        $count = fn (string $ch, int $days) => DB::table('visitor_days')->where('channel', $ch)
            ->where('day', '>', today()->subDays($days)->toDateString())->distinct()->count('visitor');
        $daily = DB::table('visitor_days')->where('day', '>', today()->subDays(14)->toDateString())
            ->groupBy('day', 'channel')->selectRaw('day, channel, COUNT(*) n')->get();
        $days = collect(range(13, 0))->map(function ($ago) use ($daily) {
            $d = today()->subDays($ago)->toDateString();
            $row = fn ($ch) => (int) ($daily->first(fn ($r) => substr((string) $r->day, 0, 10) === $d && $r->channel === $ch)?->n ?? 0);

            return ['day' => $d, 'web' => $row('web'), 'app' => $row('app'), 'download' => $row('download')];
        })->values();

        return [
            'web' => ['today' => $count('web', 1), 'last_7_days' => $count('web', 7), 'last_30_days' => $count('web', 30),
                'total' => DB::table('visitor_days')->where('channel', 'web')->distinct()->count('visitor')],
            'app' => ['today' => $count('app', 1), 'last_7_days' => $count('app', 7), 'last_30_days' => $count('app', 30)],
            'installs' => [
                'total' => DB::table('app_installs')->count(),
                'new_7_days' => DB::table('app_installs')->where('first_seen_at', '>=', now()->subDays(7))->count(),
                'active_7_days' => DB::table('app_installs')->where('last_seen_at', '>=', now()->subDays(7))->count(),
            ],
            'downloads' => ['today' => $count('download', 1), 'last_7_days' => $count('download', 7),
                'total' => DB::table('visitor_days')->where('channel', 'download')->count()],
            'daily' => $days,
        ];
    }
}
