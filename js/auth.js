/**
 * Módulo de Autenticación, Sesión de Servidor y Visibilidad por Rol.
 * DocuFlow AI - Sprint 1 (Rojas León Angel Edmundo)
 *
 * Depende de js/api.js (apiFetch con credentials: 'same-origin').
 * No almacena tokens ni credenciales en localStorage.
 */
'use strict';

(function (global) {
    let currentUser = null;

    function getUsuarioActual() {
        return currentUser;
    }

    /**
     * Inicia sesión contra POST api/login.php.
     */
    async function login(email, password) {
        const res = await global.DocuFlowAPI.apiFetch('api/login.php', {
            method: 'POST',
            body: {
                email: String(email || '').trim(),
                password: String(password || ''),
            },
        });

        currentUser = res.usuario || null;
        if (currentUser) {
            applyRoleVisibility(currentUser);
            global.dispatchEvent(new CustomEvent('docuflow:auth-changed', { detail: currentUser }));
        }
        return res;
    }

    /**
     * Verifica la sesión activa contra GET api/session.php.
     * Devuelve el usuario autenticado o null si no hay sesión / expiró.
     */
    async function checkSession() {
        try {
            const res = await global.DocuFlowAPI.apiFetch('api/session.php', {
                method: 'GET',
            });
            currentUser = res.usuario || null;
            if (currentUser) {
                applyRoleVisibility(currentUser);
            }
            global.dispatchEvent(new CustomEvent('docuflow:auth-changed', { detail: currentUser }));
            return currentUser;
        } catch (err) {
            currentUser = null;
            global.dispatchEvent(new CustomEvent('docuflow:auth-changed', { detail: null }));
            return null;
        }
    }

    /**
     * Cierra sesión en el servidor (POST api/logout.php) y limpia estado en memoria.
     */
    async function logout() {
        try {
            await global.DocuFlowAPI.apiFetch('api/logout.php', {
                method: 'POST',
            });
        } finally {
            currentUser = null;
            global.dispatchEvent(new CustomEvent('docuflow:auth-changed', { detail: null }));
        }
    }

    /**
     * Ajusta la visibilidad de pestañas, botones y bloques del DOM según el rol real
     * devuelto por el servidor (ADMIN, OPERADOR, CONSULTOR).
     *
     * Soporta atributos:
     *  - data-roles="ADMIN,OPERADOR"
     *  - data-role-only="ADMIN"
     */
    function applyRoleVisibility(usuario) {
        const rol = String(usuario?.rol || '').toUpperCase();

        document.querySelectorAll('[data-roles]').forEach((el) => {
            const allowed = el
                .getAttribute('data-roles')
                .split(',')
                .map((r) => r.trim().toUpperCase())
                .filter(Boolean);
            el.classList.toggle('hidden', !allowed.includes(rol));
        });

        document.querySelectorAll('[data-role-only]').forEach((el) => {
            const required = el.getAttribute('data-role-only').trim().toUpperCase();
            el.classList.toggle('hidden', rol !== required);
        });

        // Actualizar etiquetas de perfil si existen en el header/sidebar
        const nameEl = document.getElementById('user-name-label');
        const roleEl = document.getElementById('user-role-label');
        const depEl = document.getElementById('user-dep-label');

        if (nameEl && usuario) nameEl.textContent = usuario.nombre || '';
        if (roleEl && usuario) roleEl.textContent = usuario.rol || '';
        if (depEl && usuario) depEl.textContent = usuario.dependencia || '';
    }

    function hasRole(...roles) {
        if (!currentUser) return false;
        const userRol = String(currentUser.rol || '').toUpperCase();
        return roles.map((r) => String(r).toUpperCase()).includes(userRol);
    }

    global.DocuFlowAuth = {
        login,
        logout,
        checkSession,
        getUsuarioActual,
        applyRoleVisibility,
        hasRole,
    };
})(window);
