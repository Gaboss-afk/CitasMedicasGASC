<?php

declare(strict_types=1);

namespace App\controllers;

use App\Models\User;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class Usuario
{
    public function __construct(private ContainerInterface $container)
    {
    }

    public function changePassword(Request $request, Response $response, array $args): Response
    {
        $id = $this->userId($args);
        if ($id === null) {
            return $this->json($response, ['error' => 'El ID del usuario no es válido.'], 422);
        }

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $current = is_string($data['current_password'] ?? null) ? $data['current_password'] : '';
        $new = is_string($data['new_password'] ?? null) ? $data['new_password'] : '';
        if ($current === '') {
            return $this->json($response, [
                'errors' => ['current_password' => 'La contraseña actual es obligatoria.'],
            ], 422);
        }
        $passwordError = $this->passwordError($new);
        if ($passwordError !== null) {
            return $this->json($response, ['errors' => ['new_password' => $passwordError]], 422);
        }

        $this->container->get('eloquent');
        $user = User::find($id);
        if ($user === null) {
            return $this->json($response, ['error' => 'Usuario no encontrado.'], 404);
        }
        if (!password_verify($current, (string) $user->password)) {
            return $this->json($response, [
                'errors' => ['current_password' => 'La contraseña actual es incorrecta.'],
            ], 422);
        }

        $user->password = password_hash($new, PASSWORD_DEFAULT);
        $user->save();

        return $this->json($response, ['message' => 'Contraseña actualizada correctamente.'], 200);
    }

    public function resetPassword(Request $request, Response $response, array $args): Response
    {
        $id = $this->userId($args);
        if ($id === null) {
            return $this->json($response, ['error' => 'El ID del usuario no es válido.'], 422);
        }

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $new = is_string($data['new_password'] ?? null) ? $data['new_password'] : '';
        $passwordError = $this->passwordError($new);
        if ($passwordError !== null) {
            return $this->json($response, ['errors' => ['new_password' => $passwordError]], 422);
        }

        $this->container->get('eloquent');
        $user = User::find($id);
        if ($user === null) {
            return $this->json($response, ['error' => 'Usuario no encontrado.'], 404);
        }

        $user->password = password_hash($new, PASSWORD_DEFAULT);
        $user->save();

        return $this->json($response, ['message' => 'Contraseña restablecida correctamente.'], 200);
    }

    private function userId(array $args): ?int
    {
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);

        return ($id === false || $id === null || $id < 1) ? null : $id;
    }

    private function passwordError(string $password): ?string
    {
        if (mb_strlen($password) < 8) {
            return 'La contraseña debe tener al menos 8 caracteres.';
        }
        if (strlen($password) > 72) {
            return 'La contraseña no debe superar los 72 bytes.';
        }

        return null;
    }

    private function json(Response $response, array $payload, int $status): Response
    {
        $response->getBody()->write(json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ));

        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }
}
