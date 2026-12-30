<?php
declare(strict_types=1);

require __DIR__ . '/../app/mensajes.php';
require __DIR__ . '/../app/espera.php';

usuario_panel();
$metodo = metodo_panel();
$db = db_panel();
$modoSede = $_GET['sede'] ?? '';
$modoEstancia = $_GET['estancia'] ?? '';
$idSede = id_valido($modoSede);
$idEstancia = id_valido($modoEstancia);
$editarSede = $modoSede === 'nueva' || $idSede !== null;
$editarEstancia = $modoEstancia === 'nueva' || $idEstancia !== null;
$idCiudad = $modoEstancia === 'nueva' ? id_valido($_GET['ciudad'] ?? null) : null;
$destino = url_panel('lugares.php', $editarEstancia ? array_filter(['estancia' => $idEstancia ?? 'nueva', 'ciudad' => $idCiudad])
    : ($editarSede ? ['sede' => $idSede ?? 'nueva'] : []));
$camposEstancia = ['sede_id', 'fecha_inicio', 'fecha_fin', 'dias_semana', 'horarios'];
$camposSede = ['nombre', 'ciudad', 'pais', 'direccion', 'zona_horaria', 'activa'];

function estancia_para_avisar(PDO $db, array $estancia, DateTimeImmutable $ahora, array &$meses): ?array
{
    $hoy = fecha_local($estancia['zona_horaria'], $ahora);
    $desde = max($hoy, $estancia['fecha_inicio']);
    $ultimoMes = new DateTimeImmutable(substr($estancia['fecha_fin'], 0, 7) . '-01');
    $sede = (int) $estancia['sede_id'];
    for ($mes = new DateTimeImmutable(substr($desde, 0, 7) . '-01'); $mes <= $ultimoMes; $mes = $mes->modify('+1 month')) {
        $clave = $mes->format('Y-m');
        $dias = $meses[$sede][$clave] ??= disponibilidad($db, $sede, $clave, $ahora);
        foreach (array_keys($dias) as $fecha) {
            if ($fecha >= $desde && $fecha <= $estancia['fecha_fin']) {
                if ($estancia['fecha_inicio'] < $hoy) {
                    $estancia['fecha_inicio'] = $fecha;
                }
                return $estancia;
            }
        }
    }
    return null;
}

if ($metodo === 'POST') {
    csrf_panel($destino);
    $accion = texto($_POST['accion'] ?? '');
    $datos = $_POST;
    if ($accion === 'avisado') {
        post_panel('lugares.php?ver=espera', function () use ($db): string {
            $id = id_valido($_POST['espera'] ?? null) ?? throw new AgendaError('validacion');
            marcar_espera_avisada($db, $id);
            return 'Listo, ya no aparece en la lista de espera.';
        });
    }
    try {
        if ($editarEstancia && ($accion === 'agregar_hora' || str_starts_with($accion, 'quitar_hora:'))) {
            $horarios = is_array($_POST['horarios'] ?? null) ? array_slice(array_values($_POST['horarios']), 0, 42) : [];
            if ($accion === 'agregar_hora' && count($horarios) < 42) {
                $horarios[] = '';
            } elseif (preg_match('/\Aquitar_hora:([0-9]{1,2})\z/', $accion, $partes)) {
                unset($horarios[(int) $partes[1]]);
            }
            $datos['horarios'] = array_values($horarios);
            $_SESSION['borrador_lugares'] = ['destino' => $destino,
                'datos' => array_intersect_key($datos, array_flip($camposEstancia))];
            redirigir($destino . '#horarios');
        }
        if ($editarEstancia && $accion === 'guardar_estancia') {
            if (is_array($datos['horarios'] ?? null)) {
                $datos['horarios'] = array_filter($datos['horarios'], static fn ($hora) => $hora !== '');
            }
            guardar_estancia($db, $datos, $idEstancia);
            flash($idEstancia === null ? 'Listo, abriste esas fechas. Tus clientes ya pueden pedir cita.' : 'Guardaste los cambios de esas fechas.');
        } elseif ($idEstancia !== null && $accion === 'borrar_estancia') {
            borrar_estancia($db, $idEstancia);
            flash('Quitaste esas fechas.');
        } elseif ($editarSede && $accion === 'guardar_sede') {
            $datos = completar_ciudad($datos);
            if ($idSede === null) {
                foreach (sedes($db) as $sede) {
                    if (sin_acentos($sede['ciudad']) === sin_acentos($datos['ciudad'] ?? '') && $sede['pais'] === ($datos['pais'] ?? '')) {
                        flash('Ya tienes ' . $sede['ciudad'] . ' en tu lista.', true);
                        redirigir('lugares.php?ver=ciudades');
                    }
                }
            }
            guardar_sede($db, $datos, $idSede);
            flash($idSede !== null ? 'Guardaste los cambios de ' . texto($datos['ciudad']) . '.'
                : 'Agregaste ' . texto($datos['ciudad']) . '. Tus clientes ya la ven con «Fechas por anunciar».');
            redirigir('lugares.php?ver=ciudades');
        } else {
            throw new AgendaError('validacion');
        }
        redirigir('lugares.php');
    } catch (AgendaError $error) {
        flash(mensaje_agenda($error), true);
    } catch (Throwable $error) {
        error_log('Error al guardar en Lugares: ' . $error::class);
        flash('No se pudo guardar el cambio. Vuelve a intentarlo.', true);
    }
    if (in_array($accion, ['guardar_estancia', 'guardar_sede'], true)) {
        $campos = $editarEstancia ? $camposEstancia : $camposSede;
        $_SESSION['borrador_lugares'] = ['destino' => $destino,
            'datos' => array_intersect_key($datos, array_flip($campos))];
    }
    redirigir($destino);
}

