<?php
declare(strict_types=1);

$nombreDb = getenv('DB_NAME') ?: '';
if (PHP_SAPI !== 'cli' || !str_ends_with($nombreDb, '_test')) {
    fwrite(STDERR, "Solo se permiten bases cuyo nombre termina en _test.\n");
    exit(1);
}
$config = [
    'host' => getenv('DB_HOST') ?: 'localhost',
    'socket' => getenv('DB_SOCKET') ?: '',
    'nombre' => $nombreDb,
    'usuario' => getenv('DB_USER') ?: 'root',
    'clave' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
];

require __DIR__ . '/../web/app/agenda.php';
try {
    $db = conectar($config);
} catch (PDOException $error) {
    fwrite(STDERR, "No se pudo conectar a la base de pruebas: " . $error->getMessage() . "\n");
    exit(1);
}
if (consulta($db, 'SELECT DATABASE()')->fetchColumn() !== $nombreDb) {
    fwrite(STDERR, "La base seleccionada no coincide con DB_NAME.\n");
    exit(1);
}
foreach (['suscripciones', 'dispositivos', 'ajustes', 'espera', 'cita_fotos', 'citas', 'bloqueos', 'estancias', 'sedes', 'usuarios', 'intentos'] as $tabla) {
    $db->prepare("DROP TABLE IF EXISTS `$tabla`")->execute();
}
crear_tablas($db);

function igual(mixed $esperado, mixed $obtenido): void
{
    if ($esperado !== $obtenido) {
        throw new RuntimeException('Esperado ' . var_export($esperado, true) . ', obtenido ' . var_export($obtenido, true));
    }
}

function falla(string $codigo, callable $accion): AgendaError
{
    try {
        $accion();
    } catch (AgendaError $error) {
        igual($codigo, $error->getMessage());
        return $error;
    }
    throw new RuntimeException("Se esperaba el error $codigo");
}

$chi = guardar_sede($db, ['nombre' => 'Chihuahua', 'ciudad' => 'Chihuahua', 'pais' => 'México',
    'zona_horaria' => 'America/Chihuahua', 'activa' => '1']);
$ny = guardar_sede($db, ['nombre' => 'Nueva York', 'ciudad' => 'Nueva York', 'pais' => 'Estados Unidos',
    'zona_horaria' => 'America/New_York', 'activa' => '1']);
$periodo = ['sede_id' => (string) $chi, 'fecha_inicio' => '2027-01-04', 'fecha_fin' => '2027-01-11',
    'dias_semana' => ['1', '2', '3', '4', '5'], 'horarios' => ['11:00', '14:00']];
$estancia = guardar_estancia($db, $periodo);
$ahora = new DateTimeImmutable('2027-01-04 17:00:00 UTC');
$base = ['sede_id' => (string) $chi, 'fecha' => '2027-01-05', 'hora' => '11:00', 'nombre' => 'Ana',
    'telefono' => '+52 614 123 4567', 'idea' => 'Una rama', 'zona_cuerpo' => 'Brazo',
    'tamano' => 'chico', 'tipo' => 'propia', 'idioma' => 'es', 'mayor_edad' => '1'];

igual([], validar_cita($base)[1]);
igual(['fecha' => 'invalido', 'nombre' => 'requerido', 'telefono' => 'invalido', 'mayor_edad' => 'requerido'],
    validar_cita(array_replace($base, ['fecha' => '2027-02-29', 'nombre' => '', 'telefono' => 'abcdef1234567', 'mayor_edad' => '0']))[1]);
igual(['tamano' => 'invalido', 'idioma' => 'invalido', 'sitio' => 'invalido'],
    validar_cita(array_replace($base, ['tamano' => 'enorme', 'idioma' => 'pt', 'sitio' => 'bot']))[1]);
falla('traslape', fn () => guardar_estancia($db, array_replace($periodo, ['sede_id' => (string) $ny, 'fecha_inicio' => '2027-01-11'])));
$horas = disponibilidad($db, $chi, '2027-01', $ahora);
igual(['11:00', '14:00'], $horas['2027-01-05']);
igual(['14:00'], disponibilidad($db, $chi, '2027-01', $ahora->modify('+1 second'))['2027-01-05']);
igual(false, isset($horas['2027-01-03']));
igual(false, isset($horas['2027-01-12']));
igual(false, isset($horas['2027-01-09']));
bloquear_dia($db, '2027-01-06', 'Descanso');
igual(false, isset(disponibilidad($db, $chi, '2027-01', $ahora)['2027-01-06']));
desbloquear_dia($db, '2027-01-06');
igual(['11:00', '14:00'], disponibilidad($db, $chi, '2027-01', $ahora)['2027-01-06']);

$primera = crear_cita($db, $base, [], false, $ahora);
igual(['14:00'], disponibilidad($db, $chi, '2027-01', $ahora)['2027-01-05']);
falla('ocupado', fn () => crear_cita($db, $base, [], false, $ahora));
igual(1, falla('citas_fuera', fn () => guardar_estancia($db, array_replace($periodo, ['horarios' => ['14:00']]), $estancia))->cantidad);
igual(1, falla('citas_fuera', fn () => borrar_estancia($db, $estancia))->cantidad);
cambiar_estado($db, $primera['id'], 'cancelada');
igual(['11:00', '14:00'], disponibilidad($db, $chi, '2027-01', $ahora)['2027-01-05']);
$segunda = crear_cita($db, $base, [], false, $ahora);
falla('ocupado', fn () => cambiar_estado($db, $primera['id'], 'confirmada'));
igual('cancelada', obtener_cita($db, $primera['id'])['estado']);
igual('pendiente', obtener_cita($db, $segunda['id'])['estado']);

$manual = array_replace($base, ['fecha' => '2027-01-04', 'hora' => '09:25']);
igual('confirmada', obtener_cita($db, crear_cita($db, $manual, [], true, $ahora)['id'])['estado']);
falla('ocupado', fn () => crear_cita($db, array_replace($manual, ['fecha' => '2027-01-12']), [], true, $ahora));
falla('ocupado', fn () => crear_cita($db, array_replace($manual, ['fecha' => '2027-01-09']), [], true, $ahora));
bloquear_dia($db, '2027-01-08', 'Descanso');
falla('ocupado', fn () => crear_cita($db, array_replace($manual, ['fecha' => '2027-01-08']), [], true, $ahora));
$antesDelCambio = new DateTimeImmutable('2027-03-13 11:00:00', new DateTimeZone('America/New_York'));
igual(false, cumple_anticipacion('2027-03-14', '11:59', 'America/New_York', $antesDelCambio));
igual(true, cumple_anticipacion('2027-03-14', '12:00', 'America/New_York', $antesDelCambio));
igual(['sede_id' => $chi, 'ciudad' => 'Chihuahua', 'pais' => 'México', 'hasta' => '2027-01-11'],
    sede_de_hoy($db, new DateTimeImmutable('2027-01-12 05:59:00 UTC')));
igual(null, sede_de_hoy($db, new DateTimeImmutable('2027-01-12 06:00:00 UTC')));
igual(null, sede_de_hoy($db, new DateTimeImmutable('2027-01-04 05:30:00 UTC')));

require __DIR__ . '/concurrencia.php';
probar_concurrencia($config, $db, array_replace($base, ['fecha' => '2027-01-07']), $ahora);
require __DIR__ . '/version2.php';
require __DIR__ . '/avisos.php';
echo "Pruebas de agenda, concurrencia, versión 2, ciudades y avisos correctas.\n";
