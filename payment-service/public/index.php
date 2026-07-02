<?php

declare(strict_types=1);

use Slim\Factory\AppFactory;

require __DIR__ . '/../vendor/autoload.php';

$app = AppFactory::create();
$app->addBodyParsingMiddleware();
$app->addErrorMiddleware(true, true, true);

/**
 * Упрощённая симуляция: в реальности здесь интеграция со Stripe/Adyen/
 * локальным эквайером, идемпотентные ключи, вебхуки для асинхронного
 * подтверждения и т.д. Здесь — только чтобы показать контракт API.
 */
$app->post('/payments', function ($request, $response) {
    $body = json_decode((string) $request->getBody(), true);

    // Симулируем 95% успешных платежей
    $success = random_int(1, 100) <= 95;

    $result = $success
        ? [
            'status' => 'completed',
            'transaction_id' => 'tx_' . bin2hex(random_bytes(12)),
            'order_id' => $body['order_id'],
        ]
        : [
            'status' => 'failed',
            'failure_reason' => 'card_declined',
            'order_id' => $body['order_id'],
        ];

    $response->getBody()->write(json_encode($result));
    return $response->withHeader('Content-Type', 'application/json')->withStatus($success ? 200 : 402);
});

$app->get('/health', function ($request, $response) {
    $response->getBody()->write(json_encode(['status' => 'ok', 'service' => 'payment-service']));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->run();
