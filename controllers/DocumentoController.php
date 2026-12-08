<?php
/**
 * Controlador de Documentos MVC — Buscador Público, Edición de Metadatos y Papelera.
 */

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Documento.php';
require_once __DIR__ . '/../models/Auditoria.php';

class DocumentoController extends BaseController {
    private DocumentoModel $documentoModel;
    private AuditoriaModel $auditoriaModel;

    public function __construct() {
        $this->documentoModel = new DocumentoModel();
        $this->auditoriaModel = new AuditoriaModel();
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
}
