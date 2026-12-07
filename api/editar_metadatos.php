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

// Solo ADMIN y OPERADOR pueden editar metadatos (CONSULTOR recibe 403)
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

if (isset($input['fecha_emision']) && $input['fecha_emision'] !== '' && $input['fecha_emision'] !== null) {
    $dt = DateTime::createFromFormat('Y-m-d', (string)$input['fecha_emision']);
    if (!$dt || $dt->format('Y-m-d') !== (string)$input['fecha_emision']) {
        Auth::jsonResponse(['ok' => false, 'error' => 'fecha_emision debe tener formato YYYY-MM-DD.'], 400);
    }
}

if (isset($input['nivel_confidencialidad']) && !in_array((string)$input['nivel_confidencialidad'], ['publico', 'interno', 'confidencial'], true)) {
    Auth::jsonResponse(['ok' => false, 'error' => 'nivel_confidencialidad inválido.'], 400);
}

try {
    $pdo = Conexion::obtenerConexion();
    $docModel = new DocumentoModel($pdo);
    $audModel = new AuditoriaModel($pdo);

    $actual = $docModel->obtenerConMetadatos((int)$documentoId);
    if (!$actual || $actual['deleted_at'] !== null) {
        Auth::jsonResponse(['ok' => false, 'error' => 'Documento no encontrado o anulado.'], 404);
    }

    // OPERADOR solo puede editar documentos de su propia dependencia
    if ($usuario['rol'] === Auth::ROL_OPERADOR && (int)$actual['dependencia_id'] !== (int)$usuario['dependencia_id']) {
        Auth::jsonResponse([
            'ok'    => false,
            'error' => 'Acceso denegado. Un OPERADOR solo puede editar documentos de su propia dependencia.',
        ], 403);
    }

    $antes = [
        'codigo_doc'             => $actual['codigo_doc'],
        'tipo_doc_id'            => $actual['tipo_doc_id'] !== null ? (int)$actual['tipo_doc_id'] : null,
        'categoria_id'           => $actual['categoria_id'] !== null ? (int)$actual['categoria_id'] : null,
        'nivel_confidencialidad' => $actual['nivel_confidencialidad'],
        'fecha_emision'          => $actual['fecha_emision'],
        'remitente'              => $actual['remitente'],
        'destinatario'           => $actual['destinatario'],
        'asunto'                 => $actual['asunto'],
        'palabras_clave'         => $actual['palabras_clave'],
    ];

    $despues = [
        'codigo_doc'             => array_key_exists('codigo_doc', $input) ? (trim((string)$input['codigo_doc']) ?: null) : $antes['codigo_doc'],
        'tipo_doc_id'            => array_key_exists('tipo_doc_id', $input) ? ($input['tipo_doc_id'] !== '' && $input['tipo_doc_id'] !== null ? (int)$input['tipo_doc_id'] : null) : $antes['tipo_doc_id'],
        'categoria_id'           => array_key_exists('categoria_id', $input) ? ($input['categoria_id'] !== '' && $input['categoria_id'] !== null ? (int)$input['categoria_id'] : null) : $antes['categoria_id'],
        'nivel_confidencialidad' => array_key_exists('nivel_confidencialidad', $input) ? (string)$input['nivel_confidencialidad'] : $antes['nivel_confidencialidad'],
        'fecha_emision'          => array_key_exists('fecha_emision', $input) ? (trim((string)$input['fecha_emision']) ?: null) : $antes['fecha_emision'],
        'remitente'              => array_key_exists('remitente', $input) ? (trim((string)$input['remitente']) ?: null) : $antes['remitente'],
        'destinatario'           => array_key_exists('destinatario', $input) ? (trim((string)$input['destinatario']) ?: null) : $antes['destinatario'],
        'asunto'                 => array_key_exists('asunto', $input) ? (trim((string)$input['asunto']) ?: null) : $antes['asunto'],
        'palabras_clave'         => array_key_exists('palabras_clave', $input) ? (trim((string)$input['palabras_clave']) ?: null) : $antes['palabras_clave'],
    ];

    $pdo->beginTransaction();

    // Actualizar campos editables en documentos
    $stmtDoc = $pdo->prepare(
        'UPDATE documentos
         SET codigo_doc = :codigo_doc,
             tipo_doc_id = :tipo_doc_id,
             categoria_id = :categoria_id,
             nivel_confidencialidad = :nivel
         WHERE id = :id'
    );
    $stmtDoc->execute([
        ':codigo_doc'   => $despues['codigo_doc'] !== null ? mb_substr((string)$despues['codigo_doc'], 0, 80) : null,
        ':tipo_doc_id'  => $despues['tipo_doc_id'],
        ':categoria_id' => $despues['categoria_id'],
        ':nivel'        => $despues['nivel_confidencialidad'],
        ':id'           => (int)$documentoId,
    ]);

    // Actualizar o crear fila en metadatos_documento
    if ($actual['metadato_id'] !== null) {
        $stmtMeta = $pdo->prepare(
            'UPDATE metadatos_documento
             SET fecha_emision = :fecha_emision,
                 remitente = :remitente,
                 destinatario = :destinatario,
                 asunto = :asunto,
                 palabras_clave = :palabras_clave,
                 validado_humano = 1,
                 validado_por = :validado_por,
                 validado_en = NOW()
             WHERE documento_id = :documento_id'
        );
    } else {
        $stmtMeta = $pdo->prepare(
            'INSERT INTO metadatos_documento (
                documento_id, fecha_emision, remitente, destinatario, asunto,
                palabras_clave, validado_humano, validado_por, validado_en
             ) VALUES (
                :documento_id, :fecha_emision, :remitente, :destinatario, :asunto,
                :palabras_clave, 1, :validado_por, NOW()
             )'
        );
    }

    $stmtMeta->execute([
        ':documento_id'   => (int)$documentoId,
        ':fecha_emision'  => $despues['fecha_emision'],
        ':remitente'      => $despues['remitente'] !== null ? mb_substr((string)$despues['remitente'], 0, 150) : null,
        ':destinatario'   => $despues['destinatario'] !== null ? mb_substr((string)$despues['destinatario'], 0, 150) : null,
        ':asunto'         => $despues['asunto'],
        ':palabras_clave' => $despues['palabras_clave'],
        ':validado_por'   => (int)$usuario['id'],
    ]);

    // Registrar antes/después en auditoria_acciones.detalles_json
    $audModel->registrar(
        (int)$usuario['id'],
        (int)$documentoId,
        'METADATOS_EDITADOS',
        [
            'descripcion' => 'Actualización de metadatos del documento',
            'antes'       => $antes,
            'despues'     => $despues,
        ]
    );

    $pdo->commit();

    $actualizado = $docModel->obtenerConMetadatos((int)$documentoId);

    Auth::jsonResponse([
        'ok'        => true,
        'mensaje'   => 'Metadatos actualizados correctamente.',
        'documento' => $actualizado,
        'cambios'   => [
            'antes'   => $antes,
            'despues' => $despues,
        ],
    ], 200);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[DocuFlow][editar_metadatos] Error: ' . $e->getMessage());
    Auth::jsonResponse(['ok' => false, 'error' => 'Error interno al actualizar metadatos.'], 500);
}
