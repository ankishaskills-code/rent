<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OwnerPropertyResource;
use App\Models\Property;
use App\Services\Listings\ListingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Minimal moderation queue (full admin module in Phase 7). */
class ListingModerationController extends Controller
{
    public function __construct(private ListingService $listings) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::in(['pending', 'active', 'rejected', 'suspended'])]]);

        return OwnerPropertyResource::collection(Property::with(['category', 'locality', 'city', 'amenities', 'media', 'owner'])
            ->where('status', $request->query('status', 'pending'))
            ->orderBy('submitted_at')->paginate(30));
    }

    public function approve(Request $request, Property $property): OwnerPropertyResource
    {
        $this->listings->approve($property, $request->user());

        return new OwnerPropertyResource($property->refresh()->load(['category', 'locality', 'city', 'amenities', 'media', 'owner']));
    }

    public function reject(Request $request, Property $property): OwnerPropertyResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $this->listings->reject($property, $data['reason']);

        return new OwnerPropertyResource($property->refresh()->load(['category', 'locality', 'city', 'amenities', 'media', 'owner']));
    }
}
