# DocuFlow AI — Plataforma de Gestión Documental Inteligente (Grupo 01)

**Curso:** Aplicaciones Distribuidas I  
**Universidad:** Universidad Nacional del Santa (UNS)  
**Unidad I — Semana 1:** Base modular en PHP 8 Nativo + PDO + MySQL (`docuflow_db`, 11 tablas) lista para migrar a Laravel en la Semana 2.

---

## 1. Arquitectura y Estructura del Proyecto

```text
Grupo01_DocuFlowIA/
├── index.html                  # Vista principal SPA
├── css/
│   └── estilos.css             # Estilos custom + escáner + glassmorphism
├── js/
│   ├── api.js                  # Cliente fetch() real (credentials: 'same-origin') + Mini-Consola HTTP
│   ├── auth.js                 # Login, logout, verificación de sesión y visibilidad por rol
│   ├── documentos.js           # Buscador público, resumen, subida, filtros, edición, papelera, visor y CSV
│   └── admin.js                # Gestión de usuarios y catálogos (solo ADMIN)
├── config/
│   └── Conexion.php            # Conexión POO PDO (utf8mb4, ERRMODE_EXCEPTION, EMULATE_PREPARES => false)
├── middleware/
│   └── Auth.php                # Sesiones PHP, timeout 15 min, regeneración de ID y control 3D
├── models/
│   ├── Usuario.php             # Consultas PDO de usuarios y roles
│   ├── Documento.php           # Consultas PDO de documentos, metadatos, resumen y filtros 3D
│   └── Auditoria.php           # Inserción inmutable y consulta filtrada de logs
├── api/
│   ├── login.php               # POST  — Autenticación con password_verify() y auditoría
│   ├── logout.php              # POST  — Cierre de sesión auditado
│   ├── session.php             # GET   — Estado de sesión activa (expira tras 15 min de inactividad)
│   ├── publico_buscar.php      # GET   — Buscador público (solo nivel_confidencialidad = 'publico')
│   ├── resumen.php             # GET   — Contadores reales del Dashboard (vigentes, verificados, pendientes, anulados)
│   ├── catalogos.php           # GET/POST/PUT — Dependencias, tipos de documento y categorías
│   ├── usuarios.php            # GET/POST/PUT — CRUD de usuarios con password_hash() sin borrado físico (solo ADMIN)
│   ├── subir_documento.php     # POST  — Validación 20 MB, MIME real (finfo), SHA-256 duplicados y transacción PDO
│   ├── listar_documentos.php   # GET   — Filtros, paginación, papelera (ADMIN) y permisos por rol/dependencia
│   ├── ver_archivo.php         # GET   — Visor (inline) y descarga (attachment) protegidos en 3D
│   ├── editar_metadatos.php    # POST/PUT — Edición de metadatos con auditoría antes/después
│   ├── anular_documento.php    # POST/PUT — Soft delete con motivo obligatorio y restauración (solo ADMIN)
│   └── listar_auditoria.php    # GET   — Logs reales filtrables por acción, fecha o documento_id
├── uploads/                    # Almacenamiento físico protegido por .htaccess (ignorado en .gitignore)
└── database/
    ├── docuflow_db.sql         # Esquema definitivo (11 tablas InnoDB utf8mb4) + semillas
    └── consultas_prueba.sql    # Consultas INNER/LEFT JOIN de verificación
```

---

## 2. Requisitos del Entorno

- **Servidor Web + PHP:** Laragon o XAMPP con **PHP 8.1+** y extensiones `pdo`, `pdo_mysql`, `fileinfo`, `session`, `zip`.
- **Base de Datos:** MySQL 8.0 / MariaDB 10.4+ (puerto `3306` por defecto en Laragon; configurable vía variables de entorno).
- **Cliente de pruebas:** Navegador moderno y Postman / Thunder Client.

---

## 3. Instalación en Laragon o XAMPP

### Paso 1: Clonar el repositorio
Ubica el proyecto en la carpeta web de tu servidor local:
- **Laragon:** `C:\laragon\www\Grupo01_DocuFlowIA`
- **XAMPP:** `C:\xampp\htdocs\Grupo01_DocuFlowIA`

