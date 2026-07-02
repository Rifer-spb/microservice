<?php

declare(strict_types=1);

namespace OrderService\Repository;

use Doctrine\DBAL\Connection;
use OrderService\Entity\Order;
use OrderService\Entity\OrderStatus;

final class OrderRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function save(Order $order): void
    {
        $this->connection->executeStatement(
            'INSERT INTO orders (id, customer_id, product_id, quantity, total_price_cents, currency, status, payment_transaction_id)
             VALUES (:id, :customer_id, :product_id, :quantity, :total_price_cents, :currency, :status, :payment_transaction_id)
             ON CONFLICT (id) DO UPDATE SET status = :status, payment_transaction_id = :payment_transaction_id',
            [
                'id' => $order->getId(),
                'customer_id' => $order->getCustomerId(),
                'product_id' => $order->getProductId(),
                'quantity' => $order->getQuantity(),
                'total_price_cents' => $order->getTotalPriceCents(),
                'currency' => $order->getCurrency(),
                'status' => $order->getStatus()->value,
                'payment_transaction_id' => $order->getPaymentTransactionId(),
            ]
        );
    }

    public function findById(string $id): ?Order
    {
        $row = $this->connection->createQueryBuilder()
            ->select('*')
            ->from('orders')
            ->where('id = :id')
            ->setParameter('id', $id)
            ->fetchAssociative();

        if ($row === false) {
            return null;
        }

        return new Order(
            id: $row['id'],
            customerId: $row['customer_id'],
            productId: $row['product_id'],
            quantity: (int) $row['quantity'],
            totalPriceCents: (int) $row['total_price_cents'],
            currency: $row['currency'],
            status: OrderStatus::from($row['status']),
        );
    }
}
