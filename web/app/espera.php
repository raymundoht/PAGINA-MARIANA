<?php
declare(strict_types=1);

require_once __DIR__ . '/base.php';

function registrar_espera(PDO $db, array $datos): void
{
    $errores = [];
    $sede = id_valido($datos['sede_id'] ?? null);
    if ($sede === null) {
        $errores['sede_id'] = 'invalido';
    }
    $nombre = validar_texto($datos, 'nombre', 120, true, $errores);
    $telefono = validar_telefono($datos, $errores);
    $idioma = $datos['idioma'] ?? 'es';
    if (!in_array($idioma, ['es', 'en', 'fr'], true)) {
        $errores['idioma'] = 'invalido';
    }
    if (($datos['sitio'] ?? '') !== '') {
        $errores['sitio'] = 'invalido';
    }
    if ($errores) {
        throw new AgendaError('validacion', $errores);
    }
    cambio_agenda($db, function () use ($db, $sede, $nombre, $telefono, $idioma): void {
        if (!consulta($db, 'SELECT id FROM sedes WHERE id = ? AND activa = 1', [$sede])->fetchColumn()) {
            throw new AgendaError('validacion', ['sede_id' => 'invalido']);
        }
        consulta($db, 'INSERT INTO espera (sede_id, nombre, telefono, idioma) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE id = id', [$sede, $nombre, $telefono, $idioma]);
    });
}

function marcar_espera_avisada(PDO $db, int $id): void
{
    consulta($db, 'UPDATE espera SET avisado_en = CURRENT_TIMESTAMP WHERE id = ? AND avisado_en IS NULL', [$id]);
}
