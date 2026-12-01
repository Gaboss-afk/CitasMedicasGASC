<?php

declare(strict_types=1);

namespace App\controllers;

use App\Services\DataService;
use App\Validators\AdministradorValidator;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use JsonException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class Administrador
{
    public function __construct(private ContainerInterface $container)
    {
    }

    public function read(Request $request, Response $response, array $args): Response
    {
        try {
            $dataService = $this->container->get(DataService::class);
            $path = isset($args['id']) ? 'administradores/' . rawurlencode($args['id']) : 'administradores';

            return $this->proxy($response, $dataService->get($path));
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }

    public function filter(Request $request, Response $response, array $args): Response
    {
        try {
            $dataService = $this->container->get(DataService::class);
            $path = 'administradores/filter/'
                . rawurlencode($args['offset'])
                . '/'
                . rawurlencode($args['limit']);

            return $this->proxy($response, $dataService->get($path, $request->getQueryParams()));
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }

    public function create(Request $request, Response $response, array $args): Response
    {
        try {
            $data = $this->readJsonBody($request, $response);
            if ($data instanceof Response) {
                return $data;
            }

            $validator = new AdministradorValidator();
            $errors = $validator->validateCreate($data);
            if ($errors !== []) {
                return $this->json($response, ['errors' => $errors], 422);
            }

            $dataService = $this->container->get(DataService::class);
            $duplicate = $this->usernameAlreadyExists($dataService, $data['username'], null, $response);
            if ($duplicate instanceof Response) {
                return $duplicate;
            }
            if ($duplicate) {
                return $this->json($response, ['error' => 'El nombre de usuario ya está registrado.'], 409);
            }

            $body = json_encode($data, JSON_THROW_ON_ERROR);
            return $this->proxy($response, $dataService->post('administradores', $body));
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        } catch (JsonException) {
            return $this->json($response, ['error' => 'No se pudo procesar la respuesta del servicio de datos.'], 502);
        }
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id < 1) {
            return $this->json($response, ['error' => 'El ID del administrativo no es válido.'], 422);
        }

        try {
            $data = $this->readJsonBody($request, $response);
            if ($data instanceof Response) {
                return $data;
            }

            $errors = (new AdministradorValidator())->validateUpdate($data);
            if ($errors !== []) {
                return $this->json($response, ['errors' => $errors], 422);
            }

            $dataService = $this->container->get(DataService::class);
            $existing = $dataService->get('administradores/' . $id);
            if ($existing->getStatusCode() !== 200) {
                return $this->proxy($response, $existing);
            }

            $duplicate = $this->usernameAlreadyExists($dataService, $data['username'], $id, $response);
            if ($duplicate instanceof Response) {
                return $duplicate;
            }
            if ($duplicate) {
                return $this->json($response, ['error' => 'El nombre de usuario ya está registrado.'], 409);
            }

            $body = json_encode($data, JSON_THROW_ON_ERROR);
            return $this->proxy($response, $dataService->put('administradores/' . $id, $body));
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        } catch (JsonException) {
            return $this->json($response, ['error' => 'No se pudo procesar la respuesta del servicio de datos.'], 502);
        }
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id < 1) {
            return $this->json($response, ['error' => 'El ID del administrativo no es válido.'], 422);
        }

        $token = $request->getAttribute('token');
        $sub = is_object($token) ? ($token->sub ?? null) : (is_array($token) ? ($token['sub'] ?? null) : null);
        $usuarioId = filter_var($sub, FILTER_VALIDATE_INT);
        if ($usuarioId === false || $usuarioId === null || $usuarioId < 1) {
            return $this->json($response, ['error' => 'No se pudo identificar al usuario autenticado.'], 401);
        }

        try {
            $dataService = $this->container->get(DataService::class);
            $lookup = $dataService->get('administradores/' . $id);
            if ($lookup->getStatusCode() !== 200) {
                return $this->proxy($response, $lookup);
            }

            $payload = json_decode((string) $lookup->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $targetUsuarioId = filter_var($payload['data']['usuario_id'] ?? null, FILTER_VALIDATE_INT);
            if ($targetUsuarioId === false || $targetUsuarioId === null) {
                return $this->json($response, ['error' => 'No se pudo verificar el usuario asociado.'], 502);
            }
            if ($usuarioId === $targetUsuarioId) {
                return $this->json($response, [
                    'error' => 'No puede eliminar el administrativo asociado a su propia sesión.',
                ], 409);
            }

            return $this->proxy($response, $dataService->delete('administradores/' . $id));
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        } catch (JsonException) {
            return $this->json($response, ['error' => 'No se pudo procesar la respuesta del servicio de datos.'], 502);
        }
    }

    private function readJsonBody(Request $request, Response $response): array|Response
    {
        $request->getBody()->rewind();
        $data = json_decode((string) $request->getBody(), true);
        if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }

        return $data;
    }

    private function usernameAlreadyExists(
        DataService $dataService,
        string $username,
        ?int $ignoreId,
        Response $response
    ): bool|Response {
        $lookup = $dataService->get('administradores/filter/0/10', ['username' => $username]);
        if ($lookup->getStatusCode() !== 200) {
            return $this->proxy($response, $lookup);
        }

        try {
            $payload = json_decode((string) $lookup->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->json($response, ['error' => 'Respuesta inválida del servicio de datos.'], 502);
        }

        if (!is_array($payload) || !is_array($payload['data'] ?? null)) {
            return $this->json($response, ['error' => 'Respuesta inválida del servicio de datos.'], 502);
        }

        foreach ($payload['data'] as $administrador) {
            if ((int) ($administrador['id'] ?? 0) !== $ignoreId) {
                return true;
            }
        }

        return false;
    }

    private function proxy(Response $response, Response $upstream): Response
    {
        $response->getBody()->write((string) $upstream->getBody());

        return $response
            ->withHeader(
                'Content-Type',
                $upstream->getHeaderLine('Content-Type') ?: 'application/json; charset=utf-8'
            )
            ->withStatus($upstream->getStatusCode());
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
