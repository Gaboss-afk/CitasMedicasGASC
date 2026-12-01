<?php

declare(strict_types=1);

namespace App\controllers;

use App\Models\AdministradorModel;
use App\Models\User;
use Illuminate\Database\QueryException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class Administrador
{
    private ContainerInterface $container;

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    public function read(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');

        $query = AdministradorModel::query()
            ->join('usuarios', 'administradores.usuario_id', '=', 'usuarios.id')
            ->select([
                'administradores.id',
                'administradores.usuario_id',
                'administradores.nombre_completo',
                'usuarios.username',
            ]);

        if (isset($args['id'])) {
            $id = filter_var($args['id'], FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                return $this->json($response, ['error' => 'El ID del administrativo no es válido.'], 422);
            }

            $administrador = $query->where('administradores.id', $id)->first();
            if ($administrador === null) {
                return $this->json($response, ['error' => 'Administrativo no encontrado.'], 404);
            }

            return $this->json($response, ['data' => $administrador->toArray()], 200);
        }

        $administradores = $query
            ->orderBy('administradores.nombre_completo')
            ->get()
            ->toArray();

        return $this->json($response, ['data' => $administradores], 200);
    }

    public function filter(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');

        $offset = filter_var($args['offset'] ?? 0, FILTER_VALIDATE_INT);
        $limit = filter_var($args['limit'] ?? 20, FILTER_VALIDATE_INT);
        if ($offset === false || $offset < 0 || $limit === false || $limit < 1 || $limit > 100) {
            return $this->json(
                $response,
                ['error' => 'El offset debe ser mayor o igual a 0 y el límite debe estar entre 1 y 100.'],
                422
            );
        }

        $params = $request->getQueryParams();
        $name = trim((string) ($params['nombre'] ?? $params['nombre_completo'] ?? ''));
        $username = trim((string) ($params['username'] ?? ''));

        $query = AdministradorModel::query()
            ->join('usuarios', 'administradores.usuario_id', '=', 'usuarios.id')
            ->select([
                'administradores.id',
                'administradores.usuario_id',
                'administradores.nombre_completo',
                'usuarios.username',
            ]);

        if ($name !== '') {
            $query->where('administradores.nombre_completo', 'like', "%{$name}%");
        }
        if ($username !== '') {
            $query->where('usuarios.username', '=', $username);
        }

        $total = (clone $query)->count('administradores.id');
        $administradores = $query
            ->orderBy('administradores.nombre_completo')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->toArray();

        return $this->json($response, [
            'data' => $administradores,
            'pagination' => [
                'offset' => $offset,
                'limit' => $limit,
                'total' => $total,
            ],
        ], 200);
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
