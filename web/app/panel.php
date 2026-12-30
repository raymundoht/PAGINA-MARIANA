<?php
declare(strict_types=1);

require_once __DIR__ . '/agenda.php';
require_once __DIR__ . '/seguridad.php';

function usuario_panel(bool $paraFoto = false): void
{
    iniciar_sesion_privada();
    $db = db_panel();
    if (isset($_SESSION['usuario_id']) && !dispositivo_vigente($db)) {
        $_SESSION = []; // Se cerró desde otro dispositivo.
    }
    if (!isset($_SESSION['usuario_id']) && !reanudar_sesion($db)) {
        if ($paraFoto) {
            responder_error(404);
        }
        redirigir('entrar.php');
    }
}

function db_panel(): PDO
{
    static $db;
    try {
        return $db ??= conectar(configuracion()['db']);
    } catch (Throwable $error) {
        error_log('No se pudo abrir la base de la agenda.');
        responder_error(503);
    }
}

function metodo_panel(string $permitidos = 'GET, POST'): string
{
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($metodo, explode(', ', $permitidos), true)) {
        header('Allow: ' . $permitidos);
        responder_error(405);
    }
    return $metodo;
}

function csrf_panel(string $destino): void
{
    if (!csrf_valido($_POST['csrf'] ?? null)) {
        flash('El formulario caducó. Vuelve a intentarlo.', true);
        redirigir($destino);
    }
}

function csrf_campo(): void
{
    echo '<input type="hidden" name="csrf" value="' . e(token_csrf()) . '">';
}

function url_panel(string $pagina, array $query = []): string
{
    return $pagina . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
}

function mensaje_agenda(AgendaError $error): string
{
    return match ($error->getMessage()) {
        'ocupado' => $error->conflicto
            ? 'Se cruza con la cita de ' . $error->conflicto['nombre'] . ' a las ' . $error->conflicto['hora'] . '.'
            : 'Esa hora ya no está disponible. Elige otra fecha u hora.',
        'traslape' => 'Ya tienes fechas abiertas que se cruzan con esas. Ajusta el primer día o el último.',
        'citas_fuera' => $error->cantidad === 1
            ? 'Tienes 1 cita que quedaría fuera de estas fechas. Primero cámbiala de fecha o cancélala.'
            : 'Tienes ' . $error->cantidad . ' citas que quedarían fuera de estas fechas. Primero cámbialas de fecha o cancélalas.',
        'no_encontrado' => 'El registro ya no está disponible.',
        'estado_cambiado' => 'La cita ya cambió de estado. Revisa las acciones disponibles.',
        'zona_citas' => 'El cambio de zona horaria afectaría citas ya guardadas. Revisa esas citas primero.',
        'validacion' => aviso_campos($error->campos),
        default => 'No se pudo guardar el cambio. Vuelve a intentarlo.',
    };
}

function aviso_campos(array $campos): string
{
    $etiquetas = [
        'sede_id' => 'ciudad', 'fecha' => 'fecha', 'hora' => 'hora', 'nombre' => 'nombre',
        'telefono' => 'teléfono', 'instagram' => 'Instagram', 'idea' => 'idea', 'zona_cuerpo' => 'zona del cuerpo',
        'tamano' => 'tamaño', 'tipo' => 'tipo de tatuaje', 'diseno' => 'diseño', 'duracion' => 'duración',
        'fotos' => 'fotos', 'idioma' => 'idioma', 'notas' => 'notas privadas', 'ciudad' => 'ciudad', 'pais' => 'país',
        'direccion' => 'dirección', 'zona_horaria' => '¿Qué hora es allá ahora?', 'fecha_inicio' => 'fecha de inicio',
        'fecha_fin' => 'fecha de fin', 'dias_semana' => 'días de la semana', 'horarios' => 'horarios', 'motivo' => 'motivo',
    ];
    $mensajes = [];
    foreach ($campos as $campo => $codigo) {
        $etiqueta = $etiquetas[$campo] ?? $campo;
        $mensajes[] = match ($codigo) {
            'requerido' => 'Completa el campo «' . $etiqueta . '».',
            'muy_largo' => 'Acorta el campo «' . $etiqueta . '».',
            default => 'Revisa el campo «' . $etiqueta . '».',
        };
    }
    return $mensajes ? implode(' ', $mensajes) : 'Revisa los datos del formulario.';
}

function post_panel(string $destino, callable $accion): never
{
    csrf_panel($destino);
    try {
        flash($accion());
    } catch (AgendaError $error) {
        flash(mensaje_agenda($error), true);
    } catch (Throwable $error) {
        error_log('Error al guardar en el panel: ' . $error::class);
        flash('No se pudo guardar el cambio. Vuelve a intentarlo.', true);
    }
    redirigir($destino);
}

