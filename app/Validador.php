<?php
declare(strict_types=1);

/**
 * Perfil del personal de ingreso: celulares autorizados para validar ingresos.
 * Se inicia sesión con la contraseña compartida del personal de ingreso (hash en config: validador_pin_hash,
 * antes llamado "PIN de validador"); el servidor le entrega
 * una cookie con un token aleatorio de larga duración. En la BD solo se guarda el SHA-256 del token,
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

    /** id del dispositivo autorizado o null. */
    public static function dispositivoId(): ?int
    {
        $t = self::tokenCookie();
        return $t ? Database::dispositivoValido(hash('sha256', $t)) : null;
    }

    public static function pinConfigurado(): bool
    {
        return (string) config('validador_pin_hash') !== '';
    }

    public static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }

    /**
     * Verifica el PIN y autoriza el celular.
     * @return string|null mensaje de error o null si quedó autorizado
     */
    public static function autorizar(string $pin): ?string
    {
        if (!self::pinConfigurado()) {
            return 'La contraseña del personal de ingreso no está configurada. Avisa al administrador.';
        }
        if (Database::bloqueadoPorIntentos('pin', self::ip())) {
            return 'Demasiados intentos fallidos. Espera 15 minutos e intenta de nuevo.';
        }
        if (!password_verify($pin, (string) config('validador_pin_hash'))) {
            Database::registrarIntentoFallido('pin', self::ip());
            usleep(700000);
            return 'Contraseña incorrecta.';
        }

        $token = bin2hex(random_bytes(32));
        Database::crearDispositivo(hash('sha256', $token));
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
