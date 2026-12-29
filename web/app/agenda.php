<?php
declare(strict_types=1);

require_once __DIR__ . '/lugares.php';

function validar_cita(array $datos, bool $manual = false): array
{
    $errores = [];
    $limpios = ['sede_id' => id_valido($datos['sede_id'] ?? null)];
    if ($limpios['sede_id'] === null) {
        $errores['sede_id'] = 'invalido';
    }
    foreach (['fecha' => 'fecha_valida', 'hora' => 'hora_valida'] as $campo => $valida) {
        $limpios[$campo] = $datos[$campo] ?? '';
        if (!$valida($limpios[$campo])) {
            $errores[$campo] = 'invalido';
        }
    }
    $limpios['nombre'] = validar_texto($datos, 'nombre', 120, true, $errores);
    $telefono = texto($datos['telefono'] ?? '');
    $normalizado = preg_replace('/[ .()\-]/u', '', $telefono);
    if ($telefono === '') {
        $errores['telefono'] = isset($datos['telefono']) && !is_string($datos['telefono']) ? 'invalido' : 'requerido';
    } elseif ($normalizado === null || !preg_match('/\A\+?[0-9]{7,15}\z/', $normalizado)) {
        $errores['telefono'] = 'invalido';
    }
    $limpios['telefono'] = $normalizado;
    $instagram = ltrim(texto($datos['instagram'] ?? ''), '@');
    if (isset($datos['instagram']) && (!is_string($datos['instagram']) || !preg_match('/\A[A-Za-z0-9._]{0,30}\z/', $instagram))) {
        $errores['instagram'] = strlen($instagram) > 30 ? 'muy_largo' : 'invalido';
    }
    $limpios['instagram'] = $instagram;
    $limpios['idea'] = validar_texto($datos, 'idea', 5000, true, $errores);
    $limpios['zona_cuerpo'] = validar_texto($datos, 'zona_cuerpo', 120, false, $errores);
    $limpios['tamano'] = $datos['tamano'] ?? '';
    if (!in_array($limpios['tamano'], ['', 'chico', 'mediano', 'grande'], true)) {
        $errores['tamano'] = 'invalido';
    }
    $limpios['idioma'] = $datos['idioma'] ?? 'es';
    if (!in_array($limpios['idioma'], ['es', 'en', 'fr'], true)) {
        $errores['idioma'] = 'invalido';
    }
    if (!$manual && !in_array($datos['mayor_edad'] ?? null, ['1', 1], true)) {
        $errores['mayor_edad'] = 'requerido';
    }
    if (!$manual && ($datos['sitio'] ?? '') !== '') {
        $errores['sitio'] = 'invalido';
    }
    return [$limpios, $errores];
}

function fecha_turno(string $fecha, string $hora, string $zona): ?DateTimeImmutable
{
    $turno = new DateTimeImmutable("$fecha $hora", new DateTimeZone($zona));
    return $turno->format('Y-m-d H:i') === "$fecha $hora" ? $turno : null;
}

function cumple_anticipacion(string $fecha, string $hora, string $zona, DateTimeImmutable $ahora): bool
{
    $turno = fecha_turno($fecha, $hora, $zona);
    return $turno !== null && $turno >= $ahora->add(new DateInterval('PT24H'));
}

function rango_mes(string $mes): array
{
    if (!mes_valido($mes)) {
        throw new AgendaError('parametros');
    }
    $inicio = new DateTimeImmutable($mes . '-01', new DateTimeZone('UTC'));
    return [$inicio, $inicio->modify('last day of this month')];
}

function disponibilidad(PDO $db, int $sede, string $mes, ?DateTimeImmutable $ahora = null, ?int $excepto = null): array
{
    [$inicio, $fin] = rango_mes($mes);
    $ahora ??= new DateTimeImmutable();
    $rango = [$inicio->format('Y-m-d'), $fin->format('Y-m-d')];
    $periodos = consulta($db, 'SELECT e.*, s.zona_horaria FROM estancias e JOIN sedes s ON s.id = e.sede_id
        WHERE e.sede_id = ? AND s.activa = 1 AND e.fecha_fin >= ? AND e.fecha_inicio <= ? ORDER BY e.fecha_inicio',
        [$sede, ...$rango])->fetchAll();
    if (!$periodos) {
        return [];
    }
    $bloqueados = consulta($db, 'SELECT fecha FROM bloqueos WHERE fecha BETWEEN ? AND ?', $rango)->fetchAll(PDO::FETCH_COLUMN);
    $ocupados = consulta($db, 'SELECT turno_activo FROM citas WHERE fecha BETWEEN ? AND ? AND turno_activo IS NOT NULL AND id <> ?',
        [...$rango, $excepto ?? 0])->fetchAll(PDO::FETCH_COLUMN);
    $disponibles = [];
    foreach ($periodos as $periodo) {
        $dias = explode(',', $periodo['dias_semana']);
        $horas = explode(',', $periodo['horarios']);
        for ($dia = $inicio; $dia <= $fin; $dia = $dia->modify('+1 day')) {
            $fecha = $dia->format('Y-m-d');
            if ($fecha < $periodo['fecha_inicio'] || $fecha > $periodo['fecha_fin']
                || !in_array($dia->format('N'), $dias, true) || in_array($fecha, $bloqueados, true)) {
                continue;
            }
            foreach ($horas as $hora) {
                if (!in_array("$fecha $hora", $ocupados, true)
                    && cumple_anticipacion($fecha, $hora, $periodo['zona_horaria'], $ahora)) {
                    $disponibles[$fecha][] = $hora;
                }
            }
        }
    }
    return $disponibles;
}

