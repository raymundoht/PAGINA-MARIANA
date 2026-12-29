<?php
declare(strict_types=1);

require_once __DIR__ . '/base.php';

// Avisos al teléfono (Web Push): cifrado RFC 8291 y firma VAPID RFC 8292, sin librerías externas.

function b64url(string $datos): string
{
    return rtrim(strtr(base64_encode($datos), '+/', '-_'), '=');
}

function de_b64url(string $texto): string
{
    return (string) base64_decode(strtr($texto, '-_', '+/'), true);
}

function clave_publica_cruda(OpenSSLAsymmetricKey $clave): string
{
    $ec = openssl_pkey_get_details($clave)['ec'];
    return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
}

function clave_ec_nueva(): OpenSSLAsymmetricKey
{
    $clave = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    return $clave ?: throw new RuntimeException('OpenSSL no pudo crear la clave de avisos.');
}

// La identidad del servidor ante Apple y Google. Se crea una sola vez y vive en la base.
function clave_avisos(PDO $db): OpenSSLAsymmetricKey
{
    $leer = static fn () => consulta($db, "SELECT valor FROM ajustes WHERE clave = 'avisos_clave'")->fetchColumn();
    if (($pem = $leer()) === false) {
        openssl_pkey_export(clave_ec_nueva(), $nueva);
        consulta($db, "INSERT IGNORE INTO ajustes (clave, valor) VALUES ('avisos_clave', ?)", [$nueva]);
        $pem = $leer();
    }
    return openssl_pkey_get_private($pem) ?: throw new RuntimeException('La clave de avisos no es válida.');
}

function cifrar_aviso(string $mensaje, string $publica, string $auth, ?OpenSSLAsymmetricKey $efimera = null, ?string $sal = null): string
{
    $efimera ??= clave_ec_nueva();
    $sal ??= random_bytes(16);
    $propia = clave_publica_cruda($efimera);
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $publica;
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    $destino = openssl_pkey_get_public($pem);
    $compartido = $destino ? openssl_pkey_derive($destino, $efimera) : false;
    if ($compartido === false) {
        throw new RuntimeException('La clave del teléfono no es válida.');
    }
    $material = hash_hkdf('sha256', $compartido, 32, "WebPush: info\0" . $publica . $propia, $auth);
    $clave = hash_hkdf('sha256', $material, 16, "Content-Encoding: aes128gcm\0", $sal);
    $nonce = hash_hkdf('sha256', $material, 12, "Content-Encoding: nonce\0", $sal);
    $cifrado = openssl_encrypt($mensaje . "\x02", 'aes-128-gcm', $clave, OPENSSL_RAW_DATA, $nonce, $etiqueta);
    return $sal . pack('N', 4096) . chr(65) . $propia . $cifrado . $etiqueta;
}

