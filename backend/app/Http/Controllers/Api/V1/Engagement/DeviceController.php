<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use App\Notifications\ActivityNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DeviceController extends Controller
{
    /** POST /devices — register this phone for push. A token moves to whoever registers it last. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255'], 'platform' => ['required', Rule::in(['android', 'ios', 'web'])]]);
        DB::transaction(function () use ($request, $data) {
            DeviceToken::where('token', $data['token'])->where('user_id', '!=', $request->user()->id)->delete();
            $t = DeviceToken::firstOrNew(['token' => $data['token']]);
            $t->user_id = $request->user()->id;
            $t->fill(['platform' => $data['platform'], 'last_used_at' => now()])->save();
            // Keep at most 10 devices per user.
            $keep = DeviceToken::where('user_id', $request->user()->id)->latest('last_used_at')->limit(10)->pluck('id');
            DeviceToken::where('user_id', $request->user()->id)->whereNotIn('id', $keep)->delete();
        });

        return response()->json(['registered' => true]);
    }

    /** DELETE /devices — { token } call before logging out on the device. */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255']]);
        DeviceToken::where('user_id', $request->user()->id)->where('token', $data['token'])->delete();

        return response()->json(['registered' => false]);
    }

    /** GET /me/notification-preferences */
    public function preferences(Request $request): JsonResponse
    {
        $off = DB::table('notification_preferences')->where('user_id', $request->user()->id)->where('enabled', false)
            ->get(['event', 'channel'])->map(fn ($r) => "{$r->event}.{$r->channel}")->all();

        return response()->json(['data' => collect(ActivityNotification::EVENTS)->map(fn ($e) => [
            'event' => $e, 'push' => ! in_array("{$e}.push", $off, true),
        ])->values()]);
    }

    /** PUT /me/notification-preferences — { event, channel: push, enabled } */
    public function updatePreference(Request $request): JsonResponse
    {
        $data = $request->validate(['event' => ['required', Rule::in(ActivityNotification::EVENTS)], 'channel' => ['required', Rule::in(['push'])], 'enabled' => ['required', 'boolean']]);
        DB::table('notification_preferences')->updateOrInsert(
            ['user_id' => $request->user()->id, 'event' => $data['event'], 'channel' => $data['channel']],
            ['enabled' => $data['enabled'], 'updated_at' => now(), 'created_at' => now()],
        );

        return $this->preferences($request);
    }
}
