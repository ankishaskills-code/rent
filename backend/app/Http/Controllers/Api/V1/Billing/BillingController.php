<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentGateway;
use App\Services\Engagement\ContactAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class BillingController extends Controller
{
    public function __construct(private BillingService $billing, private PaymentGateway $gateway) {}

    /** POST /billing/quote — { plan_code, coupon? } price preview incl. coupon and GST. */
    public function quote(Request $request): JsonResponse
    {
        abort_unless(\App\Support\Billing::paidPlansEnabled(), 403, 'Everything on RentMyGhar is free right now, so there is nothing to buy.');
        $data = $request->validate(['plan_code' => ['required', 'string'], 'coupon' => ['nullable', 'string', 'max:30']]);
        $plan = $this->paidPlan($data['plan_code']);

        return response()->json(['data' => $this->billing->quote($plan, $request->user(), $data['coupon'] ?? null)->toArray()]);
    }

    /** POST /billing/checkout — { plan_code, property_id? (listing plans), coupon? } */
    public function checkout(Request $request): JsonResponse
    {
        abort_unless(\App\Support\Billing::paidPlansEnabled(), 403, 'Everything on RentMyGhar is free right now, so there is nothing to buy.');
        $data = $request->validate([
            'plan_code' => ['required', 'string'],
            'property_id' => ['nullable', 'string', 'size:26'],
            'coupon' => ['nullable', 'string', 'max:30'],
        ]);
        $user = $request->user();
        $plan = $this->paidPlan($data['plan_code']);
        // Tenant plans (contact unlocks) are for anyone signed in; listing/account plans are for property owners.
        abort_unless($plan->scope === 'tenant' || $user->hasAnyRole(['owner', 'pg_owner', 'agent']), 403,
            'Only property owners, PG owners and agents can buy plans.');

        $property = null;
        if ($plan->scope === 'listing') {
            abort_if(empty($data['property_id']), 422, 'Choose the listing to upgrade.');
            $property = $user->properties()->where('public_id', strtolower($data['property_id']))->first();
            abort_unless($property, 404, 'Listing not found.');
            abort_unless(in_array($property->status, [Property::ACTIVE, Property::PENDING, Property::PAUSED], true), 422,
                'Only live, paused or under-review listings can be upgraded.');
        } else {
            abort_if(! empty($data['property_id']), 422, 'This plan applies to your whole account, not one listing.');
            if ($plan->scope === 'tenant') {
                abort_if((bool) app(ContactAccess::class)->missingProfile($user), 422,
                    'Complete your registration (name, gender, student or working) before buying a tenant plan.');
            }
        }

        $result = $this->billing->checkout($user, $plan, $property, $data['coupon'] ?? null);
        $payment = $result['payment'];

        return response()->json(['data' => [
            'payment_id' => $payment->id,
            'status' => $payment->status, // "captured" if a 100% coupon covered it
            'quote' => $result['quote']->toArray(),
            // Everything the Razorpay Checkout widget needs. The key secret never leaves the server.
            'checkout' => $result['order'] ? [
                'key' => $this->gateway->publicKey(),
                'order_id' => $result['order']['id'],
                'amount' => $payment->amount_total,
                'currency' => 'INR',
                'name' => config('rentmatch.brand'),
                'description' => $plan->name.($property ? ' — '.$property->title : ''),
                'prefill' => ['name' => $user->name, 'contact' => '+'.$user->phone, 'email' => $user->email],
            ] : null,
        ]], 201);
    }

    /**
     * POST /billing/verify — Checkout success callback { razorpay_order_id, razorpay_payment_id, razorpay_signature }.
     * Activation happens only after the signature is valid AND Razorpay confirms the payment is captured.
     */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'razorpay_order_id' => ['required', 'string', 'max:64'],
            'razorpay_payment_id' => ['required', 'string', 'max:64'],
            'razorpay_signature' => ['required', 'string', 'max:128'],
        ]);
        $payment = Payment::where('gateway_order_id', $data['razorpay_order_id'])->where('user_id', $request->user()->id)->firstOrFail();
        $status = $payment->status === 'captured' ? 'captured'
            : $this->billing->confirmFromCallback($payment, $data['razorpay_payment_id'], $data['razorpay_signature']);

        return response()->json(['data' => ['payment_id' => $payment->id, 'status' => $status,
            'message' => match ($status) {
                'captured' => 'Payment successful. Your plan is active.',
                'failed' => 'Payment failed. No money was taken, or it will be auto-refunded by your bank.',
                default => 'Payment received and being confirmed. This usually takes under a minute.',
            }]]);
    }

    /** GET /billing/payments/{payment} — poll status after checkout. */
    public function payment(Request $request, Payment $payment): JsonResponse
    {
        abort_unless($payment->user_id === $request->user()->id, 404);

        return response()->json(['data' => $this->presentPayment($payment->load('subscription.plan', 'subscription.property', 'invoice'))]);
    }

    /** GET /billing/payments — history. */
    public function payments(Request $request): JsonResponse
    {
        $page = Payment::where('user_id', $request->user()->id)->with('subscription.plan', 'subscription.property', 'invoice')->latest('id')->paginate(20);

        return response()->json(['data' => $page->getCollection()->map(fn ($p) => $this->presentPayment($p))->values(),
            'meta' => ['total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }

    /** GET /billing/subscriptions — current and past. */
    public function subscriptions(Request $request): JsonResponse
    {
        $subs = Subscription::where('user_id', $request->user()->id)->whereIn('status', ['active', 'expired', 'cancelled'])
            ->with('plan', 'property')->latest('id')->limit(100)->get();

        return response()->json(['data' => $subs->map(fn ($s) => [
            'id' => $s->id, 'plan' => $s->plan->only(['code', 'name', 'scope']), 'status' => $s->status,
            'credits' => $s->credits_total !== null ? ['total' => $s->credits_total, 'used' => $s->credits_used] : null,
            'is_current' => $s->status === 'active' && $s->starts_at <= now() && $s->ends_at > now(),
            'listing' => $s->property ? ['id' => $s->property->public_id, 'title' => $s->property->title] : null,
            'starts_at' => $s->starts_at, 'ends_at' => $s->ends_at,
        ])]);
    }

    /** GET /billing/invoices/{invoice}/pdf — owner of the invoice or staff with payments.view. */
    public function invoicePdf(Request $request, Invoice $invoice): Response
    {
        $user = $request->user();
        abort_unless($invoice->user_id === $user->id || $user->can('payments.view'), 404);
        $invoice->load('payment.subscription.plan');

        $pdf = Pdf::loadView('invoices.pdf', [
            'invoice' => $invoice,
            'seller' => [
                'name' => Setting::get('seller_legal_name') ?: config('rentmatch.brand'),
                'gstin' => Setting::get('seller_gstin'),
                'address' => Setting::get('seller_address'),
            ],
        ])->setPaper('a4');

        return $pdf->download(str_replace('/', '-', $invoice->number).'.pdf');
    }

    private function paidPlan(string $code): SubscriptionPlan
    {
        $plan = SubscriptionPlan::where('code', $code)->where('is_active', true)->first();
        abort_unless($plan, 404, 'Plan not found.');
        abort_if($plan->price <= 0, 422, 'The free plan does not need a purchase.');

        return $plan;
    }

    private function presentPayment(Payment $p): array
    {
        return [
            'id' => $p->id, 'status' => $p->status, 'failure_reason' => $p->status === 'failed' ? $p->failure_reason : null,
            'plan' => $p->subscription?->plan?->only(['code', 'name']),
            'listing' => $p->subscription?->property ? ['id' => $p->subscription->property->public_id, 'title' => $p->subscription->property->title] : null,
            'subtotal' => $p->amount_subtotal, 'discount' => $p->discount, 'tax' => $p->tax, 'total' => $p->amount_total,
            'paid_at' => $p->paid_at, 'refunded_at' => $p->refunded_at,
            'subscription' => $p->subscription ? ['status' => $p->subscription->status, 'starts_at' => $p->subscription->starts_at, 'ends_at' => $p->subscription->ends_at] : null,
            'invoice' => $p->invoice ? ['id' => $p->invoice->id, 'number' => $p->invoice->number] : null,
            'created_at' => $p->created_at,
        ];
    }
}
