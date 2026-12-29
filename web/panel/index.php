<?php
declare(strict_types=1);

require __DIR__ . '/../app/panel.php';

usuario_panel();
$metodo = metodo_panel();
$db = db_panel();
$sede = id_valido($_GET['sede'] ?? null);
$busqueda = texto($_GET['q'] ?? '');
if (strlen($busqueda) > 400 || !preg_match('//u', $busqueda)) {
    $busqueda = '';
}
$vista = $_GET['vista'] ?? 'proximas';
if (!in_array($vista, ['proximas', 'pasadas', 'canceladas'], true)) {
    $vista = 'proximas';
}
$filtros = array_filter(['sede' => $sede, 'q' => $busqueda, 'vista' => $vista === 'proximas' ? null : $vista],
    static fn ($valor) => $valor !== null && $valor !== '');
$id = id_valido($_GET['cita'] ?? null);
$listaUrl = url_panel('index.php', $filtros);
$detalleUrl = url_panel('index.php', $filtros + ['cita' => $id]);
$cita = $id === null ? null : obtener_cita($db, $id);
if ($id !== null && $cita === null) {
    responder_error(404);
}
if ($metodo === 'POST') {
    if ($cita === null) {
        responder_error(404);
    }
    post_panel($detalleUrl, function () use ($db, $id): string {
        $accion = $_POST['accion'] ?? '';
        if ($accion === 'notas') {
            guardar_notas($db, $id, $_POST['notas'] ?? '');
            return 'Guardaste las notas privadas.';
        }
        $mensaje = match ($accion) {
            'confirmada' => 'Confirmaste la cita.',
            'realizada' => 'Marcaste la cita como realizada.',
            'cancelada' => 'Cancelaste la cita. La hora quedó libre.',
            default => throw new AgendaError('validacion'),
        };
        cambiar_estado($db, $id, $accion);
        return $mensaje;
    });
}

$hoy = sede_de_hoy($db, soloActivas: false);
$citas = listar_citas($db, $sede, $busqueda, $vista);
$confirmar = ($_GET['confirmar'] ?? '') === 'cancelar' && $cita !== null && $cita['estado'] !== 'cancelada';
inicio_panel('Citas', 'citas');
?>
<header class="cabecera-pagina">
    <h1>Citas</h1>
    <p class="ubicacion"><?= $hoy ? 'Hoy estás en ' . e($hoy['ciudad']) . ', hasta el ' . e(fecha_es($hoy['hasta'])) : 'Hoy no tienes estancia abierta' ?></p>
