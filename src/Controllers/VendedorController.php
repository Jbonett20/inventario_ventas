<?php
namespace SIG\Controllers;

use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\View;
use SIG\Core\Session;
use SIG\Helpers\TextValidator;
use SIG\Models\Vendedor;
use SIG\Middleware\RoleMiddleware;

/**
 * Controlador de Vendedores
 *
 * Administra el catálogo de vendedores y el reporte de ventas por vendedor
 * (con cálculo de bono/comisión por rango de fechas).
 */
class VendedorController
{
    private Vendedor $model;
    private Session $session;

    public function __construct()
    {
        $this->model   = new Vendedor();
        $this->session = Session::getInstance();
    }

    public function index(Request $r): string
    {
        $view = new View();
        return $view->render('vendedores/index', [
            'title'         => 'Vendedores',
            'siguienteCodigo' => $this->model->siguienteCodigo(),
            'puedeEditar'   => RoleMiddleware::hasPermission('vendedores.gestion'),
            'username'      => $this->session->get('username'),
            'userTipo'      => $this->session->getUserType(),
            'userImagen'    => $this->session->get('user_imagen'),
        ]);
    }

    /**
     * GET /vendedores/listar?buscar=&activos=1
     */
    public function listar(Request $r): void
    {
        $buscar = trim((string)$r->get('buscar', ''));
        $activos = ((int)$r->get('activos', 0) === 1);

        Response::success($this->model->listar($activos, $buscar));
    }

    /**
     * GET /vendedores/buscar?q=  (usado por el POS)
     */
    public function buscar(Request $r): void
    {
        $q = trim((string)$r->get('q', ''));
        if ($q === '') {
            Response::success([]);
        }
        Response::success($this->model->buscar($q));
    }

    /**
     * GET /vendedores/siguiente-codigo
     */
    public function siguienteCodigo(Request $r): void
    {
        Response::success(['codigo' => $this->model->siguienteCodigo()]);
    }

    /**
     * POST /vendedores/guardar
     */
    public function guardar(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('vendedores.gestion')) {
            Response::error('No tiene permisos para gestionar vendedores', 403);
        }

        $data = $r->json() ?: $r->all();

