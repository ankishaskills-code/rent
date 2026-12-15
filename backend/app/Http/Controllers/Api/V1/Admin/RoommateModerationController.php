<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\RoommateProfile;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class RoommateModerationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['active', 'hidden', 'suspended'])], 'city' => ['nullable', 'integer']]);
        $page = RoommateProfile::with('user:id,name,phone,status', 'city:id,name')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('city'), fn ($q, $c) => $q->where('city_id', $c))
            ->latest('updated_at')->paginate(30);

        return response()->json(['data' => $page->getCollection()->map(fn ($p) => [
            'id' => $p->id, 'display_name' => $p->display_name, 'intro' => $p->intro, 'gender' => $p->gender, 'age' => $p->age,
            'photo_url' => $p->photo_path ? Storage::disk('public')->url($p->photo_path) : null, 'status' => $p->status,
            'moderation_reason' => $p->moderation_reason, 'is_visible' => $p->is_visible, 'city' => $p->city?->name,
            'user' => $p->user?->only(['id', 'name', 'phone', 'status']), 'updated_at' => $p->updated_at,
            // Background, for moderation (staff only).
            'move_in' => $p->moveInLabel(), 'occupation' => $p->occupation, 'qualification' => $p->qualification, 'qualification_subject' => $p->qualification_subject,
            'activities' => $p->activities ?? [], 'course' => $p->course, 'college' => $p->college, 'exams' => $p->exams ?? [], 'exam_other' => $p->exam_other,
            'coaching' => $p->coaching, 'home_state' => $p->home_state, 'home_district' => $p->home_district, 'home_village' => $p->home_village,
        ])->values(), 'meta' => ['total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }

    /** POST /admin/roommates/{profile}/status — { status: active|suspended, reason?, remove_photo? } */
    public function status(Request $request, int $profile): JsonResponse
    {
        $p = RoommateProfile::findOrFail($profile);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'suspended'])],
            'reason' => ['required_if:status,suspended', 'nullable', 'string', 'max:255'], 'remove_photo' => ['sometimes', 'boolean']]);
        if (! empty($data['remove_photo']) && $p->photo_path) {
            Storage::disk('public')->delete($p->photo_path);
            $p->photo_path = null;
        }
        $p->forceFill(['status' => $data['status'], 'moderation_reason' => $data['reason'] ?? null])->save();
        AuditLogger::log('roommate.'.$data['status'], $p, null, $data);

        return response()->json(['data' => $p->only(['id', 'status', 'moderation_reason', 'photo_path'])]);
    }
}
