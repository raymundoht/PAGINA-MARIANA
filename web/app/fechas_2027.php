<?php
declare(strict_types=1);

require_once __DIR__ . '/lugares.php';

// Estancias de 2027 que mandó Mariana (29 dic 2026). Se puede repetir sin duplicar nada.
// Los días de la semana y los horarios son provisionales: ella todavía no los confirma.
function cargar_fechas_2027(PDO $db): void
{
    $sedes = [];
    foreach ([
        ['Chihuahua', 'Chihuahua', 'México', 'America/Chihuahua'],
        ['Nueva York', 'Nueva York', 'Estados Unidos', 'America/New_York'],
        ['Denver', 'Denver', 'Estados Unidos', 'America/Denver'],
        ['Guadalajara', 'Guadalajara', 'México', 'America/Mexico_City'],
        ['CDMX', 'Ciudad de México', 'México', 'America/Mexico_City'],
    ] as [$nombre, $ciudad, $pais, $zona]) {
        $id = consulta($db, 'SELECT id FROM sedes WHERE nombre = ?', [$nombre])->fetchColumn();
        $sedes[$nombre] = $id !== false ? (int) $id : guardar_sede($db,
            ['nombre' => $nombre, 'ciudad' => $ciudad, 'pais' => $pais, 'direccion' => '', 'zona_horaria' => $zona, 'activa' => 1]);
    }

    // Donde su lista repite un día (termina una ciudad y empieza otra), ese día queda cerrado por viaje.
    foreach ([
        ['Chihuahua', '2027-01-01', '2027-01-31'],
        ['Denver', '2027-02-01', '2027-02-12'],
        ['Nueva York', '2027-02-15', '2027-04-20'],
        ['Chihuahua', '2027-04-21', '2027-05-20'],
        ['Guadalajara', '2027-05-21', '2027-05-27'],
        ['Chihuahua', '2027-05-28', '2027-06-23'],
        ['CDMX', '2027-06-24', '2027-06-30'],
        ['Chihuahua', '2027-07-01', '2027-07-31'],
    ] as [$nombre, $inicio, $fin]) {
        if (consulta($db, 'SELECT id FROM estancias WHERE sede_id = ? AND fecha_inicio = ?', [$sedes[$nombre], $inicio])->fetchColumn()) {
            continue;
        }
        guardar_estancia($db, ['sede_id' => (string) $sedes[$nombre], 'fecha_inicio' => $inicio, 'fecha_fin' => $fin,
            'dias_semana' => ['1', '2', '3', '4', '5', '6'], 'horarios' => ['11:00', '14:00', '17:00']]);
    }
    foreach (['2027-04-20', '2027-05-20', '2027-06-24'] as $dia) {
        bloquear_dia($db, $dia, 'Día de viaje');
    }
}
