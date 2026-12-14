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
            'total_personas' => isset($l['total_personas']) ? (int) $l['total_personas'] : null,
            'enlace'         => self::enlace($l['token']),
        ];
    }

    /** Exige sesión de admin y, en mutaciones, token CSRF + JSON. Devuelve el cuerpo JSON. */
    private static function guard(bool $mutacion): ?array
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
        $body = Http::jsonBody();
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
        Http::view('admin', ['csrf' => Auth::csrf()]);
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
        Http::json(array_map([self::class, 'presentar'], Database::listarLideres()));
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
        Http::json(self::presentar(Database::actualizarLider((int) $lider['id'], $nombre, $activo)));
    }

    /** POST /api/admin/lideres/{id}/regenerar — invalida enlace y QR anteriores. */
    public static function regenerar(string $id): void
    {
        if (self::guard(true) === null) { return; }
        if (!($lider = self::liderOr404($id))) { return; }
        Http::json(self::presentar(Database::regenerarToken((int) $lider['id'])));
    }

    /** GET /api/admin/estadisticas — datos de la gráfica, consultados en la BD real. */
    public static function estadisticas(): void
    {
        if (self::guard(false) === null) { return; }
        $s = Database::estadisticas();
        Http::json([
            'total'    => $s['total'],
            'porLider' => array_map(static fn ($l) => [
                'id'     => (int) $l['id'],
                'nombre' => $l['nombre'],
                'activo' => (int) $l['activo'] === 1,
                'total'  => (int) $l['total'],
            ], $s['porLider']),
        ]);
    }
}
