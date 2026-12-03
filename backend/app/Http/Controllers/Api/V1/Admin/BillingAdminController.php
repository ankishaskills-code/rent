<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Subscription;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BillingAdminController extends Controller
{
    public function __construct(private BillingService $billing) {}

    /** GET /admin/payments?status=&user=&from=&to= (payments.view) */
    public function payments(Request $request): JsonResponse
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(['created', 'captured', 'failed', 'refunded'])], 'user' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $q = Payment::with('user:id,name,phone', 'subscription.plan:id,code,name', 'invoice:id,payment_id,number')
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['user'] ?? null, fn ($q, $u) => $q->where('user_id', $u))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', $d));
        $totals = (clone $q)->where('status', 'captured')->selectRaw('COUNT(*) n, COALESCE(SUM(amount_total),0) revenue, COALESCE(SUM(tax),0) gst')->first();
        $page = $q->latest('id')->paginate(50);

        return response()->json(['data' => $page->items(), 'meta' => ['total' => $page->total(), 'last_page' => $page->lastPage(),
            'captured_count' => (int) $totals->n, 'revenue' => (int) $totals->revenue, 'gst_collected' => (int) $totals->gst]]);
    }

    /** POST /admin/payments/{payment}/refund — { reason } (payments.refund; super admin by default) */
    public function refund(Request $request, Payment $payment): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);

        return response()->json(['data' => $this->billing->refund($payment, $request->user(), $data['reason'])]);
    }

    /** GET /admin/subscriptions?status=&plan= */
    public function subscriptions(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['pending', 'active', 'expired', 'cancelled', 'failed'])], 'plan' => ['nullable', 'string']]);
        $page = Subscription::with('user:id,name,phone', 'plan:id,code,name', 'property:id,public_id,title')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('plan'), fn ($q, $p) => $q->whereHas('plan', fn ($w) => $w->where('code', $p)))
            ->latest('id')->paginate(50);

        return response()->json(['data' => $page->items(), 'meta' => ['total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }

    // ---- Coupons (coupons.manage) ----
    public function coupons(): JsonResponse
    {
        return response()->json(['data' => Coupon::latest('id')->get()]);
    }

    public function saveCoupon(Request $request, ?Coupon $coupon = null): JsonResponse
    {
        $req = $coupon ? 'sometimes' : 'required';
        $data = $request->validate([
            'code' => [$req, 'alpha_num', 'between:3,30', Rule::unique('coupons', 'code')->ignore($coupon?->id)],
            'type' => [$req, Rule::in(['flat', 'percent'])],
            'value' => [$req, 'integer', 'min:1'],
            'max_discount' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'plan_codes' => ['sometimes', 'nullable', 'array'], 'plan_codes.*' => [Rule::exists('subscription_plans', 'code')],
            'max_uses' => ['sometimes', 'nullable', 'integer', 'min:1'], 'per_user_limit' => ['sometimes', 'integer', 'between:1,100'],
            'valid_from' => ['sometimes', 'nullable', 'date'], 'valid_until' => ['sometimes', 'nullable', 'date', 'after_or_equal:today', Rule::when($request->filled('valid_from'), ['after:valid_from'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $type = $data['type'] ?? $coupon?->type;
        abort_if($type === 'percent' && ($data['value'] ?? $coupon?->value) > 100, 422, 'A percentage coupon can be at most 100.');
        $coupon ??= new Coupon;
        $coupon->fill($data)->save();
        AuditLogger::log('coupon.saved', $coupon, null, $data);

        return response()->json(['data' => $coupon], $coupon->wasRecentlyCreated ? 201 : 200);
    }
}
