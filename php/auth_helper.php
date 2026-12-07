<?php
/**
 * DocuFlow AI — Helper de Autenticación, Sesiones Seguras y Control 3D (Rol / Dependencia / Confidencialidad)
 * Alineado al esquema definitivo de 11 tablas (database/docuflow_db.sql) con 3 roles: ADMIN, OPERADOR, CONSULTOR.
 */

require_once __DIR__ . '/conexion.php';

class Auth {
    private const TIEMPO_EXPIRACION_SEGUNDOS = 900; // 15 minutos de inactividad

    /**
     * Matriz de permisos funcionales por rol (sin tabla intermedia rol_permiso).
     */
    private const PERMISOS_POR_ROL = [
        'ADMIN' => [
            'USUARIOS_GESTIONAR',
            'CATALOGOS_GESTIONAR',
            'DOCUMENTOS_REGISTRAR',
            'DOCUMENTOS_EDITAR',
            'DOCUMENTOS_ANULAR',
            'DOCUMENTOS_RESTAURAR',
            'DOCUMENTOS_BUSCAR',
            'DOCUMENTOS_DESCARGAR',
            'RAG_CONSULTAR',
            'AUDITORIA_CONSULTAR',
            'ESTADISTICAS_VER',
        ],
        'OPERADOR' => [
            'DOCUMENTOS_REGISTRAR',
            'DOCUMENTOS_EDITAR',
            'DOCUMENTOS_ANULAR',
            'DOCUMENTOS_BUSCAR',
            'DOCUMENTOS_DESCARGAR',
            'RAG_CONSULTAR',
            'AUDITORIA_CONSULTAR',
            'ESTADISTICAS_VER',
        ],
        'CONSULTOR' => [
            'DOCUMENTOS_BUSCAR',
            'DOCUMENTOS_DESCARGAR',
            'RAG_CONSULTAR',
            'ESTADISTICAS_VER',
        ],
    ];

    /**
     * Inicia una sesión PHP segura con flags HttpOnly y SameSite=Lax.
     */
    public static function iniciarSesion(): void {
        if (session_status() === PHP_SESSION_NONE) {
            ini_set('session.cookie_httponly', '1');
            ini_set('session.cookie_samesite', 'Lax');
            ini_set('session.use_only_cookies', '1');

            if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
                ini_set('session.cookie_secure', '1');
            }

            // Fallback seguro si session.save_path (ej. C:\xampp\tmp) no es escribible
            $savePath = session_save_path();
            if (empty($savePath) || !is_dir($savePath) || !is_writable($savePath)) {
                session_save_path(sys_get_temp_dir());
            }

            session_start();
        }

