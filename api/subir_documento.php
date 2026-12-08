<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/../middleware/Auth.php';

const MAX_UPLOAD_BYTES = 20 * 1024 * 1024; // 20 MB estricto

const ALLOWED_MIMES = [
    'application/pdf' => 'pdf',
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
];

const ALLOWED_CONFIDENCIALIDAD = ['publico', 'interno', 'confidencial'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Método no permitido. Use POST (multipart/form-data).',
    ], 405);
}

// Solo ADMIN y OPERADOR pueden subir documentos (CONSULTOR recibe 403)
$usuario = Auth::requireRole([Auth::ROL_ADMIN, Auth::ROL_OPERADOR]);

$archivo = $_FILES['archivo'] ?? $_FILES['file'] ?? null;
if (!is_array($archivo)) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'No se recibió ningún archivo en el campo "archivo".',
    ], 400);
}

// 1. Validar código de error de carga (UPLOAD_ERR_OK)
$uploadError = (int)($archivo['error'] ?? UPLOAD_ERR_NO_FILE);
if ($uploadError !== UPLOAD_ERR_OK) {
    $mensajesError = [
        UPLOAD_ERR_INI_SIZE   => 'El archivo excede el tamaño máximo permitido por el servidor.',
        UPLOAD_ERR_FORM_SIZE  => 'El archivo excede el tamaño máximo permitido por el formulario.',
        UPLOAD_ERR_PARTIAL    => 'El archivo se cargó solo parcialmente.',
        UPLOAD_ERR_NO_FILE    => 'No se seleccionó ningún archivo para subir.',
        UPLOAD_ERR_NO_TMP_DIR => 'Falta la carpeta temporal en el servidor.',
        UPLOAD_ERR_CANT_WRITE => 'No se pudo escribir el archivo temporal en disco.',
        UPLOAD_ERR_EXTENSION  => 'Una extensión del servidor detuvo la carga del archivo.',
    ];
    $status = in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 413 : 400;
    Auth::jsonResponse([
        'ok'    => false,
        'error' => $mensajesError[$uploadError] ?? 'Error al recibir el archivo.',
    ], $status);
}

$tmpPath = (string)($archivo['tmp_name'] ?? '');
if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Archivo temporal inválido o no proviene de una carga HTTP válida.',
    ], 400);
}

// 2. Validar tamaño real estricto (máximo 20 MB)
$tamanioBytes = filesize($tmpPath);
if ($tamanioBytes === false || $tamanioBytes <= 0) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'El archivo está vacío o no se pudo leer.',
    ], 400);
}
if ($tamanioBytes > MAX_UPLOAD_BYTES) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'El archivo supera el límite máximo permitido de 20 MB.',
    ], 413);
}

// 3. Validar tipo MIME real con finfo_file()
$finfo = finfo_open(FILEINFO_MIME_TYPE);
if ($finfo === false) {
    error_log('[DocuFlow][subir_documento] No se pudo inicializar finfo.');
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Error interno al validar el formato del archivo.',
    ], 500);
}

$mimeReal = (string)finfo_file($finfo, $tmpPath);
finfo_close($finfo);

$nombreOriginal = basename((string)($archivo['name'] ?? 'documento'));
$extOriginal = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));

// En algunas instalaciones de Windows/libmagic un DOCX válido se detecta como application/zip;
// verificamos estructura interna OOXML (word/document.xml) antes de aceptarlo como DOCX.
if ($mimeReal === 'application/zip' && $extOriginal === 'docx' && class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($tmpPath) === true) {
        if ($zip->locateName('word/document.xml') !== false) {
            $mimeReal = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        }
        $zip->close();
    }
}

if (!array_key_exists($mimeReal, ALLOWED_MIMES)) {
    Auth::jsonResponse([
        'ok'             => false,
        'error'          => 'Tipo de archivo no permitido. Solo se aceptan PDF, JPG, PNG y DOCX.',
        'mime_detectado' => $mimeReal,
    ], 415);
}

$extensionSegura = ALLOWED_MIMES[$mimeReal];

// 4. Calcular hash SHA-256 del archivo
$hashSha256 = hash_file('sha256', $tmpPath);
if ($hashSha256 === false) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'No se pudo calcular la huella digital SHA-256 del archivo.',
    ], 500);
}