        try {
            foreach (['nombre', 'codigo', 'cedula', 'telefono', 'email', 'direccion'] as $campo) {
                if (array_key_exists($campo, $data)) {
                    $limite = $campo === 'nombre' ? 150 : 100;
                    $data[$campo] = TextValidator::normalizeOptional((string)$data[$campo], $limite);
                }
            }

            $id = $this->model->guardar($data);
            $vendedor = $this->model->obtener($id);

            Response::success([
                'id_vendedor' => $id,
                'codigo'      => $vendedor['codigo'] ?? null,
            ], 'Vendedor guardado correctamente');
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    /**
     * POST /vendedores/eliminar
     */
    public function eliminar(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('vendedores.gestion')) {
            Response::error('No tiene permisos para gestionar vendedores', 403);
        }

        $data = $r->json() ?: $r->all();
        $id   = (int)($data['id_vendedor'] ?? 0);

        if ($id <= 0) {
            Response::error('Vendedor no válido', 422);
        }

        try {
            $res = $this->model->eliminar($id);
            Response::success($res, 'Vendedor eliminado correctamente');
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    /**
     * GET /vendedores/ventas?desde=&hasta=&comision=&solo_con_ventas=
     *
     * Reporte de cuánto vendió cada vendedor en el rango, con el bono
     * calculado según el porcentaje indicado (o el configurado por vendedor).
     */
    public function ventas(Request $r): void
    {
        $desde = (string)$r->get('desde', date('Y-m-01'));
        $hasta = (string)$r->get('hasta', date('Y-m-d'));

        if (!$this->fechaValida($desde) || !$this->fechaValida($hasta)) {
            Response::error('Las fechas no son válidas', 422);
        }
        if ($desde > $hasta) {
            Response::error('La fecha inicial no puede ser mayor que la final', 422);
        }

        $comisionParam = $r->get('comision', null);
        $comisionOverride = null;
        if ($comisionParam !== null && $comisionParam !== '') {
            $comisionOverride = (float)$comisionParam;
            if ($comisionOverride < 0 || $comisionOverride > 100) {
                Response::error('El porcentaje de bono debe estar entre 0 y 100', 422);
            }
        }

        $soloConVentas = ((int)$r->get('solo_con_ventas', 1) === 1);

        $filas = $this->model->ventasPorVendedor($desde, $hasta, $soloConVentas);

        $totalVendido = 0.0;
        $totalBono = 0.0;
        $totalVentas = 0;

        foreach ($filas as &$f) {
            $pct = ($comisionOverride !== null) ? $comisionOverride : $f['comision'];
            $f['comision_aplicada'] = round($pct, 2);
            $f['bono'] = round($f['total'] * $pct / 100, 2);

            $totalVendido += $f['total'];
            $totalBono += $f['bono'];
            $totalVentas += $f['ventas'];
        }
        unset($f);

        Response::success([
            'data'    => $filas,
            'desde'   => $desde,
            'hasta'   => $hasta,
            'totales' => [
                'vendedores'    => count($filas),
                'ventas'        => $totalVentas,
                'total_vendido' => round($totalVendido, 2),
                'total_bono'    => round($totalBono, 2),
                'comision_usada' => $comisionOverride,
            ],
        ]);
    }

    /**
     * GET /vendedores/detalle?desde=&hasta=&tipo=&id=
     * Facturas del vendedor en el rango
     */
    public function detalle(Request $r): void
    {
        $desde = (string)$r->get('desde', date('Y-m-01'));
        $hasta = (string)$r->get('hasta', date('Y-m-d'));
        $tipo  = ((string)$r->get('tipo', 'REGISTRADO') === 'USUARIO') ? 'USUARIO' : 'REGISTRADO';
        $id    = (int)$r->get('id', 0);

        if ($id <= 0) {
            Response::error('Vendedor no válido', 422);
        }
        if (!$this->fechaValida($desde) || !$this->fechaValida($hasta)) {
            Response::error('Las fechas no son válidas', 422);
        }

        Response::success($this->model->detalleVentas($desde, $hasta, $tipo, $id));
    }

    /**
     * GET /vendedores/reporte-contable?desde=&hasta=&id_turno=&id_usuario=&id_vendedor=&buscar=
     *
     * Reporte contable de ventas por vendedor con filtro por día y por turno.
     */
    public function reporteContable(Request $r): void
    {
        $desde = trim((string)$r->get('desde', ''));
        $hasta = trim((string)$r->get('hasta', ''));
        if ($desde !== '' && !$this->fechaValida($desde)) {
            Response::error('La fecha inicial no es válida', 422);
        }
        if ($hasta !== '' && !$this->fechaValida($hasta)) {
            Response::error('La fecha final no es válida', 422);
        }
        if ($desde !== '' && $hasta !== '' && $desde > $hasta) {
            Response::error('La fecha inicial no puede ser mayor que la final', 422);
        }

        $filtros = [
            'desde'       => $desde,
            'hasta'       => $hasta,
            'id_turno'    => (int)$r->get('id_turno', 0),
            'id_usuario'  => (int)$r->get('id_usuario', 0),
            'id_vendedor' => (int)$r->get('id_vendedor', 0),
            'buscar'      => trim((string)$r->get('buscar', '')),
            'pagina'      => max(1, (int)$r->get('pagina', 1)),
            'por_pagina'  => max(1, min(200, (int)$r->get('por_pagina', 10))),
            'pagina_turnos' => max(1, (int)$r->get('pagina_turnos', 1)),
            'por_pagina_turnos' => max(1, min(200, (int)$r->get('por_pagina_turnos', 10))),
            'pagina_vendedores' => max(1, (int)$r->get('pagina_vendedores', 1)),
            'por_pagina_vendedores' => max(1, min(200, (int)$r->get('por_pagina_vendedores', 10))),
        ];

        try {
            $reporte = $this->model->reporteContable($filtros);
            Response::success([
                'data'                  => $reporte['data'],
                'totales'               => $reporte['totales'],
                'paginacion'            => $reporte['paginacion'],
                'paginacion_turnos'     => $reporte['paginacion_turnos'],
                'paginacion_vendedores' => $reporte['paginacion_vendedores'],
                'filtros'               => $filtros,
            ]);
        } catch (\Throwable $e) {
            Response::error('No se pudo generar el reporte: ' . $e->getMessage(), 500);
        }
    }

    /**
     * GET /vendedores/reporte-contable/filtros?fecha=
     * Turnos (de la fecha indicada), cajeros y vendedores para los selectores.
     */
    public function reporteContableFiltros(Request $r): void
    {
        $fecha = trim((string)$r->get('fecha', ''));
        if ($fecha !== '' && !$this->fechaValida($fecha)) {
            Response::error('La fecha no es válida', 422);
        }

        Response::success([
            'turnos'     => $this->model->turnosParaFiltro($fecha !== '' ? $fecha : null),
            'cajeros'    => $this->model->cajerosParaFiltro(),
            'vendedores' => $this->model->vendedoresParaFiltro(),
        ]);
    }

    /**
     * GET /vendedores/reporte-contable/exportar?desde=&hasta=&id_turno=&id_usuario=&id_vendedor=&buscar=
     * Exporta el reporte contable a CSV (Excel).
     */
    public function exportarReporteContable(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('reportes.exportar')) {
            Response::error('No tienes permiso para exportar reportes.', 403);
            return;
        }

        $desde = trim((string)$r->get('desde', ''));
        $hasta = trim((string)$r->get('hasta', ''));
        if ($desde !== '' && !$this->fechaValida($desde)) {
            Response::error('La fecha inicial no es válida', 422);
        }
        if ($hasta !== '' && !$this->fechaValida($hasta)) {
            Response::error('La fecha final no es válida', 422);
        }
        if ($desde !== '' && $hasta !== '' && $desde > $hasta) {
            Response::error('La fecha inicial no puede ser mayor que la final', 422);
        }

        $filtros = [
            'desde'       => $desde,
            'hasta'       => $hasta,
            'id_turno'    => (int)$r->get('id_turno', 0),
            'id_usuario'  => (int)$r->get('id_usuario', 0),
            'id_vendedor' => (int)$r->get('id_vendedor', 0),
            'buscar'      => trim((string)$r->get('buscar', '')),
        ];

        $reporte = $this->model->reporteContableCompleto($filtros);
        $data = $reporte['data'];
        $totales = $reporte['totales'];

        $nombreArchivo = 'reporte_vendedores_' . ($desde !== '' ? $desde : 'inicio')
            . '_' . ($hasta !== '' ? $hasta : 'fin') . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
        header('Cache-Control: no-cache');
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

        $fecha = static fn(mixed $v): string => $v ? date('d/m/Y', strtotime((string)$v)) : '';
        $num = static fn(mixed $v): string => number_format((float)$v, 2, '.', '');

        fputcsv($output, ['REPORTE CONTABLE DE VENTAS POR VENDEDOR'], ';', '"', '');
        fputcsv($output, ['Desde', $desde !== '' ? $fecha($desde) : 'Inicio', 'Hasta', $hasta !== '' ? $fecha($hasta) : 'Fin'], ';', '"', '');
        fputcsv($output, [], ';', '"', '');
        fputcsv($output, [
            'Fecha', 'Hora', 'Factura', 'Vendedor', 'Código vendedor', 'Tipo vendedor',
            'Cliente', 'Documento cliente', 'Turno', 'Código turno', 'Cajero', 'Estado turno',
            'Tipo', 'Forma de pago', 'Subtotal', 'IVA', 'Descuento', 'Total', 'Ganancia',
            'Recibido', 'Cambio', 'Estado factura'
        ], ';', '"', '');

        foreach ($data as $f) {
            fputcsv($output, [
                $fecha($f['fecha']),
                $f['hora'] ?? '',
                $f['codigo'] ?? '',
                $f['vendedor_nombre'],
                $f['vendedor_codigo'],
                $f['vendedor_tipo'] === 'REGISTRADO' ? 'Registrado' : 'Usuario',
                $f['cliente_nombre'],
                $f['cliente_documento'],
                $f['id_turno'] !== null ? ('#' . $f['id_turno']) : 'Sin turno',
                $f['turno_codigo'] ?? '',
                $f['cajero_nombre'] ?? '',
                $f['turno_estado'] ?? '',
                $f['tipo'] ?? '',
                $f['tipo_pago'] ?? '',
                $num($f['subtotal']),
                $num($f['total_iva']),
                $num($f['descuento']),
                $num($f['total']),
                $num($f['ganancia']),
                $num($f['pago_recibido']),
                $num($f['cambio']),
                $f['estado'] ?? '',
            ], ';', '"', '');
        }

        fputcsv($output, [], ';', '"', '');
        fputcsv($output, [
            'TOTALES', '', '', '', '', '', '', '', '', '', '', '', '', '',
            $num($totales['subtotal']), $num($totales['iva']), $num($totales['descuento']),
            $num($totales['total']), $num($totales['ganancia']),
            $num($totales['pago_recibido']), $num($totales['cambio']),
            $totales['facturas'] . ' factura(s)'
        ], ';', '"', '');

        fputcsv($output, [], ';', '"', '');
        fputcsv($output, ['RESUMEN POR VENDEDOR'], ';', '"', '');
        fputcsv($output, ['Vendedor', 'Código', 'Tipo', 'Facturas', 'Total vendido', 'Ganancia'], ';', '"', '');
        foreach ($totales['vendedores'] as $v) {
            fputcsv($output, [
                $v['nombre'], $v['codigo'], $v['tipo'] === 'REGISTRADO' ? 'Registrado' : 'Usuario',
                $v['facturas'], $num($v['total']), $num($v['ganancia'])
            ], ';', '"', '');
        }

        fputcsv($output, [], ';', '"', '');
        fputcsv($output, ['RESUMEN POR TURNO'], ';', '"', '');
        fputcsv($output, ['Turno', 'Código', 'Cajero', 'Fecha turno', 'Estado', 'Facturas', 'Total vendido', 'Ganancia'], ';', '"', '');
        foreach ($totales['turnos'] as $t) {
            fputcsv($output, [
                $t['id_turno'] !== null ? ('#' . $t['id_turno']) : 'Sin turno',
                $t['turno_codigo'] ?? '',
                $t['cajero_nombre'] ?? '',
                $t['turno_fecha'] ? $fecha($t['turno_fecha']) : '',
                $t['turno_estado'] ?? '',
                $t['facturas'], $num($t['total']), $num($t['ganancia'])
            ], ';', '"', '');
        }

        fclose($output);
        exit;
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
