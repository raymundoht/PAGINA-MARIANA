<?php
declare(strict_types=1);

require __DIR__ . '/../app/panel.php';

usuario_panel();
$db = db_panel();
if (metodo_panel() === 'POST') {
    csrf_panel('nueva.php');
    try {
        $cita = crear_cita($db, $_POST, manual: true);
        flash('Creaste la cita y quedó confirmada.');
        redirigir(url_panel('index.php', ['cita' => $cita['id']]));
    } catch (AgendaError $error) {
        flash(mensaje_agenda($error), true);
    } catch (Throwable $error) {
        error_log('No se pudo crear una cita manual: ' . $error::class);
        flash('No se pudo crear la cita. Vuelve a intentarlo.', true);
    }
    $_SESSION['borrador_cita'] = array_intersect_key($_POST, array_flip(
        ['sede_id', 'fecha', 'hora', 'nombre', 'telefono', 'instagram', 'idea', 'zona_cuerpo', 'tamano', 'idioma']));
    redirigir('nueva.php');
}
$borrador = $_SESSION['borrador_cita'] ?? ['fecha' => $_GET['fecha'] ?? '', 'sede_id' => $_GET['sede'] ?? ''];
unset($_SESSION['borrador_cita']);
$sedes = sedes($db, true);

inicio_panel('Nueva cita', 'nueva');
?>
<header class="cabecera-pagina"><h1>Nueva cita</h1></header>
<?php if (!$sedes): ?>
<p class="vacio">Activa una sede en Lugares para crear una cita.</p>
<a class="boton" href="lugares.php">Abrir Lugares</a>
<?php else: ?>
<p>Elige una fecha de estancia y una hora libre. La cita quedará confirmada.</p>
<form method="post" class="formulario formulario-pagina">
    <?php csrf_campo(); ?>
    <label>Sede<select name="sede_id" required><?php opciones_sede($sedes, id_valido($borrador['sede_id'] ?? null), 'Elige una sede'); ?></select></label>
    <div class="pareja">
        <label>Fecha<input name="fecha" type="date" value="<?= e(texto($borrador['fecha'] ?? '')) ?>" required></label>
        <label>Hora local<input name="hora" type="time" value="<?= e(texto($borrador['hora'] ?? '')) ?>" required></label>
    </div>
    <div class="pareja">
        <label>Nombre<input name="nombre" value="<?= e(texto($borrador['nombre'] ?? '')) ?>" maxlength="120" required></label>
        <label>Teléfono<input name="telefono" type="tel" value="<?= e(texto($borrador['telefono'] ?? '')) ?>" maxlength="40" required></label>
    </div>
    <label>Instagram<input name="instagram" value="<?= e(texto($borrador['instagram'] ?? '')) ?>" placeholder="@usuario" maxlength="31" autocapitalize="none"></label>
    <label>Idea<textarea name="idea" rows="5" maxlength="5000" required><?= e(texto($borrador['idea'] ?? '')) ?></textarea></label>
    <div class="pareja">
        <label>Zona del cuerpo<input name="zona_cuerpo" value="<?= e(texto($borrador['zona_cuerpo'] ?? '')) ?>" maxlength="120"></label>
        <label>Tamaño<select name="tamano">
            <?php foreach (['' => 'Sin indicar', 'chico' => 'Chico', 'mediano' => 'Mediano', 'grande' => 'Grande'] as $valor => $nombre): ?>
            <option value="<?= e($valor) ?>" <?= ($borrador['tamano'] ?? '') === $valor ? 'selected' : '' ?>><?= e($nombre) ?></option>
            <?php endforeach; ?>
        </select></label>
    </div>
    <label>Idioma del cliente<select name="idioma">
        <?php foreach (['es' => 'Español', 'en' => 'Inglés', 'fr' => 'Francés'] as $valor => $nombre): ?>
        <option value="<?= e($valor) ?>" <?= ($borrador['idioma'] ?? 'es') === $valor ? 'selected' : '' ?>><?= e($nombre) ?></option>
        <?php endforeach; ?>
    </select></label>
    <button class="principal">Crear cita confirmada</button>
</form>
<?php endif; fin_panel();
