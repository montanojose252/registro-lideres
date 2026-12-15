<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$configFile = APP_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Falta config/config.php (copia config/config.example.php).');
}
$GLOBALS['config'] = require $configFile;

function config(string $key)
{
    return $GLOBALS['config'][$key] ?? null;
}

// Errores: se registran en el log del servidor y nunca se muestran al usuario en producción.
error_reporting(E_ALL);
ini_set('display_errors', config('debug') ? '1' : '0');
ini_set('log_errors', '1');
date_default_timezone_set('America/Bogota');

require APP_ROOT . '/app/Http.php';
require APP_ROOT . '/app/Database.php';
require APP_ROOT . '/app/Validator.php';
require APP_ROOT . '/app/Auth.php';
require APP_ROOT . '/app/Validador.php';
require APP_ROOT . '/app/controllers/PublicController.php';
require APP_ROOT . '/app/controllers/AdminController.php';

set_exception_handler(function (Throwable $e): void {
    error_log('[registro-lideres] ' . $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (Http::wantsJson()) {
        Http::json(['error' => 'Ocurrió un error interno. Intenta de nuevo más tarde.'], 500);
    } else {
        echo 'Ocurrió un error interno. Intenta de nuevo más tarde.';
    }
});

Http::securityHeaders();
