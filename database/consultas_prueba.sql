-- 1. Inventario con autor, dependencia y ficha opcional.
SELECT d.codigo_doc, u.nombre AS autor, dep.nombre AS dependencia,
       d.estado_documental, d.nivel_confidencialidad, m.asunto
FROM documentos AS d
INNER JOIN usuarios AS u ON u.id = d.usuario_id
INNER JOIN dependencias AS dep ON dep.id = d.dependencia_id
LEFT JOIN metadatos_documento AS m ON m.documento_id = d.id
ORDER BY d.id;

-- 2. Incluye anulados por separado y conserva las categorías vacías.
SELECT c.nombre AS categoria, COALESCE(d.estado_documental, 'Sin documentos') AS estado,
       COUNT(d.id) AS cantidad
FROM categorias AS c
LEFT JOIN documentos AS d ON d.categoria_id = c.id
GROUP BY c.id, c.nombre, d.estado_documental
ORDER BY c.nombre, estado;

-- 3. Historial reciente primero. Solo se presenta la descripción del evento.
SELECT a.accion, a.created_at AS fecha, u.nombre AS usuario, d.codigo_doc,
       JSON_UNQUOTE(JSON_EXTRACT(a.detalles_json, '$.descripcion')) AS descripcion
FROM auditoria_acciones AS a
LEFT JOIN usuarios AS u ON u.id = a.usuario_id
LEFT JOIN documentos AS d ON d.id = a.documento_id
ORDER BY a.created_at DESC, a.id DESC;
