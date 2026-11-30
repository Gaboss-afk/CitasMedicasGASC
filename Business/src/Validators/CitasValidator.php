<?php

declare(strict_types=1);

namespace App\Validators;

final class CitasValidator
{
    private const TIMEZONE = 'America/Costa_Rica';

    public function validateId(mixed $id, string $field = 'id'): array
    {
        $validatedId = filter_var($id, FILTER_VALIDATE_INT);
        if ($validatedId === false || $validatedId < 1) {
            return [$field => 'Debe ser un entero positivo.'];
        }

        return [];
    }

    public function validateCreate(array $data): array
    {
        $errors = [];
        $allowedFields = ['paciente_id', 'medico_id', 'fecha_hora', 'motivo'];

        foreach (array_diff(array_keys($data), $allowedFields) as $field) {
            $errors[$field] = 'Este campo no se puede enviar al crear una cita.';
        }

        foreach (['paciente_id', 'medico_id'] as $field) {
            $validatedId = filter_var($data[$field] ?? null, FILTER_VALIDATE_INT);
            if ($validatedId === false || $validatedId < 1) {
                $errors[$field] = 'Debe ser un entero positivo.';
            }
        }

        if (!$this->isValidDateTime($data['fecha_hora'] ?? null)) {
            $errors['fecha_hora'] = 'Debe tener el formato Y-m-d H:i:s.';
        } elseif ($this->isInThePast($data['fecha_hora'])) {
            $errors['fecha_hora'] = 'La fecha y hora de la cita deben ser futuras.';
        }

        $this->validateReason($data, $errors);

        return $errors;
    }

    public function validateUpdate(array $data): array
    {
        $allowedFields = ['paciente_id', 'medico_id', 'fecha_hora', 'motivo'];
        $errors = [];

        foreach (array_diff(array_keys($data), $allowedFields) as $field) {
            $errors[$field] = 'Este campo no se puede actualizar en una cita.';
        }

        if (array_intersect(array_keys($data), $allowedFields) === []) {
            $errors['body'] = 'Debe indicar al menos un campo válido para actualizar.';
        }

        foreach (['paciente_id', 'medico_id'] as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }

            $validatedId = filter_var($data[$field], FILTER_VALIDATE_INT);
            if ($validatedId === false || $validatedId < 1) {
                $errors[$field] = 'Debe ser un entero positivo.';
            }
        }

        if (array_key_exists('fecha_hora', $data) && !$this->isValidDateTime($data['fecha_hora'])) {
            $errors['fecha_hora'] = 'Debe tener el formato Y-m-d H:i:s.';
        } elseif (array_key_exists('fecha_hora', $data) && $this->isInThePast($data['fecha_hora'])) {
            $errors['fecha_hora'] = 'La fecha y hora de la cita deben ser futuras.';
        }

        $this->validateReason($data, $errors);

        return $errors;
    }

    public function validateEstado(array $data): array
    {
        $errors = [];

        foreach (array_diff(array_keys($data), ['estado']) as $field) {
            $errors[$field] = 'Este campo no se puede enviar al cambiar el estado.';
        }

        if (!is_string($data['estado'] ?? null)
            || !in_array($data['estado'], ['Programada', 'Completada', 'Cancelada'], true)
        ) {
            $errors['estado'] = 'Debe indicar un estado válido.';
        }

        return $errors;
    }

    private function validateReason(array $data, array &$errors): void
    {
        if (!array_key_exists('motivo', $data) || $data['motivo'] === null) {
            return;
        }

        if (!is_string($data['motivo'])) {
            $errors['motivo'] = 'El motivo debe ser texto o null.';
            return;
        }

        if (mb_strlen($data['motivo']) > 500) {
            $errors['motivo'] = 'El motivo debe tener máximo 500 caracteres.';
        }
    }

    private function isValidDateTime(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $parsedDateTime = \DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $value,
            new \DateTimeZone(self::TIMEZONE)
        );
        $dateErrors = \DateTimeImmutable::getLastErrors();

        return $parsedDateTime !== false
            && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
            && $parsedDateTime->format('Y-m-d H:i:s') === $value;
    }

    private function isInThePast(string $value): bool
    {
        $timezone = new \DateTimeZone(self::TIMEZONE);
        $dateTime = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, $timezone);

        return $dateTime === false || $dateTime <= new \DateTimeImmutable('now', $timezone);
    }
}