<?php
namespace SIG\Core;

/**
 * Clase Response - Manejo de respuestas HTTP
 * 
 * Envía respuestas JSON, redirecciones, y establece
 * cabeceras de seguridad automáticamente.
 */
class Response
{
    /**
     * Enviar respuesta JSON
     *
     * @param array<string, string> $headers
     */
    public static function json(mixed $data, int $status = 200, array $headers = []): void
    {
        self::setSecurityHeaders();
        if (!defined('SIG_TESTING')) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            // Los listados deben reflejar siempre el estado actual de la BD
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');

            foreach ($headers as $key => $value) {
                header("{$key}: {$value}");
            }
        }

        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!defined('SIG_TESTING')) {
            exit;
        }
    }

    /**
     * Enviar respuesta JSON de éxito
     */
    public static function success(mixed $data = null, string $message = 'Operación exitosa', int $status = 200): void
    {
        self::json([
            'success' => true,
            'message' => $message,
            'data'    => $data,
        ], $status);
    }

    /**
     * Enviar respuesta JSON de error
     */
    public static function error(string $message, int $status = 400, mixed $errors = null): void
    {
        $response = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== null) {
            $response['errors'] = $errors;
        }

        self::json($response, $status);
    }

    /**
     * Redireccionar a una URL
     */
    public static function redirect(string $url, int $status = 302): void
    {
        // Si la URL empieza con /, anteponer la ruta base
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            $basePath = '';
            if (isset($_SERVER['SCRIPT_NAME'])) {
                $basePath = dirname($_SERVER['SCRIPT_NAME']);
                $basePath = ($basePath === '/' || $basePath === '\\') ? '' : $basePath;
            }
            $url = $basePath . $url;
        }

        if (!defined('SIG_TESTING')) {
            http_response_code($status);
            header("Location: {$url}");
        }
        if (!defined('SIG_TESTING')) {
            exit;
        }
    }

    /**
     * Redireccionar con mensaje flash en sesión
     */
    public static function redirectWith(string $url, string $type, string $message): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['flash'][$type] = $message;
        self::redirect($url);
    }

    /**
     * Renderizar una vista
     *
     * @param array<string, mixed> $data
     */
    public static function view(string $view, array $data = [], string $layout = 'main'): void
    {
        $viewInstance = new View();
        echo $viewInstance->render($view, $data, $layout);
        exit;
    }

    /**
     * Descargar un archivo
     */
    public static function download(string $filePath, ?string $filename = null): void
    {
        if (!file_exists($filePath)) {
            self::error('Archivo no encontrado', 404);
        }

        $filename = $filename ?? basename($filePath);
        
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: no-cache');
        
        readfile($filePath);
        exit;
    }

    /**
     * Establecer cabeceras de seguridad
     */
    private static function setSecurityHeaders(): void
    {
        if (!headers_sent() && !defined('SIG_TESTING')) {
            header('Content-Type: text/html; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
            header('X-XSS-Protection: 1; mode=block');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            
            if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
                header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
            }
        }
    }

}
