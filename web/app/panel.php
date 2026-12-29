<?php
declare(strict_types=1);

require_once __DIR__ . '/agenda.php';
require_once __DIR__ . '/seguridad.php';

function usuario_panel(bool $paraFoto = false): void
{
    iniciar_sesion_privada();
    if (!isset($_SESSION['usuario_id'])) {
        if ($paraFoto) {
            responder_error(404);
        }
        redirigir('entrar.php');
    }
}

function db_panel(): PDO
{
    try {
        return conectar(configuracion()['db']);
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
        'ocupado' => 'Ese turno ya no está disponible. Elige otra fecha u hora.',
        'traslape' => 'Ya tienes una estancia que coincide con esas fechas. Ajusta el inicio o el fin.',
        'citas_fuera' => $error->cantidad === 1
            ? 'Este cambio dejaría 1 cita fuera de la estancia. Reagenda o cancela esa cita primero.'
            : 'Este cambio dejaría ' . $error->cantidad . ' citas fuera de la estancia. Reagenda o cancela esas citas primero.',
        'no_encontrado' => 'El registro ya no está disponible.',
        'validacion' => aviso_campos($error->campos),
        default => 'No se pudo guardar el cambio. Vuelve a intentarlo.',
    };
}

function aviso_campos(array $campos): string
{
    $etiquetas = [
        'sede_id' => 'sede', 'fecha' => 'fecha', 'hora' => 'hora', 'nombre' => 'nombre',
        'telefono' => 'teléfono', 'instagram' => 'Instagram', 'idea' => 'idea', 'zona_cuerpo' => 'zona del cuerpo',
        'tamano' => 'tamaño', 'idioma' => 'idioma', 'notas' => 'notas privadas', 'ciudad' => 'ciudad', 'pais' => 'país',
        'direccion' => 'dirección', 'zona_horaria' => 'zona horaria', 'fecha_inicio' => 'fecha de inicio',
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

function periodo_es(string $inicio, string $fin): string
{
    if ($inicio === $fin) {
        return 'El ' . fecha_es($inicio, conAnio: true);
    }
    $primera = substr($inicio, 0, 7) === substr($fin, 0, 7) ? (string) (int) substr($inicio, 8, 2)
        : fecha_es($inicio, conAnio: substr($inicio, 0, 4) !== substr($fin, 0, 4));
    return 'Del ' . $primera . ' al ' . fecha_es($fin, conAnio: true);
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
        'pendiente' => 'Pendiente',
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

function whatsapp(array $cita): string
{
    ['nombre' => $nombre, 'hora' => $hora, 'ciudad' => $ciudad, 'fecha' => $fecha] = $cita;
    $momento = new DateTimeImmutable($fecha, new DateTimeZone('UTC'));
    $mesesFr = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $fechaFr = $momento->format('j') . ' ' . $mesesFr[(int) $momento->format('n')] . ' ' . $momento->format('Y');
    $mensaje = match ($cita['idioma']) {
        'en' => "Hi $nombre! This is Mariana. I'm writing about your tattoo appointment in $ciudad on " . $momento->format('F j, Y') . " at $hora.",
        'fr' => "Bonjour $nombre ! C’est Mariana. Je vous écris au sujet de votre rendez-vous de tatouage à $ciudad le $fechaFr à $hora.",
        default => "¡Hola, $nombre! Soy Mariana. Te escribo por tu cita de tatuaje en $ciudad el " . fecha_es($fecha, conAnio: true) . " a las $hora.",
    };
    return 'https://wa.me/' . preg_replace('/[^0-9]/', '', $cita['telefono']) . '?text=' . rawurlencode($mensaje);
}

function inicio_panel(string $titulo, string $seccion = '', bool $conNav = true): void
{
    $aviso = tomar_flash();
    ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#F3F3F1">
<title><?= e($titulo) ?> | Agenda Mariana</title>
<link rel="manifest" href="manifest.webmanifest">
<link rel="apple-touch-icon" href="../assets/panel/icono-192.png">
<link rel="stylesheet" href="../assets/panel/panel.css">
<script src="../assets/panel/panel.js" defer></script>
</head>
<body class="<?= $conNav ? 'pagina-panel' : 'pagina-acceso' ?>">
<?php if ($conNav): ?>
<a class="salto" href="#contenido">Ir al contenido</a>
<nav class="barra" aria-label="Agenda">
    <span class="marca">Agenda Mariana</span>
    <a href="index.php" <?= $seccion === 'citas' ? 'aria-current="page"' : '' ?>>Citas</a>
    <a href="calendario.php" <?= $seccion === 'calendario' ? 'aria-current="page"' : '' ?>>Calendario</a>
    <a href="lugares.php" <?= $seccion === 'lugares' ? 'aria-current="page"' : '' ?>>Lugares</a>
    <a href="nueva.php" class="principal" <?= $seccion === 'nueva' ? 'aria-current="page"' : '' ?>>Nueva cita</a>
    <form class="salir-barra" action="salir.php" method="post"><?php csrf_campo(); ?><button class="texto-boton">Cerrar sesión</button></form>
</nav>
<?php endif; ?>
<main id="contenido" class="<?= $conNav ? 'contenido' : 'acceso' ?>">
<?php if ($aviso): ?>
    <p class="aviso<?= $aviso['error'] ? ' aviso-error' : '' ?>" role="<?= $aviso['error'] ? 'alert' : 'status' ?>"><?= e($aviso['mensaje']) ?></p>
<?php endif;
}

function fin_panel(bool $conNav = true): void
{
    if ($conNav): ?>
    <form class="salir-movil" action="salir.php" method="post"><?php csrf_campo(); ?><button class="texto-boton">Cerrar sesión</button></form>
    <?php endif; ?>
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

function renglon_cita(array $cita, array $filtros = [], ?int $seleccion = null, bool $conFecha = false): void
{
    $id = (int) $cita['id'];
    ?>
    <a class="renglon-cita" href="<?= e(url_panel('index.php', $filtros + ['cita' => $id])) ?>" <?= $seleccion === $id ? 'aria-current="true"' : '' ?>>
        <time class="hora" datetime="<?= e($cita['hora']) ?>"><?= e($cita['hora']) ?></time>
        <span class="datos-renglon"><strong><?= e($cita['nombre']) ?></strong>
        <span><?= e(resumen($cita['idea'])) ?></span><span class="grafito"><?= e($cita['sede']) ?></span>
        <?php if ($conFecha): ?><span class="grafito"><?= e(fecha_es($cita['fecha'], true, true)) ?></span><?php endif; ?></span>
        <span class="estado estado-<?= e($cita['estado']) ?>"><?= e(estado_etiqueta($cita['estado'])) ?></span>
    </a>
    <?php
}
