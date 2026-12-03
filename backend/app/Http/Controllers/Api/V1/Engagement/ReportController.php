<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\Property;
use App\Models\Report;
use App\Models\RoommateProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** POST /reports — report a listing, user, roommate profile or message. Reviewed in the admin panel. */
class ReportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['property', 'user', 'roommate_profile', 'message'])],
            'id' => ['required', 'string', 'max:26'],
            'reason' => ['required', Rule::in(Report::REASONS)],
            'details' => ['nullable', 'string', 'max:1000', 'required_if:reason,other'],
        ]);
        $me = $request->user();

        $target = match ($data['type']) {
            'property' => Property::where('public_id', strtolower($data['id']))->firstOrFail(),
            'user' => User::findOrFail((int) $data['id']),
            'roommate_profile' => RoommateProfile::findOrFail((int) $data['id']),
            'message' => Message::findOrFail((int) $data['id']),
        };
        // Messages can only be reported by someone in that conversation.
        if ($target instanceof Message) {
            abort_unless($target->conversation->hasParticipant($me->id) && $target->sender_id !== $me->id, 404);
        }
        abort_if(($target instanceof User && $target->id === $me->id) || ($target instanceof Property && $target->user_id === $me->id), 422, 'You can\'t report yourself.');

        $exists = Report::where('reporter_id', $me->id)->where('reportable_type', $target->getMorphClass())
            ->where('reportable_id', $target->getKey())->whereIn('status', ['open', 'reviewing'])->exists();
        abort_if($exists, 409, 'You have already reported this. Our team is reviewing it.');
        abort_if(Report::where('reporter_id', $me->id)->where('created_at', '>=', now()->subDay())->count() >= 10, 429, 'Too many reports today.');

        Report::create(['reporter_id' => $me->id, 'reportable_type' => $target->getMorphClass(), 'reportable_id' => $target->getKey(),
            'reason' => $data['reason'], 'details' => $data['details'] ?? null]);

        return response()->json(['message' => 'Thanks — our team will review this report.'], 201);
    }
}
