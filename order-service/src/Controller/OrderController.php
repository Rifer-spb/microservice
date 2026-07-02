<?php

declare(strict_types=1);

namespace OrderService\Controller;

use OrderService\Repository\OrderRepository;
use OrderService\Service\CreateOrderService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class OrderController
{
    public function __construct(
        private readonly CreateOrderService $createOrderService,
        private readonly OrderRepository $orderRepository,
    ) {
    }

    public function create(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = json_decode((string) $request->getBody(), true);

        if (empty($body['product_id']) || empty($body['quantity']) || empty($body['customer_id'])) {
            return $this->json($response, ['error' => 'product_id, quantity and customer_id are required'], 400);
        }

        $result = $this->createOrderService->execute(
            customerId: $body['customer_id'],
            productId: $body['product_id'],
            quantity: (int) $body['quantity'],
        );

        if (!$result->success) {
            return $this->json($response, ['error' => $result->errorMessage], 422);
        }

        return $this->json($response, [
            'order_id' => $result->order->getId(),
            'status' => $result->order->getStatus()->value,
            'total_price_cents' => $result->order->getTotalPriceCents(),
        ], 201);
    }

    public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $order = $this->orderRepository->findById($args['id']);

        if ($order === null) {
            return $this->json($response, ['error' => 'Order not found'], 404);
        }

        return $this->json($response, [
            'id' => $order->getId(),
            'customer_id' => $order->getCustomerId(),
            'product_id' => $order->getProductId(),
            'quantity' => $order->getQuantity(),
            'total_price_cents' => $order->getTotalPriceCents(),
            'status' => $order->getStatus()->value,
        ]);
    }

    public function health(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->json($response, ['status' => 'ok', 'service' => 'order-service']);
    }

    private function json(ResponseInterface $response, array $data, int $status = 200): ResponseInterface
    {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }
}
