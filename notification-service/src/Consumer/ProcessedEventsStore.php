<?php

declare(strict_types=1);

namespace NotificationService\Consumer;

/**
 * В реальном проекте это Redis с TTL (например, SETNX event_id с TTL 24ч),
 * а не in-memory массив — consumer обычно работает как отдельный
 * долгоживущий процесс (supervisor/systemd unit), и при перезапуске
 * данные не должны теряться.
 */
final class ProcessedEventsStore
{
    public function __construct(private readonly \Redis $redis)
    {
    }

    public function wasProcessed(string $eventId): bool
    {
        return (bool) $this->redis->exists("processed_event:{$eventId}");
    }

    public function markProcessed(string $eventId): void
    {
        $this->redis->set("processed_event:{$eventId}", '1', ['EX' => 86400]);
    }
}
