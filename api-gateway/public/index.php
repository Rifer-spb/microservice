<?php

declare(strict_types=1);

use ApiGateway\Controller\GatewayController;
use ApiGateway\Middleware\AuthMiddleware;
use GuzzleHttp\Client;
use Slim\Factory\AppFactory;

require __DIR__ . '/../vendor/autoload.php';

$app = AppFactory::create();
$app->addBodyParsingMiddleware();
$app->addErrorMiddleware(true, true, true);

$controller = new GatewayController(new Client());
$authMiddleware = new AuthMiddleware($_ENV['JWT_SECRET'] ?? 'change-me-in-production');

// Health check без авторизации — для readiness probe
$app->get('/health', function ($request, $response) {
    $response->getBody()->write(json_encode(['status' => 'ok', 'service' => 'api-gateway']));
    return $response->withHeader('Content-Type', 'application/json');
});

// Все остальные запросы проксируются во внутренние сервисы,
// предварительно проходя через middleware авторизации
$app->group('', function ($group) use ($controller) {
    $group->any('/{resource}[/{path:.*}]', [$controller, 'proxy']);
})->add($authMiddleware);

$app->run();
