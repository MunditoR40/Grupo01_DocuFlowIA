<?php
declare(strict_types=1);

/**
 * Conexión POO segura a MySQL mediante PDO.
 * DocuFlow AI - Backend Sprint 1
 */
class Conexion
{
    private static ?PDO $instancia = null;

    private string $host;
    private int $port;
    private string $dbName;
    private string $user;
    private string $pass;
    private string $charset;

    private function __construct()
    {
        $this->host    = getenv('DB_HOST') ?: '127.0.0.1';
        $this->port    = (int)(getenv('DB_PORT') ?: 3306);
        $this->dbName  = getenv('DB_NAME') ?: 'docuflow_db';
        $this->user    = getenv('DB_USER') ?: 'root';
        $this->pass    = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';
        $this->charset = 'utf8mb4';
    }

    private function __clone()
    {
    }

    /**
     * Devuelve la instancia singleton de PDO lista para usar.
     * Nunca expone detalles internos de MySQL al cliente.
     *
     * @throws RuntimeException Si falla la conexión a la base de datos.
     */
    public static function obtenerConexion(): PDO
    {
        if (self::$instancia instanceof PDO) {
            return self::$instancia;
        }

        $config = new self();
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config->host,
            $config->port,
            $config->dbName,
            $config->charset
        );

        $opciones = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, $config->user, $config->pass, $opciones);
            $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
            self::$instancia = $pdo;
            return self::$instancia;
        } catch (PDOException $e) {
            error_log('[DocuFlow][Conexion] Error de conexión MySQL: ' . $e->getMessage());
            throw new RuntimeException('Error interno de conexión con el servidor de datos.', 500);
        }
    }

    /**
     * Libera la conexión PDO actual.
     */
    public static function cerrar(): void
    {
        self::$instancia = null;
    }
}
