<?php

declare(strict_types=1);

namespace App\controllers;

use App\Services\DataService;
use App\Validators\PasswordValidator;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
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
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $errors = (new PasswordValidator())->validateChange($data);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        $token = $request->getAttribute('token');
        $sub = is_object($token) ? ($token->sub ?? null) : (is_array($token) ? ($token['sub'] ?? null) : null);
        $userId = filter_var($sub, FILTER_VALIDATE_INT);
        if ($userId === false || $userId === null || $userId < 1) {
            return $this->json($response, ['error' => 'No se pudo identificar al usuario autenticado.'], 401);
        }

        try {
            $dataService = $this->container->get(DataService::class);
            return $this->proxy(
                $response,
                $dataService->put(
                    'usuarios/' . $userId . '/password',
                    json_encode([
                        'current_password' => $data['current_password'],
                        'new_password' => $data['new_password'],
                    ], JSON_THROW_ON_ERROR)
                )
            );
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo actualizar la contraseña.'], 502);
        } catch (\JsonException) {
            return $this->json($response, ['error' => 'No se pudo procesar la solicitud de contraseña.'], 500);
        }
    }

    public function resetPassword(Request $request, Response $response, array $args): Response
    {
        $userId = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($userId === false || $userId === null || $userId < 1) {
            return $this->json($response, ['error' => 'El ID del usuario no es válido.'], 422);
        }

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $errors = (new PasswordValidator())->validateReset($data);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        try {
            $dataService = $this->container->get(DataService::class);
            return $this->proxy(
                $response,
                $dataService->put(
                    'usuarios/' . $userId . '/reset-password',
                    json_encode(['new_password' => $data['temporary_password']], JSON_THROW_ON_ERROR)
                )
            );
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo actualizar la contraseña.'], 502);
        } catch (\JsonException) {
            return $this->json($response, ['error' => 'No se pudo procesar la solicitud de contraseña.'], 500);
        }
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
