<?php

namespace App\Http\Controllers\Api\V1\Roommates;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\Conversation;
use App\Models\RoommateConnection;
use App\Models\RoommateProfile;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Services\Engagement\MessagingService;
use App\Support\ContactMasker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Consent-based contact: chat opens only after the receiver accepts. */
class RoommateConnectionController extends Controller
{
    public const DAILY_LIMIT = 10;

    public function __construct(private MessagingService $messaging) {}

    /** POST /roommate/connections — { profile_id, message? } */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'profile_id' => ['required', 'integer'],
            // No phone numbers / emails / links in the request: they are shared only when the other person accepts.
            'message' => ['nullable', 'string', 'max:300', RoommateProfile::noContactRule()],
        ]);
        $me = $request->user();
        abort_if(RoommateProfile::isLister($me), 403, RoommateProfile::OWNERS_NOT_ALLOWED);
        abort_unless($me->roommateProfile()->exists(), 409, 'Create your roommate profile first.');

        $target = RoommateProfile::discoverable()->findOrFail($data['profile_id']);
        abort_if($target->user_id === $me->id, 422, 'You can\'t connect with yourself.');
        abort_if(Block::between($me->id, $target->user_id), 404);

        $existing = RoommateConnection::where(fn ($q) => $q->where('requester_id', $me->id)->where('receiver_id', $target->user_id))
            ->orWhere(fn ($q) => $q->where('requester_id', $target->user_id)->where('receiver_id', $me->id))->first();

        if ($existing) {
            if ($existing->status === 'pending' && $existing->receiver_id === $me->id) {
                return $this->accept($existing, $me); // they already asked me → accept
            }
            $cooldown = $existing->status === 'rejected' && $existing->responded_at?->gt(now()->subDays(30));
            abort_if(in_array($existing->status, ['pending', 'accepted'], true) || $cooldown, 409,
                $existing->status === 'accepted' ? 'You are already connected.' : 'A request already exists.');
        }

        $today = RoommateConnection::where('requester_id', $me->id)->where('created_at', '>=', now()->startOfDay())->count();
        abort_if($today >= self::DAILY_LIMIT, 429, 'Daily connection request limit reached.');

        $conn = DB::transaction(function () use ($existing, $me, $target, $data) {
            $existing?->delete(); // old rejected/cancelled request past cooldown

            return RoommateConnection::create(['requester_id' => $me->id, 'receiver_id' => $target->user_id,
                'status' => 'pending', 'message' => $data['message'] ?? null]);
        });

        $target->user->notify(new ActivityNotification('connection_request', 'New roommate request',
            ContactMasker::mask($me->roommateProfile->display_name).' wants to connect with you.', ['connection_id' => $conn->id]));

        return response()->json(['data' => $this->present($conn->load('requester.roommateProfile', 'receiver.roommateProfile'), $me)], 201);
    }

    /** GET /roommate/connections?type=received|sent|accepted */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['type' => ['nullable', Rule::in(['received', 'sent', 'accepted'])]]);
        $me = $request->user();
        $q = match ($request->query('type', 'received')) {
            'received' => RoommateConnection::where('receiver_id', $me->id)->where('status', 'pending'),
            'sent' => RoommateConnection::where('requester_id', $me->id)->where('status', 'pending'),
            'accepted' => RoommateConnection::where('status', 'accepted')
                ->where(fn ($w) => $w->where('requester_id', $me->id)->orWhere('receiver_id', $me->id)),
        };
        $items = $q->with('requester.roommateProfile', 'receiver.roommateProfile')->latest('updated_at')->limit(100)->get();

        return response()->json(['data' => $items->map(fn ($c) => $this->present($c, $me))->values()]);
    }

    /** PATCH /roommate/connections/{connection} — { action: accept|reject|cancel } */
    public function update(Request $request, RoommateConnection $connection): JsonResponse
    {
        $me = $request->user();
        abort_unless(in_array($me->id, [$connection->requester_id, $connection->receiver_id], true), 404);
        $action = $request->validate(['action' => ['required', Rule::in(['accept', 'reject', 'cancel'])]])['action'];
        abort_unless($connection->status === 'pending', 409, 'This request is no longer pending.');

        $isReceiver = $connection->receiver_id === $me->id;
        abort_if(in_array($action, ['accept', 'reject'], true) && ! $isReceiver, 403, 'Only the receiver can respond.');
        abort_if($action === 'cancel' && $isReceiver, 403, 'Only the sender can cancel.');

        if ($action === 'accept') {
            return $this->accept($connection, $me);
        }
        $connection->update(['status' => $action === 'reject' ? 'rejected' : 'cancelled', 'responded_at' => now()]);

        return response()->json(['data' => $this->present($connection->load('requester.roommateProfile', 'receiver.roommateProfile'), $me)]);
    }

    private function accept(RoommateConnection $c, User $me): JsonResponse
    {
        abort_if(Block::between($c->requester_id, $c->receiver_id), 403, 'You can\'t connect with this user.');
        abort_if(RoommateProfile::isLister($c->requester) || RoommateProfile::isLister($c->receiver), 403, RoommateProfile::OWNERS_NOT_ALLOWED);
        DB::transaction(function () use ($c) {
            $c->update(['status' => 'accepted', 'responded_at' => now()]);
            $this->messaging->open('roommate', $c->id, [$c->requester_id, $c->receiver_id]);
        });
        User::find($c->requester_id)->notify(new ActivityNotification('connection_accepted', 'Roommate request accepted',
            ($me->roommateProfile?->display_name ?? $me->displayName()).' accepted your request. You can now see each other\'s mobile number and chat.', ['connection_id' => $c->id]));

        return response()->json(['data' => $this->present($c->load('requester.roommateProfile', 'receiver.roommateProfile'), $me)]);
    }

    private function present(RoommateConnection $c, User $me): array
    {
        $sent = $c->requester_id === $me->id;
        $other = $sent ? $c->receiver : $c->requester;
        // Mobile numbers are shared only once the request is accepted (both agreed), and never across a block.
        // Nor once either side has become an owner / PG owner / agent: they are reached through a listing instead.
        $phone = $c->status === 'accepted' && ! Block::between($c->requester_id, $c->receiver_id)
            && ! RoommateProfile::isLister($c->requester) && ! RoommateProfile::isLister($c->receiver) ? $other->phone : null;

        return [
            'id' => $c->id,
            'status' => $c->status,
            'direction' => $sent ? 'sent' : 'received',
            // Old requests written before the check: hide any number until both agreed.
            'message' => $c->message !== null && $c->status !== 'accepted' ? ContactMasker::mask($c->message) : $c->message,
            'with' => ['user_id' => $other->id, 'profile_id' => $other->roommateProfile?->id,
                'display_name' => ($n = $other->roommateProfile?->display_name ?? $other->displayName()) && $c->status !== 'accepted' ? ContactMasker::mask($n) : $n,
                'phone' => $phone ? '+'.$phone : null,
                'whatsapp_url' => $phone ? 'https://wa.me/'.$phone : null,
                // Full home town (with village) only once both agreed.
                'home' => $c->status === 'accepted' && $other->roommateProfile
                    ? collect([$other->roommateProfile->home_village, $other->roommateProfile->home_district, $other->roommateProfile->home_state])->filter()->implode(', ') ?: null : null],
            'conversation_id' => $c->status === 'accepted'
                ? Conversation::where('context_type', 'roommate')->where('context_id', $c->id)->value('id') : null,
            'created_at' => $c->created_at,
            'responded_at' => $c->responded_at,
        ];
    }
}
