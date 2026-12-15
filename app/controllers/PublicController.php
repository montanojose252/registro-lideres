<?php
declare(strict_types=1);

final class PublicController
{
    /** Líder activo a partir del token; null si no existe, está inactivo o el formato es inválido. */
    private static function liderActivo(string $token): ?array
    {
        if (!Validator::token($token)) {
            return null;
        }
        $lider = Database::liderPorToken($token);
        return ($lider && (int) $lider['activo'] === 1) ? $lider : null;
    }

    private static function mensaje(string $titulo, string $texto, int $status): void
    {
        Http::view('mensaje', ['titulo' => $titulo, 'texto' => $texto], $status);
    }

    // =====================================================================
    // Registro con el enlace/QR del líder
    // =====================================================================

    /** GET /r/{token} — formulario de registro del líder para el evento activo. */
    public static function formulario(string $token): void
    {
        $lider = self::liderActivo($token);
        if (!$lider) {
            Http::view('enlace-invalido', [], 404);
            return;
        }
        $evento = Database::eventoActivo();
        if (!$evento) {
            self::mensaje('Registro cerrado', 'En este momento no hay un evento abierto para registro.', 200);
            return;
        }
        if (Database::inscritosLiderEvento((int) $lider['id'], (int) $evento['id']) >= (int) $lider['cupo']) {
            self::mensaje('Cupo completo', "El cupo de este enlace para \"{$evento['nombre']}\" ya está completo. Comunícate con tu líder.", 200);
            return;
        }
        Http::view('registro', [
            'lider'       => $lider['nombre'],
            'evento'      => $evento['nombre'],
            'token'       => $token,
            'ubicaciones' => Database::ubicaciones(),
        ]);
    }

    /** POST /api/registro/{token} — inscribe a la persona y devuelve el enlace de su QR de ingreso. */
    public static function registrar(string $token): void
    {
        // El líder se resuelve en el servidor desde el token, nunca desde un id enviado por el cliente.
        $lider = self::liderActivo($token);
        if (!$lider) {
            Http::json(['error' => 'Enlace no válido o inactivo.'], 404);
            return;
        }
        $evento = Database::eventoActivo();
        if (!$evento) {
            Http::json(['error' => 'En este momento no hay un evento abierto para registro.'], 409);
            return;
        }

        $idsUbicacion = array_map('intval', array_column(Database::ubicaciones(), 'id'));
        [$datos, $errores] = Validator::persona(Http::jsonBody(), $idsUbicacion);
        if ($errores) {
            Http::json(['error' => 'Revisa los campos marcados.', 'campos' => $errores], 422);
            return;
        }

        $r = Database::inscribir((int) $lider['id'], (int) $evento['id'], $datos);
        switch ($r['estado']) {
            case 'cupo_lleno':
                Http::json(['error' => 'El cupo de este enlace ya está completo. Comunícate con tu líder.'], 409);
                return;
            case 'ya_inscrito':
                Http::json([
                    'error'  => 'Ya estás inscrito(a) en este evento. Si perdiste tu QR, recupéralo en "Recuperar mi QR".',
                    'campos' => ['cedula' => 'Ya inscrita en este evento.'],
                    'recuperar' => Http::basePath() . '/mi-qr',
                ], 409);
                return;
            case 'cedula_otro_celular':
                Http::json([
                    'error'  => 'Esta cédula ya está registrada con otro número de celular. Usa el celular con el que te registraste o comunícate con tu líder.',
                    'campos' => ['telefono' => 'No coincide con el registrado para esta cédula.'],
                ], 409);
                return;
        }

        Http::json([
            'ok'      => true,
            'mensaje' => 'Registro guardado. Este es tu código QR de ingreso: descárgalo y preséntalo en la entrada.',
            'nombre'  => $r['nombre'],
            'evento'  => $evento['nombre'],
            'qr'      => Http::url('/i/' . $r['token_qr']),
        ], 201);
    }

    /**
     * GET /qr/{token} — página que genera y descarga el QR de registro del líder en PNG.
     * Pública por token: el QR solo contiene el enlace de registro, que ya tiene quien recibe este enlace.
     */
    public static function qr(string $token): void
    {
        $lider = self::liderActivo($token);
        if (!$lider) {
            Http::view('enlace-invalido', [], 404);
            return;
        }
        Http::view('qr', [
            'lider'  => $lider['nombre'],
            'id'     => (int) $lider['id'],
            'enlace' => Http::url('/r/' . rawurlencode($token)),
        ]);
    }

    // =====================================================================
    // Recuperar el QR de ingreso (cédula + celular)
    // =====================================================================

    /** GET /mi-qr */
    public static function miQr(): void
    {
        Http::view('mi-qr');
    }

    /** POST /api/mi-qr  { cedula, telefono } */
    public static function buscarMiQr(): void
    {
        if (Database::bloqueadoPorIntentos('mi_qr', Validador::ip(), 15, 15)) {
            Http::json(['error' => 'Demasiados intentos. Espera 15 minutos e intenta de nuevo.'], 429);
            return;
        }
        $d = Validator::cedulaYCelular(Http::jsonBody());
        $p = $d ? Database::personaPorCedulaYCelular($d['cedula'], $d['telefono']) : null;
        if (!$p) {
            Database::registrarIntentoFallido('mi_qr', Validador::ip());
            usleep(500000);
            Http::json(['error' => 'No encontramos un registro con esa cédula y ese celular.'], 404);
            return;
        }
        Http::json(['nombre' => $p['nombre_completo'], 'qr' => Http::url('/i/' . $p['token_qr'])]);
    }

