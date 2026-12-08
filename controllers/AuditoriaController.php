<?php
/**
 * Controlador de Auditoría MVC — Consulta filtrada de trazas inmutables.
 */

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Auditoria.php';

class AuditoriaController extends BaseController {
    private AuditoriaModel $auditoriaModel;

    public function __construct() {
        $this->auditoriaModel = new AuditoriaModel();
    }

    public function handle(): void {
        self::initApiHeaders();

        try {
            Auth::iniciarSesion();
            $usuario = Auth::requerirAutenticacion();

            if (!DocumentoPermisos::puedeConsultarAuditoria($usuario)) {
                self::json(403, false, 'Acceso denegado. Su rol no tiene autorización para consultar la bitácora de auditoría.');
            }

            $filtroAudit = DocumentoPermisos::obtenerFiltroAuditoriaSQL($usuario, 'a');
            $whereSql = $filtroAudit['sql'];
            $params = $filtroAudit['params'];

            $accionFiltro = trim($_GET['accion'] ?? '');
            $docIdFiltro  = isset($_GET['documento_id']) && $_GET['documento_id'] !== '' ? (int)$_GET['documento_id'] : 0;
            $fechaDesde   = trim($_GET['fecha_desde'] ?? '');
            $fechaHasta   = trim($_GET['fecha_hasta'] ?? '');

            if ($accionFiltro !== '') {
                $whereSql .= " AND a.accion = :accion_filtro";
                $params['accion_filtro'] = $accionFiltro;
            }
            if ($docIdFiltro > 0) {
                $whereSql .= " AND a.documento_id = :doc_id_filtro";
                $params['doc_id_filtro'] = $docIdFiltro;
            }
            if ($fechaDesde !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaDesde)) {
                $whereSql .= " AND a.created_at >= :fecha_desde";
                $params['fecha_desde'] = $fechaDesde . ' 00:00:00';
            }
            if ($fechaHasta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaHasta)) {
                $whereSql .= " AND a.created_at <= :fecha_hasta";
                $params['fecha_hasta'] = $fechaHasta . ' 23:59:59';
            }

            $logs = $this->auditoriaModel->listarFiltrado($whereSql, $params, 100);
            $logsSaneados = array_map(function ($log) {
                $detalles = json_decode($log['detalles_json'] ?? '{}', true) ?: [];
                unset($detalles['password'], $detalles['token'], $detalles['csrf_token'], $detalles['contenido_texto']);
                $log['detalles_json'] = json_encode($detalles, JSON_UNESCAPED_UNICODE);
                return $log;
            }, $logs);

            self::json(200, true, '', $logsSaneados, ['total' => count($logsSaneados)]);
        } catch (Exception $e) {
            error_log('Error en AuditoriaController: ' . $e->getMessage());
            self::json(500, false, 'Error al consultar las trazas de auditoría.');
        }
    }
}
