<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Plan prices & limits are editable (plans.manage). Changes apply to new purchases only. */
class PlanController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => SubscriptionPlan::orderBy('sort')->get()]);
    }

    public function update(Request $request, SubscriptionPlan $plan): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:60'], 'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'price' => ['sometimes', 'integer', 'between:0,10000000'], 'duration_days' => ['sometimes', 'integer', 'between:1,365'],
            'max_active_listings' => ['sometimes', 'nullable', 'integer', 'between:1,1000'], 'max_photos' => ['sometimes', 'integer', 'between:1,30'],
            'contact_credits' => ['sometimes', 'nullable', 'integer', 'between:1,500'],
            'allow_video' => ['sometimes', 'boolean'], 'priority_weight' => ['sometimes', 'integer', 'between:0,100'],
            'features' => ['sometimes', 'array', 'max:10'], 'features.*' => ['string', 'max:80'], 'is_active' => ['sometimes', 'boolean'],
        ]);
        abort_if(array_key_exists('contact_credits', $data) && $plan->scope !== 'tenant', 422, 'Contact credits apply to tenant plans only.');
        abort_if($plan->scope === 'tenant' && array_key_exists('contact_credits', $data) && $data['contact_credits'] === null, 422, 'A tenant plan needs a number of contact credits.');
        abort_if($plan->code === 'free' && (($data['price'] ?? 0) > 0 || ($data['is_active'] ?? true) === false), 422, 'The free plan must stay free and active.');
        $before = $plan->only(array_keys($data));
        $plan->update($data);
        \Illuminate\Support\Facades\Cache::forget('meta.faq'); // FAQ answers quote plan prices
        AuditLogger::log('plan.updated', $plan, $before, $data);

        return response()->json(['data' => $plan]);
    }
}