$sedes = sedes($db);
$borrador = $_SESSION['borrador_lugares'] ?? null;
unset($_SESSION['borrador_lugares']);
$datos = [];
if ($editarEstancia && $idEstancia !== null) {
    $datos = consulta($db, 'SELECT * FROM estancias WHERE id = ?', [$idEstancia])->fetch() ?: responder_error(404);
    foreach (['dias_semana', 'horarios'] as $campo) {
        $datos[$campo] = explode(',', $datos[$campo]);
    }
} elseif ($editarSede && $idSede !== null) {
    $datos = consulta($db, 'SELECT * FROM sedes WHERE id = ?', [$idSede])->fetch() ?: responder_error(404);
}
if ($borrador && $borrador['destino'] === $destino) {
    $datos = $borrador['datos'];
} elseif ($editarSede && $idSede === null) {
    $datos = ['activa' => '1'];
} elseif ($modoEstancia === 'nueva') {
    // Propone los mismos días y horas de la última vez, para no volver a escribirlos.
    $ultima = consulta($db, 'SELECT dias_semana, horarios FROM estancias ORDER BY id DESC LIMIT 1')->fetch();
    $datos = ['sede_id' => (string) $idCiudad] + array_map(static fn (string $lista): array => explode(',', $lista), $ultima ?: []);
}

$titulo = match (true) {
    $editarEstancia => $idEstancia === null ? 'Abrir fechas' : 'Editar fechas',
    $editarSede => $idSede === null ? 'Agregar ciudad' : 'Editar ' . texto($datos['ciudad'] ?? ''),
    default => 'Ciudades',
};
$ver = in_array($_GET['ver'] ?? '', ['ciudades', 'espera'], true) ? $_GET['ver'] : 'fechas';
inicio_panel($titulo, 'lugares', db: $db);
?>
<header class="cabecera-pagina">
    <?php if ($editarEstancia || $editarSede): ?><a class="boton" href="<?= $editarSede ? 'lugares.php?ver=ciudades' : 'lugares.php' ?>">Volver</a><?php endif; ?>
    <h1><?= e($titulo) ?></h1>
    <?php if ($editarEstancia): ?><p>Elige dónde vas a estar y qué días y horas trabajas. Tus clientes solo podrán pedir cita en esos horarios.</p><?php endif; ?>
</header>

