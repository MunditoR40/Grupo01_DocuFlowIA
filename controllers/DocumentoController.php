<?php
/**
 * Controlador de Documentos MVC — Buscador Público, Edición de Metadatos,
 * Papelera, Gestión Documental y Consulta Contextual.
 */

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Documento.php';
require_once __DIR__ . '/../models/Auditoria.php';
require_once __DIR__ . '/../models/Catalogo.php';

class DocumentoController extends BaseController {
    private DocumentoModel $documentoModel;
    private AuditoriaModel $auditoriaModel;
    private CatalogoModel $catalogoModel;

    public function __construct() {
        $this->documentoModel = new DocumentoModel();
        $this->auditoriaModel = new AuditoriaModel();
        $this->catalogoModel  = new CatalogoModel();
    }

    public function handlePublicoBuscar(): void {
        self::initApiHeaders();
        try {
            $q = trim($_GET['q'] ?? '');
            $docs = $this->documentoModel->buscarPublicos($q, 20);
            self::json(200, true, '', $docs, ['total' => count($docs)]);
        } catch (Exception $e) {
            error_log('Error en DocumentoController::handlePublicoBuscar: ' . $e->getMessage());
            self::json(500, false, 'Error interno al consultar documentos públicos.');
        }
    }

    public function handleEditarMetadatos(): void {
        self::initApiHeaders();
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($method !== 'POST' && $method !== 'PUT') {
            self::json(405, false, 'Método no permitido. Use POST o PUT.');
        }

        try {
            Auth::iniciarSesion();
            $usuario = Auth::requerirPermiso('DOCUMENTOS_EDITAR');
            $input = self::getJsonInput();

            $tokenRecibido = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? null);
            if (!Auth::validarCsrfToken($tokenRecibido)) {
                self::json(403, false, 'Token CSRF inválido o sesión expirada.');
            }

            $docId = (int)($input['documento_id'] ?? $input['id'] ?? 0);
            if ($docId <= 0) self::json(400, false, 'Identificador de documento inválido.');

            $prev = $this->documentoModel->buscarConMetadatosPorId($docId);
            if (!$prev) self::json(404, false, 'Documento no encontrado.');
            if (!DocumentoPermisos::puedeEditar($usuario, $prev)) {
                self::json(403, false, 'Acceso denegado. No tiene permisos para editar este documento.');
            }

            $codigoDoc     = trim($input['codigo_doc'] ?? $prev['codigo_doc'] ?? '');
            $tipoDocId     = isset($input['tipo_doc_id']) && $input['tipo_doc_id'] !== '' ? (int)$input['tipo_doc_id'] : $prev['tipo_doc_id'];
            $categoriaId   = isset($input['categoria_id']) && $input['categoria_id'] !== '' ? (int)$input['categoria_id'] : $prev['categoria_id'];
            $confidencial  = strtolower(trim($input['nivel_confidencialidad'] ?? $prev['nivel_confidencialidad'] ?? 'interno'));
            $fechaEmision  = trim($input['fecha_emision'] ?? $prev['fecha_emision'] ?? '');
            $remitente     = trim($input['remitente'] ?? $prev['remitente'] ?? '');
            $destinatario  = trim($input['destinatario'] ?? $prev['destinatario'] ?? '');
            $asunto        = trim($input['asunto'] ?? $prev['asunto'] ?? '');
            $palabrasClave = trim($input['palabras_clave'] ?? $prev['palabras_clave'] ?? '');

            if (!in_array($confidencial, ['publico', 'interno', 'confidencial'], true)) {
                $confidencial = $prev['nivel_confidencialidad'] ?? 'interno';
            }
            if ($fechaEmision !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEmision)) {
                self::json(400, false, 'La fecha de emisión debe tener formato YYYY-MM-DD.');
            }
            if ($codigoDoc === '' || $asunto === '') {
                self::json(400, false, 'El código documental y el asunto son obligatorios.');
            }
            if ($this->documentoModel->existeCodigoVigente($codigoDoc, $docId)) {
                self::json(409, false, "Ya existe otro documento vigente con el código '{$codigoDoc}'.");
            }

            $antes = [
                'codigo_doc'             => $prev['codigo_doc'],
                'tipo_doc_id'            => $prev['tipo_doc_id'] !== null ? (int)$prev['tipo_doc_id'] : null,
                'categoria_id'           => $prev['categoria_id'] !== null ? (int)$prev['categoria_id'] : null,
                'nivel_confidencialidad' => $prev['nivel_confidencialidad'],
                'fecha_emision'          => $prev['fecha_emision'],
                'remitente'              => $prev['remitente'],
                'destinatario'           => $prev['destinatario'],
                'asunto'                 => $prev['asunto'],
                'palabras_clave'         => $prev['palabras_clave']
            ];

