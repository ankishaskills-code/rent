<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OwnerPropertyResource;
use App\Models\Property;
use App\Models\Report;
use App\Services\Audit\AuditLogger;
use App\Services\Listings\ListingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ListingModerationController extends Controller
{
    private const WITH = ['category', 'locality', 'city', 'amenities', 'media', 'owner'];

    public function __construct(private ListingService $listings) {}

    /** GET /admin/listings?status=&city=&category=&q=&flag=duplicate|reported */
    public function index(Request $request): AnonymousResourceCollection
    {
        $f = $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'pending', 'active', 'paused', 'rented', 'rejected', 'expired', 'suspended'])],
            'city' => ['nullable', 'integer'], 'category' => ['nullable', 'string', 'max:60'],
            'q' => ['nullable', 'string', 'max:100'], 'flag' => ['nullable', Rule::in(['duplicate', 'reported'])],
        ]);
        $status = $f['status'] ?? (isset($f['flag']) ? null : 'pending');
        $q = Property::with(self::WITH)
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->when($f['city'] ?? null, fn ($q, $c) => $q->where('city_id', $c))
            ->when($f['category'] ?? null, fn ($q, $c) => $q->whereHas('category', fn ($w) => $w->where('slug', $c)->orWhere('group', $c)))
            ->when($f['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('title', 'like', '%'.addcslashes($t, '%_\\').'%')->orWhere('public_id', strtolower($t))))
            ->when(($f['flag'] ?? null) === 'duplicate', fn ($q) => $q->whereNotNull('duplicate_of_id'))
            ->when(($f['flag'] ?? null) === 'reported', fn ($q) => $q->whereIn('id', Report::where('reportable_type', (new Property)->getMorphClass())
                ->whereIn('status', ['open', 'reviewing'])->select('reportable_id')));

        return OwnerPropertyResource::collection($status === 'pending' ? $q->orderBy('submitted_at')->paginate(30) : $q->latest('updated_at')->paginate(30));
    }

    /** GET /admin/listings/{property} — includes owner contact and open reports. */
    public function show(Property $property): JsonResponse
    {
        $property->load(self::WITH);

        return response()->json(['data' => (new OwnerPropertyResource($property))->resolve() + [
            'owner' => ['id' => $property->owner->id, 'name' => $property->owner->name, 'phone' => $property->owner->phone, 'status' => $property->owner->status],
            'suspension_reason' => $property->suspension_reason,
            'duplicate_of' => $property->duplicate_of_id ? Property::withTrashed()->whereKey($property->duplicate_of_id)->value('public_id') : null,
            'reports' => Report::where('reportable_type', $property->getMorphClass())->where('reportable_id', $property->id)->latest()->limit(20)
                ->get(['id', 'reason', 'details', 'status', 'created_at']),
        ]]);
    }

    public function approve(Request $request, Property $property): OwnerPropertyResource
    {
        $this->listings->approve($property, $request->user());

        return new OwnerPropertyResource($property->refresh()->load(self::WITH));
    }

    public function reject(Request $request, Property $property): OwnerPropertyResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $this->listings->reject($property, $data['reason']);

        return new OwnerPropertyResource($property->refresh()->load(self::WITH));
    }

    /** POST /admin/listings/{property}/suspend — { reason } hides a live listing; owner can't edit it. */
    public function suspend(Request $request, Property $property): OwnerPropertyResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        abort_if($property->status === Property::SUSPENDED, 409, 'Already suspended.');
        $before = $property->status;
        $property->forceFill(['status' => Property::SUSPENDED, 'suspension_reason' => $data['reason']])->save();
        AuditLogger::log('listing.suspended', $property, ['status' => $before], ['status' => 'suspended', 'reason' => $data['reason']]);

        return new OwnerPropertyResource($property->refresh()->load(self::WITH));
    }

    /** POST /admin/listings/{property}/unsuspend — returns it to review. */
    public function unsuspend(Property $property): OwnerPropertyResource
    {
        abort_unless($property->status === Property::SUSPENDED, 409, 'Listing is not suspended.');
        $property->forceFill(['status' => Property::PENDING, 'suspension_reason' => null, 'submitted_at' => now()])->save();
        AuditLogger::log('listing.unsuspended', $property, ['status' => 'suspended'], ['status' => 'pending']);

        return new OwnerPropertyResource($property->refresh()->load(self::WITH));
    }

    /** DELETE /admin/listings/{property} — { reason } remove (soft delete). */
    public function destroy(Request $request, Property $property): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $property->forceFill(['suspension_reason' => $data['reason']])->save();
        $property->delete();
        AuditLogger::log('listing.removed_by_admin', $property, null, ['reason' => $data['reason']]);

        return response()->json(['message' => 'Listing removed.']);
    }

    /** POST /admin/listings/{property}/feature — { days } (0 = unfeature). Manual featuring, e.g. for offline payments. */
    public function feature(Request $request, Property $property): OwnerPropertyResource
    {
        $days = (int) $request->validate(['days' => ['required', 'integer', 'between:0,365']])['days'];
        abort_if($days > 0 && $property->status !== Property::ACTIVE, 409, 'Only live listings can be featured.');
        $property->forceFill(['is_featured' => $days > 0, 'featured_until' => $days > 0 ? now()->addDays($days) : null])->save();
        AuditLogger::log($days > 0 ? 'listing.featured' : 'listing.unfeatured', $property, null, ['days' => $days]);

        return new OwnerPropertyResource($property->refresh()->load(self::WITH));
    }
}
