<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\WebhookEvent;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentGateway;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * POST /webhooks/razorpay — the source of truth for payment state.
 * Rejects anything without a valid X-Razorpay-Signature; deduplicates on X-Razorpay-Event-Id.
 */
class RazorpayWebhookController extends Controller
{
    public function __construct(private BillingService $billing, private PaymentGateway $gateway) {}

    public function __invoke(Request $request): JsonResponse
    {
        $raw = $request->getContent();
        $signature = (string) $request->header('X-Razorpay-Signature');

        if ($signature === '' || ! $this->gateway->verifyWebhookSignature($raw, $signature)) {
            Log::warning('Rejected Razorpay webhook with invalid signature', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        $payload = json_decode($raw, true);
        if (! is_array($payload) || empty($payload['event'])) {
            return response()->json(['message' => 'Malformed payload.'], 400);
        }
        $eventId = (string) ($request->header('X-Razorpay-Event-Id') ?: hash('sha256', $raw));

        try {
            $event = WebhookEvent::create(['gateway' => 'razorpay', 'event_id' => $eventId, 'event' => $payload['event'],
                'signature_valid' => true, 'payload' => $payload]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'Already processed.']); // Razorpay retries — idempotent
        }

        try {
            $this->handle($payload);
            $event->update(['processed_at' => now()]);
        } catch (\Throwable $e) {
            $event->update(['error' => mb_substr($e->getMessage(), 0, 250)]);
            Log::error('Razorpay webhook processing failed', ['event' => $eventId, 'error' => $e->getMessage()]);
            $event->delete(); // let Razorpay's retry process it again

            return response()->json(['message' => 'Processing failed.'], 500);
        }

        return response()->json(['message' => 'ok']);
    }

    private function handle(array $payload): void
    {
        $entity = $payload['payload']['payment']['entity'] ?? null;
        $orderId = $entity['order_id'] ?? ($payload['payload']['order']['entity']['id'] ?? null);
        if (! $orderId) {
            return;
        }
        $payment = Payment::where('gateway_order_id', $orderId)->first();
        if (! $payment) {
            Log::info('Webhook for unknown order', ['order' => $orderId, 'event' => $payload['event']]);

            return;
        }

        match ($payload['event']) {
            'payment.captured', 'order.paid' => $this->billing->markPaid($payment, $entity['id'] ?? null, (int) ($entity['amount'] ?? $payload['payload']['order']['entity']['amount_paid'] ?? 0), 'webhook'),
            'payment.failed' => $this->billing->markFailed($payment, $entity['id'] ?? null, (string) ($entity['error_description'] ?? 'failed')),
            default => null,
        };
    }
}
