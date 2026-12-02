<?php

namespace App\Services\Billing;

use App\Models\Coupon;
use App\Models\SubscriptionPlan;

/** Price breakdown in paise. GST is charged on the discounted amount. */
final class Quote
{
    public function __construct(
        public readonly SubscriptionPlan $plan,
        public readonly int $subtotal,
        public readonly int $discount,
        public readonly int $tax,
        public readonly int $total,
        public readonly int $gstPercent,
        public readonly ?Coupon $coupon = null,
    ) {}

    public function toArray(): array
    {
        return ['plan' => $this->plan->code, 'subtotal' => $this->subtotal, 'discount' => $this->discount,
            'gst_percent' => $this->gstPercent, 'tax' => $this->tax, 'total' => $this->total, 'coupon' => $this->coupon?->code];
    }
}
