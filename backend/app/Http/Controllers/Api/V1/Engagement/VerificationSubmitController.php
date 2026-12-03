<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Verification;
use App\Services\Admin\VerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Owners submit identity / ownership documents for the verified badge. */
class VerificationSubmitController extends Controller
{
    public function __construct(private VerificationService $service) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => Verification::where('user_id', $request->user()->id)->latest()->get()
            ->map(fn ($v) => $v->only(['id', 'type', 'document_type', 'document_last4', 'status', 'rejection_reason', 'reviewed_at', 'expires_at', 'created_at']))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(Verification::TYPES)],
            'document_type' => ['required', Rule::in(['aadhaar', 'pan', 'passport', 'voter_id', 'driving_licence', 'electricity_bill', 'property_tax_receipt', 'sale_deed', 'rent_agreement', 'authorisation_letter'])],
            'document_last4' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{4}$/'],
            'property_id' => ['nullable', 'string', 'size:26', Rule::requiredIf(fn () => in_array($request->input('type'), ['ownership', 'authorisation'], true))],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        $user = $request->user();

        $propertyId = null;
        if (! empty($data['property_id'])) {
            $propertyId = $user->properties()->where('public_id', strtolower($data['property_id']))->value('id');
            abort_unless($propertyId, 422, 'You can only verify your own listing.');
        }
        abort_if(Verification::where('user_id', $user->id)->where('type', $data['type'])->where('property_id', $propertyId)->where('status', 'pending')->exists(),
            409, 'A verification of this type is already under review.');

        $v = $this->service->submit($user, ['type' => $data['type'], 'document_type' => $data['document_type'],
            'document_last4' => $data['document_last4'] ?? null, 'property_id' => $propertyId], $request->file('file'));

        return response()->json(['data' => $v->only(['id', 'type', 'document_type', 'status', 'created_at']),
            'message' => 'Submitted. Our team usually reviews documents within 2 working days.'], 201);
    }
}
