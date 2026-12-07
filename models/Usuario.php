<?php
/**
 * Modelo Usuario — Acceso a datos PDO para tablas usuarios y roles.
 */

require_once __DIR__ . '/../config/Conexion.php';

class UsuarioModel {
    private PDO $pdo;

    public function __construct(?PDO $pdo = null) {
        $this->pdo = $pdo ?? Conexion::conectar();
    }

    public function buscarPorEmail(string $email): ?array {
        $stmt = $this->pdo->prepare("
            SELECT u.id, u.nombre, u.email, u.password, u.activo,
                   u.rol_id, u.dependencia_id,
                   r.codigo AS rol_codigo, r.nombre AS rol_nombre,
                   d.nombre AS dependencia_nombre
            FROM usuarios u
            JOIN roles r ON r.id = u.rol_id
            JOIN dependencias d ON d.id = u.dependencia_id
            WHERE u.email = :email
            LIMIT 1
        ");
        $stmt->execute(['email' => $email]);
        return $stmt->fetch() ?: null;
    }

    public function buscarPorId(int $id): ?array {
        $stmt = $this->pdo->prepare("SELECT id, nombre, email, rol_id, dependencia_id, activo FROM usuarios WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function existeEmail(string $email, ?int $excluirId = null): bool {
        if ($excluirId !== null) {
            $stmt = $this->pdo->prepare("SELECT id FROM usuarios WHERE email = :email AND id <> :id LIMIT 1");
            $stmt->execute(['email' => $email, 'id' => $excluirId]);
        } else {
            $stmt = $this->pdo->prepare("SELECT id FROM usuarios WHERE email = :email LIMIT 1");
            $stmt->execute(['email' => $email]);
        }
        return (bool)$stmt->fetch();
    }

    public function listarTodos(): array {
        $sql = "SELECT u.id, u.nombre, u.email, u.activo,
                       u.rol_id, u.dependencia_id,
                       r.codigo AS rol_codigo, r.nombre AS rol_nombre,
                       d.nombre AS dependencia_nombre,
                       u.created_at
                FROM usuarios u
                JOIN roles r ON r.id = u.rol_id
                JOIN dependencias d ON d.id = u.dependencia_id
                ORDER BY u.id ASC";
        return $this->pdo->query($sql)->fetchAll();
    }

    public function listarRoles(): array {
        return $this->pdo->query("SELECT id, codigo, nombre, descripcion FROM roles ORDER BY id ASC")->fetchAll();
    }

    public function crear(string $nombre, string $email, string $passwordHash, int $rolId, int $dependenciaId): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO usuarios (rol_id, dependencia_id, nombre, email, password, activo)
            VALUES (:rol_id, :dep_id, :nombre, :email, :password, 1)
        ");
        $stmt->execute([
            'rol_id'   => $rolId,
            'dep_id'   => $dependenciaId,
            'nombre'   => $nombre,
            'email'    => $email,
            'password' => $passwordHash
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function actualizar(int $id, string $nombre, string $email, int $rolId, int $dependenciaId, ?string $passwordHash = null): bool {
        if ($passwordHash !== null) {
            $stmt = $this->pdo->prepare("
                UPDATE usuarios
                SET nombre = :nombre, email = :email, rol_id = :rol_id, dependencia_id = :dep_id, password = :password
                WHERE id = :id
            ");
            return $stmt->execute([
                'nombre'   => $nombre,
                'email'    => $email,
                'rol_id'   => $rolId,
                'dep_id'   => $dependenciaId,
                'password' => $passwordHash,
                'id'       => $id
            ]);
        }
        $stmt = $this->pdo->prepare("
            UPDATE usuarios
            SET nombre = :nombre, email = :email, rol_id = :rol_id, dependencia_id = :dep_id
            WHERE id = :id
        ");
        return $stmt->execute([
            'nombre' => $nombre,
            'email'  => $email,
            'rol_id' => $rolId,
            'dep_id' => $dependenciaId,
            'id'     => $id
        ]);
    }

    public function cambiarEstado(int $id, int $activo): bool {
        $stmt = $this->pdo->prepare("UPDATE usuarios SET activo = :activo WHERE id = :id");
        return $stmt->execute(['activo' => $activo, 'id' => $id]);
    }
}
