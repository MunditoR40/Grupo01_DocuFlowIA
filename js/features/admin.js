/* ==================================================================
   DocuFlow AI — PANEL DE ADMINISTRACIÓN (Solo rol ADMIN)
   ------------------------------------------------------------------
   CRUD de Usuarios (sin borrado físico) y Catálogos (Dependencias,
   Tipos de Documento y Categorías) conectados a MySQL.
   ================================================================== */
'use strict';

window.__adminCache = {
    usuarios: [],
    roles: [],
    dependencias: []
};

window.cerrarModal = function (id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('hidden-view');
};

window.cargarPanelAdmin = async function () {
    const tbody = document.getElementById('admin-users-tbody');
    if (!tbody) return;

    try {
        const [resUsers, resCats] = await Promise.all([
            apiFetch('/api/usuarios'),
            apiFetch('/api/catalogos')
        ]);

        if (resUsers.ok && resUsers.data) {
            window.__adminCache.usuarios = resUsers.data.usuarios || [];
            window.__adminCache.roles = resUsers.data.roles || [];
            window.__adminCache.dependencias = resUsers.data.dependencias || [];
            renderTablaUsuarios(window.__adminCache.usuarios);
            poblarSelectsUsuarioModal();
        }

        if (resCats.ok && resCats.data) {
            renderListaCatalogo('dependencias', resCats.data.dependencias || []);
            renderListaCatalogo('tipos_documento', resCats.data.tipos_documento || []);
            renderListaCatalogo('categorias', resCats.data.categorias || []);
        }
    } catch (err) {
        if (err.status !== 403) {
            showToast(err.message || 'Error al cargar el panel de Administración.', 'error', err.status || 500);
        }
    }
};

function renderTablaUsuarios(usuarios) {
    const tbody = document.getElementById('admin-users-tbody');
    if (!tbody) return;

    if (!usuarios.length) {
        tbody.innerHTML = '<tr><td colspan="5" class="px-5 py-8 text-center text-gray-400">No hay usuarios registrados.</td></tr>';
        return;
    }

    tbody.innerHTML = usuarios.map(u => {
        const activo = Number(u.activo) === 1;
        const badgeEstado = activo
            ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-400'
            : 'bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-400';
        const badgeRol = u.rol_codigo === 'ADMIN'
            ? 'bg-purple-100 text-purple-700 dark:bg-purple-950 dark:text-purple-300'
            : (u.rol_codigo === 'OPERADOR'
                ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300'
                : 'bg-teal-100 text-teal-700 dark:bg-teal-950 dark:text-teal-300');

        return `
            <tr class="hover:bg-gray-50 dark:hover:bg-slate-800/40 transition-colors">
                <td class="px-5 py-3.5">
                    <p class="font-bold text-gray-900 dark:text-white">${escapeHTML(u.nombre)}</p>
                    <p class="text-[11px] text-gray-400">${escapeHTML(u.email)}</p>
                </td>
                <td class="px-5 py-3.5">
                    <span class="px-2 py-0.5 rounded-md font-bold text-[10px] ${badgeRol}">${escapeHTML(u.rol_codigo)}</span>
                </td>
                <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">${escapeHTML(u.dependencia_nombre)}</td>
                <td class="px-5 py-3.5">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${badgeEstado}">
                        ${activo ? 'Activo' : 'Inactivo'}
                    </span>
                </td>
                <td class="px-5 py-3.5 text-center">
                    <div class="inline-flex items-center gap-1.5">
                        <button onclick="abrirModalUsuario(${Number(u.id)})"
                            class="px-2.5 py-1 rounded-lg bg-brand-50 hover:bg-brand-100 dark:bg-brand-950/60 text-brand-600 dark:text-brand-400 font-semibold text-[11px]">
                            <i class="fa-solid fa-pen"></i> Editar
                        </button>
                        <button onclick="toggleEstadoUsuario(${Number(u.id)})"
                            class="px-2.5 py-1 rounded-lg ${activo ? 'bg-rose-50 hover:bg-rose-100 text-rose-600 dark:bg-rose-950/50 dark:text-rose-400' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-600 dark:bg-emerald-950/50 dark:text-emerald-400'} font-semibold text-[11px]">
                            <i class="fa-solid ${activo ? 'fa-user-slash' : 'fa-user-check'}"></i> ${activo ? 'Desactivar' : 'Activar'}
                        </button>
                    </div>
                </td>
            </tr>
        `;
    }).join('');
}

function poblarSelectsUsuarioModal() {
    const selRol = document.getElementById('usr-rol');
    const selDep = document.getElementById('usr-dependencia');
    if (selRol) {
        selRol.innerHTML = window.__adminCache.roles
            .map(r => `<option value="${r.id}">${escapeHTML(r.codigo)} — ${escapeHTML(r.nombre)}</option>`)
            .join('');
    }
    if (selDep) {
        selDep.innerHTML = window.__adminCache.dependencias
            .map(d => `<option value="${d.id}">${escapeHTML(d.nombre)}</option>`)
            .join('');
    }
}

