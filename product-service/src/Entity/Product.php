<?php

declare(strict_types=1);

namespace ProductService\Entity;

final class Product
{
    private int $stockQuantity;

    public function __construct(
        private readonly string $id,
        private readonly string $sku,
        private readonly string $name,
        private readonly int $priceCents,
        private readonly string $currency,
        int $stockQuantity,
    ) {
        $this->stockQuantity = $stockQuantity;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPriceCents(): int
    {
        return $this->priceCents;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getStockQuantity(): int
    {
        return $this->stockQuantity;
    }

    /**
     * Резервирование товара. Бросает исключение, если недостаточно остатка.
     * В реальном проекте это была бы атомарная операция в БД
     * (например UPDATE ... WHERE stock_quantity >= :qty), чтобы избежать race condition.
     */
    public function reserve(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Quantity must be positive');
        }

        if ($this->stockQuantity < $quantity) {
            throw new \DomainException(
                sprintf('Insufficient stock for product %s: requested %d, available %d', $this->id, $quantity, $this->stockQuantity)
            );
        }

        $this->stockQuantity -= $quantity;
    }
}
