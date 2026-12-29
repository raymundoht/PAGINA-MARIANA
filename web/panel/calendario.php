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
    post_panel($destino, function () use ($db, $fecha): string {
        $accion = $_POST['accion'] ?? '';
        if ($accion === 'bloquear') {
            bloquear_dia($db, $fecha, texto($_POST['motivo'] ?? ''));
            return 'Bloqueaste este día.';
        }
        if ($accion === 'desbloquear') {
            desbloquear_dia($db, $fecha);
            return 'Desbloqueaste este día.';
        }
        throw new AgendaError('validacion');
    });
}
[$inicio, $fin] = rango_mes($mes);
$rango = [$inicio->format('Y-m-d'), $fin->format('Y-m-d')];
$periodos = consulta($db, 'SELECT e.*, s.ciudad, s.nombre AS sede FROM estancias e JOIN sedes s ON s.id = e.sede_id
    WHERE e.fecha_fin >= ? AND e.fecha_inicio <= ? ORDER BY e.fecha_inicio', $rango)->fetchAll();
$citas = [];
foreach (consulta($db, 'SELECT c.*, s.nombre AS sede FROM citas c JOIN sedes s ON s.id = c.sede_id
    WHERE c.fecha BETWEEN ? AND ? ORDER BY c.hora, c.id', $rango) as $cita) {
    $citas[$cita['fecha']][] = $cita;
}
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
inicio_panel('Calendario', 'calendario');
?>
<header class="cabecera-pagina"><h1>Calendario</h1></header>
<div class="encabezado-mes">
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
                $etiqueta = fecha_es($clave, true) . ($estancia ? ', ' . $estancia['ciudad'] : '')
                    . ($bloqueado ? ', bloqueado' : '') . ", $turnos " . ($turnos === 1 ? 'cita' : 'citas');
                ?>
                <td class="<?= $estancia ? 'en-estancia' : '' ?><?= $bloqueado ? ' dia-bloqueado' : '' ?>">
                    <a href="<?= e(url_panel('calendario.php', ['mes' => $mes, 'dia' => $clave]) . '#dia') ?>"
                        aria-label="<?= e($etiqueta) ?>" <?= $fecha === $clave ? 'aria-current="date"' : '' ?>>
                        <span class="numero-dia"><?= e((int) substr($clave, 8, 2)) ?></span>
                        <?php if ($estancia): ?><span class="ciudad-dia"><?= e($estancia['ciudad']) ?></span><?php endif; ?>
                        <?php if ($turnos): ?><span><?= e($turnos) ?> <?= $turnos === 1 ? 'cita' : 'citas' ?></span><?php endif; ?>
                        <?php if ($bloqueado): ?><span class="bloqueado-texto">Bloqueo</span><?php endif; ?>
                    </a>
                </td>
            <?php endif; ?>
        <?php endforeach; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<section id="dia" class="detalle-dia" aria-label="Detalle del día">
<?php if ($fecha === ''): ?>
    <p class="vacio">Elige un día para ver sus citas o bloquearlo.</p>
<?php else:
    $estanciaDia = $calendario[$fecha];
    $bloqueado = isset($bloqueos[$fecha]);
    $nueva = url_panel('nueva.php', ['fecha' => $fecha, 'sede' => $estanciaDia['sede_id'] ?? '']);
    ?>
    <h2><?= e(ucfirst(fecha_es($fecha, true, true))) ?></h2>
    <p><?= $estanciaDia ? e($estanciaDia['sede'] . ', ' . $estanciaDia['ciudad']) : 'Sin estancia programada' ?></p>
    <?php if ($bloqueado): ?><p><strong>Día bloqueado.</strong> <?= e($bloqueos[$fecha]) ?></p><?php endif; ?>
    <?php foreach ($citas[$fecha] ?? [] as $cita) { renglon_cita($cita); } ?>
    <?php if (empty($citas[$fecha])): ?><p class="vacio">No hay citas para este día. <?= $estanciaDia && !$bloqueado ? 'Puedes crear una cita manual.' : 'Revisa las fechas en Lugares.' ?></p><?php endif; ?>
    <?php if ($estanciaDia && !$bloqueado): ?><p><a class="boton" href="<?= e($nueva) ?>">Crear cita para este día</a></p><?php endif; ?>
    <form method="post" action="<?= e($destino) ?>" class="formulario">
        <?php csrf_campo(); ?>
        <?php if ($bloqueado): ?><button name="accion" value="desbloquear">Desbloquear día</button>
        <?php else: ?>
            <label>Motivo del bloqueo (opcional)<input name="motivo" maxlength="255"></label>
            <?php if (!empty($citas[$fecha])): ?><p class="grafito">Las citas guardadas seguirán en la agenda.</p><?php endif; ?>
            <button name="accion" value="bloquear">Bloquear día</button>
        <?php endif; ?>
    </form>
<?php endif; ?>
</section>
<?php fin_panel();
