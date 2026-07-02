<?php

declare(strict_types=1);

namespace NotificationService\Consumer;

use NotificationService\Service\NotificationSender;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;

/**
 * Слушает события из Order Service и шлёт уведомления.
 *
 * Важный момент для production: идемпотентность. Брокеры сообщений
 * (RabbitMQ) дают гарантию "at-least-once", то есть одно и то же
 * сообщение МОЖЕТ прийти дважды. Поэтому перед обработкой мы проверяем
 * event_id в локальном хранилище обработанных событий.
 */
final class OrderEventsConsumer
{
    private const EXCHANGE = 'orders.events';
    private const QUEUE = 'notification-service.order-events';

    public function __construct(
        private readonly AMQPStreamConnection $connection,
        private readonly NotificationSender $notificationSender,
        private readonly LoggerInterface $logger,
        private readonly ProcessedEventsStore $processedEvents,
    ) {
    }

    public function run(): void
    {
        $channel = $this->connection->channel();

        $channel->exchange_declare(self::EXCHANGE, 'topic', false, true, false);
        $channel->queue_declare(self::QUEUE, false, true, false, false);

        // Подписываемся на все события заказов: order.created, order.failed, ...
        $channel->queue_bind(self::QUEUE, self::EXCHANGE, 'order.*');

        $callback = function (AMQPMessage $msg) {
            $this->handleMessage($msg);
        };

        $channel->basic_qos(null, 1, null);
        $channel->basic_consume(self::QUEUE, '', false, false, false, false, $callback);

        $this->logger->info('Notification consumer started, waiting for events...');

        while ($channel->is_consuming()) {
            $channel->wait();
        }
    }

    private function handleMessage(AMQPMessage $msg): void
    {
        try {
            $data = json_decode($msg->getBody(), true, flags: JSON_THROW_ON_ERROR);

            if ($this->processedEvents->wasProcessed($data['event_id'])) {
                $this->logger->info('Duplicate event skipped', ['event_id' => $data['event_id']]);
                $msg->ack();
                return;
            }

            match ($data['event']) {
                'order.created' => $this->notificationSender->sendOrderConfirmation($data['payload']),
                'order.failed' => $this->notificationSender->sendOrderFailedNotice($data['payload']),
                default => $this->logger->warning('Unknown event type', ['event' => $data['event']]),
            };

            $this->processedEvents->markProcessed($data['event_id']);
            $msg->ack();
        } catch (\Throwable $e) {
            $this->logger->error('Failed to process event', ['error' => $e->getMessage()]);
            // requeue = false: после ошибки парсинга нет смысла повторять бесконечно,
            // в production здесь обычно настроена Dead Letter Queue (DLQ)
            $msg->nack(false, false);
        }
    }
}
