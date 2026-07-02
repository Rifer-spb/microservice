<?php

declare(strict_types=1);

use DI\ContainerBuilder;
use Doctrine\DBAL\DriverManager;
use ProductService\Controller\ProductController;
use ProductService\Repository\ProductRepository;
use Slim\Factory\AppFactory;

require __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

$containerBuilder = new ContainerBuilder();
$containerBuilder->addDefinitions([
    Doctrine\DBAL\Connection::class => function () {
        return DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => $_ENV['DB_HOST'] ?? 'product-db',
            'port' => $_ENV['DB_PORT'] ?? 5432,
            'dbname' => $_ENV['DB_NAME'] ?? 'products',
            'user' => $_ENV['DB_USER'] ?? 'postgres',
            'password' => $_ENV['DB_PASSWORD'] ?? 'postgres',
        ]);
    },
]);

$container = $containerBuilder->build();
AppFactory::setContainer($container);
$app = AppFactory::create();

$app->addBodyParsingMiddleware();
$app->addErrorMiddleware((bool) ($_ENV['APP_DEBUG'] ?? false), true, true);

// --- Публичные эндпоинты (через API Gateway) ---
$app->get('/products', [ProductController::class, 'list']);
$app->get('/products/{id}', [ProductController::class, 'show']);

// --- Внутренние, для service-to-service вызовов ---
$app->post('/internal/products/{id}/reserve', [ProductController::class, 'reserveStock']);

// --- Health check для orchestrator (k8s liveness/readiness) ---
$app->get('/health', [ProductController::class, 'health']);

$app->run();
