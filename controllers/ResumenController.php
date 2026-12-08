<?php
/**
 * Controlador de Resumen MVC — Métricas y KPIs diferenciados por rol.
 */

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Resumen.php';

class ResumenController extends BaseController {
    private ResumenModel $resumenModel;

    public function __construct() {
        $this->resumenModel = new ResumenModel();
    }

    public function handleResumen(): void {
        self::initApiHeaders();

        try {
            Auth::iniciarSesion();
            $usuario = Auth::requerirAutenticacion();

            if (!DocumentoPermisos::puedeConsultarEstadisticas($usuario)) {
                self::json(403, false, 'Acceso denegado. Su rol no tiene autorización para consultar estadísticas.');
            }

            $rol = strtoupper($usuario['rol_codigo'] ?? '');
            if ($rol === 'ADMIN') {
                $data = $this->resumenModel->obtenerResumenAdmin();
            } else {
                $data = $this->resumenModel->obtenerResumenPorDependencia(
                    (int)$usuario['dependencia_id'],
                    (int)$usuario['id']
                );
            }

            self::json(200, true, '', $data);
        } catch (Exception $e) {
            error_log('Error en ResumenController::handleResumen: ' . $e->getMessage());
            self::json(500, false, 'Error al calcular el resumen operativo.');
        }
    }
}