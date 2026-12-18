<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PropertyCardResource;
use App\Http\Resources\PropertyDetailResource;
use App\Models\Amenity;
use App\Models\City;
use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PropertySearchController extends Controller
{
    private const CARD_WITH = ['category', 'locality', 'city', 'owner.ownerProfile', 'thumbnail'];

    public const SORTS = ['relevance', 'latest', 'rent_asc', 'rent_desc', 'updated', 'featured', 'random'];

    /**
     * GET /properties — public search. Rent filters are in RUPEES for readable URLs; responses are in paise.
     */
    public function index(Request $request): AnonymousResourceCollection|JsonResponse
    {
        $f = $request->validate([
            'city' => ['nullable', 'string', 'max:60'],
            'locality' => ['nullable', 'array', 'max:10'], 'locality.*' => ['string', 'max:80'],
            'category' => ['nullable', 'string', 'max:60'],
            'min_rent' => ['nullable', 'integer', 'min:0'],
            'max_rent' => ['nullable', 'integer', 'min:0'],
            'max_deposit' => ['nullable', 'integer', 'min:0'],
            'furnishing' => ['nullable', 'array'], 'furnishing.*' => [Rule::in(['unfurnished', 'semi', 'full'])],
            'bhk' => ['nullable', 'array'], 'bhk.*' => ['integer', 'between:1,4'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'tenant' => ['nullable', Rule::in(['family', 'bachelor'])],
            'food' => ['nullable', 'boolean'],
            'beds_available' => ['nullable', 'boolean'],
            'purpose' => ['nullable', Rule::in(\App\Models\Property::PURPOSES)],
            'available_by' => ['nullable', 'date'],
            'amenities' => ['nullable', 'array', 'max:15'], 'amenities.*' => ['string', 'max:60'],
            'verified' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:100'],
            'bounds' => ['nullable', 'string', 'regex:/^-?\d+(\.\d+)?(,-?\d+(\.\d+)?){3}$/'], // south,west,north,east
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'view' => ['nullable', Rule::in(['list', 'map'])],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
            // sort=random: the same seed gives the same order, so page 2 continues page 1 without repeats.
            'seed' => ['nullable', 'integer', 'between:1,2147483647'],
        ]);

        $citySlug = $f['city'] ?? Setting::get('default_city', 'lakhimpur-kheri');
        $city = City::active()->where('slug', $citySlug)->firstOrFail();
        $query = Property::published()->where('properties.city_id', $city->id);

        $this->applyFilters($query, $f, $city);

        if (($f['view'] ?? 'list') === 'map') {
            // Compact markers for the map; capped so a zoomed-out map can't pull the whole table.
            $markers = $query->whereNotNull('lat')->limit(300)
                ->get(['public_id', 'title', 'rent', 'lat', 'lng'])
                ->map(fn ($p) => ['id' => strtolower($p->public_id), 'title' => $p->title, 'rent' => $p->rent,
                    'lat' => round($p->lat, 3), 'lng' => round($p->lng, 3)]);

            return response()->json(['data' => $markers, 'meta' => ['count' => $markers->count(), 'capped' => $markers->count() === 300]]);
        }

        $this->applySort($query, $f['sort'] ?? 'relevance', (int) ($f['seed'] ?? random_int(1, 2147483647)));

        $page = $query->with(self::CARD_WITH)
            ->withCount(['images' => fn ($q) => $q->where('status', 'ready')])
            ->paginate($f['per_page'] ?? 20, ['*'], 'page', null, $this->countFor($query, $city, $f))->withQueryString();

        return PropertyCardResource::collection($page)->additional(['meta' => [
            'city' => $city->only(['name', 'slug']),
            'sort' => $f['sort'] ?? 'relevance',
            'sorts' => self::SORTS,
        ]]);
    }

    /** GET /properties/{id} — public detail. Owners and moderators may view non-public listings. */
    public function show(Request $request, string $id): PropertyDetailResource
    {
        $property = Property::where('public_id', strtolower($id))
            ->with([...self::CARD_WITH, 'amenities', 'media', 'pgRooms'])->withCount(['images' => fn ($q) => $q->where('status', 'ready')])
            ->firstOrFail();

        $viewer = $request->user('sanctum');
        $isPublic = $property->status === Property::ACTIVE && (! $property->expires_at || $property->expires_at->isFuture())
            && ! $property->owner_hidden && $property->owner->status === \App\Models\User::STATUS_ACTIVE;
        if (! $isPublic && ! ($viewer && ($viewer->id === $property->user_id || $viewer->can('listings.view')))) {
            abort(404);
        }

        if ($isPublic && $viewer?->id !== $property->user_id) {
            $this->recordView($request, $property, $viewer?->id);
        }

        return (new PropertyDetailResource($property))->additional(['meta' => [
            'similar' => PropertyCardResource::collection($this->similar($property)),
            'is_public' => $isPublic,
            'is_saved' => $viewer ? \App\Models\Favourite::where('user_id', $viewer->id)->where('property_id', $property->id)->exists() : false,
            'is_own' => $viewer?->id === $property->user_id,
        ]]);
    }

    /** GET /search/suggest?q=&city= — localities and categories for the search box. */
    public function suggest(Request $request): JsonResponse
    {
        $f = $request->validate(['q' => ['required', 'string', 'min:2', 'max:60'], 'city' => ['nullable', 'string', 'max:60']]);
        $city = City::active()->where('slug', $f['city'] ?? Setting::get('default_city', 'lakhimpur-kheri'))->firstOrFail();
        $like = '%'.addcslashes($f['q'], '%_\\').'%';

        $localities = Locality::active()->where('city_id', $city->id)
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('name_hi', 'like', $like))
            ->orderByDesc('is_popular')->limit(6)->get(['name', 'name_hi', 'slug'])
            ->map(fn ($l) => ['type' => 'locality', 'label' => $l->name, 'label_hi' => $l->name_hi, 'params' => ['locality' => [$l->slug]]]);

        $categories = PropertyCategory::where('is_active', true)
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('name_hi', 'like', $like))
            ->orderBy('sort')->limit(6)->get(['name', 'name_hi', 'slug'])
            ->map(fn ($c) => ['type' => 'category', 'label' => $c->name, 'label_hi' => $c->name_hi, 'params' => ['category' => $c->slug]]);

        return response()->json(['data' => $localities->concat($categories)->values()]);
    }

    /** Also used to match new listings against renters' saved search alerts. */
    public static function applyFilters(Builder $q, array $f, City $city): void
    {
        if (! empty($f['locality'])) {
            $q->whereIn('locality_id', Locality::where('city_id', $city->id)->whereIn('slug', $f['locality'])->pluck('id'));
        }
        if (! empty($f['category'])) {
            // One slug, or several joined by commas ("home,flat,coliving" = the home page's Property section).
            $slugs = array_values(array_unique(array_filter(array_map('trim', explode(',', $f['category'])))));
            // An unknown type is a 404; a switched-off one (co-living) simply adds nothing, so older apps keep working.
            $cats = PropertyCategory::whereIn('slug', $slugs)->get();
            abort_if($slugs === [] || $cats->count() !== count($slugs), 404);
            $cats = $cats->where('is_active', true);
            $ids = $cats->flatMap(fn ($cat) => $cat->parent_id ? [$cat->id] : PropertyCategory::where('parent_id', $cat->id)->pluck('id')->all())->all();
            $q->whereIn('category_id', $ids);
        }
        if (! empty($f['purpose'])) {
            $q->where('purpose', $f['purpose']);
        }
        if (isset($f['min_rent'])) {
            $q->where('rent', '>=', $f['min_rent'] * 100);
        }
        if (isset($f['max_rent'])) {
            $q->where('rent', '<=', $f['max_rent'] * 100);
        }
        if (isset($f['max_deposit'])) {
            $q->where('deposit', '<=', $f['max_deposit'] * 100);
        }
        if (! empty($f['furnishing'])) {
            $q->whereIn('furnishing', $f['furnishing']);
        }
        if (! empty($f['bhk'])) {
            $bhk = array_map('intval', $f['bhk']);
            $q->where(fn ($w) => $w->whereIn('bedrooms', array_diff($bhk, [4]))
                ->when(in_array(4, $bhk, true), fn ($w) => $w->orWhere('bedrooms', '>=', 4)));
        }
        if (! empty($f['gender'])) {
            $q->whereIn('gender_pref', [$f['gender'], 'any']);
        }
        if (! empty($f['tenant'])) {
            $q->whereIn('tenant_pref', [$f['tenant'], 'any']);
        }
        if (! empty($f['beds_available'])) {
            $q->where('beds_available', '>', 0);
        }
        if (isset($f['food'])) {
            $q->where('food_available', (bool) $f['food']);
        }
        if (! empty($f['available_by'])) {
            $q->where(fn ($w) => $w->whereNull('available_from')->orWhere('available_from', '<=', $f['available_by']));
        }
        if (! empty($f['amenities'])) {
            $ids = Amenity::whereIn('slug', $f['amenities'])->pluck('id');
            $q->whereIn('properties.id', fn ($s) => $s->select('property_id')->from('property_amenity')
                ->whereIn('amenity_id', $ids)->groupBy('property_id')->havingRaw('COUNT(*) = ?', [count($f['amenities'])]));
        }
        if (! empty($f['verified'])) {
            $q->whereHas('owner.ownerProfile', fn ($w) => $w->where('verification_status', 'verified'));
        }
        if (! empty($f['q'])) {
            $term = trim($f['q']);
            $like = '%'.addcslashes($term, '%_\\').'%';
            // Locality names resolve to ids first (tiny table) so the main query stays index-friendly.
            $localityIds = Locality::where('city_id', $city->id)->where(fn ($l) => $l->where('name', 'like', $like)->orWhere('name_hi', 'like', $like))->pluck('id');
            $q->where(function ($w) use ($term, $like, $localityIds) {
                if (mb_strlen($term) >= 3) {
                    $w->whereFullText(['title', 'description'], $term);   // whole words in title/description
                }
                $w->orWhere('title', 'like', $like);                     // partial words ("rail" → "railway")
                if ($localityIds->isNotEmpty()) {
                    $w->orWhereIn('locality_id', $localityIds);
                }
            });
        }
        if (! empty($f['bounds'])) {
            [$s, $w, $n, $e] = array_map('floatval', explode(',', $f['bounds']));
            $q->whereBetween('lat', [$s, $n])->whereBetween('lng', [$w, $e]);
        }
    }

    /**
     * Counting matches is the one part of a search that scans every row of a large result set. Big totals
     * (>= 1000) are cached for a minute per filter set — a pagination total that is a few seconds old is
     * harmless — while small totals, the normal case for a city, are always exact.
     */
    private function countFor(Builder $query, City $city, array $f): int
    {
        $filters = collect($f)->except(['sort', 'view', 'per_page', 'seed'])->sortKeys()->all();
        $key = 'search-count:v1:'.$city->id.':'.md5(json_encode($filters));
        if (($cached = Cache::get($key)) !== null) {
            return (int) $cached;
        }
        $total = (clone $query)->toBase()->getCountForPagination();
        if ($total >= 1000) {
            Cache::put($key, $total, now()->addMinute());
        }

        return $total;
    }

    private function applySort(Builder $q, string $sort, int $seed = 1): void
    {
        // Orders match the (city_id, status, owner_hidden, …) indexes so MySQL reads one page from the index.
        match ($sort) {
            'latest' => $q->orderByDesc('published_at'),
            // Tie-break in the same direction so (rent, id) is read straight off properties_public_rent_idx.
            'rent_asc' => $q->orderBy('rent')->orderBy('properties.id'),
            'rent_desc' => $q->orderByDesc('rent'),
            'updated' => $q->orderByDesc('properties.updated_at'),
            // A shuffled order for the app's home screen, so every visitor sees different listings.
            'random' => $q->orderByRaw('RAND(?)', [$seed]),
            default => $q->orderByDesc('sort_rank')->orderByDesc('published_at'), // featured → premium → newest
        };
        if ($sort !== 'rent_asc') {
            $q->orderByDesc('properties.id'); // stable pagination
        }
    }

    /**
     * Ranking the candidates is the most expensive query on the detail page, so only the chosen ids are cached
     * (plain array). Cards are always re-read through published(), so a listing that went offline never shows.
     */
    private function similar(Property $p)
    {
        $ids = Cache::remember('similar:v1:'.$p->id, now()->addMinutes(15), fn () => Property::published()
            ->whereKeyNot($p->id)->where('city_id', $p->city_id)
            ->whereIn('category_id', PropertyCategory::where('group', $p->category->group)->pluck('id'))
            ->orderByRaw('locality_id = ? DESC', [$p->locality_id])
            ->orderByRaw('ABS(CAST(rent AS SIGNED) - ?)', [$p->rent])
            ->limit(6)->pluck('id')->all());

        if (! $ids) {
            return collect();
        }

        return Property::published()->whereKey($ids)->with(self::CARD_WITH)->get()
            ->sortBy(fn (Property $x) => array_search($x->id, $ids, true))->values();
    }

    /** One view per viewer per listing per 6 hours. */
    private function recordView(Request $request, Property $property, ?int $userId): void
    {
        $key = 'pv:'.$property->id.':'.($userId ?: sha1($request->ip().'|'.$request->userAgent()));
        if (Cache::add($key, 1, now()->addHours(6))) {
            \App\Services\Engagement\PropertyStats::bump($property, 'views');
        }
        if ($userId) {
            DB::table('recently_viewed')->upsert(
                [['user_id' => $userId, 'property_id' => $property->id, 'viewed_at' => now()]],
                ['user_id', 'property_id'], ['viewed_at'],
            );
        }
    }
}