function estancia_para_turno(PDO $db, int $sede, string $fecha, string $hora, bool $manual, DateTimeImmutable $ahora): array
{
    $periodo = consulta($db, 'SELECT e.*, s.ciudad, s.zona_horaria FROM estancias e JOIN sedes s ON s.id = e.sede_id
        WHERE e.sede_id = ? AND s.activa = 1 AND ? BETWEEN e.fecha_inicio AND e.fecha_fin LIMIT 1', [$sede, $fecha])->fetch();
    if (!$periodo || !dia_en_estancia($periodo, $fecha)
        || consulta($db, 'SELECT id FROM bloqueos WHERE fecha = ?', [$fecha])->fetchColumn()) {
        throw new AgendaError('ocupado');
    }
    if ($manual) {
        if (fecha_turno($fecha, $hora, $periodo['zona_horaria']) === null) {
            throw new AgendaError('ocupado');
        }
    } elseif (!in_array($hora, explode(',', $periodo['horarios']), true)
        || !cumple_anticipacion($fecha, $hora, $periodo['zona_horaria'], $ahora)) {
        throw new AgendaError('ocupado');
    }
    return $periodo;
}

function generar_folio(): string
{
    $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $folio = '';
    for ($i = 0; $i < 8; $i++) {
        $folio .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
    }
    return $folio;
}

function crear_cita(PDO $db, array $entrada, array $fotos = [], bool $manual = false, ?DateTimeImmutable $ahora = null): array
{
    [$datos, $errores] = validar_cita($entrada, $manual);
    if ($errores) {
        throw new AgendaError('validacion', $errores);
    }
    return cambio_agenda($db, function () use ($db, $datos, $fotos, $manual, $ahora): array {
        ['sede_id' => $sede, 'fecha' => $fecha, 'hora' => $hora] = $datos;
        $periodo = estancia_para_turno($db, $sede, $fecha, $hora, $manual, $ahora ?? new DateTimeImmutable());
        for ($intento = 0; $intento < 5; $intento++) {
            $folio = generar_folio();
            try {
                consulta($db, 'INSERT INTO citas (folio, sede_id, estancia_id, fecha, hora, estado, turno_activo,
                    nombre, telefono, instagram, idea, zona_cuerpo, tamano, idioma, notas)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$folio, $sede, $periodo['id'], $fecha, $hora, $manual ? 'confirmada' : 'pendiente', "$fecha $hora",
                        $datos['nombre'], $datos['telefono'], $datos['instagram'], $datos['idea'], $datos['zona_cuerpo'],
                        $datos['tamano'], $datos['idioma'], '']);
                $id = (int) $db->lastInsertId();
                foreach ($fotos as $archivo) {
                    consulta($db, 'INSERT INTO cita_fotos (cita_id, archivo) VALUES (?, ?)', [$id, $archivo]);
                }
                return ['id' => $id, 'folio' => $folio, 'ciudad' => $periodo['ciudad'], 'fecha' => $fecha, 'hora' => $hora];
            } catch (PDOException $error) {
                if (es_duplicado($error, 'uq_citas_turno_activo')) {
                    throw new AgendaError('ocupado');
                }
                if (!es_duplicado($error, 'uq_citas_folio')) {
                    throw $error;
                }
            }
        }
        throw new RuntimeException('No se pudo generar un folio único.');
    });
}

