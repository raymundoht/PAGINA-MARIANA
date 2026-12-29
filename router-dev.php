<?php
declare(strict_types=1);

// PHP CLI no carga web/.user.ini. Para probar fotos de hasta 8 MB, inicia el servidor
// con -d upload_max_filesize=8M -d post_max_size=26M -d memory_limit=256M antes de -S.

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: SAMEORIGIN');

$ruta = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0]);
if (str_contains($ruta, "\0") || str_contains($ruta, '\\')
    || preg_match('~(?:^|/)\.|^/+(?:app|storage|parciales|contenido|lang)(?:/|$)|^/+config|(?:^|/)config[^/]*\.php(?:/|$)~i', $ruta)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se encontró esta página.';
    return true;
}
return false;
