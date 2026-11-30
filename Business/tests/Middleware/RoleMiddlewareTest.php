<?php

declare(strict_types=1);

namespace App\Tests\Middleware;

use App\Middleware\RoleMiddleware;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

final class RoleMiddlewareTest extends TestCase
{
    private ResponseFactory $responseFactory;

    protected function setUp(): void
    {
        $this->responseFactory = new ResponseFactory();
    }

    public function testRejectsAUserWithoutAnAllowedRole(): void
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', 'http://localhost')
            ->withAttribute('token', (object) ['rol_id' => 2]);

        $response = (new RoleMiddleware([1], $this->responseFactory))
            ->process($request, $this->handler($this->responseFactory->createResponse(204)));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            ['error' => 'No tiene permiso para acceder a este recurso.'],
            json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)
        );
    }

    public function testPassesAnAllowedRoleToTheNextHandler(): void
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('GET', 'http://localhost')
            ->withAttribute('token', (object) ['rol_id' => '1']);
        $nextResponse = $this->responseFactory->createResponse(204);

        $response = (new RoleMiddleware([1], $this->responseFactory))
            ->process($request, $this->handler($nextResponse));

        self::assertSame(204, $response->getStatusCode());
    }

    private function handler(ResponseInterface $response): RequestHandlerInterface
    {
        return new class($response) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };
    }
}
