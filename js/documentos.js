/**
 * Módulo de Documentos: Buscador Público, Resumen, Subida, Filtros,
 * Edición de Metadatos, Papelera, Visor Protegido, Auditoría y Exportación CSV.
 * DocuFlow AI - Sprint 1 (Rojas León Angel Edmundo)
 */
'use strict';

(function (global) {
    const MAX_FILE_BYTES = 20 * 1024 * 1024; // 20 MB estricto
    let activeObjectUrl = null;

    /**
     * Buscador público de la Landing (solo nivel_confidencialidad = 'publico').
     */
    async function buscarPublicos(filtros = {}) {
        const url = global.DocuFlowAPI.buildQueryUrl('api/publico_buscar.php', filtros);
        return global.DocuFlowAPI.apiFetch(url, { method: 'GET' });
    }

    /**
     * Contadores reales del Resumen General del Dashboard.
     */
    async function obtenerResumen() {
        return global.DocuFlowAPI.apiFetch('api/resumen.php', { method: 'GET' });
    }

    /**
     * Lista documentos del repositorio (o papelera si ver_papelera=1) con filtros GET y paginación.
     */
    async function listarDocumentos(filtros = {}) {
        const url = global.DocuFlowAPI.buildQueryUrl('api/listar_documentos.php', filtros);
        return global.DocuFlowAPI.apiFetch(url, { method: 'GET' });
    }

    /**
     * Sube un documento con validación previa de 20 MB en cliente y verificación real en servidor.
     * Si el archivo está duplicado (HTTP 409), el error lanzado incluye duplicado=true y codigo_doc_original.
     */
    async function subirDocumento(formData) {
        if (!(formData instanceof FormData)) {
            throw { ok: false, status: 400, error: 'Se requiere un objeto FormData para subir el documento.' };
        }

        const archivo = formData.get('archivo');
        if (!archivo || !(archivo instanceof File) || archivo.size === 0) {
            throw { ok: false, status: 400, error: 'Debe seleccionar un archivo válido.' };
        }
        if (archivo.size > MAX_FILE_BYTES) {
            throw { ok: false, status: 413, error: 'El archivo excede el límite máximo de 20 MB.' };
        }

        return global.DocuFlowAPI.apiFetch('api/subir_documento.php', {
            method: 'POST',
            body: formData,
        });
    }

    /**
     * Edita metadatos de un documento y registra antes/después en auditoría.
     */
    async function editarMetadatos(payload) {
        return global.DocuFlowAPI.apiFetch('api/editar_metadatos.php', {
            method: 'POST',
            body: payload,
        });
    }

    /**
     * Anulación lógica (soft delete con motivo obligatorio).
     */
    async function anularDocumento(documentoId, motivoAnulacion) {
        return global.DocuFlowAPI.apiFetch('api/anular_documento.php', {
            method: 'POST',
            body: {
                documento_id: Number(documentoId),
                accion: 'anular',
                motivo_anulacion: String(motivoAnulacion || '').trim(),
            },
        });
    }

    /**
     * Restaura un documento desde la papelera (exclusivo para ADMIN).
     */
    async function restaurarDocumento(documentoId) {
        return global.DocuFlowAPI.apiFetch('api/anular_documento.php', {
            method: 'POST',
            body: {
                documento_id: Number(documentoId),
                accion: 'restaurar',
            },
        });
    }

    /**
     * Consulta logs reales de auditoría (general o línea de tiempo de un documento_id).
     */
    async function listarAuditoria(filtros = {}) {
        const url = global.DocuFlowAPI.buildQueryUrl('api/listar_auditoria.php', filtros);
        return global.DocuFlowAPI.apiFetch(url, { method: 'GET' });
    }

    /**
     * Construye la URL del visor/descarga protegido.
     */
    function obtenerUrlArchivo(documentoId, modo = 'inline') {
        return global.DocuFlowAPI.buildQueryUrl('api/ver_archivo.php', {
            id: Number(documentoId),
            modo: modo === 'attachment' ? 'attachment' : 'inline',
        });
    }

    /**
     * Abre o descarga un archivo a través de api/ver_archivo.php registrando
     * la respuesta real (200 OK / 403 Forbidden / 404 Not Found) en la Mini-Consola HTTP.
     */
    async function abrirArchivoProtegido(documentoId, modo = 'inline', nombreFallback = 'documento') {
        const url = obtenerUrlArchivo(documentoId, modo);
        const start = performance.now();

        const response = await fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
        });
        const elapsed = performance.now() - start;

        if (!response.ok) {
            const errJson = await response.json().catch(() => ({}));
            const msg = errJson.error || `Error HTTP ${response.status}`;
            global.DocuFlowAPI.logHttpEvent({
                method: 'GET',
                url,
                status: response.status,
                statusText: response.statusText,
                durationMs: elapsed,
                detail: msg,
            });
            throw { ok: false, status: response.status, error: msg };
        }

        global.DocuFlowAPI.logHttpEvent({
            method: 'GET',
            url,
            status: response.status,
            statusText: response.statusText,
            durationMs: elapsed,
            detail: modo === 'attachment' ? 'Descarga autorizada' : 'Visualización autorizada',
        });

        const blob = await response.blob();
        const blobUrl = URL.createObjectURL(blob);

        if (modo === 'attachment') {
            const a = document.createElement('a');
            a.href = blobUrl;
            a.download = nombreFallback;
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(blobUrl), 15000);
        } else {
            window.open(blobUrl, '_blank', 'noopener');
            setTimeout(() => URL.revokeObjectURL(blobUrl), 60000);
        }

        return { ok: true, status: response.status };
    }

    /**
     * Vista previa real en Split-Screen (PDF en <iframe> o imagen en <img>) usando URL.createObjectURL.
     */
    function renderSplitScreenPreview(file, containerEl) {
        if (!containerEl) return;

        if (activeObjectUrl) {
            URL.revokeObjectURL(activeObjectUrl);
            activeObjectUrl = null;
        }

        if (!file) {
            containerEl.innerHTML = '<div class="text-sm text-slate-400">Seleccione un archivo PDF, JPG, PNG o DOCX para previsualizar.</div>';
            return;
        }

        const safeName = global.DocuFlowAPI.escapeHtml(file.name);
        const sizeMb = (file.size / (1024 * 1024)).toFixed(2);
        activeObjectUrl = URL.createObjectURL(file);

        if (file.type === 'application/pdf') {
            containerEl.innerHTML = `<iframe src="${activeObjectUrl}" title="${safeName}" class="w-full h-full min-h-[420px] rounded-xl border border-slate-700/40 bg-white"></iframe>`;
        } else if (file.type.startsWith('image/')) {
            containerEl.innerHTML = `<div class="flex flex-col items-center justify-center h-full p-4">
                <img src="${activeObjectUrl}" alt="${safeName}" class="max-h-[420px] object-contain rounded-xl shadow" />
                <p class="text-xs text-slate-400 mt-2">${safeName} (${sizeMb} MB)</p>
            </div>`;
        } else {
            containerEl.innerHTML = `<div class="flex flex-col items-center justify-center h-full p-6 text-center">
                <p class="font-semibold text-sm">${safeName}</p>
                <p class="text-xs text-slate-400 mt-1">${sizeMb} MB — Vista previa directa disponible para PDF e imágenes.</p>
            </div>`;
        }
    }

    /**
     * Exporta una lista de documentos a CSV descargable.
     */
    function exportarCSV(documentos = [], filename = 'repositorio_docuflow.csv') {
        const headers = [
            'ID',
            'Codigo',
            'Archivo',
            'Tipo',
            'Categoria',
            'Dependencia',
            'Confidencialidad',
            'Estado Documental',
            'Fecha Emision',
            'Asunto',
            'Autor',
            'Creado En',
        ];

        const escapeCsv = (val) => `"${String(val ?? '').replace(/"/g, '""')}"`;

        const rows = documentos.map((d) => [
            d.id,
            d.codigo_doc,
            d.nombre_original,
            d.tipo_documento,
            d.categoria,
            d.dependencia,
            d.nivel_confidencialidad,
            d.estado_documental,
            d.fecha_emision,
            d.asunto,
            d.autor,
            d.created_at,
        ].map(escapeCsv).join(','));

        const csvContent = '\uFEFF' + [headers.join(','), ...rows].join('\r\n');
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);

        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 10000);
    }

    global.DocuFlowDocumentos = {
        MAX_FILE_BYTES,
        buscarPublicos,
        obtenerResumen,
        listarDocumentos,
        subirDocumento,
        editarMetadatos,
        anularDocumento,
        restaurarDocumento,
        listarAuditoria,
        obtenerUrlArchivo,
        abrirArchivoProtegido,
        renderSplitScreenPreview,
        exportarCSV,
    };
})(window);
