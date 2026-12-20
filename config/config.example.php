<?php
// Copia este archivo como config/config.php y completa los valores.
// config/config.php está en .gitignore: NUNCA subas credenciales a GitHub.
return [
    // URL pública con la que se arman los enlaces y los QR (sin "/" al final).
    // Ej.: 'https://registro.midominio.com' o 'https://midominio.com/registro'
    'base_url' => 'http://localhost:8000',

    'db' => [
        'host'     => 'localhost',
        'port'     => 3306,
        'name'     => 'NOMBRE_BD',
        'user'     => 'USUARIO_BD',
        'password' => 'CLAVE_BD',
    ],

    // Contraseña del panel en forma de hash. Generarla con:
    //   php -r "echo password_hash('TuClaveSegura', PASSWORD_DEFAULT), PHP_EOL;"
    'admin_password_hash' => '',

    // Ya no se usa: desde la migración 005 el personal de ingreso entra con usuario y contraseña
    // creados en /admin → "Personal de ingreso". Se deja vacío.
    'validador_pin_hash' => '',

    // Token del enlace público de boletos por líder: {base_url}/boletos/{boletos_token} (sin login).
    // Quien tenga el enlace puede descargar los boletos de todos, compártelo solo con quien los envía.
    // Generarlo (32 caracteres hex):  php -r "echo bin2hex(random_bytes(16)), PHP_EOL;"
    // Para invalidar el enlace, cámbialo por uno nuevo. Vacío = enlace deshabilitado.
    'boletos_token' => '',

    // Zona horaria de la base de datos para las horas de registro e ingreso (Colombia = -05:00).
    'db_time_zone' => '-05:00',

    // true solo en local: muestra errores en pantalla. En GoDaddy debe ir en false.
    'debug' => false,
];
