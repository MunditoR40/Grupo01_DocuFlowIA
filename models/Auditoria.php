<?php
/**
 * Modelo Auditoria — Inserción inmutable y consulta filtrada de auditoria_acciones.
 */

require_once __DIR__ . '/../config/Conexion.php';

class AuditoriaModel {
    private PDO $pdo;

    public function __construct(?PDO $pdo = null) {
        $this->pdo = $pdo ?? Conexion::conectar();
    }

    public function registrar(?int $usuarioId, ?int $documentoId, string $accion, array $detalles = [], ?string $ip = null): bool {
        $stmt = $this->pdo->prepare("
            INSERT INTO auditoria_acciones (usuario_id, documento_id, accion, detalles_json, direccion_ip)
            VALUES (:usuario_id, :documento_id, :accion, :detalles, :ip)
        ");
        return $stmt->execute([
            'usuario_id'   => $usuarioId,
            'documento_id' => $documentoId,
            'accion'       => $accion,
            'detalles'     => !empty($detalles) ? json_encode($detalles, JSON_UNESCAPED_UNICODE) : null,
            'ip'           => $ip ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1')
        ]);
    }

    public function listarFiltrado(string $whereSql, array $params, int $limite = 100): array {
        $stmt = $this->pdo->prepare("
            SELECT
                a.id, a.usuario_id, a.documento_id, a.accion, a.detalles_json,
                a.direccion_ip, a.created_at,
                COALESCE(u.nombre, 'Sistema Automático') AS usuario_nombre,
                COALESCE(u.email, 'sistema@docuflow.ai') AS usuario_email,
                u.dependencia_id AS usuario_dependencia_id,
                d.codigo_doc, d.nombre_original,
                d.dependencia_id AS documento_dependencia_id
            FROM auditoria_acciones a
            LEFT JOIN usuarios u ON u.id = a.usuario_id
            LEFT JOIN documentos d ON d.id = a.documento_id
            WHERE {$whereSql}
            ORDER BY a.id DESC
            LIMIT {$limite}
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
