<?php
namespace SIG\Controllers;

use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\View;
use SIG\Helpers\TextValidator;
use SIG\Models\Cliente;

class ClienteController
{
    private Cliente $model;

    public function __construct() { $this->model = new Cliente(); }

    public function index(Request $request): string
    {
        if (!\SIG\Middleware\RoleMiddleware::hasPermission('clientes.crear')) {
            Response::error('No tienes permiso para administrar clientes.', 403);
            return '';
        }
        $view = new View();
        return $view->render('clientes/index', ['title' => 'Clientes']);
    }

    public function listar(Request $request): void
    {
        if (!\SIG\Middleware\RoleMiddleware::hasPermission('clientes.consultar')) {
            Response::error('No tienes permiso para consultar clientes.', 403);
            return;
        }
        $page    = max(1, (int)$request->get('page', 1));
        $perPage = (int)$request->get('perPage', 25);
        $perPage = $perPage > 0 ? min($perPage, 500) : 25;
        $search  = $request->get('search', '');
        Response::success($this->model->listar($page, $perPage, $search));
    }

    public function search(Request $request): void
    {
        if (!\SIG\Middleware\RoleMiddleware::hasPermission('clientes.consultar')) {
            Response::error('No tienes permiso para consultar clientes.', 403);
            return;
        }
        $q = $request->get('q', '');
        Response::success($this->model->buscar($q));
    }

    public function obtener(Request $request): void
    {
        if (!\SIG\Middleware\RoleMiddleware::hasPermission('clientes.consultar')) {
            Response::error('No tienes permiso para consultar clientes.', 403);
            return;
        }
        $id = (int)$request->param('id');
        $c = $this->model->obtenerPorId($id);
        if (!$c) { Response::error('Cliente no encontrado', 404); }
        Response::success($c);
    }

    public function store(Request $request): void
    {
        if (!\SIG\Middleware\RoleMiddleware::hasPermission('clientes.crear')) {
            Response::error('No tienes permiso para administrar clientes.', 403);
            return;
        }
        $data = $request->json() ?: $request->all();
        $id   = (int)($data['id_cliente'] ?? 0);

        if (empty($data['documento']) || empty($data['nombre'])) {
            Response::error('Documento y nombre son requeridos', 422);
        }

        try {
            $data['documento'] = TextValidator::normalize((string)$data['documento'], 15);
            $data['nombre'] = TextValidator::normalize((string)$data['nombre'], 150);
            foreach (['direccion', 'telefono', 'email', 'observaciones'] as $campo) {
                if (array_key_exists($campo, $data)) {
                    $limite = $campo === 'observaciones' ? 500 : 150;
                    $data[$campo] = TextValidator::normalizeOptional((string)$data[$campo], $limite);
                }
            }

            if ($id > 0) {
                $this->model->actualizar($id, $data);
                Response::success(null, 'Cliente actualizado');
            } else {
                $newId = $this->model->crear($data);
                Response::success(['id' => $newId], 'Cliente creado');
            }
        } catch (\InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (\Exception $e) {
            Response::error('Error: ' . $e->getMessage(), 500);
        }
    }

    public function delete(Request $request): void
    {
        if (!\SIG\Middleware\RoleMiddleware::hasPermission('clientes.editar')) {
            Response::error('No tienes permiso para administrar clientes.', 403);
            return;
        }
        $id = (int)($request->json()['id_cliente'] ?? 0);
        if ($id <= 0) { Response::error('ID inválido'); }
        $this->model->eliminar($id);
        Response::success(null, 'Cliente eliminado');
    }
}
