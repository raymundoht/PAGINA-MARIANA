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
        post_panel('lugares.php#espera', function () use ($db): string {
            $id = id_valido($_POST['espera'] ?? null) ?? throw new AgendaError('validacion');
            marcar_espera_avisada($db, $id);
            return 'Contacto marcado como avisado.';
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
            flash($idEstancia === null ? 'Creaste la estancia.' : 'Guardaste los cambios de la estancia.');
        } elseif ($idEstancia !== null && $accion === 'borrar_estancia') {
            borrar_estancia($db, $idEstancia);
            flash('Borraste la estancia.');
        } elseif ($editarSede && $accion === 'guardar_sede') {
            $datos = completar_ciudad($datos);
            if ($idSede === null) {
                foreach (sedes($db) as $sede) {
                    if (sin_acentos($sede['ciudad']) === sin_acentos($datos['ciudad'] ?? '') && $sede['pais'] === ($datos['pais'] ?? '')) {
                        flash('Ya tienes ' . $sede['ciudad'] . ' en tu lista.', true);
                        redirigir('lugares.php#ciudades');
                    }
                }
            }
            guardar_sede($db, $datos, $idSede);
            flash($idSede !== null ? 'Guardaste los cambios de ' . texto($datos['ciudad']) . '.'
                : 'Agregaste ' . texto($datos['ciudad']) . '. Tus clientes ya la ven con «Fechas por anunciar».');
            redirigir('lugares.php#ciudades');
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

inicio_panel('Lugares', 'lugares', db: $db);
?>
<header class="cabecera-pagina"><h1>Lugares</h1></header>

<?php if ($editarEstancia):
    $dias = is_array($datos['dias_semana'] ?? null) ? $datos['dias_semana'] : [];
    $horarios = is_array($datos['horarios'] ?? null) ? array_slice($datos['horarios'], 0, 42) : [''];
    $horarios = array_values($horarios ?: ['']);
    ?>
    <a class="boton" href="lugares.php">Volver a lugares</a>
    <h2><?= $idEstancia === null ? 'Nueva estancia' : 'Editar estancia' ?></h2>
    <?php if (!$sedes): ?>
    <p class="vacio">Agrega una ciudad antes de abrir fechas en la agenda.</p>
    <a class="boton" href="lugares.php?sede=nueva">Agregar ciudad</a>
    <?php else: ?>
    <form method="post" class="formulario formulario-pagina">
        <?php csrf_campo(); ?>
        <label>Ciudad<select name="sede_id" required><?php opciones_sede($sedes, id_valido($datos['sede_id'] ?? null), 'Elige una ciudad'); ?></select></label>
        <p class="grafito">¿No está en la lista? <a href="lugares.php?sede=nueva">Agregar otra ciudad</a></p>
        <div class="pareja">
            <label>Inicio<input name="fecha_inicio" type="date" value="<?= e(texto($datos['fecha_inicio'] ?? '')) ?>" required></label>
            <label>Fin<input name="fecha_fin" type="date" value="<?= e(texto($datos['fecha_fin'] ?? '')) ?>" required></label>
        </div>
        <fieldset>
            <legend>Días de la semana</legend>
            <div class="casillas">
                <?php foreach (dias_es() as $numero => $dia): ?>
                <label><input type="checkbox" name="dias_semana[]" value="<?= e($numero) ?>" <?= in_array((string) $numero, $dias, true) ? 'checked' : '' ?>><?= e(ucfirst($dia)) ?></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <button name="accion" value="guardar_estancia" hidden>Guardar estancia</button>
        <fieldset id="horarios" data-horarios>
            <legend>Horarios</legend>
            <div class="horarios-lista" data-horarios-lista>
                <?php foreach ($horarios as $indice => $hora): ?>
                    <div class="campo-horario" data-campo-horario>
                        <label>Hora<input name="horarios[]" type="time" value="<?= e(texto($hora)) ?>"></label>
                        <button name="accion" value="<?= e('quitar_hora:' . $indice) ?>" formnovalidate data-quitar-hora>Quitar hora</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <template data-plantilla-hora>
                <div class="campo-horario" data-campo-horario>
                    <label>Hora<input name="horarios[]" type="time"></label>
                    <button type="button" data-quitar-hora>Quitar hora</button>
                </div>
            </template>
            <button class="agregar-hora" name="accion" value="agregar_hora" formnovalidate data-agregar-hora>Añadir hora</button>
        </fieldset>
        <button class="principal" name="accion" value="guardar_estancia">Guardar estancia</button>
    </form>
    <?php if ($idEstancia !== null): ?>
    <details class="formulario-pagina aviso">
        <summary>Borrar estancia</summary>
        <p>La estancia dejará de abrir fechas en la agenda.</p>
        <form method="post">
            <?php csrf_campo(); ?>
            <button name="accion" value="borrar_estancia">Sí, borrar estancia</button>
        </form>
    </details>
    <?php endif; endif; ?>

<?php elseif ($editarSede): ?>
    <a class="boton" href="lugares.php">Volver a lugares</a>
    <h2><?= $idSede === null ? 'Agregar ciudad' : 'Editar ' . e($datos['ciudad'] ?? '') ?></h2>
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
    $dibujarEstancias = static function (array $periodos): void {
        foreach ($periodos as $estancia):
        ?>
        <div class="renglon-lugar">
            <div><strong><?= e($estancia['sede']) ?></strong>
            <p><?= e(periodo_es($estancia['fecha_inicio'], $estancia['fecha_fin'])) ?></p>
            <p><?= e(dias_estancia($estancia['dias_semana'])) ?> <span class="horas"><?= e(implode(' ', explode(',', $estancia['horarios']))) ?></span></p></div>
            <a class="boton" href="<?= e(url_panel('lugares.php', ['estancia' => $estancia['id']])) ?>">Editar estancia</a>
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
    <section class="seccion-lugares">
        <div class="cabecera-seccion"><h2>Estancias próximas</h2><a class="principal" href="lugares.php?estancia=nueva">Crear estancia</a></div>
        <?php if (!$proximas): ?><p class="vacio">Crea una estancia para abrir días y horas en la agenda.</p><?php endif; ?>
        <?php $dibujarEstancias($proximas); ?>
        <?php if ($anteriores): ?>
        <details><summary>Estancias anteriores</summary>
            <?php $dibujarEstancias(array_reverse($anteriores)); ?>
        </details>
        <?php endif; ?>
    </section>
    <section class="seccion-lugares" id="ciudades">
        <div class="cabecera-seccion"><h2>Ciudades</h2><a class="principal" href="lugares.php?sede=nueva">Agregar ciudad</a></div>
        <?php if (!$sedes): ?><p class="vacio">Agrega la primera ciudad donde tatúas.</p><?php endif; ?>
        <?php foreach ($sedes as $sede): ?>
        <div class="renglon-lugar">
            <div><strong><?= e($sede['nombre']) ?></strong>
            <p><?= e($sede['nombre'] === $sede['ciudad'] ? $sede['pais'] : $sede['ciudad'] . ', ' . $sede['pais']) ?></p>
            <?php if (!$sede['activa']): ?><p class="grafito">No se muestra en tu página</p><?php endif; ?></div>
            <div class="acciones">
                <?php if ($sede['activa']): ?><a class="boton" href="<?= e(url_panel('lugares.php', ['estancia' => 'nueva', 'ciudad' => $sede['id']])) ?>" aria-label="<?= e('Poner fechas en ' . $sede['ciudad']) ?>">Poner fechas</a><?php endif; ?>
                <a class="boton" href="<?= e(url_panel('lugares.php', ['sede' => $sede['id']])) ?>" aria-label="<?= e('Editar ' . $sede['ciudad']) ?>">Editar</a>
            </div>
        </div>
        <?php endforeach; ?>
    </section>
    <section class="seccion-lugares" id="espera">
        <h2>Lista de espera</h2>
        <?php if (!$sedes): ?><p class="vacio">Aún no hay ciudades.</p><?php endif; ?>
        <?php foreach ($sedes as $sede):
            $contactos = $espera[$sede['id']] ?? [];
            $estanciaAviso = $siguienteEstancia[$sede['id']] ?? null;
            ?>
        <section class="espera-sede">
            <h3><?= e($sede['nombre']) ?> (<?= count($contactos) ?>)</h3>
            <?php if (!$contactos): ?><p class="grafito">Sin contactos por avisar.</p><?php endif; ?>
            <?php if ($contactos && !$estanciaAviso): ?><p class="grafito">Aún no hay turnos libres para avisar.</p><?php endif; ?>
            <?php foreach ($contactos as $contacto): ?>
            <article class="contacto-espera">
                <div><strong><?= e($contacto['nombre']) ?></strong>
                    <p class="grafito"><?= e(edad_solicitud($contacto['creado_en'], $ahora)) ?></p>
                </div>
                <?php if ($estanciaAviso): ?>
                    <details>
                        <summary class="boton">WhatsApp</summary>
                        <?php editor_whatsapp('espera', (int) $contacto['id'], mensaje_espera($contacto, $estanciaAviso)); ?>
                    </details>
                <?php endif; ?>
                <form method="post" action="lugares.php#espera">
                    <?php csrf_campo(); ?>
                    <input type="hidden" name="espera" value="<?= e($contacto['id']) ?>">
                    <button name="accion" value="avisado">Marcar como avisado</button>
                </form>
            </article>
            <?php endforeach; ?>
        </section>
        <?php endforeach; ?>
    </section>
<?php endif; fin_panel();
