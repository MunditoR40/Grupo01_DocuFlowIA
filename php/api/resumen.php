<?php
/**
 * API de Resumen y Métricas Diferenciadas por Rol - DocuFlow AI
 * Alineada al esquema definitivo (database/docuflow_db.sql) con 3 roles: ADMIN, OPERADOR, CONSULTOR.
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

try {
    $pdo = Database::conectar();
    Auth::iniciarSesion();

    $usuario = Auth::requerirAutenticacion();

    if (!DocumentoPermisos::puedeConsultarEstadisticas($usuario)) {
        http_response_code(403);
        echo json_encode([
            'ok'      => false,
            'status'  => 403,
            'message' => 'Acceso denegado. Su rol no tiene autorización para consultar estadísticas.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $rol = strtoupper($usuario['rol_codigo'] ?? '');
    $depId = (int)$usuario['dependencia_id'];
    $kpis = [];
    $ultimosDocs = [];
    $recienteAuditoria = [];

    if ($rol === 'ADMIN') {
        $totalVigentes    = (int)$pdo->query("SELECT COUNT(*) FROM documentos WHERE estado_documental = 'vigente' AND deleted_at IS NULL")->fetchColumn();
        $totalVerificados = (int)$pdo->query("SELECT COUNT(*) FROM documentos WHERE estado_documental = 'vigente' AND deleted_at IS NULL AND estado_proceso = 'verificado'")->fetchColumn();
        $totalPendientes  = (int)$pdo->query("SELECT COUNT(*) FROM documentos WHERE estado_documental = 'vigente' AND deleted_at IS NULL AND estado_proceso = 'pendiente'")->fetchColumn();
        $totalAnulados    = (int)$pdo->query("SELECT COUNT(*) FROM documentos WHERE estado_documental = 'anulado' OR deleted_at IS NOT NULL")->fetchColumn();

        $kpis = [
            'total_documentos'  => $totalVigentes,
            'total_verificados' => $totalVerificados,
            'total_pendientes'  => $totalPendientes,
            'total_anulados'    => $totalAnulados,
            'total_usuarios'    => (int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE activo = 1")->fetchColumn(),
            'total_tipos'       => (int)$pdo->query("SELECT COUNT(*) FROM tipos_documento WHERE activo = 1")->fetchColumn(),
            'total_categorias'  => (int)$pdo->query("SELECT COUNT(*) FROM categorias WHERE activo = 1")->fetchColumn(),
            'total_auditorias'  => (int)$pdo->query("SELECT COUNT(*) FROM auditoria_acciones")->fetchColumn()
        ];

        $ultimosDocs = $pdo->query("
            SELECT d.id, d.codigo_doc, d.nombre_original, d.created_at, d.estado_proceso, d.nivel_confidencialidad,
                   COALESCE(t.nombre, 'General') AS tipo,
                   COALESCE(c.nombre, 'Sin categoría') AS categoria,
                   u.nombre AS autor
            FROM documentos d
            JOIN usuarios u ON u.id = d.usuario_id
            LEFT JOIN tipos_documento t ON t.id = d.tipo_doc_id
            LEFT JOIN categorias c ON c.id = d.categoria_id
            WHERE d.estado_documental = 'vigente' AND d.deleted_at IS NULL
            ORDER BY d.id DESC
            LIMIT 5
        ")->fetchAll();

        $recienteAuditoria = $pdo->query("
            SELECT a.id, a.accion, a.created_at, a.direccion_ip,
                   COALESCE(u.nombre, 'Sistema') AS usuario,
                   d.codigo_doc
            FROM auditoria_acciones a
            LEFT JOIN usuarios u ON u.id = a.usuario_id
            LEFT JOIN documentos d ON d.id = a.documento_id
            ORDER BY a.id DESC
            LIMIT 5
        ")->fetchAll();

    } else {
        // OPERADOR y CONSULTOR: documentos vigentes públicos o de su propia dependencia
        $stmtVig = $pdo->prepare("
            SELECT COUNT(*) FROM documentos
            WHERE estado_documental = 'vigente' AND deleted_at IS NULL
              AND (nivel_confidencialidad = 'publico' OR dependencia_id = :did)
        ");
        $stmtVig->execute(['did' => $depId]);
        $totalVigentes = (int)$stmtVig->fetchColumn();

        $stmtVer = $pdo->prepare("
            SELECT COUNT(*) FROM documentos
            WHERE estado_documental = 'vigente' AND deleted_at IS NULL
              AND estado_proceso = 'verificado'
              AND (nivel_confidencialidad = 'publico' OR dependencia_id = :did)
        ");
        $stmtVer->execute(['did' => $depId]);
        $totalVerificados = (int)$stmtVer->fetchColumn();

        $stmtPen = $pdo->prepare("
            SELECT COUNT(*) FROM documentos
            WHERE estado_documental = 'vigente' AND deleted_at IS NULL
              AND estado_proceso = 'pendiente'
              AND (nivel_confidencialidad = 'publico' OR dependencia_id = :did)
        ");
        $stmtPen->execute(['did' => $depId]);
        $totalPendientes = (int)$stmtPen->fetchColumn();

        $stmtAnul = $pdo->prepare("
            SELECT COUNT(*) FROM documentos
            WHERE (estado_documental = 'anulado' OR deleted_at IS NOT NULL)
              AND dependencia_id = :did
        ");
        $stmtAnul->execute(['did' => $depId]);
        $totalAnulados = (int)$stmtAnul->fetchColumn();

        $stmtUsers = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE dependencia_id = :did AND activo = 1");
        $stmtUsers->execute(['did' => $depId]);
        $totalUsers = (int)$stmtUsers->fetchColumn();

        $stmtAud = $pdo->prepare("
            SELECT COUNT(*) FROM auditoria_acciones
            WHERE usuario_id = :uid OR documento_id IN (SELECT id FROM documentos WHERE dependencia_id = :did)
        ");
        $stmtAud->execute(['uid' => (int)$usuario['id'], 'did' => $depId]);
        $totalAudits = (int)$stmtAud->fetchColumn();

        $kpis = [
            'total_documentos'  => $totalVigentes,
            'total_verificados' => $totalVerificados,
            'total_pendientes'  => $totalPendientes,
            'total_anulados'    => $totalAnulados,
            'total_usuarios'    => $totalUsers,
            'total_tipos'       => (int)$pdo->query("SELECT COUNT(*) FROM tipos_documento WHERE activo = 1")->fetchColumn(),
            'total_categorias'  => (int)$pdo->query("SELECT COUNT(*) FROM categorias WHERE activo = 1")->fetchColumn(),
            'total_auditorias'  => $totalAudits
        ];

        $stmtLastDocs = $pdo->prepare("
            SELECT d.id, d.codigo_doc, d.nombre_original, d.created_at, d.estado_proceso, d.nivel_confidencialidad,
                   COALESCE(t.nombre, 'General') AS tipo,
                   COALESCE(c.nombre, 'Sin categoría') AS categoria,
                   u.nombre AS autor
            FROM documentos d
            JOIN usuarios u ON u.id = d.usuario_id
            LEFT JOIN tipos_documento t ON t.id = d.tipo_doc_id
            LEFT JOIN categorias c ON c.id = d.categoria_id
            WHERE d.estado_documental = 'vigente' AND d.deleted_at IS NULL
              AND (d.nivel_confidencialidad = 'publico' OR d.dependencia_id = :did)
            ORDER BY d.id DESC
            LIMIT 5
        ");
        $stmtLastDocs->execute(['did' => $depId]);
        $ultimosDocs = $stmtLastDocs->fetchAll();
    }

    http_response_code(200);
    echo json_encode([
        'ok'     => true,
        'status' => 200,
        'data'   => [
            'kpis'               => $kpis,
            'ultimos_documentos' => $ultimosDocs,
            'auditoria_reciente' => $recienteAuditoria
        ]
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("Error en php/api/resumen.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'status'  => 500,
        'message' => 'Error al calcular el resumen operativo.'
    ], JSON_UNESCAPED_UNICODE);
}
