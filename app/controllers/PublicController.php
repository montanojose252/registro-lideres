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

    /** El registro del evento está abierto (sin la migración 004, siempre abierto). */
    private static function registroAbierto(array $evento): bool
    {
        return (int) ($evento['registro_abierto'] ?? 1) === 1;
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
        if (!self::registroAbierto($evento)) {
            self::mensaje('Registro cerrado', "El registro para \"{$evento['nombre']}\" está cerrado.", 200);
            return;
        }
        if (Database::inscritosLiderEvento((int) $lider['id'], (int) $evento['id']) >= (int) $lider['cupo']) {
            self::mensaje('Cupo completo', "El cupo de este enlace para \"{$evento['nombre']}\" ya está completo. Comunícate con tu líder.", 200);
            return;
        }
        Http::view('registro', [
            'lider'       => $lider['nombre'],
            'evento'      => $evento['nombre'],
            'endpoint'    => '/api/registro/' . $token,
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
        if (!self::registroAbierto($evento)) {
            Http::json(['error' => 'El registro para este evento está cerrado.'], 409);
            return;
        }

        $idsUbicacion = array_map('intval', array_column(Database::ubicaciones(), 'id'));
        [$datos, $errores] = Validator::persona(Http::jsonBody(), $idsUbicacion);
        if ($errores) {
            Http::json(['error' => 'Revisa los campos marcados.', 'campos' => $errores], 422);
            return;
        }

        $r = Database::inscribir((int) $lider['id'], (int) $evento['id'], $datos);
        if ($r['estado'] === 'cupo_lleno') {
            Http::json(['error' => 'El cupo de este enlace ya está completo. Comunícate con tu líder.'], 409);
            return;
        }
        self::responderInscripcion($r, $evento, $lider);
    }

    /** Respuesta común del registro (enlace del líder y formulario general), salvo el caso cupo_lleno. */
    private static function responderInscripcion(array $r, array $evento, array $lider): void
    {
        switch ($r['estado']) {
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
            // Datos para dibujar el boleto en el navegador (cédula enmascarada: últimos 4 dígitos).
            'boleto'  => [
                'evento' => $evento['nombre'],
                'fecha'  => $evento['fecha'],
                'lider'  => $lider['nombre'],
                'cedula' => self::cedulaOculta((string) $r['cedula']),
            ],
        ], 201);
    }

    // =====================================================================
    // Formulario general: la persona elige su líder en una lista desplegable
    // =====================================================================

    /** GET /registro — mismo formulario, con la lista de líderes activos que aún tienen cupo en el evento activo. */
    public static function formularioGeneral(): void
    {
        $evento = Database::eventoActivo();
        if (!$evento) {
            self::mensaje('Registro cerrado', 'En este momento no hay un evento abierto para registro.', 200);
            return;
        }
        if (!self::registroAbierto($evento)) {
            self::mensaje('Registro cerrado', "El registro para \"{$evento['nombre']}\" está cerrado.", 200);
            return;
        }
        $lideres = Database::lideresConCupo((int) $evento['id']);
        if (!$lideres) {
            self::mensaje('Cupos completos', "Todos los cupos para \"{$evento['nombre']}\" están completos.", 200);
            return;
        }
        Http::view('registro', [
            'lider'       => null,
            'lideres'     => $lideres,
            'evento'      => $evento['nombre'],
            'endpoint'    => '/api/registro',
            'ubicaciones' => Database::ubicaciones(),
        ]);
    }

    /** POST /api/registro — igual que el registro por enlace, pero el líder llega en lider_id y se valida en el servidor. */
    public static function registrarGeneral(): void
    {
        $evento = Database::eventoActivo();
        if (!$evento) {
            Http::json(['error' => 'En este momento no hay un evento abierto para registro.'], 409);
            return;
        }
        if (!self::registroAbierto($evento)) {
            Http::json(['error' => 'El registro para este evento está cerrado.'], 409);
            return;
        }
        $body = Http::jsonBody();
        $idsUbicacion = array_map('intval', array_column(Database::ubicaciones(), 'id'));
        [$datos, $errores] = Validator::persona($body, $idsUbicacion);

        // El líder debe existir y estar activo; el cupo lo vuelve a verificar inscribir() dentro de la transacción.
        $liderId = $body['lider_id'] ?? null;
        $lider = (is_int($liderId) || (is_string($liderId) && ctype_digit($liderId)))
            ? Database::liderPorId((int) $liderId) : null;
        if (!$lider || (int) $lider['activo'] !== 1) {
            $errores['lider_id'] = 'Selecciona tu líder de la lista.';
        }
        if ($errores) {
            Http::json(['error' => 'Revisa los campos marcados.', 'campos' => $errores], 422);
            return;
        }

        $r = Database::inscribir((int) $lider['id'], (int) $evento['id'], $datos);
        if ($r['estado'] === 'cupo_lleno') {
            Http::json([
                'error'       => 'Ese líder acaba de completar su cupo. Elige otro líder de la lista.',
                'campos'      => ['lider_id' => 'Cupo completo: elige otro líder.'],
                'lider_lleno' => (int) $lider['id'],
            ], 409);
            return;
        }
        self::responderInscripcion($r, $evento, $lider);
    }

    // =====================================================================
    // Boletos de entrada agrupados por líder (enlace público secreto, sin login)
    // =====================================================================

    /** Cédula con solo los últimos 4 dígitos visibles: ******5678 */
    private static function cedulaOculta(string $c): string
    {
        return str_repeat('*', max(0, strlen($c) - 4)) . substr($c, -4);
    }

    /** Token del enlace público de boletos (config 'boletos_token'); null si no está configurado. */
    public static function boletosToken(): ?string
    {
        $t = (string) (config('boletos_token') ?? '');
        return Validator::token($t) ? $t : null;
    }

    private static function boletosAutorizado(string $token): bool
    {
        $esperado = self::boletosToken();
        return $esperado !== null && hash_equals($esperado, $token);
    }

    /** GET /boletos/{token} — página con buscador y descarga de boletos por líder. */
    public static function boletos(string $token): void
    {
        if (!self::boletosAutorizado($token)) {
            Http::view('enlace-invalido', [], 404);
            return;
        }
        Http::view('boletos', ['endpoint' => '/api/boletos/' . $token]);
    }

    /**
     * GET /api/boletos/{token} — inscritos activos del evento activo, agrupados por líder.
     * Solo lo necesario para el boleto: la cédula sale enmascarada y no se envían celular ni dirección.
     */
    public static function boletosDatos(string $token): void
    {
        if (!self::boletosAutorizado($token)) {
            Http::json(['error' => 'Enlace no válido.'], 404);
            return;
        }
        $evento = Database::eventoActivo();
        $grupos = [];
        foreach ($evento ? Database::boletosEvento((int) $evento['id']) : [] as $b) {
            $id = (int) $b['lider_id'];
            $grupos[$id] ??= ['lider_id' => $id, 'lider' => $b['lider'], 'personas' => []];
            $c = (string) $b['cedula'];
            $grupos[$id]['personas'][] = [
                'nombre' => $b['nombre_completo'],
                'cedula' => self::cedulaOculta($c),
                'qr'     => Http::url('/i/' . $b['token_qr']),
            ];
        }
        Http::json([
            'evento'  => $evento ? ['nombre' => $evento['nombre'], 'fecha' => $evento['fecha']] : null,
            'lideres' => array_values($grupos),
        ]);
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
        if (!Validador::pin()) {
            // Celular sin autorizar (o la misma persona viendo su QR): se pide el PIN de ingreso.
            Http::view('ingreso-pin', ['tokenQr' => $tokenQr, 'volver' => '/i/' . $tokenQr, 'error' => $error], $error ? 401 : 200);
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

    // =====================================================================
    // Perfil del personal de ingreso
    // =====================================================================

    /** GET /ingreso — inicio del personal de ingreso (o inicio de sesión con usuario si no la tiene). */
    public static function ingresoInicio(?string $error = null): void
    {
        $u = Validador::usuario();
        if (!$u) {
            Http::view('ingreso-login', ['error' => $error], $error ? 401 : 200);
            return;
        }
        $evento = Database::eventoActivo();
        Http::view('ingreso-inicio', [
            'usuario' => $u['usuario'],
            'evento'  => $evento,
            'resumen' => $evento ? Database::resumenIngreso((int) $evento['id']) : null,
        ]);
    }

    /** GET /ingreso/escanear — lector de QR en la página: pide el PIN una vez; luego escanear, registrar y seguir. */
    public static function ingresoEscanear(): void
    {
        if (!Validador::pin()) {
            Http::view('ingreso-pin', ['tokenQr' => null, 'volver' => '/ingreso/escanear', 'error' => null]);
            return;
        }
        $evento = Database::eventoActivo();
        $u = Validador::usuario();
        Http::view('ingreso-escanear', [
            'evento'  => $evento,
            'usuario' => $u ? $u['usuario'] : 'PIN de ingreso',
            'csrf'    => Validador::csrf('api'),
        ]);
    }

    /** Estado de la persona frente al evento activo (mismo criterio que la vista ingreso.php). */
    private static function estadoIngreso(?array $evento, ?array $persona, bool $recien): string
    {
        if (!$evento) { return 'sin-evento'; }
        if (!$persona) { return 'no-existe'; }
        if (!$persona['inscripcion_id']) { return 'no-inscrito'; }
        if (!(int) $persona['activa']) { return 'desactivada'; }
        if ($persona['ingreso_en']) { return $recien ? 'ok' : 'repetido'; }
        return 'pendiente';
    }

    /** Respuesta JSON del lector para un QR (consulta o registro). */
    private static function respuestaLector(string $tokenQr, bool $recien): void
    {
        $evento = Database::eventoActivo();
        $p = $evento ? Database::personaParaIngreso($tokenQr, (int) $evento['id']) : null;
        $estado = self::estadoIngreso($evento, $p, $recien);
        Http::json([
            'estado'  => $estado,
            'evento'  => $evento['nombre'] ?? null,
            'persona' => $p ? [
                'nombre'    => $p['nombre_completo'],
                'cedula'    => $p['cedula'],
                'ubicacion' => $p['ubicacion'],
                'lider'     => $p['lider'],
            ] : null,
            'hora'    => $p && $p['ingreso_en'] ? date('h:i a', strtotime($p['ingreso_en'])) : null,
        ]);
    }

    /** Valida el PIN del celular, el token y (en POST) el token anti-CSRF del lector. */
    private static function lectorAutorizado(string $tokenQr, bool $post): ?int
    {
        $dispositivo = Validador::dispositivoIngreso();
        if (!$dispositivo) {
            Http::json(['error' => 'Este celular debe ingresar el PIN de nuevo.', 'login' => true], 401);
            return null;
        }
        if (!Validator::token($tokenQr)) {
            Http::json(['estado' => 'no-existe', 'persona' => null]);
            return null;
        }
        if ($post && (Http::jsonBody() === null || !Validador::checkCsrf('api', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null))) {
            Http::json(['error' => 'La página expiró. Recárgala.'], 403);
            return null;
        }
        return $dispositivo;
    }

    /** GET /api/ingreso/{tokenQr} — ficha de la persona para el lector. */
    public static function lectorConsultar(string $tokenQr): void
    {
        if (self::lectorAutorizado($tokenQr, false) === null) { return; }
        self::respuestaLector($tokenQr, false);
    }

    /** POST /api/ingreso/{tokenQr} — registra el ingreso desde el lector. */
    public static function lectorRegistrar(string $tokenQr): void
    {
        if (($dispositivo = self::lectorAutorizado($tokenQr, true)) === null) { return; }
        $evento = Database::eventoActivo();
        $p = $evento ? Database::personaParaIngreso($tokenQr, (int) $evento['id']) : null;
        $recien = false;
        if ($p && $p['inscripcion_id'] && (int) $p['activa'] && !$p['ingreso_en']) {
            $recien = Database::registrarIngreso((int) $p['inscripcion_id'], $dispositivo);
        }
        self::respuestaLector($tokenQr, $recien);
    }

    /** POST /ingreso — inicia sesión con usuario y contraseña (menú del personal de ingreso). */
    public static function ingresoLogin(): void
    {
        $error = Validador::iniciarSesion((string) ($_POST['usuario'] ?? ''), (string) ($_POST['password'] ?? ''));
        if ($error) {
            self::ingresoInicio($error);
            return;
        }
        Http::redirect('/ingreso');
    }

    /** POST /ingreso/pin — autoriza el celular con el PIN y vuelve al lector o a la ficha del QR. */
    public static function ingresoPin(): void
    {
        $volver = (string) ($_POST['volver'] ?? '');
        $tokenVolver = preg_match('#^/i/([a-f0-9]{32})$#', $volver, $m) ? $m[1] : null;
        $destino = $tokenVolver ? '/i/' . $tokenVolver : '/ingreso/escanear';
        $error = Validador::autorizarPin((string) ($_POST['pin'] ?? ''));
        if ($error) {
            Http::view('ingreso-pin', ['tokenQr' => $tokenVolver, 'volver' => $destino, 'error' => $error], 401);
            return;
        }
        Http::redirect($destino);
    }

    /** POST /ingreso/salir — cierra la sesión de usuario y el PIN de este celular. */
    public static function ingresoSalir(): void
    {
        if (Validador::checkCsrf('salir', $_POST['csrf'] ?? null)) {
            Validador::salir();
        }
        Http::redirect('/ingreso');
    }

    /** POST /i/{tokenQr} — registrar el ingreso (el celular debe estar autorizado con el PIN). */
    public static function ingresoPost(string $tokenQr): void
    {
        if (!Validator::token($tokenQr)) {
            Http::view('enlace-invalido', [], 404);
            return;
        }

        $dispositivo = Validador::dispositivoIngreso();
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
