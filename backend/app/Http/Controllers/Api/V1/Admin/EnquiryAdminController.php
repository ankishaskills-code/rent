<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Enquiry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Enquiry metadata for support/abuse review. Chat contents are NOT exposed here (only via a report). */
class EnquiryAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['new', 'responded', 'closed', 'spam'])], 'user' => ['nullable', 'integer']]);
        $page = Enquiry::with('property:id,public_id,title', 'tenant:id,name', 'owner:id,name')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('user'), fn ($q, $u) => $q->where(fn ($w) => $w->where('tenant_id', $u)->orWhere('owner_id', $u)))
            ->latest('id')->paginate(50);

        return response()->json(['data' => $page->getCollection()->map(fn ($e) => [
            'id' => $e->id, 'status' => $e->status, 'property' => $e->property ? ['id' => $e->property->public_id, 'title' => $e->property->title] : null,
            'tenant' => $e->tenant?->only(['id', 'name']), 'owner' => $e->owner?->only(['id', 'name']),
            'created_at' => $e->created_at, 'responded_at' => $e->responded_at,
        ])->values(), 'meta' => ['total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }
}
