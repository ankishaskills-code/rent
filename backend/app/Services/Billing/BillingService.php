<?php

namespace App\Services\Billing;

use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Subscriptions are activated ONLY from server-verified payment state:
 *  - a Razorpay webhook with a valid HMAC signature, or
 *  - the checkout callback after the signature is verified AND the payment is fetched from Razorpay as captured.
 * Never from a client saying "payment succeeded".
 */
class BillingService
{
    public function __construct(private PaymentGateway $gateway, private InvoiceService $invoices) {}

    public function quote(SubscriptionPlan $plan, User $user, ?string $couponCode): Quote
    {
        $subtotal = (int) $plan->price;
        $coupon = null;
        $discount = 0;
        if ($couponCode !== null && trim($couponCode) !== '') {
            $coupon = $this->validCoupon($couponCode, $plan, $user);
            $discount = $coupon->type === 'percent' ? intdiv($subtotal * (int) $coupon->value, 100) : (int) $coupon->value;
            if ($coupon->max_discount) {
                $discount = min($discount, (int) $coupon->max_discount);
            }
            $discount = min($discount, $subtotal);
        }
        // GST may only be charged by a GST-registered seller. Until a seller GSTIN is configured, no tax is added.
        $gst = Setting::get('seller_gstin') ? (int) Setting::get('gst_percent', 18) : 0;
        $taxable = $subtotal - $discount;
        $tax = (int) round($taxable * $gst / 100);

        return new Quote($plan, $subtotal, $discount, $tax, $taxable + $tax, $gst, $coupon);
    }