function obtener_cita(PDO $db, int $id): ?array
{
    return consulta($db, 'SELECT c.*, s.nombre AS sede, s.ciudad, s.zona_horaria
        FROM citas c JOIN sedes s ON s.id = c.sede_id WHERE c.id = ?', [$id])->fetch() ?: null;
}

function cambiar_estado(PDO $db, int $id, string $estado): void
{
    if (!in_array($estado, ['confirmada', 'realizada', 'cancelada'], true)) {
        throw new AgendaError('validacion', ['estado' => 'invalido']);
    }
    cambio_agenda($db, function () use ($db, $id, $estado): void {
        $cita = obtener_cita($db, $id) ?? throw new AgendaError('no_encontrado');
        $turno = $estado === 'cancelada' ? null : $cita['fecha'] . ' ' . $cita['hora'];
        $estancia = $cita['estancia_id'];
        if ($cita['estado'] === 'cancelada' && $turno !== null) {
            $periodo = estancia_para_turno($db, (int) $cita['sede_id'], $cita['fecha'], $cita['hora'], true, new DateTimeImmutable());
            $estancia = $periodo['id'];
        }
        try {
            consulta($db, 'UPDATE citas SET estado = ?, turno_activo = ?, estancia_id = ? WHERE id = ?',
                [$estado, $turno, $estancia, $id]);
        } catch (PDOException $error) {
            if (es_duplicado($error, 'uq_citas_turno_activo')) {
                throw new AgendaError('ocupado');
            }
            throw $error;
        }
    });
}

function reagendar_cita(PDO $db, int $id, int $sede, string $fecha, string $hora, ?DateTimeImmutable $ahora = null): void
{
    if (!fecha_valida($fecha) || !hora_valida($hora)) {
        throw new AgendaError('validacion', ['fecha' => 'invalido', 'hora' => 'invalido']);
    }
    cambio_agenda($db, function () use ($db, $id, $sede, $fecha, $hora, $ahora): void {
        $cita = obtener_cita($db, $id) ?? throw new AgendaError('no_encontrado');
        $periodo = estancia_para_turno($db, $sede, $fecha, $hora, false, $ahora ?? new DateTimeImmutable());
        $estado = $cita['estado'] === 'cancelada' ? 'confirmada' : $cita['estado'];
        try {
            consulta($db, 'UPDATE citas SET sede_id = ?, estancia_id = ?, fecha = ?, hora = ?, turno_activo = ?, estado = ? WHERE id = ?',
                [$sede, $periodo['id'], $fecha, $hora, "$fecha $hora", $estado, $id]);
        } catch (PDOException $error) {
            if (es_duplicado($error, 'uq_citas_turno_activo')) {
                throw new AgendaError('ocupado');
            }
            throw $error;
        }
    });
}

function guardar_notas(PDO $db, int $id, mixed $notas): void
{
    $errores = [];
    $limpias = validar_texto(['notas' => $notas], 'notas', 10000, false, $errores);
    if ($errores) {
        throw new AgendaError('validacion', $errores);
    }
    consulta($db, 'UPDATE citas SET notas = ? WHERE id = ?', [$limpias, $id]);
}

function listar_citas(PDO $db, ?int $sede, string $busqueda, string $vista, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable();
    $sql = 'SELECT c.*, s.nombre AS sede, s.ciudad, s.zona_horaria FROM citas c JOIN sedes s ON s.id = c.sede_id WHERE ';
    $sql .= $vista === 'canceladas' ? "c.estado = 'cancelada'" : "c.estado <> 'cancelada'";
    $params = [];
    if ($sede !== null) {
        $sql .= ' AND c.sede_id = ?';
        $params[] = $sede;
    }
    if ($busqueda !== '') {
        $patron = '%' . strtr($busqueda, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $digitos = preg_replace('/[^0-9]/', '', $busqueda);
        $telefono = preg_match('/\A[+0-9 ().-]+\z/', $busqueda) && $digitos !== '' ? "%$digitos%" : $patron;
        $sql .= " AND (c.nombre LIKE ? ESCAPE '!' OR c.telefono LIKE ? ESCAPE '!' OR c.folio LIKE ? ESCAPE '!')";
        array_push($params, $patron, $telefono, $patron);
    }
    $sql .= $vista === 'proximas' ? ' ORDER BY c.fecha, c.hora, c.id' : ' ORDER BY c.fecha DESC, c.hora DESC, c.id DESC';
    $resultado = ['pendientes' => [], 'grupos' => []];
    foreach (consulta($db, $sql, $params) as $cita) {
        if ($vista === 'proximas' && $cita['estado'] === 'pendiente') {
            $resultado['pendientes'][] = $cita;
            continue;
        }
        $turno = fecha_turno($cita['fecha'], $cita['hora'], $cita['zona_horaria']);
        $paso = $cita['estado'] === 'realizada' || ($turno !== null && $turno < $ahora);
        if ($vista === 'canceladas' || $paso === ($vista === 'pasadas')) {
            $resultado['grupos'][$cita['fecha']][] = $cita;
        }
    }
    return $resultado;
}
