<?php
namespace SIG\Controllers;

use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\View;
use SIG\Core\Session;
use SIG\Core\Database;
use SIG\Models\Descuento;
use SIG\Middleware\RoleMiddleware;

/**
 * Controlador de Configuración de Descuentos
 *
 * Solo el administrador configura descuentos (fecha, día, hora o rango;
 * clientes y productos específicos). El cajero solo ingresa el código en el POS.
 */
class DescuentoController
{
    private Descuento $model;
    private Session $session;

    public function __construct()
    {
        $this->model = new Descuento();
        $this->session = Session::getInstance();
    }

    /**
     * GET /descuentos/configuracion
     */
    public function index(Request $r): string
    {
        if (!RoleMiddleware::hasPermission('turnos.configurar')) {
            Response::error('No tienes permiso para configurar descuentos.', 403);
            return '';
        }

        $view = new View();
        return $view->render('descuentos/configuracion', [
            'title'      => 'Configuración de descuentos',
            'username'   => $this->session->get('username'),
            'userTipo'   => $this->session->getUserType(),
            'userImagen' => $this->session->get('user_imagen'),
        ]);
    }

    /**
     * GET /descuentos/configuracion/datos
     * Descuentos + catálogos para los selectores.
     */
    public function datos(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('turnos.configurar')) {
            Response::error('No tienes permiso para configurar descuentos.', 403);
            return;
        }

        $db = Database::getInstance();
        $productos = $db->select(
            "SELECT id_producto, codigo, descripcion, presentacion, valor_venta
             FROM vb_productos
             WHERE activo = 1
             ORDER BY descripcion ASC
             LIMIT 5000"
        );
        $clientes = $db->select(
            "SELECT id_cliente, nombre, documento
             FROM vb_clientes
             WHERE activo = 1
             ORDER BY nombre ASC"
        );

        Response::success([
            'descuentos' => $this->model->listar(),
            'productos'  => $productos,
            'clientes'   => $clientes,
            'dias'       => Descuento::DIAS_SEMANA,
            'tipos'      => Descuento::TIPOS,
            'ambitos_fecha' => Descuento::AMBITOS_FECHA,
        ]);
    }

    /**
     * POST /descuentos/configuracion/guardar
     */
    public function guardar(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('turnos.configurar')) {
            Response::error('No tienes permiso para configurar descuentos.', 403);
            return;
        }

        $data = $r->json() ?: $r->all();
        $id = (int)($data['id_descuento'] ?? 0);
        $data['id_usuario'] = $this->session->getUserId();

        try {
            $descuento = $this->model->guardar($data, $id);
            Response::success($descuento, $id > 0 ? 'Descuento actualizado correctamente.' : 'Descuento creado correctamente.');
        } catch (\InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (\DomainException $e) {
            Response::error($e->getMessage(), 409);
        } catch (\Throwable $e) {
            Response::error('No se pudo guardar el descuento: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /descuentos/configuracion/eliminar
     */
    public function eliminar(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('turnos.configurar')) {
            Response::error('No tienes permiso para configurar descuentos.', 403);
            return;
        }

        $data = $r->json() ?: $r->all();
        $id = (int)($data['id_descuento'] ?? 0);

        try {
            $this->model->eliminar($id);
            Response::success([], 'Descuento eliminado correctamente.');
        } catch (\InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (\DomainException $e) {
            Response::error($e->getMessage(), 409);
        }
    }

    /**
     * GET /descuentos/vigentes?fecha=&hora=
     * Descuentos activos y vigentes en este momento (para mostrar el campo de código en el POS).
     */
    public function vigentes(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('facturacion.crear')) {
            Response::error('No tienes permiso para facturar.', 403);
            return;
        }

        $fecha = (string)$r->get('fecha', '');
        $hora = (string)$r->get('hora', '');
        $descuentos = $this->model->vigentes($fecha !== '' ? $fecha : null, $hora !== '' ? $hora : null);

        $resumen = array_map(static function (array $d): array {
            return [
                'id_descuento' => (int)$d['id_descuento'],
                'nombre'       => (string)$d['nombre'],
                'tipo'         => (string)$d['tipo'],
                'valor'        => (float)$d['valor'],
                'tope'         => $d['tope'],
                'ambito_fecha' => (string)$d['ambito_fecha'],
                'fecha'        => $d['fecha'],
                'fecha_inicio' => $d['fecha_inicio'],
                'fecha_fin'    => $d['fecha_fin'],
                'dia_semana'   => $d['dia_semana'],
                'hora_inicio'  => $d['hora_inicio'],
                'hora_fin'     => $d['hora_fin'],
                'ambito_cliente'  => (string)$d['ambito_cliente'],
                'ambito_producto' => (string)$d['ambito_producto'],
                'productos'    => $d['productos'] ?? [],
                'clientes'     => $d['clientes'] ?? [],
            ];
        }, $descuentos);

        Response::success($resumen);
    }

    /**
     * POST /descuentos/validar
     * Valida un código contra el carrito actual y devuelve el monto a descontar.
     * Body: { codigo, id_cliente, productos: [{id_producto, subtotal}], fecha?, hora? }
     */
    public function validar(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('facturacion.crear')) {
            Response::error('No tienes permiso para facturar.', 403);
            return;
        }

        $data = $r->json() ?: $r->all();
        $codigo = (string)($data['codigo'] ?? '');
        $contexto = [
            'id_cliente' => (int)($data['id_cliente'] ?? 0),
            'productos'  => is_array($data['productos'] ?? null) ? $data['productos'] : [],
        ];

        try {
            $resultado = $this->model->validarCodigo(
                $codigo,
                $contexto,
                isset($data['fecha']) ? (string)$data['fecha'] : null,
                isset($data['hora']) ? (string)$data['hora'] : null
            );
            Response::success($resultado, $resultado['mensaje']);
        } catch (\Throwable $e) {
            Response::error('No se pudo validar el descuento: ' . $e->getMessage(), 500);
        }
    }
}
