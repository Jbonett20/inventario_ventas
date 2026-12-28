<?php
namespace SIG\Controllers;

use SIG\Core\ErrorLogger;
use SIG\Core\Request;
use SIG\Core\Response;

/**
 * Recibe los errores de JavaScript del navegador y los guarda en el log
 * general de errores (var/logs/errores_YYYY-MM-DD.log).
 */
class LogController
{
    /**
     * POST /api/logs/error
     * Body JSON: { mensaje, tipo, archivo, linea, columna, stack, url }
     */
    public function errorJs(Request $request): void
    {
        $data = $request->json() ?: $request->all();

        $mensaje = trim((string)($data['mensaje'] ?? ''));
        if ($mensaje === '') {
            Response::success(null, 'Sin mensaje');
            return;
        }

        ErrorLogger::log('JS_ERROR', mb_substr($mensaje, 0, 2000), [
            'tipo'    => mb_substr((string)($data['tipo'] ?? 'error'), 0, 100),
            'archivo' => mb_substr((string)($data['archivo'] ?? ''), 0, 500),
            'linea'   => (int)($data['linea'] ?? 0),
            'columna' => (int)($data['columna'] ?? 0),
            'stack'   => mb_substr((string)($data['stack'] ?? ''), 0, 4000),
            'url'     => mb_substr((string)($data['url'] ?? ($_SERVER['REQUEST_URI'] ?? '')), 0, 500),
            'peticion' => ErrorLogger::requestInfo(),
        ]);

        Response::success(null, 'Registrado');
    }
}
