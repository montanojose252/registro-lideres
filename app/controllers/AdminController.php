<?php
declare(strict_types=1);

final class AdminController
{
    private static function enlace(string $token): string
    {
        // La URL se arma desde config (no desde el Host de la petición) para que no sea manipulable.
        return rtrim((string) config('base_url'), '/') . '/r/' . rawurlencode($token);
    }

    private static function presentar(array $l): array
    {
        return [
            'id'             => (int) $l['id'],
            'nombre'         => $l['nombre'],
            'activo'         => (int) $l['activo'] === 1,
            'creado_en'      => $l['creado_en'],
            'cupo'           => (int) $l['cupo'],
            'inscritos'      => isset($l['inscritos']) ? (int) $l['inscritos'] : 0,
            'ingresados'     => isset($l['ingresados']) ? (int) $l['ingresados'] : 0,
            'enlace'         => self::enlace($l['token']),
            'qr_url'         => Http::url('/qr/' . rawurlencode($l['token'])),
            'panel_url'      => Http::url('/lider/' . rawurlencode($l['token_panel'])),
        ];
    }

    /** Exige sesión de admin y, en mutaciones, token CSRF + JSON. Devuelve el cuerpo JSON. */
    private static function guard(bool $mutacion, int $maxBytes = 16384): ?array
    {
        if (!Auth::isAdmin()) {
            Http::json(['error' => 'Sesión no válida. Inicia sesión de nuevo.'], 401);
            return null;
        }
        if (!$mutacion) {
            return [];
        }
        if (!Auth::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            Http::json(['error' => 'Token de seguridad inválido. Recarga la página.'], 403);
            return null;
        }
        $body = Http::jsonBody($maxBytes);
        if ($body === null) {
            Http::json(['error' => 'Solicitud inválida.'], 400);
            return null;
        }
        return $body;
    }

    private static function liderOr404(string $id): ?array
    {
        $lider = ctype_digit($id) ? Database::liderPorId((int) $id) : null;
        if (!$lider) {
            Http::json(['error' => 'Líder no encontrado.'], 404);
        }
        return $lider;
    }

    // ---------- Páginas ----------

