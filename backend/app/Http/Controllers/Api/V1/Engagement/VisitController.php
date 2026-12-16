<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\Property;
use App\Models\User;
use App\Models\VisitRequest;
use App\Notifications\ActivityNotification;
use App\Services\Engagement\ContactAccess;
use App\Services\Engagement\PropertyStats;
use App\Support\ContactMasker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VisitController extends Controller
{
    /** POST /properties/{id}/visits — { preferred_at, note? } */
    public function store(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'preferred_at' => ['required', 'date', 'after:+1 hour', 'before:+60 days'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $user = $request->user();
        \App\Services\Engagement\ContactAccess::requireTenant($user);
        $property = Property::published()->where('public_id', strtolower($id))->firstOrFail();
        abort_if($property->user_id === $user->id, 422, 'You can\'t request a visit to your own listing.');
        abort_if(Block::between($user->id, $property->user_id), 403, 'You can\'t contact this owner.');

        $when = $this->assertVisitingHours($data['preferred_at'], 'preferred_at');

        $open = VisitRequest::where('property_id', $property->id)->where('tenant_id', $user->id)
            ->whereIn('status', ['requested', 'confirmed', 'rescheduled'])->where('preferred_at', '>', now())->count();
        abort_if($open >= 2, 422, 'You already have an upcoming visit request for this listing.');

        $visit = VisitRequest::create([
            'property_id' => $property->id, 'tenant_id' => $user->id, 'owner_id' => $property->user_id,
            'preferred_at' => $when, 'note' => $data['note'] ?? null, 'status' => 'requested',
        ]);
        PropertyStats::bump($property, 'visit_requests');

        $property->owner->notify(new ActivityNotification('visit_request', 'Visit request for '.$property->title,
            $user->displayName().' wants to visit on '.$when->format('d M, h:i A'), ['visit_id' => $visit->id]));

        return response()->json(['data' => $this->present($visit->load('property.city', 'owner', 'tenant'), $user)], 201);
    }

    /** GET /visits — my visit requests as a tenant. */
    public function mine(Request $request): JsonResponse
    {
        return $this->list(VisitRequest::where('tenant_id', $request->user()->id), $request);
    }

    /** GET /owner/visits?upcoming=1 */
    public function received(Request $request): JsonResponse
    {
        $q = VisitRequest::where('owner_id', $request->user()->id)
            ->when($request->boolean('upcoming'), fn ($q) => $q->where('preferred_at', '>=', now())->whereIn('status', ['requested', 'confirmed', 'rescheduled']));

        return $this->list($q, $request);
    }

    /**
     * PATCH /visits/{visit} — owner: confirmed | rescheduled (+confirmed_at) | cancelled | completed;
     * tenant: cancelled.
     */
    public function update(Request $request, VisitRequest $visit): JsonResponse
    {
        $user = $request->user();
        $isOwner = $visit->owner_id === $user->id;
        abort_unless($isOwner || $visit->tenant_id === $user->id, 404);

        $allowed = $isOwner ? ['confirmed', 'rescheduled', 'cancelled', 'completed'] : ['cancelled'];
        $data = $request->validate([
            'status' => ['required', Rule::in($allowed)],
            'confirmed_at' => ['required_if:status,rescheduled', 'nullable', 'date', 'after:now', 'before:+60 days'],
        ]);
        abort_if(in_array($visit->status, ['cancelled', 'completed'], true), 409, "This visit is already {$visit->status}.");

        $updates = ['status' => $data['status']];
        match ($data['status']) {
            'confirmed' => $updates['confirmed_at'] = $visit->preferred_at,
            'rescheduled' => $updates['confirmed_at'] = $this->assertVisitingHours($data['confirmed_at'], 'confirmed_at'),
            'completed' => abort_if(($visit->confirmed_at ?? $visit->preferred_at)->isFuture(), 422, 'A visit can be marked completed only after its time.'),
            default => null,
        };
        $visit->update($updates);

        $notify = $isOwner ? $visit->tenant : $visit->owner;
        $notify->notify(new ActivityNotification('visit_'.$data['status'], 'Visit '.$data['status'],
            $user->displayName().' '.$data['status'].' the visit'.($visit->confirmed_at ? ' for '.$visit->confirmed_at->format('d M, h:i A') : '').'.',
            ['visit_id' => $visit->id]));

        return response()->json(['data' => $this->present($visit->load('property.city', 'owner', 'tenant'), $user)]);
    }

    /** Visits only between 7 AM and 9 PM India time. */
    private function assertVisitingHours(string $value, string $field): Carbon
    {
        $when = Carbon::parse($value)->setTimezone('Asia/Kolkata');
        if ($when->hour < 7 || $when->hour >= 21) {
            throw ValidationException::withMessages([$field => 'Please choose a time between 7 AM and 9 PM.']);
        }

        return $when;
    }

    private function list($query, Request $request): JsonResponse
    {
        $page = $query->with(['property.city', 'owner', 'tenant'])->orderByDesc('preferred_at')->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($v) => $this->present($v, $request->user()))->values(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    private function present(VisitRequest $v, User $viewer): array
    {
        $isOwner = $viewer->id === $v->owner_id;
        $access = app(ContactAccess::class);
        $open = $access->pairOpen($v->tenant_id, $v->property_id);
        $confirmed = in_array($v->status, ['confirmed', 'rescheduled'], true);

        return [
            'id' => $v->id,
            'status' => $v->status,
            'preferred_at' => $v->preferred_at,
            'confirmed_at' => $v->confirmed_at,
            'note' => $v->note === null || $open || ! $isOwner ? $v->note : ContactMasker::mask($v->note),
            'contact_unlocked' => $open,
            'with' => ['display_name' => ($isOwner ? $v->tenant : $v->owner)?->displayName(), 'role' => $isOwner ? 'tenant' : 'owner'],
            'property' => ['id' => $v->property->public_id, 'title' => $v->property->title, 'url_path' => $v->property->publicPath()],
            // The exact address is shared once the owner confirms the visit AND the tenant has unlocked the listing.
            'address' => $confirmed && ($open || $isOwner) ? $v->property->address : null,
            'address_locked' => $confirmed && ! $open && ! $isOwner,
            'created_at' => $v->created_at,
        ];
    }
}
