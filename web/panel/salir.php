<?php
declare(strict_types=1);

require __DIR__ . '/../app/panel.php';

usuario_panel();
metodo_panel('POST');
csrf_panel('index.php');
if (isset($_SESSION['dispositivo'])) {
    consulta(db_panel(), 'DELETE FROM dispositivos WHERE id = ?', [$_SESSION['dispositivo']]); // También deja de recibir avisos.
}
salir_sesion();
session_id('');
unset($_COOKIE[session_name()]);
iniciar_sesion();
flash('Cerraste la agenda en este dispositivo.');
redirigir('entrar.php');
