<?php
/**
 * Modelo Resumen — Consultas PDO de métricas y KPIs diferenciados por rol.
 */

require_once __DIR__ . '/../config/Conexion.php';

class ResumenModel {
    private PDO $pdo;

    public function __construct(?PDO $pdo = null) {
        $this->pdo = $pdo ?? Conexion::conectar();
    }

    public function obtenerResumenAdmin(): array {
        $totalVigentes    = (int)$this->pdo->query("SELECT COUNT(*) FROM documentos WHERE estado_documental = 'vigente' AND deleted_at IS NULL")->fetchColumn();
        $totalVerificados = (int)$this->pdo->query("SELECT COUNT(*) FROM documentos WHERE estado_documental = 'vigente' AND deleted_at IS NULL AND estado_proceso = 'verificado'")->fetchColumn();
        $totalPendientes  = (int)$this->pdo->query("SELECT COUNT(*) FROM documentos WHERE estado_documental = 'vigente' AND deleted_at IS NULL AND estado_proceso = 'pendiente'")->fetchColumn();
        $totalAnulados    = (int)$this->pdo->query("SELECT COUNT(*) FROM documentos WHERE estado_documental = 'anulado' OR deleted_at IS NOT NULL")->fetchColumn();

        $kpis = [
            'total_documentos'  => $totalVigentes,
            'total_verificados' => $totalVerificados,
            'total_pendientes'  => $totalPendientes,
            'total_anulados'    => $totalAnulados,
            'total_usuarios'    => (int)$this->pdo->query("SELECT COUNT(*) FROM usuarios WHERE activo = 1")->fetchColumn(),
            'total_tipos'       => (int)$this->pdo->query("SELECT COUNT(*) FROM tipos_documento WHERE activo = 1")->fetchColumn(),
            'total_categorias'  => (int)$this->pdo->query("SELECT COUNT(*) FROM categorias WHERE activo = 1")->fetchColumn(),
            'total_auditorias'  => (int)$this->pdo->query("SELECT COUNT(*) FROM auditoria_acciones")->fetchColumn()
        ];

        $ultimosDocs = $this->pdo->query("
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

        $recienteAuditoria = $this->pdo->query("
            SELECT a.id, a.accion, a.created_at, a.direccion_ip,
                   COALESCE(u.nombre, 'Sistema') AS usuario,
                   d.codigo_doc
            FROM auditoria_acciones a
            LEFT JOIN usuarios u ON u.id = a.usuario_id
            LEFT JOIN documentos d ON d.id = a.documento_id
            ORDER BY a.id DESC
            LIMIT 5
        ")->fetchAll();

        return [
            'kpis'               => $kpis,
            'ultimos_documentos' => $ultimosDocs,
            'auditoria_reciente' => $recienteAuditoria
        ];
    }

    public function obtenerResumenPorDependencia(int $depId, int $usuarioId): array {
        $stmtVig = $this->pdo->prepare("
            SELECT COUNT(*) FROM documentos
            WHERE estado_documental = 'vigente' AND deleted_at IS NULL
              AND (nivel_confidencialidad = 'publico' OR dependencia_id = :did)
        ");
        $stmtVig->execute(['did' => $depId]);
        $totalVigentes = (int)$stmtVig->fetchColumn();

        $stmtVer = $this->pdo->prepare("
            SELECT COUNT(*) FROM documentos
            WHERE estado_documental = 'vigente' AND deleted_at IS NULL
              AND estado_proceso = 'verificado'
              AND (nivel_confidencialidad = 'publico' OR dependencia_id = :did)
        ");
        $stmtVer->execute(['did' => $depId]);
        $totalVerificados = (int)$stmtVer->fetchColumn();

        $stmtPen = $this->pdo->prepare("
            SELECT COUNT(*) FROM documentos
            WHERE estado_documental = 'vigente' AND deleted_at IS NULL
              AND estado_proceso = 'pendiente'
              AND (nivel_confidencialidad = 'publico' OR dependencia_id = :did)
        ");
        $stmtPen->execute(['did' => $depId]);
        $totalPendientes = (int)$stmtPen->fetchColumn();

        $stmtAnul = $this->pdo->prepare("
            SELECT COUNT(*) FROM documentos
            WHERE (estado_documental = 'anulado' OR deleted_at IS NOT NULL)
              AND dependencia_id = :did
        ");
        $stmtAnul->execute(['did' => $depId]);
        $totalAnulados = (int)$stmtAnul->fetchColumn();

        $stmtUsers = $this->pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE dependencia_id = :did AND activo = 1");
        $stmtUsers->execute(['did' => $depId]);
        $totalUsers = (int)$stmtUsers->fetchColumn();

        $stmtAud = $this->pdo->prepare("
            SELECT COUNT(*) FROM auditoria_acciones
            WHERE usuario_id = :uid OR documento_id IN (SELECT id FROM documentos WHERE dependencia_id = :did)
        ");
        $stmtAud->execute(['uid' => $usuarioId, 'did' => $depId]);
        $totalAudits = (int)$stmtAud->fetchColumn();

        $kpis = [
            'total_documentos'  => $totalVigentes,
            'total_verificados' => $totalVerificados,
            'total_pendientes'  => $totalPendientes,
            'total_anulados'    => $totalAnulados,
            'total_usuarios'    => $totalUsers,
            'total_tipos'       => (int)$this->pdo->query("SELECT COUNT(*) FROM tipos_documento WHERE activo = 1")->fetchColumn(),
            'total_categorias'  => (int)$this->pdo->query("SELECT COUNT(*) FROM categorias WHERE activo = 1")->fetchColumn(),
            'total_auditorias'  => $totalAudits
        ];

        $stmtLastDocs = $this->pdo->prepare("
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

        return [
            'kpis'               => $kpis,
            'ultimos_documentos' => $ultimosDocs,
            'auditoria_reciente' => []
        ];
    }
}