<?php
declare(strict_types=1);

/** Validación en el servidor. La del navegador es solo usabilidad: nunca se confía en ella. */
final class Validator
{
    private const REGLAS = [
        'nombre_completo' => [true,  120, '/^\p{L}[\p{L} \'.-]{2,}$/u', 'Escribe nombre y apellido: solo letras, espacios, apóstrofo, punto o guion.'],
        'cedula'          => [true,  10,  '/^[0-9]{6,10}$/',            'La cédula debe tener entre 6 y 10 números.'],
        'telefono'        => [true,  10,  '/^3[0-9]{9}$/',              'Escribe un celular de 10 dígitos que empiece por 3.'],
        'direccion'       => [true,  150, '/^[\p{L}0-9][\p{L}0-9 #.,\/°º-]{4,}$/u', 'Dirección no válida (mín. 5 caracteres; letras, números, #, -, ., ,).'],
        'correo'          => [false, 120, null,                         'Correo electrónico no válido.'],
    ];

    private static function limpiar($v): string
    {
        if (!is_string($v)) {
            return '';
        }
        if (class_exists('Normalizer')) {
            $v = Normalizer::normalize($v, Normalizer::FORM_C) ?: $v;
        }
        return trim(preg_replace('/\s+/u', ' ', $v) ?? '');
    }

    /**
     * @param int[] $ubicacionesValidas ids existentes en la tabla ubicaciones
     * @return array{0: ?array, 1: array} [datos, errores]
     */
    public static function persona(?array $in, array $ubicacionesValidas): array
    {
        if ($in === null) {
            return [null, ['_general' => 'Solicitud inválida.']];
        }
        $datos = [];
        $errores = [];
        foreach (self::REGLAS as $campo => [$req, $max, $re, $msg]) {
            $v = self::limpiar($in[$campo] ?? '');
            if ($campo === 'cedula')   { $v = str_replace(['.', ' ', ','], '', $v); }
            if ($campo === 'telefono') { $v = preg_replace('/^(\+?57)(?=3\d{9}$)/', '', str_replace([' ', '-'], '', $v)); }
            if ($campo === 'correo')   { $v = mb_strtolower($v); }

            if ($v === '') {
                if ($req) { $errores[$campo] = 'Campo obligatorio.'; }
                $datos[$campo] = null;
                continue;
            }
            $ok = mb_strlen($v) <= $max
                && ($re ? preg_match($re, $v) === 1 : filter_var($v, FILTER_VALIDATE_EMAIL) !== false);
            if (!$ok) { $errores[$campo] = $msg; }
            $datos[$campo] = $v;
        }

        // Comuna o corregimiento: debe ser un id del catálogo.
        $ub = $in['ubicacion_id'] ?? null;
        if (!(is_int($ub) || (is_string($ub) && ctype_digit($ub))) || !in_array((int) $ub, $ubicacionesValidas, true)) {
            $errores['ubicacion_id'] = 'Selecciona tu comuna o corregimiento.';
        } else {
            $datos['ubicacion_id'] = (int) $ub;
        }

        // Autorización de tratamiento de datos: obligatoria y explícita (true, no "1" ni "on").
        if (($in['acepta_tratamiento'] ?? false) !== true) {
            $errores['acepta_tratamiento'] = 'Debes autorizar el tratamiento de tus datos para registrarte.';
        }

        return $errores ? [null, $errores] : [$datos, []];
    }

    /** @return array{0: ?string, 1: ?string} [nombre, error] */
    public static function nombreLider($v): array
    {
        $n = self::limpiar($v);
        $len = mb_strlen($n);
        return ($len < 3 || $len > 100) ? [null, 'El nombre debe tener entre 3 y 100 caracteres.'] : [$n, null];
    }

    /** Usuario del personal de ingreso: 3–40 caracteres a-z, 0-9, punto, guion o guion bajo (se pasa a minúsculas). */
    public static function usuarioIngreso($v): array
    {
        $u = mb_strtolower(self::limpiar($v));
        return preg_match('/^[a-z0-9._-]{3,40}$/', $u) === 1
            ? [$u, null] : [null, 'El usuario debe tener de 3 a 40 caracteres: letras sin tildes, números, punto o guion.'];
    }

    /** Contraseña del personal de ingreso: 6 a 72 caracteres. */
    public static function passwordIngreso($v): array
    {
        $len = is_string($v) ? strlen($v) : 0;
        return ($len >= 6 && $len <= 72) ? [$v, null] : [null, 'La contraseña debe tener entre 6 y 72 caracteres.'];
    }

    /** Cupo de inscritos por evento: entero de 1 a 1000. @return array{0: ?int, 1: ?string} */
    public static function cupo($v): array
    {
        if (is_string($v) && ctype_digit($v)) {
            $v = (int) $v;
        }
        return (is_int($v) && $v >= 1 && $v <= 1000) ? [$v, null] : [null, 'El cupo debe ser un número entre 1 y 1000.'];
    }

    /** @return array{0: ?array, 1: ?string} [['nombre','fecha'], error] */
    public static function evento($in): array
    {
        $nombre = self::limpiar(is_array($in) ? ($in['nombre'] ?? '') : '');
        if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 120) {
            return [null, 'El nombre del evento debe tener entre 3 y 120 caracteres.'];
        }
        $fecha = self::limpiar(is_array($in) ? ($in['fecha'] ?? '') : '');
        if ($fecha === '') {
            $fecha = null;
        } else {
            $d = DateTime::createFromFormat('!Y-m-d', $fecha);
            if (!$d || $d->format('Y-m-d') !== $fecha) {
                return [null, 'La fecha no es válida.'];
            }
        }
        return [['nombre' => $nombre, 'fecha' => $fecha], null];
    }

    /** Cédula y celular con las mismas reglas del formulario (para recuperar el QR). */
    public static function cedulaYCelular($in): ?array
    {
        if (!is_array($in)) {
            return null;
        }
        $cedula = str_replace(['.', ' ', ','], '', self::limpiar($in['cedula'] ?? ''));
        $tel = preg_replace('/^(\+?57)(?=3\d{9}$)/', '', str_replace([' ', '-'], '', self::limpiar($in['telefono'] ?? '')));
        if (!preg_match('/^[0-9]{6,10}$/', $cedula) || !preg_match('/^3[0-9]{9}$/', (string) $tel)) {
            return null;
        }
        return ['cedula' => $cedula, 'telefono' => $tel];
    }

    /** Token con el formato exacto que genera el sistema. */
    public static function token(string $t): bool
    {
        return preg_match('/^[a-f0-9]{32}$/', $t) === 1;
    }
}
