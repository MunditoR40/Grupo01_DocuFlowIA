<?php
/**
 * Punto de entrada HTTP: Autenticación → delega a AuthController (MVC)
 */
require_once __DIR__ . '/../../controllers/AuthController.php';
(new AuthController())->handle();
