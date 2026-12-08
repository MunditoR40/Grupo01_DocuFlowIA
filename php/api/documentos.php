<?php
/**
 * Punto de entrada HTTP: Gestión Documental → delega a DocumentoController (MVC)
 */
require_once __DIR__ . '/../../controllers/DocumentoController.php';
(new DocumentoController())->handleDocumentos();