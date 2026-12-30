<?php
declare(strict_types=1);

require __DIR__ . '/../app/mensajes.php';

usuario_panel();
$metodo = metodo_panel();
$db = db_panel();
$ahora = new DateTimeImmutable();
$sede = id_valido($_GET['sede'] ?? null);
$busqueda = texto($_GET['q'] ?? '');
if (strlen($busqueda) > 400 || !preg_match('//u', $busqueda)) {
    $busqueda = '';
}
$vistas = ['inicio' => 'Todas', 'pendientes' => 'Por responder', 'proximas' => 'Próximas', 'historial' => 'Historial'];
$vista = $_GET['vista'] ?? 'inicio';
if (!is_string($vista) || !isset($vistas[$vista])) {
    $vista = 'inicio';
}
$filtros = array_filter(['sede' => $sede, 'q' => $busqueda, 'vista' => $vista === 'inicio' ? null : $vista],
    static fn ($valor) => $valor !== null && $valor !== '');
$id = id_valido($_GET['cita'] ?? null);
$listaUrl = url_panel('index.php', $filtros);
$detalleParams = $filtros + ['cita' => $id];
$detalleUrl = url_panel('index.php', $detalleParams);
$cita = $id === null ? null : obtener_cita($db, $id);
if ($id !== null && $cita === null) {
    responder_error(404);
}
if ($metodo === 'POST') {
    if ($cita === null) {
        responder_error(404);
    }
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'aceptar') {
        $duracion = texto($_POST['duracion'] ?? '');
        $volver = url_panel('index.php', $detalleParams + ['aceptar' => 1, 'duracion' => (int) $duracion]);
        csrf_panel($volver);
        try {
            aceptar_cita($db, $id, $duracion);
            flash('Cita confirmada');
            redirigir(url_panel('index.php', $detalleParams + ['wa' => 'confirmar', 'confirmada' => 1]));
        } catch (AgendaError $error) {
            flash(mensaje_agenda($error), true);
        } catch (Throwable $error) {
            error_log('No se pudo aceptar una cita: ' . $error::class);
            flash('No se pudo aceptar la cita. Vuelve a intentarlo.', true);
        }
        redirigir($volver);
    }
    $destino = $accion === 'rechazar' ? url_panel('index.php', $detalleParams + ['wa' => 'rechazar']) . '#whatsapp' : $detalleUrl;
    post_panel($destino, function () use ($db, $id, $accion): string {
        if ($accion === 'notas') {
            guardar_notas($db, $id, $_POST['notas'] ?? '');
            return 'Notas guardadas.';
        }
        [$estado, $origenes, $mensaje] = match ($accion) {
            'reactivar' => ['confirmada', ['cancelada'], 'Cita reactivada.'],
            'realizada' => ['realizada', ['confirmada'], 'Cita marcada como realizada.'],
            'cancelada' => ['cancelada', ['confirmada', 'realizada'], 'Cita cancelada. La hora quedó libre.'],
            'rechazar' => ['cancelada', ['pendiente'], 'Solicitud rechazada. La hora quedó libre.'],
            default => throw new AgendaError('validacion'),
        };
        cambiar_estado($db, $id, $estado, estadosOrigen: $origenes);
        return $mensaje;
    });
}

