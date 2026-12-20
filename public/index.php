<?php
declare(strict_types=1);

// Servidor de desarrollo de PHP (php -S): deja que sirva los archivos estáticos.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

// Front controller: única entrada PHP expuesta a la web.
// Si en el hosting copias solo la carpeta public/ a otra ubicación, ajusta esta ruta
// para que apunte a la carpeta raíz del proyecto (la que contiene app/ y config/).
require dirname(__DIR__) . '/app/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = Http::basePath();
if ($base !== '' && strpos($path, $base) === 0) {
    $path = substr($path, strlen($base));
}
$path = '/' . trim($path, '/');

// Tabla de rutas: [método, patrón, handler, ¿usa sesión de admin?]
$rutas = [
    ['GET',  '#^/r/([^/]+)$#',                              [PublicController::class, 'formulario'], false],
    ['GET',  '#^/qr/([^/]+)$#',                             [PublicController::class, 'qr'],         false],
    ['GET',  '#^/mi-qr$#',                                  [PublicController::class, 'miQr'],       false],
    ['POST', '#^/api/mi-qr$#',                              [PublicController::class, 'buscarMiQr'], false],
    ['GET',  '#^/ingreso$#',                                [PublicController::class, 'ingresoInicio'], false],
    ['POST', '#^/ingreso$#',                                [PublicController::class, 'ingresoLogin'], false],
    ['GET',  '#^/ingreso/escanear$#',                       [PublicController::class, 'ingresoEscanear'], false],
    ['GET',  '#^/api/ingreso/([^/]+)$#',                    [PublicController::class, 'lectorConsultar'], false],
    ['POST', '#^/api/ingreso/([^/]+)$#',                    [PublicController::class, 'lectorRegistrar'], false],
    ['POST', '#^/ingreso/pin$#',                            [PublicController::class, 'ingresoPin'], false],
    ['POST', '#^/ingreso/salir$#',                          [PublicController::class, 'ingresoSalir'], false],
    ['GET',  '#^/i/([^/]+)$#',                              [PublicController::class, 'ingreso'],    false],
    ['POST', '#^/i/([^/]+)$#',                              [PublicController::class, 'ingresoPost'], false],
    ['GET',  '#^/lider/([^/]+)$#',                          [PublicController::class, 'panelLider'], false],
    ['POST', '#^/lider/([^/]+)/inscripciones/([0-9]+)$#',   [PublicController::class, 'panelLiderEstado'], false],
    ['POST', '#^/api/registro/([^/]+)$#',                   [PublicController::class, 'registrar'],  false],
    ['GET',  '#^/registro$#',                               [PublicController::class, 'formularioGeneral'], false],
    ['POST', '#^/api/registro$#',                           [PublicController::class, 'registrarGeneral'], false],
    ['GET',  '#^/boletos/([^/]+)$#',                        [PublicController::class, 'boletos'],    false],
    ['GET',  '#^/api/boletos/([^/]+)$#',                    [PublicController::class, 'boletosDatos'], false],
    ['GET',  '#^/admin$#',                                  [AdminController::class, 'panel'],        true],
    ['POST', '#^/admin$#',                                  [AdminController::class, 'panel'],        true],
    ['POST', '#^/admin/salir$#',                            [AdminController::class, 'salir'],        true],
    ['GET',  '#^/api/admin/lideres$#',                      [AdminController::class, 'listar'],       true],
    ['POST', '#^/api/admin/lideres$#',                      [AdminController::class, 'crear'],        true],
    ['POST', '#^/api/admin/lideres/cupo$#',                 [AdminController::class, 'cupoTodos'],    true],
    ['POST', '#^/api/admin/lideres/importar$#',             [AdminController::class, 'importar'],     true],
    ['POST', '#^/api/admin/lideres/([0-9]+)$#',             [AdminController::class, 'actualizar'],   true],
    ['POST', '#^/api/admin/lideres/([0-9]+)/regenerar$#',   [AdminController::class, 'regenerar'],    true],
    ['POST', '#^/api/admin/lideres/([0-9]+)/eliminar$#',    [AdminController::class, 'eliminar'],     true],
    ['GET',  '#^/api/admin/estadisticas$#',                 [AdminController::class, 'estadisticas'], true],
    ['GET',  '#^/api/admin/lideres/([0-9]+)/personas$#',    [AdminController::class, 'personas'],     true],
    ['GET',  '#^/api/admin/eventos$#',                      [AdminController::class, 'eventos'],      true],
    ['POST', '#^/api/admin/eventos$#',                      [AdminController::class, 'crearEvento'],  true],
    ['POST', '#^/api/admin/eventos/([0-9]+)/registro$#',    [AdminController::class, 'registroEvento'], true],
    ['POST', '#^/api/admin/eventos/([0-9]+)/activar$#',     [AdminController::class, 'activarEvento'], true],
    ['POST', '#^/api/admin/inscripciones/([0-9]+)/estado$#', [AdminController::class, 'estadoInscripcion'], true],
    ['GET',  '#^/api/admin/reporte$#',                      [AdminController::class, 'reporte'],      true],
    ['GET',  '#^/api/admin/usuarios-ingreso$#',             [AdminController::class, 'usuariosIngreso'], true],
    ['POST', '#^/api/admin/usuarios-ingreso$#',             [AdminController::class, 'crearUsuarioIngreso'], true],
    ['POST', '#^/api/admin/usuarios-ingreso/([0-9]+)$#',    [AdminController::class, 'actualizarUsuarioIngreso'], true],
    ['GET',  '#^/api/admin/validadores$#',                  [AdminController::class, 'validadores'],  true],
    ['POST', '#^/api/admin/validadores/revocar$#',          [AdminController::class, 'revocarValidadores'], true],
];

if ($path === '/') {
    header('Location: ' . $base . '/admin', true, 302);
    exit;
}

$rutaExiste = false;
foreach ($rutas as [$m, $patron, $handler, $sesion]) {
    if (!preg_match($patron, $path, $coinc)) {
        continue;
    }
    $rutaExiste = true;
    if ($m !== $method) {
        continue;
    }
    if ($sesion) {
        Auth::start();
    }
    array_shift($coinc);
    call_user_func_array($handler, $coinc);
    exit;
}

if ($rutaExiste) {
    Http::json(['error' => 'Método no permitido.'], 405);
} elseif (Http::wantsJson()) {
    Http::json(['error' => 'No encontrado.'], 404);
} else {
    Http::view('enlace-invalido', [], 404);
}
