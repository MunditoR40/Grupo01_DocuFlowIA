<?php
/**
 * Punto de entrada HTTP: Auditoría → delega a AuditoriaController (MVC)
 */
require_once __DIR__ . '/../../controllers/AuditoriaController.php';
(new AuditoriaController())->handle();