function formulario_aceptar(array $cita, array $ocupadas, array $filtros, bool $visible = false): void
{
    $id = (int) $cita['id'];
    $opciones = DURACIONES_PANEL;
    $estimada = (int) $cita['duracion'];
    if (!isset($opciones[$estimada])) {
        $opciones[$estimada] = ($estimada / 60) . ' h (estimada)';
        ksort($opciones);
    }
    $elegida = $visible ? (int) texto($_GET['duracion'] ?? '') : 0;
    $elegida = isset($opciones[$elegida]) ? $elegida : $estimada;
    $turno = fecha_turno($cita['fecha'], $cita['hora'], $cita['zona_horaria']);
    $avisos = [];
    foreach ($opciones as $minutos => $nombre) {
        $otra = $turno ? cita_encimada($ocupadas, $turno, $minutos, $id) : null;
        $avisos[$minutos] = $otra ? 'Se cruza con la cita de ' . $otra['nombre'] . ' a las ' . $otra['hora'] . '.'
            : ($turno ? '' : 'La hora de inicio no está disponible.');
    }
    $detalle = url_panel('index.php', $filtros + ['cita' => $id]);
    $ancla = 'aceptar-' . $id;
    if ($visible): ?>
        <section id="<?= e($ancla) ?>" class="confirmacion" aria-labelledby="titulo-<?= e($ancla) ?>">
    <?php else: ?>
        <a class="principal" href="<?= e(url_panel('index.php', $filtros + ['cita' => $id, 'aceptar' => 1]) . '#' . $ancla) ?>" data-dialogo>Aceptar</a>
        <dialog id="<?= e($ancla) ?>" aria-labelledby="titulo-<?= e($ancla) ?>">
    <?php endif; ?>
        <h3 id="titulo-<?= e($ancla) ?>">¿Cuánto tiempo necesitas?</h3>
        <p><?= e($cita['nombre']) ?>, <?= e($cita['hora']) ?> en <?= e($cita['ciudad']) ?></p>
        <form method="post" action="<?= e($detalle) ?>" class="formulario" data-aceptar>
            <?php csrf_campo(); ?>
            <label>Duración<select name="duracion">
                <?php foreach ($opciones as $minutos => $nombre): ?>
                <option value="<?= e($minutos) ?>" data-conflicto="<?= e($avisos[$minutos]) ?>" <?= $minutos === $elegida ? 'selected' : '' ?>><?= e($nombre) ?></option>
                <?php endforeach; ?>
            </select></label>
            <p class="aviso-error-texto" role="status" data-conflicto-actual><?= e($avisos[$elegida]) ?></p>
            <div class="acciones">
                <button class="principal" name="accion" value="aceptar">Confirmar cita</button>
                <?php if ($visible): ?><a class="boton" href="<?= e($detalle) ?>">Volver al detalle</a>
                <?php else: ?><button formmethod="dialog">Cerrar</button><?php endif; ?>
            </div>
        </form>
    <?= $visible ? '</section>' : '</dialog>' ?>
    <?php
}

function tarjeta_solicitud(array $cita, array $filtros, array $ocupadas, DateTimeImmutable $ahora): void
{
    $params = $filtros + ['cita' => $cita['id']];
    $detalle = url_panel('index.php', $params);
    $foto = $cita['primera_foto'] ? url_panel('foto.php', ['id' => $cita['primera_foto']]) : foto_flash($cita);
    $edad = edad_solicitud($cita['creado_en'], $ahora, true);
    ?>
    <article class="solicitud">
        <div class="solicitud-cabecera">
            <a class="miniatura" href="<?= e($detalle) ?>" aria-label="<?= e('Abrir solicitud de ' . $cita['nombre']) ?>">
                <?php if ($foto): ?><img src="<?= e($foto) ?>" alt="" width="80" height="80" loading="lazy">
                <?php else: ?><span>Sin foto</span><?php endif; ?>
            </a>
            <div class="solicitud-datos">
                <p class="cuando"><?= e(ucfirst(dia_cita($cita, $ahora)) . ', ' . $cita['hora']) ?></p>
                <h3><a href="<?= e($detalle) ?>"><?= e($cita['nombre']) ?></a></h3>
                <p class="grafito"><?= e($cita['ciudad']) ?>. <span <?= str_starts_with($edad, 'Lleva') ? 'class="espera-larga"' : '' ?>><?= e($edad) ?></span></p>
            </div>
        </div>
        <div class="solicitud-datos">
            <p><strong><?= e(tipo_cita($cita)) ?></strong>, <?= e(lcfirst(tamanos_panel()[$cita['tamano']])) ?>, <?= e(lcfirst($cita['zona_cuerpo'])) ?></p>
            <p class="idea-corta"><?= e($cita['idea']) ?></p>
        </div>
        <div class="avisos-solicitud">
            <?php if (!$cita['primera_foto'] && !$cita['diseno']): ?><span>Sin fotos</span><?php endif; ?>
            <?php if ($cita['idioma'] === 'en'): ?><span>Habla inglés</span><?php endif; ?>
            <?php if ($cita['idioma'] === 'fr'): ?><span>Habla francés</span><?php endif; ?>
        </div>
        <div class="acciones">
            <?php formulario_aceptar($cita, $ocupadas, $filtros); ?>
            <a class="boton" href="<?= e($detalle . '#whatsapp') ?>">WhatsApp</a>
            <details class="menu-solicitud">
                <summary class="boton">Más</summary>
                <div>
                    <a href="<?= e(url_panel('reagendar.php', ['cita' => $cita['id'], 'proponer' => 1])) ?>">Proponer otra fecha</a>
                    <a class="peligro" href="<?= e(url_panel('index.php', $params + ['cancelar' => 1]) . '#cancelar') ?>">Rechazar</a>
                </div>
            </details>
        </div>
    </article>
    <?php
}

