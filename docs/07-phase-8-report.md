# Phase 8 report — Payments, subscriptions, coupons & invoices

Status: **complete** — 145 automated tests passing (17 new). Live Razorpay calls are blocked from this build environment, so the real `RazorpayGateway` client was exercised against a faked Razorpay API with genuine HMAC signatures. A real **test-mode** payment needs your Razorpay test keys (steps below).

## How a purchase works
1. Owner picks a plan → `POST /billing/checkout` → server computes price (coupon, GST), creates a **pending** subscription + payment, and a Razorpay order.
2. App/website opens Razorpay Checkout with the returned `key` and `order_id`.
3. On success the app sends the handler result to `POST /billing/verify`. The server checks the signature **and** fetches the payment from Razorpay; it activates only if Razorpay says *captured* for this exact order and amount.
4. Razorpay also calls `POST /webhooks/razorpay`; signed, deduplicated, and it activates the same (idempotent) — so a plan is never lost if the user closes the app mid-payment.
5. On activation: subscription active for the plan's duration (renewals stack after the current period), listing gets **Premium**/**Featured** badge and ranking, Business raises the listing quota, coupon usage recorded, invoice issued, user notified.

**A paid plan is never activated from a client-side "success" alone** — verified by tests (forged signature, authorized-but-not-captured, payment from a different order, tampered amount).

## Completed
- Razorpay client (orders, payment fetch, refunds, checkout & webhook signature checks); key secret never sent to clients.
- Checkout for Premium / Featured (per listing) and Business (per account); eligibility checks (owner roles, own listing, live/paused/under review).
- Quote endpoint; coupons (flat / percent, max discount, plan restriction, validity window, total & per-user limits, 100 % coupons).
- Signed, idempotent webhook with event log; payment failure handling; a later successful retry wins; amount-mismatch protection; refunded payments can't be re-activated.
- Subscription activation, renewal stacking, expiry (every 15 min), listing badge recomputation, 3-day renewal reminder (once), abandoned orders closed after 24 h.
- GST: CGST+SGST (same state) or IGST (other state, from buyer GSTIN); **GST is charged only when a seller GSTIN is configured** — otherwise a receipt without tax is issued.
- Invoices: gap-free numbering per financial year (`RM/2026-27/000001`, row-locked), PDF download (owner or finance staff).
- User: payment history, subscription history, payment status polling.
- Admin: payments with revenue & GST totals, subscriptions, refunds (super admin), coupon management; revenue stat excludes refunds.

## Bugs found & fixed
- Failed-payment paths (amount mismatch, gateway outage) couldn't save the failure reason (blocked by mass-assignment protection) → the webhook returned 500. Fixed.
- GST was being added even without GST registration → now only with a seller GSTIN.

## Files
- Migration: `2026_12_02_100900_create_billing_support_tables.php` (invoice sequences, CGST/SGST/IGST, refund fields)
- Models: `Payment`, `Coupon`, `Invoice`, `WebhookEvent`
- Services: `Billing/{PaymentGateway,RazorpayGateway,BillingService,InvoiceService,Quote}.php`
- Controllers: `Billing/{BillingController,RazorpayWebhookController}.php`, `Admin/BillingAdminController.php`
- View: `resources/views/invoices/pdf.blade.php`; package `barryvdh/laravel-dompdf`
- `routes/api.php`, `routes/console.php` (`billing:housekeeping`), `AppServiceProvider` (gateway binding, payment/webhook rate limits)
- Tests: `tests/Feature/BillingTest.php`

## Razorpay setup (you)
1. Razorpay Dashboard → switch to **Test mode** → Settings → API Keys → generate. Put `RAZORPAY_KEY_ID` and `RAZORPAY_KEY_SECRET` in the server `.env` (never in the app/website code).
2. Settings → Webhooks → Add: URL `https://<your-api-domain>/api/v1/webhooks/razorpay`, a strong secret → `RAZORPAY_WEBHOOK_SECRET`; events: `payment.captured`, `payment.failed`, `order.paid`.
3. Settings → Payment capture → **Automatic** capture.
4. Admin → Settings: `seller_legal_name`, `seller_address`, and `seller_gstin` **only if GST-registered** (please confirm GST applicability with your CA).

## Issues remaining
- Real end-to-end payment test pending your Razorpay test keys and a reachable API URL (Phase 12).
- Plan price changes apply to new purchases only (by design).
- When a Business plan expires, existing live listings stay live until their own expiry; new submissions follow the free quota.

## Next: Phase 9
Responsive **Next.js website**: homepage, search (grid/list/map, filters), listing pages, post-property wizard, tenant & owner dashboards, chat, roommate matching, PG rooms, checkout with Razorpay, admin panel UI, SEO (city/category/locality pages with real inventory only, sitemap, schema, OG), Hindi-ready.
