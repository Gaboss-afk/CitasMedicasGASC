<?php
namespace App\controllers;
use App\Models\PacienteModel;
use App\Models\User;
use Illuminate\Database\QueryException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Container\ContainerInterface;

class Paciente {
  

    public function __construct(private ContainerInterface $container) {
        
    }

    public function read(Request $request, Response $response, array $args): Response {
        $this->container->get('eloquent');
        if (isset($args['id'])) {
            $id = filter_var($args['id'], FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                return $this->json($response, ['error' => 'El ID del paciente no es válido.'], 422);
            }

            $paciente = PacienteModel::query()
                ->select(['id', 'usuario_id', 'cedula', 'nombre_completo', 'fecha_nacimiento', 'telefono'])
                ->find($id);
            if ($paciente === null) {
                return $this->json($response, ['error' => 'Paciente no encontrado.'], 404);
            }

            return $this->json($response, ['data' => $paciente->toArray()], 200);
        }

        $pacientes = PacienteModel::query()
            ->select(['id', 'usuario_id', 'cedula', 'nombre_completo', 'fecha_nacimiento', 'telefono'])
            ->get()
            ->toArray();
        return $this->json($response, ['data' => $pacientes], 200);
    }

    public function filter(Request $request, Response $response, array $args): Response {
        $this->container->get('eloquent');
        //?? coalescing operator to provide default values if offset or limit are not provided
        $offset = filter_var($args['offset'] ?? 0, FILTER_VALIDATE_INT);
        $limit = filter_var($args['limit'] ?? 20, FILTER_VALIDATE_INT);
        if ($offset === false || $offset < 0 || $limit === false || $limit < 1 || $limit > 100) {
            return $this->json($response, [
                'error' => 'El offset debe ser mayor o igual a 0 y el límite debe estar entre 1 y 100.',
            ], 422);
        }

        $params = $request->getQueryParams();
        //Operador de coalescencia nula (??) para proporcionar valores predeterminados si los parámetros no están presentes
        $cedula = trim((string) ($params['cedula'] ?? ''));
        $name = trim((string) ($params['nombre'] ?? $params['nombre_completo'] ?? ''));

        $query = PacienteModel::query()
            ->select([
                'pacientes.id',
                'pacientes.usuario_id',
                'pacientes.cedula',
                'pacientes.nombre_completo',
                'pacientes.fecha_nacimiento',
                'pacientes.telefono',
            ]);
        if ($name !== '') {
            $query->where('pacientes.nombre_completo', 'like', "%{$name}%");
        }
        if ($cedula !== '') {
            $query->where('pacientes.cedula', 'like', "%{$cedula}%");
        }

        $total = (clone $query)->count('pacientes.id');
        $pacientes = $query
            ->orderBy('pacientes.nombre_completo')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->toArray();

        return $this->json($response, [
            'data' => $pacientes,
            'pagination' => [
                'offset' => $offset,
                'limit' => $limit,
                'total' => $total,
            ],
        ], 200);
    }

    public function create(Request $request, Response $response, array $args): Response {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];

        $errors = [];
        $cedula = is_string($data['cedula'] ?? null) ? trim($data['cedula']) : '';
        $fullName = is_string($data['nombre_completo'] ?? null) ? trim($data['nombre_completo']) : '';
        $birth_date = is_string($data['fecha_nacimiento'] ?? null) ? trim($data['fecha_nacimiento']) : '';
        $username = is_string($data['username'] ?? null) ? trim($data['username']) : '';
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        $phone = null;
        

        if (!$this->validCedula($cedula)) {
            $errors['cedula'] = 'Debe tener 9 dígitos o ser un DIMEX de 12 dígitos iniciado en 5.';
        }
        if (!$this->validName($fullName)) {
            $errors['nombre_completo'] = 'Es obligatorio y debe tener entre 11 y 150 caracteres válidos.';
        }
        if (!$this->validDate($birth_date)) {
            $errors['fecha_nacimiento'] = 'Es obligatoria y debe tener el formato YYYY-MM-DD.';
        }

