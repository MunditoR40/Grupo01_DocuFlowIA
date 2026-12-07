/**
 * Cliente HTTP real (fetch + cookies de sesión) y Mini-Consola HTTP en tiempo real.
 * DocuFlow AI - Sprint 1 (Rojas León Angel Edmundo)
 *
 * Sin fakeFetch() ni tokens en localStorage: toda autenticación viaja en la cookie
 * PHPSESSID gestionada por el servidor mediante credentials: 'same-origin'.
 */
'use strict';

(function (global) {
    const MAX_CONSOLE_ENTRIES = 80;
    const httpLogs = [];

    const STATUS_TEXT_MAP = {
        200: 'OK',
        201: 'Created',
        204: 'No Content',
        400: 'Bad Request',
        401: 'Unauthorized',
        403: 'Forbidden',
        404: 'Not Found',
        405: 'Method Not Allowed',
        409: 'Conflict',
        413: 'Payload Too Large',
        415: 'Unsupported Media Type',
        500: 'Internal Server Error',
    };

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function getStatusBadgeClass(status) {
        if (status >= 200 && status < 300) return 'text-emerald-400';
        if (status === 409) return 'text-amber-400';
        if (status >= 400 && status < 500) return 'text-rose-400';
        return 'text-red-500';
    }

    /**
     * Registra una petición real en la Mini-Consola HTTP y actualiza el DOM si existe.
     */
    function logHttpEvent({ method, url, status, statusText, durationMs, detail }) {
        const now = new Date();
        const timestamp = now.toTimeString().slice(0, 8);
        const resolvedText = statusText || STATUS_TEXT_MAP[status] || '';

        const entry = {
            id: `${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
            timestamp,
            method: String(method || 'GET').toUpperCase(),
            url: String(url || ''),
            status: Number(status || 0),
            statusText: resolvedText,
            durationMs: Math.round(Number(durationMs || 0)),
            detail: detail ? String(detail) : '',
        };

        httpLogs.unshift(entry);
        if (httpLogs.length > MAX_CONSOLE_ENTRIES) {
            httpLogs.length = MAX_CONSOLE_ENTRIES;
        }

        renderHttpConsole();

        global.dispatchEvent(new CustomEvent('docuflow:http-log', { detail: entry }));
        return entry;
    }

    function renderHttpConsole() {
        const container = document.getElementById('http-console-logs')
            || document.getElementById('mini-console-logs')
            || document.getElementById('mini-console-body');

        const counter = document.getElementById('http-console-count');
        if (counter) {
            counter.textContent = String(httpLogs.length);
        }

        if (!container) return;

        if (httpLogs.length === 0) {
            container.innerHTML = '<div class="text-xs text-slate-400 font-mono">Sin peticiones HTTP registradas todavía.</div>';
            return;
        }

        container.innerHTML = httpLogs
            .map((item) => {
                const colorClass = getStatusBadgeClass(item.status);
                const statusLabel = item.status > 0
                    ? `${item.status} ${item.statusText}`.trim()
                    : 'NETWORK ERROR';
                const detailHtml = item.detail
                    ? `<span class="text-slate-400 truncate max-w-xs"> — ${escapeHtml(item.detail)}</span>`
                    : '';

                return `<div class="flex items-center gap-2 text-xs font-mono py-1 border-b border-slate-800/70">
                    <span class="text-slate-500 shrink-0">[${escapeHtml(item.timestamp)}]</span>
                    <span class="text-sky-400 font-bold shrink-0">${escapeHtml(item.method)}</span>
                    <span class="text-slate-200 truncate">${escapeHtml(item.url)}</span>
                    <span class="text-slate-500 shrink-0">&rarr;</span>
                    <span class="${colorClass} font-semibold shrink-0">${escapeHtml(statusLabel)}</span>
                    <span class="text-slate-500 shrink-0">(${item.durationMs} ms)</span>
                    ${detailHtml}
                </div>`;
            })
            .join('');
    }

    function clearHttpConsole() {
        httpLogs.length = 0;
        renderHttpConsole();
    }

    /**
     * Construye una URL con parámetros GET omitiendo valores vacíos o nulos.
     */
    function buildQueryUrl(basePath, params = {}) {
        const usp = new URLSearchParams();
        Object.entries(params || {}).forEach(([key, val]) => {
            if (val !== undefined && val !== null && String(val).trim() !== '') {
                usp.set(key, String(val).trim());
            }
        });
        const qs = usp.toString();
        return qs ? `${basePath}?${qs}` : basePath;
    }

    /**
     * Cliente fetch() real hacia los endpoints PHP en api/.
     * Siempre envía cookies de sesión (credentials: 'same-origin') y registra en Mini-Consola HTTP.
     */
    async function apiFetch(url, options = {}) {
        const method = String(options.method || 'GET').toUpperCase();
        const isFormData = options.body instanceof FormData;
        const headers = Object.assign(
            { Accept: 'application/json' },
            options.headers || {}
        );

        let bodyToSend = options.body;
        if (bodyToSend !== undefined && bodyToSend !== null && !isFormData && typeof bodyToSend === 'object') {
            headers['Content-Type'] = 'application/json';
            bodyToSend = JSON.stringify(bodyToSend);
        }

        const start = performance.now();
        let response;

        try {
            response = await fetch(url, {
                method,
                credentials: 'same-origin',
                headers,
                body: method === 'GET' || method === 'HEAD' ? undefined : bodyToSend,
            });
        } catch (networkErr) {
            const elapsed = performance.now() - start;
            logHttpEvent({
                method,
                url,
                status: 0,
                statusText: 'NETWORK ERROR',
                durationMs: elapsed,
                detail: networkErr.message,
            });
            throw {
                ok: false,
                status: 0,
                error: 'No se pudo conectar con el servidor. Verifique que Apache/MySQL estén activos.',
            };
        }

        const elapsed = performance.now() - start;
        const contentType = response.headers.get('content-type') || '';
        const isJson = contentType.includes('application/json');
        const payload = isJson ? await response.json().catch(() => ({})) : await response.text();

        const detailMsg = isJson
            ? (payload.error || payload.advertencia || payload.mensaje || '')
            : '';

        logHttpEvent({
            method,
            url,
            status: response.status,
            statusText: response.statusText,
            durationMs: elapsed,
            detail: detailMsg,
        });

        if (!response.ok) {
            const err = Object.assign(
                {
                    ok: false,
                    status: response.status,
                    error: (isJson && (payload.error || payload.advertencia)) || `Error HTTP ${response.status}`,
                },
                isJson ? payload : {}
            );
            throw err;
        }

        return Object.assign(
            { status: response.status },
            isJson ? payload : { ok: true, raw: payload }
        );
    }

    global.DocuFlowAPI = {
        apiFetch,
        buildQueryUrl,
        logHttpEvent,
        renderHttpConsole,
        clearHttpConsole,
        getLogs: () => httpLogs.slice(),
        escapeHtml,
    };

    // Alias global directo para módulos hermanos
    global.apiFetch = apiFetch;
})(window);
