<?php

namespace App\Http\Middleware;

use App\Models\Property;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff posting a listing for an owner may only work on it while it is a draft
 * (also for super admins, who otherwise pass every policy). After submit, only the owner edits it.
 */
class AssistDraftOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');
        if ($property instanceof Property && $property->status !== Property::DRAFT) {
            return response()->json(['message' => 'This listing has been submitted. Only its owner can edit it now.', 'code' => 'not_a_draft'], 403);
        }

        return $next($request);
    }
}
