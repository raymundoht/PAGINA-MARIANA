<?php
declare(strict_types=1);

require __DIR__ . '/../app/panel.php';

iniciar_sesion_privada();
if (isset($_SESSION['usuario_id']) ? dispositivo_vigente(db_panel()) : reanudar_sesion(db_panel())) {
    redirigir('index.php');
}
if (metodo_panel() === 'POST') {
    csrf_panel('entrar.php');
    try {
        $usuario = texto($_POST['usuario'] ?? '');
        $clave = $_POST['clave'] ?? '';
        $config = configuracion();
        $entradaValida = strlen($usuario) <= 400 && is_string($clave) && strlen($clave) <= 72 && !str_contains($clave, "\0");
        $db = db_panel();
        $id = autenticar($db, $entradaValida ? $usuario : '',
            $entradaValida ? $clave : '', hash_ip($config['secreto']));
        if ($id !== null) {
            entrar_sesion($id);
            if (!empty($_POST['recordar'])) {
                recordar_dispositivo($db);
            }
            redirigir('index.php');
        }
        flash('Revisa tu usuario y contraseña.', true);
    } catch (AgendaError $error) {
        flash('Alcanzaste el límite de intentos. Espera 15 minutos y vuelve a entrar.', true);
    } catch (Throwable $error) {
        error_log('No se pudo iniciar sesión en la agenda.');
        flash('No pudimos abrir la agenda. Vuelve a intentarlo.', true);
    }
    redirigir('entrar.php');
}

inicio_panel('Entrar', conNav: false);
?>
<h1>Agenda Mariana</h1>
<form method="post" class="formulario">
    <?php csrf_campo(); ?>
    <label>Usuario<input name="usuario" autocomplete="username" autocapitalize="none" maxlength="100" required></label>
    <label>Contraseña<input name="clave" type="password" autocomplete="current-password" required></label>
    <label class="casilla"><input type="checkbox" name="recordar" value="1" checked>Mantener la sesión abierta en este dispositivo</label>
    <button class="principal">Entrar a la agenda</button>
</form>
<?php fin_panel(false);