    /** GET/POST /admin — login o panel. */
    public static function panel(): void
    {
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::checkCsrf($_POST['csrf'] ?? null)) {
                $error = 'La sesión expiró. Intenta de nuevo.';
            } elseif (Auth::login((string) ($_POST['password'] ?? ''))) {
                header('Location: ' . Http::basePath() . '/admin', true, 303);
                return;
            } else {
                $error = 'Contraseña incorrecta.';
            }
        }
        if (!Auth::isAdmin()) {
            Http::view('login', ['error' => $error, 'csrf' => Auth::csrf()], $error ? 401 : 200);
            return;
        }
        Http::view('admin', [
            'csrf'           => Auth::csrf(),
            'formularioUrl'  => Http::url('/registro'),
            'boletosUrl'     => PublicController::boletosToken() ? Http::url('/boletos/' . PublicController::boletosToken()) : null,
        ]);
    }

    /** POST /admin/salir */
    public static function salir(): void
    {
        if (Auth::checkCsrf($_POST['csrf'] ?? null)) {
            Auth::logout();
        }
        header('Location: ' . Http::basePath() . '/admin', true, 303);
    }

    // ---------- API ----------

    /** GET /api/admin/lideres */
    public static function listar(): void
    {
        if (self::guard(false) === null) { return; }
        $evento = Database::eventoActivo();
        Http::json(array_map([self::class, 'presentar'], Database::listarLideres($evento ? (int) $evento['id'] : null)));
    }

    /** POST /api/admin/lideres  { nombre } */
    public static function crear(): void
    {
        if (($b = self::guard(true)) === null) { return; }
        [$nombre, $error] = Validator::nombreLider($b['nombre'] ?? null);
        if ($error) {
            Http::json(['error' => $error], 422);
            return;
        }
        Http::json(self::presentar(Database::crearLider($nombre)), 201);
    }

    /** POST /api/admin/lideres/cupo  { cupo } — mismo cupo por evento para todos los líderes. */
    public static function cupoTodos(): void
    {
        if (($b = self::guard(true)) === null) { return; }
        [$cupo, $error] = Validator::cupo($b['cupo'] ?? null);
        if ($error) {
            Http::json(['error' => $error], 422);
            return;
        }
        Http::json(['ok' => true, 'cupo' => $cupo, 'lideres' => Database::cupoTodosLideres($cupo)]);
    }

    /** POST /api/admin/lideres/{id}  { nombre?, activo? } */
    public static function actualizar(string $id): void
    {
        if (($b = self::guard(true)) === null) { return; }
        if (!($lider = self::liderOr404($id))) { return; }

        [$nombre, $error] = Validator::nombreLider($b['nombre'] ?? $lider['nombre']);
        if ($error) {
            Http::json(['error' => $error], 422);
            return;
        }
        if (array_key_exists('activo', $b) && !is_bool($b['activo'])) {
            Http::json(['error' => 'El campo activo debe ser verdadero o falso.'], 422);
            return;
        }
        $activo = $b['activo'] ?? ((int) $lider['activo'] === 1);
        $cupo = (int) $lider['cupo'];
        if (array_key_exists('cupo', $b)) {
            [$cupo, $error] = Validator::cupo($b['cupo']);
            if ($error) {
                Http::json(['error' => $error], 422);
                return;
            }
        }
        Http::json(self::presentar(Database::actualizarLider((int) $lider['id'], $nombre, $activo, $cupo)));
    }

    /**
     * POST /api/admin/lideres/importar  { filas: [{fila, nombre}, ...] }
     * Carga masiva desde Excel (leído en el navegador). Omite nombres inválidos y los que ya existen.
     */
    public static function importar(): void
    {
        $maxFilas = 2000;
        if (($b = self::guard(true, 512 * 1024)) === null) { return; }
        $filas = $b['filas'] ?? null;
        if (!is_array($filas) || !$filas) {
            Http::json(['error' => 'El archivo no tiene líderes para cargar.'], 422);
            return;
        }
        if (count($filas) > $maxFilas) {
            Http::json(['error' => "Máximo {$maxFilas} líderes por carga."], 422);
            return;
        }

        $validas = [];
        $omitidos = [];
        foreach ($filas as $f) {
            $fila = is_array($f) && is_int($f['fila'] ?? null) ? $f['fila'] : null;
            [$nombre, $error] = Validator::nombreLider(is_array($f) ? ($f['nombre'] ?? null) : null);
            if ($error) {
                $omitidos[] = ['fila' => $fila, 'nombre' => is_array($f) ? (string) ($f['nombre'] ?? '') : '', 'motivo' => 'nombre inválido'];
            } else {
                $validas[] = ['fila' => $fila, 'nombre' => $nombre];
            }
        }

        $r = Database::importarLideres($validas);
        Http::json([
            'creados'  => $r['creados'],
            'omitidos' => array_merge($omitidos, $r['omitidos']),
        ]);
    }

    /** POST /api/admin/lideres/{id}/regenerar — invalida enlace y QR anteriores. */
    public static function regenerar(string $id): void
    {
        if (self::guard(true) === null) { return; }
        if (!($lider = self::liderOr404($id))) { return; }
        Http::json(self::presentar(Database::regenerarToken((int) $lider['id'])));
    }

    /**
     * POST /api/admin/lideres/{id}/eliminar — borra el líder solo si no tiene personas
     * inscritas en ningún evento (para no perder registros ni ingresos).
     */
    public static function eliminar(string $id): void
    {
        if (self::guard(true) === null) { return; }
        if (!($lider = self::liderOr404($id))) { return; }
        $inscripciones = Database::eliminarLider((int) $lider['id']);
        if ($inscripciones > 0) {
            Http::json(['error' => "No se puede eliminar a {$lider['nombre']}: tiene {$inscripciones} persona(s) inscrita(s). Usa \"Desactivar\" para que su enlace deje de recibir registros."], 409);
            return;
        }
        Http::json(['ok' => true]);
    }

    /**
     * GET /api/admin/estadisticas?evento=ID — datos de la gráfica, consultados en la BD real.
     * Sin ?evento usa el evento activo.
     */
    public static function estadisticas(): void
    {
        if (self::guard(false) === null) { return; }
        $evento = isset($_GET['evento']) && ctype_digit((string) $_GET['evento'])
            ? Database::eventoPorId((int) $_GET['evento'])
            : Database::eventoActivo();
        if (!$evento) {
            Http::json(['evento' => null, 'inscritos' => 0, 'ingresados' => 0, 'porLider' => []]);
            return;
        }
        $s = Database::estadisticas((int) $evento['id']);
        Http::json([
            'evento'     => ['id' => (int) $evento['id'], 'nombre' => $evento['nombre']],
            'inscritos'  => (int) $s['totales']['inscritos'],
            'ingresados' => (int) $s['totales']['ingresados'],
            'porLider'   => array_map(static fn ($l) => [
                'id'         => (int) $l['id'],
                'nombre'     => $l['nombre'],
                'activo'     => (int) $l['activo'] === 1,
                'cupo'       => (int) $l['cupo'],
                'inscritos'  => (int) $l['inscritos'],
                'ingresados' => (int) $l['ingresados'],
            ], $s['porLider']),
        ]);
    }

    // ---------- Eventos ----------

    private static function presentarEvento(array $e): array
    {
        return [
            'id'         => (int) $e['id'],
            'nombre'     => $e['nombre'],
            'fecha'      => $e['fecha'],
            'activo'     => (int) $e['activo'] === 1,
            'registro_abierto' => (int) ($e['registro_abierto'] ?? 1) === 1,
            'inscritos'  => (int) ($e['inscritos'] ?? 0),
            'ingresados' => (int) ($e['ingresados'] ?? 0),
        ];
    }

    /** GET /api/admin/eventos */
    public static function eventos(): void
    {
        if (self::guard(false) === null) { return; }
        Http::json(array_map([self::class, 'presentarEvento'], Database::listarEventos()));
    }

    /** POST /api/admin/eventos  { nombre, fecha? } */
    public static function crearEvento(): void
    {
        if (($b = self::guard(true)) === null) { return; }
        [$datos, $error] = Validator::evento($b);
        if ($error) {
            Http::json(['error' => $error], 422);
            return;
        }
        Http::json(self::presentarEvento(Database::crearEvento($datos['nombre'], $datos['fecha'])), 201);
    }

    /** POST /api/admin/eventos/{id}/activar — deja ese evento como el único activo. */
    /** POST /api/admin/eventos/{id}/registro  { abierto: bool } — abre o cierra el registro del evento. */
    public static function registroEvento(string $id): void
    {
        if (($b = self::guard(true)) === null) { return; }
        $evento = ctype_digit($id) ? Database::eventoPorId((int) $id) : null;
        if (!$evento) {
            Http::json(['error' => 'Evento no encontrado.'], 404);
            return;
        }
        if (!is_bool($b['abierto'] ?? null)) {
            Http::json(['error' => 'Solicitud inválida.'], 422);
            return;
        }
        if (!array_key_exists('registro_abierto', $evento)) {
            Http::json(['error' => 'Falta ejecutar database/migracion_004_cerrar_registro.sql en phpMyAdmin.'], 409);
            return;
        }
        Database::cambiarRegistroEvento((int) $evento['id'], $b['abierto']);
        Http::json(['ok' => true, 'abierto' => $b['abierto']]);
    }

    public static function activarEvento(string $id): void
    {
        if (self::guard(true) === null) { return; }
        $evento = ctype_digit($id) ? Database::eventoPorId((int) $id) : null;
        if (!$evento) {
            Http::json(['error' => 'Evento no encontrado.'], 404);
            return;
        }
        Database::activarEvento((int) $evento['id']);
        Http::json(['ok' => true]);
    }

    // ---------- Personas de un líder ----------

    /** GET /api/admin/lideres/{id}/personas?evento=ID (por defecto el evento activo) */
    public static function personas(string $id): void
    {
        if (self::guard(false) === null) { return; }
        if (!($lider = self::liderOr404($id))) { return; }
        $evento = isset($_GET['evento']) && ctype_digit((string) $_GET['evento'])
            ? Database::eventoPorId((int) $_GET['evento'])
            : Database::eventoActivo();
        $personas = $evento ? Database::personasDeLider((int) $lider['id'], (int) $evento['id']) : [];
        Http::json([
            'lider'    => $lider['nombre'],
            'evento'   => $evento ? $evento['nombre'] : null,
            'personas' => array_map(static fn ($p) => [
                'inscripcion_id' => (int) $p['inscripcion_id'],
                'activa'     => (int) $p['activa'] === 1,
                'nombre'     => $p['nombre_completo'],
                'cedula'     => $p['cedula'],
                'telefono'   => $p['telefono'],
                'ubicacion'  => $p['ubicacion'],
                'ingreso_en' => $p['ingreso_en'],
                'qr'         => Http::url('/i/' . $p['token_qr']),
            ], $personas),
        ]);
    }

    /** POST /api/admin/inscripciones/{id}/estado  { activa: bool } — desactivar/reactivar en su evento. */
    public static function estadoInscripcion(string $id): void
    {
        if (($b = self::guard(true)) === null) { return; }
        if (!ctype_digit($id) || !is_bool($b['activa'] ?? null)) {
            Http::json(['error' => 'Solicitud inválida.'], 422);
            return;
        }
        $r = Database::cambiarEstadoInscripcion((int) $id, $b['activa']);
        $errores = [
            'no_encontrada' => [404, 'Inscripción no encontrada.'],
            'ya_ingreso'    => [409, 'Esta persona ya ingresó al evento; no se puede desactivar.'],
            'cupo_lleno'    => [409, 'El líder no tiene cupo disponible para reactivarla. Amplía su cupo o desactiva a otra persona.'],
        ];
        if (isset($errores[$r])) {
            Http::json(['error' => $errores[$r][1]], $errores[$r][0]);
            return;
        }
        Http::json(['ok' => true]);
    }

    // ---------- Reporte Excel de inscritos por líder ----------

    /** GET /api/admin/reporte?evento=ID (por defecto el evento activo) — datos para el Excel. */
    public static function reporte(): void
    {
        if (self::guard(false) === null) { return; }
        $evento = isset($_GET['evento']) && ctype_digit((string) $_GET['evento'])
            ? Database::eventoPorId((int) $_GET['evento'])
            : Database::eventoActivo();
        if (!$evento) {
            Http::json(['error' => 'No hay un evento para el reporte.'], 404);
            return;
        }
        Http::json([
            'evento'   => ['nombre' => $evento['nombre'], 'fecha' => $evento['fecha']],
            'lideres'  => array_map(static fn ($l) => [
                'nombre'     => $l['nombre'],
                'activo'     => (int) $l['activo'] === 1,
                'cupo'       => (int) $l['cupo'],
                'inscritos'  => (int) $l['inscritos'],
                'ingresados' => (int) $l['ingresados'],
            ], Database::listarLideres((int) $evento['id'])),
            'personas' => array_map(static fn ($p) => [
                'lider'          => $p['lider'],
                'nombre'         => $p['nombre_completo'],
                'cedula'         => $p['cedula'],
                'telefono'       => $p['telefono'],
                'direccion'      => $p['direccion'],
                'ubicacion'      => $p['ubicacion'],
                'correo'         => $p['correo'],
                'activa'         => (int) $p['activa'] === 1,
                'registro'       => $p['creado_en'],
                'ingreso'        => $p['ingreso_en'],
                'registrado_por' => $p['registrado_por'],
            ], Database::reporteInscritos((int) $evento['id'])),
        ]);
    }

    // ---------- Usuarios del personal de ingreso ----------

    private static function presentarUsuario(array $u): array
    {
        return [
            'id'       => (int) $u['id'],
            'nombre'   => $u['nombre'],
            'usuario'  => $u['usuario'],
            'activo'   => (int) $u['activo'] === 1,
            'ingresos' => (int) ($u['ingresos'] ?? 0),
            'sesiones' => (int) ($u['sesiones'] ?? 0),
        ];
    }

    /** GET /api/admin/usuarios-ingreso */
    public static function usuariosIngreso(): void
    {
        if (self::guard(false) === null) { return; }
        try {
            $lista = Database::listarUsuariosIngreso();
        } catch (PDOException $e) {
            Http::json(['error' => 'Falta ejecutar database/migracion_005_usuarios_ingreso.sql en phpMyAdmin.', 'migracion' => false], 409);
            return;
        }
        Http::json(array_map([self::class, 'presentarUsuario'], $lista));
    }

    /** POST /api/admin/usuarios-ingreso  { nombre, usuario, password } */
    public static function crearUsuarioIngreso(): void
    {
        if (($b = self::guard(true)) === null) { return; }
        [$nombre, $e1] = Validator::nombreLider($b['nombre'] ?? null);
        [$usuario, $e2] = Validator::usuarioIngreso($b['usuario'] ?? null);
        [$password, $e3] = Validator::passwordIngreso($b['password'] ?? null);
        if ($e1 || $e2 || $e3) {
            Http::json(['error' => $e1 ?? $e2 ?? $e3], 422);
            return;
        }
        $id = Database::crearUsuarioIngreso($nombre, $usuario, password_hash($password, PASSWORD_DEFAULT));
        if ($id === null) {
            Http::json(['error' => "Ya existe el usuario \"{$usuario}\"."], 409);
            return;
        }
        Http::json(self::presentarUsuario(Database::usuarioIngresoPorId($id)), 201);
    }

    /** POST /api/admin/usuarios-ingreso/{id}  { activo?, password? } — cambiar estado o contraseña (cierra sus sesiones). */
    public static function actualizarUsuarioIngreso(string $id): void
    {
        if (($b = self::guard(true)) === null) { return; }
        $u = ctype_digit($id) ? Database::usuarioIngresoPorId((int) $id) : null;
        if (!$u) {
            Http::json(['error' => 'Usuario no encontrado.'], 404);
            return;
        }
        $activo = null;
        if (array_key_exists('activo', $b)) {
            if (!is_bool($b['activo'])) {
                Http::json(['error' => 'Solicitud inválida.'], 422);
                return;
            }
            $activo = $b['activo'];
        }
        $hash = null;
        if (array_key_exists('password', $b)) {
            [$password, $error] = Validator::passwordIngreso($b['password']);
            if ($error) {
                Http::json(['error' => $error], 422);
                return;
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
        }
        Database::actualizarUsuarioIngreso((int) $u['id'], $activo, $hash);
        Http::json(['ok' => true]);
    }

    // ---------- Validadores ----------

    /** GET /api/admin/validadores */
    public static function validadores(): void
    {
        if (self::guard(false) === null) { return; }
        Http::json(['autorizados' => Database::contarDispositivos()]);
    }

    /** POST /api/admin/validadores/revocar — desautoriza todos los celulares. */
    public static function revocarValidadores(): void
    {
        if (self::guard(true) === null) { return; }
        Http::json(['revocados' => Database::revocarDispositivos()]);
    }
}
