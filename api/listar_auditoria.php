<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Documento.php';
require_once __DIR__ . '/../models/Auditoria.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Método no permitido. Use GET.',
    ], 405);
}

$usuario = Auth::requireAuth();

$documentoId = null;
if (isset($_GET['documento_id']) && $_GET['documento_id'] !== '') {
    $tmp = filter_var($_GET['documento_id'], FILTER_VALIDATE_INT);
    if ($tmp === false || $tmp <= 0) {
        Auth::jsonResponse(['ok' => false, 'error' => 'documento_id inválido.'], 400);
    }
    $documentoId = (int)$tmp;
}

foreach (['fecha', 'fecha_desde', 'fecha_hasta'] as $campo) {
    $val = trim((string)($_GET[$campo] ?? ''));
    if ($val !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
        Auth::jsonResponse(['ok' => false, 'error' => "$campo debe tener formato YYYY-MM-DD."], 400);
    }
}

try {
    $pdo = Conexion::obtenerConexion();

    // Si solicita la línea de tiempo de un documento específico, validar acceso 3D
    if ($documentoId !== null) {
        $docModel = new DocumentoModel($pdo);
        $doc = $docModel->obtenerConMetadatos($documentoId);
        if (!$doc) {
            Auth::jsonResponse(['ok' => false, 'error' => 'Documento no encontrado.'], 404);
        }
        if (!Auth::canAccessDocument($usuario, $doc)) {
            Auth::jsonResponse([
                'ok'    => false,
                'error' => 'Acceso denegado al historial de este documento.',
            ], 403);
        }
    }

    $filtros = [
        'accion'       => trim((string)($_GET['accion'] ?? '')),
        'fecha'        => trim((string)($_GET['fecha'] ?? '')),
        'fecha_desde'  => trim((string)($_GET['fecha_desde'] ?? '')),
        'fecha_hasta'  => trim((string)($_GET['fecha_hasta'] ?? '')),
        'documento_id' => $documentoId,
        'page'         => $_GET['page'] ?? 1,
        'per_page'     => $_GET['per_page'] ?? 25,
    ];

    // Si no es ADMIN y consulta logs generales, acotar a su propia dependencia
    if ($usuario['rol'] !== Auth::ROL_ADMIN && $documentoId === null) {
        $filtros['dependencia_id'] = (int)$usuario['dependencia_id'];
    }

    $audModel = new AuditoriaModel($pdo);
    $resultado = $audModel->listar($filtros);

    Auth::jsonResponse([
        'ok'         => true,
        'logs'       => $resultado['logs'],
        'paginacion' => $resultado['paginacion'],
    ], 200);
} catch (RuntimeException $e) {
    Auth::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 500);
} catch (Throwable $e) {
    error_log('[DocuFlow][listar_auditoria] Error: ' . $e->getMessage());
    Auth::jsonResponse(['ok' => false, 'error' => 'Error interno al consultar la auditoría.'], 500);
}
