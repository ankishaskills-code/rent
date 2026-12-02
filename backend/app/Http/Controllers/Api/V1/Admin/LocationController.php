<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Locality;
use App\Models\Property;
use App\Models\State;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** States, cities, localities (locations.manage), incl. approving owner-suggested mohallas. */
class LocationController extends Controller
{
    public function cities(): JsonResponse
    {
        return response()->json(['data' => City::with('state:id,name')->withCount('localities')->orderBy('sort')->orderBy('name')->get()]);
    }

    public function storeCity(Request $request): JsonResponse
    {
        $data = $request->validate([
            'state' => ['required', 'string', 'max:60'], 'name' => ['required', 'string', 'max:80'], 'name_hi' => ['nullable', 'string', 'max:80'],
            'lat' => ['nullable', 'numeric', 'between:6,38'], 'lng' => ['nullable', 'numeric', 'between:68,98'],
            'is_launched' => ['sometimes', 'boolean'],
        ]);
        $slug = Str::slug($data['name']);
        abort_if(City::where('slug', $slug)->exists(), 422, 'City already exists.');
        $state = State::firstOrCreate(['slug' => Str::slug($data['state'])], ['name' => $data['state']]);
        $city = City::create(['state_id' => $state->id, 'slug' => $slug, 'is_active' => true] + collect($data)->except('state')->all());
        AuditLogger::log('city.created', $city);
        $this->bust($city->id);

        return response()->json(['data' => $city], 201);
    }

    public function updateCity(Request $request, City $city): JsonResponse
    {
        $data = $request->validate(['name_hi' => ['sometimes', 'nullable', 'string', 'max:80'], 'is_active' => ['sometimes', 'boolean'],
            'is_launched' => ['sometimes', 'boolean'], 'sort' => ['sometimes', 'integer'],
            'lat' => ['sometimes', 'nullable', 'numeric', 'between:6,38'], 'lng' => ['sometimes', 'nullable', 'numeric', 'between:68,98']]);
        $city->update($data);
        AuditLogger::log('city.updated', $city, null, $data);
        $this->bust($city->id);

        return response()->json(['data' => $city]);
    }

    /** GET /admin/localities?city=&status=pending|active|inactive&q= */
    public function localities(Request $request): JsonResponse
    {
        $f = $request->validate(['city' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(['pending', 'active', 'inactive'])], 'q' => ['nullable', 'string', 'max:60']]);
        $q = Locality::with('city:id,name')->withCount(['properties' => fn ($q) => $q->withTrashed()])
            ->when($f['city'] ?? null, fn ($q, $c) => $q->where('city_id', $c))
            ->when(($f['status'] ?? null) === 'pending', fn ($q) => $q->where('source', 'user')->whereNull('approved_at')->where('is_active', false))
            ->when(($f['status'] ?? null) === 'active', fn ($q) => $q->where('is_active', true))
            ->when(($f['status'] ?? null) === 'inactive', fn ($q) => $q->where('is_active', false)->where(fn ($w) => $w->where('source', '!=', 'user')->orWhereNotNull('approved_at')))
            ->when($f['q'] ?? null, fn ($q, $t) => $q->where('name', 'like', '%'.addcslashes($t, '%_\\').'%'));

        return response()->json(['data' => $q->orderBy('name')->paginate(50)]);
    }

    public function storeLocality(Request $request): JsonResponse
    {
        $data = $request->validate(['city_id' => ['required', 'exists:cities,id'], 'name' => ['required', 'string', 'max:80'],
            'name_hi' => ['nullable', 'string', 'max:80'], 'pincode' => ['nullable', 'digits:6'], 'is_popular' => ['sometimes', 'boolean'],
            'lat' => ['nullable', 'numeric', 'between:6,38'], 'lng' => ['nullable', 'numeric', 'between:68,98']]);
        $slug = Str::slug($data['name']);
        abort_if(Locality::where('city_id', $data['city_id'])->where('slug', $slug)->exists(), 422, 'Locality already exists in this city.');
        $l = Locality::create($data + ['slug' => $slug, 'is_active' => true, 'source' => 'admin', 'approved_at' => now()]);
        AuditLogger::log('locality.created', $l);
        $this->bust($l->city_id);

        return response()->json(['data' => $l], 201);
    }

    public function updateLocality(Request $request, Locality $locality): JsonResponse
    {
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:80'], 'name_hi' => ['sometimes', 'nullable', 'string', 'max:80'],
            'pincode' => ['sometimes', 'nullable', 'digits:6'], 'is_popular' => ['sometimes', 'boolean'], 'is_active' => ['sometimes', 'boolean'],
            'lat' => ['sometimes', 'nullable', 'numeric', 'between:6,38'], 'lng' => ['sometimes', 'nullable', 'numeric', 'between:68,98']]);
        if (($data['is_active'] ?? false) && ! $locality->approved_at) {
            $data['approved_at'] = now(); // activating a suggestion approves it
        }
        $before = $locality->only(array_keys($data));
        $locality->update($data);
        AuditLogger::log('locality.updated', $locality, $before, $data);
        $this->bust($locality->city_id);

        return response()->json(['data' => $locality]);
    }

    /** POST /admin/localities/{locality}/approve */
    public function approve(Locality $locality): JsonResponse
    {
        $locality->update(['is_active' => true, 'approved_at' => now()]);
        AuditLogger::log('locality.approved', $locality);
        $this->bust($locality->city_id);

        return response()->json(['data' => $locality]);
    }

    /** POST /admin/localities/{locality}/merge — { into_id } fold a duplicate/misspelt suggestion into an existing locality. */
    public function merge(Request $request, Locality $locality): JsonResponse
    {
        $into = Locality::where('city_id', $locality->city_id)->whereKeyNot($locality->id)
            ->findOrFail($request->validate(['into_id' => ['required', 'integer']])['into_id']);

        DB::transaction(function () use ($locality, $into) {
            Property::withTrashed()->where('locality_id', $locality->id)->update(['locality_id' => $into->id]);
            // MySQL can't update a table it selects from in a subquery, so read the ids first.
            $alreadyInTarget = DB::table('roommate_preferred_localities')->where('locality_id', $into->id)->pluck('roommate_profile_id');
            DB::table('roommate_preferred_localities')->where('locality_id', $locality->id)
                ->whereNotIn('roommate_profile_id', $alreadyInTarget)
                ->update(['locality_id' => $into->id]);
            DB::table('roommate_preferred_localities')->where('locality_id', $locality->id)->delete();
            AuditLogger::log('locality.merged', $into, ['merged' => $locality->name], ['into' => $into->name]);
            $locality->delete();
        });
        $this->bust($into->city_id);

        return response()->json(['data' => $into->fresh()]);
    }

    private function bust(int $cityId): void
    {
        Cache::forget('meta.cities');
        Cache::forget("meta.localities.{$cityId}");
    }
}
