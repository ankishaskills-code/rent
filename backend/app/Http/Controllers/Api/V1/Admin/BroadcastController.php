<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendBroadcast;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Announcements to users as in-app notifications (notifications.send). Push/email channels are added later. */
class BroadcastController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:80'], 'body' => ['required', 'string', 'max:300'],
            'audience' => ['required', Rule::in(['all', 'tenants', 'owners'])], 'city_id' => ['nullable', 'exists:cities,id'],
            'link' => ['nullable', 'string', 'max:200', 'regex:#^/(?!/)#'],
        ]);
        SendBroadcast::dispatch($data, $request->user()->id);
        AuditLogger::log('broadcast.sent', null, null, $data);

        return response()->json(['message' => 'Announcement queued.'], 202);
    }
}
