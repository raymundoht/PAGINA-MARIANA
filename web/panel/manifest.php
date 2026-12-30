<?php
declare(strict_types=1);

require __DIR__ . '/../app/panel.php';

// La app instalada abre con la llave de Mariana: en iPhone no comparte la sesión de Safari.
cabeceras_privadas();
header('Content-Type: application/manifest+json; charset=utf-8');
$manifiesto = json_decode(file_get_contents(__DIR__ . '/manifest.webmanifest'), true);
$llave = $_GET['llave'] ?? null;
if (usuario_de_llave(db_panel(), $llave) !== null) {
    $manifiesto['start_url'] = './entrar.php?llave=' . $llave;
}
echo json_encode($manifiesto, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
