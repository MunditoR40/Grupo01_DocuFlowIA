<?php
/**
 * API de Gestión Documental, Registro Real y Descarga/Visor Seguro - DocuFlow AI
 * Alineada al esquema definitivo de 11 tablas (database/docuflow_db.sql) y 3 roles (ADMIN, OPERADOR, CONSULTOR).
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../DocuFlowDB.php';
require_once __DIR__ . '/../auth_helper.php';

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $pdo = Database::conectar();
    Auth::iniciarSesion();

    // ─────────────────────────────────────────────────────────
    // 0. GET: Catálogos activos (Tipos, Categorías y Dependencias)
    // ─────────────────────────────────────────────────────────
    if ($method === 'GET' && $action === 'catalogo') {
        $tipos        = $pdo->query("SELECT id, nombre FROM tipos_documento WHERE activo = 1 ORDER BY nombre ASC")->fetchAll();
        $categorias   = $pdo->query("SELECT id, nombre FROM categorias WHERE activo = 1 ORDER BY nombre ASC")->fetchAll();
        $dependencias = $pdo->query("SELECT id, nombre FROM dependencias WHERE activo = 1 ORDER BY nombre ASC")->fetchAll();

        http_response_code(200);
        echo json_encode([
            'ok'     => true,
            'status' => 200,
            'data'   => [
                'tipos'        => $tipos,
                'categorias'   => $categorias,
                'dependencias' => $dependencias
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ─────────────────────────────────────────────────────────
    // 1. GET: Visor inline o Descarga segura con control 3D
    // ─────────────────────────────────────────────────────────
    if ($method === 'GET' && ($action === 'download' || $action === 'view')) {
        $usuario = Auth::requerirPermiso('DOCUMENTOS_DESCARGAR');
        $docId = (int)($_GET['id'] ?? 0);
        $disposition = ($action === 'view' || ($_GET['mode'] ?? '') === 'inline') ? 'inline' : 'attachment';

        if ($docId <= 0) {
            http_response_code(400);
            echo json_encode([
                'ok'      => false,
                'status'  => 400,
                'message' => 'Identificador de documento no válido.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT d.*, dep.nombre AS dependencia_nombre
            FROM documentos d
            JOIN dependencias dep ON dep.id = d.dependencia_id
            WHERE d.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $docId]);
        $doc = $stmt->fetch();

        if (!$doc) {
            http_response_code(404);
            echo json_encode([
                'ok'      => false,
                'status'  => 404,
                'message' => 'Documento no encontrado en el sistema.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (!DocumentoPermisos::puedeDescargar($usuario, $doc)) {
            http_response_code(403);
            echo json_encode([
                'ok'      => false,
                'status'  => 403,
                'message' => 'Acceso denegado. No tiene autorización para acceder a este documento según las políticas de rol, dependencia y confidencialidad.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Resolución segura de ruta física y prevención de Path Traversal
        $uploadBaseDir = realpath(__DIR__ . '/../../uploads');
        if ($uploadBaseDir === false) {
            $uploadBaseDir = __DIR__ . '/../../uploads';
        }

        $nombreArchivoInterno = basename($doc['ruta_almacenada']);
        $rutaFisica = realpath($uploadBaseDir . DIRECTORY_SEPARATOR . $nombreArchivoInterno);

        if ($rutaFisica === false || !str_starts_with($rutaFisica, $uploadBaseDir) || !is_file($rutaFisica)) {
            http_response_code(404);
            echo json_encode([
                'ok'      => false,
                'status'  => 404,
                'message' => 'El archivo físico no se encuentra en el almacenamiento seguro del servidor.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        DocuFlowDB::registrarAuditoria(
            (int)$usuario['id'],
            (int)$doc['id'],
            $disposition === 'inline' ? 'DOCUMENTO_VISUALIZADO' : 'DOCUMENTO_DESCARGADO',
            [
                'codigo_doc'      => $doc['codigo_doc'],
                'nombre_original' => $doc['nombre_original'],
                'tamanio_bytes'   => filesize($rutaFisica)
            ]
        );

        $filenameOrig = basename($doc['nombre_original']);
        $safeAscii = preg_replace('/[^A-Za-z0-9_.-]/', '_', $filenameOrig);

        header('Content-Description: File Transfer');
        header('Content-Type: ' . ($doc['formato_mime'] ?: 'application/octet-stream'));
        header("Content-Disposition: {$disposition}; filename=\"{$safeAscii}\"; filename*=UTF-8''" . rawurlencode($filenameOrig));
        header('Expires: 0');
        header('Cache-Control: private, must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Content-Length: ' . filesize($rutaFisica));
        readfile($rutaFisica);
        exit;
    }

    // ─────────────────────────────────────────────────────────
    // 2. GET: Listado de documentos para el Repositorio (con filtros y control 3D)
    // ─────────────────────────────────────────────────────────
    if ($method === 'GET') {
        $usuario = Auth::requerirPermiso('DOCUMENTOS_BUSCAR');

        $busqueda      = trim($_GET['q'] ?? '');
        $tipoId        = isset($_GET['tipo_id']) && $_GET['tipo_id'] !== '' ? (int)$_GET['tipo_id'] : 0;
        $categoriaId   = isset($_GET['categoria_id']) && $_GET['categoria_id'] !== '' ? (int)$_GET['categoria_id'] : 0;
        $dependenciaId = isset($_GET['dependencia_id']) && $_GET['dependencia_id'] !== '' ? (int)$_GET['dependencia_id'] : 0;
        $fechaDesde    = trim($_GET['fecha_desde'] ?? '');
        $fechaHasta    = trim($_GET['fecha_hasta'] ?? '');
        $verPapelera   = (($_GET['ver_papelera'] ?? '') === '1') && (strtoupper($usuario['rol_codigo']) === 'ADMIN');

        $sql = "
            SELECT 
                d.id,
                d.codigo_doc,
                d.nombre_original,
                d.formato_mime,
                d.tamanio_bytes,
                d.hash_sha256,
                d.estado_proceso,
                d.nivel_confidencialidad,
                d.estado_documental,
                d.motivo_anulacion,
                d.deleted_at,
                d.es_prueba,
                d.created_at,
                d.dependencia_id,
                d.tipo_doc_id,
                d.categoria_id,
                COALESCE(t.nombre, 'Sin clasificar') AS tipo_documento,
                COALESCE(cat.nombre, 'Sin categoría') AS categoria,
                u.nombre AS registrado_por,
                u.email AS usuario_email,
                dep.nombre AS dependencia,
                m.fecha_emision,
                m.remitente,
                m.destinatario,
                m.asunto,
                m.palabras_clave,
                m.validado_humano,
                m.validado_por,
                m.validado_en
            FROM documentos d
            JOIN usuarios u ON u.id = d.usuario_id
            JOIN dependencias dep ON dep.id = d.dependencia_id
            LEFT JOIN tipos_documento t ON t.id = d.tipo_doc_id
            LEFT JOIN categorias cat ON cat.id = d.categoria_id
            LEFT JOIN metadatos_documento m ON m.documento_id = d.id
            WHERE 1=1
        ";

        $filtroScope = DocumentoPermisos::obtenerFiltroDocumentosSQL($usuario, 'd', $verPapelera);
        $sql .= $filtroScope['sql'];
        $params = $filtroScope['params'];

        if ($tipoId > 0) {
            $sql .= " AND d.tipo_doc_id = :tipo_id";
            $params['tipo_id'] = $tipoId;
        }
        if ($categoriaId > 0) {
            $sql .= " AND d.categoria_id = :categoria_id";
            $params['categoria_id'] = $categoriaId;
        }
        if ($dependenciaId > 0 && strtoupper($usuario['rol_codigo']) === 'ADMIN') {
            $sql .= " AND d.dependencia_id = :dep_filtro";
            $params['dep_filtro'] = $dependenciaId;
        }
        if ($fechaDesde !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaDesde)) {
            $sql .= " AND COALESCE(m.fecha_emision, DATE(d.created_at)) >= :fecha_desde";
            $params['fecha_desde'] = $fechaDesde;
        }
        if ($fechaHasta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaHasta)) {
            $sql .= " AND COALESCE(m.fecha_emision, DATE(d.created_at)) <= :fecha_hasta";
            $params['fecha_hasta'] = $fechaHasta;
        }

        if ($busqueda !== '') {
            $sql .= " AND (d.codigo_doc LIKE :q1 OR d.nombre_original LIKE :q2 OR m.asunto LIKE :q3 OR m.palabras_clave LIKE :q4 OR m.remitente LIKE :q5)";
            $params['q1'] = "%$busqueda%";
            $params['q2'] = "%$busqueda%";
            $params['q3'] = "%$busqueda%";
            $params['q4'] = "%$busqueda%";
            $params['q5'] = "%$busqueda%";
        }

        $sql .= " ORDER BY d.id DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $documentos = $stmt->fetchAll();

        if ($busqueda !== '') {
            DocuFlowDB::registrarAuditoria(
                (int)$usuario['id'],
                null,
                'DOCUMENTO_CONSULTADO',
                ['termino' => $busqueda, 'coincidencias' => count($documentos)]
            );
        }

        http_response_code(200);
        echo json_encode([
            'ok'     => true,
            'status' => 200,
            'total'  => count($documentos),
            'data'   => $documentos
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ─────────────────────────────────────────────────────────
    // 3. POST: Precarga de metadatos sugeridos por nombre de archivo (registro manual)
    // ─────────────────────────────────────────────────────────
    if ($method === 'POST' && $action === 'process') {
        $usuario = Auth::requerirPermiso('DOCUMENTOS_REGISTRAR');

        $filename = '';
        if (isset($_FILES['archivo']) && $_FILES['archivo']['error'] === UPLOAD_ERR_OK) {
            $filename = basename($_FILES['archivo']['name']);
        } else {
            $rawInput = file_get_contents('php://input');
            $input = (!empty($rawInput) ? json_decode($rawInput, true) : null) ?? $_POST;
            $filename = $input['filename'] ?? 'documento.pdf';
        }

        $tipoDocNombre = 'Oficio';
        if (stripos($filename, 'memo') !== false)      $tipoDocNombre = 'Memorando';
        if (stripos($filename, 'contrato') !== false)  $tipoDocNombre = 'Contrato';
        if (stripos($filename, 'resoluc') !== false)   $tipoDocNombre = 'Resolución';
        if (stripos($filename, 'informe') !== false)   $tipoDocNombre = 'Informe';
        if (stripos($filename, 'solicitud') !== false) $tipoDocNombre = 'Solicitud';

        $stmtTipo = $pdo->prepare("SELECT id, nombre FROM tipos_documento WHERE nombre = :nombre AND activo = 1 LIMIT 1");
        $stmtTipo->execute(['nombre' => $tipoDocNombre]);
        $tipoRow = $stmtTipo->fetch();
        $tipoDocId = $tipoRow ? (int)$tipoRow['id'] : 1;

        $codigoSugerido = 'DOC-' . date('Ymd') . '-' . str_pad((string)rand(10, 999), 3, '0', STR_PAD_LEFT);

        http_response_code(200);
        echo json_encode([
            'ok'      => true,
            'status'  => 200,
            'message' => 'Metadatos base precargados para revisión y registro manual.',
            'data'    => [
                'filename' => $filename,
                'metadata' => [
                    'tipo'                   => $tipoDocNombre,
                    'tipo_doc_id'            => $tipoDocId,
                    'categoria_id'           => 1,
                    'codigo'                 => $codigoSugerido,
                    'fecha'                  => date('Y-m-d'),
                    'asunto'                 => 'Registro documental: ' . pathinfo($filename, PATHINFO_FILENAME),
                    'dependencia'            => $usuario['dependencia_nombre'] ?? 'Sistemas',
                    'dependencia_id'         => (int)($usuario['dependencia_id'] ?? 1),
                    'nivel_confidencialidad' => 'interno',
                    'palabras_clave'         => strtolower($tipoDocNombre) . ', documento, uns',
                    'tags'                   => ['Registro Manual', 'UNS', $tipoDocNombre]
                ]
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ─────────────────────────────────────────────────────────
    // 4. POST: Registro Real de Documento y Carga Física Transaccional
    // ─────────────────────────────────────────────────────────
    if ($method === 'POST') {
        $usuario = Auth::requerirPermiso('DOCUMENTOS_REGISTRAR');

        $tokenRecibido = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? null);
        if (!Auth::validarCsrfToken($tokenRecibido)) {
            http_response_code(403);
            echo json_encode([
                'ok'      => false,
                'status'  => 403,
                'message' => 'Token CSRF inválido o sesión expirada. Por favor recargue la página.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode([
                'ok'      => false,
                'status'  => 400,
                'message' => 'Debe adjuntar un archivo físico válido para el registro (PDF, JPG, PNG o DOCX).'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $archivoTmp = $_FILES['archivo']['tmp_name'];
        $nombreOrig = basename($_FILES['archivo']['name']);
        $tamanio    = (int)$_FILES['archivo']['size'];

        $maxBytes = 20 * 1024 * 1024; // 20 MB estricto
        if ($tamanio > $maxBytes || $tamanio <= 0) {
            http_response_code(400);
            echo json_encode([
                'ok'      => false,
                'status'  => 400,
                'message' => 'El archivo supera el tamaño máximo permitido de 20 MB o se encuentra vacío.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $extension = strtolower(pathinfo($nombreOrig, PATHINFO_EXTENSION));
        $extensionesPermitidas = ['pdf', 'jpg', 'jpeg', 'png', 'docx'];
        if (!in_array($extension, $extensionesPermitidas, true)) {
            http_response_code(400);
            echo json_encode([
                'ok'      => false,
                'status'  => 400,
                'message' => 'Extensión no permitida. Solo se aceptan archivos PDF, JPG, JPEG, PNG y DOCX.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeDetectado = $finfo->file($archivoTmp);

        $mimesPermitidos = [
            'pdf'  => ['application/pdf'],
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png'  => ['image/png'],
            'docx' => [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip',
                'application/x-zip'
            ]
        ];

        if (!isset($mimesPermitidos[$extension]) || !in_array($mimeDetectado, $mimesPermitidos[$extension], true)) {
            http_response_code(400);
            echo json_encode([
                'ok'      => false,
                'status'  => 400,
                'message' => 'El contenido binario del archivo no coincide con un formato permitido (' . htmlspecialchars($mimeDetectado) . ').'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Control de duplicados por SHA-256
        $sha256 = hash_file('sha256', $archivoTmp);
        $chkSha = $pdo->prepare("SELECT id, codigo_doc FROM documentos WHERE hash_sha256 = :sha AND deleted_at IS NULL LIMIT 1");
        $chkSha->execute(['sha' => $sha256]);
        if ($dup = $chkSha->fetch()) {
            http_response_code(409);
            echo json_encode([
                'ok'      => false,
                'status'  => 409,
                'message' => "Conflicto: Este archivo ya fue registrado previamente bajo el código '{$dup['codigo_doc']}'."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Campos del formulario
        $codigoDoc     = trim($_POST['codigo_doc'] ?? '');
        $asunto        = trim($_POST['asunto'] ?? 'Documento registrado');
        $palabrasClave = trim($_POST['palabras_clave'] ?? '');
        $fechaEmision  = trim($_POST['fecha_emision'] ?? date('Y-m-d'));
        $remitente     = trim($_POST['remitente'] ?? 'Área Administrativa');
        $destinatario  = trim($_POST['destinatario'] ?? 'Archivo Central');
        $confidencial  = strtolower(trim($_POST['nivel_confidencialidad'] ?? 'interno'));

        // ENUM exacto del esquema de Lecca
        if (!in_array($confidencial, ['publico', 'interno', 'confidencial'], true)) {
            $confidencial = 'interno';
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEmision)) {
            $fechaEmision = date('Y-m-d');
        }

        if (empty($codigoDoc)) {
            $codigoDoc = 'DOC-' . date('Ymd') . '-' . str_pad((string)rand(10, 999), 3, '0', STR_PAD_LEFT);
        }

        $stmtCheck = $pdo->prepare("SELECT id FROM documentos WHERE codigo_doc = :codigo AND deleted_at IS NULL LIMIT 1");
        $stmtCheck->execute(['codigo' => $codigoDoc]);
        if ($stmtCheck->fetch()) {
            http_response_code(409);
            echo json_encode([
                'ok'      => false,
                'status'  => 409,
                'message' => "Conflicto: Ya existe un documento vigente con el código '{$codigoDoc}'."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Tipo de documento
        $tipoDocId = !empty($_POST['tipo_doc_id']) ? (int)$_POST['tipo_doc_id'] : null;
        if (!$tipoDocId && !empty($_POST['tipo_documento'])) {
            $stmtTipo = $pdo->prepare("SELECT id FROM tipos_documento WHERE nombre = :nombre LIMIT 1");
            $stmtTipo->execute(['nombre' => trim($_POST['tipo_documento'])]);
            $tipoDocId = $stmtTipo->fetchColumn() ?: null;
        }
        if (!$tipoDocId) {
            $tipoDocId = (int)$pdo->query("SELECT id FROM tipos_documento WHERE activo = 1 ORDER BY id ASC LIMIT 1")->fetchColumn() ?: null;
        }

        // Categoría (nueva tabla en el esquema de Lecca)
        $categoriaId = !empty($_POST['categoria_id']) ? (int)$_POST['categoria_id'] : null;
        if (!$categoriaId) {
            $categoriaId = (int)$pdo->query("SELECT id FROM categorias WHERE activo = 1 ORDER BY id ASC LIMIT 1")->fetchColumn() ?: null;
        }

        $usuarioId = (int)$usuario['id'];
        // ADMIN puede elegir dependencia destino; OPERADOR siempre registra en su propia dependencia
        if (strtoupper($usuario['rol_codigo']) === 'ADMIN' && !empty($_POST['dependencia_id'])) {
            $dependenciaId = (int)$_POST['dependencia_id'];
        } else {
            $dependenciaId = (int)$usuario['dependencia_id'];
        }

        if (!DocumentoPermisos::puedeRegistrar($usuario, $dependenciaId)) {
            http_response_code(403);
            echo json_encode([
                'ok'      => false,
                'status'  => 403,
                'message' => 'Acceso denegado. No está autorizado para registrar documentos en esta dependencia.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $nombreInterno = uniqid('doc_', true) . '.' . $extension;
        $directorioDestino = __DIR__ . '/../../uploads/';
        if (!is_dir($directorioDestino)) {
            mkdir($directorioDestino, 0755, true);
        }
        $rutaFisicaCompleta = $directorioDestino . $nombreInterno;
        $rutaAlmacenada     = 'uploads/' . $nombreInterno;

        if (!move_uploaded_file($archivoTmp, $rutaFisicaCompleta)) {
            http_response_code(500);
            echo json_encode([
                'ok'      => false,
                'status'  => 500,
                'message' => 'No se pudo guardar físicamente el archivo en el servidor.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $pdo->beginTransaction();

        try {
            // 1. Insertar en documentos (esquema definitivo)
            $stmtDoc = $pdo->prepare("
                INSERT INTO documentos (
                    usuario_id, dependencia_id, tipo_doc_id, categoria_id, codigo_doc,
                    nombre_original, ruta_almacenada, formato_mime, tamanio_bytes,
                    hash_sha256, nivel_confidencialidad, estado_proceso, estado_documental
                ) VALUES (
                    :uid, :did, :tid, :cid, :codigo,
                    :nombre_orig, :ruta, :mime, :tamanio,
                    :hash_sha256, :confidencial, 'verificado', 'vigente'
                )
            ");
            $stmtDoc->execute([
                'uid'          => $usuarioId,
                'did'          => $dependenciaId,
                'tid'          => $tipoDocId,
                'cid'          => $categoriaId,
                'codigo'       => $codigoDoc,
                'nombre_orig'  => $nombreOrig,
                'ruta'         => $rutaAlmacenada,
                'mime'         => $mimeDetectado,
                'tamanio'      => $tamanio,
                'hash_sha256'  => $sha256,
                'confidencial' => $confidencial
            ]);
            $documentoId = (int)$pdo->lastInsertId();

            // 2. Insertar en metadatos_documento (esquema definitivo)
            $stmtMeta = $pdo->prepare("
                INSERT INTO metadatos_documento (
                    documento_id, fecha_emision, remitente, destinatario,
                    asunto, palabras_clave, validado_humano, validado_por, validado_en
                ) VALUES (
                    :doc_id, :fecha, :remitente, :destinatario,
                    :asunto, :palabras_clave, 1, :validado_por, NOW()
                )
            ");
            $stmtMeta->execute([
                'doc_id'         => $documentoId,
                'fecha'          => $fechaEmision,
                'remitente'      => $remitente,
                'destinatario'   => $destinatario,
                'asunto'         => $asunto,
                'palabras_clave' => $palabrasClave !== '' ? $palabrasClave : null,
                'validado_por'   => $usuarioId
            ]);

            // 3. Insertar chunk inicial en chunks_documento
            $stmtChunk = $pdo->prepare("
                INSERT INTO chunks_documento (documento_id, numero_chunk, contenido_texto)
                VALUES (:doc_id, 1, :texto)
            ");
            $stmtChunk->execute([
                'doc_id' => $documentoId,
                'texto'  => trim("Expediente {$codigoDoc}: {$asunto}. Remitente: {$remitente}. Destinatario: {$destinatario}. Palabras clave: {$palabrasClave}. Archivo: {$nombreOrig}.")
            ]);

            // 4. Registrar auditoría
            DocuFlowDB::registrarAuditoria(
                $usuarioId,
                $documentoId,
                'DOCUMENTO_REGISTRADO',
                [
                    'codigo_doc'      => $codigoDoc,
                    'nombre_original' => $nombreOrig,
                    'formato_mime'    => $mimeDetectado,
                    'tamanio_bytes'   => $tamanio,
                    'sha256'          => $sha256,
                    'ruta_almacenada' => $rutaAlmacenada
                ]
            );

            $pdo->commit();

            http_response_code(201);
            echo json_encode([
                'ok'      => true,
                'status'  => 201,
                'message' => 'Documento y archivo físico guardados exitosamente en MySQL.',
                'data'    => [
                    'id'              => $documentoId,
                    'codigo_doc'      => $codigoDoc,
                    'nombre_original' => $nombreOrig,
                    'tamanio_bytes'   => $tamanio,
                    'sha256'          => $sha256
                ]
            ], JSON_UNESCAPED_UNICODE);
            exit;

        } catch (Exception $txException) {
            $pdo->rollBack();
            if (file_exists($rutaFisicaCompleta)) {
                @unlink($rutaFisicaCompleta);
            }
            throw $txException;
        }
    }

    http_response_code(404);
    echo json_encode([
        'ok'      => false,
        'status'  => 404,
        'message' => 'Acción no encontrada en el módulo de documentos.'
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("Error en php/api/documentos.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'status'  => 500,
        'message' => 'Error interno al procesar la solicitud en el repositorio documental.'
    ], JSON_UNESCAPED_UNICODE);
}
