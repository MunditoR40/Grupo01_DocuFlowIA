<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/../middleware/Auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Método no permitido. Use GET.',
    ], 405);
}

// 1. Validar sesión activa (401 si no existe o expiró)
$usuario = Auth::requireAuth();

$documentoId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($documentoId === false || $documentoId <= 0) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Parámetro "id" inválido o faltante.',
    ], 400);
}

$modoParam = strtolower(trim((string)($_GET['modo'] ?? $_GET['disposition'] ?? 'inline')));
$esDescarga = $modoParam === 'attachment'
    || $modoParam === 'download'
    || (isset($_GET['download']) && $_GET['download'] === '1');
$disposition = $esDescarga ? 'attachment' : 'inline';

try {
    $pdo = Conexion::obtenerConexion();

    $stmt = $pdo->prepare(
        'SELECT id, usuario_id, dependencia_id, codigo_doc, nombre_original,
                ruta_almacenada, formato_mime, tamanio_bytes, nivel_confidencialidad
         FROM documentos
         WHERE id = :id AND deleted_at IS NULL
         LIMIT 1'
    );
    $stmt->execute([':id' => $documentoId]);
    $documento = $stmt->fetch();

    if (!$documento) {
        Auth::jsonResponse([
            'ok'    => false,
            'error' => 'Documento no encontrado.',
        ], 404);
    }

    // 2. Validar autorización 3D (Rol × Confidencialidad × Dependencia)
    if (!Auth::canAccessDocument($usuario, $documento)) {
        Auth::registrarAuditoria(
            $pdo,
            $usuario['id'],
            (int)$documento['id'],
            'ACCESO_DENEGADO_DOCUMENTO',
            [
                'descripcion'            => 'Intento bloqueado de acceso a documento restringido',
                'codigo_doc'             => $documento['codigo_doc'],
                'nivel_confidencialidad' => $documento['nivel_confidencialidad'],
                'doc_dependencia_id'     => (int)$documento['dependencia_id'],
                'user_dependencia_id'    => $usuario['dependencia_id'],
                'rol'                    => $usuario['rol'],
            ]
        );

        Auth::jsonResponse([
            'ok'    => false,
            'error' => 'Acceso denegado. No tiene autorización para ver o descargar este documento.',
        ], 403);
    }

    // 3. Resolver ruta física dentro de uploads/ previniendo path traversal
    $baseUploads = realpath(__DIR__ . '/../uploads');
    if ($baseUploads === false) {
        Auth::jsonResponse([
            'ok'    => false,
            'error' => 'Directorio de almacenamiento no disponible.',
        ], 500);
    }

    $rutaRelativa = ltrim(str_replace(['\\', '//'], '/', (string)$documento['ruta_almacenada']), '/');
    if (str_starts_with($rutaRelativa, 'uploads/')) {
        $rutaRelativa = substr($rutaRelativa, strlen('uploads/'));
    }

    $rutaFisica = realpath($baseUploads . DIRECTORY_SEPARATOR . $rutaRelativa);
    $prefijoBase = rtrim($baseUploads, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

    if ($rutaFisica === false || !str_starts_with($rutaFisica, $prefijoBase) || !is_file($rutaFisica)) {
        Auth::jsonResponse([
            'ok'    => false,
            'error' => 'El archivo físico solicitado no se encuentra en el servidor.',
        ], 404);
    }

    // 4. Registrar auditoría de visualización o descarga
    Auth::registrarAuditoria(
        $pdo,
        $usuario['id'],
        (int)$documento['id'],
        $esDescarga ? 'DOCUMENTO_DESCARGADO' : 'DOCUMENTO_VISUALIZADO',
        [
            'descripcion' => $esDescarga ? 'Descarga de documento' : 'Visualización de documento',
            'codigo_doc'  => $documento['codigo_doc'],
            'modo'        => $disposition,
        ]
    );

    // 5. Enviar encabezados y flujo binario del archivo
    $mime = preg_replace('/[\r\n]/', '', (string)$documento['formato_mime']) ?: 'application/octet-stream';
    $nombreSeguro = preg_replace('/["\r\n\\\\\/]/', '_', basename((string)$documento['nombre_original'])) ?: 'documento';
    $peso = filesize($rutaFisica);

    if (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code(200);
    header('Content-Type: ' . $mime);
    header(sprintf('Content-Disposition: %s; filename="%s"', $disposition, $nombreSeguro));
    if ($peso !== false) {
        header('Content-Length: ' . $peso);
    }
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');

    readfile($rutaFisica);
    exit;
} catch (RuntimeException $e) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => $e->getMessage(),
    ], 500);
} catch (Throwable $e) {
    error_log('[DocuFlow][ver_archivo] Error inesperado: ' . $e->getMessage());
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Error interno al recuperar el archivo.',
    ], 500);
}
