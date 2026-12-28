<?php
namespace SIG\Core;

/**
 * Registro central de errores de la aplicación.
 *
 * Guarda en var/logs/errores_YYYY-MM-DD.log todo lo que falle:
 *   - Excepciones no capturadas (\Throwable)
 *   - Errores de PHP (warnings, notices, deprecations, fatales)
 *   - Errores fatales que cortan la ejecución (register_shutdown_function)
 *   - Errores de base de datos (PDOException)
 *   - Errores de JavaScript del navegador (POST /api/logs/error)
 *
 * Cada entrada es una línea legible seguida de un bloque JSON con el contexto
 * (URL, método, usuario, archivo, línea, traza, datos de la petición).
 */
class ErrorLogger
{
    private static bool $registered = false;
    private static bool $errorReciente = false;

    /** Ruta absoluta del archivo de log del día. */
    public static function logFile(): string
    {
        $config = require __DIR__ . '/../config/app.php';
        $dir = rtrim($config['paths']['logs'], '/\\') . DIRECTORY_SEPARATOR;
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir . 'errores_' . date('Y-m-d') . '.log';
    }

    /**
     * Registrar un error con su contexto.
     *
     * @param array<string, mixed> $contexto
     */
    public static function log(string $tipo, string $mensaje, array $contexto = []): void
    {
        $archivo = self::logFile();
        $linea = '[' . date('Y-m-d H:i:s') . '] ' . strtoupper($tipo) . ': ' . $mensaje . PHP_EOL
            . json_encode($contexto, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)
            . PHP_EOL . str_repeat('-', 80) . PHP_EOL;

        @file_put_contents($archivo, $linea, FILE_APPEND | LOCK_EX);
    }

    /**
     * Registrar una excepción o error de PHP con su traza.
     *
     * @param array<string, mixed> $extra
     */
    public static function logThrowable(\Throwable $e, string $origen = 'EXCEPCION', array $extra = []): void
    {
        self::log($origen, get_class($e) . ': ' . $e->getMessage(), array_merge([
            'archivo' => $e->getFile(),
            'linea'   => $e->getLine(),
            'codigo'  => $e->getCode(),
            'traza'   => $e->getTraceAsString(),
            'peticion' => self::requestInfo(),
        ], $extra));
    }

    /**
     * Datos de la petición actual (sin contraseñas).
     *
     * @return array<string, mixed>
     */
    public static function requestInfo(): array
    {
        $body = $_POST;
        foreach (['password', 'contrasena', 'clave', 'token', 'csrf_token', 'password_hash'] as $sensible) {
            if (isset($body[$sensible])) {
                $body[$sensible] = '***';
            }
        }

        return [
            'metodo'  => $_SERVER['REQUEST_METHOD'] ?? 'CLI',
            'url'     => ($_SERVER['REQUEST_URI'] ?? ''),
            'ip'      => $_SERVER['REMOTE_ADDR'] ?? '',
            'usuario' => $_SESSION['username'] ?? ($_SESSION['id_usuario'] ?? null),
            'post'    => $body,
            'get'     => $_GET,
        ];
    }

    /**
     * Activar los manejadores globales. Se llama una sola vez al arrancar.
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    /**
     * Manejador de errores de PHP (warnings, notices, deprecations).
     * Devuelve false para que PHP siga con su comportamiento normal.
     */
    public static function handleError(int $errno, string $errstr, string $errfile = '', int $errline = 0): bool
    {
        if (!(error_reporting() & $errno)) {
            return false;
        }

        $nombres = [
            E_ERROR             => 'ERROR',
            E_WARNING           => 'WARNING',
            E_PARSE             => 'PARSE',
            E_NOTICE            => 'NOTICE',
            E_CORE_ERROR        => 'CORE_ERROR',
            E_CORE_WARNING      => 'CORE_WARNING',
            E_COMPILE_ERROR     => 'COMPILE_ERROR',
            E_COMPILE_WARNING   => 'COMPILE_WARNING',
            E_USER_ERROR        => 'USER_ERROR',
            E_USER_WARNING      => 'USER_WARNING',
            E_USER_NOTICE       => 'USER_NOTICE',
            E_RECOVERABLE_ERROR => 'RECOVERABLE_ERROR',
            E_DEPRECATED        => 'DEPRECATED',
            E_USER_DEPRECATED   => 'USER_DEPRECATED',
        ];
        $tipo = $nombres[$errno] ?? 'PHP_' . $errno;

        self::$errorReciente = true;
        self::log('PHP_' . $tipo, $errstr, [
            'archivo'  => $errfile,
            'linea'    => $errline,
            'peticion' => self::requestInfo(),
        ]);

        return false;
    }

    /**
     * Manejador de excepciones no capturadas.
     */
    public static function handleException(\Throwable $e): void
    {
        self::logThrowable($e, 'EXCEPCION_NO_CAPTURADA');

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }

        $env = getenv('APP_ENV') ?: 'development';
        if ($env === 'development') {
            echo json_encode([
                'success' => false,
                'message' => $e->getMessage(),
                'errors'  => [
                    'file'  => $e->getFile(),
                    'line'  => $e->getLine(),
                    'trace' => $e->getTraceAsString(),
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error interno del servidor'], JSON_UNESCAPED_UNICODE);
        }
    }

    /**
     * Captura errores fatales que cortan la ejecución (E_ERROR, E_PARSE, etc.).
     */
    public static function handleShutdown(): void
    {
        $error = error_get_last();
        if ($error === null) {
            return;
        }
        $fatales = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];
        if (!in_array($error['type'], $fatales, true)) {
            return;
        }
        if (self::$errorReciente) {
            return;
        }

        self::log('PHP_FATAL', $error['message'], [
            'archivo'  => $error['file'],
            'linea'    => $error['line'],
            'peticion' => self::requestInfo(),
        ]);
    }
}
