-- Importar una vez en una base vacía previamente seleccionada.
-- Las semillas son exclusivamente para demostración.
SET NAMES utf8mb4;

CREATE TABLE roles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(10) NOT NULL UNIQUE,
    nombre VARCHAR(50) NOT NULL UNIQUE,
    descripcion VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dependencias (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL UNIQUE,
    descripcion VARCHAR(255) DEFAULT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tipos_documento (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(60) NOT NULL UNIQUE,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categorias (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL UNIQUE,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE usuarios (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    rol_id BIGINT UNSIGNED NOT NULL,
    dependencia_id BIGINT UNSIGNED NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (rol_id) REFERENCES roles(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    FOREIGN KEY (dependencia_id) REFERENCES dependencias(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE documentos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    dependencia_id BIGINT UNSIGNED NOT NULL,
    tipo_doc_id BIGINT UNSIGNED DEFAULT NULL,
    categoria_id BIGINT UNSIGNED DEFAULT NULL,
    codigo_doc VARCHAR(80) DEFAULT NULL,
    nombre_original VARCHAR(255) NOT NULL,
    ruta_almacenada VARCHAR(255) NOT NULL UNIQUE,
    formato_mime VARCHAR(120) NOT NULL,
    tamanio_bytes BIGINT UNSIGNED NOT NULL,
    hash_sha256 CHAR(64) NOT NULL,
    nivel_confidencialidad ENUM('publico','interno','confidencial') NOT NULL DEFAULT 'interno',
    estado_proceso ENUM('pendiente','procesando','procesado_ia','verificado','error') NOT NULL DEFAULT 'pendiente',
    estado_documental ENUM('vigente','anulado') NOT NULL DEFAULT 'vigente',
    motivo_anulacion VARCHAR(255) DEFAULT NULL,
    deleted_at DATETIME DEFAULT NULL,
    es_prueba TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_doc_hash_sha256 (hash_sha256),
    INDEX idx_doc_codigo_doc (codigo_doc),
    INDEX idx_doc_nivel_confidencialidad (nivel_confidencialidad, deleted_at),
    INDEX idx_doc_dependencia_id (dependencia_id, deleted_at),
    INDEX idx_doc_estado_documental (estado_documental, deleted_at),
    INDEX idx_doc_created_at (created_at),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    FOREIGN KEY (dependencia_id) REFERENCES dependencias(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    FOREIGN KEY (tipo_doc_id) REFERENCES tipos_documento(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE metadatos_documento (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    documento_id BIGINT UNSIGNED NOT NULL UNIQUE,
    fecha_emision DATE DEFAULT NULL,
    remitente VARCHAR(150) DEFAULT NULL,
    destinatario VARCHAR(150) DEFAULT NULL,
    asunto TEXT NULL,
    palabras_clave TEXT NULL,
    texto_extraido LONGTEXT NULL,
    confianza_campos_json JSON NULL,
    validado_humano TINYINT(1) NOT NULL DEFAULT 0,
    validado_por BIGINT UNSIGNED DEFAULT NULL,
    validado_en DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_meta_emision (fecha_emision),
    FOREIGN KEY (documento_id) REFERENCES documentos(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    FOREIGN KEY (validado_por) REFERENCES usuarios(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE chunks_documento (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    documento_id BIGINT UNSIGNED NOT NULL,
    numero_chunk INT UNSIGNED NOT NULL,
    contenido_texto MEDIUMTEXT NOT NULL,
    embedding_json JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (documento_id, numero_chunk),
    FOREIGN KEY (documento_id) REFERENCES documentos(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auditoria_acciones (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED DEFAULT NULL,
    documento_id BIGINT UNSIGNED DEFAULT NULL,
    accion VARCHAR(80) NOT NULL,
    detalles_json JSON NULL,
    direccion_ip VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_auditoria_documento_fecha (documento_id, created_at),
    INDEX idx_auditoria_accion_fecha (accion, created_at),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    FOREIGN KEY (documento_id) REFERENCES documentos(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE consultas_rag (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    pregunta TEXT NOT NULL,
    respuesta LONGTEXT NOT NULL,
    fuentes_json JSON NULL,
    tiempo_respuesta_ms INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_consultas_usuario_fecha (usuario_id, created_at),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE evaluaciones_ia_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    documento_id BIGINT UNSIGNED NOT NULL,
    metodo_usado VARCHAR(60) NOT NULL,
    modelo_version VARCHAR(60) NOT NULL,
    prompt_usado LONGTEXT NULL,
    parametros_json JSON NULL,
    tiempo_respuesta_ms INT UNSIGNED NOT NULL,
    cer_obtenido DECIMAL(12,6) UNSIGNED DEFAULT NULL,
    wer_obtenido DECIMAL(12,6) UNSIGNED DEFAULT NULL,
    f1_score DECIMAL(7,6) DEFAULT NULL,
    recall_at_k DECIMAL(7,6) DEFAULT NULL,
    mrr DECIMAL(7,6) DEFAULT NULL,
    fidelidad_rag DECIMAL(7,6) DEFAULT NULL,
    costo_estimado DECIMAL(12,6) UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (documento_id) REFERENCES documentos(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Identificadores fijos para relacionar las semillas de esta base vacía.
START TRANSACTION;

INSERT INTO roles (id, codigo, nombre) VALUES
    (1, 'ADMIN', 'Administrador'),
    (2, 'OPERADOR', 'Operador'),
    (3, 'CONSULTOR', 'Consultor');

INSERT INTO dependencias (id, nombre) VALUES
    (1, 'RRHH'), (2, 'Sistemas'), (3, 'Logística'), (4, 'Decanato');
INSERT INTO tipos_documento (id, nombre) VALUES
    (1, 'Oficio'), (2, 'Memorando'), (3, 'Contrato'),
    (4, 'Resolución'), (5, 'Informe'), (6, 'Solicitud');
INSERT INTO categorias (id, nombre) VALUES
    (1, 'Administrativa'), (2, 'Académica'), (3, 'Laboral'), (4, 'Contractual');

-- Credenciales locales de demostración (NUNCA usar en producción):
--   admin@docuflow.ai     / Admin2026!     (ADMIN - Sistemas)
--   operador@docuflow.ai  / Operador2026!  (OPERADOR - RRHH)
--   consultor@docuflow.ai / Consultor2026! (CONSULTOR - Logística)
INSERT INTO usuarios (id, rol_id, dependencia_id, nombre, email, password) VALUES
    (1, 1, 2, 'Administrador demo', 'admin@docuflow.ai', '$2y$12$U835GjIWeV.AWlydhy0R7.fkQpI.wk.7mRCSCIdtsmjZ0Kyx7Iec6'),
    (2, 2, 1, 'Operador demo', 'operador@docuflow.ai', '$2y$12$gawMQPdQl9tDwfUXcuE7Q.ua8cGgTNP8RlKXSFgTO6VxJNgX3Hr1.'),
    (3, 3, 3, 'Consultor demo', 'consultor@docuflow.ai', '$2y$12$oyctWYekHEWv8l2BhRbDXOsZTYfbeHkHwUs.fKo.EJR38Ys8ZKJ3i');

-- Archivos provisionales. Las rutas, los tamaños y los hashes son sintéticos.
INSERT INTO documentos (
    id, usuario_id, dependencia_id, tipo_doc_id, categoria_id, codigo_doc,
    nombre_original, ruta_almacenada, formato_mime, tamanio_bytes, hash_sha256,
    nivel_confidencialidad, es_prueba
) VALUES
    (1, 2, 1, 1, 1, 'OF-DEMO-01', 'oficio.pdf', 'demo/oficio.pdf', 'application/pdf',
     2048, SHA2('provisional-oficio', 256), 'interno', 1),
    (2, 2, 1, 2, 3, 'MEM-DEMO-02', 'memorando.pdf', 'demo/memorando.pdf', 'application/pdf',
     3072, SHA2('provisional-memorando', 256), 'confidencial', 1),
    (3, 1, 3, 3, 4, 'CON-DEMO-03', 'contrato.docx', 'demo/contrato.docx',
     'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
     8192, SHA2('provisional-contrato', 256), 'confidencial', 1),
    (4, 1, 4, 4, 2, 'RES-DEMO-04', 'resolucion.pdf', 'demo/resolucion.pdf', 'application/pdf',
     4096, SHA2('provisional-resolucion', 256), 'publico', 1),
    (5, 1, 2, 5, 1, 'INF-DEMO-05', 'informe.png', 'demo/informe.png', 'image/png',
     6144, SHA2('provisional-informe', 256), 'interno', 1);

INSERT INTO metadatos_documento (documento_id, fecha_emision, remitente, destinatario, asunto) VALUES
    (1, '2026-12-01', 'RRHH', 'Sistemas', 'Solicitud de equipos para inducción'),
    (2, '2026-12-02', 'RRHH', 'Decanato', 'Programación de turnos de diciembre'),
    (3, '2026-12-02', 'Logística', 'Decanato', 'Contrato de suministro de material de oficina'),
    (4, '2026-12-03', 'Decanato', 'Comunidad académica', 'Aprobación del calendario académico'),
    (5, '2026-12-04', 'Sistemas', 'Logística', 'Informe de inventario de equipos');

INSERT INTO auditoria_acciones (usuario_id, documento_id, accion, detalles_json)
SELECT usuario_id, id, 'registro_demo',
       JSON_OBJECT('descripcion', 'Registro de prueba con archivo provisional')
FROM documentos
WHERE es_prueba = 1 AND id IN (1, 2, 3, 4, 5);

COMMIT;
