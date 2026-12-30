<?php
declare(strict_types=1);

require_once __DIR__ . '/base.php';

function cabeceras_privadas(): void
{
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: SAMEORIGIN');
}

function iniciar_sesion(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('agenda_mariana');
    session_cache_limiter('');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['', '0', 'off'], true),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function iniciar_sesion_privada(): void
{
    cabeceras_privadas();
    iniciar_sesion();
}

function token_csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_valido(mixed $token): bool
{
    return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

function entrar_sesion(int $id): void
{
    session_regenerate_id(true);
    $_SESSION = ['usuario_id' => $id];
}

const COOKIE_DISPOSITIVO = 'agenda_dispositivo';
const DIAS_DISPOSITIVO = 180;

function cookie_dispositivo(string $valor, int $expira): void
{
    setcookie(COOKIE_DISPOSITIVO, $valor, ['expires' => $expira] + array_intersect_key(session_get_cookie_params(),
        array_flip(['path', 'secure', 'httponly', 'samesite'])));
}

// Mantiene la sesión en este teléfono o computadora. En la base solo se guarda la huella de la llave.
function recordar_dispositivo(PDO $db): int
{
    $llave = bin2hex(random_bytes(32));
    consulta($db, 'DELETE FROM dispositivos WHERE expira_en <= UTC_TIMESTAMP()');
    consulta($db, 'INSERT INTO dispositivos (usuario_id, token_hash, expira_en) VALUES (?, ?, TIMESTAMPADD(DAY, ?, UTC_TIMESTAMP()))',
        [$_SESSION['usuario_id'], hash('sha256', $llave), DIAS_DISPOSITIVO]);
    cookie_dispositivo($llave, time() + DIAS_DISPOSITIVO * 86400);
    return $_SESSION['dispositivo'] = (int) $db->lastInsertId();
}

function reanudar_sesion(PDO $db): bool
{
    $llave = $_COOKIE[COOKIE_DISPOSITIVO] ?? '';
    if (!is_string($llave) || !preg_match('/\A[0-9a-f]{64}\z/', $llave)) {
        return false;
    }
    $fila = consulta($db, 'SELECT id, usuario_id FROM dispositivos WHERE token_hash = ? AND expira_en > UTC_TIMESTAMP()',
        [hash('sha256', $llave)])->fetch();
    if (!$fila) {
        return false;
    }
    entrar_sesion((int) $fila['usuario_id']);
    $_SESSION['dispositivo'] = (int) $fila['id'];
    consulta($db, 'UPDATE dispositivos SET expira_en = TIMESTAMPADD(DAY, ?, UTC_TIMESTAMP()) WHERE id = ?', [DIAS_DISPOSITIVO, $fila['id']]);
    cookie_dispositivo($llave, time() + DIAS_DISPOSITIVO * 86400);
    return true;
}

function dispositivo_vigente(PDO $db): bool
{
    return !isset($_SESSION['dispositivo'])
        || consulta($db, 'SELECT id FROM dispositivos WHERE id = ?', [$_SESSION['dispositivo']])->fetchColumn() !== false;
}

function salir_sesion(): void
{
    cookie_dispositivo('', time() - 3600);
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => $cookie['path'],
        'secure' => $cookie['secure'],
        'httponly' => $cookie['httponly'],
        'samesite' => $cookie['samesite'],
    ]);
    session_destroy();
}

function flash(string $mensaje, bool $error = false): void
{
    $_SESSION['flash'] = ['mensaje' => $mensaje, 'error' => $error];
}

function tomar_flash(): ?array
{
    $aviso = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $aviso;
}

function hash_ip(string $secreto): string
{
    if (strlen($secreto) < 32) {
        throw new RuntimeException('Configura un secreto de al menos 32 caracteres.');
    }
    return hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', $secreto);
}

function intentos_recientes(PDO $db, string $tipo, string $hash, int $segundos): int
{
    return (int) consulta($db, 'SELECT COUNT(*) FROM intentos
        WHERE tipo = ? AND ip_hash = ? AND creado_en > TIMESTAMPADD(SECOND, ?, CURRENT_TIMESTAMP)',
        [$tipo, $hash, -$segundos])->fetchColumn();
}

function anotar_intento(PDO $db, string $tipo, string $hash): void
{
    consulta($db, 'INSERT INTO intentos (tipo, ip_hash) VALUES (?, ?)', [$tipo, $hash]);
    consulta($db, 'DELETE FROM intentos WHERE creado_en <= TIMESTAMPADD(HOUR, -1, CURRENT_TIMESTAMP) LIMIT 500');
}

function limitar_reservas(PDO $db, string $hash, string $tipo = 'reserva'): void
{
    con_cerrojo($db, $tipo . ':' . $hash, function () use ($db, $hash, $tipo): void {
        if (intentos_recientes($db, $tipo, $hash, 3600) >= (configuracion()['limite_por_hora'] ?? 5)) {
            throw new AgendaError('limite');
        }
        anotar_intento($db, $tipo, $hash);
    });
}

function autenticar(PDO $db, string $usuario, string $clave, string $hash): ?int
{
    return con_cerrojo($db, 'login:' . $hash, function () use ($db, $usuario, $clave, $hash): ?int {
        if (intentos_recientes($db, 'login', $hash, 900) >= 8) {
            throw new AgendaError('limite');
        }
        $fila = consulta($db, 'SELECT id, clave_hash FROM usuarios WHERE usuario = ?', [$usuario])->fetch();
        $hashClave = $fila['clave_hash'] ?? '$2y$12$KbQiHK2CU0ZBaGJ.DlDgFOUcQ7NdqgfDIZbYCtDUXk2BCoIUmrc3O';
        if (password_verify($clave, $hashClave) && $fila) {
            return (int) $fila['id'];
        }
        anotar_intento($db, 'login', $hash);
        return null;
    });
}

function e(string|int|null $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirigir(string $ruta): never
{
    header('Location: ' . $ruta, true, 303);
    exit;
}

function responder_error(int $codigo): never
{
    http_response_code($codigo);
    header('Content-Type: text/plain; charset=utf-8');
    echo match ($codigo) {
        404 => 'No se encontró esta página.',
        405 => 'Método no permitido.',
        default => 'No se pudo completar la solicitud.',
    };
    exit;
}
