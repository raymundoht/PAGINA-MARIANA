<?php
declare(strict_types=1);

require_once __DIR__ . '/../web/app/agenda.php';

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    [$config, $datos, $instante] = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    if (!str_ends_with($config['nombre'], '_test') || getenv('DB_NAME') !== $config['nombre']) {
        fwrite(STDERR, "El proceso concurrente solo acepta la base _test del entorno.\n");
        exit(1);
    }
    $db = conectar($config);
    if (consulta($db, 'SELECT DATABASE()')->fetchColumn() !== $config['nombre']) {
        fwrite(STDERR, "El proceso concurrente no abrió la base solicitada.\n");
        exit(1);
    }
    echo "lista\n";
    if (fgets(STDIN) !== "reservar\n") {
        exit(1);
    }
    echo "solicitando\n";
    try {
        crear_cita($db, $datos, [], false, new DateTimeImmutable($instante));
        echo "creada\n";
    } catch (AgendaError $error) {
        echo $error->getMessage() . "\n";
    }
    exit;
}

function probar_concurrencia(array $config, PDO $db, array $datos, DateTimeImmutable $ahora, ?array $otrosDatos = null): void
{
    $procesos = [];
    $otrosDatos ??= $datos;
    foreach ([$datos, $otrosDatos] as $solicitud) {
        $entrada = json_encode([$config, $solicitud, $ahora->format(DATE_ATOM)], JSON_THROW_ON_ERROR);
        $proceso = proc_open([PHP_BINARY, __FILE__], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $tubos);
        if (!is_resource($proceso)) {
            throw new RuntimeException('No se pudo iniciar el proceso de prueba concurrente.');
        }
        fwrite($tubos[0], $entrada . "\n");
        igual("lista\n", fgets($tubos[1]));
        $procesos[] = [$proceso, $tubos];
    }
    // Las dos solicitudes quedan iniciadas antes de soltar el cerrojo.
    con_cerrojo($db, 'agenda', function () use ($procesos): void {
        foreach ($procesos as [, $tubos]) {
            fwrite($tubos[0], "reservar\n");
            fclose($tubos[0]);
        }
        foreach ($procesos as [, $tubos]) {
            igual("solicitando\n", fgets($tubos[1]));
        }
    });
    $respuestas = [];
    foreach ($procesos as [$proceso, $tubos]) {
        $respuestas[] = trim((string) fgets($tubos[1]));
        fclose($tubos[1]);
        igual(0, proc_close($proceso));
    }
    sort($respuestas);
    igual(['creada', 'ocupado'], $respuestas);
    igual(1, (int) consulta($db, 'SELECT COUNT(*) FROM citas WHERE turno_activo IN (?, ?)',
        [$datos['fecha'] . ' ' . $datos['hora'], $otrosDatos['fecha'] . ' ' . $otrosDatos['hora']])->fetchColumn());
}
