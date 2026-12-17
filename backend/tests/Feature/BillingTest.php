<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingTest extends TestCase
{
    protected bool $paidPlans = true;

    private const KEY_ID = 'rzp_test_KEYID123';
    private const KEY_SECRET = 'test_key_secret_abc';
    private const WEBHOOK_SECRET = 'test_webhook_secret_xyz';

    private User $owner;
    private Property $listing;
    /** remote payment state served by the faked Razorpay API */
    private array $remote = [];
    private int $orderSeq = 0;
    private bool $gatewayDown = false;
    private ?Property $listing2 = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rentmatch.razorpay' => ['key_id' => self::KEY_ID, 'key_secret' => self::KEY_SECRET, 'webhook_secret' => self::WEBHOOK_SECRET]]);
        \App\Models\Setting::where('key', 'seller_gstin')->update(['value' => json_encode('09ABCDE1234F1Z5')]);
        \Illuminate\Support\Facades\Cache::forget('settings.all');
        $this->owner = User::factory()->withRole('owner')->create(['name' => 'Sunil Verma']);
        $this->listing = Property::factory()->active()->create(['user_id' => $this->owner->id]);

        Http::fake([
            'api.razorpay.com/v1/orders' => function ($req) {
                if ($this->gatewayDown) {
                    return Http::response(['error' => 'down'], 500);
                }

                return Http::response(['id' => 'order_T'.(++$this->orderSeq), 'amount' => $req['amount'], 'status' => 'created']);
            },
            'api.razorpay.com/v1/payments/*/refund' => Http::response(['id' => 'rfnd_1', 'status' => 'processed']),
            'api.razorpay.com/v1/payments/*' => function ($req) {
                $id = basename(parse_url($req->url(), PHP_URL_PATH));

                return isset($this->remote[$id]) ? Http::response(['id' => $id] + $this->remote[$id]) : Http::response(['error' => 'not found'], 404);
            },
        ]);
    }

    private function checkout(string $plan = 'premium_listing', array $extra = [])
    {
        return $this->actingAs($this->owner)->postJson('/api/v1/billing/checkout', ['plan_code' => $plan, 'property_id' => $this->listing->public_id] + $extra);
    }

    private function sig(string $order, string $payment): string
    {
        return hash_hmac('sha256', $order.'|'.$payment, self::KEY_SECRET);
    }

    private function webhook(array $payload, ?string $signature = null, ?string $eventId = null)
    {
        $raw = json_encode($payload);

        return $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature ?? hash_hmac('sha256', $raw, self::WEBHOOK_SECRET),
            'HTTP_X_RAZORPAY_EVENT_ID' => $eventId ?? 'evt_'.uniqid(),
        ], $raw);
    }

    private function captured(string $order, string $pay, int $amount): array
    {
        return ['entity' => 'event', 'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => ['id' => $pay, 'order_id' => $order, 'amount' => $amount, 'status' => 'captured']]]];
    }

    public function test_quote_includes_gst(): void
    {
        $this->actingAs($this->owner)->postJson('/api/v1/billing/quote', ['plan_code' => 'premium_listing'])->assertOk()
            ->assertJsonPath('data.subtotal', 19900)->assertJsonPath('data.tax', 3582)->assertJsonPath('data.total', 23482);
    }

    public function test_no_gst_without_seller_registration(): void
    {
        \App\Models\Setting::where('key', 'seller_gstin')->first()->update(['value' => null]);
        $this->actingAs($this->owner)->postJson('/api/v1/billing/quote', ['plan_code' => 'premium_listing'])
            ->assertJsonPath('data.tax', 0)->assertJsonPath('data.total', 19900)->assertJsonPath('data.gst_percent', 0);
    }

    public function test_checkout_returns_public_key_only_and_creates_pending_records(): void
    {
        $res = $this->checkout()->assertCreated();
        $res->assertJsonPath('data.checkout.key', self::KEY_ID)->assertJsonPath('data.checkout.order_id', 'order_T1')
            ->assertJsonPath('data.checkout.amount', 23482)->assertJsonPath('data.status', 'created');
        $this->assertStringNotContainsString(self::KEY_SECRET, $res->getContent());
        $this->assertSame('pending', Subscription::first()->status);
        $this->assertFalse($this->listing->fresh()->is_premium);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/orders') && $r['amount'] === 23482 && $r->hasHeader('Authorization'));
    }

    public function test_frontend_success_claim_alone_never_activates(): void
    {
        $this->checkout();
        // Forged signature
        $this->actingAs($this->owner)->postJson('/api/v1/billing/verify', ['razorpay_order_id' => 'order_T1', 'razorpay_payment_id' => 'pay_X', 'razorpay_signature' => 'forged'])
            ->assertUnprocessable();
        // Valid signature but Razorpay says only "authorized" → still not active
        $this->remote['pay_X'] = ['order_id' => 'order_T1', 'status' => 'authorized', 'amount' => 23482];
        $this->actingAs($this->owner)->postJson('/api/v1/billing/verify', ['razorpay_order_id' => 'order_T1', 'razorpay_payment_id' => 'pay_X', 'razorpay_signature' => $this->sig('order_T1', 'pay_X')])
            ->assertOk()->assertJsonPath('data.status', 'processing');
        $this->assertSame('created', Payment::first()->status);
        $this->assertFalse($this->listing->fresh()->is_premium);
        // Valid signature for a payment that belongs to a different order
        $this->remote['pay_Y'] = ['order_id' => 'order_OTHER', 'status' => 'captured', 'amount' => 23482];
        $this->actingAs($this->owner)->postJson('/api/v1/billing/verify', ['razorpay_order_id' => 'order_T1', 'razorpay_payment_id' => 'pay_Y', 'razorpay_signature' => $this->sig('order_T1', 'pay_Y')])
            ->assertUnprocessable();
    }

    public function test_callback_with_captured_payment_activates_and_issues_invoice(): void
    {
        $this->checkout();
        $this->remote['pay_OK'] = ['order_id' => 'order_T1', 'status' => 'captured', 'amount' => 23482];
        $this->actingAs($this->owner)->postJson('/api/v1/billing/verify', ['razorpay_order_id' => 'order_T1', 'razorpay_payment_id' => 'pay_OK', 'razorpay_signature' => $this->sig('order_T1', 'pay_OK')])
            ->assertOk()->assertJsonPath('data.status', 'captured');

        $sub = Subscription::first();
        $this->assertSame('active', $sub->status);
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $sub->ends_at->timestamp, 5);
        $this->assertTrue($this->listing->fresh()->is_premium);

        $inv = Invoice::first();
        $this->assertMatchesRegularExpression('#^RM/\d{4}-\d{2}/000001$#', $inv->number);
        $this->assertSame(1791, $inv->cgst);
        $this->assertSame(1791, $inv->sgst);
        $this->assertSame('subscription_purchased', $this->owner->notifications()->first()->data['event']);

        // Premium listing now allows more photos and video
        $this->actingAs($this->owner)->getJson("/api/v1/owner/properties/{$this->listing->public_id}")
            ->assertJsonPath('data.limits.max_photos', 15)->assertJsonPath('data.limits.allow_video', true);
    }

    public function test_webhook_signature_idempotency_and_amount_check(): void
    {
        $this->checkout();
        $payload = $this->captured('order_T1', 'pay_W', 23482);

        $this->webhook($payload, 'bad-signature')->assertStatus(400);
        $this->assertSame('created', Payment::first()->status);

        $this->webhook($payload, null, 'evt_1')->assertOk();
        $this->assertSame('captured', Payment::first()->status);
        $this->webhook($payload, null, 'evt_1')->assertOk()->assertJsonPath('message', 'Already processed.');
        $this->webhook($payload, null, 'evt_2')->assertOk(); // same payment, new event id → still no double activation
        $this->assertSame(1, Invoice::count());
        $this->assertSame(1, Subscription::where('status', 'active')->count());

        // Amount tampering: captured amount differs from what we charged
        $this->listing2 = Property::factory()->active()->create(['user_id' => $this->owner->id]);
        $this->actingAs($this->owner)->postJson('/api/v1/billing/checkout', ['plan_code' => 'premium_listing', 'property_id' => $this->listing2->public_id]);
        $this->webhook($this->captured('order_T2', 'pay_cheap', 100))->assertOk();
        $this->assertSame('failed', Payment::where('gateway_order_id', 'order_T2')->value('status'));
        $this->assertFalse($this->listing2->fresh()->is_premium);
    }

    public function test_failed_then_successful_retry(): void
    {
        $this->checkout();
        $this->webhook(['event' => 'payment.failed', 'payload' => ['payment' => ['entity' => ['id' => 'pay_F', 'order_id' => 'order_T1', 'amount' => 23482, 'error_description' => 'Card declined']]]])->assertOk();
        $p = Payment::first();
        $this->assertSame('failed', $p->status);
        $this->assertSame('Card declined', $p->failure_reason);
        $this->actingAs($this->owner)->getJson("/api/v1/billing/payments/{$p->id}")->assertJsonPath('data.status', 'failed');

        // Customer retries on the same order and it succeeds → success wins
        $this->webhook($this->captured('order_T1', 'pay_S', 23482))->assertOk();
        $this->assertSame('captured', $p->fresh()->status);
        $this->assertTrue($this->listing->fresh()->is_premium);
    }

    public function test_featured_plan_ranks_listing_first_and_expires(): void
    {
        $other = Property::factory()->active()->create(['published_at' => now()->addMinute()]); // newer
        $this->checkout('featured_listing');
        $this->webhook($this->captured('order_T1', 'pay_FE', 47082))->assertOk();

        $p = $this->listing->fresh();
        $this->assertTrue($p->is_featured);
        $this->assertTrue($p->is_premium);
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/properties')->assertJsonPath('data.0.id', $p->public_id)->assertJsonPath('data.0.badges.featured', true);

        $this->travel(31)->days();
        $this->artisan('billing:housekeeping')->assertSuccessful();
        $p->refresh();
        $this->assertFalse($p->is_featured);
        $this->assertFalse($p->is_premium);
        $this->assertSame('expired', Subscription::first()->status);
        $this->getJson('/api/v1/properties')->assertJsonPath('data.0.id', $other->public_id);
    }

    public function test_renewal_stacks_and_reminder_sent_once(): void
    {
        $this->checkout();
        $this->webhook($this->captured('order_T1', 'pay_1', 23482));
        $firstEnd = Subscription::first()->ends_at;

        $this->travel(28)->days();
        $this->artisan('billing:housekeeping');
        $this->artisan('billing:housekeeping');
        $this->assertSame(1, $this->owner->notifications()->where('data->event', 'subscription_expiring')->count());

        $this->checkout();
        $this->webhook($this->captured('order_T2', 'pay_2', 23482));
        $second = Subscription::latest('id')->first();
        $this->assertEquals($firstEnd->timestamp, $second->starts_at->timestamp); // starts when the first ends
        $this->travel(5)->days();
        $this->artisan('billing:housekeeping');
        $this->assertTrue($this->listing->fresh()->is_premium); // still premium via the renewal
    }

    public function test_business_plan_raises_listing_quota(): void
    {
        $this->actingAs($this->owner)->postJson('/api/v1/billing/checkout', ['plan_code' => 'business', 'property_id' => $this->listing->public_id])->assertUnprocessable();
        $this->actingAs($this->owner)->postJson('/api/v1/billing/checkout', ['plan_code' => 'business'])->assertCreated();
        $this->webhook($this->captured('order_T1', 'pay_B', 94282))->assertOk();
        $this->actingAs($this->owner)->getJson('/api/v1/owner/dashboard')->assertJsonPath('data.plan.code', 'business')
            ->assertJsonPath('data.plan.active_listings_limit', 25);
    }

    public function test_coupons(): void
    {
        Coupon::create(['code' => 'launch50', 'type' => 'percent', 'value' => 50, 'per_user_limit' => 1, 'is_active' => true]);
        Coupon::create(['code' => 'FLAT100', 'type' => 'flat', 'value' => 10000, 'plan_codes' => ['featured_listing'], 'is_active' => true]);
        Coupon::create(['code' => 'OLD', 'type' => 'flat', 'value' => 5000, 'valid_until' => now()->subDay(), 'is_active' => true]);
        Coupon::create(['code' => 'FREEBIE', 'type' => 'percent', 'value' => 100, 'max_uses' => 1, 'is_active' => true]);
        $q = fn ($code, $plan = 'premium_listing') => $this->actingAs($this->owner)->postJson('/api/v1/billing/quote', ['plan_code' => $plan, 'coupon' => $code]);

        $q('Launch50')->assertOk()->assertJsonPath('data.discount', 9950)->assertJsonPath('data.tax', 1791)->assertJsonPath('data.total', 11741);
        $q('FLAT100')->assertJsonValidationErrors('coupon');
        $q('FLAT100', 'featured_listing')->assertJsonPath('data.discount', 10000);
        $q('OLD')->assertJsonValidationErrors('coupon');
        $q('NOPE')->assertJsonValidationErrors('coupon');

        // Use LAUNCH50 once → per-user limit
        $this->checkout('premium_listing', ['coupon' => 'LAUNCH50'])->assertCreated();
        $this->webhook($this->captured('order_T1', 'pay_C', 11741))->assertOk();
        $this->assertSame(1, Coupon::where('code', 'LAUNCH50')->value('used_count'));
        $q('LAUNCH50')->assertJsonValidationErrors('coupon');

        // 100% coupon activates without a gateway order, no invoice for ₹0
        $l2 = Property::factory()->active()->create(['user_id' => $this->owner->id]);
        $this->actingAs($this->owner)->postJson('/api/v1/billing/checkout', ['plan_code' => 'premium_listing', 'property_id' => $l2->public_id, 'coupon' => 'FREEBIE'])
            ->assertCreated()->assertJsonPath('data.status', 'captured')->assertJsonPath('data.checkout', null);
        $this->assertTrue($l2->fresh()->is_premium);
        $this->assertSame(1, Invoice::count());
        $q('FREEBIE')->assertJsonValidationErrors('coupon'); // max_uses reached
    }

    public function test_access_rules(): void
    {
        $tenant = User::factory()->withRole('tenant')->create();
        $this->actingAs($tenant)->postJson('/api/v1/billing/checkout', ['plan_code' => 'business'])->assertForbidden();
        $other = Property::factory()->active()->create();
        $this->actingAs($this->owner)->postJson('/api/v1/billing/checkout', ['plan_code' => 'premium_listing', 'property_id' => $other->public_id])->assertNotFound();
        $this->actingAs($this->owner)->postJson('/api/v1/billing/checkout', ['plan_code' => 'free'])->assertUnprocessable();
        $draft = Property::factory()->create(['user_id' => $this->owner->id]);
        $this->actingAs($this->owner)->postJson('/api/v1/billing/checkout', ['plan_code' => 'premium_listing', 'property_id' => $draft->public_id])->assertUnprocessable();

        // Someone else's order can't be verified by me
        $this->checkout();
        $this->actingAs($tenant)->postJson('/api/v1/billing/verify', ['razorpay_order_id' => 'order_T1', 'razorpay_payment_id' => 'p', 'razorpay_signature' => 's'])->assertNotFound();
        $this->actingAs($tenant)->getJson('/api/v1/billing/payments/'.Payment::first()->id)->assertNotFound();
    }

    public function test_gateway_outage_fails_cleanly(): void
    {
        $this->gatewayDown = true;
        $this->checkout()->assertStatus(503);
        $this->assertSame('gateway_unavailable', Payment::first()->failure_reason);
        $this->assertSame('failed', Payment::first()->status);
        $this->assertSame('failed', Subscription::first()->status);
    }

    public function test_invoice_pdf_and_history(): void
    {
        $this->checkout();
        $this->webhook($this->captured('order_T1', 'pay_P', 23482));
        $inv = Invoice::first();

        $res = $this->actingAs($this->owner)->get("/api/v1/billing/invoices/{$inv->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->actingAs(User::factory()->create())->get("/api/v1/billing/invoices/{$inv->id}/pdf")->assertNotFound();

        $this->actingAs($this->owner)->getJson('/api/v1/billing/payments')->assertJsonPath('data.0.invoice.number', $inv->number)
            ->assertJsonPath('data.0.total', 23482);
        $this->actingAs($this->owner)->getJson('/api/v1/billing/subscriptions')->assertJsonPath('data.0.is_current', true);
    }

    public function test_invoice_numbers_are_sequential(): void
    {
        foreach ([1, 2, 3] as $i) {
            $l = $i === 1 ? $this->listing : Property::factory()->active()->create(['user_id' => $this->owner->id]);
            $this->actingAs($this->owner)->postJson('/api/v1/billing/checkout', ['plan_code' => 'premium_listing', 'property_id' => $l->public_id]);
            $this->webhook($this->captured('order_T'.$i, 'pay_'.$i, 23482));
        }
        $this->assertSame(['000001', '000002', '000003'], Invoice::orderBy('id')->pluck('number')->map(fn ($n) => substr($n, -6))->all());
    }

    public function test_refund_and_admin_billing(): void
    {
        $this->checkout();
        $this->webhook($this->captured('order_T1', 'pay_R', 23482));
        $pay = Payment::first();
        $admin = User::factory()->withRole('admin')->create();
        $super = User::factory()->withRole('super_admin')->create();

        $this->actingAs($admin)->getJson('/api/v1/admin/payments?status=captured')->assertOk()->assertJsonPath('meta.revenue', 23482)->assertJsonPath('meta.gst_collected', 3582);
        $this->actingAs($admin)->postJson("/api/v1/admin/payments/{$pay->id}/refund", ['reason' => 'Customer request'])->assertForbidden();
        $this->actingAs($super)->postJson("/api/v1/admin/payments/{$pay->id}/refund", ['reason' => 'Customer request'])->assertOk();

        Http::assertSent(fn ($r) => str_contains($r->url(), '/payments/pay_R/refund') && $r['amount'] === 23482);
        $this->assertSame('refunded', $pay->fresh()->status);
        $this->assertSame('cancelled', Subscription::first()->status);
        $this->assertFalse($this->listing->fresh()->is_premium);
        // A late duplicate "captured" webhook must not re-activate a refunded payment
        $this->webhook($this->captured('order_T1', 'pay_R', 23482), null, 'evt_late')->assertOk();
        $this->assertFalse($this->listing->fresh()->is_premium);

        $this->actingAs($admin)->postJson('/api/v1/admin/coupons', ['code' => 'DIWALI', 'type' => 'percent', 'value' => 150])->assertUnprocessable();
        $this->actingAs($admin)->postJson('/api/v1/admin/coupons', ['code' => 'DIWALI', 'type' => 'percent', 'value' => 20, 'plan_codes' => ['featured_listing']])->assertCreated();
        // End date alone (no start date) is valid; a past end date is not.
        $this->actingAs($admin)->postJson('/api/v1/admin/coupons', ['code' => 'NEWYEAR', 'type' => 'flat', 'value' => 5000, 'valid_until' => now()->addMonth()->toDateString()])->assertCreated();
        $this->actingAs($admin)->postJson('/api/v1/admin/coupons', ['code' => 'OLDONE', 'type' => 'flat', 'value' => 5000, 'valid_until' => now()->subDay()->toDateString()])->assertUnprocessable();
        $this->actingAs($admin)->getJson('/api/v1/admin/subscriptions?status=cancelled')->assertJsonPath('meta.total', 1);
        $this->actingAs($admin)->getJson('/api/v1/admin/stats')->assertJsonPath('data.revenue.total', 0); // refunded ≠ revenue
    }

    public function test_abandoned_orders_are_closed(): void
    {
        $this->checkout();
        $this->travel(25)->hours();
        $this->artisan('billing:housekeeping');
        $this->assertSame('failed', Payment::first()->status);
        $this->assertSame('abandoned', Payment::first()->failure_reason);
    }
}
