<?php
declare(strict_types=1);

/** Validación en el servidor. La del navegador es solo usabilidad: nunca se confía en ella. */
final class Validator
{
    private const NOMBRE = '/^\p{L}[\p{L} \'.-]*$/u';

    private const REGLAS = [
        'nombres'          => [true,  60,  self::NOMBRE, 'Solo letras, espacios, apóstrofo, punto o guion (máx. 60).'],
        'apellidos'        => [true,  60,  self::NOMBRE, 'Solo letras, espacios, apóstrofo, punto o guion (máx. 60).'],
        'numero_documento' => [true,  15,  '/^[A-Z0-9]{5,15}$/', 'Entre 5 y 15 caracteres, solo números o letras, sin puntos ni espacios.'],
        'telefono'         => [true,  16,  '/^\+?[0-9]{7,15}$/', 'Entre 7 y 15 dígitos (puede iniciar con +).'],
        'correo'           => [false, 120, null, 'Correo electrónico no válido.'],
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

    /** @return array{0: ?array, 1: array} [datos, errores] */
    public static function persona(?array $in): array
    {
        if ($in === null) {
            return [null, ['_general' => 'Solicitud inválida.']];
        }
        $datos = [];
        $errores = [];
        foreach (self::REGLAS as $campo => [$req, $max, $re, $msg]) {
            $v = self::limpiar($in[$campo] ?? '');
            if ($campo === 'numero_documento') { $v = strtoupper($v); }
            if ($campo === 'telefono')         { $v = str_replace([' ', '-'], '', $v); }
            if ($campo === 'correo')           { $v = mb_strtolower($v); }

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
        return $errores ? [null, $errores] : [$datos, []];
    }

    /** @return array{0: ?string, 1: ?string} [nombre, error] */
    public static function nombreLider($v): array
    {
        $n = self::limpiar($v);
        $len = mb_strlen($n);
        return ($len < 3 || $len > 100) ? [null, 'El nombre debe tener entre 3 y 100 caracteres.'] : [$n, null];
    }

    /** Token con el formato exacto que genera el sistema. */
    public static function token(string $t): bool
    {
        return preg_match('/^[a-f0-9]{32}$/', $t) === 1;
    }
}
