<?php

declare(strict_types=1);

namespace OrderService\Client;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Log\LoggerInterface;

/**
 * Клиент для синхронного вызова Product Service.
 *
 * В крупных проектах такие клиенты обычно генерируются из OpenAPI-спеки
 * сервиса или лежат в отдельном shared-пакете (composer-пакет на внутреннем
 * Satis/Packagist), чтобы все consumers использовали один контракт.
 */
final class ProductServiceClient
{
    private const TIMEOUT_SECONDS = 2.0;
    private const MAX_RETRIES = 2;

    public function __construct(
        private readonly Client $httpClient,
        private readonly LoggerInterface $logger,
        private readonly string $baseUri,
    ) {
    }

    /**
     * @throws ProductServiceUnavailableException
     * @throws InsufficientStockException
     */
    public function reserveProduct(string $productId, int $quantity): void
    {
        $attempt = 0;
        $lastException = null;

        while ($attempt <= self::MAX_RETRIES) {
            try {
                $response = $this->httpClient->post(
                    "{$this->baseUri}/internal/products/{$productId}/reserve",
                    [
                        'json' => ['quantity' => $quantity],
                        'timeout' => self::TIMEOUT_SECONDS,
                        'headers' => [
                            'X-Service-Name' => 'order-service',
                            // В реальных системах здесь добавляется трейсинг:
                            'X-Request-Id' => $this->currentTraceId(),
                        ],
                    ]
                );

                $this->logger->info('Product reserved', ['product_id' => $productId, 'quantity' => $quantity]);
                return;
            } catch (\GuzzleHttp\Exception\ClientException $e) {
                // 409 — недостаточно остатка, это бизнес-ошибка, ретраить бессмысленно
                if ($e->getResponse()?->getStatusCode() === 409) {
                    throw new InsufficientStockException("Insufficient stock for product {$productId}");
                }
                throw new ProductServiceUnavailableException('Product service rejected request', previous: $e);
            } catch (GuzzleException $e) {
                $lastException = $e;
                $attempt++;
                $this->logger->warning('Product service call failed, retrying', [
                    'attempt' => $attempt,
                    'error' => $e->getMessage(),
                ]);
                usleep(100_000 * $attempt); // простой backoff
            }
        }

        throw new ProductServiceUnavailableException(
            'Product service unavailable after retries',
            previous: $lastException
        );
    }

    public function getProduct(string $productId): ?array
    {
        try {
            $response = $this->httpClient->get("{$this->baseUri}/products/{$productId}", [
                'timeout' => self::TIMEOUT_SECONDS,
            ]);
            return json_decode((string) $response->getBody(), true);
        } catch (GuzzleException) {
            return null;
        }
    }

    private function currentTraceId(): string
    {
        return $_SERVER['HTTP_X_REQUEST_ID'] ?? bin2hex(random_bytes(8));
    }
}
