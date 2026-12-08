/* ==================================================================
   DocuFlow AI — REPOSITORIO DOCUMENTAL, FILTROS, PAPELERA Y AUDITORÍA
   ------------------------------------------------------------------
   Conectado a MySQL (esquema definitivo de 11 tablas) mediante PHP + PDO.
   Incluye: filtros combinados, Ver inline, Descargar, Editar con auditoría
   antes/después, Historial por expediente, Anular/Restaurar y Exportar CSV.
   ================================================================== */
'use strict';

window.__repoDocsCache = [];
window.__modoPapelera = false;
window.__catalogosActivos = { tipos: [], categorias: [], dependencias: [] };

function getUsuarioActual() {
    try {
        return JSON.parse(localStorage.getItem(CONFIG.STORAGE_KEYS.USER) || 'null');
    } catch (e) {
        return null;
    }
}

/**
 * Pobla los selects de filtros del Repositorio y del modal Editar desde MySQL.
 */
window.cargarCatalogosEnFiltros = async function () {
    try {
        const res = await apiFetch('/api/documents/catalogo');
        if (!res.ok || !res.data) return;

        window.__catalogosActivos = {
            tipos: res.data.tipos || [],
            categorias: res.data.categorias || [],
            dependencias: res.data.dependencias || []
        };

        const fillSelect = (elId, items, defaultLabel) => {
            const el = document.getElementById(elId);
            if (!el) return;
            const prev = el.value;
            let html = defaultLabel ? `<option value="">${defaultLabel}</option>` : '';
            html += items.map(i => `<option value="${i.id}">${escapeHTML(i.nombre)}</option>`).join('');
            el.innerHTML = html;
            if (prev) el.value = prev;
        };

        fillSelect('filter-tipo', window.__catalogosActivos.tipos, 'Todos los tipos');
        fillSelect('filter-categoria', window.__catalogosActivos.categorias, 'Todas las categorías');
        fillSelect('edit-doc-tipo', window.__catalogosActivos.tipos, null);
        fillSelect('edit-doc-categoria', window.__catalogosActivos.categorias, null);
    } catch (e) {
        console.warn('No se pudieron cargar los catálogos:', e);
    }
};

window.toggleModoPapelera = function () {
    window.__modoPapelera = !window.__modoPapelera;
    const badge = document.getElementById('repo-papelera-badge');
    const btnText = document.getElementById('btn-papelera-text');
    if (badge) badge.classList.toggle('hidden-view', !window.__modoPapelera);
    if (btnText) btnText.textContent = window.__modoPapelera ? 'Ver Vigentes' : 'Ver Papelera';
    cargarDocumentosDesdeBD();
};

/**
 * Carga los documentos reales desde MySQL aplicando filtros y control 3D.
 */
