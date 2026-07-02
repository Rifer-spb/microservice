<?php

declare(strict_types=1);

namespace ProductService\Dto;

/**
 * DTO товара. Используется как контракт ответа API.
 * Именно такие "плоские" структуры передаются между сервисами,
 * чтобы внутренние Entity не "утекали" наружу.
 */
final class ProductDto
{
    public function __construct(
        public readonly string $id,
        public readonly string $sku,
        public readonly string $name,
        public readonly int $priceCents,
        public readonly string $currency,
        public readonly int $stockQuantity,
        public readonly bool $isAvailable,
    ) {
    }

    public static function fromEntity(\ProductService\Entity\Product $product): self
    {
        return new self(
            id: $product->getId(),
            sku: $product->getSku(),
            name: $product->getName(),
            priceCents: $product->getPriceCents(),
            currency: $product->getCurrency(),
            stockQuantity: $product->getStockQuantity(),
            isAvailable: $product->getStockQuantity() > 0,
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'price_cents' => $this->priceCents,
            'currency' => $this->currency,
            'stock_quantity' => $this->stockQuantity,
            'is_available' => $this->isAvailable,
        ];
    }
}
