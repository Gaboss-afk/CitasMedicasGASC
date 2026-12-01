<?php

declare(strict_types=1);

namespace App\Tests\Controllers;

use App\controllers\Citas;
use App\Services\DataService;
use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

final class CitasCancellationDataServiceStub
{
    public array $getCalls = [];
    public array $patchCalls = [];

    public function __construct(
        private ResponseInterface $detailResponse,
        private ResponseInterface $patchResponse
    ) {
    }

    public function get(string $path, array $query = []): ResponseInterface
    {
        $this->getCalls[] = [$path, $query];
        return $this->detailResponse;
    }

    public function patch(string $path, string $body = '', array $query = []): ResponseInterface
    {
        $this->patchCalls[] = [$path, $body, $query];
        return $this->patchResponse;
    }
}

final class CitasCancellationTest extends TestCase
{
    private const TIMEZONE = 'America/Costa_Rica';

    private mixed $previousMinimumHours;
    private mixed $previousServerMinimumHours;

    protected function setUp(): void
    {
        $this->previousMinimumHours = $_ENV['CITAS_HORAS_MIN_CANCELACION'] ?? null;
        $this->previousServerMinimumHours = $_SERVER['CITAS_HORAS_MIN_CANCELACION'] ?? null;
        $_ENV['CITAS_HORAS_MIN_CANCELACION'] = '24';
        $_SERVER['CITAS_HORAS_MIN_CANCELACION'] = '24';
    }

    protected function tearDown(): void
    {
        if ($this->previousMinimumHours === null) {
            unset($_ENV['CITAS_HORAS_MIN_CANCELACION']);
        } else {
            $_ENV['CITAS_HORAS_MIN_CANCELACION'] = $this->previousMinimumHours;
        }

        if ($this->previousServerMinimumHours === null) {
            unset($_SERVER['CITAS_HORAS_MIN_CANCELACION']);
        } else {
            $_SERVER['CITAS_HORAS_MIN_CANCELACION'] = $this->previousServerMinimumHours;
        }
    }

    public function testPatientCanCancelWithMoreThan24HoursNotice(): void
    {
        $dataService = $this->createAppointmentDataService(25);
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with(DataService::class)->willReturn($dataService);

        $response = $this->cancelAsPatient(new Citas($container));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            ['citas/cancel/1', '', ['usuario_id' => 3, 'rol_id' => 3]],
        ], $dataService->patchCalls);
    }

    public function testPatientCannotCancelWithLessThan24HoursNotice(): void
    {
        $dataService = $this->createAppointmentDataService(23);
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with(DataService::class)->willReturn($dataService);

        $response = $this->cancelAsPatient(new Citas($container));

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('24 horas', (string) $response->getBody());
        self::assertSame([], $dataService->patchCalls);
    }

    public function testAdminCanCancelWithoutThePatientNoticeWindow(): void
    {
        $dataService = $this->createAppointmentDataService(1);
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with(DataService::class)->willReturn($dataService);

        $response = $this->cancelAsAdmin(new Citas($container));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            ['citas/cancel/1', '', ['usuario_id' => 1, 'rol_id' => 1]],
        ], $dataService->patchCalls);
    }

    private function createAppointmentDataService(int $hoursAhead): CitasCancellationDataServiceStub
    {
        $timezone = new DateTimeZone(self::TIMEZONE);
        $appointment = [
            'paciente_usuario_id' => 3,
            'medico_usuario_id' => 2,
            'estado' => 'Programada',
            'fecha_hora' => (new DateTimeImmutable("+{$hoursAhead} hours", $timezone))
                ->format('Y-m-d H:i:s'),
        ];
        $detailResponse = new GuzzleResponse(
            200,
            ['Content-Type' => 'application/json'],
            json_encode(['data' => $appointment], JSON_THROW_ON_ERROR)
        );

        return new CitasCancellationDataServiceStub(
            $detailResponse,
            new GuzzleResponse(200, ['Content-Type' => 'application/json'], '{}')
        );
    }

    private function cancelAsPatient(Citas $controller): \Psr\Http\Message\ResponseInterface
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('PATCH', '/api/citas/cancel/1')
            ->withAttribute('token', (object) ['sub' => '3', 'rol_id' => 3]);

        return $controller->cancel(
            $request,
            (new ResponseFactory())->createResponse(),
            ['id' => '1']
        );
    }

    private function cancelAsAdmin(Citas $controller): \Psr\Http\Message\ResponseInterface
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('PATCH', '/api/citas/cancel/1')
            ->withAttribute('token', (object) ['sub' => '1', 'rol_id' => 1]);

        return $controller->cancel(
            $request,
            (new ResponseFactory())->createResponse(),
            ['id' => '1']
        );
    }
}
