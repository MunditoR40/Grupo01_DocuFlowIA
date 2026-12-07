/**
 * Módulo de Administración (solo ADMIN): Gestión de Usuarios y Catálogos.
 * DocuFlow AI - Sprint 1 (Rojas León Angel Edmundo)
 */
'use strict';

(function (global) {
    /**
     * Lista usuarios y roles (solo ADMIN).
     */
    async function listarUsuarios(filtros = {}) {
        const url = global.DocuFlowAPI.buildQueryUrl('api/usuarios.php', filtros);
        return global.DocuFlowAPI.apiFetch(url, { method: 'GET' });
    }

    /**
     * Crea un usuario nuevo con password_hash() en el servidor (solo ADMIN).
     */
    async function crearUsuario(datos) {
        return global.DocuFlowAPI.apiFetch('api/usuarios.php', {
            method: 'POST',
            body: datos,
        });
    }

    /**
     * Actualiza datos de un usuario existente (solo ADMIN).
     */
    async function actualizarUsuario(id, datos) {
        return global.DocuFlowAPI.apiFetch('api/usuarios.php', {
            method: 'PUT',
            body: Object.assign({ id: Number(id) }, datos),
        });
    }

    /**
     * Activa o desactiva un usuario sin borrado físico (solo ADMIN).
     */
    async function toggleEstadoUsuario(id, activo) {
        return actualizarUsuario(id, { activo: activo ? 1 : 0 });
    }

    /**
     * Obtiene dependencias, tipos de documento y categorías.
     * Pasar { publico: 1 } en la Landing o { todos: 1 } en el panel ADMIN.
     */
    async function obtenerCatalogos(opciones = {}) {
        const url = global.DocuFlowAPI.buildQueryUrl('api/catalogos.php', opciones);
        return global.DocuFlowAPI.apiFetch(url, { method: 'GET' });
    }

    /**
     * Agrega un nuevo elemento en 'dependencias', 'tipos' o 'categorias' (solo ADMIN).
     */
    async function crearCatalogo(catalogo, datos) {
        return global.DocuFlowAPI.apiFetch('api/catalogos.php', {
            method: 'POST',
            body: Object.assign({ catalogo }, datos),
        });
    }

    /**
     * Edita o activa/desactiva un elemento de catálogo (solo ADMIN).
     */
    async function actualizarCatalogo(catalogo, id, datos) {
        return global.DocuFlowAPI.apiFetch('api/catalogos.php', {
            method: 'PUT',
            body: Object.assign({ catalogo, id: Number(id) }, datos),
        });
    }

    global.DocuFlowAdmin = {
        listarUsuarios,
        crearUsuario,
        actualizarUsuario,
        toggleEstadoUsuario,
        obtenerCatalogos,
        crearCatalogo,
        actualizarCatalogo,
    };
})(window);
