<?php
/**
 * Modelo Documento — Consultas PDO y transacciones atómicas para documentos,
 * metadatos_documento, chunks_documento y consultas_rag.
 */

require_once __DIR__ . '/../config/Conexion.php';

class DocumentoModel {
    private PDO $pdo;

    public function __construct(?PDO $pdo = null) {
        $this->pdo = $pdo ?? Conexion::conectar();
    }

    public function buscarPublicos(string $q = '', int $limite = 20): array {
        $sql = "
            SELECT
                d.id, d.codigo_doc, d.nombre_original, d.created_at,
                COALESCE(t.nombre, 'General') AS tipo_documento,
                COALESCE(cat.nombre, 'Sin categoría') AS categoria,
                dep.nombre AS dependencia,
                m.fecha_emision, m.asunto, m.palabras_clave
            FROM documentos d
            JOIN dependencias dep ON dep.id = d.dependencia_id
            LEFT JOIN tipos_documento t ON t.id = d.tipo_doc_id
            LEFT JOIN categorias cat ON cat.id = d.categoria_id
            LEFT JOIN metadatos_documento m ON m.documento_id = d.id
            WHERE d.nivel_confidencialidad = 'publico'
              AND d.estado_documental = 'vigente'
              AND d.deleted_at IS NULL
        ";
        $params = [];
        if ($q !== '') {
            $sql .= " AND (d.codigo_doc LIKE :q1 OR d.nombre_original LIKE :q2 OR m.asunto LIKE :q3 OR m.palabras_clave LIKE :q4 OR t.nombre LIKE :q5 OR dep.nombre LIKE :q6)";
            $like = "%{$q}%";
            $params = ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like, 'q6' => $like];
        }
        $sql .= " ORDER BY d.id DESC LIMIT {$limite}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function buscarConMetadatosPorId(int $id): ?array {
        $stmt = $this->pdo->prepare("
            SELECT d.*, dep.nombre AS dependencia_nombre,
                   m.fecha_emision, m.remitente, m.destinatario, m.asunto, m.palabras_clave
            FROM documentos d
            JOIN dependencias dep ON dep.id = d.dependencia_id
            LEFT JOIN metadatos_documento m ON m.documento_id = d.id
            WHERE d.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function buscarPorHashVigente(string $sha256): ?array {
        $stmt = $this->pdo->prepare("SELECT id, codigo_doc FROM documentos WHERE hash_sha256 = :sha AND deleted_at IS NULL LIMIT 1");
        $stmt->execute(['sha' => $sha256]);
        return $stmt->fetch() ?: null;
    }

    public function existeCodigoVigente(string $codigoDoc, ?int $excluirId = null): bool {
        if ($excluirId !== null) {
            $stmt = $this->pdo->prepare("SELECT id FROM documentos WHERE codigo_doc = :codigo AND id <> :id AND deleted_at IS NULL LIMIT 1");
            $stmt->execute(['codigo' => $codigoDoc, 'id' => $excluirId]);
        } else {
            $stmt = $this->pdo->prepare("SELECT id FROM documentos WHERE codigo_doc = :codigo AND deleted_at IS NULL LIMIT 1");
            $stmt->execute(['codigo' => $codigoDoc]);
        }
        return (bool)$stmt->fetch();
    }

    public function listarConFiltros(string $scopeSql, array $params, array $filtros, bool $esAdmin): array {
        $sql = "
            SELECT
                d.id, d.codigo_doc, d.nombre_original, d.formato_mime, d.tamanio_bytes,
                d.hash_sha256, d.estado_proceso, d.nivel_confidencialidad, d.estado_documental,
                d.motivo_anulacion, d.deleted_at, d.es_prueba, d.created_at,
                d.dependencia_id, d.tipo_doc_id, d.categoria_id,
                COALESCE(t.nombre, 'Sin clasificar') AS tipo_documento,
                COALESCE(cat.nombre, 'Sin categoría') AS categoria,
                u.nombre AS registrado_por, u.email AS usuario_email,
                dep.nombre AS dependencia,
                m.fecha_emision, m.remitente, m.destinatario, m.asunto,
                m.palabras_clave, m.validado_humano, m.validado_por, m.validado_en
            FROM documentos d
            JOIN usuarios u ON u.id = d.usuario_id
            JOIN dependencias dep ON dep.id = d.dependencia_id
            LEFT JOIN tipos_documento t ON t.id = d.tipo_doc_id
            LEFT JOIN categorias cat ON cat.id = d.categoria_id
            LEFT JOIN metadatos_documento m ON m.documento_id = d.id
            WHERE 1=1 {$scopeSql}
        ";

        if (!empty($filtros['tipo_id'])) {
            $sql .= " AND d.tipo_doc_id = :tipo_id";
            $params['tipo_id'] = (int)$filtros['tipo_id'];
        }
        if (!empty($filtros['categoria_id'])) {
            $sql .= " AND d.categoria_id = :categoria_id";
            $params['categoria_id'] = (int)$filtros['categoria_id'];
        }
        if (!empty($filtros['dependencia_id']) && $esAdmin) {
            $sql .= " AND d.dependencia_id = :dep_filtro";
            $params['dep_filtro'] = (int)$filtros['dependencia_id'];
        }
        if (!empty($filtros['fecha_desde']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtros['fecha_desde'])) {
            $sql .= " AND COALESCE(m.fecha_emision, DATE(d.created_at)) >= :fecha_desde";
            $params['fecha_desde'] = $filtros['fecha_desde'];
        }
        if (!empty($filtros['fecha_hasta']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtros['fecha_hasta'])) {
            $sql .= " AND COALESCE(m.fecha_emision, DATE(d.created_at)) <= :fecha_hasta";
            $params['fecha_hasta'] = $filtros['fecha_hasta'];
        }
        if (!empty($filtros['q'])) {
            $like = '%' . $filtros['q'] . '%';
            $sql .= " AND (d.codigo_doc LIKE :q1 OR d.nombre_original LIKE :q2 OR m.asunto LIKE :q3 OR m.palabras_clave LIKE :q4 OR m.remitente LIKE :q5)";
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
            $params['q5'] = $like;
        }

        $sql .= " ORDER BY d.id DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function actualizarMetadatosTransaccional(int $docId, int $usuarioId, array $antes, array $despues, AuditoriaModel $auditoria): void {
        $this->pdo->beginTransaction();
        try {
            $stmtDoc = $this->pdo->prepare("
                UPDATE documentos
                SET codigo_doc = :codigo, tipo_doc_id = :tipo_id, categoria_id = :cat_id,
                    nivel_confidencialidad = :conf, estado_proceso = 'verificado'
                WHERE id = :id
            ");
            $stmtDoc->execute([
                'codigo'  => $despues['codigo_doc'],
                'tipo_id' => $despues['tipo_doc_id'],
                'cat_id'  => $despues['categoria_id'],
                'conf'    => $despues['nivel_confidencialidad'],
                'id'      => $docId
            ]);

            $chkMeta = $this->pdo->prepare("SELECT id FROM metadatos_documento WHERE documento_id = :id LIMIT 1");
            $chkMeta->execute(['id' => $docId]);
            if ($chkMeta->fetch()) {
                $stmtMeta = $this->pdo->prepare("
                    UPDATE metadatos_documento
                    SET fecha_emision = :fecha, remitente = :remitente, destinatario = :destinatario,
                        asunto = :asunto, palabras_clave = :palabras,
                        validado_humano = 1, validado_por = :uid, validado_en = NOW()
                    WHERE documento_id = :id
                ");
            } else {
                $stmtMeta = $this->pdo->prepare("
                    INSERT INTO metadatos_documento (
                        documento_id, fecha_emision, remitente, destinatario,
                        asunto, palabras_clave, validado_humano, validado_por, validado_en
                    ) VALUES (
                        :id, :fecha, :remitente, :destinatario,
                        :asunto, :palabras, 1, :uid, NOW()
                    )
                ");
            }
            $stmtMeta->execute([
                'id'           => $docId,
                'fecha'        => $despues['fecha_emision'],
                'remitente'    => $despues['remitente'],
                'destinatario' => $despues['destinatario'],
                'asunto'       => $despues['asunto'],
                'palabras'     => $despues['palabras_clave'],
                'uid'          => $usuarioId
            ]);

            $auditoria->registrar($usuarioId, $docId, 'METADATOS_EDITADOS', [
                'descripcion' => "Edición de metadatos del documento {$despues['codigo_doc']}",
                'antes'       => $antes,
                'despues'     => $despues
            ]);

            $this->pdo->commit();
        } catch (Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function anularTransaccional(int $docId, int $usuarioId, string $codigoDoc, string $motivo, AuditoriaModel $auditoria): void {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                UPDATE documentos
                SET estado_documental = 'anulado', motivo_anulacion = :motivo, deleted_at = NOW()
                WHERE id = :id
            ");
            $stmt->execute(['motivo' => mb_substr($motivo, 0, 255), 'id' => $docId]);

            $auditoria->registrar($usuarioId, $docId, 'DOCUMENTO_ANULADO', [
                'descripcion'      => "Anulación lógica de {$codigoDoc}",
                'codigo_doc'       => $codigoDoc,
                'motivo_anulacion' => $motivo
            ]);

            $this->pdo->commit();
        } catch (Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function restaurarTransaccional(int $docId, int $usuarioId, string $codigoDoc, ?string $motivoAnterior, AuditoriaModel $auditoria): void {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                UPDATE documentos
                SET estado_documental = 'vigente', deleted_at = NULL, motivo_anulacion = NULL
                WHERE id = :id
            ");
            $stmt->execute(['id' => $docId]);

            $auditoria->registrar($usuarioId, $docId, 'DOCUMENTO_RESTAURADO', [
                'descripcion'     => "Documento {$codigoDoc} restaurado desde Papelera",
                'codigo_doc'      => $codigoDoc,
                'motivo_anterior' => $motivoAnterior
            ]);

            $this->pdo->commit();
        } catch (Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function obtenerIdTipoPorNombre(string $nombre): ?int {
        $stmt = $this->pdo->prepare("SELECT id FROM tipos_documento WHERE nombre = :nombre AND activo = 1 LIMIT 1");
        $stmt->execute(['nombre' => $nombre]);
        $id = $stmt->fetchColumn();
        return $id ? (int)$id : null;
    }

    public function obtenerPrimerTipoActivoId(): ?int {
        $id = $this->pdo->query("SELECT id FROM tipos_documento WHERE activo = 1 ORDER BY id ASC LIMIT 1")->fetchColumn();
        return $id ? (int)$id : null;
    }

    public function obtenerPrimeraCategoriaActivaId(): ?int {
        $id = $this->pdo->query("SELECT id FROM categorias WHERE activo = 1 ORDER BY id ASC LIMIT 1")->fetchColumn();
        return $id ? (int)$id : null;
    }

    public function registrarTransaccional(array $docData, array $metaData, string $chunkTexto, AuditoriaModel $auditoria): int {
        $this->pdo->beginTransaction();
        try {
            $stmtDoc = $this->pdo->prepare("
                INSERT INTO documentos (
                    usuario_id, dependencia_id, tipo_doc_id, categoria_id, codigo_doc,
                    nombre_original, ruta_almacenada, formato_mime, tamanio_bytes,
                    hash_sha256, nivel_confidencialidad, estado_proceso, estado_documental
                ) VALUES (
                    :uid, :did, :tid, :cid, :codigo,
                    :nombre_orig, :ruta, :mime, :tamanio,
                    :hash_sha256, :confidencial, 'verificado', 'vigente'
                )
            ");
            $stmtDoc->execute($docData);
            $documentoId = (int)$this->pdo->lastInsertId();

            $stmtMeta = $this->pdo->prepare("
                INSERT INTO metadatos_documento (
                    documento_id, fecha_emision, remitente, destinatario,
                    asunto, palabras_clave, validado_humano, validado_por, validado_en
                ) VALUES (
                    :doc_id, :fecha, :remitente, :destinatario,
                    :asunto, :palabras_clave, 1, :validado_por, NOW()
                )
            ");
            $metaData['doc_id'] = $documentoId;
            $stmtMeta->execute($metaData);

            $stmtChunk = $this->pdo->prepare("
                INSERT INTO chunks_documento (documento_id, numero_chunk, contenido_texto)
                VALUES (:doc_id, 1, :texto)
            ");
            $stmtChunk->execute([
                'doc_id' => $documentoId,
                'texto'  => $chunkTexto
            ]);

            $auditoria->registrar(
                (int)$docData['uid'],
                $documentoId,
                'DOCUMENTO_REGISTRADO',
                [
                    'codigo_doc'      => $docData['codigo'],
                    'nombre_original' => $docData['nombre_orig'],
                    'formato_mime'    => $docData['mime'],
                    'tamanio_bytes'   => $docData['tamanio'],
                    'sha256'          => $docData['hash_sha256'],
                    'ruta_almacenada' => $docData['ruta']
                ]
            );

            $this->pdo->commit();
            return $documentoId;
        } catch (Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function consultarContextual(string $scopeSql, array $params, string $query): array {
        $terminos = preg_split('/\s+/', $query);
        $condicionesTerminos = [];
        $paramIndex = 0;

        foreach ($terminos as $termino) {
            $termLimpio = trim($termino);
            if (mb_strlen($termLimpio) > 2) {
                $cKey = "c_term_" . $paramIndex;
                $mKey = "m_term_" . $paramIndex;
                $pKey = "p_term_" . $paramIndex;
                $dKey = "d_term_" . $paramIndex;
                $condicionesTerminos[] = "(c.contenido_texto LIKE :$cKey OR m.asunto LIKE :$mKey OR m.palabras_clave LIKE :$pKey OR d.codigo_doc LIKE :$dKey)";
                $params[$cKey] = "%$termLimpio%";
                $params[$mKey] = "%$termLimpio%";
                $params[$pKey] = "%$termLimpio%";
                $params[$dKey] = "%$termLimpio%";
                $paramIndex++;
            }
        }

        $whereTerms = !empty($condicionesTerminos) ? " AND (" . implode(' OR ', $condicionesTerminos) . ") " : "";

        $stmt = $this->pdo->prepare("
            SELECT d.id, d.codigo_doc, d.nombre_original,
                   m.asunto, m.palabras_clave,
                   c.contenido_texto,
                   COALESCE(t.nombre, 'General') AS tipo_doc
            FROM documentos d
            LEFT JOIN metadatos_documento m ON m.documento_id = d.id
            LEFT JOIN chunks_documento c ON c.documento_id = d.id
            LEFT JOIN tipos_documento t ON t.id = d.tipo_doc_id
            WHERE 1=1 {$scopeSql} {$whereTerms}
            ORDER BY d.id DESC
            LIMIT 3
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function registrarConsultaRag(int $usuarioId, string $pregunta, string $respuesta, array $fuentes, int $tiempoMs): void {
        $stmtRag = $this->pdo->prepare("
            INSERT INTO consultas_rag (usuario_id, pregunta, respuesta, fuentes_json, tiempo_respuesta_ms)
            VALUES (:uid, :pregunta, :respuesta, :fuentes, :tiempo)
        ");
        $stmtRag->execute([
            'uid'       => $usuarioId,
            'pregunta'  => $pregunta,
            'respuesta' => $respuesta,
            'fuentes'   => json_encode($fuentes, JSON_UNESCAPED_UNICODE),
            'tiempo'    => $tiempoMs
        ]);
    }
}