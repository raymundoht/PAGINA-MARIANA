<?php
declare(strict_types=1);

require __DIR__ . '/../app/mensajes.php';

usuario_panel();
metodo_panel('POST');
$cita = id_valido($_POST['cita'] ?? null);
$espera = id_valido($_POST['espera'] ?? null);
$tipo = texto($_POST['tipo'] ?? '');
$volver = $cita !== null ? url_panel('index.php', ['cita' => $cita, 'wa' => $tipo]) : 'lugares.php#espera';
csrf_panel($volver);
$errores = [];
$mensaje = validar_texto($_POST, 'mensaje', 2000, true, $errores);
if ($errores) {
    flash(aviso_campos($errores), true);
    redirigir($volver);
}
if (preg_match('/\[(?:precio|fecha|hora)\]/', $mensaje)) {
    flash('Completa los datos entre corchetes antes de abrir WhatsApp.', true);
    redirigir($volver);
}
$db = db_panel();
if ($cita !== null) {
    $registro = consulta($db, 'SELECT telefono, estado FROM citas WHERE id = ?', [$cita])->fetch();
    if ($registro && !isset(opciones_mensaje($registro['estado'])[$tipo])) {
        flash('Revisa el estado de la cita y vuelve a elegir el mensaje.', true);
        redirigir($volver);
    }
    $telefono = $registro['telefono'] ?? null;
} else {
    $telefono = consulta($db, 'SELECT telefono FROM espera WHERE id = ? AND avisado_en IS NULL', [$espera])->fetchColumn();
}
if (!$telefono) {
    responder_error(404);
}
header('Location: https://wa.me/' . preg_replace('/[^0-9]/', '', $telefono) . '?text=' . rawurlencode($mensaje), true, 303);
exit;
