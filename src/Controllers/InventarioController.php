<?php
namespace SIG\Controllers;

use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\View;
use SIG\Core\Session;
use SIG\Models\Inventario;

class InventarioController
{
    private Inventario $model;
    private Session $session;

    public function __construct()
    {
        $this->model   = new Inventario();
        $this->session = Session::getInstance();
    }

    public function index(Request $r): string
    {
        $view = new View();
        return $view->render('inventario/index', [
            'title' => 'Inventario',
            'resumen' => $this->model->resumen(),
            'stockBajo' => $this->model->stockBajo(),
            'puedeVerCierre' => \SIG\Middleware\RoleMiddleware::hasPermission('inventario.ver_cierre'),
            'puedeCerrar'    => \SIG\Middleware\RoleMiddleware::hasPermission('inventario.cerrar'),
            'puedeEditar'    => in_array($this->session->getUserType(), [0, 3], true),
            'username'   => $this->session->get('username'),
            'userTipo'   => $this->session->getUserType(),
            'userImagen' => $this->session->get('user_imagen'),
        ]);
    }

    public function listar(Request $r): void
    {
        $page = max(1, (int)$r->get('page', 1));
        $perPage = max(1, min(100, (int)$r->get('per_page', 25)));
        Response::success($this->model->listar(
            $page, $perPage, (string)$r->get('search', '')
        ));
    }

    public function adjust(Request $r): void
    {
        $data = $r->json() ?: $r->all();
        $idProducto = (int)($data['id_producto'] ?? 0);
        $unidad     = (int)($data['unidad'] ?? 0);
        $fraccion   = (int)($data['fraccion'] ?? 0);
        $observacion = $data['observacion'] ?? 'Ajuste manual';

        if ($idProducto <= 0 || $unidad < 0 || $fraccion < 0) {
            Response::error('Datos inválidos para el ajuste', 422);
        }

        $this->model->ajustar($idProducto, $unidad, $fraccion, $observacion, $this->session->getUserId());
        Response::success(null, 'Inventario ajustado correctamente');
    }

    public function resumen(Request $r): void
    {
        Response::success($this->model->resumen());
    }

    public function stockBajo(Request $r): void
    {
        Response::success($this->model->stockBajo());
    }

    public function sugerenciasReorden(Request $r): void
    {
        Response::success($this->model->sugerenciasReorden());
    }

    public function movimientos(Request $r): void
    {
        $id = (int)$r->param('id');
        $limite = (int)$r->get('limite', 20);
        $limite = ($limite > 0 && $limite <= 100) ? $limite : 20;
        $page = max(1, (int)$r->get('page', 1));

        Response::success($this->model->movimientos($id, $limite, $page));
    }

    /**
     * Reporte de inventario y rentabilidad por rango de fechas.
     * GET /inventario/reporte-por-fecha?desde=&hasta=&page=&per_page=&search=
     */
    public function reportePorFecha(Request $r): void
    {
        $desde = (string)$r->get('desde', date('Y-m-01'));
        $hasta = (string)$r->get('hasta', date('Y-m-d'));
        if (!$this->fechaValida($desde) || !$this->fechaValida($hasta)) {
            Response::error('Las fechas no son válidas', 422);
            return;
        }
        if ($desde > $hasta) {
            Response::error('La fecha inicial no puede ser mayor que la final', 422);
            return;
        }
        $page = max(1, (int)$r->get('page', 1));
        $perPage = max(1, min(100, (int)$r->get('per_page', 25)));
        $search = (string)$r->get('search', '');
        Response::success($this->model->reportePorFecha($desde, $hasta, $page, $perPage, $search));
    }

