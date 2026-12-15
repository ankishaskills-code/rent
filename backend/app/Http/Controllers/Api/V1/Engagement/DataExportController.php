<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Enquiry;
use App\Models\Message;
use App\Models\Payment;
use App\Models\VisitRequest;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GET /me/export — a copy of the personal data we hold about the requester (right to access under India's DPDP Act).
 * Other people's personal data is excluded: counterparts appear by display name only.
 */
class DataExportController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $u = $request->user()->load('ownerProfile', 'tenantProfile', 'roommateProfile.preferences', 'roommateProfile.localities:id,name');
        AuditLogger::log('user.data_exported', $u);

        $data = [
            'generated_at' => now()->toIso8601String(),
            'account' => $u->only(['id', 'name', 'phone', 'email', 'locale', 'status', 'created_at', 'last_login_at']) + ['roles' => $u->getRoleNames()],
            'owner_profile' => $u->ownerProfile?->only(['type', 'business_name', 'rera_number', 'gstin', 'about', 'verification_status']),
            'tenant_profile' => $u->tenantProfile?->only(['gender', 'occupation', 'occupation_type', 'preferred_city_id']),
            'roommate_profile' => $u->roommateProfile ? $u->roommateProfile->only(['display_name', 'age', 'gender', 'looking_for_gender', 'occupation', 'occupation_type',
                'budget_min', 'budget_max', 'move_in_date', 'move_in_when', 'sharing_pref', 'intro', 'is_visible', 'qualification', 'qualification_subject', 'activities', 'course', 'college', 'exams', 'exam_other', 'coaching', 'home_state', 'home_district', 'home_village']) + [
                    'lifestyle' => $u->roommateProfile->preferences?->only(['food', 'smoking', 'drinking', 'sleep_schedule', 'cleanliness', 'guests', 'pets_ok']),
                    'localities' => $u->roommateProfile->localities->pluck('name'),
                ] : null,
            'listings' => $u->properties()->withTrashed()->get(['public_id', 'title', 'status', 'rent', 'deposit', 'address', 'created_at']),
            'saved_listings' => DB::table('favourites')->join('properties', 'properties.id', '=', 'favourites.property_id')
                ->where('favourites.user_id', $u->id)->get(['properties.public_id', 'properties.title', 'favourites.created_at']),
            'enquiries_sent' => Enquiry::where('tenant_id', $u->id)->with('property:id,title')->get()->map(fn ($e) => ['listing' => $e->property?->title, 'message' => $e->message, 'status' => $e->status, 'at' => $e->created_at]),
            'visit_requests' => VisitRequest::where('tenant_id', $u->id)->with('property:id,title')->get()->map(fn ($v) => ['listing' => $v->property?->title, 'preferred_at' => $v->preferred_at, 'status' => $v->status]),
            'contact_unlocks' => DB::table('contact_unlocks')->join('properties', 'properties.id', '=', 'contact_unlocks.property_id')
                ->where('contact_unlocks.user_id', $u->id)->get(['properties.title', 'contact_unlocks.source', 'contact_unlocks.created_at']),
            'messages_sent' => Message::where('sender_id', $u->id)->latest('id')->limit(5000)->get(['conversation_id', 'body', 'created_at']),
            'payments' => Payment::where('user_id', $u->id)->with('invoice:id,payment_id,number')->get(['id', 'status', 'amount_total', 'tax', 'paid_at', 'created_at'])
                ->map(fn ($p) => $p->only(['status', 'amount_total', 'tax', 'paid_at', 'created_at']) + ['invoice' => $p->invoice?->number]),
            'verification_submissions' => DB::table('verifications')->where('user_id', $u->id)->get(['type', 'document_type', 'document_last4', 'status', 'created_at']),
            'devices' => DB::table('device_tokens')->where('user_id', $u->id)->get(['platform', 'last_used_at']),
        ];

        return response()->json(['data' => $data], 200, ['Content-Disposition' => 'attachment; filename="my-rentmyghar-data.json"']);
    }
}
