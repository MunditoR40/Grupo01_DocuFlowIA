<?php
declare(strict_types=1);

/**
 * Modelo de Documentos y Metadatos (PDO con sentencias preparadas y control 3D).
 * DocuFlow AI - Backend Sprint 1
 */
class DocumentoModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Buscador público de la Landing: filtra estrictamente
     * nivel_confidencialidad = 'publico' AND deleted_at IS NULL AND estado_documental = 'vigente'.
     *
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function buscarPublicos(array $filtros = []): array
    {
        $where = [
            "d.nivel_confidencialidad = 'publico'",
            'd.deleted_at IS NULL',
            "d.estado_documental = 'vigente'",
        ];
        $params = [];

        if (!empty($filtros['q'])) {
            $like = '%' . trim((string)$filtros['q']) . '%';
            $where[] = '(d.codigo_doc LIKE :q1 OR d.nombre_original LIKE :q2 OR m.asunto LIKE :q3 OR m.palabras_clave LIKE :q4 OR m.remitente LIKE :q5)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }

        if (!empty($filtros['tipo_id'])) {
            $where[] = 'd.tipo_doc_id = :tipo_id';
            $params[':tipo_id'] = (int)$filtros['tipo_id'];
        }

        if (!empty($filtros['categoria_id'])) {
            $where[] = 'd.categoria_id = :categoria_id';
            $params[':categoria_id'] = (int)$filtros['categoria_id'];
        }

        if (!empty($filtros['dependencia_id'])) {
            $where[] = 'd.dependencia_id = :dependencia_id';
            $params[':dependencia_id'] = (int)$filtros['dependencia_id'];
        }

        $page = max(1, (int)($filtros['page'] ?? 1));
        $perPage = min(50, max(1, (int)($filtros['per_page'] ?? 12)));
        $offset = ($page - 1) * $perPage;

        $whereSql = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM documentos d
             LEFT JOIN metadatos_documento m ON m.documento_id = d.id
             WHERE $whereSql"
        );
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "SELECT d.id, d.codigo_doc, d.nombre_original, d.formato_mime, d.tamanio_bytes,
                       d.nivel_confidencialidad, d.estado_documental, d.created_at,
                       dep.nombre AS dependencia, td.nombre AS tipo_documento, c.nombre AS categoria,
                       m.fecha_emision, m.remitente, m.destinatario, m.asunto, m.palabras_clave
                FROM documentos d
                INNER JOIN dependencias dep ON dep.id = d.dependencia_id
                LEFT JOIN tipos_documento td ON td.id = d.tipo_doc_id
                LEFT JOIN categorias c ON c.id = d.categoria_id
                LEFT JOIN metadatos_documento m ON m.documento_id = d.id
                WHERE $whereSql
                ORDER BY d.created_at DESC, d.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'documentos' => $stmt->fetchAll(),
            'paginacion' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => (int)ceil($total / $perPage),
            ],
        ];
    }

    /**
     * Lista documentos aplicando filtros GET, paginación y control de permisos 3D por rol/dependencia.
     *
     * @param array<string, mixed> $usuario
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function listarConPermisos(array $usuario, array $filtros = []): array
    {
        $where = [];
        $params = [];

        $verPapelera = !empty($filtros['ver_papelera']);
        if ($verPapelera) {
            $where[] = "(d.deleted_at IS NOT NULL OR d.estado_documental = 'anulado')";
        } else {
            $where[] = 'd.deleted_at IS NULL';
        }

        // Filtro automático de permisos por rol y dependencia
        if (strtoupper((string)$usuario['rol']) !== 'ADMIN') {
            $where[] = "(d.nivel_confidencialidad = 'publico' OR d.dependencia_id = :perm_dep_id)";
            $params[':perm_dep_id'] = (int)$usuario['dependencia_id'];
        }

        if (!empty($filtros['q'])) {
            $like = '%' . trim((string)$filtros['q']) . '%';
            $where[] = '(d.codigo_doc LIKE :q1 OR d.nombre_original LIKE :q2 OR m.asunto LIKE :q3 OR m.remitente LIKE :q4 OR m.destinatario LIKE :q5 OR m.palabras_clave LIKE :q6)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
            $params[':q6'] = $like;
        }

        if (!empty($filtros['tipo_id'])) {
            $where[] = 'd.tipo_doc_id = :tipo_id';
            $params[':tipo_id'] = (int)$filtros['tipo_id'];
        }

        if (!empty($filtros['categoria_id'])) {
            $where[] = 'd.categoria_id = :categoria_id';
            $params[':categoria_id'] = (int)$filtros['categoria_id'];
        }

        if (!empty($filtros['dependencia_id'])) {
            $where[] = 'd.dependencia_id = :dependencia_id';
            $params[':dependencia_id'] = (int)$filtros['dependencia_id'];
        }

        if (!empty($filtros['nivel_confidencialidad'])) {
            $where[] = 'd.nivel_confidencialidad = :nivel';
            $params[':nivel'] = (string)$filtros['nivel_confidencialidad'];
        }

        if (!empty($filtros['fecha_desde'])) {
            $where[] = 'DATE(d.created_at) >= :fecha_desde';
            $params[':fecha_desde'] = (string)$filtros['fecha_desde'];
        }

        if (!empty($filtros['fecha_hasta'])) {
            $where[] = 'DATE(d.created_at) <= :fecha_hasta';
            $params[':fecha_hasta'] = (string)$filtros['fecha_hasta'];
        }

        $page = max(1, (int)($filtros['page'] ?? 1));
        $perPage = min(100, max(1, (int)($filtros['per_page'] ?? 15)));
        $offset = ($page - 1) * $perPage;

        $whereSql = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM documentos d
             LEFT JOIN metadatos_documento m ON m.documento_id = d.id
             WHERE $whereSql"
        );
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "SELECT d.id, d.usuario_id, u.nombre AS autor,
                       d.dependencia_id, dep.nombre AS dependencia,
                       d.tipo_doc_id, td.nombre AS tipo_documento,
                       d.categoria_id, c.nombre AS categoria,
                       d.codigo_doc, d.nombre_original, d.formato_mime, d.tamanio_bytes,
                       d.hash_sha256, d.nivel_confidencialidad, d.estado_proceso,
                       d.estado_documental, d.motivo_anulacion, d.deleted_at,
                       d.created_at, d.updated_at,
                       m.fecha_emision, m.remitente, m.destinatario, m.asunto,
                       m.palabras_clave, m.validado_humano
                FROM documentos d
                INNER JOIN usuarios u ON u.id = d.usuario_id
                INNER JOIN dependencias dep ON dep.id = d.dependencia_id
                LEFT JOIN tipos_documento td ON td.id = d.tipo_doc_id
                LEFT JOIN categorias c ON c.id = d.categoria_id
                LEFT JOIN metadatos_documento m ON m.documento_id = d.id
                WHERE $whereSql
                ORDER BY d.created_at DESC, d.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'documentos' => $stmt->fetchAll(),
            'paginacion' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => (int)ceil($total / $perPage),
            ],
        ];
    }

    /**
     * Obtiene un documento con sus metadatos por ID.
     *
     * @return array<string, mixed>|null
     */
    public function obtenerConMetadatos(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.id, d.usuario_id, d.dependencia_id, d.tipo_doc_id, d.categoria_id,
                    d.codigo_doc, d.nombre_original, d.ruta_almacenada, d.formato_mime,
                    d.tamanio_bytes, d.nivel_confidencialidad, d.estado_proceso,
                    d.estado_documental, d.motivo_anulacion, d.deleted_at,
                    m.id AS metadato_id, m.fecha_emision, m.remitente, m.destinatario,
                    m.asunto, m.palabras_clave, m.validado_humano
             FROM documentos d
             LEFT JOIN metadatos_documento m ON m.documento_id = d.id
             WHERE d.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Contadores reales para el Resumen General del Dashboard, respetando permisos del usuario.
     *
     * @param array<string, mixed> $usuario
     * @return array<string, mixed>
     */
    public function obtenerResumen(array $usuario): array
    {
        $esAdmin = strtoupper((string)$usuario['rol']) === 'ADMIN';
        $permWhere = $esAdmin
            ? '1 = 1'
            : "(d.nivel_confidencialidad = 'publico' OR d.dependencia_id = :perm_dep_id)";
        $permParams = $esAdmin ? [] : [':perm_dep_id' => (int)$usuario['dependencia_id']];

        // Contadores generales
        $stmtTotales = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_general,
                SUM(CASE WHEN d.deleted_at IS NULL AND d.estado_documental = 'vigente' THEN 1 ELSE 0 END) AS total_vigentes,
                SUM(CASE WHEN d.deleted_at IS NULL AND d.estado_proceso = 'verificado' THEN 1 ELSE 0 END) AS total_verificados,
                SUM(CASE WHEN d.deleted_at IS NULL AND d.estado_proceso IN ('pendiente', 'procesando') THEN 1 ELSE 0 END) AS total_pendientes,
                SUM(CASE WHEN d.deleted_at IS NULL AND d.estado_proceso = 'procesado_ia' THEN 1 ELSE 0 END) AS total_procesados_ia,
                SUM(CASE WHEN d.deleted_at IS NOT NULL OR d.estado_documental = 'anulado' THEN 1 ELSE 0 END) AS total_anulados
             FROM documentos d
             WHERE $permWhere"
        );
        $stmtTotales->execute($permParams);
        $totales = $stmtTotales->fetch() ?: [];

        // Conteo por categoría (conserva categorías vacías mediante LEFT JOIN)
        $catJoinPerm = $esAdmin
            ? 'd.categoria_id = c.id AND d.deleted_at IS NULL'
            : "d.categoria_id = c.id AND d.deleted_at IS NULL AND (d.nivel_confidencialidad = 'publico' OR d.dependencia_id = :perm_dep_id)";

        $stmtCat = $this->pdo->prepare(
            "SELECT c.id, c.nombre AS categoria, COUNT(d.id) AS cantidad
             FROM categorias c
             LEFT JOIN documentos d ON $catJoinPerm
             WHERE c.activo = 1
             GROUP BY c.id, c.nombre
             ORDER BY cantidad DESC, c.nombre ASC"
        );
        $stmtCat->execute($permParams);
        $porCategoria = $stmtCat->fetchAll();

        // Conteo por día (últimos 14 días con actividad)
        $stmtDia = $this->pdo->prepare(
            "SELECT DATE(d.created_at) AS fecha, COUNT(*) AS cantidad
             FROM documentos d
             WHERE d.deleted_at IS NULL AND $permWhere
             GROUP BY DATE(d.created_at)
             ORDER BY fecha DESC
             LIMIT 14"
        );
        $stmtDia->execute($permParams);
        $porDia = array_reverse($stmtDia->fetchAll());

        // Conteo por nivel de confidencialidad
        $stmtNivel = $this->pdo->prepare(
            "SELECT d.nivel_confidencialidad AS nivel, COUNT(*) AS cantidad
             FROM documentos d
             WHERE d.deleted_at IS NULL AND $permWhere
             GROUP BY d.nivel_confidencialidad"
        );
        $stmtNivel->execute($permParams);
        $porNivel = $stmtNivel->fetchAll();

        return [
            'totales' => [
                'general'      => (int)($totales['total_general'] ?? 0),
                'vigentes'     => (int)($totales['total_vigentes'] ?? 0),
                'verificados'  => (int)($totales['total_verificados'] ?? 0),
                'pendientes'   => (int)($totales['total_pendientes'] ?? 0),
                'procesados_ia' => (int)($totales['total_procesados_ia'] ?? 0),
                'anulados'     => (int)($totales['total_anulados'] ?? 0),
            ],
            'por_categoria'       => $porCategoria,
            'por_dia'             => $porDia,
            'por_confidencialidad' => $porNivel,
        ];
    }
}
