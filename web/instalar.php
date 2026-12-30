<?php
declare(strict_types=1);

require __DIR__ . '/app/seguridad.php';
require __DIR__ . '/app/fechas_2027.php';

cabeceras_privadas();

function hay_usuario(PDO $db): bool
{
    try {
        return (bool) consulta($db, 'SELECT id FROM usuarios LIMIT 1')->fetchColumn();
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) !== 1146) {
            throw $error;
        }
        return false;
    }
}

try {
    $config = configuracion();
    $faltaBase = ($config['db']['nombre'] ?? '') === '';
    $db = $faltaBase ? null : conectar($config['db']);
    if ($db && hay_usuario($db)) {
        responder_error(404);
    }
} catch (Throwable $error) {
    error_log('La instalación de Mariana requiere revisar config.php y la conexión.');
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Crea config.php a partir de config.example.php y revisa la conexión a la base.');
}

iniciar_sesion();
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($metodo === 'POST') {
    $errores = [];
    $usuario = validar_texto($_POST, 'usuario', 100, true, $errores);
    $clave = $_POST['clave'] ?? '';
    $claveInstalacion = $_POST['clave_instalacion'] ?? '';
    $esperada = $config['clave_instalacion'] ?? '';
    $datosBase = [];
    foreach ($faltaBase ? ['nombre', 'usuario', 'clave'] : [] as $campo) {
        $valor = $_POST['base_' . $campo] ?? '';
        $datosBase[$campo] = is_string($valor) ? ($campo === 'clave' ? $valor : trim($valor)) : '';
    }
    if (!csrf_valido($_POST['csrf'] ?? null)) {
        flash('El formulario caducó. Vuelve a intentarlo.', true);
    } elseif (!is_string($esperada) || $esperada === '' || !is_string($claveInstalacion)
        || !hash_equals($esperada, $claveInstalacion)) {
        flash('Revisa la clave de instalación.', true);
    } elseif ($errores || !is_string($clave) || !preg_match('/\A.{10,}\z/su', $clave)
        || strlen($clave) > 72 || str_contains($clave, "\0")) {
        flash('Escribe un usuario de hasta 100 caracteres y una contraseña de al menos 10 caracteres y hasta 72 bytes.', true);
    } else {
        try {
            if ($faltaBase) {
                $config['db'] = $datosBase + ['host' => 'localhost'];
                try {
                    // El nombre va dentro de la dirección de conexión: solo se aceptan nombres normales.
                    if (!preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $datosBase['nombre'])) {
                        throw new RuntimeException('Nombre de base no válido.');
                    }
                    $db = conectar($config['db']);
                } catch (Throwable) {
                    flash('No pudimos entrar a la base de datos. Revisa el nombre, el usuario y la contraseña que creaste en Hostinger.', true);
                    redirigir('instalar.php');
                }
            }
            hash_ip($config['secreto'] ?? '');
            $creado = con_cerrojo($db, 'instalar', function () use ($db, $usuario, $clave): bool {
                if (hay_usuario($db)) {
                    return false;
                }
                crear_tablas($db);
                transaccion($db, function () use ($db, $usuario, $clave): void {
                    consulta($db, 'INSERT INTO usuarios (usuario, clave_hash) VALUES (?, ?)', [$usuario, password_hash($clave, PASSWORD_DEFAULT)]);
                    foreach ([
                        ['Chihuahua', 'Chihuahua', 'México', 'America/Chihuahua'],
                        ['Nueva York', 'Nueva York', 'Estados Unidos', 'America/New_York'],
                        ['París', 'París', 'Francia', 'Europe/Paris'],
                        ['Milán', 'Milán', 'Italia', 'Europe/Rome'],
                        ['Denver', 'Denver', 'Estados Unidos', 'America/Denver'],
                        ['Guadalajara', 'Guadalajara', 'México', 'America/Mexico_City'],
                        ['CDMX', 'Ciudad de México', 'México', 'America/Mexico_City'],
                    ] as $sede) {
                        consulta($db, 'INSERT INTO sedes (nombre, ciudad, pais, zona_horaria) VALUES (?, ?, ?, ?)', $sede);
                    }
                });
                return true;
            });
            if (!$creado) {
                responder_error(404);
            }
            if ($faltaBase) {
                guardar_configuracion($config);
            }
            if (!empty($_POST['fechas_2027'])) {
                cargar_fechas_2027($db);
            }
            flash('La agenda está lista. Entra con el usuario que acabas de crear.');
            redirigir('panel/entrar.php');
        } catch (Throwable $error) {
            error_log('Error al instalar la agenda de Mariana: ' . $error::class);
            flash('Revisa la conexión, los permisos de la base y el secreto de config.php.', true);
        }
    }
    redirigir('instalar.php');
}
if ($metodo !== 'GET') {
    header('Allow: GET, POST');
    responder_error(405);
}
$aviso = tomar_flash();
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Instalar | Agenda Mariana</title>
<link rel="stylesheet" href="assets/panel/panel.css">
</head>
<body class="pagina-acceso">
<main class="acceso">
<h1>Instala tu agenda</h1>
<?php if ($aviso): ?><p class="aviso" role="alert"><?= e($aviso['mensaje']) ?></p><?php endif; ?>
<form method="post" class="formulario">
    <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>">
    <label>Clave de instalación<input name="clave_instalacion" type="password" required></label>
    <?php if ($faltaBase): ?>
    <fieldset>
        <legend>Base de datos de Hostinger</legend>
        <label>Nombre de la base<input name="base_nombre" autocomplete="off" autocapitalize="none" required></label>
        <label>Usuario de la base<input name="base_usuario" autocomplete="off" autocapitalize="none" required></label>
        <label>Contraseña de la base<input name="base_clave" type="password" autocomplete="off" required></label>
    </fieldset>
    <?php endif; ?>
    <label>Usuario para entrar al panel<input name="usuario" maxlength="100" autocomplete="username" required></label>
    <label>Contraseña para entrar al panel (10 caracteres o más)<input name="clave" type="password" minlength="10" autocomplete="new-password" required></label>
    <label class="casilla"><input type="checkbox" name="fechas_2027" value="1" checked>Cargar las fechas de 2027 que mandó Mariana</label>
    <button class="principal">Instalar agenda</button>
</form>
</main>
</body>
</html>
