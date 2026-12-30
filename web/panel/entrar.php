<?php
declare(strict_types=1);

require __DIR__ . '/../app/panel.php';

iniciar_sesion_privada();
$db = db_panel();
if (isset($_SESSION['usuario_id']) ? dispositivo_vigente($db) : reanudar_sesion($db)) {
    redirigir('index.php');
}
if (metodo_panel() === 'POST') {
    csrf_panel('entrar.php');
    try {
        $id = entrar_con_respaldo($db, texto($_POST['respaldo'] ?? ''), hash_ip(configuracion()['secreto']));
        if ($id !== null) {
            entrar_sesion($id);
            recordar_dispositivo($db);
            redirigir('avisos.php');
        }
        flash('Esa clave no es correcta. Revísala y vuelve a intentarlo.', true);
    } catch (AgendaError) {
        flash('Alcanzaste el límite de intentos. Espera 15 minutos y vuelve a entrar.', true);
    } catch (Throwable $error) {
        error_log('No se pudo iniciar sesión en la agenda.');
        flash('No pudimos abrir la agenda. Vuelve a intentarlo.', true);
    }
    redirigir('entrar.php');
}
if (isset($_GET['llave'])) {
    $id = usuario_de_llave($db, $_GET['llave']);
    if ($id !== null) {
        entrar_sesion($id);
        recordar_dispositivo($db);
        redirigir('avisos.php'); // La primera vez en cada teléfono: instalar la app o activar avisos.
    }
    flash('Este link ya no sirve. Pide uno nuevo desde un dispositivo donde la agenda siga abierta.', true);
    redirigir('entrar.php');
}

inicio_panel('Entrar', conNav: false);
?>
<h1 class="marca-entrada"><?= logotipo() ?></h1>
<p>Abre la app Agenda en tu teléfono, o el link personal que te mandaron. Entras directo, sin contraseña.</p>
<details>
    <summary>Perdí mi link</summary>
    <form method="post" class="formulario">
        <?php csrf_campo(); ?>
        <label>Clave de respaldo<input name="respaldo" type="password" autocomplete="off" required></label>
        <button class="principal">Entrar a la agenda</button>
    </form>
</details>
<?php fin_panel();
