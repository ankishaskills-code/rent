<?php

namespace App\Services\Devices;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Links accounts to the phones they use, so free allowances (free listings) are counted per phone,
 * not per mobile number. The app sends its Android ID in X-Device-Id; we store only a keyed hash of it.
 * The website has no reliable phone ID, so web-only accounts are not linked.
 */
class DeviceLinks
{
    public const HEADER = 'X-Device-Id';

    /** Keyed hash of the device ID in the request, or null when absent or malformed. */
    public static function hashFrom(Request $request): ?string
    {
        $raw = trim((string) $request->header(self::HEADER, ''));
        if (! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $raw)) {
            return null;
        }

        return hash_hmac('sha256', strtolower($raw), (string) config('app.key'));
    }

    /** Records that this user used this phone (at most one write per user+phone per day). */
    public static function record(User $user, Request $request): void
    {
        $hash = self::hashFrom($request);
        if (! $hash) {
            return;
        }
        $key = "device:seen:{$user->id}:{$hash}";
        if (Cache::has($key)) {
            return;
        }
        $now = now();
        DB::table('user_devices')->upsert(
            [['user_id' => $user->id, 'device_hash' => $hash, 'first_seen_at' => $now, 'last_seen_at' => $now]],
            ['user_id', 'device_hash'],
            ['last_seen_at'],
        );
        Cache::put($key, true, now()->addDay());
    }

    /** IDs of this user and every other account seen on any of the same phones. */
    public static function sharedUserIds(User $user): array
    {
        $ids = DB::table('user_devices as a')
            ->join('user_devices as b', 'a.device_hash', '=', 'b.device_hash')
            ->where('a.user_id', $user->id)
            ->distinct()->pluck('b.user_id')->all();

        return array_values(array_unique([...$ids, $user->id]));
    }

    /** Other accounts seen on the same phones (for the admin panel). */
    public static function otherAccounts(User $user)
    {
        $ids = array_diff(self::sharedUserIds($user), [$user->id]);

        return $ids ? User::withTrashed()->whereIn('id', $ids)->get(['id', 'name', 'phone', 'status', 'created_at', 'deleted_at']) : collect();
    }
}