$hayFiltro = $sede !== null || $busqueda !== '';
$hoy = $cita === null ? sede_de_hoy($db, $ahora, false) : null;
$proxima = $cita === null ? proxima_cita($db, $ahora) : null;
$listado = $cita === null ? listar_citas($db, $sede, $busqueda, $vista, $ahora) : ['pendientes' => [], 'grupos' => []];
$solicitudes = $cita !== null && $cita['estado'] === 'pendiente' ? [$cita] : $listado['pendientes'];
$fechas = array_column($solicitudes, 'fecha');
$ocupadas = $fechas ? citas_ocupadas($db, new DateTimeImmutable(min($fechas)), new DateTimeImmutable(max($fechas))) : [];
inicio_panel('Citas', 'citas', db: $db);

if ($cita === null): ?>
<header class="cabecera-pagina cabecera-citas">
    <h1>Citas</h1>
    <div class="contexto-citas">
        <p><?= $hoy ? 'Hoy en ' . e($hoy['ciudad']) . ', hasta el ' . e(fecha_es($hoy['hasta'])) : 'Hoy no tienes fechas abiertas en ninguna ciudad.' ?></p>
    </div>
    <details class="filtros-plegados">
        <summary class="boton"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.5 17a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13zM15.3 15.3L20 20"/></svg><span><?= $hayFiltro ? 'Buscando' : 'Buscar' ?></span></summary>
        <form method="get" class="filtros">
            <input type="hidden" name="vista" value="<?= e($vista) ?>">
            <label>Lugar<select name="sede"><?php opciones_sede(sedes($db), $sede, 'Todos los lugares'); ?></select></label>
            <label>Buscar<input type="search" name="q" value="<?= e($busqueda) ?>" maxlength="100" placeholder="Nombre, teléfono o folio"></label>
            <div class="acciones"><button>Aplicar</button>
                <?php if ($hayFiltro): ?><a class="boton" href="<?= e(url_panel('index.php', ['vista' => $vista])) ?>">Limpiar</a><?php endif; ?>
            </div>
        </form>
    </details>
</header>
<nav class="vistas" aria-label="Vistas de citas">
    <?php foreach ($vistas as $clave => $etiqueta):
        $query = $filtros;
        unset($query['vista']);
        if ($clave !== 'inicio') {
            $query['vista'] = $clave;
        }
        ?>
    <a href="<?= e(url_panel('index.php', $query)) ?>" <?= $vista === $clave ? 'aria-current="page"' : '' ?>><?= e($etiqueta) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($vista === 'inicio' && !$hayFiltro):
    if ($proxima):
        $fotoProxima = consulta($db, 'SELECT id FROM cita_fotos WHERE cita_id = ? ORDER BY id LIMIT 1', [$proxima['id']])->fetchColumn();
        $fotoProxima = $fotoProxima ? url_panel('foto.php', ['id' => $fotoProxima]) : foto_flash($proxima); ?>
<a class="proxima" href="<?= e(url_panel('index.php', ['cita' => $proxima['id']])) ?>">
    <span class="proxima-datos">
        <span>Tu próxima cita</span>
        <strong class="proxima-hora"><?= e(dia_cita($proxima, $ahora) . ', ' . $proxima['hora']) ?></strong>
        <span><b><?= e($proxima['nombre']) ?></b><br><?= e($proxima['zona_cuerpo']) ?>, <?= e($proxima['ciudad']) ?></span>
    </span>
    <?php if ($fotoProxima): ?><img src="<?= e($fotoProxima) ?>" alt=""><?php endif; ?>
</a>
    <?php else: ?><p class="vacio">Todavía no tienes citas confirmadas. Cuando aceptes una, aquí verás cuál sigue.</p><?php endif;
endif; ?>
<?php if (in_array($vista, ['inicio', 'pendientes'], true)): ?>
<section class="grupo">
    <h2>Por responder (<?= count($listado['pendientes']) ?>)</h2>
    <?php if (!$listado['pendientes']): ?><p class="vacio"><?= $hayFiltro ? 'No hay citas por responder con este filtro.' : 'Estás al día. Cuando alguien te pida una cita, aparece aquí para que la aceptes o la rechaces.' ?></p><?php endif; ?>
    <div class="solicitudes">
        <?php foreach ($listado['pendientes'] as $pendiente) { tarjeta_solicitud($pendiente, $filtros, $ocupadas, $ahora); } ?>
    </div>