        // Control de expiración por inactividad (15 minutos)
        if (isset($_SESSION['ultimo_acceso'])) {
            if ((time() - $_SESSION['ultimo_acceso']) > self::TIEMPO_EXPIRACION_SEGUNDOS) {
                self::cerrarSesion();
                return;
            }
        }
        $_SESSION['ultimo_acceso'] = time();
    }

    /**
     * Devuelve el usuario actualmente autenticado o null.
     */
    public static function usuario(): ?array {
        self::iniciarSesion();
        return $_SESSION['usuario'] ?? null;
    }

    /**
     * Verifica si hay una sesión activa.
     */
    public static function estaAutenticado(): bool {
        return self::usuario() !== null;
    }

    /**
     * Obtiene el ID del usuario en sesión o null.
     */
    public static function usuarioId(): ?int {
        $u = self::usuario();
        return $u ? (int)$u['id'] : null;
    }

    /**
     * Devuelve los permisos asociados al código de rol (ADMIN, OPERADOR, CONSULTOR).
     */
    public static function permisosParaRol(string $rolCodigo): array {
        $codigo = strtoupper(trim($rolCodigo));
        return self::PERMISOS_POR_ROL[$codigo] ?? [];
    }

    /**
     * Establece los datos del usuario en la sesión PHP y regenera el ID de sesión.
     */
    public static function establecerUsuario(array $datosUsuario, array $permisos = []): void {
        self::iniciarSesion();
        session_regenerate_id(true);

        $rolCodigo = strtoupper(trim($datosUsuario['rol_codigo'] ?? ''));
        $listaPermisos = !empty($permisos) ? $permisos : self::permisosParaRol($rolCodigo);

        $_SESSION['usuario'] = [
            'id'                 => (int)$datosUsuario['id'],
            'nombre'             => $datosUsuario['nombre'],
            'email'              => $datosUsuario['email'],
            'rol_id'             => (int)$datosUsuario['rol_id'],
            'rol_codigo'         => $rolCodigo,
            'rol_nombre'         => $datosUsuario['rol_nombre'],
            'dependencia_id'     => (int)$datosUsuario['dependencia_id'],
            'dependencia_nombre' => $datosUsuario['dependencia_nombre'],
            'permisos'           => $listaPermisos
        ];
        $_SESSION['ultimo_acceso'] = time();
        self::obtenerCsrfToken();
    }

    /**
     * Cierra la sesión activa de forma segura.
     */
    public static function cerrarSesion(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
    }

    /**
     * Obtiene o genera un token CSRF seguro para la sesión actual.
     */
    public static function obtenerCsrfToken(): string {
        self::iniciarSesion();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Valida el token CSRF provisto contra la sesión.
     */
    public static function validarCsrfToken(?string $token): bool {
        self::iniciarSesion();
        if (empty($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }

    /**
     * Verifica si el usuario autenticado cuenta con un permiso específico.
     */
    public static function tienePermiso(string $codigoPermiso): bool {
        $u = self::usuario();
        if (!$u) {
            return false;
        }
        $permisos = $u['permisos'] ?? self::permisosParaRol($u['rol_codigo'] ?? '');
        return in_array($codigoPermiso, $permisos, true);
    }

    /**
     * Exige que el usuario esté autenticado. Si no, responde con 401 y termina.
     */
    public static function requerirAutenticacion(): array {
        $u = self::usuario();
        if (!$u) {
            http_response_code(401);
            echo json_encode([
                'ok'      => false,
                'status'  => 401,
                'message' => 'No autorizado. Debe iniciar sesión para realizar esta operación.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        return $u;
    }

    /**
     * Exige que el usuario tenga uno de los roles permitidos (ADMIN, OPERADOR, CONSULTOR).
     */
    public static function requireRole(array $rolesPermitidos): array {
        $u = self::requerirAutenticacion();
        $rol = strtoupper($u['rol_codigo'] ?? '');
        $permitidos = array_map('strtoupper', $rolesPermitidos);

        if (!in_array($rol, $permitidos, true)) {
            http_response_code(403);
            echo json_encode([
                'ok'      => false,
                'status'  => 403,
                'message' => "Acceso denegado. Su rol ({$rol}) no está autorizado para esta operación."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        return $u;
    }

    /**
     * Exige que el usuario posea un permiso determinado. Si no, responde con 403 y termina.
     */
    public static function requerirPermiso(string $codigoPermiso): array {
        $u = self::requerirAutenticacion();
        if (!self::tienePermiso($codigoPermiso)) {
            http_response_code(403);
            echo json_encode([
                'ok'      => false,
                'status'  => 403,
                'message' => "Acceso denegado. Su rol ({$u['rol_codigo']}) no tiene el permiso requerido: {$codigoPermiso}."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        return $u;
    }
}

/**
 * Servicio Centralizado de Autorización Documental en 3 Dimensiones (Rol / Dependencia / Confidencialidad)
 * - ADMIN: acceso total (incluye papelera y restauración).
 * - OPERADOR y CONSULTOR: acceden a documentos vigentes 'publico' o los de su propia dependencia_id;
 *   cualquier documento 'interno' o 'confidencial' de otra dependencia devuelve 403 Forbidden.
 */
class DocumentoPermisos {

    /**
     * Control 3D centralizado: verifica si el usuario puede acceder (ver/descargar) a un documento.
     */
    public static function canAccessDocument(array $usuario, array $doc): bool {
        $rol = strtoupper($usuario['rol_codigo'] ?? '');

        if ($rol === 'ADMIN') {
            return true;
        }

        // Documentos anulados o eliminados lógicamente solo son visibles para ADMIN (Papelera)
        if (($doc['estado_documental'] ?? 'vigente') === 'anulado' || !empty($doc['deleted_at'])) {
            return false;
        }

        $conf = strtolower($doc['nivel_confidencialidad'] ?? 'interno');
        $mismaDependencia = (int)($doc['dependencia_id'] ?? 0) === (int)($usuario['dependencia_id'] ?? -1);

        if ($rol === 'OPERADOR' || $rol === 'CONSULTOR') {
            return ($conf === 'publico') || $mismaDependencia;
        }

        return false;
    }

    public static function puedeConsultar(array $usuario, array $doc): bool {
        return self::canAccessDocument($usuario, $doc);
    }

    public static function puedeDescargar(array $usuario, array $doc): bool {
        if (!Auth::tienePermiso('DOCUMENTOS_DESCARGAR')) {
            return false;
        }
        return self::canAccessDocument($usuario, $doc);
    }

    public static function puedeRegistrar(array $usuario, ?int $dependenciaId = null): bool {
        if (!Auth::tienePermiso('DOCUMENTOS_REGISTRAR')) {
            return false;
        }
        $rol = strtoupper($usuario['rol_codigo'] ?? '');
        if ($rol === 'ADMIN') {
            return true;
        }
        if ($rol === 'OPERADOR') {
            if ($dependenciaId !== null && (int)$dependenciaId !== (int)$usuario['dependencia_id']) {
                return false;
            }
            return true;
        }
        return false;
    }

    public static function puedeEditar(array $usuario, array $doc): bool {
        if (!Auth::tienePermiso('DOCUMENTOS_EDITAR')) {
            return false;
        }
        $rol = strtoupper($usuario['rol_codigo'] ?? '');
        if ($rol === 'ADMIN') {
            return true;
        }
        if ($rol === 'OPERADOR') {
            return (int)$doc['dependencia_id'] === (int)$usuario['dependencia_id']
                && ($doc['estado_documental'] ?? 'vigente') === 'vigente'
                && empty($doc['deleted_at']);
        }
        return false;
    }

    public static function puedeAnular(array $usuario, array $doc): bool {
        if (!Auth::tienePermiso('DOCUMENTOS_ANULAR')) {
            return false;
        }
        $rol = strtoupper($usuario['rol_codigo'] ?? '');
        if ($rol === 'ADMIN') {
            return true;
        }
        if ($rol === 'OPERADOR') {
            return (int)$doc['dependencia_id'] === (int)$usuario['dependencia_id'];
        }
        return false;
    }

    public static function puedeRestaurar(array $usuario): bool {
        return strtoupper($usuario['rol_codigo'] ?? '') === 'ADMIN';
    }

    public static function puedeConsultarAuditoria(array $usuario): bool {
        $rol = strtoupper($usuario['rol_codigo'] ?? '');
        return in_array($rol, ['ADMIN', 'OPERADOR'], true);
    }

    public static function puedeConsultarEstadisticas(array $usuario): bool {
        $rol = strtoupper($usuario['rol_codigo'] ?? '');
        return in_array($rol, ['ADMIN', 'OPERADOR', 'CONSULTOR'], true);
    }

    /**
     * Genera la cláusula SQL WHERE y parámetros PDO para filtrar listados según control 3D.
     */
    public static function obtenerFiltroDocumentosSQL(array $usuario, string $alias = 'd', bool $verPapelera = false): array {
        $rol = strtoupper($usuario['rol_codigo'] ?? '');
        $params = [];

        if ($rol === 'ADMIN') {
            if ($verPapelera) {
                $sql = " AND ({$alias}.deleted_at IS NOT NULL OR {$alias}.estado_documental = 'anulado') ";
            } else {
                $sql = " AND {$alias}.deleted_at IS NULL AND {$alias}.estado_documental = 'vigente' ";
            }
            return ['sql' => $sql, 'params' => $params];
        }

        // OPERADOR y CONSULTOR: solo documentos vigentes y no eliminados, públicos o de su propia dependencia
        $sql = " AND {$alias}.deleted_at IS NULL AND {$alias}.estado_documental = 'vigente' ";
        if ($rol === 'OPERADOR' || $rol === 'CONSULTOR') {
            $sql .= " AND ({$alias}.nivel_confidencialidad = 'publico' OR {$alias}.dependencia_id = :scope_dep) ";
            $params['scope_dep'] = (int)$usuario['dependencia_id'];
        } else {
            $sql .= " AND 1=0 ";
        }

        return ['sql' => $sql, 'params' => $params];
    }

    /**
     * Genera la cláusula SQL WHERE y parámetros PDO para consultas contextuales (chat/búsqueda).
     */
    public static function obtenerFiltroChatbotSQL(array $usuario, string $alias = 'd'): array {
        return self::obtenerFiltroDocumentosSQL($usuario, $alias, false);
    }

    /**
     * Genera la cláusula SQL WHERE y parámetros PDO para Auditoría según el rol.
     */
    public static function obtenerFiltroAuditoriaSQL(array $usuario, string $alias = 'a'): array {
        $rol = strtoupper($usuario['rol_codigo'] ?? '');
        $params = [];

        if ($rol === 'ADMIN') {
            return ['sql' => " 1=1 ", 'params' => []];
        }

        if ($rol === 'OPERADOR') {
            $sql = " ({$alias}.documento_id IN (SELECT id FROM documentos WHERE dependencia_id = :aud_dep) OR {$alias}.usuario_id = :aud_uid) ";
            $params['aud_dep'] = (int)$usuario['dependencia_id'];
            $params['aud_uid'] = (int)$usuario['id'];
            return ['sql' => $sql, 'params' => $params];
        }

        return ['sql' => " 1=0 ", 'params' => []];
    }
}
