<?php

declare(strict_types=1);

namespace App\Validators;

final class PasswordValidator
{
    public function validateChange(array $data): array
    {
        $errors = [];
        $currentPassword = $data['current_password'] ?? null;
        $newPassword = $data['new_password'] ?? null;
        $confirmation = $data['confirm_password'] ?? null;

        if (!is_string($currentPassword) || $currentPassword === '') {
            $errors['current_password'] = 'La contraseña actual es obligatoria.';
        }
        if (!is_string($newPassword) || mb_strlen($newPassword) < 8) {
            $errors['new_password'] = 'La nueva contraseña debe tener al menos 8 caracteres.';
        }
        if (
            is_string($currentPassword)
            && is_string($newPassword)
            && $currentPassword === $newPassword
        ) {
            $errors['new_password'] = 'La nueva contraseña debe ser distinta de la actual.';
        }
        if (!is_string($confirmation) || $confirmation !== $newPassword) {
            $errors['confirm_password'] = 'La confirmación debe coincidir con la nueva contraseña.';
        }

        return $errors;
    }

    public function validateReset(array $data): array
    {
        $temporaryPassword = $data['temporary_password'] ?? null;
        if (!is_string($temporaryPassword) || mb_strlen($temporaryPassword) < 8) {
            return ['temporary_password' => 'La contraseña temporal debe tener al menos 8 caracteres.'];
        }

        return [];
    }
}
