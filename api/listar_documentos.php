<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Documento.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Método no permitido. Use GET.',
    ], 405);
}

$usuario = Auth::requireAuth();

$verPapelera = isset($_GET['ver_papelera']) && in_array((string)$_GET['ver_papelera'], ['1', 'true', 'si'], true);
if ($verPapelera && $usuario['rol'] !== Auth::ROL_ADMIN) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Acceso denegado. Solo el rol ADMIN puede consultar la papelera.',
    ], 403);
}

$fechaDesde = trim((string)($_GET['fecha_desde'] ?? ''));
$fechaHasta = trim((string)($_GET['fecha_hasta'] ?? ''));
foreach (['fecha_desde' => $fechaDesde, 'fecha_hasta' => $fechaHasta] as $campo => $valor) {
    if ($valor !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
        Auth::jsonResponse(['ok' => false, 'error' => "$campo debe tener formato YYYY-MM-DD."], 400);
    }
}

$filtros = [
    'q'                      => trim((string)($_GET['q'] ?? '')),
    'tipo_id'                => $_GET['tipo_id'] ?? $_GET['tipo_doc_id'] ?? null,
    'categoria_id'           => $_GET['categoria_id'] ?? null,
    'dependencia_id'         => $_GET['dependencia_id'] ?? null,
    'nivel_confidencialidad' => trim((string)($_GET['nivel_confidencialidad'] ?? '')),
    'fecha_desde'            => $fechaDesde,
    'fecha_hasta'            => $fechaHasta,
    'ver_papelera'           => $verPapelera,
    'page'                   => $_GET['page'] ?? 1,
    'per_page'               => $_GET['per_page'] ?? 15,
];

try {
    $pdo = Conexion::obtenerConexion();
    $modelo = new DocumentoModel($pdo);
    $resultado = $modelo->listarConPermisos($usuario, $filtros);

    Auth::jsonResponse([
        'ok'         => true,
        'documentos' => $resultado['documentos'],
        'paginacion' => $resultado['paginacion'],
    ], 200);
} catch (RuntimeException $e) {
    Auth::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 500);
} catch (Throwable $e) {
    error_log('[DocuFlow][listar_documentos] Error: ' . $e->getMessage());
    Auth::jsonResponse(['ok' => false, 'error' => 'Error interno al listar documentos.'], 500);
}
