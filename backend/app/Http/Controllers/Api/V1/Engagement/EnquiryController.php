<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\Enquiry;
use App\Models\Property;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Engagement\ContactAccess;
use App\Services\Engagement\MessagingService;
use App\Services\Engagement\PropertyStats;
use App\Support\ContactMasker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EnquiryController extends Controller
{
    public const DAILY_LIMIT = 15;

    public function __construct(private MessagingService $messaging, private ContactAccess $access) {}

    /** POST /properties/{id}/enquiries — opens a private chat with the owner. */
    public function store(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'min:5', 'max:1000']]);
        $user = $request->user();
        \App\Services\Engagement\ContactAccess::requireTenant($user);
        $property = Property::published()->where('public_id', strtolower($id))->firstOrFail();

        abort_if($property->user_id === $user->id, 422, 'You can\'t enquire on your own listing.');
        abort_if(Block::between($user->id, $property->user_id), 403, 'You can\'t contact this owner.');

        // Existing open enquiry → continue that conversation instead of creating another.
        $existing = Enquiry::where('property_id', $property->id)->where('tenant_id', $user->id)
            ->whereIn('status', Enquiry::OPEN_STATUSES)->with('conversation')->first();
        if ($existing) {
            $this->messaging->send($existing->conversation, $user, $data['message']);

            return response()->json(['data' => $this->present($existing->fresh(['conversation', 'property.thumbnail', 'property.city', 'owner']), $user), 'created' => false]);
        }

        $today = Enquiry::where('tenant_id', $user->id)->where('created_at', '>=', now()->startOfDay())->count();
        abort_if($today >= self::DAILY_LIMIT, 429, 'Daily enquiry limit reached. Please try again tomorrow.');

        $enquiry = DB::transaction(function () use ($property, $user, $data) {
            $enquiry = Enquiry::create([
                'property_id' => $property->id, 'tenant_id' => $user->id, 'owner_id' => $property->user_id,
                'message' => $data['message'], 'status' => 'new',
            ]);
            $conv = $this->messaging->open('enquiry', $enquiry->id, [$user->id, $property->user_id], $property->id);
            $this->messaging->send($conv, $user, $data['message'], notify: false);
            PropertyStats::bump($property, 'enquiries');

            return $enquiry;
        });

        $property->owner->notify(new ActivityNotification('new_enquiry', 'New enquiry on '.$property->title,
            $user->displayName().': '.mb_strimwidth($this->access->pairOpen($user->id, $property->id)
                ? $data['message'] : ContactMasker::mask($data['message']), 0, 100, '…'),
            ['enquiry_id' => $enquiry->id, 'property_id' => $property->public_id]));

        return response()->json(['data' => $this->present($enquiry->load(['conversation', 'property.thumbnail', 'property.city', 'owner']), $user), 'created' => true], 201);
    }

    /** GET /enquiries — enquiries I sent. */
    public function mine(Request $request): JsonResponse
    {
        return $this->list(Enquiry::where('tenant_id', $request->user()->id), $request);
    }

    /** GET /owner/enquiries?status=&property= — enquiries on my listings. */
    public function received(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['new', 'responded', 'closed', 'spam'])], 'property' => ['nullable', 'string', 'size:26']]);
        $q = Enquiry::where('owner_id', $request->user()->id)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('property'), fn ($q, $p) => $q->whereHas('property', fn ($w) => $w->where('public_id', strtolower($p))));

        return $this->list($q, $request);
    }

    /** PATCH /owner/enquiries/{enquiry} — { status: responded|closed|spam } */
    public function update(Request $request, Enquiry $enquiry): JsonResponse
    {
        abort_unless($enquiry->owner_id === $request->user()->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(['responded', 'closed', 'spam'])]]);
        $enquiry->update(['status' => $data['status'], 'responded_at' => $enquiry->responded_at ?? now()]);
        if ($data['status'] === 'spam') {
            AuditLogger::log('enquiry.marked_spam', $enquiry);
        }

        return response()->json(['data' => $this->present($enquiry->load(['conversation', 'property.thumbnail', 'property.city', 'tenant']), $request->user())]);
    }

    private function list($query, Request $request): JsonResponse
    {
        $page = $query->with(['conversation', 'property.thumbnail', 'property.city', 'tenant', 'owner'])->latest('id')->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($e) => $this->present($e, $request->user()))->values(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    private function present(Enquiry $e, User $viewer): array
    {
        $isOwner = $viewer->id === $e->owner_id;
        $other = $isOwner ? $e->tenant : $e->owner;
        // Contact details are exchanged only after the tenant unlocks the listing.
        $open = $this->access->pairOpen($e->tenant_id, $e->property_id);

        return [
            'id' => $e->id,
            'status' => $e->status,
            'message' => $open || ! $isOwner ? $e->message : ContactMasker::mask($e->message),
            'conversation_id' => $e->conversation?->id,
            'contact_unlocked' => $open,
            'with' => ['display_name' => $other?->displayName(), 'role' => $isOwner ? 'tenant' : 'owner',
                'phone' => $isOwner && $open && $other ? '+'.$other->phone : null],
            'property' => $e->property ? [
                'id' => $e->property->public_id, 'title' => $e->property->title,
                'url_path' => $e->property->publicPath(), 'thumbnail' => $e->property->thumbnail?->urls()['thumb'] ?? null,
            ] : null,
            'created_at' => $e->created_at,
            'responded_at' => $e->responded_at,
        ];
    }
}
