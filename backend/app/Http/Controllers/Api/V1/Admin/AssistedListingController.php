<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PropertyRequest;
use App\Http\Resources\OwnerPropertyResource;
use App\Models\Property;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Listings\ListingService;
use Illuminate\Http\JsonResponse;

/**
 * Staff post a listing for an owner who sent details on WhatsApp/phone.
 * The listing belongs to the owner from the start; staff may only edit it while it is a draft,
 * and submitting it goes through the normal moderation flow. Editing, photos and submit reuse the
 * owner controllers under /admin/assist/properties (see PropertyPolicy).
 */
class AssistedListingController extends Controller
{
    public function __construct(private ListingService $listings) {}

    /** POST /admin/users/{user}/properties — create a draft owned by {user}. */
    public function store(PropertyRequest $request, User $user): JsonResponse
    {
        abort_unless($user->hasAnyRole(['owner', 'pg_owner', 'agent']), 422, 'This user is not an owner, PG owner or dealer.');
        abort_unless($user->status === User::STATUS_ACTIVE, 422, 'This account is not active.');

        $property = $this->listings->save(new Property, $request->safe()->except('amenity_ids'), $request->validated('amenity_ids'), $user);
        AuditLogger::log('listing.created_for_owner', $property, null, ['owner_id' => $user->id, 'title' => $property->title]);

        return (new OwnerPropertyResource($property->load(['category', 'locality', 'city', 'amenities', 'media', 'owner'])))->response()->setStatusCode(201);
    }

    /** POST /admin/assist/properties/{property}/submit — same checks as the owner's submit; tells the owner. */
    public function submit(Property $property): OwnerPropertyResource
    {
        $this->listings->submit($property);
        $property->refresh();
        AuditLogger::log('listing.submitted_for_owner', $property, null, ['owner_id' => $property->user_id, 'status' => $property->status]);

        $live = $property->status === Property::ACTIVE;
        $property->owner->notify(new ActivityNotification('listing_reminder',
            $live ? 'RentMyGhar टीम ने आपकी लिस्टिंग डाल दी' : 'RentMyGhar टीम ने आपकी लिस्टिंग जाँच के लिए भेजी',
            $live
                ? "आपके भेजे विवरण से \"{$property->title}\" अब लाइव है। किराया, फ़ोटो या जानकारी बदलनी हो तो \"मेरी लिस्टिंग\" में जाएँ।"
                : "आपके भेजे विवरण से \"{$property->title}\" जाँच के लिए भेज दी गई है। मंज़ूरी के बाद यह लाइव हो जाएगी।",
            ['link' => '/owner/listings']));

        return new OwnerPropertyResource($property->load(['category', 'locality', 'city', 'amenities', 'media', 'owner']));
    }
}
