<?php
namespace App\controllers;

use App\Middleware\RoleMiddleware;
use Slim\Routing\RouteCollectorProxy;

$adminOnly = new RoleMiddleware([1], $app->getResponseFactory());
$patientAndAdmin = new RoleMiddleware([1, 3], $app->getResponseFactory());
$doctorAndAdmin = new RoleMiddleware([1, 2], $app->getResponseFactory());
$doctorAndPatient = new RoleMiddleware([2, 3], $app->getResponseFactory());
$allRoles = new RoleMiddleware([1, 2, 3], $app->getResponseFactory());

$app->group('/api', function(RouteCollectorProxy $api) use (
    $adminOnly,
    $patientAndAdmin,
    $doctorAndAdmin,
    $doctorAndPatient,
    $allRoles
) {
    $api->group('/auth', function(RouteCollectorProxy $endpoint) {
        $endpoint->post('/login', Auth::class . ':login');
        $endpoint->delete('/loggout/{id}', Auth::class . ':loggout');
        $endpoint->patch('/refresh-session/{id}', Auth::class . ':refreshSession');
    });
    $api->group('/medicos', function(RouteCollectorProxy $endpoint) {
        $endpoint->get('[/{id}]', Medico::class . ':read');
        $endpoint->get('/filter/{offset}/{limit}', Medico::class . ':filter');
        $endpoint->post('', Medico::class . ':create');
        $endpoint->put('/{id}', Medico::class . ':update');
        $endpoint->delete('/{id}', Medico::class . ':delete');
    })->add($adminOnly);
    $api->group('/pacientes', function(RouteCollectorProxy $endpoint) {
        $endpoint->get('[/{id}]', Paciente::class . ':read');
        $endpoint->get('/filter/{offset}/{limit}', Paciente::class . ':filter');
        $endpoint->post('', Paciente::class . ':create');
        $endpoint->put('/{id}', Paciente::class . ':update');
        $endpoint->delete('/{id}', Paciente::class . ':delete');
    })->add($adminOnly);
    $api->group('/administradores', function(RouteCollectorProxy $endpoint) {
        $endpoint->get('[/{id}]', Administrador::class . ':read');
        $endpoint->get('/filter/{offset}/{limit}', Administrador::class . ':filter');
        $endpoint->post('', Administrador::class . ':create');
        $endpoint->put('/{id}', Administrador::class . ':update');
        $endpoint->delete('/{id}', Administrador::class . ':delete');
    })->add($adminOnly);
    $api->group('/usuarios', function(RouteCollectorProxy $endpoint) use ($allRoles, $adminOnly) {
        $endpoint->patch('/password', Usuario::class . ':changePassword')->add($allRoles);
        $endpoint->patch('/reset-password/{id}', Usuario::class . ':resetPassword')->add($adminOnly);
    });
    $api->group('/citas', function(RouteCollectorProxy $endpoint) use (
        $adminOnly,
        $patientAndAdmin,
        $doctorAndAdmin,
        $doctorAndPatient
    ) {
        $endpoint->get('/filter/{offset}/{limit}', Citas::class . ':filter')->add($adminOnly);
        $endpoint->get('/mis-citas', Citas::class . ':misCitas')->add($doctorAndPatient);
        $endpoint->get('/paciente/{id}', Citas::class . ':readPaciente')->add($patientAndAdmin);
        $endpoint->get('/medico/{id}', Citas::class . ':readMedico')->add($doctorAndAdmin);
        $endpoint->post('', Citas::class . ':create')->add($adminOnly);
        $endpoint->put('/{id}', Citas::class . ':update')->add($adminOnly);
        $endpoint->patch('/cancel/{id}', Citas::class . ':cancel')->add($patientAndAdmin);
        $endpoint->patch('/estado/{id}', Citas::class . ':updateEstado')->add($doctorAndAdmin);
        $endpoint->delete('/{id}', Citas::class . ':delete')->add($adminOnly);
    });
});
