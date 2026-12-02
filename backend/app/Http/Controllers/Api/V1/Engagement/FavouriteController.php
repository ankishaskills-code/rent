<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Http\Resources\PropertyCardResource;
use App\Models\Favourite;
use App\Models\Property;
use App\Services\Engagement\PropertyStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FavouriteController extends Controller
{
    private const CARD_WITH = ['category', 'locality', 'city', 'owner.ownerProfile', 'thumbnail'];

    /** GET /favourites — saved listings; unavailable ones are flagged rather than silently dropped. */
    public function index(Request $request): JsonResponse
    {
        $page = Favourite::where('user_id', $request->user()->id)->latest('id')
            ->with(['property' => fn ($q) => $q->withTrashed()->with(self::CARD_WITH)])->paginate(20);

        $data = $page->getCollection()->filter(fn ($f) => $f->property)->map(function ($f) use ($request) {
            $p = $f->property;
            $available = ! $p->trashed() && $p->status === Property::ACTIVE && (! $p->expires_at || $p->expires_at->isFuture());

            return ['saved_at' => $f->created_at, 'available' => $available,
                'property' => $available ? (new PropertyCardResource($p))->toArray($request)
                    : ['id' => $p->public_id, 'title' => $p->title, 'status' => $p->trashed() ? 'removed' : $p->status]];
        })->values();

        return response()->json(['data' => $data, 'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** PUT /favourites/{id} — idempotent save. */
    public function store(Request $request, string $id): JsonResponse
    {
        $property = Property::published()->where('public_id', strtolower($id))->firstOrFail();
        $created = DB::transaction(function () use ($request, $property) {
            $fav = Favourite::firstOrCreate(['user_id' => $request->user()->id, 'property_id' => $property->id]);
            if ($fav->wasRecentlyCreated) {
                PropertyStats::bump($property, 'saves');
            }

            return $fav->wasRecentlyCreated;
        });

        return response()->json(['saved' => true], $created ? 201 : 200);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $property = Property::withTrashed()->where('public_id', strtolower($id))->firstOrFail();
        $deleted = Favourite::where('user_id', $request->user()->id)->where('property_id', $property->id)->delete();
        if ($deleted) {
            PropertyStats::bump($property, 'saves', -1);
        }

        return response()->json(['saved' => false]);
    }

    /** GET /recently-viewed */
    public function recentlyViewed(Request $request): JsonResponse
    {
        $ids = DB::table('recently_viewed')->where('user_id', $request->user()->id)
            ->orderByDesc('viewed_at')->limit(30)->pluck('viewed_at', 'property_id');
        $props = Property::published()->whereIn('id', $ids->keys())->with(self::CARD_WITH)->get()
            ->sortByDesc(fn ($p) => $ids[$p->id])->values();

        return response()->json(['data' => PropertyCardResource::collection($props)->toArray($request)]);
    }
}
