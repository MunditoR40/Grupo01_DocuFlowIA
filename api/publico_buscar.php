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

$filtros = [
    'q'              => trim((string)($_GET['q'] ?? '')),
    'tipo_id'        => $_GET['tipo_id'] ?? $_GET['tipo_doc_id'] ?? null,
    'categoria_id'   => $_GET['categoria_id'] ?? null,
    'dependencia_id' => $_GET['dependencia_id'] ?? null,
    'page'           => $_GET['page'] ?? 1,
    'per_page'       => $_GET['per_page'] ?? 12,
];

try {
    $pdo = Conexion::obtenerConexion();
    $modelo = new DocumentoModel($pdo);
    $resultado = $modelo->buscarPublicos($filtros);

    Auth::jsonResponse([
        'ok'         => true,
        'documentos' => $resultado['documentos'],
        'paginacion' => $resultado['paginacion'],
    ], 200);
} catch (RuntimeException $e) {
    Auth::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 500);
} catch (Throwable $e) {
    error_log('[DocuFlow][publico_buscar] Error: ' . $e->getMessage());
    Auth::jsonResponse(['ok' => false, 'error' => 'Error interno al buscar documentos públicos.'], 500);
}
