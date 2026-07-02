<?php

declare(strict_types=1);

namespace OrderService\Client;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

final class PaymentServiceClient
{
    public function __construct(
        private readonly Client $httpClient,
        private readonly string $baseUri,
    ) {
    }

    /**
     * Синхронный вызов оплаты. В реальных high-load системах оплата
     * чаще делается асинхронно (заказ создаётся в статусе PENDING_PAYMENT,
     * Payment Service публикует событие payment.completed/failed),
     * но для простоты примера здесь синхронный вызов.
     */
    public function charge(string $orderId, int $amountCents, string $currency, string $customerId): PaymentResult
    {
        try {
            $response = $this->httpClient->post("{$this->baseUri}/payments", [
                'json' => [
                    'order_id' => $orderId,
                    'amount_cents' => $amountCents,
                    'currency' => $currency,
                    'customer_id' => $customerId,
                ],
                'timeout' => 5.0,
            ]);

            $data = json_decode((string) $response->getBody(), true);

            return new PaymentResult(
                success: $data['status'] === 'completed',
                transactionId: $data['transaction_id'] ?? null,
                failureReason: $data['failure_reason'] ?? null,
            );
        } catch (GuzzleException $e) {
            return new PaymentResult(success: false, transactionId: null, failureReason: 'Payment service unavailable: ' . $e->getMessage());
        }
    }
}

final class PaymentResult
{
    public function __construct(
        public readonly bool $success,
        public readonly ?string $transactionId,
        public readonly ?string $failureReason,
    ) {
    }
}
