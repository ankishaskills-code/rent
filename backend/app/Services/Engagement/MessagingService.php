<?php

namespace App\Services\Engagement;

use App\Models\Block;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Support\ContactMasker;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MessagingService
{
    /** Opens (or returns) the conversation for a context such as an enquiry or a roommate connection. */
    public function open(string $contextType, int $contextId, array $userIds, ?int $propertyId = null): Conversation
    {
        return DB::transaction(function () use ($contextType, $contextId, $userIds, $propertyId) {
            $conv = Conversation::firstOrCreate(
                ['context_type' => $contextType, 'context_id' => $contextId],
                ['property_id' => $propertyId],
            );
            foreach ($userIds as $uid) {
                ConversationParticipant::firstOrCreate(['conversation_id' => $conv->id, 'user_id' => $uid]);
            }

            return $conv;
        });
    }

    public function send(Conversation $conv, User $sender, string $body, bool $notify = true): Message
    {
        $body = trim(preg_replace("/[ \t]+/", ' ', $body));
        $otherIds = $conv->participants()->where('user_id', '!=', $sender->id)->pluck('user_id');

        foreach ($otherIds as $other) {
            if (Block::between($sender->id, $other)) {
                throw ValidationException::withMessages(['body' => 'You can\'t message this user.'])->status(403);
            }
        }

        // Simple flood control: identical message to the same conversation within 2 minutes.
        $dupe = Message::where('conversation_id', $conv->id)->where('sender_id', $sender->id)
            ->where('created_at', '>=', now()->subMinutes(2))->where('body', $body)->exists();
        if ($dupe) {
            throw ValidationException::withMessages(['body' => 'You just sent this message.'])->status(429);
        }

        $message = DB::transaction(function () use ($conv, $sender, $body) {
            $m = $conv->messages()->create(['sender_id' => $sender->id, 'body' => $body]);
            $conv->update(['last_message_at' => $m->created_at]);
            ConversationParticipant::where('conversation_id', $conv->id)->where('user_id', $sender->id)
                ->update(['last_read_message_id' => $m->id]);

            return $m;
        });

        if ($notify) {
            // Push/in-app previews follow the same rule as the chat: hidden contact details until unlocked.
            $preview = app(ContactAccess::class)->conversationOpen($conv) ? $body : ContactMasker::mask($body);
            User::whereIn('id', $otherIds)->get()->each->notify(new ActivityNotification(
                'new_message', 'New message from '.$sender->displayName(), mb_strimwidth($preview, 0, 120, '…'),
                ['conversation_id' => $conv->id],
            ));
        }

        return $message;
    }

    public function unreadCount(int $userId): int
    {
        return (int) DB::table('conversation_participants as cp')
            ->join('messages as m', 'm.conversation_id', '=', 'cp.conversation_id')
            ->where('cp.user_id', $userId)->where('m.sender_id', '!=', $userId)->whereNull('m.deleted_at')
            ->whereRaw('m.id > COALESCE(cp.last_read_message_id, 0)')
            ->count();
    }
}
