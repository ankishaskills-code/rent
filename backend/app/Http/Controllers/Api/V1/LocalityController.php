<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Locality;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LocalityController extends Controller
{
    /** GET /cities/{citySlug}/localities?q= — approved localities (popular first); `q` filters for autocomplete. */
    public function index(Request $request, string $citySlug): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:60']]);
        $city = City::active()->where('slug', $citySlug)->firstOrFail();
        $cols = ['id', 'city_id', 'name', 'name_hi', 'slug', 'pincode', 'lat', 'lng', 'is_popular'];

        if ($q = trim((string) $request->query('q'))) {
            $like = '%'.addcslashes($q, '%_\\').'%';

            return response()->json(['data' => $city->localities()->active()
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('name_hi', 'like', $like))
                ->orderByDesc('is_popular')->orderBy('name')->limit(20)->get($cols)]);
        }

        return response()->json(['data' => Cache::remember("meta.localities.{$city->id}", 600, fn () => $city->localities()
            ->active()->orderByDesc('is_popular')->orderBy('name')->get($cols)->toArray())]);
    }

    /**
     * POST /cities/{citySlug}/localities — owner suggests a missing locality.
     * Returns the existing one if the name already exists; otherwise creates it pending admin approval.
     */
    public function store(Request $request, string $citySlug): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[\pL\pM\d .\'\-]+$/u'],
            'name_hi' => ['nullable', 'string', 'max:60', 'regex:/^[\pL\pM\d .\'\-]+$/u'],
        ]);
        $city = City::active()->where('slug', $citySlug)->firstOrFail();

        $name = Str::title(preg_replace('/\s+/', ' ', trim($data['name'])));
        $slug = Str::slug($name);
        abort_if($slug === '', 422, 'Enter a valid locality name.');

        $existing = $city->localities()->where('slug', $slug)->first();
        if ($existing) {
            return response()->json(['data' => $this->present($existing), 'created' => false]);
        }

        $user = $request->user();
        $today = Locality::where('created_by', $user->id)->where('created_at', '>=', now()->subDay())->count();
        abort_if($today >= 5, 429, 'You can add up to 5 new localities per day.');

        $locality = $city->localities()->create([
            'name' => $name,
            'name_hi' => $data['name_hi'] ?? null,
            'slug' => $slug,
            'is_active' => false,      // hidden from public lists until approved
            'is_popular' => false,
            'source' => 'user',
            'created_by' => $user->id,
        ]);
        AuditLogger::log('locality.suggested', $locality, null, ['name' => $name, 'city' => $city->slug]);

        return response()->json(['data' => $this->present($locality), 'created' => true], 201);
    }

    private function present(Locality $l): array
    {
        return $l->only(['id', 'city_id', 'name', 'name_hi', 'slug']) + [
            'status' => $l->is_active ? 'approved' : 'pending_approval',
        ];
    }
}
