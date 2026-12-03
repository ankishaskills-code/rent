<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Read-only audit trail (audit.view). */
class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['action' => ['nullable', 'string', 'max:60'], 'actor' => ['nullable', 'integer'],
            'subject_type' => ['nullable', 'string', 'max:40'], 'subject_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $page = AuditLog::with('actor:id,name')
            ->when($f['action'] ?? null, fn ($q, $a) => str_ends_with($a, '.') ? $q->where('action', 'like', $a.'%') : $q->where('action', $a))
            ->when($f['actor'] ?? null, fn ($q, $a) => $q->where('actor_id', $a))
            ->when($f['subject_type'] ?? null, fn ($q, $t) => $q->where('subject_type', 'like', '%'.$t))
            ->when($f['subject_id'] ?? null, fn ($q, $id) => $q->where('subject_id', $id))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', $d))
            ->latest('id')->paginate(50);

        return response()->json(['data' => $page->items(), 'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }
}