function firma_avisos(OpenSSLAsymmetricKey $clave, string $endpoint, int $ahora): string
{
    $partes = parse_url($endpoint);
    $texto = b64url('{"typ":"JWT","alg":"ES256"}') . '.' . b64url(json_encode([
        'aud' => 'https://' . $partes['host'], 'exp' => $ahora + 43200, 'sub' => 'https://www.instagram.com/mariana.sketch/',
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    openssl_sign($texto, $der, $clave, OPENSSL_ALGO_SHA256);
    // OpenSSL entrega DER; el estándar pide los dos números de 32 bytes seguidos.
    $r = substr($der, 4, ord($der[3]));
    $s = substr($der, 6 + strlen($r));
    $fijo = static fn (string $n): string => str_pad(ltrim($n, "\0"), 32, "\0", STR_PAD_LEFT);
    return $texto . '.' . b64url($fijo($r) . $fijo($s));
}

// Solo los servicios de avisos de Apple, Google, Mozilla y Microsoft.
function endpoint_valido(mixed $endpoint): bool
{
    if (!is_string($endpoint) || strlen($endpoint) > 1500) {
        return false;
    }
    $u = parse_url($endpoint);
    return ($u['scheme'] ?? '') === 'https' && !isset($u['port']) && !isset($u['user'])
        && preg_match('/\A(?:[a-z0-9-]+\.)*(?:push\.apple\.com|fcm\.googleapis\.com|push\.services\.mozilla\.com|notify\.windows\.com)\z/', $u['host'] ?? '') === 1;
}

function guardar_suscripcion(PDO $db, int $dispositivo, mixed $datos): void
{
    $endpoint = $datos['endpoint'] ?? null;
    $publica = $datos['keys']['p256dh'] ?? null;
    $auth = $datos['keys']['auth'] ?? null;
    if (!endpoint_valido($endpoint) || !is_string($publica) || !is_string($auth)
        || strlen(de_b64url($publica)) !== 65 || strlen(de_b64url($auth)) !== 16) {
        throw new AgendaError('validacion');
    }
    consulta($db, 'DELETE FROM suscripciones WHERE dispositivo_id = ?', [$dispositivo]);
    consulta($db, 'INSERT INTO suscripciones (dispositivo_id, endpoint_hash, endpoint, p256dh, auth) VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE dispositivo_id = VALUES(dispositivo_id), p256dh = VALUES(p256dh), auth = VALUES(auth)',
        [$dispositivo, hash('sha256', $endpoint), $endpoint, $publica, $auth]);
}

/** Manda el aviso y devuelve a cuántos dispositivos llegó. Nunca lanza errores: la cita ya está guardada. */
function mandar_aviso(PDO $db, array $aviso, ?int $dispositivo = null): int
{
    $llegaron = 0;
    try {
        $filas = consulta($db, 'SELECT s.* FROM suscripciones s JOIN dispositivos d ON d.id = s.dispositivo_id
            WHERE d.expira_en > UTC_TIMESTAMP()' . ($dispositivo === null ? '' : ' AND d.id = ?'),
            $dispositivo === null ? [] : [$dispositivo])->fetchAll();
        if (!$filas) {
            return 0;
        }
        $clave = clave_avisos($db);
        $publica = b64url(clave_publica_cruda($clave));
        $aviso['pendientes'] = (int) consulta($db, "SELECT COUNT(*) FROM citas WHERE estado = 'pendiente'")->fetchColumn();
        $mensaje = json_encode($aviso, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $multi = curl_multi_init();
        $envios = [];
        foreach ($filas as $fila) {
            $curl = curl_init($fila['endpoint']);
            curl_setopt_array($curl, [
                CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_POSTFIELDS => cifrar_aviso($mensaje, de_b64url($fila['p256dh']), de_b64url($fila['auth'])),
                CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 86400', 'Urgency: high',
                    'Authorization: vapid t=' . firma_avisos($clave, $fila['endpoint'], time()) . ', k=' . $publica],
            ]);
            curl_multi_add_handle($multi, $curl);
            $envios[] = [$fila['id'], $curl];
        }
        do {
            $estado = curl_multi_exec($multi, $activos);
            if ($activos) {
                curl_multi_select($multi, 1);
            }
        } while ($activos && $estado === CURLM_OK);
        foreach ($envios as [$id, $curl]) {
            $codigo = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if ($codigo >= 200 && $codigo < 300) {
                $llegaron++;
            } elseif ($codigo === 404 || $codigo === 410) {
                consulta($db, 'DELETE FROM suscripciones WHERE id = ?', [$id]); // Quitó la app o los permisos.
            } else {
                error_log('Un aviso no se entregó. Código: ' . $codigo);
            }
        }
    } catch (Throwable $error) {
        error_log('No se pudieron mandar los avisos: ' . $error::class);
    }
    return $llegaron;
}

function aviso_de_cita(array $cita): array
{
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    [, $mes, $dia] = explode('-', $cita['fecha']);
    return [
        'titulo' => 'Nueva solicitud de cita',
        'texto' => $cita['nombre'] . ', ' . $cita['ciudad'] . ', ' . (int) $dia . ' ' . $meses[(int) $mes - 1] . ' a las ' . $cita['hora'],
        'url' => 'index.php?cita=' . $cita['id'],
    ];
}

// Responde primero al cliente y avisa después, para que no espere por Apple o Google.
function avisar_al_terminar(PDO $db, array $cita): void
{
    register_shutdown_function(static function () use ($db, $cita): void {
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        mandar_aviso($db, aviso_de_cita($cita));
    });
}
