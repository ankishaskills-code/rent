<?php

namespace App\Services\Billing;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RazorpayGateway implements PaymentGateway
{
    private const BASE = 'https://api.razorpay.com/v1';

    public function __construct(private ?string $keyId, private ?string $keySecret, private ?string $webhookSecret) {}

    public function name(): string
    {
        return 'razorpay';
    }

    public function publicKey(): ?string
    {
        return $this->keyId;
    }

    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array
    {
        $res = $this->http()->post(self::BASE.'/orders', [
            'amount' => $amountPaise, 'currency' => 'INR', 'receipt' => substr($receipt, 0, 40), 'notes' => $notes,
        ]);
        if (! $res->successful() || ! $res->json('id')) {
            throw new RuntimeException('Razorpay order creation failed ('.$res->status().')');
        }

        return ['id' => $res->json('id')];
    }

    public function fetchPayment(string $paymentId): array
    {
        $res = $this->http()->get(self::BASE.'/payments/'.rawurlencode($paymentId));
        if (! $res->successful()) {
            throw new RuntimeException('Razorpay payment fetch failed ('.$res->status().')');
        }

        return ['id' => $res->json('id'), 'order_id' => $res->json('order_id'), 'status' => (string) $res->json('status'),
            'amount' => (int) $res->json('amount'), 'error_description' => $res->json('error_description')];
    }

    public function refund(string $paymentId, int $amountPaise): array
    {
        $res = $this->http()->post(self::BASE.'/payments/'.rawurlencode($paymentId).'/refund', ['amount' => $amountPaise]);
        if (! $res->successful()) {
            throw new RuntimeException('Razorpay refund failed ('.$res->status().')');
        }

        return ['id' => $res->json('id'), 'status' => (string) $res->json('status')];
    }

    public function verifyCheckoutSignature(string $orderId, string $paymentId, string $signature): bool
    {
        return $this->keySecret !== null && $this->keySecret !== ''
            && hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, $this->keySecret), $signature);
    }

    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        return $this->webhookSecret !== null && $this->webhookSecret !== ''
            && hash_equals(hash_hmac('sha256', $rawBody, $this->webhookSecret), $signature);
    }

    private function http(): PendingRequest
    {
        if (! $this->keyId || ! $this->keySecret) {
            throw new RuntimeException('Razorpay keys are not configured (RAZORPAY_KEY_ID / RAZORPAY_KEY_SECRET).');
        }

        return Http::timeout(15)->retry(2, 300, throw: false)->withBasicAuth($this->keyId, $this->keySecret)->acceptJson();
    }
}
