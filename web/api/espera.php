<?php
declare(strict_types=1);

require __DIR__ . '/../app/api.php';
require __DIR__ . '/../app/espera.php';
require __DIR__ . '/../app/seguridad.php';

endpoint_json('POST', static function (): never {
    $config = configuracion();
    $db = conectar($config['db']);
    limitar_reservas($db, hash_ip($config['secreto']), 'espera');
    registrar_espera($db, $_POST);
    json_respuesta(['ok' => true], 201);
});
