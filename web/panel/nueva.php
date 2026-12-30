<?php
declare(strict_types=1);

require __DIR__ . '/../app/panel.php';
require __DIR__ . '/../app/api.php';
require __DIR__ . '/../app/fotos.php';

usuario_panel();
$db = db_panel();
if (metodo_panel() === 'POST') {
    if (post_excede_limite_php()) {
        flash('Las fotos superan el límite de carga.', true);
        redirigir('nueva.php');
    }
    csrf_panel('nueva.php');
    $archivos = [];
    try {
        [$fotos, $erroresFotos] = validar_fotos($_FILES['fotos'] ?? null);
        [, $errores] = validar_cita($_POST, manual: true, fotos: $fotos);
        if ($erroresFotos || $errores) {
            throw new AgendaError('validacion', $erroresFotos + $errores);
        }
        $archivos = guardar_fotos($fotos);
        $cita = crear_cita($db, $_POST, $archivos, manual: true);
        flash('Creaste la cita y quedó confirmada.');
        redirigir(url_panel('index.php', ['cita' => $cita['id']]));
    } catch (AgendaError $error) {
        flash(mensaje_agenda($error), true);
    } catch (Throwable $error) {
        error_log('No se pudo crear una cita manual: ' . $error::class);
        flash('No se pudo crear la cita. Vuelve a intentarlo.', true);
    }
    borrar_fotos($archivos);
    $_SESSION['borrador_cita'] = array_intersect_key($_POST, array_flip(
        ['sede_id', 'fecha', 'hora', 'nombre', 'telefono', 'instagram', 'idea', 'tipo', 'diseno', 'zona_cuerpo', 'tamano', 'idioma']));
    redirigir('nueva.php');
}
$borrador = $_SESSION['borrador_cita'] ?? ['fecha' => $_GET['fecha'] ?? '', 'sede_id' => $_GET['sede'] ?? ''];
unset($_SESSION['borrador_cita']);
$sedes = sedes($db, true);

inicio_panel('Nueva cita', 'nueva', db: $db);
?>
<header class="cabecera-pagina"><h1>Nueva cita</h1><p>Para citas que ya acordaste por mensaje o en persona. Queda confirmada al guardarla.</p></header>
<?php if (!$sedes): ?>
<p class="vacio">Primero agrega una ciudad para poder crear citas.</p>
<a class="boton" href="lugares.php">Ir a Ciudades</a>
<?php else: ?>
<form method="post" enctype="multipart/form-data" class="formulario formulario-pagina" data-nueva-cita>
    <?php csrf_campo(); ?>
    <fieldset>
    <legend>¿Dónde y cuándo?</legend>
    <label>Ciudad<select name="sede_id" required><?php opciones_sede($sedes, id_valido($borrador['sede_id'] ?? null), 'Elige una ciudad'); ?></select></label>
    <div class="pareja">
        <label>Fecha<input name="fecha" type="date" value="<?= e(texto($borrador['fecha'] ?? '')) ?>" required></label>
        <label>Hora<input name="hora" type="time" value="<?= e(texto($borrador['hora'] ?? '')) ?>" required></label>
    </div>
    <div class="horas-libres" data-horas-libres role="status" hidden></div>
    </fieldset>
    <fieldset>
    <legend>¿Quién es?</legend>
    <div class="pareja">
        <label>Nombre<input name="nombre" value="<?= e(texto($borrador['nombre'] ?? '')) ?>" maxlength="120" required></label>
        <label>Teléfono<input name="telefono" type="tel" value="<?= e(texto($borrador['telefono'] ?? '')) ?>" maxlength="40" required></label>
    </div>
    <details <?= !empty($borrador['instagram']) || ($borrador['idioma'] ?? 'es') !== 'es' ? 'open' : '' ?>>
        <summary>Instagram e idioma (opcional)</summary>
    <label>Instagram<input name="instagram" value="<?= e(texto($borrador['instagram'] ?? '')) ?>" placeholder="@usuario" maxlength="31" autocapitalize="none"></label>
    <label>Idioma del cliente<select name="idioma">
        <?php foreach (['es' => 'Español', 'en' => 'Inglés', 'fr' => 'Francés'] as $valor => $nombre): ?>
        <option value="<?= e($valor) ?>" <?= ($borrador['idioma'] ?? 'es') === $valor ? 'selected' : '' ?>><?= e($nombre) ?></option>
        <?php endforeach; ?>
    </select></label>
    </details>
    </fieldset>
    <fieldset>
    <legend>¿Qué se va a tatuar?</legend>
    <div class="pareja">
        <label>Tipo<select name="tipo">
            <?php foreach (tipos_panel() as $valor => $nombre): ?>
            <option value="<?= e($valor) ?>" <?= ($borrador['tipo'] ?? 'propia') === $valor ? 'selected' : '' ?>><?= e($nombre) ?></option>
            <?php endforeach; ?>
        </select></label>
        <label data-solo-flash>¿Cuál diseño?<select name="diseno">
            <option value="">Sin seleccionar</option>
            <?php foreach (disenos_flash() as $clave => $diseno): ?>
            <option value="<?= e($clave) ?>" <?= ($borrador['diseno'] ?? '') === $clave ? 'selected' : '' ?>><?= e($diseno['es']) ?></option>
            <?php endforeach; ?>
        </select></label>
    </div>
    <label>Descripción<textarea name="idea" rows="3" maxlength="5000" required><?= e(texto($borrador['idea'] ?? '')) ?></textarea></label>
    <div class="pareja">
        <label>Zona del cuerpo<input name="zona_cuerpo" value="<?= e(texto($borrador['zona_cuerpo'] ?? '')) ?>" maxlength="120" required></label>
        <label>Tamaño<select name="tamano" required>
            <option value="">Elige uno</option>
            <?php foreach (tamanos_panel() as $valor => $nombre): ?>
            <option value="<?= e($valor) ?>" <?= ($borrador['tamano'] ?? '') === $valor ? 'selected' : '' ?>><?= e($nombre) ?></option>
            <?php endforeach; ?>
        </select></label>
    </div>
    <label>Fotos de referencia (si es cover-up, son obligatorias)<input name="fotos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple></label>
    </fieldset>
    <button class="principal">Guardar cita</button>
</form>
<?php endif; fin_panel();