    /**
     * Exportar el reporte de inventario por fecha a Excel (CSV).
     * GET /inventario/reporte-por-fecha/exportar?desde=&hasta=&search=
     */
    public function exportarReportePorFecha(Request $r): void
    {
        if (!\SIG\Middleware\RoleMiddleware::hasPermission('reportes.exportar')) {
            Response::error('No tienes permiso para exportar reportes.', 403);
            return;
        }
        $desde = (string)$r->get('desde', date('Y-m-01'));
        $hasta = (string)$r->get('hasta', date('Y-m-d'));
        if (!$this->fechaValida($desde) || !$this->fechaValida($hasta)) {
            Response::error('Las fechas no son válidas', 422);
            return;
        }
        if ($desde > $hasta) {
            Response::error('La fecha inicial no puede ser mayor que la final', 422);
            return;
        }
        $search = (string)$r->get('search', '');
        $reporte = $this->model->reportePorFecha($desde, $hasta, 1, 100, $search);
        $productos = $reporte['data'];
        $totales = $reporte['totales'];
        // Exportar todos los registros del rango, no solo la primera página.
        $totalPaginas = (int)$reporte['totalPages'];
        if ($totalPaginas > 1) {
            $productos = [];
            for ($pagina = 1; $pagina <= $totalPaginas; $pagina++) {
                $paginaData = $this->model->reportePorFecha($desde, $hasta, $pagina, 100, $search);
                $productos = array_merge($productos, $paginaData['data']);
                $totales = $paginaData['totales'];
            }
        }
        $nombreArchivo = 'inventario_por_fecha_' . $desde . '_' . $hasta . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
        header('Cache-Control: no-cache');
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['REPORTE DE INVENTARIO Y RENTABILIDAD'], ';', '"', '');
        fputcsv($output, ['Desde', $desde, 'Hasta', $hasta], ';', '"', '');
        fputcsv($output, [], ';', '"', '');
        fputcsv($output, [
            'Código', 'Producto', 'Presentación', 'Stock actual (und)', 'Precio compra', 'Precio venta',
            'Precio unidad', 'Unidades vendidas', 'Unidades costo', 'Venta neta', 'IVA', 'Venta total', 'Costo de ventas',
            'Ganancia', 'Rentabilidad % (sobre costo)', 'Margen % (sobre venta)', 'Precio venta unitario', 'Margen unitario %', 'Capital invertido', 'Capital a venta', 'Lotes', 'Stock en lotes',
            'Lotes vencidos', 'Lotes próximos'
        ], ';', '"', '');
        foreach ($productos as $p) {
            $lotes = $p['lotes'] ?? [];
            $stockLotes = 0;
            $lotesVencidos = 0;
            $lotesProximos = 0;
            foreach ($lotes as $l) {
                $stockLotes += (int)$l['cantidad'];
                if ($l['estado'] === 'VENCIDO') $lotesVencidos++;
                if ($l['estado'] === 'PROXIMO') $lotesProximos++;
            }
            fputcsv($output, [
                $p['codigo'], $p['descripcion'], $p['presentacion'], $p['stock_unidad'],
                number_format((float)$p['valor_compra'], 2, '.', ''),
                number_format((float)$p['valor_venta'], 2, '.', ''),
                number_format((float)$p['valor_unidad'], 2, '.', ''),
                number_format((float)$p['unidades_vendidas'], 2, '.', ''),
                number_format((float)($p['unidades_costo'] ?? $p['unidades_vendidas']), 2, '.', ''),
                number_format((float)$p['venta_neta'], 2, '.', ''),
                number_format((float)$p['iva'], 2, '.', ''),
                number_format((float)$p['venta_total'], 2, '.', ''),
                number_format((float)$p['costo_ventas'], 2, '.', ''),
                number_format((float)$p['ganancia'], 2, '.', ''),
                number_format((float)($p['rentabilidad'] ?? 0), 2, '.', ''),
                number_format((float)$p['margen'], 2, '.', ''),
                number_format((float)($p['precio_venta_unitario'] ?? 0), 2, '.', ''),
                number_format((float)($p['margen_unitario'] ?? 0), 2, '.', ''),
                number_format((float)$p['capital_invertido'], 2, '.', ''),
                number_format((float)$p['capital_venta'], 2, '.', ''),
                count($lotes), $stockLotes, $lotesVencidos, $lotesProximos
            ], ';', '"', '');
        }
        fputcsv($output, [], ';', '"', '');
        $margenTotal = $totales['venta_neta'] > 0
            ? round(($totales['ganancia'] / $totales['venta_neta']) * 100, 2)
            : 0;
        $rentTotal = $totales['costo_ventas'] > 0
            ? round(($totales['ganancia'] / $totales['costo_ventas']) * 100, 2)
            : 0;
        fputcsv($output, [
            'TOTALES', '', '', $totales['stock_unidades'],
            '', '', '', number_format((float)$totales['unidades_vendidas'], 2, '.', ''),
            number_format((float)$totales['unidades_vendidas'], 2, '.', ''),
            number_format((float)$totales['venta_neta'], 2, '.', ''),
            number_format((float)$totales['iva'], 2, '.', ''),
            number_format((float)$totales['venta_total'], 2, '.', ''),
            number_format((float)$totales['costo_ventas'], 2, '.', ''),
            number_format((float)$totales['ganancia'], 2, '.', ''),
            number_format($rentTotal, 2, '.', ''),
            number_format($margenTotal, 2, '.', ''),
            '', '',
            number_format((float)$totales['capital_invertido'], 2, '.', ''),
            number_format((float)$totales['capital_venta'], 2, '.', ''),
            $totales['lotes'], '', $totales['lotes_vencidos'], $totales['lotes_proximos']
        ], ';', '"', '');
        fputcsv($output, [], ';', '"', '');
        fputcsv($output, ['DETALLE POR LOTE'], ';', '"', '');
        fputcsv($output, ['Código', 'Producto', 'Lote', 'Cantidad', 'Fecha vencimiento', 'Estado', 'Precio compra', 'Precio venta'], ';', '"', '');
        foreach ($productos as $p) {
            foreach (($p['lotes'] ?? []) as $l) {
                fputcsv($output, [
                    $p['codigo'], $p['descripcion'], $l['codigo_lote'], $l['cantidad'], $l['fecha_vencimiento'], $l['estado'],
                    number_format((float)$p['valor_compra'], 2, '.', ''),
                    number_format((float)$p['valor_venta'], 2, '.', '')
                ], ';', '"', '');
            }
        }
        fclose($output);
        exit;
    }

    /**
     * Movimientos de inventario en un rango de fechas
     * GET /inventario/movimientos-por-fecha?desde=&hasta=&tipo=&id_producto=
     */
    public function movimientosPorFecha(Request $r): void
    {
        $desde = (string)$r->get('desde', date('Y-m-01'));
        $hasta = (string)$r->get('hasta', date('Y-m-d'));
        $tipo  = (string)$r->get('tipo', 'TODOS');
        $idProducto = (int)$r->get('id_producto', 0);
        $page = max(1, (int)$r->get('page', 1));
        $perPage = max(1, min(100, (int)$r->get('per_page', 25)));

        if (!$this->fechaValida($desde) || !$this->fechaValida($hasta)) {
            Response::error('Las fechas no son válidas', 422);
        }
        if ($desde > $hasta) {
            Response::error('La fecha inicial no puede ser mayor que la final', 422);
        }

        Response::success($this->model->movimientosPorFecha($desde, $hasta, $tipo, $idProducto, $page, $perPage));
    }

    /**
     * Validar formato de fecha AAAA-MM-DD
     */
    private function fechaValida(string $fecha): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $fecha));
        return checkdate($m, $d, $y);
    }
}
