<?php
declare (strict_types=1);

namespace App\Validators;

use Respect\Validation\ValidatorBuilder as v;

final class PacienteValidator {
    private function reglas(): array {
        return [
            'cedula' => [
                'regla' => v::stringType()
                    ->notBlank()
                    ->regex('/^(?:[1-9][0-9]{8}|5[0-9]{11})$/'),
                'mensaje' => 'La cédula es obligatoria y debe tener 9 dígitos o ser un DIMEX de 12 dígitos iniciado en 5.',
            ],
            'nombre_completo' => [
                'regla' => v::stringType()
                    ->notBlank()
                    ->length(v::between(11, 150))
                    ->regex('/^[A-Za-zÑñÁÉÍÓÚáéíóú]{2,}(?: [A-Za-zÑñÁÉÍÓÚáéíóú]{2,}){1,3}$/u'),
                'mensaje' => 'El nombre completo es obligatorio y debe tener entre 11 y 150 caracteres, solo letras y espacios.',
            ],
            'username' => [
                'regla' => v::stringType()
                ->notBlank()
                ->length(v::between(8, 16))
                ->regex('/^[a-z0-9]{8,16}$/'),
                'mensaje' => 'El username debe tener entre 8 y 16 caracteres y solo letras minúsculas y números, sin espacios.',
            ],
            'password' => [
                'regla' => v::stringType()
                    ->notBlank()
                    ->length(v::between(8, 16))
                    ->regex('/^(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[#$@*])[\s\S]{8,16}$/'),
                'mensaje' => 'La contraseña debe tener entre 8 y 16 caracteres, incluir mayúscula, minúscula, número y un símbolo especial.',
            ],
            'telefono' => [
                'regla' => v::stringType()
                    ->regex('/^[2-9][0-9]{3}-[0-9]{4}$/')
                    ->length(v::equals(9)),
                'mensaje' => 'El teléfono debe tener el formato 0000-0000 y 9 caracteres.',
            ],
        ];
    }

    public function validate(array $data): array {
        return $this->validateFields(
            $data,
            ['cedula', 'nombre_completo', 'fecha_nacimiento', 'username', 'password', 'telefono']
        );
    }

    public function validateUpdate(array $data): array {
        $fields = ['cedula', 'nombre_completo', 'fecha_nacimiento', 'telefono'];
        $presentFields = array_values(array_intersect($fields, array_keys($data)));
        if ($presentFields === []) {
            return ['body' => 'Debe enviar al menos un campo de paciente para actualizar.'];
        }

        return $this->validateFields($data, $presentFields);
    }

    private function validateFields(array $data, array $fields): array {
        $errores = [];
        $rules = $this->reglas();

        foreach ($fields as $campo) {
            $valor = $data[$campo] ?? null;
            if ($campo === 'fecha_nacimiento') {
                if (!is_string($valor) || !$this->validDate($valor)) {
                    $errores[$campo] = 'La fecha de nacimiento debe tener una fecha válida en formato YYYY-MM-DD.';
                }
                continue;
            }

            if ($campo === 'telefono' && ($valor === null || $valor === "")) {
                continue;
            }
            $config = $rules[$campo];
            if (!is_string($valor) || $config['regla']->validate($valor)->hasFailed()) {
                $errores[$campo] = $config['mensaje'];
            }
        }

        return $errores;
    }

    private function validDate(string $date): bool {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $date));
        return checkdate($month, $day, $year);
    }
}