<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/** GST tax invoices with a gap-free number series per Indian financial year (Apr–Mar). */
class InvoiceService
{
    /** Seller's state code (first two digits of GSTIN); defaults to Uttar Pradesh (09). */
    private function sellerState(): string
    {
        $gstin = (string) Setting::get('seller_gstin');

        return preg_match('/^\d{2}/', $gstin) ? substr($gstin, 0, 2) : '09';
    }

    public function issue(Payment $payment): ?Invoice
    {
        if ($payment->amount_total <= 0 || $payment->invoice()->exists()) {
            return $payment->invoice;
        }
        $payment->loadMissing('user.ownerProfile', 'subscription.plan', 'subscription.property');
        $user = $payment->user;
        $buyerGstin = $user?->ownerProfile?->gstin;

        $seller = $this->sellerState();
        $pos = $buyerGstin ? substr($buyerGstin, 0, 2) : $seller; // B2C: place of supply = seller's state (local marketplace)
        $intra = $pos === $seller;
        $cgst = $intra ? intdiv($payment->tax, 2) : 0;
        $sgst = $intra ? $payment->tax - $cgst : 0;
        $igst = $intra ? 0 : $payment->tax;

        $plan = $payment->subscription?->plan;
        $desc = ($plan?->name ?? 'Subscription').($payment->subscription?->property ? ' — '.$payment->subscription->property->title : '')
            .' ('.($plan?->duration_days ?? 0).' days)';

        return Invoice::create([
            'payment_id' => $payment->id,
            'user_id' => $payment->user_id,
            'number' => $this->nextNumber(),
            'billing_name' => $user?->ownerProfile?->business_name ?: ($user?->name ?: 'Customer'),
            'description' => mb_substr($desc, 0, 250),
            'billing_gstin' => $buyerGstin,
            'billing_address' => null,
            'place_of_supply' => $pos,
            'subtotal' => $payment->amount_subtotal,
            'discount' => $payment->discount,
            'tax' => $payment->tax,
            'cgst' => $cgst, 'sgst' => $sgst, 'igst' => $igst,
            'total' => $payment->amount_total,
            'issued_on' => now('Asia/Kolkata')->toDateString(),
        ]);
    }

    /** Must be called inside the payment transaction: row lock keeps the series gap-free under concurrency. */
    public function nextNumber(): string
    {
        $now = now('Asia/Kolkata');
        $startYear = $now->month >= 4 ? $now->year : $now->year - 1;
        $series = (Setting::get('invoice_prefix', 'RM') ?: 'RM').'/'.$startYear.'-'.substr((string) ($startYear + 1), 2);

        DB::table('invoice_sequences')->insertOrIgnore(['series' => $series, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $row = DB::table('invoice_sequences')->where('series', $series)->lockForUpdate()->first();
        $next = $row->last_number + 1;
        DB::table('invoice_sequences')->where('series', $series)->update(['last_number' => $next, 'updated_at' => now()]);

        return $series.'/'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }
}