// 5. Validar campos de formulario y metadatos
$nivelConfidencialidad = strtolower(trim((string)($_POST['nivel_confidencialidad'] ?? 'interno')));
if (!in_array($nivelConfidencialidad, ALLOWED_CONFIDENCIALIDAD, true)) {
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Nivel de confidencialidad inválido. Valores permitidos: publico, interno, confidencial.',
    ], 400);
}

// OPERADOR solo puede registrar en su propia dependencia; ADMIN puede indicar otra
$dependenciaId = $usuario['dependencia_id'];
if ($usuario['rol'] === Auth::ROL_ADMIN && isset($_POST['dependencia_id']) && $_POST['dependencia_id'] !== '') {
    $depPost = filter_var($_POST['dependencia_id'], FILTER_VALIDATE_INT);
    if ($depPost === false || $depPost <= 0) {
        Auth::jsonResponse(['ok' => false, 'error' => 'dependencia_id inválido.'], 400);
    }
    $dependenciaId = (int)$depPost;
}

$tipoDocId = null;
if (isset($_POST['tipo_doc_id']) && $_POST['tipo_doc_id'] !== '') {
    $tmpTipo = filter_var($_POST['tipo_doc_id'], FILTER_VALIDATE_INT);
    if ($tmpTipo === false || $tmpTipo <= 0) {
        Auth::jsonResponse(['ok' => false, 'error' => 'tipo_doc_id inválido.'], 400);
    }
    $tipoDocId = (int)$tmpTipo;
}

$categoriaId = null;
if (isset($_POST['categoria_id']) && $_POST['categoria_id'] !== '') {
    $tmpCat = filter_var($_POST['categoria_id'], FILTER_VALIDATE_INT);
    if ($tmpCat === false || $tmpCat <= 0) {
        Auth::jsonResponse(['ok' => false, 'error' => 'categoria_id inválido.'], 400);
    }
    $categoriaId = (int)$tmpCat;
}

$codigoDoc = trim((string)($_POST['codigo_doc'] ?? ''));
if ($codigoDoc === '') {
    $codigoDoc = 'DOC-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
} elseif (mb_strlen($codigoDoc) > 80) {
    Auth::jsonResponse(['ok' => false, 'error' => 'codigo_doc excede los 80 caracteres.'], 400);
}

$fechaEmision = trim((string)($_POST['fecha_emision'] ?? ''));
if ($fechaEmision !== '') {
    $dt = DateTime::createFromFormat('Y-m-d', $fechaEmision);
    if (!$dt || $dt->format('Y-m-d') !== $fechaEmision) {
        Auth::jsonResponse(['ok' => false, 'error' => 'fecha_emision debe tener formato YYYY-MM-DD.'], 400);
    }
} else {
    $fechaEmision = null;
}

$remitente     = trim((string)($_POST['remitente'] ?? '')) ?: null;
$destinatario  = trim((string)($_POST['destinatario'] ?? '')) ?: null;
$asunto        = trim((string)($_POST['asunto'] ?? '')) ?: null;
$palabrasClave = trim((string)($_POST['palabras_clave'] ?? '')) ?: null;

$rutaDestino = null;

