<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Analytics\SearchLogger;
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

    /** POST /track/search — the website and the app report a search once (filters and how many results). */
    public function search(Request $request, SearchLogger $logger): Response
    {
        $data = $request->validate([
            'source' => ['required', Rule::in(SearchLogger::SOURCES)],
            'id' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'results' => ['required', 'integer', 'min:0', 'max:100000'],
            'city' => ['nullable', 'string', 'max:60'],
            'locality' => ['nullable', 'string', 'max:80'],
            'category' => ['nullable', 'string', 'max:200', 'regex:/^[a-z0-9,-]+$/'],
            'purpose' => ['nullable', Rule::in(\App\Models\Property::PURPOSES)],
            'max_rent' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $logger->record($data['source'], $data['id'], $data, (int) $data['results']);

        return response()->noContent();
    }
}
