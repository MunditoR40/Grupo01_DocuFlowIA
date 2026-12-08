<?php
/**
 * Punto de entrada HTTP: Resumen y Métricas → delega a ResumenController (MVC)
 */
require_once __DIR__ . '/../../controllers/ResumenController.php';
(new ResumenController())->handleResumen();