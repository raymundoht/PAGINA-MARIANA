<?php
declare(strict_types=1);

require __DIR__ . '/../app/panel.php';

usuario_panel();
$metodo = metodo_panel();
$db = db_panel();
$ahora = new DateTimeImmutable();
$hoySede = sede_de_hoy($db, $ahora, false);
$zona = $hoySede ? consulta($db, 'SELECT zona_horaria FROM sedes WHERE id = ?', [$hoySede['sede_id']])->fetchColumn() : false;
$hoy = fecha_local($zona ?: 'America/Chihuahua', $ahora);
$mes = $_GET['mes'] ?? substr($hoy, 0, 7);
if (!mes_valido($mes)) {
    $mes = substr($hoy, 0, 7);
}
$fecha = $_GET['dia'] ?? '';
if (!fecha_valida($fecha) || !str_starts_with($fecha, $mes . '-')) {
    $fecha = '';
}
$destino = url_panel('calendario.php', ['mes' => $mes, 'dia' => $fecha]) . '#dia';
if ($metodo === 'POST') {
    $inicioCierre = texto($_POST['inicio'] ?? '');
    if (fecha_valida($inicioCierre)) {
        $destino = url_panel('calendario.php', ['mes' => substr($inicioCierre, 0, 7)]) . '#cerrados';
    }
    post_panel($destino, function () use ($db, $fecha, $hoy, $inicioCierre): string {
        $accion = $_POST['accion'] ?? '';
        $finCierre = texto($_POST['fin'] ?? '');
        if ($accion === 'cerrar_periodo') {
            $dias = bloquear_periodo($db, $inicioCierre, $finCierre, texto($_POST['motivo'] ?? ''), $hoy);
            return $dias === 1 ? 'Listo, cerraste 1 día.' : "Listo, cerraste $dias días. Nadie podrá pedir cita en esas fechas.";
        }
        if ($accion === 'abrir_periodo') {
            desbloquear_periodo($db, $inicioCierre, $finCierre, texto($_POST['motivo'] ?? ''));
            return 'Listo, esas fechas vuelven a estar abiertas.';
        }
        if ($accion === 'bloquear') {
            bloquear_dia($db, $fecha, texto($_POST['motivo'] ?? ''));
            return 'Listo, cerraste este día.';
        }
        if ($accion === 'desbloquear') {
            desbloquear_dia($db, $fecha);
            return 'Listo, este día vuelve a estar abierto.';
        }
        throw new AgendaError('validacion');
    });
}
[$inicio, $fin] = rango_mes($mes);
$rango = [$inicio->format('Y-m-d'), $fin->format('Y-m-d')];
$viajes = estancias($db);
$periodos = array_filter($viajes, static fn (array $viaje): bool => $viaje['fecha_fin'] >= $rango[0] && $viaje['fecha_inicio'] <= $rango[1]);
$conteoCitas = [];
foreach (consulta($db, "SELECT estancia_id, estado, COUNT(*) AS total FROM citas
    WHERE estado IN ('pendiente','confirmada') AND estancia_id IS NOT NULL GROUP BY estancia_id, estado") as $fila) {
    $conteoCitas[$fila['estancia_id']][$fila['estado']] = (int) $fila['total'];
}
$conteoEspera = consulta($db, 'SELECT sede_id, COUNT(*) AS total FROM espera WHERE avisado_en IS NULL GROUP BY sede_id')
    ->fetchAll(PDO::FETCH_KEY_PAIR);
$paleta = ['#DCE6F8', '#D7ECE1', '#F3E0C5', '#F2DCE4', '#D3E6E9', '#E8EAC9', '#E9DEF0', '#F2DACD'];
$colores = [];
foreach (sedes($db) as $indice => $sede) {
    $colores[$sede['id']] = $paleta[$indice] ?? sprintf('hsl(%d 55%% 86%%)', ($indice * 137) % 360);
}
$citas = [];
foreach (consulta($db, 'SELECT c.*, s.nombre AS sede FROM citas c JOIN sedes s ON s.id = c.sede_id
    WHERE c.fecha BETWEEN ? AND ? ORDER BY c.hora, c.id', $rango) as $cita) {
    $citas[$cita['fecha']][] = $cita;
}
$cerrados = periodos_bloqueados($db, $hoy);
$bloqueos = [];
foreach (consulta($db, 'SELECT fecha, motivo FROM bloqueos WHERE fecha BETWEEN ? AND ?', $rango) as $bloqueo) {
    $bloqueos[$bloqueo['fecha']] = $bloqueo['motivo'];
}
$calendario = [];
for ($dia = $inicio; $dia <= $fin; $dia = $dia->modify('+1 day')) {
    $clave = $dia->format('Y-m-d');
    $estancia = null;
    foreach ($periodos as $periodo) {
        if ($clave >= $periodo['fecha_inicio'] && $clave <= $periodo['fecha_fin']) {
            $estancia = $periodo;
            break;
        }
    }
    $calendario[$clave] = $estancia;
}
$anterior = $inicio->modify('-1 month')->format('Y-m');
$siguiente = $inicio->modify('+1 month')->format('Y-m');
$nombreMes = ucfirst(meses_es()[(int) $inicio->format('n')]) . ' de ' . $inicio->format('Y');
inicio_panel('Calendario', 'calendario', db: $db);
?>
<header class="cabecera-pagina cabecera-calendario">
    <h1>Calendario</h1>
    <?php $verVacaciones = ($_GET['vacaciones'] ?? '') === '1'; ?>
    <?php if (!$verVacaciones): ?><a class="principal" href="calendario.php?vacaciones=1#vacaciones" data-dialogo>Poner vacaciones</a><?php endif; ?>
</header>
<?= $verVacaciones ? '<section id="vacaciones" class="confirmacion" aria-labelledby="titulo-vacaciones">' : '<dialog id="vacaciones" aria-labelledby="titulo-vacaciones">' ?>
    <h2 id="titulo-vacaciones">¿Cuándo descansas?</h2>
    <p>Nadie podrá pedir cita en esos días, en ninguna ciudad.</p>
    <form method="post" action="calendario.php" class="formulario" data-periodo>
        <?php csrf_campo(); ?>
        <div class="pareja">
            <label>Primer día<input name="inicio" type="date" min="<?= e($hoy) ?>" required></label>
            <label>Último día<input name="fin" type="date" min="<?= e($hoy) ?>" required></label>
        </div>
        <label>Motivo (solo lo ves tú)<input name="motivo" maxlength="255" placeholder="Vacaciones"></label>
        <p class="grafito">Si ya tienes citas en esos días no se borran: te las mostramos para que las muevas.</p>
        <div class="acciones">
            <button class="principal" name="accion" value="cerrar_periodo">Cerrar esos días</button>
            <?php if ($verVacaciones): ?><a class="boton" href="calendario.php">Volver</a><?php else: ?><button formmethod="dialog" formnovalidate>Cancelar</button><?php endif; ?>
        </div>
    </form>
<?= $verVacaciones ? '</section>' : '</dialog>' ?>
<section class="viajes" aria-label="Línea de viajes">
    <h2>Viajes</h2>
    <?php if (!$viajes): ?><p class="vacio">Sin estancias programadas.</p><?php else:
        $finAnterior = null; ?>
    <ol class="linea-viajes">
        <?php foreach ($viajes as $viaje):
            $inicioViaje = new DateTimeImmutable($viaje['fecha_inicio'], new DateTimeZone('UTC'));
            $finHueco = $inicioViaje->modify('-1 day')->format('Y-m-d');
            $inicioHueco = $finAnterior?->modify('+1 day')->format('Y-m-d');
            if ($inicioHueco !== null && $inicioHueco <= $finHueco): ?>
                <li class="viaje viaje-hueco"><p>Sin lugar, <?= e(lcfirst(periodo_es($inicioHueco, $finHueco, false))) ?></p></li>
            <?php endif;
            $finAnterior = new DateTimeImmutable($viaje['fecha_fin'], new DateTimeZone('UTC'));
            $conteo = $conteoCitas[$viaje['id']] ?? [];
            $mesViaje = substr($viaje['fecha_inicio'], 0, 7);
            ?>
            <li class="viaje" style="--sede-fondo:<?= e($colores[$viaje['sede_id']]) ?>">
                <strong><a href="<?= e(url_panel('calendario.php', ['mes' => $mesViaje, 'dia' => $viaje['fecha_inicio']]) . '#mes') ?>"><?= e($viaje['ciudad']) ?></a></strong>
                <p><?= e(periodo_es($viaje['fecha_inicio'], $viaje['fecha_fin'])) ?></p>
                <p><?= e($conteo['confirmada'] ?? 0) ?> confirmadas, <?= e($conteo['pendiente'] ?? 0) ?> por responder, <?= e($conteoEspera[$viaje['sede_id']] ?? 0) ?> en espera</p>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php endif; ?>
</section>
<?php if ($cerrados): ?>
<section class="cerrados" id="cerrados" aria-labelledby="titulo-cerrados">
    <h2 id="titulo-cerrados">Días que descansas</h2>
    <?php foreach ($cerrados as $cierre): $porMover = count($cierre['citas']); ?>
    <div class="renglon-lugar">
        <div>
            <strong><?= e($cierre['motivo'] ?: 'Día cerrado') ?></strong>
            <p><?= e(periodo_es($cierre['inicio'], $cierre['fin'])) ?></p>
        </div>
        <form method="post" action="calendario.php">
            <?php csrf_campo(); ?>
            <input type="hidden" name="inicio" value="<?= e($cierre['inicio']) ?>">
            <input type="hidden" name="fin" value="<?= e($cierre['fin']) ?>">
            <input type="hidden" name="motivo" value="<?= e($cierre['motivo']) ?>">
            <button name="accion" value="abrir_periodo" aria-label="<?= e('Volver a abrir: ' . lcfirst(periodo_es($cierre['inicio'], $cierre['fin']))) ?>">Volver a abrir</button>
        </form>
    </div>
    <?php if ($porMover): ?>
    <div class="citas-por-mover">
        <p><strong><?= $porMover === 1 ? 'Tienes 1 cita en estos días.' : 'Tienes ' . $porMover . ' citas en estos días.' ?></strong> Ábrela para cambiarla de fecha o cancelarla.</p>
        <?php foreach ($cierre['citas'] as $cita): ?>
        <a class="boton" href="<?= e(url_panel('index.php', ['cita' => $cita['id']])) ?>"><?= e($cita['nombre'] . ', ' . fecha_es($cita['fecha']) . ' a las ' . $cita['hora']) ?></a>
        <?php endforeach; ?>
    </div>
    <?php endif; endforeach; ?>
</section>
<?php endif; ?>
<div class="encabezado-mes" id="mes">
    <h2 class="turno-grande"><?= e($nombreMes) ?></h2>
    <nav class="acciones" aria-label="Cambiar de mes">
        <?php if (mes_valido($anterior)): ?><a class="boton" href="<?= e(url_panel('calendario.php', ['mes' => $anterior])) ?>">Mes anterior</a><?php endif; ?>
        <a class="boton" href="<?= e(url_panel('calendario.php', ['mes' => substr($hoy, 0, 7), 'dia' => $hoy])) ?>">Hoy</a>
        <?php if (mes_valido($siguiente)): ?><a class="boton" href="<?= e(url_panel('calendario.php', ['mes' => $siguiente])) ?>">Mes siguiente</a><?php endif; ?>
    </nav>
</div>
<table class="calendario" aria-label="<?= e($nombreMes) ?>">
    <thead><tr><?php foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $rotulo): ?><th scope="col"><?= e($rotulo) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php
    $celdas = [...array_fill(0, (int) $inicio->format('N') - 1, ''), ...array_keys($calendario)];
    foreach (array_chunk($celdas, 7) as $semana): ?>
        <tr>
        <?php foreach (array_pad($semana, 7, '') as $clave): ?>
            <?php if ($clave === ''): ?><td></td><?php else:
                $estancia = $calendario[$clave];
                $bloqueado = isset($bloqueos[$clave]);
                $turnos = count(array_filter($citas[$clave] ?? [], static fn (array $cita) => $cita['estado'] !== 'cancelada'));
                $etiqueta = fecha_es($clave, true) . ($estancia ? ', ' . $estancia['sede'] : '')
                    . ($bloqueado ? ', cerrado' : '') . ", $turnos " . ($turnos === 1 ? 'cita' : 'citas');
                ?>
                <td class="<?= $estancia ? 'en-estancia' : '' ?><?= $bloqueado ? ' dia-bloqueado' : '' ?>"
                    <?php if ($estancia): ?>style="--sede-fondo:<?= e($colores[$estancia['sede_id']]) ?>"<?php endif; ?>>
                    <a href="<?= e(url_panel('calendario.php', ['mes' => $mes, 'dia' => $clave]) . '#dia') ?>"
                        aria-label="<?= e($etiqueta) ?>" <?= $fecha === $clave ? 'aria-current="date"' : '' ?>>
                        <span class="numero-dia"><?= e((int) substr($clave, 8, 2)) ?></span>
                        <?php if ($estancia): ?><span class="ciudad-dia"><?= e($estancia['sede']) ?></span><?php endif; ?>
                        <?php if ($turnos): ?><span class="dia-citas"><?= e($turnos) ?> <?= $turnos === 1 ? 'cita' : 'citas' ?></span><?php endif; ?>
                        <?php if ($bloqueado): ?><span class="bloqueado-texto">Cerrado</span><?php endif; ?>
                    </a>
                </td>
            <?php endif; ?>
        <?php endforeach; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<ul class="leyenda-calendario" aria-label="Leyenda">
    <?php $sedesMes = array_column($periodos, 'sede', 'sede_id');
    foreach ($sedesMes as $sedeId => $nombre): ?>
        <li><span class="muestra-calendario" style="--sede-fondo:<?= e($colores[$sedeId]) ?>"></span><?= e($nombre) ?></li>
    <?php endforeach; ?>
    <li><span class="muestra-calendario"></span>Sin lugar</li>
    <li><span class="muestra-calendario dia-bloqueado"></span>Día cerrado</li>
</ul>
<section id="dia" class="detalle-dia" aria-label="Detalle del día">
<?php if ($fecha === ''): ?>
    <p class="vacio">Elige un día para ver sus citas o cerrarlo.</p>
<?php else:
    $estanciaDia = $calendario[$fecha];
    $bloqueado = isset($bloqueos[$fecha]);
    $nueva = url_panel('nueva.php', ['fecha' => $fecha, 'sede' => $estanciaDia['sede_id'] ?? '']);
    ?>
    <h2><?= e(ucfirst(fecha_es($fecha, true, true))) ?></h2>
    <p><?= $estanciaDia ? e($estanciaDia['sede'] . ', ' . $estanciaDia['ciudad']) : 'Sin estancia programada' ?></p>
    <?php if ($bloqueado): ?><p><strong>Día cerrado.</strong> <?= e($bloqueos[$fecha]) ?></p><?php endif; ?>
    <?php foreach ($citas[$fecha] ?? [] as $cita) { renglon_cita($cita); } ?>
    <?php if (empty($citas[$fecha])): ?><p class="vacio">No hay citas para este día. <?= $estanciaDia && !$bloqueado ? 'Puedes crear una cita manual.' : 'Revisa las fechas en Lugares.' ?></p><?php endif; ?>
    <?php if ($estanciaDia && !$bloqueado): ?><p><a class="boton" href="<?= e($nueva) ?>">Crear cita para este día</a></p><?php endif; ?>
    <form method="post" action="<?= e($destino) ?>" class="formulario">
        <?php csrf_campo(); ?>
        <?php if ($bloqueado): ?><button name="accion" value="desbloquear">Volver a abrir este día</button>
        <?php else: ?>
            <label>Motivo (opcional, solo lo ves tú)<input name="motivo" maxlength="255"></label>
            <?php if (!empty($citas[$fecha])): ?><p class="grafito">Las citas guardadas seguirán en la agenda.</p><?php endif; ?>
            <button name="accion" value="bloquear">Cerrar este día</button>
        <?php endif; ?>
    </form>
<?php endif; ?>
</section>
<?php fin_panel();
