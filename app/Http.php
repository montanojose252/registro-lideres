<?php
declare(strict_types=1);

final class Http
{
    public static function securityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        // CSP: solo scripts y estilos propios (sin inline) -> mitiga XSS.
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; "
            . "img-src 'self' data: blob:; connect-src 'self'; form-action 'self'; "
            . "frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
    }

    public static function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /** Lee el cuerpo JSON. Devuelve null si no es JSON válido o el Content-Type no es JSON. */
    public static function jsonBody(int $maxBytes = 16384): ?array
    {
        $type = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($type, 'application/json') !== 0) {
            return null;
        }
        $raw = file_get_contents('php://input', false, null, 0, $maxBytes);
        $data = json_decode((string) $raw, true);
        return is_array($data) ? $data : null;
    }

    public static function wantsJson(): bool
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        return strpos($uri, '/api/') !== false
            || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
    }

    /** URL pública absoluta (desde base_url de config, no desde el Host de la petición). */
    public static function url(string $ruta): string
    {
        return rtrim((string) config('base_url'), '/') . $ruta;
    }

    public static function redirect(string $ruta): void
    {
        header('Location: ' . self::basePath() . $ruta, true, 303);
    }

    /** Escape de salida para HTML (XSS). */
    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Ruta base donde está instalada la app (vacía si está en la raíz del dominio). */
    public static function basePath(): string
    {
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        return rtrim($dir, '/');
    }

    public static function view(string $name, array $vars = [], int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        $base = self::basePath();
        $rolNav = Auth::rolActual(); // menú de navegación (partials/nav.php); antes de imprimir nada
        extract($vars, EXTR_SKIP);
        require APP_ROOT . '/app/views/' . $name . '.php';
    }
}
