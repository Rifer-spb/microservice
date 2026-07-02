<?php

declare(strict_types=1);

namespace OrderService\MessageQueue;

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

/**
 * Публикует события в RabbitMQ через exchange типа "topic".
 *
 * Паттерн "Event-Driven" / "Choreography": Order Service не знает,
 * кто слушает событие order.created — это может быть Notification Service,
 * Analytics Service, Loyalty Service и т.д. Они просто подписываются
 * на нужный routing key. Это снижает связность между сервисами
 * по сравнению с прямыми HTTP-вызовами.
 */
final class EventPublisher
{
    private const EXCHANGE = 'orders.events';

    public function __construct(private readonly AMQPStreamConnection $connection)
    {
    }

    public function publish(string $eventName, array $payload): void
    {
        $channel = $this->connection->channel();

        $channel->exchange_declare(self::EXCHANGE, 'topic', false, true, false);

        $message = new AMQPMessage(
            json_encode([
                'event' => $eventName,
                'payload' => $payload,
                'occurred_at' => (new \DateTimeImmutable())->format(DATE_ATOM),
                'event_id' => bin2hex(random_bytes(16)), // для идемпотентности на стороне consumer'а
            ], JSON_UNESCAPED_UNICODE),
            ['content_type' => 'application/json', 'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
        );

        // routing key вида "order.created" позволяет consumer'ам
        // подписываться как на конкретное событие, так и на "order.*"
        $channel->basic_publish($message, self::EXCHANGE, $eventName);

        $channel->close();
    }
}
