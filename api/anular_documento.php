<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Documento.php';
require_once __DIR__ . '/../models/Auditoria.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT', 'PATCH'], true)) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Método no permitido. Use POST o PUT.',
    ], 405);
}

$usuario = Auth::requireRole([Auth::ROL_ADMIN, Auth::ROL_OPERADOR]);

$raw = file_get_contents('php://input');
$input = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
if (!is_array($input)) {
    $input = $_POST;
}

$documentoId = filter_var($input['documento_id'] ?? $input['id'] ?? null, FILTER_VALIDATE_INT);
if ($documentoId === false || $documentoId <= 0) {
    Auth::jsonResponse(['ok' => false, 'error' => 'Debe indicar un documento_id válido.'], 400);
}

$accion = strtolower(trim((string)($input['accion'] ?? 'anular')));
if (!in_array($accion, ['anular', 'restaurar'], true)) {
    Auth::jsonResponse(['ok' => false, 'error' => 'Acción inválida. Use "anular" o "restaurar".'], 400);
}

// Restaurar es exclusivo para ADMIN
if ($accion === 'restaurar' && $usuario['rol'] !== Auth::ROL_ADMIN) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Acceso denegado. Solo el rol ADMIN puede restaurar documentos anulados.',
    ], 403);
}

$motivo = trim((string)($input['motivo_anulacion'] ?? $input['motivo'] ?? ''));
if ($accion === 'anular' && $motivo === '') {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'El motivo_anulacion es obligatorio para anular un documento.',
    ], 400);
}

try {
    $pdo = Conexion::obtenerConexion();
    $docModel = new DocumentoModel($pdo);
    $audModel = new AuditoriaModel($pdo);

    $doc = $docModel->obtenerConMetadatos((int)$documentoId);
    if (!$doc) {
        Auth::jsonResponse(['ok' => false, 'error' => 'Documento no encontrado.'], 404);
    }

    if ($accion === 'anular') {
        if ($usuario['rol'] === Auth::ROL_OPERADOR && (int)$doc['dependencia_id'] !== (int)$usuario['dependencia_id']) {
            Auth::jsonResponse([
                'ok'    => false,
                'error' => 'Acceso denegado. Un OPERADOR solo puede anular documentos de su propia dependencia.',
            ], 403);
        }

        if ($doc['deleted_at'] !== null || $doc['estado_documental'] === 'anulado') {
            Auth::jsonResponse(['ok' => false, 'error' => 'El documento ya se encuentra anulado.'], 409);
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "UPDATE documentos
             SET estado_documental = 'anulado',
                 deleted_at = NOW(),
                 motivo_anulacion = :motivo
             WHERE id = :id"
        );
        $stmt->execute([
            ':motivo' => mb_substr($motivo, 0, 255),
            ':id'     => (int)$documentoId,
        ]);

        $audModel->registrar(
            (int)$usuario['id'],
            (int)$documentoId,
            'DOCUMENTO_ANULADO',
            [
                'descripcion'      => 'Anulación lógica del documento',
                'codigo_doc'       => $doc['codigo_doc'],
                'motivo_anulacion' => $motivo,
            ]
        );

        $pdo->commit();

        Auth::jsonResponse([
            'ok'               => true,
            'mensaje'          => 'Documento anulado y movido a la papelera correctamente.',
            'documento_id'     => (int)$documentoId,
            'estado_documental' => 'anulado',
            'motivo_anulacion' => $motivo,
        ], 200);
    }

    // accion === 'restaurar' (ADMIN)
    if ($doc['deleted_at'] === null && $doc['estado_documental'] === 'vigente') {
        Auth::jsonResponse(['ok' => false, 'error' => 'El documento ya se encuentra vigente.'], 409);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "UPDATE documentos
         SET estado_documental = 'vigente',
             deleted_at = NULL,
             motivo_anulacion = NULL
         WHERE id = :id"
    );
    $stmt->execute([':id' => (int)$documentoId]);

    $audModel->registrar(
        (int)$usuario['id'],
        (int)$documentoId,
        'DOCUMENTO_RESTAURADO',
        [
            'descripcion'     => 'Restauración de documento desde papelera por ADMIN',
            'codigo_doc'      => $doc['codigo_doc'],
            'motivo_anterior' => $doc['motivo_anulacion'],
        ]
    );

    $pdo->commit();

    Auth::jsonResponse([
        'ok'               => true,
        'mensaje'          => 'Documento restaurado correctamente.',
        'documento_id'     => (int)$documentoId,
        'estado_documental' => 'vigente',
    ], 200);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[DocuFlow][anular_documento] Error: ' . $e->getMessage());
    Auth::jsonResponse(['ok' => false, 'error' => 'Error interno al procesar la operación.'], 500);
}