</section>
<?php endif; ?>
<?php if ($vista !== 'pendientes'): ?>
<section class="grupo">
    <h2><?= $vista === 'historial' ? 'Citas pasadas y canceladas' : 'Próximas citas' ?></h2>
    <?php if (!$listado['grupos']): ?><p class="vacio"><?= $hayFiltro ? 'No hay citas con este filtro.' : ($vista === 'historial' ? 'Aquí quedan guardadas las citas que ya pasaron y las canceladas.' : 'No tienes citas confirmadas todavía.') ?></p><?php endif; ?>
    <?php foreach ($listado['grupos'] as $fecha => $grupo): ?>
        <h3 class="fecha-grupo"><time datetime="<?= e($fecha) ?>"><?= e(dia_cita($grupo[0], $ahora)) ?></time></h3>
        <?php foreach ($grupo as $renglon) { renglon_cita($renglon, $filtros); } ?>
    <?php endforeach; ?>
</section>
<?php endif; ?>
<a class="invita-avisos" href="avisos.php" data-invita-avisos hidden>
    <span><strong data-invita-titulo>Ten tu agenda como app</strong><br><span data-invita-texto>Ponla en tu pantalla de inicio y ábrela con un toque.</span></span>
    <span class="boton" data-invita-boton>Instalar</span>
</a>
<?php
else:
    $fotos = consulta($db, 'SELECT id FROM cita_fotos WHERE cita_id = ? ORDER BY id', [$id])->fetchAll(PDO::FETCH_COLUMN);
    $referencias = array_map(static fn ($foto): string => url_panel('foto.php', ['id' => $foto]), $fotos);
    if (!$referencias && ($flash = foto_flash($cita))) {
        $referencias[] = $flash;
    }
    $pendiente = $cita['estado'] === 'pendiente';
    $activa = $cita['estado'] !== 'cancelada';
    $cancelar = $activa && ($_GET['cancelar'] ?? '') === '1';
    $mensajes = opciones_mensaje($cita['estado']);
    $tipoMensaje = texto($_GET['wa'] ?? '') ?: ($pendiente ? 'informacion' : ($activa ? 'confirmar' : 'rechazar'));
    if (!isset($mensajes[$tipoMensaje])) {
        $tipoMensaje = 'informacion';
    }
    // Se marca como hecha desde el día de la cita, porque ese cambio no se deshace.
    $yaEsElDia = $cita['estado'] === 'confirmada' && $cita['fecha'] <= fecha_local($cita['zona_horaria'], $ahora);
    $recienConfirmada = $cita['estado'] === 'confirmada' && ($_GET['confirmada'] ?? '') === '1';
    ?>