<?php if ($editarEstancia):
    $dias = is_array($datos['dias_semana'] ?? null) ? $datos['dias_semana'] : [];
    $horarios = is_array($datos['horarios'] ?? null) ? array_slice($datos['horarios'], 0, 42) : [''];
    $horarios = array_values($horarios ?: ['']);
    ?>
    <?php if (!$sedes): ?>
    <p class="vacio">Primero agrega la ciudad donde vas a tatuar.</p>
    <a class="boton" href="lugares.php?sede=nueva">Agregar ciudad</a>
    <?php else: ?>
    <form method="post" class="formulario formulario-pagina">
        <?php csrf_campo(); ?>
        <label>Ciudad<select name="sede_id" required><?php opciones_sede($sedes, id_valido($datos['sede_id'] ?? null), 'Elige una ciudad'); ?></select></label>
        <p class="grafito">¿No está en la lista? <a href="lugares.php?sede=nueva">Agregar otra ciudad</a></p>
        <div class="pareja">
            <label>Primer día<input name="fecha_inicio" type="date" value="<?= e(texto($datos['fecha_inicio'] ?? '')) ?>" required></label>
            <label>Último día<input name="fecha_fin" type="date" value="<?= e(texto($datos['fecha_fin'] ?? '')) ?>" required></label>
        </div>
        <fieldset>
            <legend>¿Qué días trabajas?</legend>
            <div class="casillas">
                <?php foreach (dias_es() as $numero => $dia): ?>
                <label><input type="checkbox" name="dias_semana[]" value="<?= e($numero) ?>" <?= in_array((string) $numero, $dias, true) ? 'checked' : '' ?>><?= e(ucfirst($dia)) ?></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <button name="accion" value="guardar_estancia" hidden><?= $idEstancia === null ? 'Abrir estas fechas' : 'Guardar cambios' ?></button>
        <fieldset id="horarios" data-horarios>
            <legend>¿A qué horas empiezas una cita?</legend>
            <div class="horarios-lista" data-horarios-lista>
                <?php foreach ($horarios as $indice => $hora): ?>
                    <div class="campo-horario" data-campo-horario>
                        <label>Hora<input name="horarios[]" type="time" value="<?= e(texto($hora)) ?>"></label>
                        <button name="accion" value="<?= e('quitar_hora:' . $indice) ?>" formnovalidate data-quitar-hora>Quitar</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <template data-plantilla-hora>
                <div class="campo-horario" data-campo-horario>
                    <label>Hora<input name="horarios[]" type="time"></label>
                    <button type="button" data-quitar-hora>Quitar</button>
                </div>
            </template>
            <button class="agregar-hora" name="accion" value="agregar_hora" formnovalidate data-agregar-hora>Agregar otra hora</button>
        </fieldset>
        <button class="principal" name="accion" value="guardar_estancia"><?= $idEstancia === null ? 'Abrir estas fechas' : 'Guardar cambios' ?></button>
    </form>
    <?php if ($idEstancia !== null): ?>
    <details class="formulario-pagina quitar">
        <summary>Quitar estas fechas</summary>
        <p>Tus clientes ya no podrán pedir cita en estos días.</p>
        <form method="post">
            <?php csrf_campo(); ?>
            <button class="peligro" name="accion" value="borrar_estancia">Sí, quitar estas fechas</button>
        </form>
    </details>
    <?php endif; endif; ?>

