<?php
/**
 * Capa de Datos — Configuración y Conexión PDO Segura (Singleton)
 * DocuFlow AI | PHP 8 Nativo + MySQL (Laragon)
 */

if (!defined('DB_HOST'))    define('DB_HOST', '127.0.0.1');
if (!defined('DB_PORT'))    define('DB_PORT', 3306);
if (!defined('DB_NAME'))    define('DB_NAME', 'docuflow_db');
if (!defined('DB_USER'))    define('DB_USER', 'root');
if (!defined('DB_PASS'))    define('DB_PASS', '');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

class Conexion {
    private static ?PDO $instancia = null;

    /**
     * Obtiene la instancia PDO configurada con utf8mb4, excepciones y prepared statements reales.
     */
    public static function conectar(bool $incluirDb = true): PDO {
        if (self::$instancia !== null && $incluirDb) {
            return self::$instancia;
        }

        try {
            $dsn = sprintf('mysql:host=%s;port=%d;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
            if ($incluirDb && !empty(DB_NAME)) {
                $dsn .= ';dbname=' . DB_NAME;
            }

            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES '" . DB_CHARSET . "'"
            ]);

            if ($incluirDb) {
                self::$instancia = $pdo;
            }
            return $pdo;
        } catch (PDOException $e) {
            error_log('Error de conexión PDO (config/Conexion.php): ' . $e->getMessage());
            throw $e;
        }
    }

    public static function desconectar(): void {
        self::$instancia = null;
    }
}
