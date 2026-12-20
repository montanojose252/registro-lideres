<?php
declare(strict_types=1);

/**
 * Perfil del personal de ingreso: cada persona tiene usuario y contraseña (los crea el admin).
 * Al iniciar sesión, el servidor le entrega al celular una cookie con un token aleatorio de larga duración. En la BD solo se guarda el SHA-256 del token,
 * y desde /admin se pueden desautorizar todos los celulares.
 */
final class Validador
{
    private const COOKIE = 'rl_validador';
    private const DURACION = 60 * 60 * 24 * 365; // 1 año

    private static ?string $tokenNuevo = null;

    private static function tokenCookie(): ?string
    {
        $t = self::$tokenNuevo ?? ($_COOKIE[self::COOKIE] ?? null);
        return (is_string($t) && preg_match('/^[a-f0-9]{64}$/', $t)) ? $t : null;
    }

    private static ?array $actual = null;
    private static bool $consultado = false;

    /** Celular con sesión: ['id', 'usuario_id', 'usuario'] o null (se consulta una vez por petición). */
    public static function actual(): ?array
    {
        if (!self::$consultado) {
            $t = self::tokenCookie();
            self::$actual = $t ? Database::dispositivoValido(hash('sha256', $t)) : null;
            self::$consultado = true;
        }
        return self::$actual;
    }

    /** id del dispositivo con sesión o null. */
    public static function dispositivoId(): ?int
    {
        $d = self::actual();
        return $d ? $d['id'] : null;
    }

    public static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }

    /**
     * Inicia sesión con usuario y contraseña del personal de ingreso y autoriza el celular.
     * @return string|null mensaje de error o null si quedó con sesión
     */
    public static function autorizar(string $usuario, string $password): ?string
    {
        if (Database::bloqueadoPorIntentos('pin', self::ip())) {
            return 'Demasiados intentos fallidos. Espera 15 minutos e intenta de nuevo.';
        }
        $usuario = mb_strtolower(trim($usuario));
        try {
            $u = $usuario !== '' ? Database::usuarioIngresoPorUsuario($usuario) : null;
        } catch (PDOException $e) {
            return 'Falta configurar los usuarios del personal de ingreso. Avisa al administrador.';
        }
        // password_verify también con usuario inexistente: mismo tiempo de respuesta.
        $ok = password_verify($password, $u['password_hash'] ?? password_hash('x', PASSWORD_DEFAULT));
        if (!$u || !$ok || !(int) $u['activo']) {
            Database::registrarIntentoFallido('pin', self::ip());
            usleep(700000);
            return ($u && $ok) ? 'Este usuario está desactivado. Avisa al administrador.' : 'Usuario o contraseña incorrectos.';
        }

        $token = bin2hex(random_bytes(32));
        Database::crearDispositivo(hash('sha256', $token), (int) $u['id']);
        self::$consultado = false;
        self::$tokenNuevo = $token;
        setcookie(self::COOKIE, $token, [
            'expires'  => time() + self::DURACION,
            'path'     => '/',
            'secure'   => Auth::https(),
            'httponly' => true,
            'samesite' => 'Lax', // Lax: la cookie viaja al abrir el enlace desde la cámara del celular
        ]);
        return null;
    }

    /** Cierra la sesión de este celular: revoca su token y borra la cookie. */
    public static function salir(): void
    {
        $t = self::tokenCookie();
        if ($t) {
            Database::revocarDispositivo(hash('sha256', $t));
        }
        setcookie(self::COOKIE, '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'secure'   => Auth::https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /** Token anti-CSRF del botón "Registrar ingreso", ligado al celular y a la persona. */
    public static function csrf(string $tokenQr): string
    {
        return hash_hmac('sha256', 'ingreso|' . $tokenQr, (string) self::tokenCookie());
    }

    public static function checkCsrf(string $tokenQr, $enviado): bool
    {
        return is_string($enviado) && self::tokenCookie() !== null && hash_equals(self::csrf($tokenQr), $enviado);
    }
}
