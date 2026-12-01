<?php

declare(strict_types=1);

namespace App\Validators;

use Respect\Validation\ValidatorBuilder as v;

final class AdministradorValidator
{
    public function validateCreate(array $data): array
    {
        $errors = $this->validateIdentity($data);
        $password = $data['password'] ?? null;

        if (
            !is_string($password)
            || v::stringType()->notBlank()->validate($password)->hasFailed()
            || mb_strlen($password) < 8
        ) {
            $errors['password'] = 'La contraseña es obligatoria y debe tener al menos 8 caracteres.';
        }

        return $errors;
    }

    public function validateUpdate(array $data): array
    {
        return $this->validateIdentity($data);
    }

    private function validateIdentity(array $data): array
    {
        $errors = [];
        $rules = [
            'nombre_completo' => [
                'rule' => v::stringType()->notBlank()->length(v::between(1, 150)),
                'message' => 'El nombre completo es obligatorio y debe tener máximo 150 caracteres.',
            ],
            'username' => [
                'rule' => v::stringType()->notBlank()->length(v::between(1, 50)),
                'message' => 'El username es obligatorio y debe tener máximo 50 caracteres.',
            ],
        ];

        foreach ($rules as $field => $config) {
            $value = $data[$field] ?? null;
            if (!is_string($value) || $config['rule']->validate(trim($value))->hasFailed()) {
                $errors[$field] = $config['message'];
            }
        }

        return $errors;
    }
}
