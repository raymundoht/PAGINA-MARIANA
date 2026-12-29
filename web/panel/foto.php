<?php
declare(strict_types=1);

require __DIR__ . '/../app/panel.php';
require __DIR__ . '/../app/fotos.php';

usuario_panel(paraFoto: true);
metodo_panel('GET, HEAD');
session_write_close();
$id = id_valido($_GET['id'] ?? null);
$archivo = $id === null ? false : consulta(db_panel(), 'SELECT archivo FROM cita_fotos WHERE id = ?', [$id])->fetchColumn();
if (!is_string($archivo) || !preg_match('/\A[0-9a-f]{40}\.jpg\z/', $archivo)) {
    responder_error(404);
}
$ruta = ruta_foto($archivo);
if (!is_file($ruta) || !is_readable($ruta)) {
    responder_error(404);
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($ruta));
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    readfile($ruta);
}
