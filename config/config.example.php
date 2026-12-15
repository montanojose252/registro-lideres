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

    // PIN que escriben los validadores de ingreso la PRIMERA vez en su celular (hash).
    // Usa mínimo 6 caracteres. Generarlo igual que el de admin (en la Terminal de cPanel):
    //   read -rs -p "PIN: " P; echo; P="$P" php -r 'echo password_hash(getenv("P"), PASSWORD_DEFAULT), PHP_EOL;'; unset P
    'validador_pin_hash' => '',

    // Zona horaria de la base de datos para las horas de registro e ingreso (Colombia = -05:00).
    'db_time_zone' => '-05:00',

    // true solo en local: muestra errores en pantalla. En GoDaddy debe ir en false.
    'debug' => false,
];
