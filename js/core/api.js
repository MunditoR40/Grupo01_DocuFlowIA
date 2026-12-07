/* ==================================================================
   DocuFlow AI — CAPA DE COMUNICACIÓN API CON PERSISTENCIA REAL (MySQL)
   ------------------------------------------------------------------
   Peticiones fetch() reales hacia los endpoints nativos PHP en php/api/...
   Registra cada petición en la Mini-Consola HTTP colapsable del Dashboard.
   ================================================================== */
'use strict';

const API_ENDPOINTS = {
    '/api/auth/login':        'php/api/auth.php?action=login',
    '/api/auth/me':           'php/api/auth.php?action=me',
    '/api/auth/logout':       'php/api/auth.php?action=logout',
    '/api/publico/buscar':    'php/api/publico_buscar.php',
    '/api/documents/process': 'php/api/documentos.php?action=process',
    '/api/documents/store':   'php/api/documentos.php',
    '/api/documents':         'php/api/documentos.php',
    '/api/documents/catalogo':'php/api/documentos.php?action=catalogo',
    '/api/documents/edit':    'php/api/editar_metadatos.php',
    '/api/documents/anular':  'php/api/anular_documento.php',
    '/api/resumen':           'php/api/resumen.php',
    '/api/auditoria':         'php/api/auditoria.php',
    '/api/chat/rag':          'php/api/chat.php',
    '/api/usuarios':          'php/api/usuarios.php',
    '/api/catalogos':         'php/api/catalogos.php'
};

/**
 * Resuelve rutas abstractas (ej: /api/documents?q=oficio) al script real en php/api/...
 */
function resolveApiTarget(endpoint) {
    if (!endpoint) return 'php/api/documentos.php';

    const [pathPart, queryPart] = endpoint.split('?');
    const mapped = API_ENDPOINTS[pathPart] || (pathPart.startsWith('php/') ? pathPart : null);

    if (mapped) {
        const [targetPath, targetQuery] = mapped.split('?');
        const params = new URLSearchParams(targetQuery || '');

        if (queryPart) {
            const extraParams = new URLSearchParams(queryPart);
            for (const [key, value] of extraParams.entries()) {
                params.set(key, value);
            }
        }

        const queryString = params.toString();
        return queryString ? `${targetPath}?${queryString}` : targetPath;
    }

    return endpoint;
}

/**
 * Registra cada petición HTTP real en la Mini-Consola del Dashboard (si existe en el DOM).
 */
window.logHttpRequest = function (method, url, status, ms, detail = '') {
    const list = document.getElementById('http-console-logs');
    const counter = document.getElementById('http-console-count');
    if (!list) return;

    const now = new Date();
    const hora = now.toTimeString().slice(0, 8);
    const ok = status >= 200 && status < 300;
    const badgeClass = ok
        ? 'bg-emerald-500/20 text-emerald-400 border-emerald-500/30'
        : (status === 401 || status === 403 ? 'bg-amber-500/20 text-amber-400 border-amber-500/30' : 'bg-rose-500/20 text-rose-400 border-rose-500/30');

    const row = document.createElement('div');
    row.className = 'flex items-center justify-between gap-2 py-1 border-b border-slate-800/80 text-[11px] font-mono';
    row.innerHTML = `
        <div class="flex items-center gap-2 min-w-0">
            <span class="text-slate-500 shrink-0">${hora}</span>
            <span class="px-1.5 py-0.5 rounded bg-slate-800 text-sky-400 font-bold shrink-0">${escapeHTML(method)}</span>
            <span class="text-slate-200 truncate" title="${escapeHTML(url)}">${escapeHTML(url)}</span>
            ${detail ? `<span class="text-slate-400 truncate hidden md:inline">— ${escapeHTML(detail)}</span>` : ''}
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <span class="text-slate-500">${ms}ms</span>
            <span class="px-1.5 py-0.5 rounded border font-bold ${badgeClass}">${status || 'ERR'}</span>
        </div>
    `;

    // Quitar mensaje vacío inicial si existe
    const empty = list.querySelector('[data-empty-console]');
    if (empty) empty.remove();

    list.prepend(row);
    while (list.children.length > 40) {
        list.removeChild(list.lastChild);
    }
    if (counter) {
        counter.textContent = String(list.children.length);
    }
};

window.toggleHttpConsole = function () {
    const body = document.getElementById('http-console-body');
    const icon = document.getElementById('http-console-chevron');
    if (!body) return;
    const hidden = body.classList.toggle('hidden-view');
    if (icon) {
        icon.className = `fa-solid ${hidden ? 'fa-chevron-up' : 'fa-chevron-down'} text-[10px]`;
    }
};

window.clearHttpConsole = function () {
    const list = document.getElementById('http-console-logs');
    const counter = document.getElementById('http-console-count');
    if (list) {
        list.innerHTML = '<p data-empty-console class="text-slate-500 text-[11px] font-mono py-2">Esperando peticiones HTTP reales...</p>';
    }
    if (counter) counter.textContent = '0';
};

window.apiFetch = async function (endpoint, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const body = options.body || null;
    const t0 = performance.now();

    if (options.forceError500) {
        const errObj = {
            ok: false,
            status: 500,
            message: 'Error de prueba forzado (HTTP 500): Fallo de servicio simulado para verificación.'
        };
        window.logHttpRequest(method, endpoint, 500, 1, 'Error forzado');
        throw errObj;
    }

    const phpTarget = resolveApiTarget(endpoint);

    const fetchOptions = {
        method: method,
        credentials: 'same-origin',
        headers: {
            'Accept': 'application/json'
        }
    };

    const csrfToken = localStorage.getItem(CONFIG.STORAGE_KEYS.CSRF) || sessionStorage.getItem(CONFIG.STORAGE_KEYS.CSRF);
    if (csrfToken && method !== 'GET') {
        fetchOptions.headers['X-CSRF-Token'] = csrfToken;
    }

    if (body) {
        if (body instanceof FormData) {
            fetchOptions.body = body;
        } else {
            fetchOptions.headers['Content-Type'] = 'application/json';
            fetchOptions.body = JSON.stringify(body);
        }
    }

    try {
        const response = await fetch(phpTarget, fetchOptions);
        const ms = Math.round(performance.now() - t0);
        const data = await response.json().catch(() => ({}));

        window.logHttpRequest(method, phpTarget, response.status, ms, data.message || '');

        if (!response.ok) {
            throw {
                ok: false,
                status: response.status,
                message: data.message || `Error del servidor (HTTP ${response.status})`,
                data: data.data || null
            };
        }

        return {
            ok: true,
            status: response.status,
            message: data.message || 'Operación exitosa',
            data: data.data !== undefined ? data.data : data
        };

    } catch (error) {
        if (error && error.status !== undefined) {
            throw error;
        }

        const ms = Math.round(performance.now() - t0);
        window.logHttpRequest(method, phpTarget, 0, ms, 'Error de red');
        console.error('[DocuFlow API Error]', error);
        throw {
            ok: false,
            status: 0,
            message: 'No se pudo conectar con el servidor web o el servicio MySQL.'
        };
    }
};
