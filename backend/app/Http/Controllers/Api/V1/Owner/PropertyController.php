<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\PropertyRequest;
use App\Http\Resources\OwnerPropertyResource;
use App\Models\Property;
use App\Services\Audit\AuditLogger;
use App\Services\Listings\Entitlements;
use App\Services\Listings\ListingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class PropertyController extends Controller
{
    private const WITH = ['category', 'locality', 'city', 'amenities', 'media', 'owner'];

    public function __construct(private ListingService $listings, private Entitlements $entitlements) {}

    /** GET /owner/properties?status= */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::in(['draft', 'pending', 'active', 'paused', 'rented', 'rejected', 'expired', 'suspended'])]]);

        $items = $request->user()->properties()->with(self::WITH)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('updated_at')->paginate(20);

        return OwnerPropertyResource::collection($items)->additional(['meta' => [
            'plan' => $this->entitlements->accountPlan($request->user())->code,
            'active_listings_used' => $this->entitlements->usedActiveListings($request->user()),
            'active_listings_limit' => $this->entitlements->maxActiveListings($request->user()),
        ]]);
    }

    /** POST /owner/properties — creates a draft. */
    public function store(PropertyRequest $request): JsonResponse
    {
        $this->authorize('create', Property::class);
        $data = $request->safe()->except('amenity_ids');
        $property = $this->listings->save(new Property, $data, $request->validated('amenity_ids'), $request->user());

        return (new OwnerPropertyResource($property->load(self::WITH)))->response()->setStatusCode(201);
    }

    public function show(Request $request, Property $property): OwnerPropertyResource
    {
        $this->authorize('viewOwn', $property);

        return new OwnerPropertyResource($property->load(self::WITH));
    }

    public function update(PropertyRequest $request, Property $property): OwnerPropertyResource
    {
        $this->authorize('update', $property);
        abort_if(in_array($property->status, [Property::PENDING], true) && ! $request->user()->isAdmin(), 409,
            'This listing is under review. You can edit it after the review is complete.');

        $this->listings->save($property, $request->safe()->except('amenity_ids'), $request->validated('amenity_ids'), $request->user());

        return new OwnerPropertyResource($property->refresh()->load(self::WITH));
    }

    public function destroy(Request $request, Property $property): JsonResponse
    {
        $this->authorize('delete', $property);
        $property->delete();
        AuditLogger::log('listing.deleted', $property);

        return response()->json(['message' => 'Listing deleted.']);
    }

    /** POST /owner/properties/{property}/{action} — submit|pause|resume|rented|renew */
    public function transition(Request $request, Property $property, string $action): OwnerPropertyResource
    {
        $this->authorize('update', $property);

        match ($action) {
            'submit' => $this->listings->submit($property),
            'pause' => $this->listings->pause($property),
            'resume' => $this->listings->resume($property),
            'rented' => $this->listings->markRented($property),
            'renew' => $this->listings->renew($property),
        };

        return new OwnerPropertyResource($property->refresh()->load(self::WITH));
    }
}
