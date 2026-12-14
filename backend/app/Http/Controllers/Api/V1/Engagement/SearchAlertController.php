<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Locality;
use App\Models\PropertyCategory;
use App\Models\SearchAlert;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Notify me" alerts: GET/POST /me/alerts, PATCH/DELETE /me/alerts/{id}. */
class SearchAlertController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $alerts = SearchAlert::where('user_id', $request->user()->id)->with('city:id,name,slug')->latest()->get();

        return response()->json(['data' => $alerts->map(fn ($a) => $this->present($a))->values(),
            'meta' => ['max' => SearchAlert::MAX_PER_USER]]);
    }

    public function store(Request $request): JsonResponse
    {
        $f = $request->validate([
            'city' => ['nullable', 'string', 'max:60'],
            'locality' => ['nullable', 'array', 'max:10'], 'locality.*' => ['string', 'max:80'],
            'category' => ['nullable', 'string', 'max:60'],
            'min_rent' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'max_rent' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'max_deposit' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'furnishing' => ['nullable', 'array'], 'furnishing.*' => [Rule::in(['unfurnished', 'semi', 'full'])],
            'bhk' => ['nullable', 'array'], 'bhk.*' => ['integer', 'between:1,4'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'tenant' => ['nullable', Rule::in(['family', 'bachelor'])],
            'food' => ['nullable', 'boolean'],
            'beds_available' => ['nullable', 'boolean'],
            'amenities' => ['nullable', 'array', 'max:15'], 'amenities.*' => ['string', 'max:60'],
            'verified' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $request->user();
        $city = City::active()->where('slug', $f['city'] ?? Setting::get('default_city', 'lakhimpur-kheri'))->firstOrFail();

        // Keep only real filters, in a stable order, so the same search isn't saved twice.
        $filters = collect($f)->only(SearchAlert::FILTER_KEYS)
            ->reject(fn ($v) => $v === null || $v === '' || $v === [] || $v === false)
            ->map(fn ($v) => is_array($v) ? collect($v)->sort()->values()->all() : $v)->sortKeys()->all();
        foreach (['min_rent', 'max_rent', 'max_deposit'] as $k) {
            if (isset($filters[$k])) {
                $filters[$k] = (int) $filters[$k];
            }
        }
        foreach (['food', 'beds_available', 'verified'] as $k) {
            if (isset($filters[$k])) {
                $filters[$k] = (bool) $filters[$k];
            }
        }
        if (isset($filters['bhk'])) {
            $filters['bhk'] = array_map('intval', $filters['bhk']);
        }
        if (! empty($filters['category'])) {
            abort_unless(PropertyCategory::where('slug', $filters['category'])->where('is_active', true)->exists(), 422, 'Unknown property type.');
        }
        if (! empty($filters['locality'])) {
            $known = Locality::where('city_id', $city->id)->whereIn('slug', $filters['locality'])->pluck('slug')->all();
            $filters['locality'] = array_values(array_intersect($filters['locality'], $known));
            if (! $filters['locality']) {
                unset($filters['locality']);
            }
        }
        if (isset($filters['min_rent'], $filters['max_rent']) && $filters['min_rent'] > $filters['max_rent']) {
            abort(422, 'Minimum rent is more than maximum rent.');
        }

        $mine = SearchAlert::where('user_id', $user->id)->get();
        if ($same = $mine->first(fn ($a) => $a->city_id === $city->id && $a->filters == $filters)) {
            if (! $same->is_active) {
                $same->update(['is_active' => true]);
            }

            return response()->json(['data' => $this->present($same->load('city')), 'message' => 'You already have this alert. It is on.']);
        }
        abort_if($mine->count() >= SearchAlert::MAX_PER_USER, 422, 'You can keep up to '.SearchAlert::MAX_PER_USER.' alerts. Delete one to add a new one.');

        $alert = SearchAlert::create(['user_id' => $user->id, 'city_id' => $city->id, 'filters' => $filters,
            'label' => SearchAlert::describe($filters, $city)]);

        return response()->json(['data' => $this->present($alert->load('city')),
            'message' => 'Alert saved. We will notify you when a matching listing goes live.'], 201);
    }

    public function update(Request $request, SearchAlert $alert): JsonResponse
    {
        abort_unless($alert->user_id === $request->user()->id, 404);
        $alert->update($request->validate(['is_active' => ['required', 'boolean']]));

        return response()->json(['data' => $this->present($alert->load('city'))]);
    }

    public function destroy(Request $request, SearchAlert $alert): JsonResponse
    {
        abort_unless($alert->user_id === $request->user()->id, 404);
        $alert->delete();

        return response()->json(['message' => 'Alert deleted.']);
    }

    private function present(SearchAlert $a): array
    {
        return ['id' => $a->id, 'label' => $a->label, 'filters' => $a->filters, 'city' => $a->city?->only(['name', 'slug']),
            'is_active' => $a->is_active, 'sent_count' => $a->sent_count, 'last_sent_at' => $a->last_sent_at, 'created_at' => $a->created_at];
    }
}
