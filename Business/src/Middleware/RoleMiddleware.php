<?php

declare(strict_types=1);

namespace App\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class RoleMiddleware implements MiddlewareInterface
{
    public function __construct(
        private array $allowedRoles,
        private ResponseFactoryInterface $responseFactory
    ) {}

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler
    ): ResponseInterface {
        $token = $request->getAttribute('token');
        $roleId = is_object($token)
            ? ($token->rol_id ?? null)
            : (is_array($token) ? ($token['rol_id'] ?? null) : null);
        $roleId = filter_var($roleId, FILTER_VALIDATE_INT);

        if ($roleId === false || !in_array($roleId, $this->allowedRoles, true)) {
            $response = $this->responseFactory->createResponse(403);
            $response->getBody()->write(json_encode([
                'error' => 'No tiene permiso para acceder a este recurso.',
            ], JSON_UNESCAPED_UNICODE));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
        }

        return $handler->handle($request);
    }
}
