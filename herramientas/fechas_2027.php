<?php
// Uso: php herramientas/fechas_2027.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../web/app/fechas_2027.php';
$db = conectar(configuracion()['db']);
cargar_fechas_2027($db);
echo count(estancias($db)), " estancias\n";
