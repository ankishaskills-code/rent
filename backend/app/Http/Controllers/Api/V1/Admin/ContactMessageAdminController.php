<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Help messages" inbox: messages from the Contact us form (reports.view / reports.resolve). */
class ContactMessageAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(['new', 'done'])]]);
        $status = $f['status'] ?? 'new';
        $page = ContactMessage::with(['user:id,name', 'handler:id,name'])->where('status', $status)
            ->when($status === 'new', fn ($q) => $q->oldest(), fn ($q) => $q->latest('handled_at'))->paginate(30);

        return response()->json([
            'data' => $page->getCollection()->map(fn (ContactMessage $m) => [
                'id' => $m->id, 'name' => $m->name, 'phone' => $m->phone, 'email' => $m->email,
                'topic' => $m->topic, 'topic_name' => ContactMessage::TOPICS[$m->topic] ?? $m->topic,
                'message' => $m->message, 'rating' => $m->rating,
                'source' => $m->source, 'source_name' => ContactMessage::SOURCES[$m->source] ?? null, 'status' => $m->status, 'reply_note' => $m->reply_note,
                'user' => $m->user ? ['id' => $m->user->id, 'name' => $m->user->name] : null,
                'handled_by' => $m->handler?->name, 'handled_at' => $m->handled_at, 'created_at' => $m->created_at,
            ])->values(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** POST /admin/contact-messages/{message}/done — mark as handled, with an optional note. */
    public function done(Request $request, ContactMessage $message): JsonResponse
    {
        $data = $request->validate(['reply_note' => ['nullable', 'string', 'max:500']]);
        $message->update(['status' => 'done', 'reply_note' => $data['reply_note'] ?? null, 'handled_by' => $request->user()->id, 'handled_at' => now()]);
        AuditLogger::log('contact_message.done', $message);

        return response()->json(['message' => 'Marked as done.']);
    }
}