<?php elseif ($editarSede): ?>
    <?php
    $catalogo = catalogo_ciudades();
    $pais = texto($datos['pais'] ?? '');
    $zonaActual = texto($datos['zona_horaria'] ?? '');
    $zonas = zonas_de_pais($pais);
    if ($zonaActual !== '' && !in_array($zonaActual, $zonas, true)) {
        $zonas[] = $zonaActual;
    }
    $nombres = array_column($catalogo['paises'], 0);
    $ahoraMismo = new DateTimeImmutable();
    $horaDe = static function (string $zona) use ($ahoraMismo): string {
        $lugar = str_replace('_', ' ', substr($zona, strrpos($zona, '/') + 1));
        foreach (catalogo_ciudades()['ciudades'] as [$ciudad, , $suya]) {
            if ($suya === $zona) {
                $lugar = $ciudad;
                break;
            }
        }
        try {
            return $ahoraMismo->setTimezone(new DateTimeZone($zona))->format('H:i') . ', como en ' . $lugar;
        } catch (Throwable) {
            return $lugar;
        }
    };
    $porPais = [];
    foreach ($catalogo['paises'] as [$nombre, $suyas]) {
        if (count($suyas) > 1) {
            $porPais[$nombre] = array_map(static fn (string $zona): array => [$zona, $horaDe($zona)], $suyas);
        }
    }
    ?>
    <form method="post" class="formulario formulario-pagina" data-ciudad>
        <?php csrf_campo(); ?>
        <label>¿Qué ciudad es?<input name="ciudad" list="ciudades-conocidas" value="<?= e(texto($datos['ciudad'] ?? '')) ?>" maxlength="100" autocomplete="off" placeholder="Por ejemplo, Milán" required></label>
        <datalist id="ciudades-conocidas">
            <?php foreach ($catalogo['ciudades'] as [$ciudad, $codigo]): ?><option value="<?= e($ciudad) ?>"><?= e($catalogo['paises'][$codigo][0]) ?></option><?php endforeach; ?>
        </datalist>
        <label>País<select name="pais" required>
            <option value="">Elige un país</option>
            <?php if ($pais !== '' && !in_array($pais, $nombres, true)): ?><option selected><?= e($pais) ?></option><?php endif; ?>
            <?php foreach ($nombres as $nombre): ?><option <?= $nombre === $pais ? 'selected' : '' ?>><?= e($nombre) ?></option><?php endforeach; ?>
        </select></label>
        <label data-hora-local <?= count($zonas) > 1 ? '' : 'hidden' ?>>¿Qué hora es allá ahora?<select name="zona_horaria">
            <option value="">Elige la hora</option>
            <?php foreach ($zonas as $zona): ?><option value="<?= e($zona) ?>" <?= $zona === $zonaActual ? 'selected' : '' ?>><?= e($horaDe($zona)) ?></option><?php endforeach; ?>
        </select></label>
        <details <?= $idSede !== null ? 'open' : '' ?>>
            <summary>Más opciones</summary>
            <label>Dirección (opcional)<input name="direccion" value="<?= e(texto($datos['direccion'] ?? '')) ?>" maxlength="255"></label>
            <label>Nombre corto en tu agenda (opcional)<input name="nombre" value="<?= e(texto($datos['nombre'] ?? '')) ?>" maxlength="100"></label>
            <label class="casilla"><input type="checkbox" name="activa" value="1" <?= !empty($datos['activa']) ? 'checked' : '' ?>>Mostrar en mi página</label>
        </details>
        <button class="principal" name="accion" value="guardar_sede"><?= $idSede === null ? 'Agregar ciudad' : 'Guardar cambios' ?></button>
        <script type="application/json" data-catalogo><?= json_encode([
            'ciudades' => array_map(static fn (array $fila): array => [$fila[0], $catalogo['paises'][$fila[1]][0], $fila[2]], $catalogo['ciudades']),
            'zonas' => $porPais,
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
    </form>

<?php else:
    $ahora = new DateTimeImmutable();
    $proximas = [];
    $anteriores = [];
    foreach (estancias($db) as $estancia) {
        if ($estancia['fecha_fin'] >= fecha_local($estancia['zona_horaria'], $ahora)) {
            $proximas[] = $estancia;
        } else {
            $anteriores[] = $estancia;
        }
    }
    // La ciudad donde está ahora, o la que sigue, va destacada; las demás son solo una lista.
    $dibujarEstancias = static function (array $periodos, bool $destacar = false) use ($ahora): void {
        foreach ($periodos as $indice => $estancia):
            $primera = $destacar && $indice === 0;
        ?>
        <div class="renglon-lugar<?= $primera ? ' estancia-actual' : '' ?>">
            <div><?php if ($primera): ?><p><?= $estancia['fecha_inicio'] <= fecha_local($estancia['zona_horaria'], $ahora) ? 'Estás aquí ahora' : 'Tu siguiente ciudad' ?></p><?php endif; ?>
            <strong><?= e($estancia['sede']) ?></strong>
            <p><?= e(periodo_es($estancia['fecha_inicio'], $estancia['fecha_fin'])) ?></p>
            <p class="cuando-trabaja"><?= e(ucfirst(dias_estancia($estancia['dias_semana']))) ?> <span class="horas"><?= e(implode(' ', explode(',', $estancia['horarios']))) ?></span></p></div>
            <a class="boton" href="<?= e(url_panel('lugares.php', ['estancia' => $estancia['id']])) ?>" aria-label="<?= e('Editar fechas en ' . $estancia['ciudad']) ?>">Editar</a>
        </div>
        <?php
        endforeach;
    };
    $espera = [];
    foreach (consulta($db, 'SELECT id, sede_id, nombre, idioma, creado_en FROM espera
        WHERE avisado_en IS NULL ORDER BY creado_en, id') as $contacto) {
        $espera[$contacto['sede_id']][] = $contacto;
    }
    $siguienteEstancia = [];
    $meses = [];
    foreach ($proximas as $estancia) {
        $sede = $estancia['sede_id'];
        if ($estancia['activa'] && isset($espera[$sede]) && !isset($siguienteEstancia[$sede])) {
            $siguienteEstancia[$sede] = estancia_para_avisar($db, $estancia, $ahora, $meses);
        }
    }
    ?>
    <nav class="vistas" aria-label="Partes de Ciudades">
        <?php $enEspera = array_sum(array_map('count', $espera));
        foreach (['fechas' => 'Fechas', 'ciudades' => 'Ciudades', 'espera' => 'Lista de espera' . ($enEspera ? " ($enEspera)" : '')] as $clave => $etiqueta): ?>
        <a href="<?= $clave === 'fechas' ? 'lugares.php' : 'lugares.php?ver=' . $clave ?>" <?= $ver === $clave ? 'aria-current="page"' : '' ?>><?= e($etiqueta) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($ver === 'fechas'): ?>
    <section class="seccion-lugares">
        <div class="cabecera-seccion"><p>Los días que tus clientes pueden pedir cita.</p><a class="principal" href="lugares.php?estancia=nueva">Abrir fechas</a></div>
        <?php if (!$proximas): ?><p class="vacio">Todavía no tienes fechas abiertas. Toca Abrir fechas para que te puedan pedir cita.</p><?php endif; ?>
        <?php $dibujarEstancias($proximas, true); ?>
        <?php if ($anteriores): ?>
        <details><summary>Fechas que ya pasaron</summary>
            <?php $dibujarEstancias(array_reverse($anteriores)); ?>
        </details>
        <?php endif; ?>
    </section>
    <?php elseif ($ver === 'ciudades'): ?>
    <section class="seccion-lugares" id="ciudades">
        <div class="cabecera-seccion"><p>Las ciudades que aparecen en tu página, aunque aún no tengan fechas.</p><a class="principal" href="lugares.php?sede=nueva">Agregar ciudad</a></div>
        <?php if (!$sedes): ?><p class="vacio">Agrega la primera ciudad donde tatúas.</p><?php endif; ?>
        <?php foreach ($sedes as $sede): ?>
        <div class="renglon-lugar">
            <div><strong><?= e($sede['nombre']) ?></strong>
            <p><?= e($sede['nombre'] === $sede['ciudad'] ? $sede['pais'] : $sede['ciudad'] . ', ' . $sede['pais']) ?></p>
            <?php if (!$sede['activa']): ?><p class="grafito">No se muestra en tu página</p><?php endif; ?></div>
            <div class="acciones">
                <?php if ($sede['activa']): ?><a class="boton" href="<?= e(url_panel('lugares.php', ['estancia' => 'nueva', 'ciudad' => $sede['id']])) ?>" aria-label="<?= e('Abrir fechas en ' . $sede['ciudad']) ?>">Abrir fechas</a><?php endif; ?>
                <a class="boton" href="<?= e(url_panel('lugares.php', ['sede' => $sede['id']])) ?>" aria-label="<?= e('Editar ' . $sede['ciudad']) ?>">Editar</a>
            </div>
        </div>
        <?php endforeach; ?>
    </section>
    <?php else: ?>
    <section class="seccion-lugares" id="espera">
        <p>Personas que quieren tatuarse contigo en una ciudad sin fechas libres. Cuando abras fechas ahí, avísales desde aquí.</p>
        <?php if (!$enEspera): ?><p class="vacio">Nadie está en espera por ahora.</p><?php endif; ?>
        <?php foreach ($sedes as $sede):
            $contactos = $espera[$sede['id']] ?? [];
            if (!$contactos) {
                continue;
            }
            $estanciaAviso = $siguienteEstancia[$sede['id']] ?? null;
            ?>
        <section class="espera-sede">
            <h2><?= e($sede['nombre']) ?> (<?= count($contactos) ?>)</h2>
            <?php if (!$estanciaAviso): ?><p class="grafito">Todavía no hay horas libres aquí. <a href="<?= e(url_panel('lugares.php', ['estancia' => 'nueva', 'ciudad' => $sede['id']])) ?>">Abrir fechas</a></p><?php endif; ?>
            <?php foreach ($contactos as $contacto): ?>
            <article class="contacto-espera">
                <div><strong><?= e($contacto['nombre']) ?></strong>
                    <p class="grafito"><?= e(edad_solicitud($contacto['creado_en'], $ahora)) ?></p>
                </div>
                <?php if ($estanciaAviso): ?>
                    <details>
                        <summary class="boton">Avisarle por WhatsApp</summary>
                        <?php editor_whatsapp('espera', (int) $contacto['id'], mensaje_espera($contacto, $estanciaAviso)); ?>
                    </details>
                <?php endif; ?>
                <form method="post" action="lugares.php?ver=espera">
                    <?php csrf_campo(); ?>
                    <input type="hidden" name="espera" value="<?= e($contacto['id']) ?>">
                    <button name="accion" value="avisado">Ya le avisé</button>
                </form>
            </article>
            <?php endforeach; ?>
        </section>
        <?php endforeach; ?>
    </section>
<?php endif; endif; fin_panel();
