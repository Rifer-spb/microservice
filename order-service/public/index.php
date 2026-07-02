<?php

declare(strict_types=1);

use DI\ContainerBuilder;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use GuzzleHttp\Client;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use OrderService\Client\PaymentServiceClient;
use OrderService\Client\ProductServiceClient;
use OrderService\Controller\OrderController;
use OrderService\MessageQueue\EventPublisher;
use OrderService\Repository\OrderRepository;
use OrderService\Service\CreateOrderService;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use Psr\Log\LoggerInterface;
use Slim\Factory\AppFactory;

require __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

$containerBuilder = new ContainerBuilder();
$containerBuilder->addDefinitions([
    LoggerInterface::class => function () {
        $logger = new Logger('order-service');
        $logger->pushHandler(new StreamHandler('php://stdout', Logger::INFO));
        return $logger;
    },

    Connection::class => function () {
        return DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => $_ENV['DB_HOST'] ?? 'order-db',
            'dbname' => $_ENV['DB_NAME'] ?? 'orders',
            'user' => $_ENV['DB_USER'] ?? 'postgres',
            'password' => $_ENV['DB_PASSWORD'] ?? 'postgres',
        ]);
    },

    AMQPStreamConnection::class => function () {
        return new AMQPStreamConnection(
            $_ENV['RABBITMQ_HOST'] ?? 'rabbitmq',
            $_ENV['RABBITMQ_PORT'] ?? 5672,
            $_ENV['RABBITMQ_USER'] ?? 'guest',
            $_ENV['RABBITMQ_PASSWORD'] ?? 'guest',
        );
    },

    ProductServiceClient::class => function ($c) {
        return new ProductServiceClient(
            new Client(),
            $c->get(LoggerInterface::class),
            $_ENV['PRODUCT_SERVICE_URL'] ?? 'http://product-service:8080'
        );
    },

    PaymentServiceClient::class => function () {
        return new PaymentServiceClient(
            new Client(),
            $_ENV['PAYMENT_SERVICE_URL'] ?? 'http://payment-service:8080'
        );
    },
]);

$container = $containerBuilder->build();
AppFactory::setContainer($container);
$app = AppFactory::create();

$app->addBodyParsingMiddleware();
$app->addErrorMiddleware((bool) ($_ENV['APP_DEBUG'] ?? false), true, true);

$app->post('/orders', [OrderController::class, 'create']);
$app->get('/orders/{id}', [OrderController::class, 'show']);
$app->get('/health', [OrderController::class, 'health']);

$app->run();
