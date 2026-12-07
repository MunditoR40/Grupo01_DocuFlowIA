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

try {
    $pdo = Conexion::obtenerConexion();
    $modelo = new DocumentoModel($pdo);
    $resumen = $modelo->obtenerResumen($usuario);

    Auth::jsonResponse([
        'ok'      => true,
        'resumen' => $resumen,
    ], 200);
} catch (RuntimeException $e) {
    Auth::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 500);
} catch (Throwable $e) {
    error_log('[DocuFlow][resumen] Error: ' . $e->getMessage());
    Auth::jsonResponse(['ok' => false, 'error' => 'Error interno al obtener el resumen.'], 500);
}
