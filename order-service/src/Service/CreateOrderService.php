<?php

declare(strict_types=1);

namespace OrderService\Service;

use OrderService\Client\InsufficientStockException;
use OrderService\Client\PaymentServiceClient;
use OrderService\Client\ProductServiceClient;
use OrderService\Client\ProductServiceUnavailableException;
use OrderService\Entity\Order;
use OrderService\MessageQueue\EventPublisher;
use OrderService\Repository\OrderRepository;
use Psr\Log\LoggerInterface;

/**
 * Оркестрирует создание заказа — классический пример Saga-паттерна
 * (orchestration-based) в микросервисной архитектуре:
 *
 * 1. Резервируем товар в Product Service (синхронно, HTTP)
 * 2. Списываем оплату в Payment Service (синхронно, HTTP)
 * 3. Если что-то падает на шаге 2 — компенсирующая транзакция (откат резерва)
 * 4. Публикуем событие order.created/order.failed в очередь —
 *    дальше Notification Service, Analytics и др. реагируют асинхронно.
 *
 * Это НЕ распределённая ACID-транзакция — такой возможности
 * в микросервисах в принципе нет. Это управление частичными отказами.
 */
final class CreateOrderService
{
    public function __construct(
        private readonly OrderRepository $orderRepository,
        private readonly ProductServiceClient $productClient,
        private readonly PaymentServiceClient $paymentClient,
        private readonly EventPublisher $eventPublisher,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function execute(string $customerId, string $productId, int $quantity): OrderResult
    {
        $product = $this->productClient->getProduct($productId);
        if ($product === null || !$product['is_available']) {
            return OrderResult::failure('Product not found or unavailable');
        }

        $totalPriceCents = $product['price_cents'] * $quantity;
        $order = Order::create($customerId, $productId, $quantity, $totalPriceCents, $product['currency']);

        // --- Шаг 1: резервируем товар ---
        try {
            $this->productClient->reserveProduct($productId, $quantity);
        } catch (InsufficientStockException $e) {
            return OrderResult::failure('Insufficient stock');
        } catch (ProductServiceUnavailableException $e) {
            $this->logger->error('Product service unavailable', ['error' => $e->getMessage()]);
            return OrderResult::failure('Service temporarily unavailable, try again later');
        }

        $this->orderRepository->save($order);

        // --- Шаг 2: оплата ---
        $paymentResult = $this->paymentClient->charge(
            $order->getId(),
            $totalPriceCents,
            $product['currency'],
            $customerId
        );

        if (!$paymentResult->success) {
            $order->markAsFailed();
            $this->orderRepository->save($order);

            // Компенсирующая транзакция: возвращаем товар обратно на склад,
            // так как оплата не прошла. Это публикуется как событие,
            // а не прямой вызов — Product Service сам слушает order.failed
            // и восстанавливает остаток (или это можно сделать прямым HTTP-вызовом,
            // зависит от требований к консистентности).
            $this->eventPublisher->publish('order.failed', [
                'order_id' => $order->getId(),
                'product_id' => $productId,
                'quantity' => $quantity,
                'reason' => $paymentResult->failureReason,
            ]);

            return OrderResult::failure('Payment failed: ' . $paymentResult->failureReason);
        }

        $order->markAsPaid($paymentResult->transactionId);
        $this->orderRepository->save($order);

        // --- Шаг 3: уведомляем остальную систему асинхронно ---
        $this->eventPublisher->publish('order.created', [
            'order_id' => $order->getId(),
            'customer_id' => $customerId,
            'product_id' => $productId,
            'quantity' => $quantity,
            'total_price_cents' => $totalPriceCents,
            'currency' => $product['currency'],
            'transaction_id' => $paymentResult->transactionId,
        ]);

        return OrderResult::success($order);
    }
}

final class OrderResult
{
    private function __construct(
        public readonly bool $success,
        public readonly ?Order $order,
        public readonly ?string $errorMessage,
    ) {
    }

    public static function success(Order $order): self
    {
        return new self(true, $order, null);
    }

    public static function failure(string $errorMessage): self
    {
        return new self(false, null, $errorMessage);
    }
}
