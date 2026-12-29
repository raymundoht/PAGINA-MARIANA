<?php
declare(strict_types=1);
require __DIR__ . '/../app/api.php';

endpoint_json('GET', static function (): never {
    json_respuesta(sedes_publicas(conectar(configuracion()['db'])));
});
