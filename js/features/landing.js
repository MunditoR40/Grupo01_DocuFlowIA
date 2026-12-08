/* ==================================================================
   DocuFlow AI — BÚSQUEDA PÚBLICA EN LANDING (Conectada a MySQL)
   ------------------------------------------------------------------
   Consulta exclusivamente documentos con nivel_confidencialidad = 'publico'
   y deleted_at IS NULL mediante php/api/publico_buscar.php.
   ================================================================== */
'use strict';

let heroSearchTimer = null;

window.handleHeroQuickSearch = (query) => {
    const list = document.getElementById('quick-search-list');
    const res = document.getElementById('quick-search-results');
    const q = (query || '').trim();

    if (!list || !res) return;

    if (!q) {
        res.classList.add('hidden-view');
        return;
    }

    clearTimeout(heroSearchTimer);
    heroSearchTimer = setTimeout(async () => {
        list.innerHTML = `<p class="text-gray-400 py-1 text-xs"><i class="fa-solid fa-circle-notch fa-spin mr-1"></i> Buscando documentos públicos en MySQL...</p>`;
        res.classList.remove('hidden-view');

        try {
            const response = await apiFetch('/api/publico/buscar?q=' + encodeURIComponent(q));
            const matches = response.data || [];

            if (!Array.isArray(matches) || matches.length === 0) {
                list.innerHTML = `<p class="text-gray-400 py-1">No se encontraron documentos públicos con "${escapeHTML(q)}".</p>`;
            } else {
                list.innerHTML = matches.map(d => `
                    <div class="p-2.5 rounded-lg bg-gray-50 dark:bg-slate-800 flex items-center justify-between hover:bg-brand-50 dark:hover:bg-slate-700 cursor-pointer transition-colors"
                         onclick="showToast('Documento público: ${escapeHTML(d.codigo_doc || '')} (${escapeHTML(d.dependencia || '')})', 'info')">
                        <div class="min-w-0 pr-2">
                            <span class="font-bold text-gray-800 dark:text-gray-200 block truncate">${escapeHTML(d.codigo_doc || 'SIN-CODIGO')}</span>
                            <span class="text-[10px] text-gray-500 dark:text-gray-400 block truncate">${escapeHTML(d.asunto || d.nombre_original || '')}</span>
                            <span class="text-[9px] text-emerald-600 dark:text-emerald-400 font-semibold">${escapeHTML(d.dependencia || '')} • Público</span>
                        </div>
                        <span class="text-[10px] px-2 py-0.5 rounded bg-brand-100 dark:bg-brand-950 text-brand-600 dark:text-brand-300 font-bold shrink-0">${escapeHTML(d.tipo_documento || 'General')}</span>
                    </div>
                `).join('');
            }
        } catch (err) {
            list.innerHTML = `<p class="text-rose-400 py-1 text-xs">${escapeHTML(err.message || 'Error al consultar documentos públicos.')}</p>`;
        }
    }, 300);
};

window.triggerQuickSearchAlert = () => {
    const input = document.getElementById('hero-quick-search');
    if (input && input.value.trim()) {
        window.handleHeroQuickSearch(input.value);
    } else {
        showToast('Escribe un término para buscar en los documentos públicos.', 'warning');
    }
};

window.toggleMobileMenu = () => {
    const m = document.getElementById('mobile-menu');
    const icon = document.getElementById('mobile-menu-icon');
    const isHidden = m.classList.toggle('hidden-view');
    if (icon) {
        icon.className = `fa-solid ${isHidden ? 'fa-bars' : 'fa-xmark'} text-xl`;
    }
};
