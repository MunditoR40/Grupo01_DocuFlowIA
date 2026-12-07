<?php
/**
 * Punto de entrada HTTP: Catálogos → delega a AdminController (MVC)
 */
require_once __DIR__ . '/../../controllers/AdminController.php';
(new AdminController())->handleCatalogos();
