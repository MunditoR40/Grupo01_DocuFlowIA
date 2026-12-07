<?php
declare(strict_types=1);

/**
 * Modelo de Auditoría (inserción inmutable y lectura filtrada de logs).
 * DocuFlow AI - Backend Sprint 1
 */
class AuditoriaModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Registra un evento inmutable en auditoria_acciones.
     *
     * @param array<string, mixed> $detalles
     */
    public function registrar(
        ?int $usuarioId,
        ?int $documentoId,
        string $accion,
        array $detalles = [],
        ?string $ip = null
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO auditoria_acciones (usuario_id, documento_id, accion, detalles_json, direccion_ip)
             VALUES (:usuario_id, :documento_id, :accion, :detalles_json, :direccion_ip)'
        );
        $stmt->execute([
            ':usuario_id'    => $usuarioId,
            ':documento_id'  => $documentoId,
            ':accion'        => substr($accion, 0, 80),
            ':detalles_json' => !empty($detalles) ? json_encode($detalles, JSON_UNESCAPED_UNICODE) : null,
            ':direccion_ip'  => substr((string)($ip ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1')), 0, 45),
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Lista logs reales filtrables por acción, fecha (o rango), documento_id o usuario_id.
     *
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function listar(array $filtros = []): array
    {
        $where = [];
        $params = [];

        if (!empty($filtros['accion'])) {
            $where[] = 'a.accion = :accion';
            $params[':accion'] = (string)$filtros['accion'];
        }

        if (!empty($filtros['documento_id'])) {
            $where[] = 'a.documento_id = :documento_id';
            $params[':documento_id'] = (int)$filtros['documento_id'];
        }

        if (!empty($filtros['usuario_id'])) {
            $where[] = 'a.usuario_id = :usuario_id';
            $params[':usuario_id'] = (int)$filtros['usuario_id'];
        }

        if (!empty($filtros['fecha'])) {
            $where[] = 'DATE(a.created_at) = :fecha';
            $params[':fecha'] = (string)$filtros['fecha'];
        } else {
            if (!empty($filtros['fecha_desde'])) {
                $where[] = 'DATE(a.created_at) >= :fecha_desde';
                $params[':fecha_desde'] = (string)$filtros['fecha_desde'];
            }
            if (!empty($filtros['fecha_hasta'])) {
                $where[] = 'DATE(a.created_at) <= :fecha_hasta';
                $params[':fecha_hasta'] = (string)$filtros['fecha_hasta'];
            }
        }

        if (!empty($filtros['dependencia_id'])) {
            $where[] = '(d.dependencia_id = :dep_doc OR u.dependencia_id = :dep_user)';
            $params[':dep_doc'] = (int)$filtros['dependencia_id'];
            $params[':dep_user'] = (int)$filtros['dependencia_id'];
        }

        $page = max(1, (int)($filtros['page'] ?? 1));
        $perPage = min(100, max(1, (int)($filtros['per_page'] ?? 25)));
        $offset = ($page - 1) * $perPage;

        $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM auditoria_acciones a
             LEFT JOIN usuarios u ON u.id = a.usuario_id
             LEFT JOIN documentos d ON d.id = a.documento_id
             $whereSql"
        );
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "SELECT a.id, a.usuario_id, u.nombre AS usuario, u.email AS usuario_email,
                       r.codigo AS usuario_rol,
                       a.documento_id, d.codigo_doc, d.nombre_original,
                       a.accion, a.detalles_json, a.direccion_ip, a.created_at
                FROM auditoria_acciones a
                LEFT JOIN usuarios u ON u.id = a.usuario_id
                LEFT JOIN roles r ON r.id = u.rol_id
                LEFT JOIN documentos d ON d.id = a.documento_id
                $whereSql
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['detalles'] = $row['detalles_json'] !== null
                ? json_decode((string)$row['detalles_json'], true)
                : null;
            unset($row['detalles_json']);
        }
        unset($row);

        return [
            'logs'       => $rows,
            'paginacion' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => (int)ceil($total / $perPage),
            ],
        ];
    }
}
