<?php
/**
 * Controlador Base MVC — Respuestas JSON estándar y lectura segura de peticiones HTTP.
 */

class BaseController {
    public static function initApiHeaders(): void {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            http_response_code(200);
            exit;
        }
    }

    public static function getJsonInput(): array {
        $raw = file_get_contents('php://input');
        $decoded = (!empty($raw) ? json_decode($raw, true) : null);
        return is_array($decoded) ? $decoded : ($_POST ?? []);
    }

    public static function json(int $status, bool $ok, string $message = '', $data = null, array $extra = []): void {
        http_response_code($status);
        $payload = ['ok' => $ok, 'status' => $status];
        if ($message !== '') $payload['message'] = $message;
        if ($data !== null)  $payload['data'] = $data;
        foreach ($extra as $k => $v) {
            $payload[$k] = $v;
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
