<?php
declare(strict_types=1);

/**
 * Middleware de autenticación, manejo de sesiones y control de acceso 3D.
 * DocuFlow AI - Backend Sprint 1
 *
 * Dimensiones de seguridad:
 *  1. Rol (ADMIN, OPERADOR, CONSULTOR)
 *  2. Nivel de confidencialidad (publico, interno, confidencial)
 *  3. Dependencia (dependencia_id)
 */
class Auth
{
    public const SESSION_TIMEOUT = 900; // 15 minutos en segundos
    public const REGENERATE_INTERVAL = 300; // Regeneración periódica cada 5 minutos

    public const ROL_ADMIN     = 'ADMIN';
    public const ROL_OPERADOR  = 'OPERADOR';
    public const ROL_CONSULTOR = 'CONSULTOR';

    /**
     * Inicia la sesión PHP con parámetros seguros de cookie.
     */
    public static function iniciarSesionSegura(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');

        // Garantizar un directorio escribible para las sesiones
        $savePath = session_save_path();
        if ($savePath === '' || !is_dir($savePath) || !is_writable($savePath)) {
            $fallbackDir = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'docuflow_sessions';
            if (!is_dir($fallbackDir)) {
                @mkdir($fallbackDir, 0700, true);
            }
            if (is_dir($fallbackDir) && is_writable($fallbackDir)) {
                session_save_path($fallbackDir);
            }
        }

        $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $esHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    /**
     * Crea una sesión autenticada regenerando el ID de sesión para prevenir fijación.
     */
    public static function crearSesionUsuario(array $usuario): void
    {
        self::iniciarSesionSegura();
        session_regenerate_id(true);

        $ahora = time();
        $_SESSION = [
            'usuario_id'        => (int)$usuario['id'],
            'nombre'            => (string)$usuario['nombre'],
            'email'             => (string)$usuario['email'],
            'rol_id'            => (int)$usuario['rol_id'],
            'rol'               => strtoupper((string)$usuario['rol_codigo']),
            'rol_nombre'        => (string)$usuario['rol_nombre'],
            'dependencia_id'    => (int)$usuario['dependencia_id'],
            'dependencia'       => (string)$usuario['dependencia_nombre'],
            'ultimo_acceso'     => $ahora,
            'ultima_regeneracion' => $ahora,
            'creado_en'         => $ahora,
        ];
    }

    /**
     * Destruye completamente la sesión del servidor y caduca la cookie en el cliente.
     */
    public static function destruirSesion(): void
    {
        self::iniciarSesionSegura();

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'] ?? '/',
                    'domain'   => $params['domain'] ?? '',
                    'secure'   => (bool)($params['secure'] ?? false),
                    'httponly' => (bool)($params['httponly'] ?? true),
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        session_destroy();
    }

    /**
     * Verifica si existe una sesión activa y no expirada por inactividad (15 min).
     *
     * @param bool $responderError Si es true, devuelve HTTP 401 JSON y detiene la ejecución.
     * @return array<string, mixed>|null Datos del usuario autenticado o null.
     */
    public static function verificarSesion(bool $responderError = true): ?array
    {
        self::iniciarSesionSegura();

        if (empty($_SESSION['usuario_id']) || empty($_SESSION['rol'])) {
            if ($responderError) {
                self::jsonResponse([
                    'ok'    => false,
                    'error' => 'Acceso no autorizado. Debe iniciar sesión.',
                ], 401);
            }
            return null;
        }

        $ahora = time();
        $ultimoAcceso = (int)($_SESSION['ultimo_acceso'] ?? 0);

        if ($ultimoAcceso === 0 || ($ahora - $ultimoAcceso) > self::SESSION_TIMEOUT) {
            self::destruirSesion();
            if ($responderError) {
                self::jsonResponse([
                    'ok'    => false,
                    'error' => 'La sesión expiró por inactividad (15 minutos). Inicie sesión nuevamente.',
                ], 401);
            }
            return null;
        }

        // Regeneración periódica del ID de sesión durante uso prolongado
        $ultimaRegeneracion = (int)($_SESSION['ultima_regeneracion'] ?? $ahora);
        if (($ahora - $ultimaRegeneracion) >= self::REGENERATE_INTERVAL) {
            session_regenerate_id(true);
            $_SESSION['ultima_regeneracion'] = $ahora;
        }

        $_SESSION['ultimo_acceso'] = $ahora;

        return [
            'id'             => (int)$_SESSION['usuario_id'],
            'nombre'         => (string)$_SESSION['nombre'],
            'email'          => (string)$_SESSION['email'],
            'rol_id'         => (int)$_SESSION['rol_id'],
            'rol'            => (string)$_SESSION['rol'],
            'rol_nombre'     => (string)$_SESSION['rol_nombre'],
            'dependencia_id' => (int)$_SESSION['dependencia_id'],
            'dependencia'    => (string)$_SESSION['dependencia'],
            'ultimo_acceso'  => $ahora,
        ];
    }

    /**
     * Exige que exista una sesión autenticada válida (HTTP 401 si no).
     *
     * @return array<string, mixed>
     */
    public static function requireAuth(): array
    {
        $usuario = self::verificarSesion(true);
        return $usuario;
    }

    /**
     * Dimensión 1: Valida que el usuario autenticado tenga uno de los roles permitidos.
     * Responde 401 si no hay sesión o 403 si el rol no está autorizado.
     *
     * @param string[] $rolesPermitidos
     * @return array<string, mixed>
     */
    public static function requireRole(array $rolesPermitidos): array
    {
        $usuario = self::requireAuth();
        $rolesNormalizados = array_map('strtoupper', $rolesPermitidos);

        if (!in_array($usuario['rol'], $rolesNormalizados, true)) {
            self::jsonResponse([
                'ok'    => false,
                'error' => 'Acceso denegado. Su rol no tiene permisos para esta operación.',
            ], 403);
        }

        return $usuario;
    }

    /**
     * Validación de seguridad en 3 dimensiones (Rol × Confidencialidad × Dependencia):
     * - ADMIN: acceso total.
     * - OPERADOR y CONSULTOR: ven documentos 'publico' o los de su propia dependencia_id;
     *   cualquier documento 'confidencial' (o 'interno') de otra dependencia es denegado.
     *
     * @param array<string, mixed> $usuario
     * @param array<string, mixed> $documento Debe incluir 'nivel_confidencialidad' y 'dependencia_id'.
     */
    public static function canAccessDocument(array $usuario, array $documento): bool
    {
        $rol = strtoupper((string)($usuario['rol'] ?? ''));

        if ($rol === self::ROL_ADMIN) {
            return true;
        }

        if (!in_array($rol, [self::ROL_OPERADOR, self::ROL_CONSULTOR], true)) {
            return false;
        }

        $nivel = strtolower((string)($documento['nivel_confidencialidad'] ?? 'interno'));
        $docDependenciaId = (int)($documento['dependencia_id'] ?? 0);
        $userDependenciaId = (int)($usuario['dependencia_id'] ?? 0);

        if ($nivel === 'publico') {
            return true;
        }

        if ($docDependenciaId > 0 && $docDependenciaId === $userDependenciaId) {
            return true;
        }

        return false;
    }

    /**
     * Registra un evento en la tabla auditoria_acciones.
     *
     * @param array<string, mixed> $detalles
     */
    public static function registrarAuditoria(
        PDO $pdo,
        ?int $usuarioId,
        ?int $documentoId,
        string $accion,
        array $detalles = []
    ): void {
        $stmt = $pdo->prepare(
            'INSERT INTO auditoria_acciones (usuario_id, documento_id, accion, detalles_json, direccion_ip)
             VALUES (:usuario_id, :documento_id, :accion, :detalles_json, :direccion_ip)'
        );

        $stmt->execute([
            ':usuario_id'    => $usuarioId,
            ':documento_id'  => $documentoId,
            ':accion'        => substr($accion, 0, 80),
            ':detalles_json' => !empty($detalles) ? json_encode($detalles, JSON_UNESCAPED_UNICODE) : null,
            ':direccion_ip'  => self::obtenerIpCliente(),
        ]);
    }

    /**
     * Obtiene la IP del cliente de forma segura.
     */
    public static function obtenerIpCliente(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        return substr((string)$ip, 0, 45);
    }

    /**
     * Envía una respuesta JSON estandarizada y finaliza el script.
     *
     * @param array<string, mixed> $payload
     */
    public static function jsonResponse(array $payload, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
