<?php
namespace SIG\Controllers;

use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\View;
use SIG\Core\Session;
use SIG\Models\Credito;
use SIG\Middleware\RoleMiddleware;

class CreditoController
{
    private Credito $model;
    private Session $session;
    public function __construct() { $this->model = new Credito(); $this->session = Session::getInstance(); }

    public function index(Request $r): string
    {
        if (!RoleMiddleware::hasPermission('creditos.gestion')) {
            Response::error('No tienes permiso para acceder a créditos.', 403);
            return '';
        }
        return (new View())->render('creditos/index', ['title' => 'Créditos']);
    }

    public function listar(Request $r): void
    {
        Response::success($this->model->listar(
            (int)$r->get('page', 1),
            25,
            (string)$r->get('estado', ''),
            RoleMiddleware::scopeUserId()
        ));
    }

    public function store(Request $r): void
    {
        $data = $r->json() ?: $r->all();
        if (empty($data['id_cliente']) || !isset($data['valor_total'])) {
            Response::error('Cliente y valor total requeridos', 422);
            return;
        }
        if (!is_numeric($data['valor_total']) || (float)$data['valor_total'] <= 0) {
            Response::error('El valor total del crédito debe ser mayor que cero', 422);
            return;
        }
        try {
            $id = $this->model->crear($data, (int)$this->session->getUserId());
            Response::success(['id' => $id], 'Crédito creado');
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public function abonar(Request $r): void
    {
        $data = $r->json() ?: $r->all();
        $id = (int)($data['id_credito'] ?? 0);
        $valor = (float)($data['valor'] ?? 0);
        if ($id <= 0 || $valor <= 0) Response::error('Datos inválidos', 422);

        try {
            if ($this->model->obtener($id, RoleMiddleware::scopeUserId()) === null) {
                Response::error('Crédito no encontrado', 404);
            }
            $this->model->abonar($id, $valor, (int)$this->session->getUserId());
            Response::success(null, 'Abono registrado');
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    /**
     * Inhabilitar un crédito (deja de contar en cartera y no permite abonos)
     * POST /creditos/inhabilitar
     */
    public function inhabilitar(Request $r): void
    {
        $data = $r->json() ?: $r->all();
        $id = (int)($data['id_credito'] ?? 0);
        $motivo = (string)($data['motivo'] ?? '');

        if ($id <= 0) {
            Response::error('Crédito no válido', 422);
        }

        try {
            $this->model->inhabilitar($id, $motivo, $this->session->getUserId());
            Response::success(null, 'Crédito inhabilitado');
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    /**
     * Reactivar un crédito inhabilitado
     * POST /creditos/reactivar
     */
    public function reactivar(Request $r): void
    {
        $data = $r->json() ?: $r->all();
        $id = (int)($data['id_credito'] ?? 0);

        if ($id <= 0) {
            Response::error('Crédito no válido', 422);
        }

        try {
            $this->model->reactivar($id, $this->session->getUserId());
            Response::success(null, 'Crédito reactivado');
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    public function abonos(Request $r): void
    {
        $id = (int)$r->param('id');
        if ($this->model->obtener($id, RoleMiddleware::scopeUserId()) === null) {
            Response::error('Crédito no encontrado', 404);
            return;
        }
        Response::success($this->model->abonos($id));
    }
}