function meses_es(): array
{
    return [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
}

function dias_es(): array
{
    return [1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
}

function fecha_es(string $fecha, bool $conDia = false, bool $conAnio = false): string
{
    $dia = new DateTimeImmutable($fecha, new DateTimeZone('UTC'));
    return ($conDia ? dias_es()[(int) $dia->format('N')] . ' ' : '')
        . $dia->format('j') . ' de ' . meses_es()[(int) $dia->format('n')] . ($conAnio ? ' de ' . $dia->format('Y') : '');
}

function periodo_es(string $inicio, string $fin, bool $conAnio = true): string
{
    $cambiaAnio = substr($inicio, 0, 4) !== substr($fin, 0, 4);
    if ($inicio === $fin) {
        return 'El ' . fecha_es($inicio, conAnio: $conAnio);
    }
    $primera = substr($inicio, 0, 7) === substr($fin, 0, 7) ? (string) (int) substr($inicio, 8, 2)
        : fecha_es($inicio, conAnio: $cambiaAnio);
    return 'Del ' . $primera . ' al ' . fecha_es($fin, conAnio: $conAnio || $cambiaAnio);
}

function dias_estancia(string $dias): string
{
    $indices = array_map('intval', explode(',', $dias));
    if (count($indices) > 2 && $indices === range($indices[0], $indices[count($indices) - 1])) {
        return dias_es()[$indices[0]] . ' a ' . dias_es()[$indices[count($indices) - 1]];
    }
    return implode(', ', array_map(static fn (int $dia): string => dias_es()[$dia], $indices));
}

function estado_etiqueta(string $estado): string
{
    return match ($estado) {
        'pendiente' => 'Por responder',
        'confirmada' => 'Confirmada',
        'realizada' => 'Realizada',
        'cancelada' => 'Cancelada',
    };
}

function resumen(string $texto): string
{
    $frase = preg_replace('/\s+/u', ' ', trim($texto)) ?? '';
    return preg_match('/\A(.{90})./u', $frase, $partes) ? rtrim($partes[1]) . '…' : $frase;
}

function dia_cita(array $cita, DateTimeImmutable $ahora): string
{
    $local = $ahora->setTimezone(new DateTimeZone($cita['zona_horaria']));
    return match ($cita['fecha']) {
        $local->format('Y-m-d') => 'Hoy',
        $local->modify('+1 day')->format('Y-m-d') => 'Mañana',
        // El año solo hace falta en lo pasado de otro año o en lo muy lejano.
        default => fecha_es($cita['fecha'], true, $cita['fecha'] < $local->format('Y-01-01') || $cita['fecha'] > $local->modify('+9 months')->format('Y-m-d')),
    };
}

function horas_cita(array $cita): string
{
    $inicio = fecha_turno($cita['fecha'], $cita['hora'], $cita['zona_horaria']);
    if ($inicio === null) {
        return $cita['hora'];
    }
    $fin = $inicio->setTimestamp($inicio->getTimestamp() + (int) $cita['duracion'] * 60);
    return $cita['hora'] . ' a ' . $fin->format('H:i')
        . ($fin->format('Y-m-d') === $cita['fecha'] ? '' : ' del ' . fecha_es($fin->format('Y-m-d')));
}

function edad_solicitud(string $creado, DateTimeImmutable $ahora, bool $pendiente = false): string
{
    $horas = max(0, intdiv($ahora->getTimestamp() - (new DateTimeImmutable($creado, new DateTimeZone('UTC')))->getTimestamp(), 3600));
    if ($horas === 0) {
        return 'Hace menos de 1 h';
    }
    if ($horas < 24) {
        return "Hace $horas h";
    }
    $dias = intdiv($horas, 24);
    $plazo = $dias === 1 ? '1 día' : "$dias días";
    return $pendiente && $horas >= 72 ? "Lleva $plazo esperando" : "Hace $plazo";
}

function tamanos_panel(): array
{
    return ['chico' => 'Hasta 5 cm', 'mediano' => 'De 5 a 12 cm', 'grande' => 'Más de 12 cm', 'nose' => 'Tamaño por definir'];
}

function tipos_panel(): array
{
    return ['propia' => 'Idea propia', 'flash' => 'Flash', 'coverup' => 'Cover-up'];
}

function tipo_cita(array $cita): string
{
    return $cita['diseno'] ? 'Diseño suyo, el de la imagen' : tipos_panel()[$cita['tipo']];
}

function foto_flash(array $cita): ?string
{
    $clave = $cita['diseno'];
    return isset(disenos_flash()[$clave ?? '']) ? '../fotos/disenos/' . rawurlencode($clave) . '.webp' : null;
}

function logotipo(): string
{
    return file_get_contents(__DIR__ . '/../assets/panel/logotipo.svg');
}

function inicio_panel(string $titulo, string $seccion = '', bool $conNav = true, ?PDO $db = null): void
{
    $aviso = tomar_flash();
    $pendientes = $db ? (int) consulta($db, "SELECT COUNT(*) FROM citas WHERE estado = 'pendiente'")->fetchColumn() : 0;
    ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#F3F4F5">
<title><?= e($titulo) ?> | Agenda Mariana Sketch</title>
<meta name="apple-mobile-web-app-title" content="Agenda">
<link rel="manifest" href="<?= $conNav ? e(url_panel('manifest.php', ['llave' => llave_de(db_panel(), $_SESSION['usuario_id'])])) : 'manifest.webmanifest' ?>">
<link rel="apple-touch-icon" href="../assets/panel/logo-180.png">
<script src="../assets/panel/tema.js?v=<?= filemtime(__DIR__ . '/../assets/panel/tema.js') ?>"></script>
<link rel="stylesheet" href="../assets/panel/panel.css?v=<?= filemtime(__DIR__ . '/../assets/panel/panel.css') ?>">
<script src="../assets/panel/panel.js?v=<?= filemtime(__DIR__ . '/../assets/panel/panel.js') ?>" defer></script>
</head>
<body class="<?= $conNav ? 'pagina-panel' : 'pagina-acceso' ?>">
<?php if ($conNav): ?>
<a class="salto" href="#contenido">Ir al contenido</a>
<nav class="barra" aria-label="Agenda">
    <a class="marca" href="index.php"><?= logotipo() ?></a>
    <a href="index.php" <?= $seccion === 'citas' ? 'aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h10"/></svg><span>Citas</span><?php if ($pendientes > 0): ?><b class="globo"><?= e($pendientes) ?><i class="oculto"> por responder</i></b><?php endif; ?></a>
    <a href="calendario.php" <?= $seccion === 'calendario' ? 'aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 6h14v14H5zM5 10.5h14M9 3.5V7M15 3.5V7"/></svg><span>Calendario</span></a>
    <a href="lugares.php" <?= $seccion === 'lugares' ? 'aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-6.5-6-6.5-11a6.5 6.5 0 0 1 13 0c0 5-6.5 11-6.5 11zM12 12.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4z"/></svg><span>Ciudades</span></a>
    <a href="nueva.php" class="principal" <?= $seccion === 'nueva' ? 'aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><span>Nueva cita</span></a>
    <button type="button" class="solo-lateral cambiar-tema" data-cambiar-tema><svg viewBox="0 0 24 24" aria-hidden="true"><path class="luna" d="M19.5 14.5A8 8 0 0 1 9.5 4.5a8 8 0 1 0 10 10z"/><path class="sol" d="M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M18.7 5.3l-1.4 1.4M6.7 17.3l-1.4 1.4"/></svg><span>Tema oscuro</span></button>
    <a href="avisos.php" class="solo-lateral" <?= $seccion === 'avisos' ? 'aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h9M17 7h3M4 17h3M11 17h9M15 9.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4zM9 19.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4z"/></svg><span>Ajustes</span></a>
</nav>
<?php endif; ?>
<main id="contenido" class="<?= $conNav ? 'contenido' : 'acceso' ?>">
<?php if ($conNav): ?>
<div class="encabezado">
<a class="marca-movil" href="index.php"><?= logotipo() ?></a>
<div class="utiles">
    <button type="button" class="cambiar-tema" data-cambiar-tema aria-label="Cambiar tema"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="luna" d="M19.5 14.5A8 8 0 0 1 9.5 4.5a8 8 0 1 0 10 10z"/><path class="sol" d="M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M18.7 5.3l-1.4 1.4M6.7 17.3l-1.4 1.4"/></svg></button>
    <a href="avisos.php" aria-label="Ajustes" <?= $seccion === 'avisos' ? 'aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h9M17 7h3M4 17h3M11 17h9M15 9.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4zM9 19.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4z"/></svg></a>
</div>
</div>
<?php endif; ?>
<?php if ($aviso): ?>
    <p class="aviso<?= $aviso['error'] ? ' aviso-error' : '' ?>" role="<?= $aviso['error'] ? 'alert' : 'status' ?>"><?= e($aviso['mensaje']) ?></p>
<?php endif;
}

function fin_panel(): void
{
    ?>
</main>
</body>
</html>
<?php
}

function opciones_sede(array $sedes, ?int $seleccion, string $vacio = ''): void
{
    if ($vacio !== '') {
        echo '<option value="">' . e($vacio) . '</option>';
    }
    foreach ($sedes as $sede) {
        $nombre = $sede['nombre'] . ($sede['activa'] ? '' : ' (inactiva)');
        echo '<option value="' . e($sede['id']) . '"' . ((int) $sede['id'] === $seleccion ? ' selected' : '') . '>'
            . e($nombre) . '</option>';
    }
}

function renglon_cita(array $cita, array $filtros = []): void
{
    $id = (int) $cita['id'];
    ?>
    <a class="renglon-cita" href="<?= e(url_panel('index.php', $filtros + ['cita' => $id])) ?>">
        <time class="hora" datetime="<?= e($cita['hora']) ?>"><?= e($cita['hora']) ?></time>
        <span class="datos-renglon"><strong><?= e($cita['nombre']) ?></strong>
        <span><?= e(resumen($cita['idea'])) ?></span><span class="grafito"><?= e($cita['sede']) ?></span></span>
        <span class="estado estado-<?= e($cita['estado']) ?>"><?= e(estado_etiqueta($cita['estado'])) ?></span>
    </a>
    <?php
}
