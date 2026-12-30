<?php
declare(strict_types=1);

require __DIR__ . '/../app/panel.php';
require __DIR__ . '/../app/avisos.php';

usuario_panel();
$metodo = metodo_panel();
$db = db_panel();

if ($metodo === 'POST') {
    $accion = texto($_POST['accion'] ?? '');
    if ($accion === 'cerrar_otros') {
        post_panel('avisos.php', function () use ($db): string {
            consulta($db, 'DELETE FROM dispositivos WHERE usuario_id = ? AND id <> ?', [$_SESSION['usuario_id'], $_SESSION['dispositivo'] ?? 0]);
            renovar_llave($db, $_SESSION['usuario_id']);
            return 'Cerraste la agenda en los demás dispositivos. Tu link personal cambió: el anterior ya no sirve.';
        });
    }
    // Estas acciones las pide la pantalla con JavaScript.
    $codigo = 200;
    $respuesta = ['ok' => true];
    try {
        if (!csrf_valido($_POST['csrf'] ?? null)) {
            throw new AgendaError('validacion');
        }
        if ($accion === 'activar') {
            $dispositivo = $_SESSION['dispositivo'] ?? recordar_dispositivo($db);
            guardar_suscripcion($db, $dispositivo, json_decode(texto($_POST['suscripcion'] ?? ''), true));
        }
        if ($accion === 'activar' || $accion === 'probar') {
            $respuesta['ok'] = isset($_SESSION['dispositivo']) && mandar_aviso($db, [
                'titulo' => 'Tus avisos ya funcionan', 'texto' => 'Así te vamos a avisar cuando alguien te pida una cita.', 'url' => 'index.php',
            ], $_SESSION['dispositivo']) > 0;
        } elseif ($accion === 'desactivar') {
            consulta($db, 'DELETE FROM suscripciones WHERE dispositivo_id = ?', [$_SESSION['dispositivo'] ?? 0]);
        } else {
            throw new AgendaError('validacion');
        }
    } catch (AgendaError) {
        [$codigo, $respuesta] = [422, ['ok' => false]];
    } catch (Throwable $error) {
        error_log('Error al configurar los avisos: ' . $error::class);
        [$codigo, $respuesta] = [500, ['ok' => false]];
    }
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($respuesta);
    exit;
}

$otros = (int) consulta($db, 'SELECT COUNT(*) FROM dispositivos WHERE usuario_id = ? AND id <> ? AND expira_en > UTC_TIMESTAMP()',
    [$_SESSION['usuario_id'], $_SESSION['dispositivo'] ?? 0])->fetchColumn();
