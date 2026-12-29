<?php
declare(strict_types=1);

require __DIR__ . '/../app/panel.php';

usuario_panel();
$metodo = metodo_panel();
$db = db_panel();
$id = id_valido($_GET['cita'] ?? null);
$cita = $id !== null ? obtener_cita($db, $id) : null;
if ($cita === null) {
    responder_error(404);
}
$volver = url_panel('index.php', ['cita' => $id]);
$sede = id_valido($_GET['sede'] ?? null) ?? (int) $cita['sede_id'];
$fecha = texto($_GET['fecha'] ?? '');
$destino = url_panel('reagendar.php', ['cita' => $id, 'sede' => $sede, 'fecha' => $fecha]);

if ($metodo === 'POST') {
    csrf_panel($destino);
    try {
        reagendar_cita($db, $id, $sede, $fecha, texto($_POST['hora'] ?? ''));
        flash('Reagendaste la cita.');
        redirigir($volver);
    } catch (AgendaError $error) {
        flash(mensaje_agenda($error), true);
    } catch (Throwable $error) {
        error_log('No se pudo reagendar la cita: ' . $error::class);
        flash('No se pudo reagendar la cita. Vuelve a intentarlo.', true);
    }
    redirigir($destino);
}

$sedes = sedes($db, true);
$horas = fecha_valida($fecha) ? (disponibilidad($db, $sede, substr($fecha, 0, 7), excepto: $id)[$fecha] ?? []) : [];
inicio_panel('Reagendar', 'citas');
?>
<header class="cabecera-pagina">
    <a class="boton" href="<?= e($volver) ?>">Volver a la cita</a>
    <h1>Reagendar</h1>
    <p><?= e($cita['nombre']) ?>, <?= e(fecha_es($cita['fecha'], true, true)) ?> a las <?= e($cita['hora']) ?> en <?= e($cita['sede']) ?></p>
</header>
<?php if ($sedes): ?>
<form method="get" class="formulario formulario-pagina">
    <input type="hidden" name="cita" value="<?= e($id) ?>">
    <div class="pareja">
        <label>Sede<select name="sede" required><?php opciones_sede($sedes, $sede, 'Elige una sede'); ?></select></label>
        <label>Fecha<input name="fecha" type="date" value="<?= e($fecha) ?>" required></label>
    </div>
    <button>Ver horas libres</button>
</form>
<?php if ($horas): ?>
<form method="post" class="formulario formulario-pagina" action="<?= e($destino) ?>">
    <?php csrf_campo(); ?>
    <label>Hora para el <?= e(fecha_es($fecha)) ?><select name="hora" required>
        <?php foreach ($horas as $hora): ?><option value="<?= e($hora) ?>"><?= e($hora) ?></option><?php endforeach; ?>
    </select></label>
    <button class="principal">Guardar nuevo turno</button>
</form>
<?php elseif ($fecha !== ''): ?>
<p class="vacio">No hay horas libres para ese día. Cambia la fecha o la sede y vuelve a buscar.</p>
<?php endif; else: ?>
<p class="vacio">Activa una sede en Lugares para reagendar esta cita.</p>
<a class="boton" href="lugares.php">Abrir Lugares</a>
<?php endif; fin_panel();
