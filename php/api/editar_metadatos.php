<?php
/**
 * Punto de entrada HTTP: Edición de Metadatos → delega a DocumentoController (MVC)
 */
require_once __DIR__ . '/../../controllers/DocumentoController.php';
(new DocumentoController())->handleEditarMetadatos();
