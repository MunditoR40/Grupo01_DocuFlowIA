<?php
/**
 * Punto de entrada HTTP: Anulación / Restauración → delega a DocumentoController (MVC)
 */
require_once __DIR__ . '/../../controllers/DocumentoController.php';
(new DocumentoController())->handleAnularORestaurar();