window.abrirModalUsuario = function (userId = null) {
    poblarSelectsUsuarioModal();
    const modal = document.getElementById('modal-usuario');
    const titulo = document.getElementById('modal-usuario-titulo');
    const passHint = document.getElementById('usr-pass-hint');
    const passInput = document.getElementById('usr-password');

    if (userId) {
        const u = window.__adminCache.usuarios.find(item => Number(item.id) === Number(userId));
        if (!u) return;
        document.getElementById('usr-id').value = u.id;
        document.getElementById('usr-nombre').value = u.nombre;
        document.getElementById('usr-email').value = u.email;
        document.getElementById('usr-rol').value = u.rol_id;
        document.getElementById('usr-dependencia').value = u.dependencia_id;
        passInput.value = '';
        passInput.required = false;
        if (passHint) passHint.textContent = '(dejar vacío para mantener la actual)';
        if (titulo) titulo.innerHTML = '<i class="fa-solid fa-user-pen text-brand-500"></i> Editar Usuario';
    } else {
        document.getElementById('usr-id').value = '';
        document.getElementById('usr-nombre').value = '';
        document.getElementById('usr-email').value = '';
        passInput.value = '';
        passInput.required = true;
        if (passHint) passHint.textContent = '(mín. 6 caracteres)';
        if (titulo) titulo.innerHTML = '<i class="fa-solid fa-user-plus text-brand-500"></i> Nuevo Usuario';
    }

    if (modal) modal.classList.remove('hidden-view');
};

window.guardarUsuario = async function (e) {
    e.preventDefault();
    const id = document.getElementById('usr-id').value;
    const payload = {
        accion: id ? 'editar' : 'crear',
        id: id ? Number(id) : undefined,
        nombre: document.getElementById('usr-nombre').value.trim(),
        email: document.getElementById('usr-email').value.trim(),
        password: document.getElementById('usr-password').value,
        rol_id: Number(document.getElementById('usr-rol').value),
        dependencia_id: Number(document.getElementById('usr-dependencia').value)
    };

    try {
        const res = await apiFetch('/api/usuarios', { method: 'POST', body: payload });
        showToast(res.message, 'success', res.status);
        cerrarModal('modal-usuario');
        cargarPanelAdmin();
        if (typeof cargarMetricasResumen === 'function') cargarMetricasResumen();
    } catch (err) {
        showToast(err.message || 'Error al guardar usuario.', 'error', err.status || 500);
    }
};

window.toggleEstadoUsuario = async function (id) {
    try {
        const res = await apiFetch('/api/usuarios', {
            method: 'POST',
            body: { accion: 'toggle', id: Number(id) }
        });
        showToast(res.message, 'info', res.status);
        cargarPanelAdmin();
    } catch (err) {
        showToast(err.message || 'No se pudo cambiar el estado del usuario.', 'error', err.status || 500);
    }
};

function renderListaCatalogo(catalogo, items) {
    const container = document.getElementById(`list-cat-${catalogo}`);
    if (!container) return;

    if (!items.length) {
        container.innerHTML = '<p class="text-gray-400 text-[11px]">Sin registros.</p>';
        return;
    }

    container.innerHTML = items.map(item => {
        const activo = Number(item.activo) === 1;
        return `
            <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-gray-50 dark:bg-slate-800/70 border border-gray-100 dark:border-slate-700/60">
                <span class="${activo ? 'text-gray-800 dark:text-gray-200 font-medium' : 'text-gray-400 line-through'} truncate">${escapeHTML(item.nombre)}</span>
                <button onclick="toggleItemCatalogo('${catalogo}', ${Number(item.id)})"
                    class="text-[10px] font-bold px-2 py-0.5 rounded-lg shrink-0 ${activo ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-400' : 'bg-gray-200 text-gray-600 dark:bg-slate-700 dark:text-gray-300'}">
                    ${activo ? 'Activo' : 'Inactivo'}
                </button>
            </div>
        `;
    }).join('');
}

window.crearItemCatalogo = async function (e, catalogo) {
    e.preventDefault();
    const input = document.getElementById(`new-cat-${catalogo}`);
    if (!input || !input.value.trim()) return;

    try {
        const res = await apiFetch('/api/catalogos', {
            method: 'POST',
            body: { accion: 'crear', catalogo: catalogo, nombre: input.value.trim() }
        });
        input.value = '';
        showToast(res.message, 'success', res.status);
        cargarPanelAdmin();
        if (typeof cargarCatalogosEnFiltros === 'function') cargarCatalogosEnFiltros();
    } catch (err) {
        showToast(err.message || 'Error al agregar elemento.', 'error', err.status || 500);
    }
};

window.toggleItemCatalogo = async function (catalogo, id) {
    try {
        const res = await apiFetch('/api/catalogos', {
            method: 'POST',
            body: { accion: 'toggle', catalogo: catalogo, id: Number(id) }
        });
        showToast(res.message, 'info', res.status);
        cargarPanelAdmin();
        if (typeof cargarCatalogosEnFiltros === 'function') cargarCatalogosEnFiltros();
    } catch (err) {
        showToast(err.message || 'Error al actualizar catálogo.', 'error', err.status || 500);
    }
};
