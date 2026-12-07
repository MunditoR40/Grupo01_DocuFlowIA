<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/../models/Auditoria.php';

// Gestión de usuarios exclusiva para ADMIN
$admin = Auth::requireRole([Auth::ROL_ADMIN]);

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'DELETE') {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'No se permite el borrado físico de usuarios. Use PUT/PATCH con activo=0 para desactivar.',
    ], 405);
}

try {
    $pdo = Conexion::obtenerConexion();
    $userModel = new UsuarioModel($pdo);
    $audModel = new AuditoriaModel($pdo);

    if ($method === 'GET') {
        $filtros = [
            'q'              => $_GET['q'] ?? null,
            'rol_id'         => $_GET['rol_id'] ?? null,
            'dependencia_id' => $_GET['dependencia_id'] ?? null,
            'activo'         => $_GET['activo'] ?? null,
        ];
        $usuarios = $userModel->listar($filtros);
        $roles = $userModel->listarRoles();

        Auth::jsonResponse([
            'ok'       => true,
            'usuarios' => $usuarios,
            'roles'    => $roles,
        ], 200);
    }

    $raw = file_get_contents('php://input');
    $input = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
    if (!is_array($input)) {
        $input = $_POST;
    }

    if ($method === 'POST') {
        $nombre = trim((string)($input['nombre'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $password = (string)($input['password'] ?? '');
        $rolId = filter_var($input['rol_id'] ?? null, FILTER_VALIDATE_INT);
        $depId = filter_var($input['dependencia_id'] ?? null, FILTER_VALIDATE_INT);

        if ($nombre === '' || $email === '' || $password === '' || $rolId === false || $depId === false) {
            Auth::jsonResponse([
                'ok'    => false,
                'error' => 'Campos obligatorios: nombre, email, password, rol_id y dependencia_id.',
            ], 400);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Auth::jsonResponse(['ok' => false, 'error' => 'Formato de correo electrónico inválido.'], 400);
        }

        if (strlen($password) < 6) {
            Auth::jsonResponse(['ok' => false, 'error' => 'La contraseña debe tener al menos 6 caracteres.'], 400);
        }

        if ($userModel->existeEmail($email)) {
            Auth::jsonResponse(['ok' => false, 'error' => 'Ya existe un usuario registrado con ese correo.'], 409);
        }

        $pdo->beginTransaction();

        $nuevoId = $userModel->crear([
            'nombre'         => mb_substr($nombre, 0, 100),
            'email'          => mb_substr($email, 0, 120),
            'password'       => $password,
            'rol_id'         => (int)$rolId,
            'dependencia_id' => (int)$depId,
            'activo'         => isset($input['activo']) ? (int)$input['activo'] : 1,
        ]);

        $audModel->registrar(
            (int)$admin['id'],
            null,
            'USUARIO_CREADO',
            [
                'descripcion'     => 'Creación de usuario por ADMIN',
                'usuario_creado'  => $nuevoId,
                'email'           => $email,
                'rol_id'          => (int)$rolId,
                'dependencia_id'  => (int)$depId,
            ]
        );

        $pdo->commit();

        Auth::jsonResponse([
            'ok'      => true,
            'mensaje' => 'Usuario creado correctamente.',
            'usuario' => $userModel->obtenerPorId($nuevoId),
        ], 201);
    }

    if (in_array($method, ['PUT', 'PATCH'], true)) {
        $userId = filter_var($input['id'] ?? $_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($userId === false || $userId <= 0) {
            Auth::jsonResponse(['ok' => false, 'error' => 'Debe indicar un id de usuario válido.'], 400);
        }

        $actual = $userModel->obtenerPorId((int)$userId);
        if (!$actual) {
            Auth::jsonResponse(['ok' => false, 'error' => 'Usuario no encontrado.'], 404);
        }

        // Evitar que el administrador activo se desactive a sí mismo
        if ((int)$userId === (int)$admin['id'] && isset($input['activo']) && (int)$input['activo'] === 0) {
            Auth::jsonResponse([
                'ok'    => false,
                'error' => 'No puede desactivar su propia cuenta de administrador.',
            ], 400);
        }

        $datosActualizar = [];
        if (isset($input['nombre']) && trim((string)$input['nombre']) !== '') {
            $datosActualizar['nombre'] = mb_substr(trim((string)$input['nombre']), 0, 100);
        }
        if (isset($input['email']) && trim((string)$input['email']) !== '') {
            $nuevoEmail = strtolower(trim((string)$input['email']));
            if (!filter_var($nuevoEmail, FILTER_VALIDATE_EMAIL)) {
                Auth::jsonResponse(['ok' => false, 'error' => 'Formato de correo inválido.'], 400);
            }
            if ($userModel->existeEmail($nuevoEmail, (int)$userId)) {
                Auth::jsonResponse(['ok' => false, 'error' => 'El correo ya está en uso por otro usuario.'], 409);
            }
            $datosActualizar['email'] = mb_substr($nuevoEmail, 0, 120);
        }
        if (isset($input['rol_id']) && $input['rol_id'] !== '') {
            $rolId = filter_var($input['rol_id'], FILTER_VALIDATE_INT);
            if ($rolId === false || $rolId <= 0) {
                Auth::jsonResponse(['ok' => false, 'error' => 'rol_id inválido.'], 400);
            }
            $datosActualizar['rol_id'] = (int)$rolId;
        }
        if (isset($input['dependencia_id']) && $input['dependencia_id'] !== '') {
            $depId = filter_var($input['dependencia_id'], FILTER_VALIDATE_INT);
            if ($depId === false || $depId <= 0) {
                Auth::jsonResponse(['ok' => false, 'error' => 'dependencia_id inválido.'], 400);
            }
            $datosActualizar['dependencia_id'] = (int)$depId;
        }
        if (array_key_exists('activo', $input)) {
            $datosActualizar['activo'] = (int)$input['activo'] ? 1 : 0;
        }
        if (!empty($input['password'])) {
            if (strlen((string)$input['password']) < 6) {
                Auth::jsonResponse(['ok' => false, 'error' => 'La contraseña debe tener al menos 6 caracteres.'], 400);
            }
            $datosActualizar['password'] = (string)$input['password'];
        }

        if (empty($datosActualizar)) {
            Auth::jsonResponse(['ok' => false, 'error' => 'No se enviaron campos válidos para actualizar.'], 400);
        }

        $pdo->beginTransaction();

        $userModel->actualizar((int)$userId, $datosActualizar);

        $accionAuditoria = (count($datosActualizar) === 1 && array_key_exists('activo', $datosActualizar))
            ? ($datosActualizar['activo'] ? 'USUARIO_ACTIVADO' : 'USUARIO_DESACTIVADO')
            : 'USUARIO_ACTUALIZADO';

        $despues = $userModel->obtenerPorId((int)$userId);

        $audModel->registrar(
            (int)$admin['id'],
            null,
            $accionAuditoria,
            [
                'descripcion' => 'Actualización de usuario por ADMIN',
                'usuario_id'  => (int)$userId,
                'antes'       => [
                    'nombre'         => $actual['nombre'],
                    'email'          => $actual['email'],
                    'rol_id'         => (int)$actual['rol_id'],
                    'dependencia_id' => (int)$actual['dependencia_id'],
                    'activo'         => (int)$actual['activo'],
                ],
                'despues'     => [
                    'nombre'         => $despues['nombre'] ?? null,
                    'email'          => $despues['email'] ?? null,
                    'rol_id'         => isset($despues['rol_id']) ? (int)$despues['rol_id'] : null,
                    'dependencia_id' => isset($despues['dependencia_id']) ? (int)$despues['dependencia_id'] : null,
                    'activo'         => isset($despues['activo']) ? (int)$despues['activo'] : null,
                ],
            ]
        );

        $pdo->commit();

        Auth::jsonResponse([
            'ok'      => true,
            'mensaje' => 'Usuario actualizado correctamente.',
            'usuario' => $despues,
        ], 200);
    }

    Auth::jsonResponse(['ok' => false, 'error' => 'Método no permitido.'], 405);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[DocuFlow][usuarios] Error: ' . $e->getMessage());
    Auth::jsonResponse(['ok' => false, 'error' => 'Error interno en la gestión de usuarios.'], 500);
}
