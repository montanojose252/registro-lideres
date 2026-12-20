<?php
declare(strict_types=1);

/**
 * Acceso mínimo al panel: una única contraseña de administración (hash en config),
 * sesión PHP con cookie segura y token CSRF para las acciones que modifican datos.
 * Sin usuarios ni roles: lo estrictamente necesario para proteger la gestión de líderes.
 */
final class Auth
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = self::https();
        session_name('rl_admin');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        ini_set('session.use_strict_mode', '1');
        session_start();
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
    }

    public static function https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }

    public static function login(string $password): bool
    {
        $hash = (string) config('admin_password_hash');
        if ($hash !== '' && password_verify($password, $hash)) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            return true;
        }
        usleep(500000); // frena intentos por fuerza bruta
        return false;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_destroy();
    }

    /**
     * Perfil de quien navega, para el menú: 'admin', 'ingreso' (celular del personal de ingreso) o null.
     * Solo inicia la sesión si ya existe la cookie de admin (los asistentes no reciben cookies).
     */
    public static function rolActual(): ?string
    {
        if (session_status() === PHP_SESSION_ACTIVE || isset($_COOKIE['rl_admin'])) {
            self::start();
            if (self::isAdmin()) {
                return 'admin';
            }
        }
        return Validador::usuario() ? 'ingreso' : null; // el menú es para quien inició sesión con usuario
    }

    public static function isAdmin(): bool
    {
        return !empty($_SESSION['admin']);
    }

    public static function csrf(): string
    {
        return $_SESSION['csrf'];
    }

    public static function checkCsrf(?string $token): bool
    {
        return is_string($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
    }
}
