<?php
declare(strict_types=1);

/**
 * Personal de ingreso. Hay dos permisos separados, cada uno con su cookie:
 *  - PIN (cookie rl_validador): autoriza el celular para escanear y registrar ingresos. Es el PIN compartido
 *    (validador_pin_hash en config.php) y se pide una sola vez por celular.
 *  - Usuario (cookie rl_personal): usuario y contraseña individuales (los crea el admin) para ver el menú
 *    con los demás módulos. Si hay sesión de usuario, el ingreso registrado queda a su nombre.
 * Ambas cookies llevan un token aleatorio de larga duración; en la BD solo se guarda su SHA-256 (tabla dispositivos)
 * y desde /admin se pueden cerrar todas.
 */
final class Validador
{
    private const COOKIE_PIN = 'rl_validador';
    private const COOKIE_USUARIO = 'rl_personal';
    private const DURACION = 60 * 60 * 24 * 365; // 1 año

    /** @var array<string, string> tokens emitidos en esta misma petición, por cookie */
    private static array $tokensNuevos = [];

    private static function tokenCookie(string $cookie): ?string
    {
        $t = self::$tokensNuevos[$cookie] ?? ($_COOKIE[$cookie] ?? null);
        return (is_string($t) && preg_match('/^[a-f0-9]{64}$/', $t)) ? $t : null;
    }

    private static ?int $pin = null;
    private static bool $pinConsultado = false;
    private static ?array $usuario = null;
    private static bool $usuarioConsultado = false;

    /** id del dispositivo autorizado con el PIN (puede registrar ingresos) o null. */
    public static function pin(): ?int
    {
        if (!self::$pinConsultado) {
            $t = self::tokenCookie(self::COOKIE_PIN);
            self::$pin = $t ? Database::dispositivoPin(hash('sha256', $t)) : null;
            self::$pinConsultado = true;
        }
        return self::$pin;
    }

    /** Sesión de usuario del personal de ingreso: ['id', 'usuario_id', 'usuario'] o null. */
    public static function usuario(): ?array
    {
        if (!self::$usuarioConsultado) {
            $t = self::tokenCookie(self::COOKIE_USUARIO);
            self::$usuario = $t ? Database::dispositivoValido(hash('sha256', $t)) : null;
            self::$usuarioConsultado = true;
        }
        return self::$usuario;
    }

    /** Dispositivo con el que queda registrado un ingreso: el del usuario si tiene sesión, si no el del PIN. */
    public static function dispositivoIngreso(): ?int
    {
        if (!self::pin()) {
            return null;
        }
        $u = self::usuario();
        return $u ? $u['id'] : self::pin();
    }

    public static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }

    public static function pinConfigurado(): bool
    {
        return (string) config('validador_pin_hash') !== '';
    }

    /**
     * Verifica el PIN y autoriza el celular para registrar ingresos.
     * @return string|null mensaje de error o null si quedó autorizado
     */
    public static function autorizarPin(string $pin): ?string
    {
        if (!self::pinConfigurado()) {
            return 'El PIN de ingreso no está configurado. Avisa al administrador.';
        }
        if (Database::bloqueadoPorIntentos('pin', self::ip())) {
            return 'Demasiados intentos fallidos. Espera 15 minutos e intenta de nuevo.';
        }
        if (!password_verify($pin, (string) config('validador_pin_hash'))) {
            Database::registrarIntentoFallido('pin', self::ip());
            usleep(700000);
            return 'PIN incorrecto.';
        }
        $token = bin2hex(random_bytes(32));
        Database::crearDispositivo(hash('sha256', $token), null);
        self::emitir(self::COOKIE_PIN, $token);
        self::$pinConsultado = false;
        return null;
    }

    /**
     * Inicia sesión con usuario y contraseña (acceso al menú).
     * @return string|null mensaje de error o null si quedó con sesión
     */
    public static function iniciarSesion(string $usuario, string $password): ?string
    {
        if (Database::bloqueadoPorIntentos('login', self::ip())) {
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
            Database::registrarIntentoFallido('login', self::ip());
            usleep(700000);
            return ($u && $ok) ? 'Este usuario está desactivado. Avisa al administrador.' : 'Usuario o contraseña incorrectos.';
        }
        $token = bin2hex(random_bytes(32));
        Database::crearDispositivo(hash('sha256', $token), (int) $u['id']);
        self::emitir(self::COOKIE_USUARIO, $token);
        self::$usuarioConsultado = false;
        return null;
    }

    private static function emitir(string $cookie, string $token): void
    {
        self::$tokensNuevos[$cookie] = $token;
        setcookie($cookie, $token, [
            'expires'  => time() + self::DURACION,
            'path'     => '/',
            'secure'   => Auth::https(),
            'httponly' => true,
            'samesite' => 'Lax', // Lax: la cookie viaja al abrir el enlace desde la cámara del celular
        ]);
    }

    /** Botón Salir: cierra la sesión de usuario y el PIN de este celular. */
    public static function salir(): void
    {
        foreach ([self::COOKIE_PIN, self::COOKIE_USUARIO] as $cookie) {
            $t = self::tokenCookie($cookie);
            if ($t) {
                Database::revocarDispositivo(hash('sha256', $t));
            }
            setcookie($cookie, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => Auth::https(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    /** Clave de los tokens anti-CSRF: ligada a las cookies de este celular. */
    private static function claveCsrf(): string
    {
        return (string) self::tokenCookie(self::COOKIE_PIN) . '|' . (string) self::tokenCookie(self::COOKIE_USUARIO);
    }

    /** Token anti-CSRF (botón "Registrar ingreso", lector y Salir), ligado al celular y a la acción. */
    public static function csrf(string $accion): string
    {
        return hash_hmac('sha256', 'ingreso|' . $accion, self::claveCsrf());
    }

    public static function checkCsrf(string $accion, $enviado): bool
    {
        return is_string($enviado) && self::claveCsrf() !== '|' && hash_equals(self::csrf($accion), $enviado);
    }
}
