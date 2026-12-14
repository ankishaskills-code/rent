<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Enquiry;
use App\Models\Message;
use App\Services\Engagement\ContactAccess;
use App\Services\Engagement\MessagingService;
use App\Support\ContactMasker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConversationController extends Controller
{
    public function __construct(private MessagingService $messaging, private ContactAccess $access) {}

    /** GET /conversations — my chats, newest first, with unread counts. */
    public function index(Request $request): JsonResponse
    {
        $uid = $request->user()->id;
        $page = Conversation::whereHas('participants', fn ($q) => $q->where('user_id', $uid))
            ->with(['participants.user', 'latestMessage', 'property.city'])
            ->orderByDesc('last_message_at')->paginate(30);

        $unread = DB::table('conversation_participants as cp')
            ->join('messages as m', 'm.conversation_id', '=', 'cp.conversation_id')
            ->where('cp.user_id', $uid)->where('m.sender_id', '!=', $uid)->whereNull('m.deleted_at')
            ->whereIn('cp.conversation_id', $page->getCollection()->pluck('id'))
            ->whereRaw('m.id > COALESCE(cp.last_read_message_id, 0)')
            ->groupBy('cp.conversation_id')->selectRaw('cp.conversation_id, COUNT(*) as n')->pluck('n', 'conversation_id');

        return response()->json([
            'data' => $page->getCollection()->map(function (Conversation $c) use ($uid, $unread) {
                $other = $c->participants->firstWhere('user_id', '!=', $uid)?->user;
                $last = $c->latestMessage;
                $lastBody = $last ? ($last->sender_id === $uid || $this->access->conversationOpen($c) ? $last->body : ContactMasker::mask($last->body)) : null;

                return [
                    'id' => $c->id,
                    'context' => $c->context_type,
                    'with' => ['user_id' => $other?->id, 'display_name' => $other?->displayName()],
                    'property' => $c->property ? ['id' => $c->property->public_id, 'title' => $c->property->title, 'url_path' => $c->property->publicPath()] : null,
                    'last_message' => $last ? [
                        'body' => mb_strimwidth($lastBody, 0, 100, '…'),
                        'mine' => $c->latestMessage->sender_id === $uid, 'at' => $c->latestMessage->created_at,
                    ] : null,
                    'unread' => (int) ($unread[$c->id] ?? 0),
                ];
            })->values(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                'unread_total' => $this->messaging->unreadCount($uid)],
        ]);
    }

    /** GET /conversations/{conversation}/messages?before= — newest 50, older pages via `before`; marks as read. */
    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $uid = $request->user()->id;
        abort_unless($conversation->hasParticipant($uid), 404);
        $request->validate(['before' => ['nullable', 'integer', 'min:1']]);

        $msgs = $conversation->messages()->when($request->query('before'), fn ($q, $b) => $q->where('id', '<', $b))
            ->orderByDesc('id')->limit(50)->get(['id', 'sender_id', 'body', 'created_at'])->reverse()->values();

        if (! $request->query('before') && $msgs->isNotEmpty()) {
            ConversationParticipant::where('conversation_id', $conversation->id)->where('user_id', $uid)
                ->where(fn ($q) => $q->whereNull('last_read_message_id')->orWhere('last_read_message_id', '<', $msgs->last()->id))
                ->update(['last_read_message_id' => $msgs->last()->id]);
        }
        $otherRead = ConversationParticipant::where('conversation_id', $conversation->id)->where('user_id', '!=', $uid)->max('last_read_message_id');
        // Numbers, emails and links from the other person stay hidden until the tenant unlocks the listing.
        $open = $this->access->conversationOpen($conversation);
        // The other person's consecutive messages are masked together, so a number sent in pieces is caught too.
        $shown = [];
        if (! $open) {
            $run = [];
            $flush = function () use (&$run, &$shown) {
                foreach (ContactMasker::maskSplit(array_map(fn ($m) => $m->body, $run)) as $i => $body) {
                    $shown[$run[$i]->id] = $body;
                }
                $run = [];
            };
            foreach ($msgs as $m) {
                if ($m->sender_id === $uid) {
                    $flush();
                } else {
                    $run[] = $m;
                }
            }
            $flush();
        }

        return response()->json([
            'data' => $msgs->map(fn (Message $m) => [
                'id' => $m->id, 'body' => $shown[$m->id] ?? $m->body, 'mine' => $m->sender_id === $uid, 'at' => $m->created_at,
                'seen' => $m->sender_id === $uid && $otherRead !== null && $m->id <= $otherRead,
            ]),
            'meta' => ['has_more' => $msgs->isNotEmpty() && $conversation->messages()->where('id', '<', $msgs->first()->id)->exists(),
                'contact_unlocked' => $open,
                'masking_note' => $open ? null : ContactMasker::NOTE],
        ]);
    }

    /** POST /conversations/{conversation}/messages — { body } */
    public function send(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless($conversation->hasParticipant($user->id), 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        abort_if(trim($data['body']) === '', 422, 'Message is empty.');

        if ($conversation->context_type === 'enquiry') {
            $enquiry = Enquiry::find($conversation->context_id);
            abort_if($enquiry && in_array($enquiry->status, ['closed', 'spam'], true), 409, 'This enquiry is closed.');
            if ($enquiry && $enquiry->owner_id === $user->id && $enquiry->status === 'new') {
                $enquiry->update(['status' => 'responded', 'responded_at' => now()]);
            }
        }

        $m = $this->messaging->send($conversation, $user, $data['body']);

        return response()->json(['data' => ['id' => $m->id, 'body' => $m->body, 'mine' => true, 'at' => $m->created_at, 'seen' => false]], 201);
    }
}
