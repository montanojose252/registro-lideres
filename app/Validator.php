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

    /** Token con el formato exacto que genera el sistema. */
    public static function token(string $t): bool
    {
        return preg_match('/^[a-f0-9]{32}$/', $t) === 1;
    }
}