    // =====================================================================
    // Ingreso: lo que abre el QR de la persona
    // =====================================================================

    /** GET /i/{tokenQr} */
    public static function ingreso(string $tokenQr, ?string $error = null): void
    {
        if (!Validator::token($tokenQr)) {
            Http::view('enlace-invalido', [], 404);
            return;
        }
        $dispositivo = Validador::dispositivoId();
        if (!$dispositivo) {
            // Celular sin autorizar (o la misma persona viendo su QR): se pide el PIN de validador.
            Http::view('ingreso-pin', ['tokenQr' => $tokenQr, 'error' => $error], $error ? 401 : 200);
            return;
        }

        $evento = Database::eventoActivo();
        $persona = $evento ? Database::personaParaIngreso($tokenQr, (int) $evento['id']) : null;
        if ($evento && !$persona) {
            self::mensaje('QR no válido', 'Este código QR no corresponde a ninguna persona registrada.', 404);
            return;
        }
        Http::view('ingreso', [
            'tokenQr' => $tokenQr,
            'evento'  => $evento,
            'persona' => $persona,
            'csrf'    => Validador::csrf($tokenQr),
            'recien'  => ($_GET['ok'] ?? '') === '1',
            'error'   => $error,
        ]);
    }

    /** POST /i/{tokenQr} — autorizar el celular con PIN, o registrar el ingreso. */
    public static function ingresoPost(string $tokenQr): void
    {
        if (!Validator::token($tokenQr)) {
            Http::view('enlace-invalido', [], 404);
            return;
        }

        if (($_POST['accion'] ?? '') === 'autorizar') {
            $error = Validador::autorizar((string) ($_POST['pin'] ?? ''));
            if ($error) {
                self::ingreso($tokenQr, $error);
                return;
            }
            Http::redirect('/i/' . $tokenQr);
            return;
        }

        $dispositivo = Validador::dispositivoId();
        if (!$dispositivo) {
            Http::redirect('/i/' . $tokenQr);
            return;
        }
        if (!Validador::checkCsrf($tokenQr, $_POST['csrf'] ?? null)) {
            self::ingreso($tokenQr, 'La página expiró. Vuelve a escanear el código.');
            return;
        }
        $evento = Database::eventoActivo();
        $persona = $evento ? Database::personaParaIngreso($tokenQr, (int) $evento['id']) : null;
        if (!$persona || !$persona['inscripcion_id'] || !(int) $persona['activa']) {
            Http::redirect('/i/' . $tokenQr);
            return;
        }
        Database::registrarIngreso((int) $persona['inscripcion_id'], $dispositivo);
        // Post/Redirect/Get: recargar la página no vuelve a enviar el formulario.
        Http::redirect('/i/' . $tokenQr . '?ok=1');
    }

    // =====================================================================
    // Panel privado del líder
    // =====================================================================

    /** GET /lider/{tokenPanel} */
    public static function panelLider(string $tokenPanel): void
    {
        $lider = Validator::token($tokenPanel) ? Database::liderPorTokenPanel($tokenPanel) : null;
        if (!$lider) {
            Http::view('enlace-invalido', [], 404);
            return;
        }
        $evento = Database::eventoActivo();
        Http::view('panel-lider', [
            'token'    => $tokenPanel,
            'aviso'    => $_GET['aviso'] ?? null,
            'lider'    => $lider,
            'evento'   => $evento,
            'personas' => $evento ? Database::personasDeLider((int) $lider['id'], (int) $evento['id']) : [],
            'eventos'  => Database::resumenLiderPorEvento((int) $lider['id']),
        ]);
    }

    /** POST /lider/{tokenPanel}/inscripciones/{id} — el líder desactiva o reactiva a una de sus personas del evento activo. */
    public static function panelLiderEstado(string $tokenPanel, string $id): void
    {
        $lider = Validator::token($tokenPanel) ? Database::liderPorTokenPanel($tokenPanel) : null;
        $evento = Database::eventoActivo();
        $accion = $_POST['accion'] ?? '';
        if (!$lider || !$evento || !ctype_digit($id) || !in_array($accion, ['desactivar', 'reactivar'], true)) {
            Http::view('enlace-invalido', [], 404);
            return;
        }
        // Alcance restringido: solo inscripciones de ESTE líder en el evento ACTIVO.
        $r = Database::cambiarEstadoInscripcion((int) $id, $accion === 'reactivar', (int) $lider['id'], (int) $evento['id']);
        $avisos = ['ok' => 'ok', 'ya_ingreso' => 'ya_ingreso', 'cupo_lleno' => 'cupo_lleno', 'no_encontrada' => 'no_encontrada'];
        Http::redirect('/lider/' . $tokenPanel . '?aviso=' . ($avisos[$r] ?? 'no_encontrada') . '-' . $accion);
    }
}
