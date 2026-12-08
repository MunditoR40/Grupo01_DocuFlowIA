<?php
/**
 * Controlador de Autenticación MVC — Login, Sesión Activa y Logout.
 */

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/../models/Auditoria.php';

class AuthController extends BaseController {
    private UsuarioModel $usuarioModel;
    private AuditoriaModel $auditoriaModel;

    public function __construct() {
        $this->usuarioModel = new UsuarioModel();
        $this->auditoriaModel = new AuditoriaModel();
    }

    public function handle(): void {
        self::initApiHeaders();
        $action = $_GET['action'] ?? '';
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        try {
            Auth::iniciarSesion();

            if ($method === 'POST' && ($action === 'login' || $action === '')) {
                $this->login();
            }
            if ($method === 'GET' && $action === 'me') {
                $this->me();
            }
            if ($method === 'POST' && $action === 'logout') {
                $this->logout();
            }

            self::json(404, false, 'Ruta de autenticación no encontrada.');
        } catch (Exception $e) {
            error_log('Error en AuthController: ' . $e->getMessage());
            self::json(500, false, 'Error interno del servidor al procesar la autenticación.');
        }
    }

    private function login(): void {
        $input = self::getJsonInput();
        $email = trim($input['email'] ?? '');
        $password = trim($input['password'] ?? '');

        if ($email === '' || $password === '') {
            self::json(400, false, 'Por favor ingrese correo y contraseña.');
        }

        $usuario = $this->usuarioModel->buscarPorEmail($email);
        if (!$usuario) {
            self::json(401, false, 'Credenciales inválidas. Correo no registrado.');
        }

        if ((int)$usuario['activo'] !== 1) {
            self::json(403, false, 'Usuario inactivo. Contacte al administrador del sistema.');
        }

        if (!password_verify($password, $usuario['password'])) {
            self::json(401, false, 'Contraseña incorrecta.');
        }

        $permisos = Auth::permisosParaRol($usuario['rol_codigo']);
        Auth::establecerUsuario($usuario, $permisos);
        $csrfToken = Auth::obtenerCsrfToken();

        $this->auditoriaModel->registrar((int)$usuario['id'], null, 'LOGIN', [
            'email' => $usuario['email'],
            'rol'   => $usuario['rol_codigo'],
            'ip'    => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
        ]);

        self::json(200, true, 'Autenticación exitosa', [
            'usuario'    => Auth::usuario(),
            'csrf_token' => $csrfToken
        ]);
    }

    private function me(): void {
        $usuarioActual = Auth::usuario();
        if (!$usuarioActual) {
            self::json(401, false, 'No hay una sesión activa o ha expirado por inactividad.');
        }

        self::json(200, true, '', [
            'usuario'    => $usuarioActual,
            'csrf_token' => Auth::obtenerCsrfToken()
        ]);
    }

    private function logout(): void {
        $usuarioActual = Auth::usuario();
        if ($usuarioActual) {
            $this->auditoriaModel->registrar((int)$usuarioActual['id'], null, 'LOGOUT', [
                'email' => $usuarioActual['email']
            ]);
        }
        Auth::cerrarSesion();
        self::json(200, true, 'Sesión cerrada correctamente.');
    }
}
