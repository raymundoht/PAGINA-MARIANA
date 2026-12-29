<?php
declare(strict_types=1);

require __DIR__ . '/../app/panel.php';

usuario_panel();
metodo_panel('POST');
csrf_panel('index.php');
salir_sesion();
session_id('');
unset($_COOKIE[session_name()]);
iniciar_sesion();
flash('Cerraste la sesión.');
redirigir('entrar.php');
