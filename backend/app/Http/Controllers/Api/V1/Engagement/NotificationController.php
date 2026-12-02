<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['unread' => ['nullable', 'boolean']]);
        $page = $request->user()->notifications()->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))->paginate(30);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($n) => ['id' => $n->id, 'data' => $n->data, 'read' => $n->read_at !== null, 'at' => $n->created_at])->values(),
            'meta' => ['unread' => $request->user()->unreadNotifications()->count(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** POST /notifications/read — { ids?: [...] } (omit ids = mark all) */
    public function markRead(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['nullable', 'array', 'max:100'], 'ids.*' => ['uuid']]);
        $request->user()->unreadNotifications()
            ->when($data['ids'] ?? null, fn ($q, $ids) => $q->whereIn('id', $ids))
            ->update(['read_at' => now()]);

        return response()->json(['unread' => $request->user()->unreadNotifications()->count()]);
    }
}
