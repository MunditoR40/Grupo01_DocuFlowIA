# DocuFlow AI — Plataforma de Gestión Documental Inteligente (Grupo 01)
**Curso:** Aplicaciones Distribuidas I — Unidad II  
**Universidad:** Universidad Nacional del Santa (UNS)  
**Arquitectura:** Cliente-Servidor con Patrón MVC por Capas (PHP 8 Nativo + PDO + MySQL)

---

## 1. Descripción del Proyecto

**DocuFlow AI** es una plataforma web para la gestión, organización, validación de metadatos, trazabilidad auditada y consulta contextual de documentos administrativos institucionales (oficios, memorandos, contratos, resoluciones e informes).

En esta entrega (Unidad II), el sistema opera con persistencia real de extremo a extremo bajo arquitectura **Cliente-Servidor + MVC por capas**, sin frameworks pesados ni simulación HTTP:

```text
Frontend (HTML5 + Tailwind CSS + Vanilla JS ES Modules)
             ↓ (Fetch API con FormData, JSON y credenciales de sesión)
Endpoints Delegadores (php/api/*.php — 100 % libres de SQL directo)
             ↓
Controladores MVC (controllers/: Auth, Documento, Resumen, Auditoria, Admin)
             ↓
Middleware de Seguridad (middleware/Auth.php + Control de Acceso 3D + CSRF)
             ↓
Modelos de Datos (models/: Documento, Resumen, Usuario, Catalogo, Auditoria)
             ↓ (PDO Prepared Statements + Transacciones Atómicas + Rollback)
MySQL 8 / MariaDB (docuflow_db — 11 tablas normalizadas)
```

---

## 2. Requisitos del Entorno

* **Servidor Web:** Apache 2.4 (vía **Laragon** o **XAMPP**).
* **PHP:** Versión 8.0 o superior (extensiones `pdo`, `pdo_mysql`, `fileinfo`, `session`, `mbstring` activas).
* **Base de Datos:** MySQL / MariaDB escuchando en el **puerto 3306 (Laragon)** (o puerto local configurado en `config/Conexion.php`).
* **Navegador Web:** Chrome, Edge o Firefox moderno.

---

## 3. Estructura del Proyecto (Patrón MVC)

```text
Grupo01_DocuFlowIA/
├── config/
│   └── Conexion.php             # Conexión PDO única (Singleton) con prepared statements reales
├── middleware/
│   └── Auth.php                 # Sesiones PHP HttpOnly, CSRF y Control de Acceso 3D
├── models/
│   ├── Auditoria.php            # Inserción inmutable y consulta filtrada de auditoria_acciones
│   ├── Catalogo.php             # Gestión CRUD de dependencias, tipos_documento y categorias
│   ├── Documento.php            # Consultas PDO, transacciones atómicas, chunks y consultas_rag
│   ├── Resumen.php              # Métricas y KPIs diferenciados por rol y dependencia
│   └── Usuario.php              # Autenticación, gestión de usuarios y roles
├── controllers/
│   ├── AdminController.php      # Administración de usuarios y catálogos (solo ADMIN)
│   ├── AuditoriaController.php  # Consulta de bitácora aislada por ámbito
│   ├── AuthController.php       # Login, logout, estado de sesión y emisión CSRF
│   ├── BaseController.php       # Respuestas JSON estandarizadas y cabeceras de seguridad
│   ├── DocumentoController.php  # Repositorio, carga física, descarga/visor, edición, papelera y chat
│   └── ResumenController.php    # Dashboard operativo y KPIs en tiempo real
├── php/
│   └── api/                     # 10 delegadores HTTP puros hacia los controladores MVC
├── database/
│   ├── docuflow_db.sql          # Esquema definitivo de 11 tablas y datos semilla
│   └── consultas_prueba.sql     # Consultas SQL de verificación
├── js/                          # Frontend modular (core/ y features/)
├── uploads/                     # Almacenamiento binario protegido con .htaccess (Require all denied)
├── index.html                   # Portal público con buscador de documentos públicos en MySQL
├── login.html                   # Inicio de sesión con credenciales reales
├── dashboard.html               # Intranet operativa por rol con Mini-Consola HTTP
├── test_verificaciones.php      # Suite automatizada de 14 pruebas funcionales obligatorias
└── test_seguridad_completa.php  # Suite automatizada de 17 pruebas de seguridad y permisos 3D
```

