<?php
/**
 * Punto de entrada HTTP: Buscador Público → delega a DocumentoController (MVC)
 */
require_once __DIR__ . '/../../controllers/DocumentoController.php';
(new DocumentoController())->handlePublicoBuscar();
