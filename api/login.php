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

// Soporta cuerpo JSON o formulario multipart/x-www-form-urlencoded
$rawBody = file_get_contents('php://input');
$data = [];
if (is_string($rawBody) && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $data = $decoded;
    }
}
if (empty($data)) {
    $data = $_POST;
}

$email = trim((string)($data['email'] ?? $data['correo'] ?? ''));
$password = (string)($data['password'] ?? $data['contrasena'] ?? '');

if ($email === '' || $password === '') {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Debe proporcionar correo electrónico y contraseña.',
    ], 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'El formato del correo electrónico no es válido.',
    ], 400);
}

try {
    $pdo = Conexion::obtenerConexion();

    $stmt = $pdo->prepare(
        'SELECT u.id, u.rol_id, u.dependencia_id, u.nombre, u.email, u.password, u.activo,
                r.codigo AS rol_codigo, r.nombre AS rol_nombre,
                d.nombre AS dependencia_nombre
         FROM usuarios u
         INNER JOIN roles r ON r.id = u.rol_id
         INNER JOIN dependencias d ON d.id = u.dependencia_id
         WHERE u.email = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $usuario = $stmt->fetch();

    if (!$usuario || !password_verify($password, (string)$usuario['password'])) {
        Auth::registrarAuditoria(
            $pdo,
            $usuario ? (int)$usuario['id'] : null,
            null,
            'LOGIN_FALLIDO',
            [
                'descripcion' => 'Intento fallido de inicio de sesión',
                'email'       => $email,
            ]
        );

        Auth::jsonResponse([
            'ok'    => false,
            'error' => 'Credenciales inválidas.',
        ], 401);
    }

    if ((int)$usuario['activo'] !== 1) {
        Auth::registrarAuditoria(
            $pdo,
            (int)$usuario['id'],
            null,
            'LOGIN_BLOQUEADO',
            [
                'descripcion' => 'Intento de acceso con cuenta inactiva',
                'email'       => $email,
            ]
        );

        Auth::jsonResponse([
            'ok'    => false,
            'error' => 'La cuenta de usuario se encuentra desactivada.',
        ], 403);
    }

    Auth::crearSesionUsuario($usuario);

    Auth::registrarAuditoria(
        $pdo,
        (int)$usuario['id'],
        null,
        'LOGIN_EXITOSO',
        [
            'descripcion' => 'Inicio de sesión exitoso',
            'rol'         => $usuario['rol_codigo'],
            'dependencia' => $usuario['dependencia_nombre'],
        ]
    );

    Auth::jsonResponse([
        'ok'      => true,
        'mensaje' => 'Inicio de sesión exitoso.',
        'usuario' => [
            'id'             => (int)$usuario['id'],
            'nombre'         => (string)$usuario['nombre'],
            'email'          => (string)$usuario['email'],
            'rol'            => strtoupper((string)$usuario['rol_codigo']),
            'rol_nombre'     => (string)$usuario['rol_nombre'],
            'dependencia_id' => (int)$usuario['dependencia_id'],
            'dependencia'    => (string)$usuario['dependencia_nombre'],
        ],
    ], 200);
} catch (RuntimeException $e) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => $e->getMessage(),
    ], 500);
} catch (Throwable $e) {
    error_log('[DocuFlow][login] Error inesperado: ' . $e->getMessage());
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Error interno al procesar el inicio de sesión.',
    ], 500);
}
