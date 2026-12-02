<?php

namespace App\Services\Billing;

interface PaymentGateway
{
    public function name(): string;

    /** Public key the checkout widget needs (never the secret). */
    public function publicKey(): ?string;

    /** @return array{id:string} */
    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array;

    /** @return array{id:string, order_id:?string, status:string, amount:int, error_description:?string} */
    public function fetchPayment(string $paymentId): array;

    /** @return array{id:string, status:string} */
    public function refund(string $paymentId, int $amountPaise): array;

    /** HMAC check of the checkout callback (order_id|payment_id) with the key secret. */
    public function verifyCheckoutSignature(string $orderId, string $paymentId, string $signature): bool;

    /** HMAC check of a webhook body with the webhook secret. */
    public function verifyWebhookSignature(string $rawBody, string $signature): bool;
}
