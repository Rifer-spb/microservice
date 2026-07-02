<?php

declare(strict_types=1);

namespace ApiGateway\Middleware;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

/**
 * Аутентификация на уровне Gateway — внутренние сервисы доверяют тому,
 * что запрос уже прошёл проверку, и просто читают X-Customer-Id из заголовка.
 * Это снимает с каждого сервиса необходимость дублировать логику JWT-валидации.
 */
final class AuthMiddleware
{
    public function __construct(private readonly string $jwtSecret)
    {
    }

    public function __invoke(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $authHeader = $request->getHeaderLine('Authorization');

        if (!str_starts_with($authHeader, 'Bearer ')) {
            return $this->unauthorized();
        }

        $token = substr($authHeader, 7);

        try {
            $decoded = JWT::decode($token, new Key($this->jwtSecret, 'HS256'));
        } catch (\Exception $e) {
            return $this->unauthorized();
        }

        // Прокидываем customer_id дальше как заголовок —
        // внутренние сервисы получают уже проверенную идентичность.
        $request = $request->withHeader('X-Customer-Id', $decoded->sub);

        return $handler->handle($request);
    }

    private function unauthorized(): ResponseInterface
    {
        $response = new Response();
        $response->getBody()->write(json_encode(['error' => 'Unauthorized']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
    }
}
