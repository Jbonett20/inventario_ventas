<?php
namespace SIG\Middleware;

use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\Session;

/**
 * Middleware de Roles y Permisos
 * 
 * Verifica que el usuario autenticado tenga el rol/perfil necesario
 * para acceder a una ruta o recurso específico.
 * 
 * Uso en Router:
 *   $router->get('/configuracion', 'ConfigController@index', ['SIG\Middleware\RoleMiddleware:admin']);
 *   $router->get('/facturar', 'FacturaController@index', ['SIG\Middleware\RoleMiddleware:cajero|admin']);
 */
class RoleMiddleware
{
    private const ROLE_MAP = [
        'admin'      => 0,
        'cajero'     => 1,
        'inventario' => 2,
        'superadmin' => 3,
    ];

    private string $permisos = '';

    /** Restringe el acceso por rol. En las rutas: RoleMiddleware:permiso|otro_permiso. */
    public function setParameters(string $permisos): void
    {
        $this->permisos = $permisos;
    }

    public function handle(Request $request): bool
    {
        if (Session::getInstance()->getUserType() === null) {
            if ($request->isAjax()) {
                Response::error("No autorizado", 403);
            }
            Response::redirect("/login");
            return false;
        }
        if ($this->permisos === "") {
            return true;
        }
        foreach (explode("|", $this->permisos) as $permiso) {
            if (self::hasPermission(trim($permiso))) {
                return true;
            }
        }
        if ($request->isAjax()) {
            Response::error("No tienes permiso para realizar esta acción.", 403);
        } else {
            http_response_code(403);
            echo "<!DOCTYPE html><html lang=\"es\"><head><meta charset=\"utf-8\"><title>Acceso restringido</title></head><body style=\"font-family:sans-serif;text-align:center;padding:60px\"><h1>403</h1><p>No tienes permiso para acceder a esta sección.</p><p><a href=\"" . htmlspecialchars($request->getBasePath() . "/", ENT_QUOTES, "UTF-8") . "\">Volver al inicio</a></p></body></html>";
        }
        return false;
    }

    public static function hasPermission(string $permiso): bool
    {
        $roles = require __DIR__ . '/../config/roles.php';
        $userTipo = Session::getInstance()->getUserType();
        if ($userTipo === null) {
            return false;
        }

        return in_array($userTipo, $roles['permisos'][$permiso] ?? [], true);
    }

    public static function isCajero(): bool
    {
        return Session::getInstance()->getUserType() === 1;
    }

    /** @return int|null Usuario al que se limita la consulta; null para roles con acceso general. */
    public static function scopeUserId(): ?int
    {
        return self::isCajero() ? Session::getInstance()->getUserId() : null;
    }

    /**
     * Verificar si el usuario es administrador
     */
    public static function isAdmin(): bool
    {
        $session = Session::getInstance();
        return $session->getUserType() === 0;
    }

    /**
     * Verificar si el usuario tiene un rol específico
     * 
     * @param string|int $role Nombre o ID del rol
     * @return bool
     */
    public static function hasRole(string|int $role): bool
    {
        $session = Session::getInstance();
        
        if (is_string($role)) {
            $role = self::ROLE_MAP[$role] ?? -1;
        }

        return $session->getUserType() === $role;
    }

    /**
     * Obtener el nombre del rol del usuario actual
     */
    public static function getRoleName(): string
    {
        $roles = require __DIR__ . '/../config/roles.php';
        $session = Session::getInstance();
        $userTipo = $session->getUserType();

        return $roles['roles'][$userTipo]['nombre'] ?? 'Desconocido';
    }
}
