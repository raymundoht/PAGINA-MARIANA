<?php
declare(strict_types=1);

require_once __DIR__ . '/turnos.php';

function sedes(PDO $db, bool $soloActivas = false): array
{
    return consulta($db, 'SELECT * FROM sedes' . ($soloActivas ? ' WHERE activa = 1' : '') . ' ORDER BY id')->fetchAll();
}

function catalogo_ciudades(): array
{
    static $catalogo;
    return $catalogo ??= require __DIR__ . '/../contenido/ciudades.php';
}

function sin_acentos(string $texto): string
{
    $plano = strtr($texto, ['Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n',
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ã' => 'a', 'ö' => 'o']);
    return strtolower(trim(preg_replace('/\s+/u', ' ', $plano) ?? ''));
}

function zonas_de_pais(string $pais): array
{
    foreach (catalogo_ciudades()['paises'] as [$nombre, $zonas]) {
        if ($nombre === $pais) {
            return $zonas;
        }
    }
    return [];
}

// Ella solo escribe la ciudad: aquí se deduce la hora local. Si el país tiene varias, se le pregunta.
function completar_ciudad(array $datos): array
{
    $ciudad = texto($datos['ciudad'] ?? '');
    $pais = texto($datos['pais'] ?? '');
    if (texto($datos['nombre'] ?? '') === '') {
        $datos['nombre'] = $ciudad;
    }
    ['ciudades' => $ciudades, 'paises' => $paises] = catalogo_ciudades();
    $iguales = array_values(array_filter($ciudades, static fn (array $fila): bool => sin_acentos($fila[0]) === sin_acentos($ciudad)
        && ($pais === '' || $paises[$fila[1]][0] === $pais)));
    if (count($iguales) === 1) {
        $datos['pais'] = $paises[$iguales[0][1]][0];
        $datos['zona_horaria'] = $iguales[0][2];
        return $datos;
    }
    $zonas = zonas_de_pais($pais);
    $elegida = texto($datos['zona_horaria'] ?? '');
    $codigo = array_search($pais, array_column($paises, 0), true);
    $delPais = $codigo === false ? [] : DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, (string) array_keys($paises)[$codigo]);
    if (count($zonas) === 1) {
        $datos['zona_horaria'] = $zonas[0];
    } elseif ($zonas && !in_array($elegida, $delPais, true)) {
        $datos['zona_horaria'] = '';
    }
    return $datos;
}

function guardar_sede(PDO $db, array $datos, ?int $id = null): int
{
    $errores = [];
    $nombre = validar_texto($datos, 'nombre', 100, true, $errores);
    $ciudad = validar_texto($datos, 'ciudad', 100, true, $errores);
    $pais = validar_texto($datos, 'pais', 100, true, $errores);
    $direccion = validar_texto($datos, 'direccion', 255, false, $errores);
    $zona = texto($datos['zona_horaria'] ?? '');
    if (!in_array($zona, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        $errores['zona_horaria'] = 'invalido';
    }
    if ($errores) {
        throw new AgendaError('validacion', $errores);
    }
    $valores = [$nombre, $ciudad, $pais, $direccion, $zona, !empty($datos['activa']) ? 1 : 0];
    return cambio_agenda($db, function () use ($db, $id, $valores): int {
        if ($id === null) {
            consulta($db, 'INSERT INTO sedes (nombre, ciudad, pais, direccion, zona_horaria, activa) VALUES (?, ?, ?, ?, ?, ?)', $valores);
            return (int) $db->lastInsertId();
        }
        $zonaAnterior = consulta($db, 'SELECT zona_horaria FROM sedes WHERE id = ?', [$id])->fetchColumn();
        if ($zonaAnterior === false) {
            throw new AgendaError('no_encontrado');
        }
        consulta($db, 'UPDATE sedes SET nombre = ?, ciudad = ?, pais = ?, direccion = ?, zona_horaria = ?, activa = ? WHERE id = ?',
            [...$valores, $id]);
        if ($zonaAnterior !== $valores[4]) {
            revisar_zona_sede($db, $id);
        }
        return $id;
    });
}

function revisar_zona_sede(PDO $db, int $sede): void
{
    $rango = consulta($db, 'SELECT MIN(fecha) AS inicio, MAX(fecha) AS fin FROM citas
        WHERE sede_id = ? AND turno_activo IS NOT NULL', [$sede])->fetch();
    if ($rango['inicio'] === null) {
        return;
    }
    $ocupadas = citas_ocupadas($db, new DateTimeImmutable($rango['inicio']), new DateTimeImmutable($rango['fin']));
    foreach ($ocupadas as $cita) {
        if ((int) $cita['sede_id'] !== $sede) {
            continue;
        }
        $inicio = fecha_turno($cita['fecha'], $cita['hora'], $cita['zona_horaria']);
        if ($inicio === null || cita_encimada($ocupadas, $inicio, (int) $cita['duracion'], (int) $cita['id']) !== null) {
            throw new AgendaError('zona_citas');
        }
    }
}

function estancias(PDO $db, bool $soloActivas = false): array
{
    return consulta($db, 'SELECT e.*, s.nombre AS sede, s.ciudad, s.pais, s.zona_horaria, s.activa
        FROM estancias e JOIN sedes s ON s.id = e.sede_id'
        . ($soloActivas ? ' WHERE s.activa = 1' : '') . ' ORDER BY e.fecha_inicio, e.id')->fetchAll();
}

function dia_en_estancia(array $estancia, string $fecha): bool
{
    $dia = (new DateTimeImmutable($fecha, new DateTimeZone('UTC')))->format('N');
    return in_array($dia, explode(',', $estancia['dias_semana']), true);
}

function horario_en_estancia(array $estancia, string $fecha, string $hora): bool
{
    return dia_en_estancia($estancia, $fecha) && in_array($hora, explode(',', $estancia['horarios']), true);
}

function guardar_estancia(PDO $db, array $datos, ?int $id = null): int
{
    $sede = id_valido($datos['sede_id'] ?? null);
    $inicio = $datos['fecha_inicio'] ?? '';
    $fin = $datos['fecha_fin'] ?? '';
    $dias = $datos['dias_semana'] ?? [];
    $horas = $datos['horarios'] ?? [];
    $errores = [];
    if ($sede === null) {
        $errores['sede_id'] = 'invalido';
    }
    if (!fecha_valida($inicio)) {
        $errores['fecha_inicio'] = 'invalido';
    }
    if (!fecha_valida($fin) || (!isset($errores['fecha_inicio']) && $fin < $inicio)) {
        $errores['fecha_fin'] = 'invalido';
    }
    if (!is_array($dias) || !$dias || count($dias) > 7
        || array_filter($dias, static fn ($dia) => !in_array($dia, ['1', '2', '3', '4', '5', '6', '7'], true))) {
        $errores['dias_semana'] = 'invalido';
    }
    if (!is_array($horas) || !$horas || count($horas) > 42
        || array_filter($horas, static fn ($hora) => !hora_valida($hora))) {
        $errores['horarios'] = 'invalido';
    }
    if ($errores) {
        throw new AgendaError('validacion', $errores);
    }
    sort($dias);
    sort($horas);
    $nueva = [
        'sede_id' => $sede, 'fecha_inicio' => $inicio, 'fecha_fin' => $fin,
        'dias_semana' => implode(',', array_unique($dias)), 'horarios' => implode(',', array_unique($horas)),
    ];
    return cambio_agenda($db, function () use ($db, $id, $nueva): int {
        if (!consulta($db, 'SELECT id FROM sedes WHERE id = ?', [$nueva['sede_id']])->fetchColumn()) {
            throw new AgendaError('validacion', ['sede_id' => 'invalido']);
        }
        if ($id !== null) {
            $anterior = consulta($db, 'SELECT * FROM estancias WHERE id = ?', [$id])->fetch();
            if (!$anterior) {
                throw new AgendaError('no_encontrado');
            }
            $fuera = 0;
            $citas = consulta($db, 'SELECT sede_id, fecha, hora FROM citas WHERE estancia_id = ? AND turno_activo IS NOT NULL', [$id]);
            foreach ($citas as $cita) {
                // Una excepción manual que ya existía sigue siendo válida dentro de la misma estancia.
                if ((int) $cita['sede_id'] !== $nueva['sede_id'] || $cita['fecha'] < $nueva['fecha_inicio']
                    || $cita['fecha'] > $nueva['fecha_fin'] || !dia_en_estancia($nueva, $cita['fecha'])
                    || (horario_en_estancia($anterior, $cita['fecha'], $cita['hora'])
                        && !horario_en_estancia($nueva, $cita['fecha'], $cita['hora']))) {
                    $fuera++;
                }
            }
            if ($fuera > 0) {
                throw new AgendaError('citas_fuera', cantidad: $fuera);
            }
        }
        $traslape = consulta($db, 'SELECT id FROM estancias WHERE fecha_inicio <= ? AND fecha_fin >= ? AND id <> ? LIMIT 1',
            [$nueva['fecha_fin'], $nueva['fecha_inicio'], $id ?? 0])->fetchColumn();
        if ($traslape) {
            throw new AgendaError('traslape');
        }
        if ($id === null) {
            consulta($db, 'INSERT INTO estancias (sede_id, fecha_inicio, fecha_fin, dias_semana, horarios) VALUES (?, ?, ?, ?, ?)',
                array_values($nueva));
            return (int) $db->lastInsertId();
        }
        consulta($db, 'UPDATE estancias SET sede_id = ?, fecha_inicio = ?, fecha_fin = ?, dias_semana = ?, horarios = ? WHERE id = ?',
            [...array_values($nueva), $id]);
        return $id;
    });
}

function borrar_estancia(PDO $db, int $id): void
{
    cambio_agenda($db, function () use ($db, $id): void {
        $cantidad = (int) consulta($db, 'SELECT COUNT(*) FROM citas WHERE estancia_id = ? AND turno_activo IS NOT NULL', [$id])->fetchColumn();
        if ($cantidad > 0) {
            throw new AgendaError('citas_fuera', cantidad: $cantidad);
        }
        consulta($db, 'DELETE FROM estancias WHERE id = ?', [$id]);
    });
}

function fecha_local(string $zona, ?DateTimeImmutable $ahora = null): string
{
    return ($ahora ?? new DateTimeImmutable())->setTimezone(new DateTimeZone($zona))->format('Y-m-d');
}

function sede_de_hoy(PDO $db, ?DateTimeImmutable $ahora = null, bool $soloActivas = true): ?array
{
    $ahora ??= new DateTimeImmutable();
    foreach (estancias($db, $soloActivas) as $estancia) {
        $hoy = fecha_local($estancia['zona_horaria'], $ahora);
        if ($hoy >= $estancia['fecha_inicio'] && $hoy <= $estancia['fecha_fin']) {
            return ['sede_id' => (int) $estancia['sede_id'], 'ciudad' => $estancia['ciudad'],
                'pais' => $estancia['pais'], 'hasta' => $estancia['fecha_fin']];
        }
    }
    return null;
}

function sedes_publicas(PDO $db, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable();
    $porSede = [];
    foreach (estancias($db, true) as $estancia) {
        if ($estancia['fecha_fin'] >= fecha_local($estancia['zona_horaria'], $ahora)) {
            $porSede[$estancia['sede_id']][] = [
                'id' => (int) $estancia['id'], 'inicio' => $estancia['fecha_inicio'], 'fin' => $estancia['fecha_fin'],
            ];
        }
    }
    $publicas = [];
    foreach (sedes($db, true) as $sede) {
        $publicas[] = ['id' => (int) $sede['id'], 'nombre' => $sede['nombre'], 'ciudad' => $sede['ciudad'],
            'pais' => $sede['pais'], 'direccion' => $sede['direccion'], 'estancias' => $porSede[$sede['id']] ?? []];
    }
    return ['hoy' => sede_de_hoy($db, $ahora), 'sedes' => $publicas];
}

function bloquear_dia(PDO $db, string $fecha, string $motivo): void
{
    $errores = [];
    $motivo = validar_texto(['motivo' => $motivo], 'motivo', 255, false, $errores);
    if (!fecha_valida($fecha)) {
        $errores['fecha'] = 'invalido';
    }
    if ($errores) {
        throw new AgendaError('validacion', $errores);
    }
    cambio_agenda($db, fn () => consulta($db,
        'INSERT INTO bloqueos (fecha, motivo) VALUES (?, ?) ON DUPLICATE KEY UPDATE motivo = ?', [$fecha, $motivo, $motivo]));
}

function desbloquear_dia(PDO $db, string $fecha): void
{
    if (!fecha_valida($fecha)) {
        throw new AgendaError('validacion', ['fecha' => 'invalido']);
    }
    cambio_agenda($db, fn () => consulta($db, 'DELETE FROM bloqueos WHERE fecha = ?', [$fecha]));
}

// Cierra varios días. Un día que ya estaba cerrado conserva su motivo.
function bloquear_periodo(PDO $db, string $inicio, string $fin, string $motivo, string $hoy): int
{
    $errores = [];
    $motivo = validar_texto(['motivo' => $motivo], 'motivo', 255, false, $errores) ?: 'Vacaciones';
    if (!fecha_valida($inicio)) {
        $errores['fecha_inicio'] = 'invalido';
    }
    if (!fecha_valida($fin) || $fin < $inicio || $fin < $hoy) {
        $errores['fecha_fin'] = 'invalido';
    }
    if ($errores) {
        throw new AgendaError('validacion', $errores);
    }
    $primero = new DateTimeImmutable(max($inicio, $hoy), new DateTimeZone('UTC'));
    $dias = (int) $primero->diff(new DateTimeImmutable($fin, new DateTimeZone('UTC')))->days + 1;
    if ($dias > 366) {
        throw new AgendaError('validacion', ['fecha_fin' => 'invalido']);
    }
    cambio_agenda($db, function () use ($db, $primero, $dias, $motivo): void {
        for ($i = 0; $i < $dias; $i++) {
            consulta($db, 'INSERT INTO bloqueos (fecha, motivo) VALUES (?, ?) ON DUPLICATE KEY UPDATE fecha = fecha',
                [$primero->modify("+$i day")->format('Y-m-d'), $motivo]);
        }
    });
    return $dias;
}

function desbloquear_periodo(PDO $db, string $inicio, string $fin, string $motivo): void
{
    if (!fecha_valida($inicio) || !fecha_valida($fin) || $fin < $inicio) {
        throw new AgendaError('validacion', ['fecha' => 'invalido']);
    }
    cambio_agenda($db, fn () => consulta($db, 'DELETE FROM bloqueos WHERE fecha BETWEEN ? AND ? AND motivo = ?', [$inicio, $fin, $motivo]));
}

// Días cerrados desde hoy, juntando los seguidos con el mismo motivo, y las citas activas que caen dentro.
function periodos_bloqueados(PDO $db, string $hoy): array
{
    $periodos = [];
    foreach (consulta($db, 'SELECT fecha, motivo FROM bloqueos WHERE fecha >= ? ORDER BY fecha', [$hoy])->fetchAll() as $dia) {
        $ultimo = array_key_last($periodos);
        if ($ultimo !== null && $periodos[$ultimo]['motivo'] === $dia['motivo']
            && (new DateTimeImmutable($periodos[$ultimo]['fin'], new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d') === $dia['fecha']) {
            $periodos[$ultimo]['fin'] = $dia['fecha'];
        } else {
            $periodos[] = ['inicio' => $dia['fecha'], 'fin' => $dia['fecha'], 'motivo' => $dia['motivo'], 'citas' => []];
        }
    }
    foreach ($periodos as &$periodo) {
        $periodo['citas'] = consulta($db, "SELECT c.*, s.nombre AS sede FROM citas c JOIN sedes s ON s.id = c.sede_id
            WHERE c.fecha BETWEEN ? AND ? AND c.estado IN ('pendiente','confirmada') ORDER BY c.fecha, c.hora",
            [$periodo['inicio'], $periodo['fin']])->fetchAll();
    }
    return $periodos;
}