    /** Creates a pending subscription + payment and a gateway order. */
    public function checkout(User $user, SubscriptionPlan $plan, ?Property $property, ?string $couponCode): array
    {
        $quote = $this->quote($plan, $user, $couponCode);

        [$subscription, $payment] = DB::transaction(function () use ($user, $plan, $property, $quote) {
            $sub = Subscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'property_id' => $property?->id, 'status' => 'pending']);
            $payment = new Payment([
                'user_id' => $user->id, 'subscription_id' => $sub->id, 'coupon_id' => $quote->coupon?->id,
                'gateway' => $quote->total > 0 ? $this->gateway->name() : 'none',
                'gateway_order_id' => 'tmp_'.bin2hex(random_bytes(10)),
                'amount_subtotal' => $quote->subtotal, 'discount' => $quote->discount, 'tax' => $quote->tax,
                'amount_total' => $quote->total, 'currency' => 'INR', 'status' => 'created',
                'meta' => ['plan' => $plan->code, 'property' => $property?->public_id, 'gst_percent' => $quote->gstPercent],
            ]);
            $payment->save();

            return [$sub, $payment];
        });

        // 100% coupon: nothing to collect, activate server-side.
        if ($quote->total === 0) {
            $payment->update(['gateway_order_id' => 'free_'.$payment->id]);
            $this->markPaid($payment, null, 0, 'coupon_100');

            return ['payment' => $payment->fresh(), 'order' => null, 'quote' => $quote];
        }

        try {
            $order = $this->gateway->createOrder($quote->total, 'pay_'.$payment->id, ['payment_id' => (string) $payment->id, 'plan' => $plan->code]);
        } catch (\Throwable $e) {
            Log::error('Order creation failed', ['payment' => $payment->id, 'error' => $e->getMessage()]);
            $payment->forceFill(['status' => 'failed', 'failure_reason' => 'gateway_unavailable'])->save();
            $subscription->update(['status' => 'failed']);
            abort(503, 'Payment service is unavailable right now. Please try again in a few minutes.');
        }
        $payment->update(['gateway_order_id' => $order['id']]);

        return ['payment' => $payment->fresh(), 'order' => $order, 'quote' => $quote];
    }

    /**
     * Checkout callback: signature + server-side fetch. Returns the payment's resulting status.
     */
    public function confirmFromCallback(Payment $payment, string $paymentId, string $signature): string
    {
        if (! $this->gateway->verifyCheckoutSignature($payment->gateway_order_id, $paymentId, $signature)) {
            AuditLogger::log('payment.bad_signature', $payment);
            throw ValidationException::withMessages(['signature' => 'Payment could not be verified.']);
        }
        $remote = $this->gateway->fetchPayment($paymentId);
        if (($remote['order_id'] ?? null) !== $payment->gateway_order_id) {
            throw ValidationException::withMessages(['payment' => 'Payment does not belong to this order.']);
        }

        return match ($remote['status']) {
            'captured' => $this->markPaid($payment, $paymentId, (int) $remote['amount'], 'callback')->status,
            'failed' => $this->markFailed($payment, $paymentId, $remote['error_description'] ?? 'failed')->status,
            default => 'processing', // authorized/created → the webhook will finish it
        };
    }

    /** Idempotent: safe to call from both the callback and the webhook. */
    public function markPaid(Payment $payment, ?string $gatewayPaymentId, int $amount, string $source): Payment
    {
        $result = DB::transaction(function () use ($payment, $gatewayPaymentId, $amount, $source) {
            $p = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($p->status === 'captured') {
                return ['noop', $p];
            }
            if ($p->status === 'refunded') {
                return ['refunded', $p];
            }
            if ($amount !== (int) $p->amount_total) {
                $p->forceFill(['status' => 'failed', 'failure_reason' => "amount_mismatch: got {$amount}, expected {$p->amount_total}"])->save();
                AuditLogger::log('payment.amount_mismatch', $p, null, ['amount' => $amount], null);

                return ['mismatch', $p];
            }

            $p->forceFill(['status' => 'captured', 'gateway_payment_id' => $gatewayPaymentId, 'paid_at' => now(), 'failure_reason' => null])->save();
            $sub = $this->activate($p->subscription()->lockForUpdate()->first());

            if ($p->coupon_id) {
                DB::table('coupon_redemptions')->insertOrIgnore(['coupon_id' => $p->coupon_id, 'user_id' => $p->user_id,
                    'payment_id' => $p->id, 'discount' => $p->discount, 'created_at' => now(), 'updated_at' => now()]);
                Coupon::whereKey($p->coupon_id)->increment('used_count');
            }
            $this->invoices->issue($p);
            AuditLogger::log('payment.captured', $p, null, ['source' => $source, 'subscription' => $sub->id], $p->user_id);

            return ['paid', $p];
        });

        [$outcome, $p] = $result;
        if ($outcome === 'paid') {
            $p->loadMissing('subscription.plan', 'user');
            $p->user->notify(new ActivityNotification('subscription_purchased', $p->subscription->plan->name.' activated',
                'Active until '.$p->subscription->ends_at->timezone('Asia/Kolkata')->format('d M Y').'. Thank you!',
                ['payment_id' => $p->id]));
        }

        return $p;
    }

    public function markFailed(Payment $payment, ?string $gatewayPaymentId, string $reason): Payment
    {
        return DB::transaction(function () use ($payment, $gatewayPaymentId, $reason) {
            $p = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if (in_array($p->status, ['captured', 'refunded'], true)) {
                return $p; // a later success wins over an earlier failed attempt
            }
            $p->forceFill(['status' => 'failed', 'gateway_payment_id' => $gatewayPaymentId ?? $p->gateway_payment_id, 'failure_reason' => mb_substr($reason, 0, 250)])->save();
            $p->subscription?->update(['status' => 'failed']);

            return $p;
        });
    }

    /**
     * Starts the subscription; renewals of the same plan on the same target stack after the current period.
     * Tenant plans start at once and add their contact credits (credits from several plans add up).
     */
    private function activate(Subscription $sub): Subscription
    {
        $plan = $sub->plan;
        if ($plan->scope === 'tenant') {
            $sub->forceFill(['status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addDays($plan->duration_days),
                'credits_total' => (int) $plan->contact_credits, 'credits_used' => 0])->save();

            return $sub;
        }
        $currentEnd = Subscription::current()->where('user_id', $sub->user_id)->where('plan_id', $sub->plan_id)
            ->where('property_id', $sub->property_id)->whereKeyNot($sub->id)->max('ends_at');
        $start = $currentEnd && now()->lt($currentEnd) ? Carbon::parse($currentEnd) : now();

        $sub->forceFill(['status' => 'active', 'starts_at' => $start, 'ends_at' => $start->copy()->addDays($plan->duration_days)])->save();
        if ($sub->property_id) {
            $this->syncListingFlags(Property::withTrashed()->find($sub->property_id));
        }

        return $sub;
    }

    /** Recomputes premium/featured flags of a listing from its current subscriptions (manual admin featuring preserved). */
    public function syncListingFlags(?Property $property): void
    {
        if (! $property) {
            return;
        }
        $subs = Subscription::where('property_id', $property->id)->where('status', 'active')
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())->with('plan')->get();
        $featuredUntil = $subs->filter(fn ($s) => $s->plan->is_featured)->max('ends_at');

        $property->is_premium = $subs->contains(fn ($s) => $s->plan->is_premium_badge);
        if ($featuredUntil) {
            $property->is_featured = true;
            $property->featured_until = max($featuredUntil, $property->featured_until ?? $featuredUntil);
        } elseif ($property->featured_until && $property->featured_until->isPast()) {
            $property->is_featured = false;
        }
        $property->sort_rank = $property->computeSortRank(); // saveQuietly skips model events
        $property->saveQuietly();
    }

    /** Scheduled: expire subscriptions, refresh listing flags, send 3-day reminders, fail stale pending orders. */
    public function runHousekeeping(): array
    {
        $expired = Subscription::where('status', 'active')->where('ends_at', '<=', now())->get();
        foreach ($expired as $s) {
            $s->update(['status' => 'expired']);
            $this->syncListingFlags($s->property_id ? Property::withTrashed()->find($s->property_id) : null);
        }
        // Started-in-future renewals become current → refresh flags of listings whose subscription just started.
        Subscription::where('status', 'active')->whereNotNull('property_id')->whereBetween('starts_at', [now()->subHours(2), now()])
            ->pluck('property_id')->unique()->each(fn ($id) => $this->syncListingFlags(Property::withTrashed()->find($id)));

        $remind = Subscription::where('status', 'active')->whereNull('expiry_notified_at')
            ->whereBetween('ends_at', [now(), now()->addDays(3)])->with('plan', 'user', 'property')->get();
        foreach ($remind as $s) {
            $hasRenewal = Subscription::where('status', 'active')->where('plan_id', $s->plan_id)->where('property_id', $s->property_id)
                ->where('user_id', $s->user_id)->where('starts_at', '>=', $s->ends_at)->exists();
            if (! $hasRenewal) {
                $s->user?->notify(new ActivityNotification('subscription_expiring', $s->plan->name.' expires soon',
                    ($s->property ? $s->property->title.': ' : '').'expires on '.$s->ends_at->timezone('Asia/Kolkata')->format('d M Y').'. Renew to keep your benefits.',
                    ['subscription_id' => $s->id]));
            }
            $s->forceFill(['expiry_notified_at' => now()])->save();
        }

        // Featured periods that ended (incl. manual admin featuring) drop back in ranking.
        Property::where('sort_rank', 2)->where(fn ($q) => $q->whereNull('featured_until')->orWhere('featured_until', '<=', now()))
            ->update(['sort_rank' => DB::raw('CASE WHEN is_premium = 1 THEN 1 ELSE 0 END')]);

        $stale = Payment::where('status', 'created')->where('created_at', '<=', now()->subDay())->get();
        foreach ($stale as $p) {
            $this->markFailed($p, null, 'abandoned');
        }

        return ['expired' => $expired->count(), 'reminded' => $remind->count(), 'abandoned' => $stale->count()];
    }

    public function refund(Payment $payment, User $admin, ?string $reason): Payment
    {
        abort_unless($payment->status === 'captured', 409, 'Only captured payments can be refunded.');
        if ($payment->gateway !== 'none') {
            $r = $this->gateway->refund((string) $payment->gateway_payment_id, (int) $payment->amount_total);
            $payment->refund_id = $r['id'];
        }

        DB::transaction(function () use ($payment, $reason) {
            $payment->forceFill(['status' => 'refunded', 'refunded_at' => now()])->save();
            $sub = $payment->subscription;
            $sub?->update(['status' => 'cancelled', 'ends_at' => now()]);
            $this->syncListingFlags($sub?->property_id ? Property::withTrashed()->find($sub->property_id) : null);
            AuditLogger::log('payment.refunded', $payment, null, ['reason' => $reason]);
        });

        return $payment;
    }

    private function validCoupon(string $code, SubscriptionPlan $plan, User $user): Coupon
    {
        $c = Coupon::where('code', strtoupper(trim($code)))->first();
        $fail = fn (string $m) => throw ValidationException::withMessages(['coupon' => $m]);

        if (! $c || ! $c->is_active) {
            $fail('This coupon code is not valid.');
        }
        if (($c->valid_from && $c->valid_from->isFuture()) || ($c->valid_until && $c->valid_until->isPast())) {
            $fail('This coupon has expired or is not active yet.');
        }
        if ($c->plan_codes && ! in_array($plan->code, $c->plan_codes, true)) {
            $fail('This coupon does not apply to the selected plan.');
        }
        if ($c->max_uses !== null && $c->used_count >= $c->max_uses) {
            $fail('This coupon has reached its usage limit.');
        }
        $usedByUser = DB::table('coupon_redemptions')->where('coupon_id', $c->id)->where('user_id', $user->id)->count();
        if ($usedByUser >= $c->per_user_limit) {
            $fail('You have already used this coupon.');
        }

        return $c;
    }
}
