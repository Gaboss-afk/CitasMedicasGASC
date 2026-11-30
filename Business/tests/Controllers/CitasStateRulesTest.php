<?php

declare(strict_types=1);

namespace App\Tests\Controllers;

use App\controllers\Citas;
use App\Services\DataService;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

final class CitasStateRulesDataServiceStub
{
    public array $patchCalls = [];
    public array $deleteCalls = [];

    public function __construct(private ResponseInterface $detailResponse)
    {
    }

    public function get(string $path, array $query = []): ResponseInterface
    {
        return $this->detailResponse;
    }

    public function patch(string $path, string $body = '', array $query = []): ResponseInterface
    {
        $this->patchCalls[] = [$path, $body, $query];
        return new GuzzleResponse(200, ['Content-Type' => 'application/json'], '{}');
    }

    public function delete(string $path): ResponseInterface
    {
        $this->deleteCalls[] = $path;
        return new GuzzleResponse(200, ['Content-Type' => 'application/json'], '{}');
    }
}

final class CitasStateRulesTest extends TestCase
{
    public function testCannotCompleteAnAppointmentBeforeItsScheduledTime(): void
    {
        $dataService = $this->createDataService('Programada', '2099-01-01 10:00:00');
        $response = $this->controller($dataService)->updateEstado(
            $this->request('PATCH', '/api/citas/estado/1', ['estado' => 'Completada'], [
                'sub' => '2',
                'rol_id' => 2,
            ]),
            (new ResponseFactory())->createResponse(),
            ['id' => '1']
        );

        self::assertSame(422, $response->getStatusCode());
        self::assertSame([], $dataService->patchCalls);
    }

    #[DataProvider('nonCancelledStateProvider')]
    public function testCannotDeleteAnAppointmentThatIsNotCancelled(string $state): void
    {
        $dataService = $this->createDataService($state, '2026-01-01 10:00:00');
        $response = $this->controller($dataService)->delete(
            $this->request('DELETE', '/api/citas/1'),
            (new ResponseFactory())->createResponse(),
            ['id' => '1']
        );

        self::assertSame(409, $response->getStatusCode());
        self::assertSame([], $dataService->deleteCalls);
    }

    public static function nonCancelledStateProvider(): array
    {
        return [
            'scheduled' => ['Programada'],
            'completed' => ['Completada'],
        ];
    }

    public function testCanDeleteACancelledAppointment(): void
    {
        $dataService = $this->createDataService('Cancelada', '2026-01-01 10:00:00');
        $response = $this->controller($dataService)->delete(
            $this->request('DELETE', '/api/citas/1'),
            (new ResponseFactory())->createResponse(),
            ['id' => '1']
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['citas/1'], $dataService->deleteCalls);
    }

    private function createDataService(string $state, string $scheduledAt): CitasStateRulesDataServiceStub
    {
        return new CitasStateRulesDataServiceStub(new GuzzleResponse(
            200,
            ['Content-Type' => 'application/json'],
            json_encode([
                'data' => [
                    'paciente_usuario_id' => 3,
                    'medico_usuario_id' => 2,
                    'estado' => $state,
                    'fecha_hora' => $scheduledAt,
                ],
            ], JSON_THROW_ON_ERROR)
        ));
    }

    private function controller(CitasStateRulesDataServiceStub $dataService): Citas
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with(DataService::class)->willReturn($dataService);

        return new Citas($container);
    }

    private function request(string $method, string $uri, ?array $body = null, ?array $token = null): \Psr\Http\Message\ServerRequestInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, $uri);
        if ($body !== null) {
            $request->getBody()->write(json_encode($body, JSON_THROW_ON_ERROR));
            $request->getBody()->rewind();
        }
        if ($token !== null) {
            $request = $request->withAttribute('token', (object) $token);
        }

        return $request;
    }
}
