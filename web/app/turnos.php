<?php
declare(strict_types=1);

require_once __DIR__ . '/base.php';

function fecha_turno(string $fecha, string $hora, string $zona): ?DateTimeImmutable
{
    $turno = new DateTimeImmutable("$fecha $hora", new DateTimeZone($zona));
    return $turno->format('Y-m-d H:i') === "$fecha $hora" ? $turno : null;
}

function citas_ocupadas(PDO $db, DateTimeImmutable $inicio, DateTimeImmutable $fin, ?int $excepto = null): array
{
    // Cubre citas que cruzan medianoche y cambios de fecha entre husos.
    $citas = consulta($db, 'SELECT c.id, c.sede_id, c.nombre, c.fecha, c.hora, c.duracion, c.turno_activo, s.zona_horaria
        FROM citas c JOIN sedes s ON s.id = c.sede_id
        WHERE c.fecha BETWEEN ? AND ? AND c.turno_activo IS NOT NULL AND c.id <> ? ORDER BY c.fecha, c.hora',
        [$inicio->modify('-2 days')->format('Y-m-d'), $fin->modify('+2 days')->format('Y-m-d'), $excepto ?? 0])->fetchAll();
    foreach ($citas as &$cita) {
        $cita['inicio'] = fecha_turno($cita['fecha'], $cita['hora'], $cita['zona_horaria'])?->getTimestamp();
    }
    return $citas;
}

function cita_encimada(array $ocupadas, DateTimeImmutable $inicio, int $duracion, ?int $excepto = null): ?array
{
    $inicioUtc = $inicio->getTimestamp();
    $finUtc = $inicioUtc + $duracion * 60;
    $turno = $inicio->format('Y-m-d H:i');
    foreach ($ocupadas as $cita) {
        if ($excepto === (int) $cita['id']) {
            continue;
        }
        if ($cita['turno_activo'] === $turno || ($cita['inicio'] !== null
            && $cita['inicio'] < $finUtc && $cita['inicio'] + $cita['duracion'] * 60 > $inicioUtc)) {
            return $cita;
        }
    }
    return null;
}

function revisar_traslape(PDO $db, string $fecha, string $hora, string $zona, int $duracion, ?int $excepto = null): void
{
    $inicio = fecha_turno($fecha, $hora, $zona) ?? throw new AgendaError('ocupado');
    $conflicto = cita_encimada(citas_ocupadas($db, $inicio, $inicio, $excepto), $inicio, $duracion);
    if ($conflicto !== null) {
        throw new AgendaError('ocupado', conflicto: $conflicto);
    }
}