---

## 4. Base de Datos (`docuflow_db` — 11 Tablas)

Importar `database/docuflow_db.sql` en MySQL. La base de datos incluye las siguientes 11 tablas:
1. `roles` (3 roles oficiales: `ADMIN`, `OPERADOR`, `CONSULTOR`)
2. `permisos` (matriz granular de permisos del sistema)
3. `rol_permiso` (asignación de privilegios por rol)
4. `dependencias` (áreas organizacionales de la institución)
5. `usuarios` (cuentas con contraseñas cifradas en BCRYPT)
6. `tipos_documento` (oficio, memorando, contrato, resolución, informe, solicitud)
7. `categorias` (clasificación temática de expedientes)
8. `documentos` (expedientes digitales, hash `SHA-256`, `formato_mime`, `nivel_confidencialidad`, `estado_documental` y `deleted_at`)
9. `metadatos_documento` (fecha de emisión, remitente, destinatario, asunto, palabras clave y validación humana)
10. `chunks_documento` (fragmentos textuales indexados para búsqueda contextual)
11. `consultas_rag` y `auditoria_acciones` (historial de consultas contextuales y bitácora inmutable de eventos)

### Parámetros de Conexión (`config/Conexion.php`):
```php
private static string $host = '127.0.0.1';
private static int    $port = 3306; // Puerto estándar Laragon (ajustable según entorno local)
private static string $db   = 'docuflow_db';
private static string $user = 'root';
private static string $pass = '';
```

---

## 5. Roles y Credenciales de Demostración

| Rol | Código | Correo de Acceso | Contraseña Demo | Dependencia | Alcance y Permisos Verificados |
| :--- | :---: | :--- | :--- | :--- | :--- |
| **Administrador** | `ADMIN` | `admin@docuflow.ai` | `Admin2026!` | Sistemas | Acceso total: documentos, Papelera/Restaurar, Auditoría global, Usuarios y Catálogos. |
| **Operador** | `OPERADOR` | `operador@docuflow.ai` | `Operador2026!` | RRHH | Registra, edita y anula documentos de RRHH; accede a públicos y de su área (HTTP 403 en confidenciales ajenos). |
| **Consultor** | `CONSULTOR` | `consultor@docuflow.ai` | `Consultor2026!` | Logística | Solo lectura de documentos públicos y de Logística; bloqueado (HTTP 403) en carga, edición, anulación y administración. |

---

## 6. Instrucciones de Instalación y Ejecución

1. **Ubicar el proyecto en el servidor local:**
   * En **Laragon:** `C:\laragon\www\Grupo01_DocuFlowIA`
   * En **XAMPP:** `C:\xampp\htdocs\Grupo01_DocuFlowIA`
2. **Importar la base de datos:**
   * Crear la base `docuflow_db` (cotejamiento `utf8mb4_unicode_ci`) e importar `database/docuflow_db.sql`.
3. **Acceder a la aplicación desde el navegador:**
   * **Portal Público:** `http://localhost/Grupo01_DocuFlowIA/index.html`
   * **Inicio de Sesión:** `http://localhost/Grupo01_DocuFlowIA/login.html`
   * **Panel Operativo:** `http://localhost/Grupo01_DocuFlowIA/dashboard.html`

---

## 7. Ejecución de las Suites de Verificación y Seguridad (QA)

El repositorio incluye dos suites automatizadas que validan el funcionamiento end-to-end contra Apache y MySQL:

```bash
php test_verificaciones.php
php test_seguridad_completa.php
```

* **`test_verificaciones.php` (14 / 14 aprobadas):** Verifica conexión PDO, autenticación por rol, bloqueo de usuarios inactivos, carga real con `FormData`, almacenamiento físico, hash `SHA-256`, persistencia en MySQL, control de permisos (HTTP 403) y prevención de errores `HY093`.
* **`test_seguridad_completa.php` (17 / 17 aprobadas):** Verifica bloqueo directo de `uploads/` (HTTP 403), control de acceso 3D (rol + dependencia + confidencialidad), aislamiento del asistente contextual sin fuga de documentos confidenciales, límites de 20 MB, validación MIME binaria (`finfo`), atomicidad transaccional (`ROLLBACK`) y protección de `.git` y `.sql`.