try {
    $pdo = Conexion::obtenerConexion();

    // 6. Verificar duplicado por hash_sha256 antes de mover el archivo
    $stmtDup = $pdo->prepare(
        'SELECT id, codigo_doc, nombre_original, created_at
         FROM documentos
         WHERE hash_sha256 = :hash AND deleted_at IS NULL
         LIMIT 1'
    );
    $stmtDup->execute([':hash' => $hashSha256]);
    $duplicado = $stmtDup->fetch();

    if ($duplicado) {
        Auth::jsonResponse([
            'ok'                  => false,
            'duplicado'           => true,
            'advertencia'         => 'Archivo duplicado: este documento ya existe en el repositorio.',
            'codigo_doc_original' => $duplicado['codigo_doc'],
            'documento_original'  => [
                'id'              => (int)$duplicado['id'],
                'codigo_doc'      => $duplicado['codigo_doc'],
                'nombre_original' => $duplicado['nombre_original'],
                'created_at'      => $duplicado['created_at'],
            ],
        ], 409);
    }

    // 7. Guardar archivo con nombre único dentro de uploads/
    $dirUploads = __DIR__ . '/../uploads';
    if (!is_dir($dirUploads) && !mkdir($dirUploads, 0755, true) && !is_dir($dirUploads)) {
        throw new RuntimeException('No se pudo preparar el directorio de almacenamiento.');
    }

    $nombreUnico = uniqid('doc_', true) . '.' . $extensionSegura;
    $rutaDestino = $dirUploads . DIRECTORY_SEPARATOR . $nombreUnico;

    if (!move_uploaded_file($tmpPath, $rutaDestino)) {
        throw new RuntimeException('No se pudo almacenar el archivo en el servidor.');
    }

    // 8. Ejecutar INSERTs atómicos en documentos, metadatos_documento y auditoria_acciones
    $pdo->beginTransaction();

    $stmtDoc = $pdo->prepare(
        'INSERT INTO documentos (
            usuario_id, dependencia_id, tipo_doc_id, categoria_id, codigo_doc,
            nombre_original, ruta_almacenada, formato_mime, tamanio_bytes,
            hash_sha256, nivel_confidencialidad
        ) VALUES (
            :usuario_id, :dependencia_id, :tipo_doc_id, :categoria_id, :codigo_doc,
            :nombre_original, :ruta_almacenada, :formato_mime, :tamanio_bytes,
            :hash_sha256, :nivel_confidencialidad
        )'
    );

    $stmtDoc->execute([
        ':usuario_id'             => $usuario['id'],
        ':dependencia_id'         => $dependenciaId,
        ':tipo_doc_id'            => $tipoDocId,
        ':categoria_id'           => $categoriaId,
        ':codigo_doc'             => $codigoDoc,
        ':nombre_original'        => mb_substr($nombreOriginal, 0, 255),
        ':ruta_almacenada'        => $nombreUnico,
        ':formato_mime'           => $mimeReal,
        ':tamanio_bytes'          => $tamanioBytes,
        ':hash_sha256'            => $hashSha256,
        ':nivel_confidencialidad' => $nivelConfidencialidad,
    ]);

    $documentoId = (int)$pdo->lastInsertId();

    $stmtMeta = $pdo->prepare(
        'INSERT INTO metadatos_documento (
            documento_id, fecha_emision, remitente, destinatario, asunto, palabras_clave
        ) VALUES (
            :documento_id, :fecha_emision, :remitente, :destinatario, :asunto, :palabras_clave
        )'
    );

    $stmtMeta->execute([
        ':documento_id'   => $documentoId,
        ':fecha_emision'  => $fechaEmision,
        ':remitente'      => $remitente !== null ? mb_substr($remitente, 0, 150) : null,
        ':destinatario'   => $destinatario !== null ? mb_substr($destinatario, 0, 150) : null,
        ':asunto'         => $asunto,
        ':palabras_clave' => $palabrasClave,
    ]);

    Auth::registrarAuditoria(
        $pdo,
        $usuario['id'],
        $documentoId,
        'DOCUMENTO_SUBIDO',
        [
            'descripcion'            => 'Documento registrado y almacenado de forma segura',
            'codigo_doc'             => $codigoDoc,
            'nombre_original'        => $nombreOriginal,
            'formato_mime'           => $mimeReal,
            'tamanio_bytes'          => $tamanioBytes,
            'nivel_confidencialidad' => $nivelConfidencialidad,
            'dependencia_id'         => $dependenciaId,
        ]
    );

    $pdo->commit();

    Auth::jsonResponse([
        'ok'        => true,
        'mensaje'   => 'Documento subido y registrado correctamente.',
        'documento' => [
            'id'                     => $documentoId,
            'codigo_doc'             => $codigoDoc,
            'nombre_original'        => $nombreOriginal,
            'ruta_almacenada'        => $nombreUnico,
            'formato_mime'           => $mimeReal,
            'tamanio_bytes'          => $tamanioBytes,
            'hash_sha256'            => $hashSha256,
            'nivel_confidencialidad' => $nivelConfidencialidad,
            'dependencia_id'         => $dependenciaId,
        ],
    ], 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($rutaDestino !== null && is_file($rutaDestino)) {
        @unlink($rutaDestino);
    }

    error_log('[DocuFlow][subir_documento] Error en transacción: ' . $e->getMessage());
    Auth::jsonResponse([
        'ok'    => false,
        'error' => 'Error interno al guardar el documento. La transacción fue revertida.',
    ], 500);
}
