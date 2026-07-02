<?php

declare(strict_types=1);

namespace ProductService\Repository;

use Doctrine\DBAL\Connection;
use ProductService\Entity\Product;

final class ProductRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function findById(string $id): ?Product
    {
        $row = $this->connection->createQueryBuilder()
            ->select('*')
            ->from('products')
            ->where('id = :id')
            ->setParameter('id', $id)
            ->fetchAssociative();

        if ($row === false) {
            return null;
        }

        return $this->hydrate($row);
    }

    public function findBySku(string $sku): ?Product
    {
        $row = $this->connection->createQueryBuilder()
            ->select('*')
            ->from('products')
            ->where('sku = :sku')
            ->setParameter('sku', $sku)
            ->fetchAssociative();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * @return Product[]
     */
    public function findAll(int $limit = 50, int $offset = 0): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('*')
            ->from('products')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->fetchAllAssociative();

        return array_map(fn (array $row) => $this->hydrate($row), $rows);
    }

    /**
     * Атомарное резервирование остатка на уровне SQL — критично для
     * консистентности при конкурентных запросах из Order Service.
     */
    public function reserveStock(string $id, int $quantity): bool
    {
        $affected = $this->connection->executeStatement(
            'UPDATE products SET stock_quantity = stock_quantity - :qty 
             WHERE id = :id AND stock_quantity >= :qty',
            ['qty' => $quantity, 'id' => $id],
            ['qty' => \PDO::PARAM_INT]
        );

        return $affected > 0;
    }

    private function hydrate(array $row): Product
    {
        return new Product(
            id: $row['id'],
            sku: $row['sku'],
            name: $row['name'],
            priceCents: (int) $row['price_cents'],
            currency: $row['currency'],
            stockQuantity: (int) $row['stock_quantity'],
        );
    }
}
