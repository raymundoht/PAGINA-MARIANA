<?php
declare(strict_types=1);

final class AgendaError extends RuntimeException
{
    public function __construct(string $codigo, public array $campos = [], public int $cantidad = 0, public ?array $conflicto = null)
    {
        parent::__construct($codigo);
    }
}

function configuracion(): array
{
    static $config;
    if ($config === null) {
        $archivo = dirname(__DIR__) . '/config.php';
        if (!is_file($archivo)) {
            throw new RuntimeException('Falta config.php.');
        }
        $config = require $archivo;
    }
    return $config;
}

// Guarda los datos de la base que se escriben al instalar. Conserva las claves que ya venían en config.php.
function guardar_configuracion(array $config): void
{
    $archivo = dirname(__DIR__) . '/config.php';
    $nuevo = $archivo . '.' . bin2hex(random_bytes(6)) . '.php'; // Empieza con "config": el servidor no lo muestra.
    if (file_put_contents($nuevo, "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export($config, true) . ";\n") === false
        || !chmod($nuevo, 0600) || !rename($nuevo, $archivo)) {
        @unlink($nuevo);
        throw new RuntimeException('No se pudo guardar config.php.');
    }
    if (function_exists('opcache_invalidate')) {
        opcache_invalidate($archivo, true);
    }
}

function conectar(array $db): PDO
{
    $servidor = !empty($db['socket']) ? 'unix_socket=' . $db['socket'] : 'host=' . $db['host'];
    $pdo = new PDO('mysql:' . $servidor . ';dbname=' . $db['nombre'] . ';charset=utf8mb4',
        $db['usuario'], $db['clave'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    consulta($pdo, 'SET time_zone = ?', ['+00:00']);
    return $pdo;
}

function consulta(PDO $db, string $sql, array $params = []): PDOStatement
{
    $consulta = $db->prepare($sql);
    $consulta->execute($params);
    return $consulta;
}

function crear_tablas(PDO $db): void
{
    $sql = file_get_contents(__DIR__ . '/esquema.sql');
    if ($sql === false) {
        throw new RuntimeException('No se pudo leer el esquema.');
    }
    foreach (explode(';', $sql) as $sentencia) {
        if (trim($sentencia) !== '') {
            consulta($db, $sentencia);
        }
    }
}

// Serializa cambios que abarcan varias tablas, incluso cuando todavía no existen filas que bloquear.
function con_cerrojo(PDO $db, string $recurso, callable $operacion): mixed
{
    $base = consulta($db, 'SELECT DATABASE()')->fetchColumn();
    $nombre = hash('sha256', $base . ':' . $recurso);
    if ((int) consulta($db, 'SELECT GET_LOCK(?, 10)', [$nombre])->fetchColumn() !== 1) {
        throw new RuntimeException('La agenda está atendiendo otra operación.');
    }
    try {
        return $operacion();
    } finally {
        try {
            consulta($db, 'SELECT RELEASE_LOCK(?)', [$nombre]);
        } catch (PDOException $error) {
            error_log('No se pudo liberar el cerrojo de la agenda.');
        }
    }
}

function transaccion(PDO $db, callable $operacion): mixed
{
    $db->beginTransaction();
    try {
        $resultado = $operacion();
        $db->commit();
        return $resultado;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function cambio_agenda(PDO $db, callable $operacion): mixed
{
    return con_cerrojo($db, 'agenda', fn () => transaccion($db, $operacion));
}

function es_duplicado(PDOException $error, string $indice): bool
{
    return (int) ($error->errorInfo[1] ?? 0) === 1062
        && str_contains((string) ($error->errorInfo[2] ?? ''), $indice);
}

function texto(mixed $valor): string
{
    return is_string($valor) ? trim($valor) : '';
}

function validar_telefono(array $datos, array &$errores): string
{
    $telefono = validar_texto($datos, 'telefono', 40, true, $errores);
    $normalizado = preg_replace('/[ .()\-]/u', '', $telefono) ?? '';
    if (!isset($errores['telefono']) && !preg_match('/\A\+?[0-9]{7,15}\z/', $normalizado)) {
        $errores['telefono'] = 'invalido';
    }
    return $normalizado;
}

function id_valido(mixed $valor): ?int
{
    if (!is_int($valor) && !is_string($valor)) {
        return null;
    }
    $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
    return $id === false ? null : $id;
}

function fecha_valida(mixed $fecha): bool
{
    return is_string($fecha) && preg_match('/\A([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})\z/', $fecha, $partes)
        && checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]);
}

function hora_valida(mixed $hora): bool
{
    return is_string($hora) && preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $hora) === 1;
}

function mes_valido(mixed $mes): bool
{
    return is_string($mes) && fecha_valida($mes . '-01');
}

function validar_texto(array $datos, string $campo, int $maximo, bool $obligatorio, array &$errores): string
{
    $valor = $datos[$campo] ?? '';
    $limpio = texto($valor);
    if (!is_string($valor) || !preg_match('//u', $valor) || str_contains($valor, "\0")) {
        $errores[$campo] = 'invalido';
    } elseif ($obligatorio && $limpio === '') {
        $errores[$campo] = 'requerido';
    } elseif (preg_match('/\A.{0,' . $maximo . '}\z/su', $limpio) !== 1) {
        $errores[$campo] = 'muy_largo';
    }
    return $limpio;
}