<article class="detalle-cita">
    <div class="acciones">
        <a class="boton" href="<?= e($listaUrl) ?>">Volver a citas</a>
    </div>
    <header class="detalle-cabecera">
        <h1><?= e($cita['nombre']) ?></h1>
        <p class="turno-grande"><?= e(fecha_es($cita['fecha'], true, true)) ?><br><?= e(horas_cita($cita)) ?></p>
        <p><?= e($cita['ciudad']) ?> <span class="estado estado-<?= e($cita['estado']) ?>"><?= e(estado_etiqueta($cita['estado'])) ?></span></p>
    </header>
    <section class="detalle-seccion acciones-cita" aria-label="Acciones de cita">
        <div class="acciones">
            <?php if ($pendiente): ?>
                <?php formulario_aceptar($cita, $ocupadas, $filtros, ($_GET['aceptar'] ?? '') === '1'); ?>
                <a class="boton" href="<?= e(url_panel('reagendar.php', ['cita' => $id, 'proponer' => 1])) ?>">Proponer otra fecha</a>
            <?php elseif (!$activa): ?>
                <form method="post" action="<?= e($detalleUrl) ?>"><?php csrf_campo(); ?><button class="principal" name="accion" value="reactivar">Reactivar cita</button></form>
            <?php elseif ($yaEsElDia): ?>
                <form method="post" action="<?= e($detalleUrl) ?>"><?php csrf_campo(); ?><button class="principal" name="accion" value="realizada">Ya la tatué</button></form>
            <?php elseif ($cita['estado'] === 'confirmada'): ?>
                <a class="principal" href="#whatsapp"><?= $recienConfirmada ? 'Avisarle por WhatsApp' : 'Escribirle por WhatsApp' ?></a>
            <?php endif; ?>
            <?php if ($cita['estado'] !== 'realizada'): ?>
                <a class="boton" href="<?= e(url_panel('reagendar.php', ['cita' => $id])) ?>">Cambiar fecha</a>
            <?php endif; ?>
            <?php if ($activa && !$cancelar): ?>
                <a class="boton peligro" href="<?= e(url_panel('index.php', $detalleParams + ['cancelar' => 1]) . '#cancelar') ?>" data-dialogo><?= $pendiente ? 'Rechazar' : 'Cancelar cita' ?></a>
            <?php endif; ?>
        </div>
        <?php if ($pendiente): ?><p class="grafito">¿No te queda ese día? Toca Proponer otra fecha para mandarle un mensaje. Cuando te diga que sí, guárdalo en Cambiar fecha.</p>
        <?php elseif ($yaEsElDia): ?><p class="grafito">Cuando termines el tatuaje toca Ya la tatué y la cita pasa a tu historial.</p><?php endif; ?>
        <?php if ($activa): ?>
        <?= $cancelar ? '<section id="cancelar" class="confirmacion" aria-labelledby="titulo-cancelar">' : '<dialog id="cancelar" aria-labelledby="titulo-cancelar">' ?>
            <h3 id="titulo-cancelar"><?= $pendiente ? '¿Rechazar la solicitud de ' : '¿Cancelar la cita de ' ?><?= e($cita['nombre']) ?>?</h3>
            <p>La hora quedará libre para alguien más. No se le avisa solo: mándale un mensaje después.</p>
            <div class="acciones">
                <?php if ($cancelar): ?><a class="boton" href="<?= e($detalleUrl) ?>">Volver</a>
                <?php else: ?><form method="dialog"><button autofocus>Conservar</button></form><?php endif; ?>
                <form method="post" action="<?= e($detalleUrl) ?>"><?php csrf_campo(); ?>
                    <button class="peligro" name="accion" value="<?= $pendiente ? 'rechazar' : 'cancelada' ?>"><?= $pendiente ? 'Rechazar solicitud' : 'Cancelar cita' ?></button>
                </form>
            </div>
        <?= $cancelar ? '</section>' : '</dialog>' ?>
        <?php endif; ?>
    </section>
    <section class="detalle-seccion detalle-fotos" aria-label="Fotos de referencia">
        <?php if ($referencias): ?>
        <div class="referencias">
            <?php foreach ($referencias as $indice => $foto): ?>
                <a href="<?= e($foto) ?>" target="_blank" rel="noopener">
                    <img src="<?= e($foto) ?>" alt="<?= e('Referencia ' . ($indice + 1)) ?>">
                </a>
            <?php endforeach; ?>
        </div>
        <?php else: ?><p class="grafito">Sin fotos de referencia</p><?php endif; ?>
    </section>
    <section class="detalle-seccion">
        <h2>Lo que quiere</h2>
        <p class="multilinea"><?= e($cita['idea']) ?></p>
    </section>
    <dl class="ficha">
        <div><dt>Tipo</dt><dd><?= e(tipo_cita($cita)) ?></dd></div>
        <div><dt>Zona del cuerpo</dt><dd><?= e($cita['zona_cuerpo']) ?></dd></div>
        <div><dt>Tamaño</dt><dd><?= e(tamanos_panel()[$cita['tamano']]) ?></dd></div>
        <div><dt>Teléfono</dt><dd><a href="tel:<?= e($cita['telefono']) ?>"><?= e($cita['telefono']) ?></a></dd></div>
        <?php if ($cita['instagram'] !== ''): ?>
        <div><dt>Instagram</dt><dd><a href="https://www.instagram.com/<?= e(rawurlencode($cita['instagram'])) ?>/" target="_blank" rel="noopener noreferrer"><?= e('@' . $cita['instagram']) ?></a></dd></div>
        <?php endif; ?>
        <div><dt>Folio</dt><dd><?= e($cita['folio']) ?></dd></div>
    </dl>
    <section class="detalle-seccion" id="whatsapp">
        <h2>Escribirle por WhatsApp</h2>
        <p class="grafito">Elige un mensaje, cámbialo si quieres y ábrelo en WhatsApp. No se manda hasta que tú lo envíes.</p>
        <nav class="vistas" aria-label="Elegir mensaje de WhatsApp">
            <?php foreach ($mensajes as $clave => $etiqueta): ?>
            <a href="<?= e(url_panel('index.php', $detalleParams + ['wa' => $clave]) . '#whatsapp') ?>" <?= $clave === $tipoMensaje ? 'aria-current="true"' : '' ?>><?= e($etiqueta) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php editor_whatsapp('cita', $id, mensaje_cita($cita, $tipoMensaje), $tipoMensaje); ?>
    </section>
    <form method="post" action="<?= e($detalleUrl) ?>" class="formulario detalle-seccion">
        <?php csrf_campo(); ?>
        <label>Notas (solo las ves tú)<textarea name="notas" rows="4" maxlength="10000"><?= e($cita['notas']) ?></textarea></label>
        <button name="accion" value="notas">Guardar notas</button>
    </form>
</article>
<?php endif; fin_panel();
