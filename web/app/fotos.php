<?php
declare(strict_types=1);

require_once __DIR__ . '/base.php';

function ruta_foto(string $archivo): string
{
    if (!preg_match('/\A[0-9a-f]{40}\.jpg\z/', $archivo)) {
        throw new InvalidArgumentException('Nombre de foto inválido.');
    }
    return dirname(__DIR__) . '/storage/fotos/' . $archivo;
}

function validar_fotos(mixed $entrada): array
{
    if ($entrada === null) {
        return [[], []];
    }
    if (!is_array($entrada) || !isset($entrada['error'], $entrada['tmp_name'])
        || !is_array($entrada['error']) || !is_array($entrada['tmp_name'])) {
        return [[], ['fotos' => 'formato']];
    }
    $cargas = array_filter($entrada['error'], static fn ($error) => $error !== UPLOAD_ERR_NO_FILE);
    if (count($cargas) > 3) {
        return [[], ['fotos' => 'demasiadas']];
    }
    $fotos = [];
    foreach ($cargas as $indice => $error) {
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return [[], ['fotos' => 'peso']];
        }
        if ($error === UPLOAD_ERR_NO_TMP_DIR || $error === UPLOAD_ERR_CANT_WRITE || $error === UPLOAD_ERR_EXTENSION) {
            throw new RuntimeException('PHP no pudo recibir una foto.');
        }
        $temporal = $entrada['tmp_name'][$indice] ?? '';
        if ($error !== UPLOAD_ERR_OK || !is_string($temporal) || !is_uploaded_file($temporal)) {
            return [[], ['fotos' => 'formato']];
        }
        $tamano = filesize($temporal);
        if ($tamano === false || $tamano > 8 * 1024 * 1024) {
            return [[], ['fotos' => 'peso']];
        }
        $info = @getimagesize($temporal);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $info[0] < 1 || $info[1] < 1) {
            return [[], ['fotos' => 'formato']];
        }
        if ($info[0] > intdiv(40000000, $info[1])) {
            return [[], ['fotos' => 'peso']];
        }
        $fotos[] = ['temporal' => $temporal, 'ancho' => $info[0], 'alto' => $info[1], 'tipo' => $info[2]];
    }
    return [$fotos, []];
}

function orientar_foto(GdImage $imagen, int $orientacion): GdImage
{
    // Las orientaciones 5 y 7 combinan un espejo horizontal con un giro.
    if (in_array($orientacion, [2, 5, 7], true)) {
        imageflip($imagen, IMG_FLIP_HORIZONTAL);
    } elseif ($orientacion === 4) {
        imageflip($imagen, IMG_FLIP_VERTICAL);
    }
    $angulo = match ($orientacion) {
        3 => 180,
        5, 8 => 90,
        6, 7 => -90,
        default => 0,
    };
    if ($angulo === 0) {
        return $imagen;
    }
    $rotada = imagerotate($imagen, $angulo, 0xffffff);
    if ($rotada === false) {
        throw new RuntimeException('No se pudo orientar la foto.');
    }
    return $rotada;
}

function recodificar_foto(array $foto, string $destino): void
{
    $decodificar = match ($foto['tipo']) {
        IMAGETYPE_JPEG => 'imagecreatefromjpeg',
        IMAGETYPE_PNG => 'imagecreatefrompng',
        IMAGETYPE_WEBP => 'imagecreatefromwebp',
    };
    if (!function_exists($decodificar) || !function_exists('imagejpeg')) {
        throw new RuntimeException('Falta habilitar GD con JPEG, PNG y WebP.');
    }
    $original = @$decodificar($foto['temporal']);
    if ($original === false) {
        throw new AgendaError('validacion', ['fotos' => 'formato']);
    }
    $factor = min(1, 2000 / max($foto['ancho'], $foto['alto']));
    $ancho = max(1, (int) round($foto['ancho'] * $factor));
    $alto = max(1, (int) round($foto['alto'] * $factor));
    $salida = imagecreatetruecolor($ancho, $alto);
    if ($salida === false) {
        throw new RuntimeException('No se pudo crear la imagen.');
    }
    imagefill($salida, 0, 0, 0xffffff);
    if (!imagecopyresampled($salida, $original, 0, 0, 0, 0, $ancho, $alto, $foto['ancho'], $foto['alto'])) {
        throw new RuntimeException('No se pudo redimensionar la foto.');
    }
    unset($original);
    if ($foto['tipo'] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($foto['temporal'], 'IFD0');
        $salida = orientar_foto($salida, (int) ($exif['Orientation'] ?? 1));
    }
    if (!imagejpeg($salida, $destino, 88) || !is_file($destino) || !filesize($destino)) {
        throw new RuntimeException('No se pudo guardar la foto.');
    }
}

function guardar_fotos(array $fotos): array
{
    $archivos = [];
    try {
        foreach ($fotos as $foto) {
            $archivo = bin2hex(random_bytes(20)) . '.jpg';
            $archivos[] = $archivo;
            recodificar_foto($foto, ruta_foto($archivo));
        }
    } catch (Throwable $error) {
        borrar_fotos($archivos);
        throw $error;
    }
    return $archivos;
}

function borrar_fotos(array $archivos): void
{
    foreach ($archivos as $archivo) {
        $ruta = ruta_foto($archivo);
        if (is_file($ruta) && !@unlink($ruta)) {
            error_log('No se pudo eliminar una foto de una reserva fallida.');
        }
    }
}