            $despues = [
                'codigo_doc'             => $codigoDoc,
                'tipo_doc_id'            => $tipoDocId !== null ? (int)$tipoDocId : null,
                'categoria_id'           => $categoriaId !== null ? (int)$categoriaId : null,
                'nivel_confidencialidad' => $confidencial,
                'fecha_emision'          => $fechaEmision !== '' ? $fechaEmision : null,
                'remitente'              => $remitente !== '' ? $remitente : null,
                'destinatario'           => $destinatario !== '' ? $destinatario : null,
                'asunto'                 => $asunto,
                'palabras_clave'         => $palabrasClave !== '' ? $palabrasClave : null
            ];

            $this->documentoModel->actualizarMetadatosTransaccional($docId, (int)$usuario['id'], $antes, $despues, $this->auditoriaModel);
            self::json(200, true, 'Metadatos actualizados y auditados correctamente.', [
                'documento_id' => $docId,
                'antes'        => $antes,
                'despues'      => $despues
            ]);
        } catch (Exception $e) {
            error_log('Error en DocumentoController::handleEditarMetadatos: ' . $e->getMessage());
            self::json(500, false, 'Error interno al editar los metadatos.');
        }
    }

    public function handleAnularORestaurar(): void {
        self::initApiHeaders();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            self::json(405, false, 'Método no permitido. Use POST.');
        }

        try {
            Auth::iniciarSesion();
            $usuario = Auth::requerirAutenticacion();
            $input = self::getJsonInput();

            $tokenRecibido = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? null);
            if (!Auth::validarCsrfToken($tokenRecibido)) {
                self::json(403, false, 'Token CSRF inválido o sesión expirada.');
            }

            $docId  = (int)($input['documento_id'] ?? $input['id'] ?? 0);
            $accion = strtolower(trim($input['accion'] ?? 'anular'));
            if ($docId <= 0) self::json(400, false, 'Identificador de documento inválido.');

            $doc = $this->documentoModel->buscarConMetadatosPorId($docId);
            if (!$doc) self::json(404, false, 'Documento no encontrado.');

            if ($accion === 'restaurar') {
                if (!DocumentoPermisos::puedeRestaurar($usuario)) {
                    self::json(403, false, 'Acceso denegado. Solo ADMIN puede restaurar documentos de la Papelera.');
                }
                $this->documentoModel->restaurarTransaccional($docId, (int)$usuario['id'], (string)$doc['codigo_doc'], $doc['motivo_anulacion'] ?? null, $this->auditoriaModel);
                self::json(200, true, "Documento '{$doc['codigo_doc']}' restaurado correctamente.");
            }

            if (!DocumentoPermisos::puedeAnular($usuario, $doc)) {
                self::json(403, false, 'Acceso denegado. No tiene permisos para anular este documento.');
            }

            $motivo = trim($input['motivo_anulacion'] ?? $input['motivo'] ?? '');
            if (mb_strlen($motivo) < 5) {
                self::json(400, false, 'Debe indicar un motivo de anulación obligatorio (mínimo 5 caracteres).');
            }

            $this->documentoModel->anularTransaccional($docId, (int)$usuario['id'], (string)$doc['codigo_doc'], $motivo, $this->auditoriaModel);
            self::json(200, true, "Documento '{$doc['codigo_doc']}' enviado a la Papelera (anulación lógica).");
        } catch (Exception $e) {
            error_log('Error en DocumentoController::handleAnularORestaurar: ' . $e->getMessage());
            self::json(500, false, 'Error interno al procesar la anulación/restauración.');
        }
    }

    public function handleDocumentos(): void {
        self::initApiHeaders();
        $action = $_GET['action'] ?? '';
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        try {
            Auth::iniciarSesion();

            // 0. GET: Catálogos activos
            if ($method === 'GET' && $action === 'catalogo') {
                $cat = $this->catalogoModel->obtenerTodos(true);
                self::json(200, true, '', [
                    'tipos'        => $cat['tipos_documento'],
                    'categorias'   => $cat['categorias'],
                    'dependencias' => $cat['dependencias']
                ]);
            }

            // 1. GET: Visor inline o Descarga segura
            if ($method === 'GET' && ($action === 'download' || $action === 'view')) {
                $usuario = Auth::requerirPermiso('DOCUMENTOS_DESCARGAR');
                $docId = (int)($_GET['id'] ?? 0);
                $disposition = ($action === 'view' || ($_GET['mode'] ?? '') === 'inline') ? 'inline' : 'attachment';

                if ($docId <= 0) self::json(400, false, 'Identificador de documento no válido.');

                $doc = $this->documentoModel->buscarConMetadatosPorId($docId);
                if (!$doc) self::json(404, false, 'Documento no encontrado en el sistema.');

                if (!DocumentoPermisos::puedeDescargar($usuario, $doc)) {
                    self::json(403, false, 'Acceso denegado. No tiene autorización para acceder a este documento según las políticas de rol, dependencia y confidencialidad.');
                }

                $uploadBaseDir = realpath(__DIR__ . '/../uploads') ?: (__DIR__ . '/../uploads');
                $nombreArchivoInterno = basename($doc['ruta_almacenada']);
                $rutaFisica = realpath($uploadBaseDir . DIRECTORY_SEPARATOR . $nombreArchivoInterno);

                if ($rutaFisica === false || !str_starts_with($rutaFisica, $uploadBaseDir) || !is_file($rutaFisica)) {
                    self::json(404, false, 'El archivo físico no se encuentra en el almacenamiento seguro del servidor.');
                }

                $this->auditoriaModel->registrar(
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

            // 2. GET: Listado de documentos para el Repositorio
            if ($method === 'GET') {
                $usuario = Auth::requerirPermiso('DOCUMENTOS_BUSCAR');
                $esAdmin = strtoupper($usuario['rol_codigo']) === 'ADMIN';
                $verPapelera = (($_GET['ver_papelera'] ?? '') === '1') && $esAdmin;

                $filtros = [
                    'q'              => trim($_GET['q'] ?? ''),
                    'tipo_id'        => $_GET['tipo_id'] ?? '',
                    'categoria_id'   => $_GET['categoria_id'] ?? '',
                    'dependencia_id' => $_GET['dependencia_id'] ?? '',
                    'fecha_desde'    => trim($_GET['fecha_desde'] ?? ''),
                    'fecha_hasta'    => trim($_GET['fecha_hasta'] ?? '')
                ];

                $filtroScope = DocumentoPermisos::obtenerFiltroDocumentosSQL($usuario, 'd', $verPapelera);
                $documentos = $this->documentoModel->listarConFiltros(
                    $filtroScope['sql'],
                    $filtroScope['params'],
                    $filtros,
                    $esAdmin
                );

                if ($filtros['q'] !== '') {
                    $this->auditoriaModel->registrar(
                        (int)$usuario['id'],
                        null,
                        'DOCUMENTO_CONSULTADO',
                        ['termino' => $filtros['q'], 'coincidencias' => count($documentos)]
                    );
                }

                self::json(200, true, '', $documentos, ['total' => count($documentos)]);
            }

            // 3. POST: Precarga de metadatos sugeridos por nombre de archivo
            if ($method === 'POST' && $action === 'process') {
                $usuario = Auth::requerirPermiso('DOCUMENTOS_REGISTRAR');

                $filename = '';
                if (isset($_FILES['archivo']) && $_FILES['archivo']['error'] === UPLOAD_ERR_OK) {
                    $filename = basename($_FILES['archivo']['name']);
                } else {
                    $input = self::getJsonInput();
                    if (empty($input)) $input = $_POST;
                    $filename = $input['filename'] ?? 'documento.pdf';
                }

                $tipoDocNombre = 'Oficio';
                if (stripos($filename, 'memo') !== false)      $tipoDocNombre = 'Memorando';
                if (stripos($filename, 'contrato') !== false)  $tipoDocNombre = 'Contrato';
                if (stripos($filename, 'resoluc') !== false)   $tipoDocNombre = 'Resolución';
                if (stripos($filename, 'informe') !== false)   $tipoDocNombre = 'Informe';
                if (stripos($filename, 'solicitud') !== false) $tipoDocNombre = 'Solicitud';

                $tipoDocId = $this->documentoModel->obtenerIdTipoPorNombre($tipoDocNombre) ?? 1;
                $codigoSugerido = 'DOC-' . date('Ymd') . '-' . str_pad((string)rand(10, 999), 3, '0', STR_PAD_LEFT);

                self::json(200, true, 'Metadatos base precargados para revisión y registro manual.', [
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
                ]);
            }

            // 4. POST: Registro Real de Documento y Carga Física Transaccional
            if ($method === 'POST') {
                $usuario = Auth::requerirPermiso('DOCUMENTOS_REGISTRAR');

                $tokenRecibido = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? null);
                if (!Auth::validarCsrfToken($tokenRecibido)) {
                    self::json(403, false, 'Token CSRF inválido o sesión expirada. Por favor recargue la página.');
                }

                if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
                    self::json(400, false, 'Debe adjuntar un archivo físico válido para el registro (PDF, JPG, PNG o DOCX).');
                }

                $archivoTmp = $_FILES['archivo']['tmp_name'];
                $nombreOrig = basename($_FILES['archivo']['name']);
                $tamanio    = (int)$_FILES['archivo']['size'];

                if ($tamanio > (20 * 1024 * 1024) || $tamanio <= 0) {
                    self::json(400, false, 'El archivo supera el tamaño máximo permitido de 20 MB o se encuentra vacío.');
                }

                $extension = strtolower(pathinfo($nombreOrig, PATHINFO_EXTENSION));
                $extensionesPermitidas = ['pdf', 'jpg', 'jpeg', 'png', 'docx'];
                if (!in_array($extension, $extensionesPermitidas, true)) {
                    self::json(400, false, 'Extensión no permitida. Solo se aceptan archivos PDF, JPG, JPEG, PNG y DOCX.');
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
                    self::json(400, false, 'El contenido binario del archivo no coincide con un formato permitido (' . htmlspecialchars($mimeDetectado) . ').');
                }

                $sha256 = hash_file('sha256', $archivoTmp);
                if ($dup = $this->documentoModel->buscarPorHashVigente($sha256)) {
                    self::json(409, false, "Conflicto: Este archivo ya fue registrado previamente bajo el código '{$dup['codigo_doc']}'.");
                }

                $codigoDoc     = trim($_POST['codigo_doc'] ?? '');
                $asunto        = trim($_POST['asunto'] ?? 'Documento registrado');
                $palabrasClave = trim($_POST['palabras_clave'] ?? '');
                $fechaEmision  = trim($_POST['fecha_emision'] ?? date('Y-m-d'));
                $remitente     = trim($_POST['remitente'] ?? 'Área Administrativa');
                $destinatario  = trim($_POST['destinatario'] ?? 'Archivo Central');
                $confidencial  = strtolower(trim($_POST['nivel_confidencialidad'] ?? 'interno'));

                if (!in_array($confidencial, ['publico', 'interno', 'confidencial'], true)) {
                    $confidencial = 'interno';
                }
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEmision)) {
                    $fechaEmision = date('Y-m-d');
                }
                if ($codigoDoc === '') {
                    $codigoDoc = 'DOC-' . date('Ymd') . '-' . str_pad((string)rand(10, 999), 3, '0', STR_PAD_LEFT);
                }
                if ($this->documentoModel->existeCodigoVigente($codigoDoc)) {
                    self::json(409, false, "Conflicto: Ya existe un documento vigente con el código '{$codigoDoc}'.");
                }

                $tipoDocId = !empty($_POST['tipo_doc_id']) ? (int)$_POST['tipo_doc_id'] : null;
                if (!$tipoDocId && !empty($_POST['tipo_documento'])) {
                    $tipoDocId = $this->documentoModel->obtenerIdTipoPorNombre(trim($_POST['tipo_documento']));
                }
                if (!$tipoDocId) {
                    $tipoDocId = $this->documentoModel->obtenerPrimerTipoActivoId();
                }

                $categoriaId = !empty($_POST['categoria_id']) ? (int)$_POST['categoria_id'] : null;
                if (!$categoriaId) {
                    $categoriaId = $this->documentoModel->obtenerPrimeraCategoriaActivaId();
                }

                $usuarioId = (int)$usuario['id'];
                if (strtoupper($usuario['rol_codigo']) === 'ADMIN' && !empty($_POST['dependencia_id'])) {
                    $dependenciaId = (int)$_POST['dependencia_id'];
                } else {
                    $dependenciaId = (int)$usuario['dependencia_id'];
                }

                if (!DocumentoPermisos::puedeRegistrar($usuario, $dependenciaId)) {
                    self::json(403, false, 'Acceso denegado. No está autorizado para registrar documentos en esta dependencia.');
                }

                $nombreInterno = uniqid('doc_', true) . '.' . $extension;
                $directorioDestino = __DIR__ . '/../uploads/';
                if (!is_dir($directorioDestino)) {
                    mkdir($directorioDestino, 0755, true);
                }
                $rutaFisicaCompleta = $directorioDestino . $nombreInterno;
                $rutaAlmacenada     = 'uploads/' . $nombreInterno;

                if (!move_uploaded_file($archivoTmp, $rutaFisicaCompleta)) {
                    self::json(500, false, 'No se pudo guardar físicamente el archivo en el servidor.');
                }

                try {
                    $documentoId = $this->documentoModel->registrarTransaccional(
                        [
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
                        ],
                        [
                            'fecha'          => $fechaEmision,
                            'remitente'      => $remitente,
                            'destinatario'   => $destinatario,
                            'asunto'         => $asunto,
                            'palabras_clave' => $palabrasClave !== '' ? $palabrasClave : null,
                            'validado_por'   => $usuarioId
                        ],
                        trim("Expediente {$codigoDoc}: {$asunto}. Remitente: {$remitente}. Destinatario: {$destinatario}. Palabras clave: {$palabrasClave}. Archivo: {$nombreOrig}."),
                        $this->auditoriaModel
                    );

                    self::json(201, true, 'Documento y archivo físico guardados exitosamente en MySQL.', [
                        'id'              => $documentoId,
                        'codigo_doc'      => $codigoDoc,
                        'nombre_original' => $nombreOrig,
                        'tamanio_bytes'   => $tamanio,
                        'sha256'          => $sha256
                    ]);
                } catch (Exception $txException) {
                    if (file_exists($rutaFisicaCompleta)) {
                        @unlink($rutaFisicaCompleta);
                    }
                    throw $txException;
                }
            }

            self::json(404, false, 'Acción no encontrada en el módulo de documentos.');
        } catch (Exception $e) {
            error_log('Error en DocumentoController::handleDocumentos: ' . $e->getMessage());
            self::json(500, false, 'Error interno al procesar la solicitud en el repositorio documental.');
        }
    }

    public function handleChat(): void {
        self::initApiHeaders();
        $input = self::getJsonInput();
        if (empty($input)) $input = $_POST ?? [];
        $query = trim($input['query'] ?? ($input['mensaje'] ?? ($input['message'] ?? '')));

        if ($query === '') {
            self::json(400, false, 'Por favor ingrese una consulta para buscar en el repositorio.');
        }

        try {
            $inicioMs = microtime(true);
            Auth::iniciarSesion();
            $usuario = Auth::requerirPermiso('RAG_CONSULTAR');

            $filtroScope = DocumentoPermisos::obtenerFiltroChatbotSQL($usuario, 'd');
            $coincidencias = $this->documentoModel->consultarContextual(
                $filtroScope['sql'],
                $filtroScope['params'],
                $query
            );

            $fuentes = [];
            if (!empty($coincidencias)) {
                $fuentes = array_map(fn($c) => $c['codigo_doc'] . ' (' . $c['nombre_original'] . ')', $coincidencias);
                $primer = $coincidencias[0];
                $answer = "Coincidencia autorizada en el expediente <strong>" . htmlspecialchars($primer['codigo_doc'] ?? 'SIN-CODIGO') . "</strong> (" . htmlspecialchars($primer['tipo_doc']) . ").<br>"
                        . "<em>Asunto:</em> " . htmlspecialchars($primer['asunto'] ?? 'No especificado') . ".<br>"
                        . "<span class='text-xs text-brand-400'>Búsqueda textual convencional en MySQL (línea base).</span>";
            } else {
                $answer = "No se encontraron expedientes autorizados coincidentes para <em>\"" . htmlspecialchars($query) . "\"</em> dentro de su ámbito (" . htmlspecialchars($usuario['rol_codigo']) . " - " . htmlspecialchars($usuario['dependencia_nombre']) . ").";
            }

            $tiempoMs = (int)round((microtime(true) - $inicioMs) * 1000);
            $this->documentoModel->registrarConsultaRag((int)$usuario['id'], $query, strip_tags($answer), $fuentes, $tiempoMs);

            $this->auditoriaModel->registrar(
                (int)$usuario['id'],
                !empty($coincidencias) ? (int)$coincidencias[0]['id'] : null,
                'DOCUMENTO_CONSULTADO',
                ['canal' => 'busqueda_contextual_sql', 'coincidencias' => count($coincidencias)]
            );

            self::json(200, true, '', [
                'answer'              => $answer,
                'fuentes'             => $fuentes,
                'tiempo_respuesta_ms' => $tiempoMs
            ]);
        } catch (Exception $e) {
            error_log('Error en DocumentoController::handleChat: ' . $e->getMessage());
            self::json(500, false, 'Error interno al consultar el repositorio.');
        }
    }
}