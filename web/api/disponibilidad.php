<?php
declare(strict_types=1);
require __DIR__ . '/../app/api.php';

endpoint_json('GET', static function (): never {
    $sede = id_valido($_GET['sede'] ?? null);
    $mes = $_GET['mes'] ?? null;
    $tamano = $_GET['tamano'] ?? 'chico';
    if ($sede === null || !mes_valido($mes) || !is_string($tamano) || !isset(DURACIONES_TAMANO[$tamano])) {
        throw new AgendaError('parametros');
    }
    $dias = disponibilidad(conectar(configuracion()['db']), $sede, $mes, duracion: DURACIONES_TAMANO[$tamano]);
    json_respuesta(['mes' => $mes, 'dias' => (object) $dias]);
});
