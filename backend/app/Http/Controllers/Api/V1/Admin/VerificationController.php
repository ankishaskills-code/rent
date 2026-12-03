<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Verification;
use App\Services\Admin\VerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class VerificationController extends Controller
{
    public function __construct(private VerificationService $service) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['pending', 'verified', 'rejected', 'expired'])], 'type' => ['nullable', Rule::in(Verification::TYPES)]]);
        $page = Verification::with('user:id,name,phone', 'property:id,public_id,title', 'reviewer:id,name')
            ->where('status', $request->query('status', 'pending'))
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->orderBy('created_at')->paginate(30);

        return response()->json(['data' => $page->getCollection()->map(fn ($v) => $this->present($v))->values(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** GET /admin/verifications/{verification}/document — streams the decrypted file; every view is audit-logged. */
    public function document(Verification $verification): Response
    {
        [$bytes, $mime] = $this->service->document($verification);

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="verification-'.$verification->id.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** POST /admin/verifications/{verification}/decide — { decision: verified|rejected, reason?, notes? } */
    public function decide(Request $request, Verification $verification): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['verified', 'rejected'])],
            'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        abort_unless($verification->status === 'pending', 409, 'This verification has already been decided.');
        abort_if($verification->user_id === $request->user()->id, 403, 'You can\'t review your own verification.');
        $this->service->decide($verification, $request->user(), $data['decision'], $data['reason'] ?? null, $data['notes'] ?? null);

        return response()->json(['data' => $this->present($verification->fresh(['user:id,name,phone', 'property:id,public_id,title', 'reviewer:id,name']))]);
    }

    private function present(Verification $v): array
    {
        return [
            'id' => $v->id, 'type' => $v->type, 'document_type' => $v->document_type, 'document_last4' => $v->document_last4,
            'document_mime' => $v->document_mime, 'document_size' => $v->document_size, 'has_document' => $v->document_path !== null,
            'status' => $v->status, 'rejection_reason' => $v->rejection_reason, 'admin_notes' => $v->admin_notes,
            'user' => $v->user?->only(['id', 'name', 'phone']),
            'property' => $v->property ? ['id' => $v->property->public_id, 'title' => $v->property->title] : null,
            'reviewed_by' => $v->reviewer?->name, 'reviewed_at' => $v->reviewed_at, 'expires_at' => $v->expires_at, 'created_at' => $v->created_at,
        ];
    }
}