```powershell
git clone https://github.com/MunditoR40/Grupo01_DocuFlowIA.git
cd Grupo01_DocuFlowIA
```

### Paso 2: Importar la base de datos (`docuflow_db.sql`)
1. Inicia **Apache** y **MySQL** desde Laragon o XAMPP.
2. Abre **phpMyAdmin** (`http://localhost/phpmyadmin`) o HeidiSQL.
3. Crea una base de datos vacía llamada **`docuflow_db`** con cotejamiento `utf8mb4_unicode_ci`.
4. Selecciona `docuflow_db` e importa el archivo [`database/docuflow_db.sql`](database/docuflow_db.sql).
5. *(Opcional)* Ejecuta [`database/consultas_prueba.sql`](database/consultas_prueba.sql) para comprobar las 3 consultas `INNER JOIN` / `LEFT JOIN`.

### Paso 3: Configurar conexión (si usas un puerto distinto a `3306`)
[config/Conexion.php](config/Conexion.php) usa por defecto:
- `DB_HOST = 127.0.0.1`
- `DB_PORT = 3306`
- `DB_NAME = docuflow_db`
- `DB_USER = root`
- `DB_PASS = ''`

Si tu MySQL corre en otro puerto (por ejemplo `3307` en XAMPP), define las variables de entorno `DB_PORT=3307` en Apache/sistema o ajusta el valor por defecto en `config/Conexion.php`.

### Paso 4: Abrir la aplicación
- **Laragon:** `http://localhost/Grupo01_DocuFlowIA/` (o `http://grupo01_docuflowia.test/`)
- **XAMPP:** `http://localhost/Grupo01_DocuFlowIA/`

---

## 4. Roles y Seguridad en 3 Dimensiones

El sistema aplica control de acceso en **3 dimensiones (Rol × Confidencialidad × Dependencia)**:

| Rol | Código | Permisos principales |
| :--- | :---: | :--- |
| **Administrador** | `ADMIN` | Acceso total a todos los documentos, Papelera, restauración, gestión de Usuarios y Catálogos, Auditoría global. |
| **Operador** | `OPERADOR` | Sube documentos (máx. 20 MB), edita metadatos y anula documentos de su propia dependencia; ve documentos `publico` y los de su dependencia (`403` sobre `confidencial` de otra dependencia). |
| **Consultor** | `CONSULTOR` | Solo lectura de documentos `publico` y de su propia dependencia (`403` al intentar subir, editar, anular o abrir confidenciales ajenos). |

### Usuarios semilla (`database/docuflow_db.sql`)
- `admin@docuflow.ai` — Rol `ADMIN`, Dependencia `Sistemas`
- `operador@docuflow.ai` — Rol `OPERADOR`, Dependencia `RRHH`
- `consultor@docuflow.ai` — Rol `CONSULTOR`, Dependencia `Logística`

---

## 5. Flujo de Ramas Git (Semana 1)

| Rama | Responsable | Alcance |
| :--- | :--- | :--- |
| `feature/s1-bd-lecca` | Lecca Tarazona Rodrigo Eli | Esquema `docuflow_db.sql` (11 tablas) y `consultas_prueba.sql` |
| `feature/s1-backend-diego` | Gutiérrez Alegre Diego Sebastián | `Conexion.php`, `Auth.php`, `login/logout/session`, `subir_documento.php`, `ver_archivo.php` |
| `feature/s1-api-angel` | Rojas León Angel Edmundo | Modelos PDO, endpoints de consulta/edición/papelera/auditoría/admin, integración `js/` y gestión GitHub |
| `feature/s1-frontend-alyson` | Moreno Carranza Alyson Gianella | Refactorización modular `index.html`, `css/estilos.css` y diagramas Cap. III |
| `feature/s1-docs-mayerling` | Sánchez Portalino Mayerling Mildred | Saneamiento del informe, dataset de prueba anonimizado y QA |