window.cargarDocumentosDesdeBD = async function (filtroOverride = null) {
    const tableBody = document.getElementById('repo-table-body');
    if (!tableBody) return;

    const u = getUsuarioActual();
    const rol = (u?.rol_codigo || '').toUpperCase();
    const depUsuario = Number(u?.dependencia_id || 0);

    const q = filtroOverride !== null
        ? filtroOverride.trim()
        : (document.getElementById('repo-search-input')?.value.trim() || '');
    const tipoId = document.getElementById('filter-tipo')?.value || '';
    const catId = document.getElementById('filter-categoria')?.value || '';
    const fDesde = document.getElementById('filter-fecha-desde')?.value || '';
    const fHasta = document.getElementById('filter-fecha-hasta')?.value || '';

    const params = new URLSearchParams();
    if (q) params.set('q', q);
    if (tipoId) params.set('tipo_id', tipoId);
    if (catId) params.set('categoria_id', catId);
    if (fDesde) params.set('fecha_desde', fDesde);
    if (fHasta) params.set('fecha_hasta', fHasta);
    if (window.__modoPapelera && rol === 'ADMIN') params.set('ver_papelera', '1');

    const endpoint = '/api/documents' + (params.toString() ? `?${params.toString()}` : '');

    try {
        const res = await apiFetch(endpoint);
        const docs = res.data || [];
        window.__repoDocsCache = Array.isArray(docs) ? docs : [];

        tableBody.innerHTML = '';

        if (window.__repoDocsCache.length > 0) {
            window.__repoDocsCache.forEach(doc => {
                const tr = document.createElement('tr');
                tr.className = 'repo-row hover:bg-gray-50 dark:hover:bg-slate-800/40 transition-colors border-b border-gray-100 dark:border-slate-800/60';

                const fechaFormateada = doc.fecha_emision || (doc.created_at ? doc.created_at.substring(0, 10) : 'Reciente');
                const esVigente = doc.estado_documental === 'vigente' && !doc.deleted_at;

                const estadoDocClass = esVigente
                    ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/40'
                    : 'bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-400 border border-rose-200 dark:border-rose-800/40';

                const estadoProcClass = doc.estado_proceso === 'verificado'
                    ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-400'
                    : 'bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-400';

                const puedeEditarDoc = esVigente && (rol === 'ADMIN' || (rol === 'OPERADOR' && Number(doc.dependencia_id) === depUsuario));
                const puedeVerHistorial = rol === 'ADMIN' || rol === 'OPERADOR';

                let botonesAccion = `
                    <a href="php/api/documentos.php?action=view&id=${encodeURIComponent(doc.id)}" target="_blank"
                        class="p-1.5 rounded-lg bg-sky-50 hover:bg-sky-100 dark:bg-sky-950/60 text-sky-600 dark:text-sky-400 transition" title="Ver documento">
                        <i class="fa-solid fa-eye"></i>
                    </a>
                    <a href="php/api/documentos.php?action=download&id=${encodeURIComponent(doc.id)}" target="_blank"
                        class="p-1.5 rounded-lg bg-brand-50 hover:bg-brand-100 dark:bg-brand-950/60 text-brand-600 dark:text-brand-400 transition" title="Descargar">
                        <i class="fa-solid fa-download"></i>
                    </a>
                `;

                if (puedeEditarDoc) {
                    botonesAccion += `
                        <button onclick="abrirModalEditarDoc(${Number(doc.id)})"
                            class="p-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 transition" title="Editar metadatos">
                            <i class="fa-solid fa-pen-to-square"></i>
                        </button>
                    `;
                }
                if (puedeVerHistorial) {
                    botonesAccion += `
                        <button onclick="abrirModalHistorialDoc(${Number(doc.id)})"
                            class="p-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 transition" title="Historial / Auditoría">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                        </button>
                    `;
                }
                if (esVigente && puedeEditarDoc) {
                    botonesAccion += `
                        <button onclick="abrirModalAnularDoc(${Number(doc.id)})"
                            class="p-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 transition" title="Anular (Papelera)">
                            <i class="fa-solid fa-trash-can"></i>
                        </button>
                    `;
                }
                if (!esVigente && rol === 'ADMIN') {
                    botonesAccion += `
                        <button onclick="restaurarDocumento(${Number(doc.id)})"
                            class="px-2 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-[10px] transition" title="Restaurar documento">
                            <i class="fa-solid fa-rotate-left mr-1"></i>Restaurar
                        </button>
                    `;
                }

                tr.innerHTML = `
                    <td class="px-5 py-4">
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-[10px] text-gray-400 font-bold">#${escapeHTML(String(doc.id))}</span>
                            <div>
                                <span class="font-bold text-gray-900 dark:text-white text-xs block">${escapeHTML(doc.codigo_doc || 'SIN-CODIGO')}</span>
                                <span class="text-[10px] text-gray-400 uppercase font-semibold">${escapeHTML(doc.nivel_confidencialidad || 'interno')}</span>
                            </div>
                        </div>
                    </td>
                    <td class="px-5 py-4">
                        <div class="max-w-[220px]">
                            <p class="text-xs font-semibold text-gray-800 dark:text-gray-200 truncate" title="${escapeHTML(doc.asunto || doc.nombre_original || '')}">${escapeHTML(doc.asunto || doc.nombre_original || 'documento')}</p>
                            <div class="flex flex-wrap gap-1 mt-1">
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-gray-100 dark:bg-slate-800 text-gray-500 font-medium">${escapeHTML(doc.tipo_documento || 'General')}</span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-brand-50 dark:bg-brand-950 text-brand-600 dark:text-brand-400 font-medium">${escapeHTML(doc.categoria || 'Sin categoría')}</span>
                            </div>
                        </div>
                    </td>
                    <td class="px-5 py-4 text-xs">
                        <span class="font-semibold text-gray-800 dark:text-gray-200 block">${escapeHTML(doc.registrado_por || 'Usuario')}</span>
                        <span class="text-gray-400 text-[10px] flex items-center gap-1">
                            <i class="fa-solid fa-building text-[9px]"></i>
                            ${escapeHTML(doc.dependencia || '')}
                        </span>
                    </td>
                    <td class="px-5 py-4">
                        <div class="flex flex-col gap-1 items-start">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold ${estadoDocClass}">
                                <i class="fa-solid ${esVigente ? 'fa-circle-check text-[9px]' : 'fa-circle-xmark text-[9px]'}"></i>
                                ${escapeHTML(doc.estado_documental || 'vigente')}
                            </span>
                            <span class="text-[9px] px-2 py-0.5 rounded-md font-semibold ${estadoProcClass}">
                                ${escapeHTML(doc.estado_proceso || 'pendiente')}
                            </span>
                            ${!esVigente && doc.motivo_anulacion ? `<span class="text-[10px] text-rose-500 max-w-[160px] truncate" title="${escapeHTML(doc.motivo_anulacion)}">Motivo: ${escapeHTML(doc.motivo_anulacion)}</span>` : ''}
                        </div>
                    </td>
                    <td class="px-5 py-4 text-[11px] text-gray-500 dark:text-gray-400 font-mono">
                        ${escapeHTML(fechaFormateada)}
                    </td>
                    <td class="px-5 py-4 text-center">
                        <div class="inline-flex items-center gap-1.5">
                            ${botonesAccion}
                        </div>
                    </td>
                `;
                tableBody.appendChild(tr);
            });
        } else {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="6" class="px-6 py-12 text-center text-gray-400">
                        <div class="w-12 h-12 mx-auto mb-2 rounded-full bg-gray-100 dark:bg-slate-800 flex items-center justify-center text-lg">
                            <i class="fa-solid ${window.__modoPapelera ? 'fa-trash-can' : 'fa-inbox'}"></i>
                        </div>
                        <p class="text-xs font-semibold">${window.__modoPapelera ? 'La Papelera está vacía.' : 'No se encontraron expedientes con los filtros aplicados.'}</p>
                    </td>
                </tr>
            `;
        }
    } catch (err) {
        console.warn('Error al cargar documentos desde la BD:', err);
        tableBody.innerHTML = `
            <tr>
                <td colspan="6" class="px-6 py-8 text-center text-rose-500 text-xs">
                    <i class="fa-solid fa-circle-exclamation mr-1"></i>
                    ${escapeHTML(err.message || 'No se pudo conectar con la base de datos MySQL.')}
                </td>
            </tr>
        `;
    }
};

let searchDebounceTimer = null;
window.handleRepoFilter = function (query) {
    clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
        cargarDocumentosDesdeBD(query);
    }, 350);
};

// ─────────────────────────────────────────────────────────
// Modales: Editar Metadatos, Anular, Restaurar, Historial
// ─────────────────────────────────────────────────────────
window.abrirModalEditarDoc = function (docId) {
    const doc = window.__repoDocsCache.find(d => Number(d.id) === Number(docId));
    if (!doc) return;

    document.getElementById('edit-doc-id').value = doc.id;
    document.getElementById('edit-doc-codigo').value = doc.codigo_doc || '';
    document.getElementById('edit-doc-fecha').value = doc.fecha_emision || '';
    document.getElementById('edit-doc-tipo').value = doc.tipo_doc_id || '';
    document.getElementById('edit-doc-categoria').value = doc.categoria_id || '';
    document.getElementById('edit-doc-conf').value = doc.nivel_confidencialidad || 'interno';
    document.getElementById('edit-doc-remitente').value = doc.remitente || '';
    document.getElementById('edit-doc-destinatario').value = doc.destinatario || '';
    document.getElementById('edit-doc-asunto').value = doc.asunto || '';
    document.getElementById('edit-doc-palabras').value = doc.palabras_clave || '';

    document.getElementById('modal-editar-doc')?.classList.remove('hidden-view');
};

window.guardarEdicionMetadatos = async function (e) {
    e.preventDefault();
    const payload = {
        documento_id: Number(document.getElementById('edit-doc-id').value),
        codigo_doc: document.getElementById('edit-doc-codigo').value.trim(),
        fecha_emision: document.getElementById('edit-doc-fecha').value,
        tipo_doc_id: document.getElementById('edit-doc-tipo').value,
        categoria_id: document.getElementById('edit-doc-categoria').value,
        nivel_confidencialidad: document.getElementById('edit-doc-conf').value,
        remitente: document.getElementById('edit-doc-remitente').value.trim(),
        destinatario: document.getElementById('edit-doc-destinatario').value.trim(),
        asunto: document.getElementById('edit-doc-asunto').value.trim(),
        palabras_clave: document.getElementById('edit-doc-palabras').value.trim()
    };

    try {
        const res = await apiFetch('/api/documents/edit', { method: 'POST', body: payload });
        showToast(res.message, 'success', res.status);
        cerrarModal('modal-editar-doc');
        cargarDocumentosDesdeBD();
        cargarAuditoriaDesdeBD();
    } catch (err) {
        showToast(err.message || 'Error al editar metadatos.', 'error', err.status || 500);
    }
};

window.abrirModalAnularDoc = function (docId) {
    const doc = window.__repoDocsCache.find(d => Number(d.id) === Number(docId));
    if (!doc) return;

    document.getElementById('anular-doc-id').value = doc.id;
    document.getElementById('anular-doc-codigo').textContent = doc.codigo_doc || `#${doc.id}`;
    document.getElementById('anular-doc-motivo').value = '';
    document.getElementById('modal-anular-doc')?.classList.remove('hidden-view');
};

window.confirmarAnulacionDoc = async function (e) {
    e.preventDefault();
    const docId = Number(document.getElementById('anular-doc-id').value);
    const motivo = document.getElementById('anular-doc-motivo').value.trim();

    try {
        const res = await apiFetch('/api/documents/anular', {
            method: 'POST',
            body: { documento_id: docId, accion: 'anular', motivo_anulacion: motivo }
        });
        showToast(res.message, 'warning', res.status);
        cerrarModal('modal-anular-doc');
        cargarDocumentosDesdeBD();
        cargarMetricasResumen();
        cargarAuditoriaDesdeBD();
    } catch (err) {
        showToast(err.message || 'Error al anular documento.', 'error', err.status || 500);
    }
};

window.restaurarDocumento = async function (docId) {
    try {
        const res = await apiFetch('/api/documents/anular', {
            method: 'POST',
            body: { documento_id: Number(docId), accion: 'restaurar' }
        });
        showToast(res.message, 'success', res.status);
        cargarDocumentosDesdeBD();
        cargarMetricasResumen();
        cargarAuditoriaDesdeBD();
    } catch (err) {
        showToast(err.message || 'Error al restaurar documento.', 'error', err.status || 500);
    }
};

window.abrirModalHistorialDoc = async function (docId) {
    const doc = window.__repoDocsCache.find(d => Number(d.id) === Number(docId));
    const body = document.getElementById('historial-doc-body');
    const titleCode = document.getElementById('historial-doc-codigo');
    if (titleCode) titleCode.textContent = doc?.codigo_doc || `#${docId}`;
    if (body) body.innerHTML = '<p class="text-gray-400 py-4 text-center"><i class="fa-solid fa-circle-notch fa-spin mr-1"></i> Cargando línea de tiempo...</p>';
    document.getElementById('modal-historial-doc')?.classList.remove('hidden-view');

    try {
        const res = await apiFetch('/api/auditoria?documento_id=' + encodeURIComponent(docId));
        const logs = res.data || [];
        if (!logs.length) {
            body.innerHTML = '<p class="text-gray-400 py-6 text-center">No existen eventos registrados para este expediente.</p>';
            return;
        }

        body.innerHTML = logs.map(log => {
            let detHtml = '';
            try {
                const det = JSON.parse(log.detalles_json || '{}');
                if (det.antes && det.despues) {
                    const cambios = Object.keys(det.despues)
                        .filter(k => String(det.antes[k] ?? '') !== String(det.despues[k] ?? ''))
                        .map(k => `<li><strong>${escapeHTML(k)}:</strong> <span class="text-rose-500 line-through">${escapeHTML(String(det.antes[k] ?? '—'))}</span> &rarr; <span class="text-emerald-600 dark:text-emerald-400 font-semibold">${escapeHTML(String(det.despues[k] ?? '—'))}</span></li>`)
                        .join('');
                    if (cambios) detHtml = `<ul class="mt-2 pl-4 list-disc space-y-0.5 text-[11px] text-gray-600 dark:text-gray-300">${cambios}</ul>`;
                } else if (det.motivo_anulacion) {
                    detHtml = `<p class="mt-1 text-[11px] text-rose-500">Motivo: ${escapeHTML(det.motivo_anulacion)}</p>`;
                } else if (det.descripcion) {
                    detHtml = `<p class="mt-1 text-[11px] text-gray-500">${escapeHTML(det.descripcion)}</p>`;
                }
            } catch (e) {}

            return `
                <div class="p-3 rounded-2xl bg-gray-50 dark:bg-slate-800/70 border border-gray-200 dark:border-slate-700">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-gray-900 dark:text-white">${escapeHTML(log.accion)}</span>
                        <span class="font-mono text-[10px] text-gray-400">${escapeHTML((log.created_at || '').substring(0, 19))}</span>
                    </div>
                    <p class="text-[11px] text-gray-500 mt-0.5">Por: <strong>${escapeHTML(log.usuario_nombre || 'Sistema')}</strong> • IP: ${escapeHTML(log.direccion_ip || '127.0.0.1')}</p>
                    ${detHtml}
                </div>
            `;
        }).join('');
    } catch (err) {
        body.innerHTML = `<p class="text-rose-500 py-4 text-center">${escapeHTML(err.message || 'Error al cargar historial.')}</p>`;
    }
};

window.exportarRepositorioCSV = function () {
    if (!window.__repoDocsCache.length) {
        showToast('No hay documentos en la vista actual para exportar.', 'warning');
        return;
    }

    const headers = ['ID', 'Codigo', 'Archivo', 'Tipo', 'Categoria', 'Dependencia', 'Confidencialidad', 'Estado', 'Asunto', 'FechaEmision', 'RegistradoPor'];
    const esc = v => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const rows = window.__repoDocsCache.map(d => [
        d.id, d.codigo_doc, d.nombre_original, d.tipo_documento, d.categoria,
        d.dependencia, d.nivel_confidencialidad, d.estado_documental,
        d.asunto, d.fecha_emision || d.created_at, d.registrado_por
    ].map(esc).join(','));

    const csv = '\uFEFF' + [headers.join(','), ...rows].join('\r\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `docuflow_repositorio_${new Date().toISOString().slice(0, 10)}.csv`;
    a.click();
    URL.revokeObjectURL(url);
    showToast('Archivo CSV exportado correctamente.', 'success');
};

/**
 * Carga de logs de auditoría desde la base de datos (tabla auditoria_acciones)
 */
window.cargarAuditoriaDesdeBD = async function () {
    const container = document.getElementById('auditoria-logs-container');
    if (!container) return;

    try {
        const res = await apiFetch('/api/auditoria');
        const logs = res.data || [];

        if (Array.isArray(logs) && logs.length > 0) {
            container.innerHTML = '';
            logs.forEach(log => {
                const item = document.createElement('div');
                item.className = 'glass-card p-4 rounded-2xl border border-gray-200 dark:border-slate-800 flex items-center justify-between text-xs hover:border-brand-500/50 transition-colors animate-fade-in';

                let iconClass = 'fa-solid fa-shield text-indigo-500';
                if (log.accion === 'LOGIN') iconClass = 'fa-solid fa-right-to-bracket text-emerald-500';
                if (log.accion === 'LOGOUT') iconClass = 'fa-solid fa-arrow-right-from-bracket text-gray-400';
                if (log.accion === 'DOCUMENTO_REGISTRADO') iconClass = 'fa-solid fa-file-circle-plus text-brand-500';
                if (log.accion === 'METADATOS_EDITADOS') iconClass = 'fa-solid fa-pen-to-square text-amber-500';
                if (log.accion === 'DOCUMENTO_DESCARGADO' || log.accion === 'DOCUMENTO_VISUALIZADO') iconClass = 'fa-solid fa-file-arrow-down text-purple-500';
                if (log.accion === 'DOCUMENTO_ANULADO') iconClass = 'fa-solid fa-ban text-rose-500';
                if (log.accion === 'DOCUMENTO_RESTAURADO') iconClass = 'fa-solid fa-rotate-left text-emerald-500';

                const fechaLog = log.created_at ? log.created_at.substring(0, 19).replace('T', ' ') : '';
                const docRef = log.codigo_doc ? ` • Doc: <strong>${escapeHTML(log.codigo_doc)}</strong>` : '';

                item.innerHTML = `
                    <div class="flex items-center gap-4">
                        <div class="w-8 h-8 rounded-full bg-gray-100 dark:bg-slate-800 flex items-center justify-center shrink-0">
                            <i class="${iconClass}"></i>
                        </div>
                        <div>
                            <p class="font-bold text-gray-900 dark:text-white">
                                ${escapeHTML(log.accion)} ${docRef}
                            </p>
                            <p class="text-gray-400 text-[11px]">
                                Usuario: <span class="font-semibold text-gray-700 dark:text-gray-300">${escapeHTML(log.usuario_nombre || 'Sistema')}</span>
                                • IP: <span class="font-mono">${escapeHTML(log.direccion_ip || '127.0.0.1')}</span>
                            </p>
                        </div>
                    </div>
                    <span class="text-gray-400 font-mono text-[11px] shrink-0">${escapeHTML(fechaLog)}</span>
                `;
                container.appendChild(item);
            });
        } else {
            container.innerHTML = `
                <div class="p-8 text-center text-gray-400 text-xs">
                    No se registran eventos de auditoría en la base de datos.
                </div>
            `;
        }
    } catch (e) {
        console.warn('Error al cargar auditoría:', e);
        if (e.status === 403) {
            container.innerHTML = `
                <div class="p-6 text-center text-amber-500 bg-amber-50/50 dark:bg-amber-950/20 rounded-2xl border border-amber-200 dark:border-amber-800/40 text-xs">
                    <i class="fa-solid fa-lock mr-1.5"></i> Su rol actual no dispone de permisos para consultar la bitácora de auditoría.
                </div>
            `;
        }
    }
};

/**
 * Carga de métricas reales del resumen operativo desde MySQL
 */
window.cargarMetricasResumen = async function () {
    try {
        const res = await apiFetch('/api/resumen');
        if (res.ok && res.data?.kpis) {
            const k = res.data.kpis;
            const docEl = document.getElementById('kpi-total-docs');
            const usrEl = document.getElementById('kpi-total-users');
            const tipEl = document.getElementById('kpi-total-types');
            const audEl = document.getElementById('kpi-total-audits');

            if (docEl) docEl.textContent = k.total_documentos;
            if (usrEl) usrEl.textContent = k.total_usuarios;
            if (tipEl) tipEl.textContent = k.total_tipos;
            if (audEl) audEl.textContent = k.total_auditorias;
        }
    } catch (e) {
        console.warn('Error al cargar métricas de resumen:', e);
    }
};
