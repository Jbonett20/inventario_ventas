<?php
namespace SIG\Controllers;

use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Models\Caducidad;
use SIG\Models\Configuracion;
use SIG\Models\Producto;
use SIG\Middleware\RoleMiddleware;

/**
 * Controlador de Caducidad de productos
 *
 * Permite registrar y editar lotes con fecha de caducidad, consultar los
 * productos próximos a vencer y configurar con cuántos meses se avisa.
 */
class CaducidadController
{
    private Caducidad $model;
    private Configuracion $configuracion;
    private Producto $productoModel;

    public function __construct()
    {
        $this->model = new Caducidad();
        $this->configuracion = new Configuracion();
        $this->productoModel = new Producto();
    }

    /**
     * API: Resumen de productos vencidos y próximos a vencer
     * GET /caducidad/resumen?meses=1
     */
    public function resumen(Request $request): void
    {
        $meses = (int)$request->get('meses', 0);
        Response::success($this->model->resumen($meses));
    }

    /**
     * API: Productos con lotes vencidos o próximos a vencer
     * GET /caducidad/proximos?meses=1&estado=TODOS&buscar=
     */
    public function proximos(Request $request): void
    {
        $meses  = (int)$request->get('meses', 0);
        $estado = (string)$request->get('estado', 'TODOS');
        $buscar = (string)$request->get('buscar', '');

        Response::success([
            'meses_general' => $this->configuracion->mesesAvisoCaducidad(),
            'productos'     => $this->model->proximosAVencer($meses, $estado, $buscar),
        ]);
    }

    /**
     * API: Lotes de un producto
     * GET /caducidad/producto/{id}
     */
    public function porProducto(Request $request): void
    {
        $id = (int)$request->param('id');

        try {
            Response::success($this->model->lotesDeProducto($id));
        } catch (\RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        }
    }

    /**
     * API: Crear o actualizar un lote
     * POST /caducidad/lote/guardar
     * { id_producto, id_lote?, codigo_lote, cantidad, fecha_vencimiento }
     */
    public function guardarLote(Request $request): void
    {
        if (!RoleMiddleware::hasPermission('productos.editar')) {
            Response::error('No tiene permiso para modificar la caducidad de los productos', 403);
        }

        $data = $request->json() ?: $request->all();
        $idProducto = (int)($data['id_producto'] ?? 0);
        $idLote = (int)($data['id_lote'] ?? 0);

        if ($idProducto <= 0) {
            Response::error('Seleccione un producto', 422);
        }

        try {
            $id = $this->model->guardarLote($idProducto, $data);
            $datos = $this->model->lotesDeProducto($idProducto);

            Response::success(
                ['id_lote' => $id, 'lotes' => $datos['lotes']],
                $idLote > 0 ? 'Fecha de caducidad actualizada' : 'Lote registrado correctamente'
            );
        } catch (\InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (\RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        } catch (\Throwable $e) {
            Response::error('Error al guardar el lote: ' . $e->getMessage(), 500);
        }
    }

    /**
     * API: Eliminar un lote
     * POST /caducidad/lote/eliminar
     * { id_lote }
     */
    public function eliminarLote(Request $request): void
    {
        if (!RoleMiddleware::hasPermission('productos.editar')) {
            Response::error('No tiene permiso para modificar la caducidad de los productos', 403);
        }

        $data = $request->json() ?: $request->all();
        $idLote = (int)($data['id_lote'] ?? 0);

        if ($idLote <= 0) {
            Response::error('Lote no válido', 422);
        }

        $this->model->eliminarLote($idLote);
        Response::success(null, 'Lote eliminado');
    }

    /**
     * API: Meses de aviso configurados (general y por producto)
     * GET /caducidad/configuracion
     */
    public function configuracion(Request $request): void
    {
        Response::success($this->model->configuracionAvisos());
    }

    /**
     * API: Guardar los meses de aviso
     * POST /caducidad/configuracion
     * { meses_aviso?, id_producto?, umbral? }
     *
     * Con id_producto se guarda el umbral de ese producto (umbral vacío = usar
     * el general). Sin id_producto se cambia el valor general del sistema.
     */
    public function guardarConfiguracion(Request $request): void
    {
        if (!RoleMiddleware::hasPermission('productos.editar')) {
            Response::error('No tiene permiso para cambiar la configuración de caducidad', 403);
        }

        $data = $request->json() ?: $request->all();
        $idProducto = (int)($data['id_producto'] ?? 0);

        try {
            if ($idProducto > 0) {
                $umbral = $data['umbral'] ?? null;
                $meses = ($umbral === null || $umbral === '') ? null : (int)$umbral;
                if ($meses !== null && !in_array($meses, Configuracion::MESES_AVISO, true)) {
                    Response::error('El aviso solo puede ser de 1, 2 o 3 meses', 422);
                }

                $this->productoModel->actualizarUmbralCaducidad($idProducto, $meses);
                Response::success(
                    ['umbral' => $meses],
                    'Aviso de caducidad del producto actualizado'
                );
            }

            $meses = (int)($data['meses_aviso'] ?? 0);
            $this->configuracion->guardarMesesAvisoCaducidad($meses);
            Response::success(
                ['meses_aviso' => $meses],
                'Aviso general de caducidad actualizado a ' . $meses . ' mes(es)'
            );
        } catch (\InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        }
    }
}
