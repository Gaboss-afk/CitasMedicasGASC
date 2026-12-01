<?php

declare(strict_types=1);

namespace App\controllers;

use App\Models\CitasModel;
use App\Models\Medico as MedicoModel;
use App\Models\PacienteModel;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class Citas
{
    public function __construct(private ContainerInterface $container)
    {
    }

    public function create(Request $request, Response $response, array $args): Response
    {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $patientId = filter_var($data['paciente_id'] ?? null, FILTER_VALIDATE_INT);
        $doctorId = filter_var($data['medico_id'] ?? null, FILTER_VALIDATE_INT);
        $dateTime = $data['fecha_hora'] ?? null;
        $reason = $data['motivo'] ?? null;

        if ($patientId === false || $patientId < 1 || $doctorId === false || $doctorId < 1) {
            return $this->json($response, ['error' => 'El paciente y el médico deben ser válidos.'], 422);
        }
        if (!is_string($dateTime) || !$this->isValidDateTime($dateTime)) {
            return $this->json($response, ['error' => 'La fecha debe tener el formato Y-m-d H:i:s.'], 422);
        }
        if ($this->isInThePast($dateTime)) {
            return $this->json($response, ['error' => 'La fecha y hora de la cita deben ser futuras.'], 422);
        }
        if (($reason !== null && !is_string($reason)) || (is_string($reason) && mb_strlen($reason) > 500)) {
            return $this->json($response, ['error' => 'El motivo debe ser texto de máximo 500 caracteres o null.'], 422);
        }

        $eloquent = $this->container->get('eloquent');
        $conflict = $this->findConflict($patientId, $doctorId, $dateTime);
        if ($conflict !== null) {
            return $this->conflictResponse($response, $conflict);
        }

        try {
            $eloquent->connection()->statement(
                'CALL sp_crear_cita(?, ?, ?, ?, @resultado)',
                [$patientId, $doctorId, $dateTime, $reason]
            );
            $result = $eloquent->connection()->selectOne('SELECT @resultado AS resultado');
            $message = (string) ($result->resultado ?? '');
        } catch (QueryException $exception) {
            if ($this->isDuplicate($exception)) {
                return $this->conflictResponse($response, $this->duplicateType($exception));
            }
            if ($this->isForeignKeyViolation($exception)) {
                return $this->json($response, [
                    'error' => 'No fue posible agendar la cita. Verifique que el paciente y el médico existan.',
                ], 422);
            }
            throw $exception;
        }

        if (str_starts_with($message, 'Error:')) {
            $conflict = str_contains($message, 'paciente') ? 'paciente' : 'medico';
            return $this->conflictResponse($response, $conflict);
        }

        return $this->json($response, ['message' => $message], 201);
    }

    public function filter(Request $request, Response $response, array $args): Response
    {
        $offset = filter_var($args['offset'] ?? 0, FILTER_VALIDATE_INT);
        $limit = filter_var($args['limit'] ?? 20, FILTER_VALIDATE_INT);
        if ($offset === false || $offset < 0 || $limit === false || $limit < 1 || $limit > 100) {
            return $this->json($response, [
                'error' => 'El offset debe ser mayor o igual a 0 y el límite debe estar entre 1 y 100.',
            ], 422);
        }

        $params = $request->getQueryParams();
        $stateValue = $params['estado'] ?? '';
        if (!is_string($stateValue)) {
            return $this->json($response, ['error' => 'El estado indicado no es válido.'], 422);
        }
        $state = trim($stateValue);
        if ($state !== '' && !in_array($state, ['Programada', 'Completada', 'Cancelada'], true)) {
            return $this->json($response, ['error' => 'El estado indicado no es válido.'], 422);
        }

        $patientId = $this->optionalPositiveId($params['paciente_id'] ?? null);
        $doctorId = $this->optionalPositiveId($params['medico_id'] ?? null);
        if ($patientId === false || $doctorId === false) {
            return $this->json($response, ['error' => 'Los identificadores deben ser enteros positivos.'], 422);
        }

        $startDate = $this->optionalDate($params['fecha_inicio'] ?? null);
        $endDate = $this->optionalDate($params['fecha_fin'] ?? null);
        if ($startDate === false || $endDate === false) {
            return $this->json($response, ['error' => 'Las fechas deben tener el formato Y-m-d.'], 422);
        }
        if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
            return $this->json($response, ['error' => 'La fecha de inicio no puede ser posterior a la fecha final.'], 422);
        }

        $query = $this->appointmentsQuery($this->container->get('eloquent'));
        if ($state !== '') {
            $query->where('c.estado', $state);
        }
        if ($patientId !== null) {
            $query->where('c.paciente_id', $patientId);
        }
        if ($doctorId !== null) {
            $query->where('c.medico_id', $doctorId);
        }
        if ($startDate !== null) {
            $query->whereDate('c.fecha_hora', '>=', $startDate);
        }
        if ($endDate !== null) {
            $query->whereDate('c.fecha_hora', '<=', $endDate);
        }

        $total = (clone $query)->count('c.id');
        $appointments = $query
            ->orderBy('c.fecha_hora')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->map(static fn(object $appointment): array => (array) $appointment)
            ->all();

        return $this->json($response, [
            'data' => $appointments,
            'pagination' => ['offset' => $offset, 'limit' => $limit, 'total' => $total],
        ], 200);
    }

    public function misCitas(Request $request, Response $response, array $args): Response
    {
        $params = $request->getQueryParams();
        $roleId = filter_var($params['rol_id'] ?? null, FILTER_VALIDATE_INT);
        $userId = filter_var($params['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($roleId, [2, 3], true) || $userId === false || $userId < 1) {
            return $this->json($response, ['error' => 'No se pudo identificar al usuario.'], 403);
        }

        $this->container->get('eloquent');
        if ($roleId === 2) {
            $profileId = MedicoModel::query()->where('usuario_id', $userId)->value('id');
            $foreignKey = 'medico_id';
        } else {
            $profileId = PacienteModel::query()->where('usuario_id', $userId)->value('id');
            $foreignKey = 'paciente_id';
        }
        if ($profileId === null) {
            return $this->json($response, ['error' => 'No se encontró el perfil del usuario.'], 404);
        }

        $appointments = $this->appointmentsQuery($this->container->get('eloquent'))
            ->where('c.' . $foreignKey, $profileId)
            ->orderBy('c.fecha_hora')
            ->get()
            ->map(static fn(object $appointment): array => (array) $appointment)
            ->all();

        return $this->json($response, ['data' => $appointments], 200);
    }

    public function readPaciente(Request $request, Response $response, array $args): Response
    {
        $patientId = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($patientId === false || $patientId < 1) {
            return $this->json($response, ['error' => 'El identificador del paciente debe ser un entero positivo.'], 422);
        }

        $this->container->get('eloquent');
        if (!$this->authorizeOwner($request, $patientId, 3, PacienteModel::class)) {
            return $this->json($response, ['error' => 'No tiene permiso para consultar las citas de este paciente.'], 403);
        }

        $appointments = $this->appointmentsQuery($this->container->get('eloquent'))
            ->where('c.paciente_id', $patientId)
            ->orderByDesc('c.fecha_hora')
            ->get()
            ->map(static fn(object $appointment): array => (array) $appointment)
            ->all();
        if ($appointments === []) {
            return $this->json($response, ['data' => []], 404);
        }

        return $this->json($response, ['data' => $appointments], 200);
    }

    public function readMedico(Request $request, Response $response, array $args): Response
    {
        $doctorId = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($doctorId === false || $doctorId < 1) {
            return $this->json($response, ['error' => 'El identificador del médico debe ser un entero positivo.'], 422);
        }

        $this->container->get('eloquent');
        if (!$this->authorizeOwner($request, $doctorId, 2, MedicoModel::class)) {
            return $this->json($response, ['error' => 'No tiene permiso para consultar las citas de este médico.'], 403);
        }

        $appointments = $this->appointmentsQuery($this->container->get('eloquent'))
            ->where('c.medico_id', $doctorId)
            ->orderByDesc('c.fecha_hora')
            ->get()
            ->map(static fn(object $appointment): array => (array) $appointment)
            ->all();
        if ($appointments === []) {
            return $this->json($response, ['data' => []], 404);
        }

        return $this->json($response, ['data' => $appointments], 200);
    }

    public function detail(Request $request, Response $response, array $args): Response
    {
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return $this->json($response, ['error' => 'El identificador de la cita debe ser un entero positivo.'], 422);
        }

        $appointment = $this->appointmentsQuery($this->container->get('eloquent'))
            ->where('c.id', $id)
            ->addSelect([
                'p.usuario_id as paciente_usuario_id',
                'm.usuario_id as medico_usuario_id',
            ])
            ->first();

        if ($appointment === null) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }

        return $this->json($response, ['data' => (array) $appointment], 200);
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return $this->json($response, ['error' => 'El identificador de la cita debe ser un entero positivo.'], 422);
        }

        $eloquent = $this->container->get('eloquent');
        if (CitasModel::find($id) === null) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $allowedFields = ['paciente_id', 'medico_id', 'fecha_hora', 'motivo'];
        $changes = array_intersect_key($data, array_flip($allowedFields));
        if (array_diff(array_keys($data), $allowedFields) !== [] || $changes === []) {
            return $this->json($response, ['error' => 'Debe indicar campos válidos para actualizar la cita.'], 422);
        }

        foreach (['paciente_id', 'medico_id'] as $field) {
            if (array_key_exists($field, $changes)) {
                $value = filter_var($changes[$field], FILTER_VALIDATE_INT);
                if ($value === false || $value < 1) {
                    return $this->json($response, ['error' => 'El paciente y el médico deben ser válidos.'], 422);
                }
                $changes[$field] = $value;
            }
        }

        if (array_key_exists('fecha_hora', $changes)) {
            if (!is_string($changes['fecha_hora']) || !$this->isValidDateTime($changes['fecha_hora'])) {
                return $this->json($response, ['error' => 'La fecha debe tener el formato Y-m-d H:i:s.'], 422);
            }
            if ($this->isInThePast($changes['fecha_hora'])) {
                return $this->json($response, ['error' => 'La fecha y hora de la cita deben ser futuras.'], 422);
            }
        }

        if (array_key_exists('motivo', $changes)) {
            if ($changes['motivo'] !== null && !is_string($changes['motivo'])) {
                return $this->json($response, ['error' => 'El motivo debe ser texto o null.'], 422);
            }
            if (is_string($changes['motivo']) && mb_strlen($changes['motivo']) > 500) {
                return $this->json($response, ['error' => 'El motivo debe tener máximo 500 caracteres.'], 422);
            }
            if (is_string($changes['motivo'])) {
                $changes['motivo'] = trim($changes['motivo']) ?: null;
            }
        }

        try {
            $result = $eloquent->connection()->transaction(function () use ($id, $changes): array {
                $appointment = CitasModel::query()->whereKey($id)->lockForUpdate()->first();
                if ($appointment === null) {
                    return ['not_found' => true];
                }
                if ($appointment->estado !== 'Programada') {
                    return ['state_conflict' => true];
                }

                $patientId = $changes['paciente_id'] ?? $appointment->paciente_id;
                $doctorId = $changes['medico_id'] ?? $appointment->medico_id;
                $dateTime = $changes['fecha_hora'] ?? $appointment->fecha_hora;
                $conflict = $this->findConflict($patientId, $doctorId, $dateTime, $id);
                if ($conflict !== null) {
                    return ['slot_conflict' => $conflict];
                }

                $appointment->fill($changes);
                $appointment->save();
                return ['appointment' => $appointment];
            });
        } catch (QueryException $exception) {
            if ($this->isDuplicate($exception)) {
                return $this->conflictResponse($response, $this->duplicateType($exception));
            }
            if ($this->isForeignKeyViolation($exception)) {
                return $this->json($response, ['error' => 'Verifique que el paciente y el médico existan.'], 422);
            }
            throw $exception;
        }

        if ($result['not_found'] ?? false) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }
        if (isset($result['slot_conflict'])) {
            return $this->conflictResponse($response, $result['slot_conflict']);
        }
        if ($result['state_conflict'] ?? false) {
            return $this->json($response, ['error' => 'Solo se pueden modificar citas programadas.'], 409);
        }
        $appointment = $result['appointment'];

        return $this->json($response, ['data' => $appointment->toArray()], 200);
    }

    public function cancel(Request $request, Response $response, array $args): Response
    {
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return $this->json($response, ['error' => 'El identificador de la cita debe ser un entero positivo.'], 422);
        }
        $identity = $this->identityFromQuery($request);
        if ($identity === null || !in_array($identity['rol_id'], [1, 3], true)) {
            return $this->json($response, ['error' => 'No tiene permiso para cancelar citas.'], 403);
        }

        $eloquent = $this->container->get('eloquent');
        $result = $eloquent->connection()->transaction(function () use ($id, $identity): array {
            $appointment = CitasModel::query()
                ->with('paciente')
                ->whereKey($id)
                ->lockForUpdate()
                ->first();
            if ($appointment === null) {
                return ['not_found' => true];
            }
            if ($identity['rol_id'] === 3 && (int) $appointment->paciente->usuario_id !== $identity['usuario_id']) {
                return ['forbidden' => true];
            }
            if ($appointment->estado !== 'Programada') {
                return ['state_conflict' => true];
            }

            $appointment->estado = 'Cancelada';
            $appointment->save();
            return ['appointment' => $appointment];
        });

        if ($result['not_found'] ?? false) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }
        if ($result['forbidden'] ?? false) {
            return $this->json($response, ['error' => 'Solo puede cancelar sus propias citas.'], 403);
        }
        if ($result['state_conflict'] ?? false) {
            return $this->json($response, ['error' => 'Solo se pueden cancelar citas programadas.'], 409);
        }
        $appointment = $result['appointment'];

        return $this->json($response, ['data' => $appointment->toArray()], 200);
    }

    public function updateEstado(Request $request, Response $response, array $args): Response
    {
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return $this->json($response, ['error' => 'El identificador de la cita debe ser un entero positivo.'], 422);
        }
        $identity = $this->identityFromQuery($request);
        if ($identity === null || !in_array($identity['rol_id'], [1, 2], true)) {
            return $this->json($response, ['error' => 'No tiene permiso para cambiar estados de citas.'], 403);
        }

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $state = $data['estado'] ?? null;
        if (!is_string($state) || !in_array($state, ['Programada', 'Completada', 'Cancelada'], true)) {
            return $this->json($response, ['error' => 'Debe indicar un estado válido.'], 422);
        }
        if ($identity['rol_id'] === 2 && $state !== 'Completada') {
            return $this->json($response, ['error' => 'El médico solo puede marcar citas como Completada.'], 403);
        }

        $eloquent = $this->container->get('eloquent');
        $result = $eloquent->connection()->transaction(function () use ($id, $identity, $state): array {
            $appointment = CitasModel::query()
                ->with('medico')
                ->whereKey($id)
                ->lockForUpdate()
                ->first();
            if ($appointment === null) {
                return ['not_found' => true];
            }
            if ($identity['rol_id'] === 2 && (int) $appointment->medico->usuario_id !== $identity['usuario_id']) {
                return ['forbidden' => true];
            }
            if ($appointment->estado !== 'Programada') {
                return ['state_conflict' => true];
            }
            $timezone = new \DateTimeZone('America/Costa_Rica');
            if (
                $state === 'Completada'
                && new DateTimeImmutable((string) $appointment->fecha_hora, $timezone)
                    > new DateTimeImmutable('now', $timezone)
            ) {
                return ['date_conflict' => true];
            }

            $appointment->estado = $state;
            $appointment->save();
            return ['appointment' => $appointment];
        });

        if ($result['not_found'] ?? false) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }
        if ($result['forbidden'] ?? false) {
            return $this->json($response, ['error' => 'Solo puede cambiar el estado de sus propias citas.'], 403);
        }
        if ($result['state_conflict'] ?? false) {
            return $this->json($response, ['error' => 'Solo se pueden cambiar citas programadas.'], 409);
        }
        if ($result['date_conflict'] ?? false) {
            return $this->json($response, ['error' => 'No se puede completar una cita antes de su fecha y hora.'], 422);
        }
        $appointment = $result['appointment'];

        return $this->json($response, ['data' => $appointment->toArray()], 200);
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return $this->json($response, ['error' => 'El identificador de la cita debe ser un entero positivo.'], 422);
        }

        $eloquent = $this->container->get('eloquent');
        $result = $eloquent->connection()->transaction(function () use ($id): array {
            $appointment = CitasModel::query()->whereKey($id)->lockForUpdate()->first();
            if ($appointment === null) {
                return ['not_found' => true];
            }
            if ($appointment->estado !== 'Cancelada') {
                return ['state_conflict' => true];
            }

            $appointment->delete();
            return ['deleted' => true];
        });

        if ($result['not_found'] ?? false) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }
        if ($result['state_conflict'] ?? false) {
            return $this->json($response, ['error' => 'Solo se pueden eliminar citas canceladas.'], 409);
        }

        return $this->json($response, ['message' => 'Cita eliminada exitosamente.'], 200);
    }

    private function appointmentsQuery(object $eloquent): object
    {
        return $eloquent->table('citas as c')
            ->join('pacientes as p', 'c.paciente_id', '=', 'p.id')
            ->join('medicos as m', 'c.medico_id', '=', 'm.id')
            ->select([
                'c.id',
                'c.paciente_id',
                'c.medico_id',
                'c.fecha_hora',
                'c.estado',
                'c.motivo',
                'p.nombre_completo as paciente_nombre',
                'm.nombre_completo as medico_nombre',
            ]);
    }

    private function authorizeOwner(Request $request, int $profileId, int $expectedRole, string $model): bool
    {
        $identity = $this->identityFromQuery($request);
        if ($identity === null) {
            return false;
        }
        if ($identity['rol_id'] === 1) {
            return true;
        }
        if ($identity['rol_id'] !== $expectedRole) {
            return false;
        }

        return $model::query()
            ->whereKey($profileId)
            ->where('usuario_id', $identity['usuario_id'])
            ->exists();
    }

    private function identityFromQuery(Request $request): ?array
    {
        $params = $request->getQueryParams();
        $userId = filter_var($params['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        $roleId = filter_var($params['rol_id'] ?? null, FILTER_VALIDATE_INT);
        if ($userId === false || $userId < 1 || $roleId === false) {
            return null;
        }

        return ['usuario_id' => $userId, 'rol_id' => $roleId];
    }

    private function findConflict(int $patientId, int $doctorId, string $dateTime, ?int $excludeId = null): ?string
    {
        $query = CitasModel::query()
            ->where('fecha_hora', $dateTime)
            ->where('estado', 'Programada')
            ->where(function ($query) use ($patientId, $doctorId): void {
                $query->where('medico_id', $doctorId)->orWhere('paciente_id', $patientId);
            });
        if ($excludeId !== null) {
            $query->where('id', '<>', $excludeId);
        }

        $existing = $query->first(['medico_id', 'paciente_id']);
        if ($existing === null) {
            return null;
        }

        return (int) $existing->medico_id === $doctorId ? 'medico' : 'paciente';
    }

    private function optionalPositiveId(mixed $value): int|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_int($value) && !is_string($value)) {
            return false;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT);
        return $id !== false && $id > 0 ? $id : false;
    }

    private function optionalDate(mixed $value): string|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            return false;
        }

        return $value;
    }

    private function isValidDateTime(string $value): bool
    {
        $dateTime = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
        $errors = DateTimeImmutable::getLastErrors();

        return $dateTime !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $dateTime->format('Y-m-d H:i:s') === $value;
    }

    private function isInThePast(string $value): bool
    {
        $dateTime = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
        return $dateTime === false || $dateTime <= new DateTimeImmutable('now');
    }

    private function isDuplicate(QueryException $exception): bool
    {
        return (int) ($exception->errorInfo[1] ?? 0) === 1062;
    }

    private function duplicateType(QueryException $exception): string
    {
        return str_contains((string) ($exception->errorInfo[2] ?? ''), 'paciente')
            ? 'paciente'
            : 'medico';
    }

    private function isForeignKeyViolation(QueryException $exception): bool
    {
        return (int) ($exception->errorInfo[1] ?? 0) === 1452;
    }

    private function conflictResponse(Response $response, string $conflict): Response
    {
        $subject = $conflict === 'paciente' ? 'El paciente' : 'El médico';
        return $this->json($response, [
            'error' => "{$subject} ya tiene una cita programada en ese horario.",
        ], 409);
    }

    private function json(Response $response, array $payload, int $status): Response
    {
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }
}
