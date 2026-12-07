<?php
/**
 * Punto de entrada HTTP: Usuarios (ADMIN) → delega a AdminController (MVC)
 */
require_once __DIR__ . '/../../controllers/AdminController.php';
(new AdminController())->handleUsuarios();