inicio_panel('Ajustes', 'avisos', db: $db);
?>
<header class="cabecera-pagina"><h1>Ajustes</h1></header>
<div class="avisos-pagina" data-avisos="<?= e(b64url(clave_publica_cruda(clave_avisos($db)))) ?>">
    <?php csrf_campo(); ?>
    <section class="tarjeta-avisos instalar" data-instalar>
        <h2>Ten tu agenda como app</h2>
        <p>Se instala una sola vez y queda en tu pantalla de inicio, junto a tus otras apps.</p>
        <button type="button" class="principal" data-instalar-app hidden>Instalar la app</button>
        <ol class="pasos-app" data-pasos="safari">
            <li>Toca <strong>Compartir</strong> <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V3.5M8 7l4-3.5L16 7M7 10.5H5v10h14v-10h-2"/></svg>. Si no lo ves, está dentro del botón de los tres puntos.</li>
            <li>Baja un poco y elige <strong>Agregar a inicio</strong>.</li>
            <li>Toca <strong>Agregar</strong>. Desde ahora abres tu agenda con el ícono de la sillita, sin link ni contraseña.</li>
        </ol>
        <ol class="pasos-app" data-pasos="chrome" hidden>
            <li>Toca <strong>Compartir</strong> <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V3.5M8 7l4-3.5L16 7M7 10.5H5v10h14v-10h-2"/></svg>, junto a la dirección de la página.</li>
            <li>Baja un poco y elige <strong>Agregar a inicio</strong>. Si no aparece, toca <strong>Más</strong>.</li>
            <li>Toca <strong>Agregar</strong>. Desde ahora abres tu agenda con el ícono de la sillita, sin link ni contraseña.</li>
        </ol>
        <ol class="pasos-app" data-pasos="android" hidden>
            <li>Toca los <strong>tres puntos</strong>, arriba a la derecha.</li>
            <li>Elige <strong>Agregar a pantalla principal</strong> y luego <strong>Instalar</strong>.</li>
            <li>Desde ahora abres tu agenda con el ícono de la sillita, sin link ni contraseña.</li>
        </ol>
        <p data-pasos="dentro" hidden>Abriste la agenda dentro de otra app y desde ahí no se puede instalar. Toca los tres puntos y elige <strong>Abrir en el navegador</strong>.</p>
        <p data-pasos="computadora" hidden>Para tenerla en tu celular, <a href="#link-personal">muestra tu código QR</a> y escanéalo con la cámara.</p>
    </section>
    <section class="tarjeta-avisos" data-activar>
        <h2>Avisos de citas nuevas</h2>
        <p data-estado-avisos role="status">Te llega un aviso al teléfono cuando alguien te pide una cita, aunque tengas la app cerrada.</p>
        <div class="acciones">
            <button type="button" class="principal" data-accion-avisos="activar" hidden>Activar avisos</button>
            <button type="button" data-accion-avisos="probar" hidden>Mandar uno de prueba</button>
            <button type="button" data-accion-avisos="desactivar" hidden>Desactivar en este dispositivo</button>
        </div>
    </section>
    <section class="tarjeta-avisos">
        <h2>Apariencia</h2>
        <fieldset class="elegir-tema">
            <legend class="oculto">Tema de la agenda</legend>
            <label><input type="radio" name="tema" value="claro"><span>Claro</span></label>
            <label><input type="radio" name="tema" value="oscuro"><span>Oscuro</span></label>
            <label><input type="radio" name="tema" value="auto" checked><span>Automático</span></label>
        </fieldset>
        <p class="grafito">Automático usa el mismo tema que tu teléfono.</p>
    </section>
    <section class="tarjeta-avisos ayuda" id="ayuda">
        <h2>¿Cómo se usa?</h2>
        <details><summary>Me pidieron una cita</summary><p>Aparece en <a href="index.php">Citas</a>, en Por responder. Ahí ves la foto y la idea. Toca Aceptar, elige cuánto tiempo necesitas y avísale por WhatsApp.</p></details>
        <details><summary>Voy a tatuar en otra ciudad</summary><p>Entra a <a href="lugares.php">Ciudades</a> y toca Abrir fechas. Elige la ciudad, los días y las horas. En ese momento ya te pueden pedir cita.</p></details>
        <details><summary>Quiero descansar o tomar vacaciones</summary><p>En <a href="calendario.php">Calendario</a> toca Poner vacaciones. Si es un solo día, toca ese día y luego Cerrar este día.</p></details>
        <details><summary>Quedé con alguien por mensaje</summary><p>Guárdala tú en <a href="nueva.php">Nueva cita</a>, así esa hora ya no le sale libre a nadie más.</p></details>
        <details><summary>Alguien quiere cambiar su fecha</summary><p>Abre su cita y toca Cambiar fecha. Te muestra solo las horas que tienes libres.</p></details>
    </section>
    <section class="tarjeta-avisos" id="link-personal">
        <h2>Tu link personal</h2>
        <p>Para entrar desde otro teléfono, abre el código QR aquí y escanéalo con la cámara. Quien tenga tu código o tu link puede ver tu agenda, así que no lo compartas.</p>
        <div class="acciones"><button type="button" data-ver-qr aria-expanded="false">Mostrar código QR</button><button type="button" data-copiar-link="<?= e(url_panel('entrar.php', ['llave' => llave_de($db, $_SESSION['usuario_id'])])) ?>">Copiar mi link</button></div>
        <p data-link-copiado role="status"></p>
        <div class="codigo-qr" data-qr hidden></div>
    </section>
    <section class="tarjeta-avisos">
        <h2>Dispositivos</h2>
        <p>La agenda está abierta en este dispositivo<?= $otros === 0 ? '' : ($otros === 1 ? ' y en otro más' : ' y en otros ' . e($otros)) ?>. Si pierdes un teléfono o alguien ve tu link, ciérrala en los demás: tu link cambia y el anterior deja de servir.</p>
        <div class="acciones">
            <form method="post"><?php csrf_campo(); ?><button name="accion" value="cerrar_otros">Cerrar sesión en los demás</button></form>
            <form method="post" action="salir.php"><?php csrf_campo(); ?><button class="peligro">Cerrar sesión en este</button></form>
        </div>
    </section>
</div>
<script src="../assets/panel/qr.js?v=<?= filemtime(__DIR__ . '/../assets/panel/qr.js') ?>" defer></script>
<?php fin_panel();
