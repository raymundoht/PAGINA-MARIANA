<?php
declare(strict_types=1);

require_once __DIR__ . '/agenda.php';

function json_respuesta(array $datos, int $estado = 200): never
{
    $json = json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $json;
    exit;
}

function endpoint_json(string $metodo, callable $accion): never
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $metodo) {
        header('Allow: ' . $metodo);
        json_respuesta(['error' => 'metodo'], 405);
    }
    try {
        $accion();
        throw new LogicException('El endpoint no generó una respuesta.');
    } catch (AgendaError $error) {
        $codigo = $error->getMessage();
        if ($codigo === 'validacion') {
            json_respuesta(['error' => $codigo, 'campos' => (object) $error->campos], 422);
        }
        $estado = match ($codigo) {
            'parametros' => 400,
            'ocupado' => 409,
            'limite' => 429,
            default => 500,
        };
        json_respuesta(['error' => $estado === 500 ? 'servidor' : $codigo], $estado);
    } catch (Throwable $error) {
        error_log('Error en la API de Mariana: ' . $error::class);
        json_respuesta(['error' => 'servidor'], 500);
    }
}

function post_excede_limite_php(): bool
{
    $limite = strtolower(trim((string) ini_get('post_max_size')));
    if (!preg_match('/\A([0-9]+)([kmg]?)\z/', $limite, $partes)) {
        return false;
    }
    $bytes = (int) $partes[1] * match ($partes[2]) {
        'k' => 1024, 'm' => 1048576, 'g' => 1073741824, default => 1,
    };
    return $bytes > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $bytes;
}
