<?php
declare(strict_types=1);

require __DIR__ . '/../app/mensajes.php';

usuario_panel();
$metodo = metodo_panel();
$db = db_panel();
$id = id_valido($_GET['cita'] ?? null);
$cita = $id !== null ? obtener_cita($db, $id) : null;
if ($cita === null || $cita['estado'] === 'realizada') {
    responder_error(404);
}
$volver = url_panel('index.php', ['cita' => $id]);
$sede = id_valido($_GET['sede'] ?? null) ?? (int) $cita['sede_id'];
$fecha = texto($_GET['fecha'] ?? '');
$proponer = ($_GET['proponer'] ?? '') === '1';
$params = ['cita' => $id, 'sede' => $sede, 'fecha' => $fecha] + ($proponer ? ['proponer' => 1] : []);
$destino = url_panel('reagendar.php', $params);

if ($metodo === 'POST') {
    if ($proponer) {
        header('Allow: GET');
        responder_error(405);
    }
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
$horas = fecha_valida($fecha)
    ? (disponibilidad($db, $sede, substr($fecha, 0, 7), excepto: $id, duracion: (int) $cita['duracion'])[$fecha] ?? []) : [];
$horaPropuesta = texto($_GET['hora'] ?? '');
$ciudadPropuesta = $proponer && in_array($horaPropuesta, $horas, true)
    ? consulta($db, 'SELECT ciudad FROM sedes WHERE id = ?', [$sede])->fetchColumn() : false;
$titulo = $proponer ? 'Proponer otra fecha' : 'Cambiar fecha';
inicio_panel($titulo, 'citas', db: $db);
?>
<header class="cabecera-pagina">
    <a class="boton" href="<?= e($volver) ?>">Volver a la cita</a>
    <h1><?= e($titulo) ?></h1>
    <p><?= e($cita['nombre']) ?>, <?= e(fecha_es($cita['fecha'], true, true)) ?>, <?= e(horas_cita($cita)) ?> en <?= e($cita['ciudad']) ?></p>
    <p class="grafito"><?= $proponer ? 'Elige otro día y prepara el mensaje. La cita no cambia hasta que la guardes en Cambiar fecha.' : 'Usa esto cuando ya quedaron de acuerdo en otro día.' ?></p>
</header>
<?php if ($sedes): ?>
<form method="get" class="formulario formulario-pagina">
    <input type="hidden" name="cita" value="<?= e($id) ?>">
    <?php if ($proponer): ?><input type="hidden" name="proponer" value="1"><?php endif; ?>
    <div class="pareja">
        <label>Ciudad<select name="sede" required><?php opciones_sede($sedes, $sede, 'Elige una ciudad'); ?></select></label>
        <label>Fecha<input name="fecha" type="date" value="<?= e($fecha) ?>" required></label>
    </div>
    <button>Ver horas libres</button>
</form>
<?php if ($horas): ?>
<form method="<?= $proponer ? 'get' : 'post' ?>" class="formulario formulario-pagina" action="<?= e($destino) ?>">
    <?php if ($proponer):
        foreach ($params as $campo => $valor): ?>
        <input type="hidden" name="<?= e($campo) ?>" value="<?= e($valor) ?>">
        <?php endforeach;
    else: csrf_campo(); endif; ?>
    <label>Hora para el <?= e(fecha_es($fecha)) ?><select name="hora" required>
        <?php foreach ($horas as $hora): ?><option value="<?= e($hora) ?>" <?= $hora === $horaPropuesta ? 'selected' : '' ?>><?= e($hora) ?></option><?php endforeach; ?>
    </select></label>
    <button class="principal"><?= $proponer ? 'Preparar mensaje' : 'Guardar nueva fecha' ?></button>
</form>
<?php if ($ciudadPropuesta): ?>
<section class="detalle-seccion">
    <h2>Propuesta por WhatsApp</h2>
    <p>Cuando te confirme, guárdalo en Cambiar fecha.</p>
    <?php editor_whatsapp('cita', $id, mensaje_cita($cita, 'proponer', ['ciudad' => $ciudadPropuesta, 'fecha' => $fecha, 'hora' => $horaPropuesta]), 'proponer'); ?>
</section>
<?php endif; ?>
<?php elseif ($fecha !== ''): ?>
<p class="vacio">No hay horas libres para ese día. Cambia la fecha o la ciudad y vuelve a buscar.</p>
<?php endif; else: ?>
<p class="vacio">Primero agrega una ciudad para poder cambiar la fecha.</p>
<a class="boton" href="lugares.php">Ir a Ciudades</a>
<?php endif; fin_panel();
