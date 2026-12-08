<?php
/**
 * Modelo Catalogo — Acceso a datos PDO para dependencias, tipos_documento y categorias.
 */

require_once __DIR__ . '/../config/Conexion.php';

class CatalogoModel {
    private PDO $pdo;

    private const TABLAS = [
        'dependencias'    => ['tabla' => 'dependencias',    'tiene_desc' => true],
        'tipos_documento' => ['tabla' => 'tipos_documento', 'tiene_desc' => false],
        'categorias'      => ['tabla' => 'categorias',      'tiene_desc' => false]
    ];

    public function __construct(?PDO $pdo = null) {
        $this->pdo = $pdo ?? Conexion::conectar();
    }

    public static function esCatalogoValido(string $catalogo): bool {
        return isset(self::TABLAS[$catalogo]);
    }

    public function obtenerTodos(bool $soloActivos = false): array {
        $where = $soloActivos ? "WHERE activo = 1" : "";
        return [
            'dependencias'    => $this->pdo->query("SELECT id, nombre, descripcion, activo FROM dependencias {$where} ORDER BY nombre ASC")->fetchAll(),
            'tipos_documento' => $this->pdo->query("SELECT id, nombre, activo FROM tipos_documento {$where} ORDER BY nombre ASC")->fetchAll(),
            'categorias'      => $this->pdo->query("SELECT id, nombre, activo FROM categorias {$where} ORDER BY nombre ASC")->fetchAll()
        ];
    }

    public function buscarPorId(string $catalogo, int $id): ?array {
        $tabla = self::TABLAS[$catalogo]['tabla'];
        $stmt = $this->pdo->prepare("SELECT id, nombre, activo FROM `{$tabla}` WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function existeNombre(string $catalogo, string $nombre): bool {
        $tabla = self::TABLAS[$catalogo]['tabla'];
        $stmt = $this->pdo->prepare("SELECT id FROM `{$tabla}` WHERE nombre = :nombre LIMIT 1");
        $stmt->execute(['nombre' => $nombre]);
        return (bool)$stmt->fetch();
    }

    public function crear(string $catalogo, string $nombre, string $descripcion = ''): int {
        $meta = self::TABLAS[$catalogo];
        $tabla = $meta['tabla'];
        if ($meta['tiene_desc']) {
            $stmt = $this->pdo->prepare("INSERT INTO `{$tabla}` (nombre, descripcion, activo) VALUES (:nombre, :desc, 1)");
            $stmt->execute(['nombre' => $nombre, 'desc' => $descripcion !== '' ? $descripcion : null]);
        } else {
            $stmt = $this->pdo->prepare("INSERT INTO `{$tabla}` (nombre, activo) VALUES (:nombre, 1)");
            $stmt->execute(['nombre' => $nombre]);
        }
        return (int)$this->pdo->lastInsertId();
    }

    public function cambiarEstado(string $catalogo, int $id, int $activo): bool {
        $tabla = self::TABLAS[$catalogo]['tabla'];
        $stmt = $this->pdo->prepare("UPDATE `{$tabla}` SET activo = :activo WHERE id = :id");
        return $stmt->execute(['activo' => $activo, 'id' => $id]);
    }
}
