<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Auditoria.php';

$method = $_SERVER['REQUEST_METHOD'];

const CATALOGO_TABLAS = [
    'dependencias'    => ['tabla' => 'dependencias',    'tiene_desc' => true,  'max_nombre' => 120],
    'tipos'           => ['tabla' => 'tipos_documento', 'tiene_desc' => false, 'max_nombre' => 60],
    'tipos_documento' => ['tabla' => 'tipos_documento', 'tiene_desc' => false, 'max_nombre' => 60],
    'categorias'      => ['tabla' => 'categorias',      'tiene_desc' => false, 'max_nombre' => 100],
];

try {
    $pdo = Conexion::obtenerConexion();

    if ($method === 'GET') {
        $esPublico = isset($_GET['publico']) && in_array((string)$_GET['publico'], ['1', 'true'], true);
        $usuario = $esPublico ? null : Auth::requireAuth();
        $incluirInactivos = !$esPublico
            && $usuario !== null
            && $usuario['rol'] === Auth::ROL_ADMIN
            && isset($_GET['todos']) && in_array((string)$_GET['todos'], ['1', 'true'], true);

        $filtroActivo = $incluirInactivos ? '' : 'WHERE activo = 1';

        $dependencias = $pdo->query("SELECT id, nombre, descripcion, activo FROM dependencias $filtroActivo ORDER BY nombre ASC")->fetchAll();
        $tipos = $pdo->query("SELECT id, nombre, activo FROM tipos_documento $filtroActivo ORDER BY nombre ASC")->fetchAll();
        $categorias = $pdo->query("SELECT id, nombre, activo FROM categorias $filtroActivo ORDER BY nombre ASC")->fetchAll();

        $respuesta = [
            'ok'              => true,
            'dependencias'    => $dependencias,
            'tipos'           => $tipos,
            'tipos_documento' => $tipos,
            'categorias'      => $categorias,
        ];

        if ($usuario !== null && $usuario['rol'] === Auth::ROL_ADMIN) {
            $respuesta['roles'] = $pdo->query('SELECT id, codigo, nombre, descripcion FROM roles ORDER BY id ASC')->fetchAll();
        }

        Auth::jsonResponse($respuesta, 200);
    }

    // Escritura (POST/PUT/PATCH) exclusiva para ADMIN
    $admin = Auth::requireRole([Auth::ROL_ADMIN]);
    $audModel = new AuditoriaModel($pdo);

    $raw = file_get_contents('php://input');
    $input = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
    if (!is_array($input)) {
        $input = $_POST;
    }

    $catalogoKey = strtolower(trim((string)($input['catalogo'] ?? $input['tipo'] ?? '')));
    if (!array_key_exists($catalogoKey, CATALOGO_TABLAS)) {
        Auth::jsonResponse([
            'ok'    => false,
            'error' => 'Catálogo inválido. Valores permitidos: dependencias, tipos, categorias.',
        ], 400);
    }

    $meta = CATALOGO_TABLAS[$catalogoKey];
    $tabla = $meta['tabla'];

    if ($method === 'POST') {
        $nombre = trim((string)($input['nombre'] ?? ''));
        if ($nombre === '') {
            Auth::jsonResponse(['ok' => false, 'error' => 'El campo nombre es obligatorio.'], 400);
        }
        $nombre = mb_substr($nombre, 0, $meta['max_nombre']);

        // Verificar duplicado por nombre
        $stmtDup = $pdo->prepare("SELECT id FROM $tabla WHERE nombre = :nombre LIMIT 1");
        $stmtDup->execute([':nombre' => $nombre]);
        if ($stmtDup->fetch()) {
            Auth::jsonResponse(['ok' => false, 'error' => 'Ya existe un registro con ese nombre en el catálogo.'], 409);
        }

        $pdo->beginTransaction();

        if ($meta['tiene_desc']) {
            $descripcion = trim((string)($input['descripcion'] ?? '')) ?: null;
            $stmtIns = $pdo->prepare("INSERT INTO $tabla (nombre, descripcion, activo) VALUES (:nombre, :descripcion, 1)");
            $stmtIns->execute([
                ':nombre'      => $nombre,
                ':descripcion' => $descripcion !== null ? mb_substr($descripcion, 0, 255) : null,
            ]);
        } else {
            $stmtIns = $pdo->prepare("INSERT INTO $tabla (nombre, activo) VALUES (:nombre, 1)");
            $stmtIns->execute([':nombre' => $nombre]);
        }

        $nuevoId = (int)$pdo->lastInsertId();

        $audModel->registrar(
            (int)$admin['id'],
            null,
            'CATALOGO_CREADO',
            [
                'descripcion' => "Alta en catálogo $tabla",
                'tabla'       => $tabla,
                'registro_id' => $nuevoId,
                'nombre'      => $nombre,
            ]
        );

        $pdo->commit();

        $stmtGet = $pdo->prepare("SELECT * FROM $tabla WHERE id = :id LIMIT 1");
        $stmtGet->execute([':id' => $nuevoId]);

        Auth::jsonResponse([
            'ok'       => true,
            'mensaje'  => 'Registro agregado al catálogo correctamente.',
            'registro' => $stmtGet->fetch(),
        ], 201);
    }

    if (in_array($method, ['PUT', 'PATCH'], true)) {
        $id = filter_var($input['id'] ?? $_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            Auth::jsonResponse(['ok' => false, 'error' => 'Debe indicar un id válido.'], 400);
        }

        $stmtCurr = $pdo->prepare("SELECT * FROM $tabla WHERE id = :id LIMIT 1");
        $stmtCurr->execute([':id' => (int)$id]);
        $actual = $stmtCurr->fetch();
        if (!$actual) {
            Auth::jsonResponse(['ok' => false, 'error' => 'Registro de catálogo no encontrado.'], 404);
        }

        $campos = [];
        $params = [':id' => (int)$id];

        if (isset($input['nombre']) && trim((string)$input['nombre']) !== '') {
            $nuevoNombre = mb_substr(trim((string)$input['nombre']), 0, $meta['max_nombre']);
            $stmtDup = $pdo->prepare("SELECT id FROM $tabla WHERE nombre = :nombre AND id <> :id LIMIT 1");
            $stmtDup->execute([':nombre' => $nuevoNombre, ':id' => (int)$id]);
            if ($stmtDup->fetch()) {
                Auth::jsonResponse(['ok' => false, 'error' => 'Ya existe otro registro con ese nombre.'], 409);
            }
            $campos[] = 'nombre = :nombre';
            $params[':nombre'] = $nuevoNombre;
        }

        if ($meta['tiene_desc'] && array_key_exists('descripcion', $input)) {
            $desc = trim((string)$input['descripcion']);
            $campos[] = 'descripcion = :descripcion';
            $params[':descripcion'] = $desc !== '' ? mb_substr($desc, 0, 255) : null;
        }

        if (array_key_exists('activo', $input)) {
            $campos[] = 'activo = :activo';
            $params[':activo'] = (int)$input['activo'] ? 1 : 0;
        }

        if (empty($campos)) {
            Auth::jsonResponse(['ok' => false, 'error' => 'No se enviaron campos válidos para actualizar.'], 400);
        }

        $pdo->beginTransaction();

        $stmtUpd = $pdo->prepare("UPDATE $tabla SET " . implode(', ', $campos) . ' WHERE id = :id');
        $stmtUpd->execute($params);

        $audModel->registrar(
            (int)$admin['id'],
            null,
            'CATALOGO_ACTUALIZADO',
            [
                'descripcion' => "Actualización en catálogo $tabla",
                'tabla'       => $tabla,
                'registro_id' => (int)$id,
                'antes'       => $actual,
            ]
        );

        $pdo->commit();

        $stmtGet = $pdo->prepare("SELECT * FROM $tabla WHERE id = :id LIMIT 1");
        $stmtGet->execute([':id' => (int)$id]);

        Auth::jsonResponse([
            'ok'       => true,
            'mensaje'  => 'Catálogo actualizado correctamente.',
            'registro' => $stmtGet->fetch(),
        ], 200);
    }

    Auth::jsonResponse(['ok' => false, 'error' => 'Método no permitido.'], 405);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[DocuFlow][catalogos] Error: ' . $e->getMessage());
    Auth::jsonResponse(['ok' => false, 'error' => 'Error interno en la gestión de catálogos.'], 500);
}
