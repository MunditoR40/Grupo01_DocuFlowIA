<?php
declare(strict_types=1);

/**
 * Modelo de Usuarios y Roles (PDO con sentencias preparadas).
 * DocuFlow AI - Backend Sprint 1
 */
class UsuarioModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Lista usuarios con su rol y dependencia, con filtros opcionales.
     *
     * @param array<string, mixed> $filtros
     * @return array<int, array<string, mixed>>
     */
    public function listar(array $filtros = []): array
    {
        $where = [];
        $params = [];

        if (!empty($filtros['q'])) {
            $like = '%' . trim((string)$filtros['q']) . '%';
            $where[] = '(u.nombre LIKE :q1 OR u.email LIKE :q2)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }

        if (isset($filtros['rol_id']) && $filtros['rol_id'] !== '' && $filtros['rol_id'] !== null) {
            $where[] = 'u.rol_id = :rol_id';
            $params[':rol_id'] = (int)$filtros['rol_id'];
        }

        if (isset($filtros['dependencia_id']) && $filtros['dependencia_id'] !== '' && $filtros['dependencia_id'] !== null) {
            $where[] = 'u.dependencia_id = :dependencia_id';
            $params[':dependencia_id'] = (int)$filtros['dependencia_id'];
        }

        if (isset($filtros['activo']) && $filtros['activo'] !== '' && $filtros['activo'] !== null) {
            $where[] = 'u.activo = :activo';
            $params[':activo'] = (int)$filtros['activo'] ? 1 : 0;
        }

        $sql = 'SELECT u.id, u.rol_id, r.codigo AS rol_codigo, r.nombre AS rol_nombre,
                       u.dependencia_id, d.nombre AS dependencia_nombre,
                       u.nombre, u.email, u.activo, u.created_at, u.updated_at
                FROM usuarios u
                INNER JOIN roles r ON r.id = u.rol_id
                INNER JOIN dependencias d ON d.id = u.dependencia_id';

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY u.id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Obtiene un usuario por su ID (sin exponer password).
     *
     * @return array<string, mixed>|null
     */
    public function obtenerPorId(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.rol_id, r.codigo AS rol_codigo, r.nombre AS rol_nombre,
                    u.dependencia_id, d.nombre AS dependencia_nombre,
                    u.nombre, u.email, u.activo, u.created_at, u.updated_at
             FROM usuarios u
             INNER JOIN roles r ON r.id = u.rol_id
             INNER JOIN dependencias d ON d.id = u.dependencia_id
             WHERE u.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Verifica si ya existe un usuario con el mismo email (excluyendo opcionalmente un ID).
     */
    public function existeEmail(string $email, ?int $excluirId = null): bool
    {
        if ($excluirId !== null) {
            $stmt = $this->pdo->prepare('SELECT id FROM usuarios WHERE email = :email AND id <> :id LIMIT 1');
            $stmt->execute([':email' => $email, ':id' => $excluirId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT id FROM usuarios WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $email]);
        }
        return (bool)$stmt->fetch();
    }

    /**
     * Crea un nuevo usuario con contraseña hasheada mediante password_hash().
     *
     * @param array<string, mixed> $datos
     */
    public function crear(array $datos): int
    {
        $hash = password_hash((string)$datos['password'], PASSWORD_BCRYPT);

        $stmt = $this->pdo->prepare(
            'INSERT INTO usuarios (rol_id, dependencia_id, nombre, email, password, activo)
             VALUES (:rol_id, :dependencia_id, :nombre, :email, :password, :activo)'
        );
        $stmt->execute([
            ':rol_id'         => (int)$datos['rol_id'],
            ':dependencia_id' => (int)$datos['dependencia_id'],
            ':nombre'         => (string)$datos['nombre'],
            ':email'          => (string)$datos['email'],
            ':password'       => $hash,
            ':activo'         => isset($datos['activo']) ? ((int)$datos['activo'] ? 1 : 0) : 1,
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Actualiza datos de un usuario (si se envía password no vacía, la re-hashea).
     *
     * @param array<string, mixed> $datos
     */
    public function actualizar(int $id, array $datos): bool
    {
        $campos = [];
        $params = [':id' => $id];

        if (isset($datos['rol_id'])) {
            $campos[] = 'rol_id = :rol_id';
            $params[':rol_id'] = (int)$datos['rol_id'];
        }
        if (isset($datos['dependencia_id'])) {
            $campos[] = 'dependencia_id = :dependencia_id';
            $params[':dependencia_id'] = (int)$datos['dependencia_id'];
        }
        if (isset($datos['nombre'])) {
            $campos[] = 'nombre = :nombre';
            $params[':nombre'] = (string)$datos['nombre'];
        }
        if (isset($datos['email'])) {
            $campos[] = 'email = :email';
            $params[':email'] = (string)$datos['email'];
        }
        if (isset($datos['activo'])) {
            $campos[] = 'activo = :activo';
            $params[':activo'] = (int)$datos['activo'] ? 1 : 0;
        }
        if (!empty($datos['password'])) {
            $campos[] = 'password = :password';
            $params[':password'] = password_hash((string)$datos['password'], PASSWORD_BCRYPT);
        }

        if (empty($campos)) {
            return false;
        }

        $sql = 'UPDATE usuarios SET ' . implode(', ', $campos) . ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Activa o desactiva un usuario sin borrado físico.
     */
    public function cambiarEstado(int $id, bool $activo): bool
    {
        $stmt = $this->pdo->prepare('UPDATE usuarios SET activo = :activo WHERE id = :id');
        return $stmt->execute([
            ':activo' => $activo ? 1 : 0,
            ':id'     => $id,
        ]);
    }

    /**
     * Lista todos los roles disponibles.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarRoles(): array
    {
        return $this->pdo->query('SELECT id, codigo, nombre, descripcion FROM roles ORDER BY id ASC')->fetchAll();
    }
}
