<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/../middleware/Auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Método no permitido. Use POST.',
    ], 405);
}

$usuario = Auth::verificarSesion(false);

if ($usuario !== null) {
    try {
        $pdo = Conexion::obtenerConexion();
        Auth::registrarAuditoria(
            $pdo,
            (int)$usuario['id'],
            null,
            'LOGOUT',
            [
                'descripcion' => 'Cierre de sesión exitoso',
                'email'       => $usuario['email'],
                'rol'         => $usuario['rol'],
            ]
        );
    } catch (Throwable $e) {
        error_log('[DocuFlow][logout] No se pudo auditar cierre de sesión: ' . $e->getMessage());
    }
}

Auth::destruirSesion();

Auth::jsonResponse([
    'ok'      => true,
    'mensaje' => 'Sesión cerrada correctamente.',
], 200);
