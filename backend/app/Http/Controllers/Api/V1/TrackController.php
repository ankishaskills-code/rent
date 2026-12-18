<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Analytics\VisitorCounter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** POST /track — the website, the app and the APK download send one anonymous ping a day. */
class TrackController extends Controller
{
    public function __invoke(Request $request, VisitorCounter $counter): Response
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(VisitorCounter::CHANNELS)],
            'id' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'app_version' => ['nullable', 'string', 'max:20', 'regex:/^[0-9][0-9A-Za-z.+-]*$/'],
        ]);
        $counter->record($data['channel'], $data['id'], $data['channel'] === 'app' ? ($data['app_version'] ?? null) : null);

        return response()->noContent();
    }
}
