<?php
declare(strict_types=1);
require __DIR__ . '/../app/api.php';
require __DIR__ . '/../app/fotos.php';
require __DIR__ . '/../app/seguridad.php';
require __DIR__ . '/../app/avisos.php';

endpoint_json('POST', static function (): never {
    $config = configuracion();
    $db = conectar($config['db']);
    limitar_reservas($db, hash_ip($config['secreto']));
    if (post_excede_limite_php()) {
        throw new AgendaError('validacion', ['fotos' => 'peso']);
    }
    [$fotos, $erroresFotos] = validar_fotos($_FILES['fotos'] ?? null);
    [, $errores] = validar_cita($_POST, fotos: $fotos);
    if ($errores || $erroresFotos) {
        throw new AgendaError('validacion', $erroresFotos + $errores);
    }
    $archivos = guardar_fotos($fotos);
    try {
        $cita = crear_cita($db, $_POST, $archivos);
    } catch (Throwable $error) {
        borrar_fotos($archivos);
        throw $error;
    }
    avisar_al_terminar($db, $cita + ['nombre' => texto($_POST['nombre'] ?? '')]);
    unset($cita['id']);
    json_respuesta($cita, 201);
});
