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

    // true solo en local: muestra errores en pantalla. En GoDaddy debe ir en false.
    'debug' => false,
];
