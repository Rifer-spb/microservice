<?php

declare(strict_types=1);

namespace OrderService\Entity;

enum OrderStatus: string
{
    case PENDING = 'pending';
    case PAID = 'paid';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';
}

final class Order
{
    private OrderStatus $status;
    private ?string $paymentTransactionId = null;

    public function __construct(
        private readonly string $id,
        private readonly string $customerId,
        private readonly string $productId,
        private readonly int $quantity,
        private readonly int $totalPriceCents,
        private readonly string $currency,
        ?OrderStatus $status = null,
    ) {
        $this->status = $status ?? OrderStatus::PENDING;
    }

    public static function create(string $customerId, string $productId, int $quantity, int $totalPriceCents, string $currency): self
    {
        return new self(
            id: self::generateId(),
            customerId: $customerId,
            productId: $productId,
            quantity: $quantity,
            totalPriceCents: $totalPriceCents,
            currency: $currency,
        );
    }

    public function markAsPaid(string $transactionId): void
    {
        if ($this->status !== OrderStatus::PENDING) {
            throw new \LogicException("Cannot mark order {$this->id} as paid from status {$this->status->value}");
        }
        $this->status = OrderStatus::PAID;
        $this->paymentTransactionId = $transactionId;
    }

    public function markAsFailed(): void
    {
        $this->status = OrderStatus::FAILED;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getCustomerId(): string
    {
        return $this->customerId;
    }

    public function getProductId(): string
    {
        return $this->productId;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getTotalPriceCents(): int
    {
        return $this->totalPriceCents;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function getPaymentTransactionId(): ?string
    {
        return $this->paymentTransactionId;
    }

    private static function generateId(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            random_int(0, 0xffff), random_int(0, 0xffff),
            random_int(0, 0xffff),
            random_int(0, 0x0fff) | 0x4000,
            random_int(0, 0x3fff) | 0x8000,
            random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
        );
    }
}
