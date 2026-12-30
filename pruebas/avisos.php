<?php
declare(strict_types=1);
// Ciudades, cifrado de avisos y dispositivos. Se carga desde correr.php.
require_once __DIR__ . '/../web/app/avisos.php';

// Ejemplo oficial del RFC 8291, apéndice A.
$rfcPublica = 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8';
$punto = de_b64url($rfcPublica);
$der = hex2bin('30770201010420') . de_b64url('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw') . hex2bin('a00a06082a8648ce3d030107a144034200') . $punto;
$rfcClave = openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n");
igual($rfcPublica, b64url(clave_publica_cruda($rfcClave)));
igual('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
    b64url(cifrar_aviso('When I grow up, I want to be a watermelon',
        de_b64url('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'),
        de_b64url('BTBZMqHH6r4Tts7J_aSIgg'), $rfcClave, de_b64url('DGv6ra1nlYgDCS1FRnbzlw'))));

// La firma se comprueba con la clave pública, muchas veces: el largo de DER varía.
$claveAvisos = clave_avisos($db);
igual(clave_publica_cruda($claveAvisos), clave_publica_cruda(clave_avisos($db)));
$entero = static function (string $n): string {
    $n = ltrim($n, "\0");
    $n = $n === '' || ord($n[0]) > 127 ? "\0" . $n : $n;
    return "\x02" . chr(strlen($n)) . $n;
};
for ($i = 0; $i < 300; $i++) {
    [$cabeza, $cuerpo, $firma] = explode('.', firma_avisos($claveAvisos, 'https://web.push.apple.com/abc', 1800000000 + $i));
    $firma = de_b64url($firma);
    igual(64, strlen($firma));
    $rs = $entero(substr($firma, 0, 32)) . $entero(substr($firma, 32));
    igual(1, openssl_verify("$cabeza.$cuerpo", "\x30" . chr(strlen($rs)) . $rs, openssl_pkey_get_details($claveAvisos)['key'], OPENSSL_ALGO_SHA256));
}
igual('https://web.push.apple.com', json_decode(de_b64url($cuerpo), true)['aud']);

igual(true, endpoint_valido('https://web.push.apple.com/QK'));
igual(true, endpoint_valido('https://fcm.googleapis.com/fcm/send/x'));
foreach (['http://web.push.apple.com/x', 'https://127.0.0.1/x', 'https://push.apple.com.malo.com/x', 'https://malopush.apple.com.mx/x',
    'https://a@fcm.googleapis.com/x', 'https://fcm.googleapis.com:8080/x', 'https://xfcm.googleapis.com/x', null, []] as $malo) {
    igual(false, endpoint_valido($malo));
}

consulta($db, "INSERT INTO usuarios (usuario, clave_hash) VALUES ('prueba-avisos', 'x')");
$usuarioAvisos = (int) $db->lastInsertId();
consulta($db, 'INSERT INTO dispositivos (usuario_id, token_hash, expira_en) VALUES (?, ?, TIMESTAMPADD(DAY, 1, UTC_TIMESTAMP()))', [$usuarioAvisos, hash('sha256', 'a')]);
$telefono = (int) $db->lastInsertId();
$suscripcion = ['endpoint' => 'https://web.push.apple.com/uno', 'keys' => ['p256dh' => $rfcPublica, 'auth' => 'BTBZMqHH6r4Tts7J_aSIgg']];
guardar_suscripcion($db, $telefono, $suscripcion);
guardar_suscripcion($db, $telefono, ['endpoint' => 'https://web.push.apple.com/dos'] + $suscripcion);
igual(1, (int) consulta($db, 'SELECT COUNT(*) FROM suscripciones')->fetchColumn());
falla('validacion', fn () => guardar_suscripcion($db, $telefono, ['endpoint' => 'https://malo.com/x'] + $suscripcion));
falla('validacion', fn () => guardar_suscripcion($db, $telefono, null));
consulta($db, 'DELETE FROM dispositivos WHERE id = ?', [$telefono]);
igual(0, (int) consulta($db, 'SELECT COUNT(*) FROM suscripciones')->fetchColumn());
igual(0, mandar_aviso($db, ['titulo' => 'x']));
igual('Ana, Denver, 5 feb a las 14:00', aviso_de_cita(['id' => 1, 'nombre' => 'Ana', 'ciudad' => 'Denver', 'fecha' => '2027-02-05', 'hora' => '14:00'])['texto']);

// Ciudades
$milan = completar_ciudad(['ciudad' => ' milan ', 'pais' => '', 'nombre' => '', 'activa' => '1']);
igual(['Italia', 'Europe/Rome', 'milan'], [$milan['pais'], $milan['zona_horaria'], $milan['nombre']]);
igual('America/Chihuahua', completar_ciudad(['ciudad' => 'Chihuahua', 'pais' => 'México'])['zona_horaria']);
igual('Europe/Rome', completar_ciudad(['ciudad' => 'Bérgamo', 'pais' => 'Italia', 'zona_horaria' => 'America/Denver'])['zona_horaria']);
igual('', completar_ciudad(['ciudad' => 'Marfa', 'pais' => 'Estados Unidos', 'zona_horaria' => ''])['zona_horaria']);
igual('America/Chicago', completar_ciudad(['ciudad' => 'Marfa', 'pais' => 'Estados Unidos', 'zona_horaria' => 'America/Chicago'])['zona_horaria']);
igual('', completar_ciudad(['ciudad' => 'Marfa', 'pais' => 'Estados Unidos', 'zona_horaria' => 'Europe/Rome'])['zona_horaria']);
// Hay dos San José en el catálogo: sin país no se adivina.
igual('', completar_ciudad(['ciudad' => 'San José', 'pais' => ''])['zona_horaria'] ?? '');
igual('America/Costa_Rica', completar_ciudad(['ciudad' => 'San José', 'pais' => 'Costa Rica'])['zona_horaria']);
foreach (catalogo_ciudades()['ciudades'] as [$nombreCiudad, $codigoPais, $zonaCiudad]) {
    igual(true, isset(catalogo_ciudades()['paises'][$codigoPais]) && in_array($zonaCiudad, DateTimeZone::listIdentifiers(), true));
}

// Link personal
require_once __DIR__ . '/../web/app/seguridad.php';
$llave = llave_de($db, $usuarioAvisos);
igual($usuarioAvisos, usuario_de_llave($db, $llave));
foreach ([null, '', [], str_repeat('0', 64), strtoupper($llave), $llave . '0'] as $mala) {
    igual(null, usuario_de_llave($db, $mala));
}
renovar_llave($db, $usuarioAvisos);
igual(null, usuario_de_llave($db, $llave));
igual($usuarioAvisos, usuario_de_llave($db, llave_de($db, $usuarioAvisos)));
for ($i = 0; $i < 8; $i++) {
    igual(null, entrar_con_respaldo($db, 'mala', 'ip-prueba'));
}
falla('limite', fn () => entrar_con_respaldo($db, configuracion()['clave_instalacion'], 'ip-prueba'));
