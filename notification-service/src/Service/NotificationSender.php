<?php

declare(strict_types=1);

namespace NotificationService\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class NotificationSender
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function sendOrderConfirmation(array $payload): void
    {
        $this->logger->info('Sending order confirmation', ['order_id' => $payload['order_id']]);

        $email = (new Email())
            ->from('orders@shop.example')
            ->to($this->resolveCustomerEmail($payload['customer_id']))
            ->subject("Заказ #{$payload['order_id']} оплачен")
            ->text(sprintf(
                "Ваш заказ на сумму %.2f %s успешно оплачен. Номер транзакции: %s",
                $payload['total_price_cents'] / 100,
                $payload['currency'],
                $payload['transaction_id']
            ));

        $this->mailer->send($email);
    }

    public function sendOrderFailedNotice(array $payload): void
    {
        $this->logger->info('Sending order failure notice', ['order_id' => $payload['order_id']]);
        // ... аналогичная отправка письма о неуспешном заказе
    }

    private function resolveCustomerEmail(string $customerId): string
    {
        // В реальном проекте — вызов в Customer Service за email,
        // либо email приходит прямо в событии, чтобы не делать лишний запрос.
        return "{$customerId}@example.com";
    }
}
