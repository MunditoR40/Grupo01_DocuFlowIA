<?php
/**
 * Controlador de Administración MVC — Gestión de Usuarios y Catálogos (exclusivo ADMIN).
 */

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/../models/Catalogo.php';
require_once __DIR__ . '/../models/Auditoria.php';

class AdminController extends BaseController {
    private UsuarioModel $usuarioModel;
    private CatalogoModel $catalogoModel;
    private AuditoriaModel $auditoriaModel;

    public function __construct() {
        $this->usuarioModel = new UsuarioModel();
        $this->catalogoModel = new CatalogoModel();
        $this->auditoriaModel = new AuditoriaModel();
    }

    public function handleUsuarios(): void {
        self::initApiHeaders();
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        try {
            Auth::iniciarSesion();
            $admin = Auth::requireRole(['ADMIN']);

            if ($method === 'GET') {
                $cats = $this->catalogoModel->obtenerTodos(false);
                self::json(200, true, '', [
                    'usuarios'     => $this->usuarioModel->listarTodos(),
                    'roles'        => $this->usuarioModel->listarRoles(),
                    'dependencias' => $cats['dependencias']
                ]);
            }

            $input = self::getJsonInput();
            $tokenRecibido = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? null);
            if (!Auth::validarCsrfToken($tokenRecibido)) {
                self::json(403, false, 'Token CSRF inválido o sesión expirada.');
            }

            $accion = strtolower(trim($input['accion'] ?? ($method === 'PUT' ? 'editar' : 'crear')));

            if ($accion === 'toggle') {
                $id = (int)($input['id'] ?? 0);
                if ($id <= 0) self::json(400, false, 'ID de usuario inválido.');
                if ($id === (int)$admin['id']) self::json(400, false, 'No puede desactivar su propia cuenta de administrador.');

                $target = $this->usuarioModel->buscarPorId($id);
                if (!$target) self::json(404, false, 'Usuario no encontrado.');

                $nuevoEstado = ((int)$target['activo'] === 1) ? 0 : 1;
                $this->usuarioModel->cambiarEstado($id, $nuevoEstado);

                $this->auditoriaModel->registrar((int)$admin['id'], null, $nuevoEstado === 1 ? 'USUARIO_ACTIVADO' : 'USUARIO_DESACTIVADO', [
                    'descripcion'         => ($nuevoEstado === 1 ? 'Activación' : 'Desactivación') . " de usuario {$target['email']}",
                    'usuario_afectado_id' => $id,
                    'email'               => $target['email']
                ]);

                self::json(200, true, 'Estado del usuario actualizado correctamente.', ['id' => $id, 'activo' => $nuevoEstado]);
            }

            if ($accion === 'crear') {
                $nombre        = trim($input['nombre'] ?? '');
                $email         = strtolower(trim($input['email'] ?? ''));
                $password      = (string)($input['password'] ?? '');
                $rolId         = (int)($input['rol_id'] ?? 0);
                $dependenciaId = (int)($input['dependencia_id'] ?? 0);

                if ($nombre === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 6 || $rolId <= 0 || $dependenciaId <= 0) {
                    self::json(400, false, 'Complete nombre, correo válido, contraseña (mín. 6 caracteres), rol y dependencia.');
                }
                if ($this->usuarioModel->existeEmail($email)) {
                    self::json(409, false, "Ya existe una cuenta registrada con el correo '{$email}'.");
                }

                $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $nuevoId = $this->usuarioModel->crear($nombre, $email, $hash, $rolId, $dependenciaId);

                $this->auditoriaModel->registrar((int)$admin['id'], null, 'USUARIO_CREADO', [
                    'descripcion'      => "Creación de usuario {$email}",
                    'usuario_nuevo_id' => $nuevoId,
                    'email'            => $email,
                    'rol_id'           => $rolId,
                    'dependencia_id'   => $dependenciaId
                ]);

                self::json(201, true, "Usuario '{$nombre}' creado correctamente.", ['id' => $nuevoId]);
            }

            if ($accion === 'editar') {
                $id            = (int)($input['id'] ?? 0);
                $nombre        = trim($input['nombre'] ?? '');
                $email         = strtolower(trim($input['email'] ?? ''));
                $password      = (string)($input['password'] ?? '');
                $rolId         = (int)($input['rol_id'] ?? 0);
                $dependenciaId = (int)($input['dependencia_id'] ?? 0);

                if ($id <= 0 || $nombre === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $rolId <= 0 || $dependenciaId <= 0) {
                    self::json(400, false, 'Datos incompletos para actualizar el usuario.');
                }
                if ($this->usuarioModel->existeEmail($email, $id)) {
                    self::json(409, false, "El correo '{$email}' ya está en uso por otro usuario.");
                }

                $hash = null;
                if ($password !== '') {
                    if (mb_strlen($password) < 6) {
                        self::json(400, false, 'La nueva contraseña debe tener al menos 6 caracteres.');
                    }
                    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                }

                $this->usuarioModel->actualizar($id, $nombre, $email, $rolId, $dependenciaId, $hash);
                $this->auditoriaModel->registrar((int)$admin['id'], null, 'USUARIO_MODIFICADO', [
                    'descripcion'         => "Actualización de usuario {$email}",
                    'usuario_afectado_id' => $id,
                    'rol_id'              => $rolId,
                    'dependencia_id'      => $dependenciaId
                ]);

                self::json(200, true, "Usuario '{$nombre}' actualizado correctamente.");
            }

            self::json(400, false, 'Acción de usuarios no reconocida.');
        } catch (Exception $e) {
            error_log('Error en AdminController::handleUsuarios: ' . $e->getMessage());
            self::json(500, false, 'Error interno al gestionar usuarios.');
        }
    }

    public function handleCatalogos(): void {
        self::initApiHeaders();
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        try {
            Auth::iniciarSesion();

            if ($method === 'GET') {
                Auth::requerirAutenticacion();
                $soloActivos = (($_GET['solo_activos'] ?? '') === '1');
                self::json(200, true, '', $this->catalogoModel->obtenerTodos($soloActivos));
            }

            $admin = Auth::requireRole(['ADMIN']);
            $input = self::getJsonInput();

            $tokenRecibido = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? null);
            if (!Auth::validarCsrfToken($tokenRecibido)) {
                self::json(403, false, 'Token CSRF inválido o sesión expirada.');
            }

            $catalogo = strtolower(trim($input['catalogo'] ?? ''));
            $accion   = strtolower(trim($input['accion'] ?? 'crear'));

            if (!CatalogoModel::esCatalogoValido($catalogo)) {
                self::json(400, false, 'Catálogo no válido. Use: dependencias, tipos_documento o categorias.');
            }

            if ($accion === 'toggle') {
                $id = (int)($input['id'] ?? 0);
                if ($id <= 0) self::json(400, false, 'ID inválido.');

                $row = $this->catalogoModel->buscarPorId($catalogo, $id);
                if (!$row) self::json(404, false, 'Elemento de catálogo no encontrado.');

                $nuevoEstado = ((int)$row['activo'] === 1) ? 0 : 1;
                $this->catalogoModel->cambiarEstado($catalogo, $id, $nuevoEstado);

                $this->auditoriaModel->registrar((int)$admin['id'], null, 'CATALOGO_ACTUALIZADO', [
                    'descripcion' => "Cambio de estado en {$catalogo}: {$row['nombre']}",
                    'catalogo'    => $catalogo,
                    'id'          => $id,
                    'activo'      => $nuevoEstado
                ]);

                self::json(200, true, 'Estado actualizado correctamente.', ['id' => $id, 'activo' => $nuevoEstado]);
            }

            if ($accion === 'crear') {
                $nombre = trim($input['nombre'] ?? '');
                $desc   = trim($input['descripcion'] ?? '');
                if ($nombre === '') self::json(400, false, 'El nombre es obligatorio.');
                if ($this->catalogoModel->existeNombre($catalogo, $nombre)) {
                    self::json(409, false, "Ya existe un elemento llamado '{$nombre}' en {$catalogo}.");
                }

                $nuevoId = $this->catalogoModel->crear($catalogo, $nombre, $desc);
                $this->auditoriaModel->registrar((int)$admin['id'], null, 'CATALOGO_CREADO', [
                    'descripcion' => "Nuevo elemento en {$catalogo}: {$nombre}",
                    'catalogo'    => $catalogo,
                    'id'          => $nuevoId,
                    'nombre'      => $nombre
                ]);

                self::json(201, true, "Elemento '{$nombre}' agregado correctamente.", ['id' => $nuevoId, 'nombre' => $nombre]);
            }

            self::json(400, false, 'Acción de catálogo no reconocida.');
        } catch (Exception $e) {
            error_log('Error en AdminController::handleCatalogos: ' . $e->getMessage());
            self::json(500, false, 'Error interno al gestionar catálogos.');
        }
    }
}
