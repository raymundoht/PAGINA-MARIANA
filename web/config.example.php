<?php
declare(strict_types=1);

return [
    'db' => [
        'host' => 'localhost',
        'nombre' => 'mariana',
        'usuario' => 'mariana',
        'clave' => '',
        // 'socket' => '/ruta/mysql.sock',
    ],
    'clave_instalacion' => '', // Elige una clave larga y distinta de la contraseña del panel.
    'secreto' => '', // Genera con: php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
];