        if (!$this->validUsername($username)) {
            $errors['username'] = 'Debe tener entre 8 y 16 caracteres en minúscula o números.';
        }
        if (!$this->validPassword($password)) {
            $errors['password'] = 'Debe tener entre 8 y 16 caracteres e incluir mayúscula, minúscula, número y símbolo (#$@*).';
        }
        if (array_key_exists('telefono', $data) && $data['telefono'] !== null && $data['telefono'] !== '') {
            if (!is_string($data['telefono'])) {
                $errors['telefono'] = 'Debe tener el formato ####-####.';
            } else {
                $phone = trim($data['telefono']);
                if ($phone === '') {
                    $phone = null;
                } elseif (!$this->validPhone($phone)) {
                    $errors['telefono'] = 'Debe tener el formato ####-####.';
                }
            }
        }

        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }
        try {
            $eloquent = $this->container->get('eloquent');
            $paciente = $eloquent->connection()->transaction(
                static function () use ($cedula, $fullName, $birth_date, $phone, $username, $password): PacienteModel {
                    $roleId = User::query()
                        ->from('roles')
                        ->where('nombre', 'Paciente')
                        ->value('id');

                    if ($roleId === null) {
                        throw new \RuntimeException('El rol Paciente no está configurado.');
                    }
                    $user = User::create([
                        'username' => $username,
                        'password' => password_hash($password, PASSWORD_DEFAULT),
                        'rol_id' => $roleId,
                        'activo' => true,
                    ]);
                    return PacienteModel::create([
                        'usuario_id' => $user->id,
                        'cedula' => $cedula,
                        'nombre_completo' => $fullName,
                        'fecha_nacimiento' => $birth_date,
                        'telefono' => $phone,
                    ]);
                }
            );
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                $message = (string) ($exception->errorInfo[2] ?? '');

                if (str_contains($message, 'username')) {
                    return $this->json($response, ['error' => 'El nombre de usuario ya está registrado.'], 409);
                }
                return $this->json($response, ['error' => 'La cédula ya está registrada.'], 409);
            }
            throw $exception;
        }
        return $this->json($response, ['data' => $paciente->toArray()], 201);
    }

    public function update(Request $request, Response $response, array $args): Response {
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id < 1) {
            return $this->json($response, ['error' => 'El ID del paciente no es válido.'], 422);
        }

        $this->container->get('eloquent');
        $paciente = PacienteModel::find($id);
        if ($paciente === null) {
            return $this->json($response, ['error' => 'Paciente no encontrado.'], 404);
        }

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $errors = [];
        $updated = false;

        if (array_key_exists('cedula', $data)) {
            $cedula = is_string($data['cedula']) ? trim($data['cedula']) : '';
            if (!$this->validCedula($cedula)) {
                $errors['cedula'] = 'Debe tener 9 dígitos o ser un DIMEX de 12 dígitos iniciado en 5.';
            } else {
                $paciente->cedula = $cedula;
                $updated = true;
            }
        }
        if (array_key_exists('nombre_completo', $data)) {
            $fullName = is_string($data['nombre_completo']) ? trim($data['nombre_completo']) : '';
            if (!$this->validName($fullName)) {
                $errors['nombre_completo'] = 'Es obligatorio y debe tener entre 11 y 150 caracteres válidos.';
            } else {
                $paciente->nombre_completo = $fullName;
                $updated = true;
            }
        }
        if (array_key_exists('fecha_nacimiento', $data)) {
            $birthDate = is_string($data['fecha_nacimiento']) ? trim($data['fecha_nacimiento']) : '';
            if (!$this->validDate($birthDate)) {
                $errors['fecha_nacimiento'] = 'Debe tener el formato YYYY-MM-DD.';
            } else {
                $paciente->fecha_nacimiento = $birthDate;
                $updated = true;
            }
        }
        if (array_key_exists('telefono', $data)) {
            $phone = $data['telefono'];
            if ($phone === null || $phone === '') {
                $paciente->telefono = null;
                $updated = true;
            } elseif (!is_string($phone) || !$this->validPhone(trim($phone))) {
                $errors['telefono'] = 'Debe tener el formato ####-####.';
            } else {
                $paciente->telefono = trim($phone);
                $updated = true;
            }
        }

        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }
        if (!$updated) {
            return $this->json($response, ['error' => 'Debe enviar al menos un campo válido para actualizar.'], 422);
        }

        try {
            $paciente->save();
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                return $this->json($response, ['error' => 'La cédula ya está registrada.'], 409);
            }
            throw $exception;
        }

        return $this->json($response, ['data' => $paciente->toArray()], 200);
    }
    public function delete(Request $request, Response $response, array $args): Response {
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id < 1) {
            return $this->json($response, ['error' => 'El ID del paciente no es válido.'], 422);
        }

        $eloquent = $this->container->get('eloquent');
        $paciente = PacienteModel::find($id);
        if ($paciente === null) {
            return $this->json($response, ['error' => 'Paciente no encontrado.'], 404);
        }

        $citas = $eloquent->table('citas')->where('paciente_id', $paciente->id);
        if ((clone $citas)->where('estado', 'Programada')->exists()) {
            return $this->json($response, [
                'error' => 'No se puede eliminar un paciente con citas programadas.',
            ], 409);
        }
        if ($citas->exists()) {
            return $this->json($response, [
                'error' => 'No se puede eliminar el paciente porque conserva citas históricas asociadas.',
            ], 409);
        }

        $usuarioId = $paciente->usuario_id;
        $eloquent->connection()->transaction(static function () use ($paciente, $usuarioId): void {
            $paciente->delete();
            if ($usuarioId !== null) {
                $usuario = User::find($usuarioId);
                if ($usuario !== null) {
                    $usuario->delete();
                }
            }
        });

        return $this->json($response, ['message' => 'Paciente y usuario eliminados exitosamente.'], 200);
    }

    private function validCedula(string $cedula): bool {
        return preg_match('/^(?:[1-9][0-9]{8}|5[0-9]{11})$/', $cedula) === 1;
    }

    private function validName(string $name): bool {
        return mb_strlen($name) >= 11
            && mb_strlen($name) <= 150
            && preg_match('/^[A-Za-zÑñÁÉÍÓÚáéíóú]{2,}(?: [A-Za-zÑñÁÉÍÓÚáéíóú]{2,}){1,3}$/u', $name) === 1;
    }

    private function validDate(string $date): bool {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $date));
        return checkdate($month, $day, $year);
    }

    private function validUsername(string $username): bool {
        return preg_match('/^[a-z0-9]{8,16}$/', $username) === 1;
    }

    private function validPassword(string $password): bool {
        return preg_match('/^(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[#$@*])[\s\S]{8,16}$/', $password) === 1;
    }

    private function validPhone(string $phone): bool {
        return preg_match('/^[2-9][0-9]{3}-[0-9]{4}$/', $phone) === 1;
    }
    private function json(Response $response, array $payload, int $status): Response {
        $response->getBody()->write(json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ));

        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }
}