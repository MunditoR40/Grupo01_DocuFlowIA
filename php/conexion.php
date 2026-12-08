<?php
/**
 * Puente de compatibilidad — delega la conexión PDO a config/Conexion.php (Capa de Datos)
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../config/Conexion.php';

class Database {
    public static function conectar(bool $incluirDb = true): PDO {
        return Conexion::conectar($incluirDb);
    }

    public static function desconectar(): void {
        Conexion::desconectar();
    }
}

try {
    $pdo = Database::conectar();
} catch (PDOException $e) {
    $pdo = null;
    $errorConexion = $e->getMessage();
}
