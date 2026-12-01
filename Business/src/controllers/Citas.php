<?php

declare(strict_types=1);

namespace App\controllers;

use App\Services\DataService;
use App\Validators\CitasValidator;
use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class Citas
{
    public function __construct(private ContainerInterface $container)
    {
    }

    public function filter(Request $request, Response $response, array $args): Response
    {
        $path = 'citas/filter/'
            . rawurlencode((string) ($args['offset'] ?? ''))
            . '/'
            . rawurlencode((string) ($args['limit'] ?? ''));

        return $this->callData(
            $response,
            fn() => $this->container->get(DataService::class)->get($path, $request->getQueryParams())
        );
    }

    public function misCitas(Request $request, Response $response, array $args): Response
    {
        $identity = $this->identity($request);
        if ($identity === null) {
            return $this->json($response, ['error' => 'No se pudo identificar al usuario autenticado.'], 403);
        }

        return $this->callData(
            $response,
            fn() => $this->container->get(DataService::class)->get('citas/mis-citas', $identity)
        );
    }

    public function readPaciente(Request $request, Response $response, array $args): Response
    {
        return $this->readByOwner($request, $response, $args['id'] ?? null, 'paciente_id', 'paciente');
    }

    public function readMedico(Request $request, Response $response, array $args): Response
    {
        return $this->readByOwner($request, $response, $args['id'] ?? null, 'medico_id', 'medico');
    }

    public function create(Request $request, Response $response, array $args): Response
    {
        $data = $this->decodeBody($request);
        if ($data === null) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }

        if (($errors = (new CitasValidator())->validateCreate($data)) !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        $body = json_encode($this->normalize($data), JSON_THROW_ON_ERROR);

        return $this->callData(
            $response,
            fn() => $this->container->get(DataService::class)->post('citas', $body)
        );
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $validator = new CitasValidator();
        $id = $args['id'] ?? null;
        if (($errors = $validator->validateId($id)) !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        $details = $this->loadAppointment($response, (string) $id);
        if ($details['response'] instanceof Response) {
            return $details['response'];
        }

        $data = $this->decodeBody($request);
        if ($data === null) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }

        if (($errors = $validator->validateUpdate($data)) !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        $body = json_encode($this->normalize($data), JSON_THROW_ON_ERROR);
        $path = 'citas/' . rawurlencode((string) $id);

        return $this->callData(
            $response,
            fn() => $this->container->get(DataService::class)->put($path, $body)
        );
    }

    public function cancel(Request $request, Response $response, array $args): Response
    {
        $id = $args['id'] ?? null;
        if (($errors = (new CitasValidator())->validateId($id)) !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        $identity = $this->identity($request);
        if ($identity === null) {
            return $this->json($response, ['error' => 'No se pudo identificar al usuario autenticado.'], 403);
        }

        $details = $this->loadAppointment($response, (string) $id);
        if ($details['response'] instanceof Response) {
            return $details['response'];
        }
        $appointment = $details['appointment'];

        if ($identity['rol_id'] === 3 && (int) $appointment['paciente_usuario_id'] !== $identity['usuario_id']) {
            return $this->json($response, ['error' => 'Solo puede cancelar sus propias citas.'], 403);
        }
        if ($appointment['estado'] !== 'Programada') {
            return $this->json($response, ['error' => 'Solo se pueden cancelar citas programadas.'], 409);
        }

        if ($identity['rol_id'] === 3) {
            $configuredHours = $_ENV['CITAS_HORAS_MIN_CANCELACION']
                ?? $_SERVER['CITAS_HORAS_MIN_CANCELACION']
                ?? getenv('CITAS_HORAS_MIN_CANCELACION');
            if ($configuredHours === false || $configuredHours === null || $configuredHours === '') {
                $configuredHours = '24';
            }
            $minimumHours = filter_var($configuredHours, FILTER_VALIDATE_INT);
            if ($minimumHours === false || $minimumHours < 0) {
                return $this->json($response, ['error' => 'La configuración de cancelación no es válida.'], 500);
            }

            $timezone = new DateTimeZone('America/Costa_Rica');
            $scheduledAt = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                (string) $appointment['fecha_hora'],
                $timezone
            );
            if ($scheduledAt === false) {
                return $this->json($response, ['error' => 'La fecha de la cita no es válida.'], 500);
            }
            $now = new DateTimeImmutable('now', $timezone);
            if ($scheduledAt->getTimestamp() - $now->getTimestamp() < $minimumHours * 3600) {
                return $this->json($response, [
                    'error' => "Debe cancelar con al menos {$minimumHours} horas de anticipación.",
                ], 422);
            }
        }

        $path = 'citas/cancel/' . rawurlencode((string) $id);
        return $this->callData(
            $response,
            fn() => $this->container->get(DataService::class)->patch($path, '', $identity)
        );
    }

    public function updateEstado(Request $request, Response $response, array $args): Response
    {
        $id = $args['id'] ?? null;
        if (($errors = (new CitasValidator())->validateId($id)) !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        $data = $this->decodeBody($request);
        if ($data === null) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }

        if (($errors = (new CitasValidator())->validateEstado($data)) !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        $identity = $this->identity($request);
        if ($identity === null) {
            return $this->json($response, ['error' => 'No se pudo identificar al usuario autenticado.'], 403);
        }
        if ($identity['rol_id'] === 2 && $data['estado'] !== 'Completada') {
            return $this->json($response, ['error' => 'El médico solo puede marcar citas como Completada.'], 403);
        }

        $details = $this->loadAppointment($response, (string) $id);
        if ($details['response'] instanceof Response) {
            return $details['response'];
        }
        $appointment = $details['appointment'];

        if ($identity['rol_id'] === 2 && (int) $appointment['medico_usuario_id'] !== $identity['usuario_id']) {
            return $this->json($response, ['error' => 'Solo puede cambiar el estado de sus propias citas.'], 403);
        }
        if ($appointment['estado'] !== 'Programada') {
            return $this->json($response, ['error' => 'Solo se pueden cambiar citas programadas.'], 409);
        }
        if ($data['estado'] === 'Completada') {
            $timezone = new DateTimeZone('America/Costa_Rica');
            $scheduledAt = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                (string) $appointment['fecha_hora'],
                $timezone
            );
            if ($scheduledAt === false) {
                return $this->json($response, ['error' => 'La fecha de la cita no es válida.'], 500);
            }
            if ($scheduledAt > new DateTimeImmutable('now', $timezone)) {
                return $this->json($response, ['error' => 'No se puede completar una cita antes de su fecha y hora.'], 422);
            }
        }

        $path = 'citas/estado/' . rawurlencode((string) $id);
        $body = json_encode(['estado' => $data['estado']], JSON_THROW_ON_ERROR);
        return $this->callData(
            $response,
            fn() => $this->container->get(DataService::class)->patch($path, $body, $identity)
        );
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        $id = $args['id'] ?? null;
        if (($errors = (new CitasValidator())->validateId($id)) !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        $details = $this->loadAppointment($response, (string) $id);
        if ($details['response'] instanceof Response) {
            return $details['response'];
        }
        if ($details['appointment']['estado'] !== 'Cancelada') {
            return $this->json($response, ['error' => 'Solo se pueden eliminar citas canceladas.'], 409);
        }

        return $this->callData(
            $response,
            fn() => $this->container->get(DataService::class)->delete('citas/' . rawurlencode((string) $id))
        );
    }

    private function readByOwner(
        Request $request,
        Response $response,
        mixed $id,
        string $field,
        string $path
    ): Response {
        if (($errors = (new CitasValidator())->validateId($id, $field)) !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        $identity = $this->identity($request);
        if ($identity === null) {
            return $this->json($response, ['error' => 'No se pudo identificar al usuario autenticado.'], 403);
        }

        $dataPath = 'citas/' . $path . '/' . rawurlencode((string) $id);
        return $this->callData(
            $response,
            fn() => $this->container->get(DataService::class)->get($dataPath, $identity)
        );
    }

    private function loadAppointment(Response $response, string $id): array
    {
        try {
            $upstream = $this->container->get(DataService::class)->get('citas/detail/' . rawurlencode($id));
        } catch (ConnectException) {
            return [
                'appointment' => null,
                'response' => $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502),
            ];
        } catch (RequestException) {
            return [
                'appointment' => null,
                'response' => $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502),
            ];
        }

        $body = (string) $upstream->getBody();
        if ($upstream->getStatusCode() !== 200) {
            return [
                'appointment' => null,
                'response' => $this->rawResponse(
                    $response,
                    $body,
                    $upstream->getStatusCode(),
                    $upstream->getHeaderLine('Content-Type')
                ),
            ];
        }

        $payload = json_decode($body, true);
        if (!is_array($payload)
            || !is_array($payload['data'] ?? null)
            || !isset(
                $payload['data']['paciente_usuario_id'],
                $payload['data']['medico_usuario_id'],
                $payload['data']['estado'],
                $payload['data']['fecha_hora']
            )
        ) {
            return [
                'appointment' => null,
                'response' => $this->json($response, ['error' => 'Respuesta inválida del servicio de datos.'], 502),
            ];
        }

        return ['appointment' => $payload['data'], 'response' => null];
    }

    private function identity(Request $request): ?array
    {
        $token = $request->getAttribute('token');
        $subject = is_object($token)
            ? ($token->sub ?? null)
            : (is_array($token) ? ($token['sub'] ?? null) : null);
        $roleId = is_object($token)
            ? ($token->rol_id ?? null)
            : (is_array($token) ? ($token['rol_id'] ?? null) : null);

        $userId = filter_var($subject, FILTER_VALIDATE_INT);
        $roleId = filter_var($roleId, FILTER_VALIDATE_INT);
        if ($userId === false || $userId < 1 || $roleId === false) {
            return null;
        }

        return ['usuario_id' => $userId, 'rol_id' => $roleId];
    }

    private function decodeBody(Request $request): ?array
    {
        $request->getBody()->rewind();
        $data = json_decode((string) $request->getBody(), true);

        return is_array($data) && json_last_error() === JSON_ERROR_NONE ? $data : null;
    }

    private function normalize(array $data): array
    {
        foreach (['paciente_id', 'medico_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = (int) $data[$field];
            }
        }

        if (isset($data['motivo'])) {
            $data['motivo'] = trim($data['motivo']);
            if ($data['motivo'] === '') {
                $data['motivo'] = null;
            }
        }

        return $data;
    }

    private function callData(Response $response, callable $call): Response
    {
        try {
            return $this->proxyResponse($response, $call());
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }

    private function proxyResponse(Response $response, Response $upstream): Response
    {
        $response->getBody()->write((string) $upstream->getBody());
        return $response
            ->withHeader('Content-Type', $upstream->getHeaderLine('Content-Type') ?: 'application/json; charset=utf-8')
            ->withStatus($upstream->getStatusCode());
    }

    private function rawResponse(Response $response, string $body, int $status, string $contentType): Response
    {
        $response->getBody()->write($body);
        return $response
            ->withHeader('Content-Type', $contentType ?: 'application/json; charset=utf-8')
            ->withStatus($status);
    }

    private function json(Response $response, array $payload, int $status): Response
    {
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }
}
