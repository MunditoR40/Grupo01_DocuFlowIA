<?php
declare(strict_types=1);

require_once __DIR__ . '/../middleware/Auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Método no permitido. Use GET.',
    ], 405);
}

$usuario = Auth::requireAuth();

Auth::jsonResponse([
    'ok'          => true,
    'autenticado' => true,
    'usuario'     => [
        'id'             => $usuario['id'],
        'nombre'         => $usuario['nombre'],
        'email'          => $usuario['email'],
        'rol'            => $usuario['rol'],
        'rol_nombre'     => $usuario['rol_nombre'],
        'dependencia_id' => $usuario['dependencia_id'],
        'dependencia'    => $usuario['dependencia'],
    ],
    'sesion'      => [
        'ultimo_acceso'      => $usuario['ultimo_acceso'],
        'timeout_segundos'   => Auth::SESSION_TIMEOUT,
        'expira_en_segundos' => Auth::SESSION_TIMEOUT,
    ],
], 200);
