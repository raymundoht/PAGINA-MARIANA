<?php
declare(strict_types=1);
require __DIR__ . '/../app/api.php';

endpoint_json('GET', static function (): never {
    $sede = id_valido($_GET['sede'] ?? null);
    $mes = $_GET['mes'] ?? null;
    if ($sede === null || !mes_valido($mes)) {
        throw new AgendaError('parametros');
    }
    $dias = disponibilidad(conectar(configuracion()['db']), $sede, $mes);
    json_respuesta(['mes' => $mes, 'dias' => (object) $dias]);
});