</header>
<div class="citas-columnas<?= $cita ? ' con-detalle' : '' ?>">
    <section class="lista-citas" aria-label="Lista de citas">
        <nav class="vistas" aria-label="Vistas de citas">
        <?php foreach (['proximas' => 'Agenda', 'pasadas' => 'Pasadas', 'canceladas' => 'Canceladas'] as $clave => $etiqueta): ?>
            <a href="<?= e(url_panel('index.php', array_replace($filtros, ['vista' => $clave]))) ?>" <?= $vista === $clave ? 'aria-current="page"' : '' ?>><?= e($etiqueta) ?></a>
        <?php endforeach; ?>
        </nav>
        <form method="get" class="filtros">
            <input type="hidden" name="vista" value="<?= e($vista) ?>">
            <label>Sede<select name="sede"><?php opciones_sede(sedes($db), $sede, 'Todas las sedes'); ?></select></label>
            <label>Buscar<input type="search" name="q" value="<?= e($busqueda) ?>" maxlength="100" placeholder="Nombre, teléfono o folio"></label>
            <button>Filtrar citas</button>
        </form>
        <?php if ($citas['pendientes']): ?>
        <section class="grupo">
            <h2>Por confirmar</h2>
            <?php foreach ($citas['pendientes'] as $pendiente): ?>
                <?php renglon_cita($pendiente, $filtros, $id, conFecha: true); ?>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>
        <section class="grupo">
            <h2><?= e(match ($vista) {'pasadas' => 'Pasadas', 'canceladas' => 'Canceladas', default => 'Próximas'}) ?></h2>
            <?php if (!$citas['grupos']): ?>
                <p class="vacio"><?= e(match (true) {
                    $sede !== null || $busqueda !== '' => 'No hay resultados. Cambia los filtros para buscar otras citas.',
                    $vista === 'pasadas' => 'Aquí verás las citas realizadas y las que ya pasaron.',
                    $vista === 'canceladas' => 'Aquí verás las citas que canceles desde su detalle.',
                    default => 'Todavía no hay citas próximas. Crea una nueva o abre fechas en Lugares.',
                }) ?></p>
            <?php endif; ?>
            <?php foreach ($citas['grupos'] as $fecha => $grupo): ?>
                <h3 class="fecha-grupo"><time datetime="<?= e($fecha) ?>"><?= e(fecha_es($fecha, true, true)) ?></time></h3>
                <?php foreach ($grupo as $renglon) { renglon_cita($renglon, $filtros, $id); } ?>
            <?php endforeach; ?>
        </section>
    </section>

    <section class="detalle-cita" aria-label="Detalle de cita">
    <?php if (!$cita): ?>
        <p class="vacio">Abre una cita de la lista para ver sus datos y gestionarla.</p>
    <?php else:
        $fotos = consulta($db, 'SELECT id FROM cita_fotos WHERE cita_id = ? ORDER BY id', [$id])->fetchAll();
        ?>
        <a class="boton volver-lista" href="<?= e($listaUrl) ?>">Volver a citas</a>
        <header class="detalle-cabecera">
            <span class="estado estado-<?= e($cita['estado']) ?>"><?= e(estado_etiqueta($cita['estado'])) ?></span>
            <h2><?= e($cita['nombre']) ?></h2>
            <p class="turno-grande"><time datetime="<?= e($cita['fecha'] . 'T' . $cita['hora']) ?>"><?= e(fecha_es($cita['fecha'], true, true)) ?>, <?= e($cita['hora']) ?></time></p>
            <p><?= e($cita['sede']) ?>, <?= e($cita['ciudad']) ?></p>
        </header>
        <div class="contacto">
            <p><?= e($cita['telefono']) ?></p>
            <div class="acciones">
                <a class="boton" href="tel:<?= e($cita['telefono']) ?>">Llamar</a>
                <a class="boton" href="<?= e(whatsapp($cita)) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a>
                <?php if ($cita['instagram'] !== ''): ?>
                    <a class="boton" href="https://www.instagram.com/<?= e(rawurlencode($cita['instagram'])) ?>/" target="_blank" rel="noopener noreferrer"><?= e('@' . $cita['instagram']) ?></a>
                <?php endif; ?>
            </div>
        </div>
        <dl class="ficha">
            <div><dt>Folio</dt><dd><?= e($cita['folio']) ?></dd></div>
            <div><dt>Zona del cuerpo</dt><dd><?= e($cita['zona_cuerpo'] ?: 'Sin indicar') ?></dd></div>
            <div><dt>Tamaño</dt><dd><?= e($cita['tamano'] === '' ? 'Sin indicar' : ucfirst($cita['tamano'])) ?></dd></div>
        </dl>
        <section class="detalle-seccion">
            <h3>Idea</h3>
            <p class="multilinea"><?= e($cita['idea']) ?></p>
        </section>
        <section class="detalle-seccion">
            <h3>Fotos de referencia</h3>
            <?php if ($fotos): ?>
            <div class="referencias">
                <?php foreach ($fotos as $indice => $foto): $fotoUrl = url_panel('foto.php', ['id' => $foto['id']]); ?>
                    <a href="<?= e($fotoUrl) ?>" target="_blank" rel="noopener">
                        <img src="<?= e($fotoUrl) ?>" alt="<?= e('Abrir foto de referencia ' . ($indice + 1)) ?>" loading="lazy">
                    </a>
                <?php endforeach; ?>
            </div>
            <?php else: ?><p class="grafito">Esta cita no tiene fotos adjuntas.</p><?php endif; ?>
        </section>
        <form method="post" action="<?= e($detalleUrl) ?>" class="formulario detalle-seccion">
            <?php csrf_campo(); ?>
            <label>Notas privadas<textarea name="notas" rows="4" maxlength="10000"><?= e($cita['notas']) ?></textarea></label>
            <button name="accion" value="notas">Guardar notas</button>
        </form>
        <section class="detalle-seccion">
            <h3>Gestiona la cita</h3>
            <div class="acciones">
                <?php if ($cita['estado'] === 'pendiente' || $cita['estado'] === 'cancelada'): ?>
                    <form method="post" action="<?= e($detalleUrl) ?>"><?php csrf_campo(); ?><button class="principal" name="accion" value="confirmada"><?= $cita['estado'] === 'cancelada' ? 'Reactivar y confirmar' : 'Confirmar' ?></button></form>
                <?php endif; ?>
                <?php if (in_array($cita['estado'], ['pendiente', 'confirmada'], true)): ?>
                    <form method="post" action="<?= e($detalleUrl) ?>"><?php csrf_campo(); ?><button name="accion" value="realizada">Marcar como realizada</button></form>
                <?php endif; ?>
                <a class="boton" href="<?= e(url_panel('reagendar.php', ['cita' => $id])) ?>">Reagendar</a>
                <?php if ($cita['estado'] !== 'cancelada' && !$confirmar): ?>
                    <a class="boton" href="<?= e(url_panel('index.php', $filtros + ['cita' => $id, 'confirmar' => 'cancelar']) . '#cancelacion') ?>" data-dialogo>Cancelar cita</a>
                <?php endif; ?>
            </div>
            <?php if ($confirmar): ?>
                <section id="cancelacion" class="confirmacion" aria-labelledby="titulo-cancelar">
            <?php elseif ($cita['estado'] !== 'cancelada'): ?>
                <dialog id="cancelacion" aria-labelledby="titulo-cancelar">
            <?php endif; ?>
            <?php if ($cita['estado'] !== 'cancelada'): ?>
                <h3 id="titulo-cancelar">¿Cancelar la cita de <?= e($cita['nombre']) ?>?</h3>
                <p>La hora quedará disponible para otra cita.</p>
                <div class="acciones">
                    <?php if ($confirmar): ?>
                        <a class="boton" href="<?= e($detalleUrl) ?>">Conservar cita</a>
                    <?php else: ?>
                        <form method="dialog"><button autofocus>Conservar cita</button></form>
                    <?php endif; ?>
                    <form method="post" action="<?= e($detalleUrl) ?>"><?php csrf_campo(); ?><button name="accion" value="cancelada">Sí, cancelar cita</button></form>
                </div>
                <?= $confirmar ? '</section>' : '</dialog>' ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    </section>
</div>
<?php fin_panel();
