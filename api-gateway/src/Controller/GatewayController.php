<?php

declare(strict_types=1);

namespace ApiGateway\Controller;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * API Gateway проксирует запросы во внутренние сервисы, скрывая от
 * внешнего клиента их реальные адреса, порты, внутреннюю топологию.
 *
 * Здесь же удобно централизовать: rate limiting, кэширование GET-запросов,
 * сбор метрик, единый формат ошибок, агрегацию данных из нескольких
 * сервисов в один ответ (BFF — Backend For Frontend паттерн).
 */
final class GatewayController
{
    private array $serviceMap;

    public function __construct(private readonly Client $httpClient)
    {
        // Service Discovery в простом виде — статическая мапа.
        // В Kubernetes тут были бы DNS-имена сервисов (product-service.default.svc.cluster.local),
        // в более сложных системах — Consul/Eureka.
        $this->serviceMap = [
            'products' => $_ENV['PRODUCT_SERVICE_URL'] ?? 'http://product-service:8080',
            'orders' => $_ENV['ORDER_SERVICE_URL'] ?? 'http://order-service:8080',
        ];
    }

    public function proxy(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $resource = $args['resource'];
        $path = $args['path'] ?? '';

        if (!isset($this->serviceMap[$resource])) {
            return $this->json($response, ['error' => 'Unknown resource'], 404);
        }

        $targetUrl = "{$this->serviceMap[$resource]}/{$resource}" . ($path ? "/{$path}" : '');

        try {
            $upstreamResponse = $this->httpClient->request(
                $request->getMethod(),
                $targetUrl,
                [
                    'query' => $request->getQueryParams(),
                    'json' => $request->getMethod() !== 'GET' ? json_decode((string) $request->getBody(), true) : null,
                    'headers' => [
                        'X-Customer-Id' => $request->getHeaderLine('X-Customer-Id'),
                        'X-Request-Id' => $request->getHeaderLine('X-Request-Id') ?: bin2hex(random_bytes(8)),
                    ],
                    'timeout' => 10.0,
                ]
            );

            $response->getBody()->write((string) $upstreamResponse->getBody());
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus($upstreamResponse->getStatusCode());
        } catch (GuzzleException $e) {
            $statusCode = $e->getResponse()?->getStatusCode() ?? 502;
            $body = $e->getResponse() ? (string) $e->getResponse()->getBody() : json_encode(['error' => 'Upstream service unavailable']);

            $response->getBody()->write($body);
            return $response->withHeader('Content-Type', 'application/json')->withStatus($statusCode);
        }
    }

    private function json(ResponseInterface $response, array $data, int $status): ResponseInterface
    {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }
}
