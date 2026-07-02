<?php

declare(strict_types=1);

namespace ProductService\Controller;

use ProductService\Repository\ProductRepository;
use ProductService\Dto\ProductDto;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ProductController
{
    public function __construct(private readonly ProductRepository $repository)
    {
    }

    public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $product = $this->repository->findById($args['id']);

        if ($product === null) {
            return $this->json($response, ['error' => 'Product not found'], 404);
        }

        return $this->json($response, ProductDto::fromEntity($product)->toArray());
    }

    public function list(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $params = $request->getQueryParams();
        $limit = (int) ($params['limit'] ?? 50);
        $offset = (int) ($params['offset'] ?? 0);

        $products = $this->repository->findAll($limit, $offset);
        $data = array_map(fn ($p) => ProductDto::fromEntity($p)->toArray(), $products);

        return $this->json($response, ['items' => $data, 'count' => count($data)]);
    }

    /**
     * Внутренний эндпоинт, вызывается ИЗ Order Service (service-to-service),
     * не предназначен для внешних клиентов через API Gateway.
     */
    public function reserveStock(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $body = json_decode((string) $request->getBody(), true);
        $quantity = (int) ($body['quantity'] ?? 0);

        if ($quantity <= 0) {
            return $this->json($response, ['error' => 'Invalid quantity'], 400);
        }

        $reserved = $this->repository->reserveStock($args['id'], $quantity);

        if (!$reserved) {
            return $this->json($response, ['error' => 'Insufficient stock', 'product_id' => $args['id']], 409);
        }

        return $this->json($response, ['reserved' => true, 'product_id' => $args['id'], 'quantity' => $quantity]);
    }

    public function health(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->json($response, ['status' => 'ok', 'service' => 'product-service']);
    }

    private function json(ResponseInterface $response, array $data, int $status = 200): ResponseInterface
    {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }
}
