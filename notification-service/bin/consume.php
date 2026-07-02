<?php

declare(strict_types=1);

use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use NotificationService\Consumer\OrderEventsConsumer;
use NotificationService\Consumer\ProcessedEventsStore;
use NotificationService\Service\NotificationSender;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;

require __DIR__ . '/../vendor/autoload.php';

$logger = new Logger('notification-service');
$logger->pushHandler(new StreamHandler('php://stdout', Logger::INFO));

$amqpConnection = new AMQPStreamConnection(
    getenv('RABBITMQ_HOST') ?: 'rabbitmq',
    (int) (getenv('RABBITMQ_PORT') ?: 5672),
    getenv('RABBITMQ_USER') ?: 'guest',
    getenv('RABBITMQ_PASSWORD') ?: 'guest',
);

$redis = new Redis();
$redis->connect(getenv('REDIS_HOST') ?: 'redis');

$transport = Transport::fromDsn(getenv('MAILER_DSN') ?: 'smtp://mailhog:1025');
$mailer = new Mailer($transport);

$consumer = new OrderEventsConsumer(
    $amqpConnection,
    new NotificationSender($mailer, $logger),
    $logger,
    new ProcessedEventsStore($redis),
);

// Если воркер падает (например, временная недоступность RabbitMQ),
// в production его перезапускает supervisor/k8s restart policy.
$consumer->run();
