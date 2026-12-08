<?php
/**
 * Punto de entrada HTTP: Consulta Contextual → delega a DocumentoController (MVC)
 */
require_once __DIR__ . '/../../controllers/DocumentoController.php';
(new DocumentoController())->handleChat();