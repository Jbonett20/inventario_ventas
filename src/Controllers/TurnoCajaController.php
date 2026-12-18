<?php
namespace SIG\Controllers;

use DomainException;
use InvalidArgumentException;
use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\Session;
use SIG\Core\View;
use SIG\Middleware\RoleMiddleware;
use SIG\Models\TurnoCaja;
use SIG\Models\TurnoCajaConfig;

class TurnoCajaController
{
    private TurnoCaja $model;
    private Session $session;

    public function __construct()
    {
        $this->model = new TurnoCaja();
        $this->session = Session::getInstance();
    }

    public function abrir(Request $request): void
    {
        $userId = $this->session->getUserId();
        if ($userId === null) {
            Response::error('La sesión no tiene un cajero válido.', 401);
            return;
        }
        if (!RoleMiddleware::isAdmin()) {
            Response::error('Solo el administrador puede abrir turnos. Solicita que te asigne un turno activo.', 403);
            return;
        }

        $data = $request->json() ?: $request->all();
        $configModel = new TurnoCajaConfig();
        $idTurnoConfig = filter_var($data['id_turno_config'] ?? null, FILTER_VALIDATE_INT);
        $idTurnoConfig = ($idTurnoConfig !== false && $idTurnoConfig > 0) ? $idTurnoConfig : null;

        $codigoTurno = strtoupper(trim((string)($data['codigo_turno'] ?? '')));
        if ($idTurnoConfig === null && $codigoTurno !== '') {
            $porCodigo = $configModel->obtenerPorCodigo($codigoTurno);
            if ($porCodigo === null) {
                Response::error('El código de turno no existe.', 404);
                return;
            }
            $idTurnoConfig = (int)$porCodigo['id_turno_config'];
        }

        if ($idTurnoConfig === null) {
            Response::error('Indica el turno configurado (código o id) que deseas abrir.', 422);
            return;
        }

        $config = $configModel->obtener($idTurnoConfig);
        if ($config === null) {
            Response::error('El turno seleccionado no existe.', 404);
            return;
        }

        $idCajero = (int)($config['id_usuario'] ?? 0);
        if ($idCajero <= 0) {
            Response::error('El turno no tiene un cajero asignado.', 422);
            return;
        }

        try {
            $idTurno = $this->model->abrir($idCajero, (float)$config['base_diaria'], $idTurnoConfig);
            Response::success(
                ['id_turno' => $idTurno, 'id_usuario' => $idCajero, 'turno' => $this->model->obtenerAbierto($idCajero)],
                'Turno abierto correctamente para el cajero.'
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        }
    }

    public function resumenActual(Request $request): void
    {
        $userId = $this->session->getUserId();
        if ($userId === null) {
            Response::error('La sesión no tiene un cajero válido.', 401);
            return;
        }

        if (!RoleMiddleware::isCajero()) {
            Response::error('El administrador no tiene turno de caja.', 409);
            return;
        }

        $turno = $this->model->obtenerAbierto($userId);
        if ($turno === null) {
            Response::error('No tienes un turno de caja abierto.', 409);
            return;
        }

        $resumen = $this->model->resumen((int)$turno['id_turno']);
        $resumen['estado_turno'] = $turno['estado'];
        $resumen['pausado_en'] = $turno['pausado_en'] ?? null;
        $resumen['turno_nombre'] = $turno['turno_nombre'] ?? null;
        $resumen['hora_inicio_prevista'] = $turno['hora_inicio_prevista'] ?? null;
        $resumen['hora_fin_prevista'] = $turno['hora_fin_prevista'] ?? null;

        Response::success($resumen);
    }

    /**
     * GET /facturacion/turno/estado
     * Estado del turno del cajero autenticado para la vista de facturación.
     */
    public function estado(Request $request): void
    {
        $userId = $this->session->getUserId();
        if ($userId === null) {
            Response::error('La sesión no tiene un cajero válido.', 401);
            return;
        }

        if (!RoleMiddleware::isCajero()) {
            Response::success([
                'estado'     => 'ACTIVO',
                'mensaje'    => '',
                'turno'      => null,
                'config_hoy' => [],
            ]);
            return;
        }

        $estado = $this->model->estadoCajero($userId);
        Response::success([
            'estado'     => $estado['estado'],
            'mensaje'    => $estado['mensaje'],
            'turno'      => $estado['turno'],
            'config_hoy' => (new TurnoCajaConfig())->vigentesHoy(),
        ]);
    }

    public function pausar(Request $request): void
    {
        if (!RoleMiddleware::isAdmin()) {
            Response::error('Solo el administrador puede pausar turnos.', 403);
            return;
        }
        $userId = $this->session->getUserId();
        if ($userId === null) {
            Response::error('La sesión no tiene un cajero válido.', 401);
            return;
        }

        $data = $request->json() ?: $request->all();
        $motivo = isset($data['motivo']) ? (string)$data['motivo'] : null;

        try {
            $idTurno = $this->model->pausar($userId, $motivo);
            Response::success(
                ['id_turno' => $idTurno, 'turno' => $this->model->obtenerAbierto($userId)],
                'Turno pausado. No podrás facturar hasta reanudarlo.'
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        }
    }

    public function reanudar(Request $request): void
    {
        if (!RoleMiddleware::isAdmin()) {
            Response::error('Solo el administrador puede reanudar turnos.', 403);
            return;
        }
        $userId = $this->session->getUserId();
        if ($userId === null) {
            Response::error('La sesión no tiene un cajero válido.', 401);
            return;
        }

        try {
            $idTurno = $this->model->reanudar($userId);
            Response::success(
                ['id_turno' => $idTurno, 'turno' => $this->model->obtenerAbierto($userId)],
                'Turno reanudado correctamente.'
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        }
    }

    public function imprimir(Request $request): void
    {
        $idTurno = filter_var($request->param('id'), FILTER_VALIDATE_INT);
        if ($idTurno === false || $idTurno <= 0) {
            Response::error('El turno seleccionado no es válido.', 422);
            return;
        }

        $turno = $this->model->obtener($idTurno);
        if ($turno === null) {
            Response::error('No se encontró el turno solicitado.', 404);
            return;
        }

        $userId = $this->session->getUserId();
        $scope = RoleMiddleware::scopeUserId();
        if ($userId === null || ($scope !== null && (int)$turno['id_usuario'] !== $scope) || (!RoleMiddleware::isAdmin() && (int)$turno['id_usuario'] !== $userId)) {
            Response::error('El turno no pertenece al cajero autenticado.', 403);
            return;
        }
        if ($turno['estado'] !== 'CERRADO') {
            Response::error('El comprobante solo está disponible para turnos cerrados.', 409);
            return;
        }

        $resumen = $this->model->resumen($idTurno);
        $html = $this->construirComprobante($turno, $resumen);

        try {
            $pdf = $this->generarPdfComprobante($html, $idTurno);
            if (!defined('SIG_TESTING')) {
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="Recibo_caja_turno_' . $idTurno . '.pdf"');
                header('Content-Length: ' . strlen($pdf));
                header('Cache-Control: private, no-store');
            }
            echo $pdf;
        } catch (\Mpdf\MpdfException $e) {
            error_log('No se pudo generar el comprobante del turno ' . $idTurno . ': ' . $e->getMessage());
            Response::error('Error al generar el comprobante del turno.', 500);
            return;
        }
        exit;
    }

    /**
     * Genera el PDF del recibo de caja (ticket 80mm).
     */
    private function generarPdfComprobante(string $html, int $idTurno): string
    {
        $mpdf = new \Mpdf\Mpdf([
            'mode'          => 'utf-8',
            'format'        => [80, 297],
            'margin_left'   => 3,
            'margin_right'  => 3,
            'margin_top'    => 4,
            'margin_bottom' => 6,
            'tempDir'       => sys_get_temp_dir() . '/mpdf',
        ]);
        $mpdf->SetTitle('Recibo de caja - Turno ' . $idTurno);
        $mpdf->WriteHTML($html);
        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    /**
     * Construye el recibo de caja (formato ticket 80mm) con todo el detalle del turno.
     *
     * @param array<string, mixed> $turno
     * @param array<string, mixed> $resumen
     */
    private function construirComprobante(array $turno, array $resumen): string
    {
        $e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $d = static fn(mixed $v): string => '$' . number_format((float)$v, 2, ',', '.');
        $fechaHora = static function (mixed $v): string {
            if (!$v) {
                return '—';
            }
            $ts = strtotime((string)$v);
            return $ts ? date('d/m/Y H:i', $ts) : (string)$v;
        };

        $empresa = null;
        try {
            $empresa = \SIG\Core\Database::getInstance()->fetchOne(
                'SELECT nombre, nit, direccion, telefono FROM vb_empresa WHERE id_empresa = 1'
            );
        } catch (\Throwable $e) {
            $empresa = null;
        }
        $empresaNombre = (string)($empresa['nombre'] ?? 'Sistema Integral de Gestión');
        $empresaNit = (string)($empresa['nit'] ?? '');

        $idTurno = (int)$turno['id_turno'];
        $baseInicial = (float)($turno['base_inicial'] ?? 0);
        $baseDiaria = (float)($turno['base_diaria'] ?? $baseInicial);
        $efectivoEsperado = (float)($turno['efectivo_esperado'] ?? $resumen['efectivo_esperado'] ?? 0);
        $efectivoContado = (float)($turno['efectivo_contado'] ?? 0);
        $diferencia = (float)($turno['diferencia'] ?? ($efectivoContado - $efectivoEsperado));
        $ventasEfectivo = (float)($resumen['ventas_efectivo'] ?? 0);
        $devolucionEfectivo = (float)($resumen['devolucion_efectivo'] ?? 0);
        $egresoEfectivo = (float)($resumen['egreso_efectivo'] ?? 0);

        $diferenciaTexto = 'Sin diferencia';
        if (abs($diferencia) >= 0.005) {
            $diferenciaTexto = ($diferencia < 0 ? 'Faltante: -' : 'Sobrante: +') . $d($diferencia < 0 ? -$diferencia : $diferencia);
        }

        $metodos = array_unique(array_merge(
            array_keys($resumen['ventas_por_metodo'] ?? []),
            array_keys($resumen['devoluciones_por_metodo'] ?? []),
            array_keys($resumen['egresos_por_metodo'] ?? [])
        ));
        sort($metodos);

        $html = '<!doctype html><html><head><meta charset="utf-8"><style>
            @page{size:80mm 297mm;margin:0}
            body{font-family:"Courier New",monospace;font-size:9px;color:#000;margin:0;padding:0;width:74mm}
            .center{text-align:center}
            .header{border-bottom:1px dashed #000;padding-bottom:5px;margin-bottom:5px}
            .header h1{font-size:12px;margin:0;text-transform:uppercase}
            .header p{margin:1px 0;font-size:8px}
            .title{font-size:11px;font-weight:bold;margin:4px 0 1px;text-align:center}
            .subtitle{font-size:8px;text-align:center;margin:0 0 5px}
            .divider{border-bottom:1px dashed #000;margin:4px 0}
            table{width:100%;border-collapse:collapse}
            td,th{padding:1px 0;font-size:9px}
            th{text-align:left;border-bottom:1px solid #000;font-size:8px}
            .right{text-align:right}
            .total td{font-weight:bold;font-size:10px;border-top:1px solid #000;padding-top:2px}
            .section{font-weight:bold;font-size:9px;margin:5px 0 2px;text-transform:uppercase}
            .footer{text-align:center;font-size:7px;margin-top:8px;padding-top:4px;border-top:1px dashed #000}
            .firma{margin-top:18px;text-align:center;font-size:8px}
            .firma .linea{border-top:1px solid #000;width:80%;margin:0 auto 2px}
        </style></head><body>';

        $html .= '<div class="header center"><h1>' . $e($empresaNombre) . '</h1>';
        if ($empresaNit !== '') {
            $html .= '<p>NIT: ' . $e($empresaNit) . '</p>';
        }
        $html .= '<p>RECIBO DE CAJA · CIERRE DE TURNO</p></div>';

        $html .= '<div class="title">Turno #' . $idTurno . '</div>';
        $codigoTurno = (string)($turno['turno_codigo'] ?? '');
        $html .= '<div class="subtitle">' . $e($turno['turno_nombre'] ?? 'Turno de caja') . ($codigoTurno !== '' ? ' · Código: ' . $e($codigoTurno) : '') . '</div>';

        $html .= '<table><tbody>';
        $html .= '<tr><td>Cajero</td><td class="right">' . $e($turno['cajero_nombre'] ?? '') . '</td></tr>';
        $html .= '<tr><td>Fecha</td><td class="right">' . $e(date('d/m/Y', strtotime((string)$turno['fecha']))) . '</td></tr>';
        $html .= '<tr><td>Apertura</td><td class="right">' . $e($fechaHora($turno['abierto_en'] ?? null)) . '</td></tr>';
        $html .= '<tr><td>Cierre</td><td class="right">' . $e($fechaHora($turno['cerrado_en'] ?? null)) . '</td></tr>';
        if (!empty($turno['hora_inicio_prevista']) || !empty($turno['hora_fin_prevista'])) {
            $html .= '<tr><td>Horario programado</td><td class="right">' . $e(substr((string)($turno['hora_inicio_prevista'] ?? ''), 0, 5)) . ' - ' . $e(substr((string)($turno['hora_fin_prevista'] ?? ''), 0, 5)) . '</td></tr>';
        }
        $html .= '</tbody></table>';

        $html .= '<div class="divider"></div>';
        $html .= '<div class="section">Base diaria y efectivo</div>';
        $html .= '<table><tbody>';
        $html .= '<tr><td>Base diaria asignada</td><td class="right">' . $d($baseDiaria) . '</td></tr>';
        $html .= '<tr><td>Base inicial recibida</td><td class="right">' . $d($baseInicial) . '</td></tr>';
        $html .= '<tr><td>(+) Ventas en efectivo</td><td class="right">' . $d($ventasEfectivo) . '</td></tr>';
        $html .= '<tr><td>(-) Devoluciones en efectivo</td><td class="right">-' . $d($devolucionEfectivo) . '</td></tr>';
        $html .= '<tr><td>(-) Egresos en efectivo</td><td class="right">-' . $d($egresoEfectivo) . '</td></tr>';
        $html .= '<tr class="total"><td>Efectivo esperado</td><td class="right">' . $d($efectivoEsperado) . '</td></tr>';
        $html .= '<tr><td>Efectivo contado (entregado)</td><td class="right">' . $d($efectivoContado) . '</td></tr>';
        $html .= '<tr class="total"><td>Diferencia</td><td class="right">' . $e($diferenciaTexto) . '</td></tr>';
        $html .= '</tbody></table>';
        $html .= '<div class="subtitle" style="text-align:left;margin-top:2px">El cambio entregado ya está descontado de las ventas en efectivo.</div>';

        $html .= '<div class="divider"></div>';
        $html .= '<div class="section">Movimientos por método de pago</div>';
        $html .= '<table><thead><tr><th>Método</th><th class="right">Ventas</th><th class="right">Devol.</th><th class="right">Egresos</th></tr></thead><tbody>';
        foreach ($metodos as $metodo) {
            $html .= '<tr><td>' . $e($metodo) . '</td>';
            $html .= '<td class="right">' . $d($resumen['ventas_por_metodo'][$metodo] ?? 0) . '</td>';
            $html .= '<td class="right">' . $d($resumen['devoluciones_por_metodo'][$metodo] ?? 0) . '</td>';
            $html .= '<td class="right">' . $d($resumen['egresos_por_metodo'][$metodo] ?? 0) . '</td></tr>';
        }
        if (!$metodos) {
            $html .= '<tr><td colspan="4" class="center">Sin movimientos</td></tr>';
        }
        $html .= '</tbody></table>';

        $html .= '<div class="divider"></div>';
        $html .= '<div class="section">Resumen de ventas</div>';
        $html .= '<table><tbody>';
        $html .= '<tr><td>Facturas activas</td><td class="right">' . (int)($resumen['ventas_cantidad'] ?? 0) . '</td></tr>';
        $html .= '<tr><td>Total ventas del turno</td><td class="right">' . $d($resumen['ventas_total'] ?? 0) . '</td></tr>';
        $html .= '<tr><td>Cambio entregado</td><td class="right">' . $d($resumen['cambio_total'] ?? 0) . '</td></tr>';
        $html .= '</tbody></table>';

        $html .= '<div class="divider"></div>';
        $html .= '<div class="section">Transacciones del turno</div>';
        $html .= $this->tablaTransacciones($idTurno);

        $html .= '<div class="firma"><div class="linea"></div>Firma del cajero<br>' . $e($turno['cajero_nombre'] ?? '') . '</div>';
        $html .= '<div class="footer">' . $e($empresaNombre) . ($empresaNit !== '' ? ' · NIT: ' . $e($empresaNit) : '') . '<br>Recibo generado el ' . date('d/m/Y H:i') . '</div>';
        $html .= '</body></html>';

        return $html;
    }

    private function tablaTransacciones(int $idTurno): string
    {
        $db = \SIG\Core\Database::getInstance();
        $e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $d = static fn(mixed $v): string => '$' . number_format((float)$v, 2, ',', '.');
        $hora = static function (mixed $v): string {
            $ts = strtotime((string)$v);
            return $ts ? date('h:i A', $ts) : '';
        };

        $html = '';

        $facturas = $db->select(
            "SELECT f.id_factura, f.codigo, f.total, f.tipo_pago, f.estado, f.hora, f.created_at,
                    COALESCE(c.nombre, 'Consumidor final') AS cliente_nombre
             FROM vb_facturas f
             LEFT JOIN vb_clientes c ON c.id_cliente = f.id_cliente
             WHERE f.id_turno = :turno
             ORDER BY f.id_factura ASC",
            ['turno' => $idTurno]
        );
        $html .= '<div class="section" style="margin-top:3px">Ventas / facturas</div>';
        if ($facturas) {
            $html .= '<table><thead><tr><th>Hora</th><th>Factura</th><th class="right">Total</th></tr></thead><tbody>';
            foreach ($facturas as $f) {
                $estado = $f['estado'] === 'ANULADA' ? ' (ANULADA)' : '';
                $html .= '<tr><td>' . $e($hora($f['hora'] ?? $f['created_at'])) . '</td>';
                $html .= '<td>' . $e($f['codigo']) . $estado . '<br><span style="font-size:7px">' . $e($f['cliente_nombre']) . ' · ' . $e($f['tipo_pago']) . '</span></td>';
                $html .= '<td class="right">' . $d($f['total']) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<div class="subtitle" style="text-align:left">Sin facturas registradas.</div>';
        }

        $devoluciones = $db->select(
            "SELECT d.id_devolucion, d.codigo, d.total, d.tipo_pago, d.created_at
             FROM vb_devoluciones d
             WHERE d.id_turno = :turno
             ORDER BY d.id_devolucion ASC",
            ['turno' => $idTurno]
        );
        $html .= '<div class="section" style="margin-top:4px">Devoluciones</div>';
        if ($devoluciones) {
            $html .= '<table><thead><tr><th>Hora</th><th>Código</th><th class="right">Total</th></tr></thead><tbody>';
            foreach ($devoluciones as $dv) {
                $html .= '<tr><td>' . $e($hora($dv['created_at'])) . '</td>';
                $html .= '<td>' . $e($dv['codigo']) . '<br><span style="font-size:7px">' . $e($dv['tipo_pago']) . '</span></td>';
                $html .= '<td class="right">' . $d($dv['total']) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<div class="subtitle" style="text-align:left">Sin devoluciones.</div>';
        }

        $egresos = $db->select(
            "SELECT e.valor, e.metodo_pago, e.pagado_a, e.created_at
             FROM vb_egresos e
             WHERE e.id_turno = :turno
             ORDER BY e.id_egreso ASC",
            ['turno' => $idTurno]
        );
        $html .= '<div class="section" style="margin-top:4px">Egresos</div>';
        if ($egresos) {
            $html .= '<table><thead><tr><th>Hora</th><th>Detalle</th><th class="right">Valor</th></tr></thead><tbody>';
            foreach ($egresos as $eg) {
                $html .= '<tr><td>' . $e($hora($eg['created_at'])) . '</td>';
                $html .= '<td>' . $e($eg['pagado_a']) . '<br><span style="font-size:7px">' . $e($eg['metodo_pago']) . '</span></td>';
                $html .= '<td class="right">' . $d($eg['valor']) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<div class="subtitle" style="text-align:left">Sin egresos.</div>';
        }

        return $html;
    }

    public function reportes(Request $request): string
    {
        $session = $this->session;
        if (!RoleMiddleware::hasPermission('reportes.ver')) {
            Response::redirect('/');
        }
        return (new View())->render('turnos/reportes', [
            'title'      => 'Reporte de turnos',
            'username'   => $session->get('username'),
            'userTipo'   => $session->getUserType(),
            'userImagen' => $session->get('user_imagen'),
        ]);
    }

    public function reporte(Request $request): void
    {
        if (!RoleMiddleware::hasPermission('reportes.ver')) {
            Response::error('No tienes permiso para consultar reportes administrativos.', 403);
            return;
        }

        $agrupacion = (string)$request->get('agrupacion', 'dia');
        $inicio = (string)$request->get('inicio', date('Y-m-01'));
        $fin = (string)$request->get('fin', date('Y-m-d'));
        $pagina = max(1, (int)$request->get('pagina', 1));
        $porPagina = max(1, min(100, (int)$request->get('por_pagina', 10)));
        $paginaGrupo = max(1, (int)$request->get('pagina_grupo', 1));
        $porPaginaGrupo = max(1, min(100, (int)$request->get('por_pagina_grupo', 10)));
        $estado = (string)$request->get('estado', '');

        try {
            Response::success($this->model->reporte($agrupacion, $inicio, $fin, $pagina, $porPagina, $estado, $paginaGrupo, $porPaginaGrupo));
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    /**
     * GET /turnos/reportes/turno/{id}
     * Detalle completo de un turno: resumen, ventas, devoluciones y egresos.
     */
    public function reporteTurno(Request $request): void
    {
        if (!RoleMiddleware::hasPermission('reportes.ver')) {
            Response::error('No tienes permiso para consultar reportes administrativos.', 403);
            return;
        }

        $idTurno = filter_var($request->param('id'), FILTER_VALIDATE_INT);
        if ($idTurno === false || $idTurno <= 0) {
            Response::error('El turno seleccionado no es válido.', 422);
            return;
        }

        $turno = $this->model->obtener($idTurno);
        if ($turno === null) {
            Response::error('No se encontró el turno solicitado.', 404);
            return;
        }

        $resumen = $this->model->resumen($idTurno);
        $turno['ventas'] = [];
        $turno['devoluciones'] = [];
        $turno['egresos'] = [];

        $db = \SIG\Core\Database::getInstance();
        try {
            $turno['ventas'] = $db->select(
                "SELECT f.id_factura, f.codigo, f.hora, f.tipo_pago, f.total, f.estado,
                        COALESCE(c.nombre, 'Consumidor final') AS cliente_nombre
                 FROM vb_facturas f
                 LEFT JOIN vb_clientes c ON c.id_cliente = f.id_cliente
                 WHERE f.id_turno = :turno
                 ORDER BY f.id_factura ASC",
                ['turno' => $idTurno]
            );
            $turno['devoluciones'] = $db->select(
                "SELECT d.id_devolucion, d.codigo, d.tipo_pago, d.total, d.created_at
                 FROM vb_devoluciones d
                 WHERE d.id_turno = :turno
                 ORDER BY d.id_devolucion ASC",
                ['turno' => $idTurno]
            );
            $turno['egresos'] = $db->select(
                "SELECT e.id_egreso, e.pagado_a, e.metodo_pago, e.valor, e.created_at
                 FROM vb_egresos e
                 WHERE e.id_turno = :turno
                 ORDER BY e.id_egreso ASC",
                ['turno' => $idTurno]
            );
        } catch (\Throwable $e) {
            // El resumen del turno se conserva aunque falle el detalle de movimientos.
        }

        Response::success([
            'turno'        => $turno,
            'resumen'      => $resumen,
        ]);
    }

    public function cerrar(Request $request): void
    {
        $userId = $this->session->getUserId();
        if ($userId === null) {
            Response::error('La sesión no tiene un cajero válido.', 401);
            return;
        }

        $data = $request->json() ?: $request->all();
        $idTurno = filter_var($data['id_turno'] ?? null, FILTER_VALIDATE_INT);
        if ($idTurno !== false && $idTurno > 0 && RoleMiddleware::scopeUserId() !== null) {
            $turno = $this->model->obtener($idTurno);
            if ($turno !== null && (int)$turno['id_usuario'] !== $userId) {
                Response::error('El turno no pertenece al cajero autenticado.', 403);
                return;
            }
        }
        $efectivoContado = $data['efectivo_contado'] ?? null;
        if ($idTurno === false || $idTurno <= 0) {
            Response::error('El turno seleccionado no es válido.', 422);
            return;
        }
        if (!is_numeric($efectivoContado) || !is_finite((float)$efectivoContado)) {
            Response::error('Ingresa el efectivo contado para cerrar el turno.', 422);
            return;
        }

        try {
            $turno = $this->model->cerrar($userId, $idTurno, (float)$efectivoContado);
            $turno['comprobante_url'] = '/facturacion/turno/' . $idTurno . '/imprimir';
            $turno['comprobante_pdf_url'] = '/facturacion/turno/' . $idTurno . '/pdf';
            $turno['comprobante_html_url'] = '/facturacion/turno/' . $idTurno . '/comprobante';
            Response::success($turno, 'Turno cerrado correctamente.');
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        }
    }

    /**
     * GET /facturacion/turno/{id}/pdf
     * Descarga el recibo de caja como PDF.
     */
    public function pdf(Request $request): void
    {
        $idTurno = filter_var($request->param('id'), FILTER_VALIDATE_INT);
        if ($idTurno === false || $idTurno <= 0) {
            Response::error('El turno seleccionado no es válido.', 422);
            return;
        }
        $turno = $this->model->obtener($idTurno);
        if ($turno === null) {
            Response::error('No se encontró el turno solicitado.', 404);
            return;
        }
        $userId = $this->session->getUserId();
        $scope = RoleMiddleware::scopeUserId();
        if ($userId === null || ($scope !== null && (int)$turno['id_usuario'] !== $scope) || (!RoleMiddleware::isAdmin() && (int)$turno['id_usuario'] !== $userId)) {
            Response::error('El turno no pertenece al cajero autenticado.', 403);
            return;
        }
        if ($turno['estado'] !== 'CERRADO') {
            Response::error('El comprobante solo está disponible para turnos cerrados.', 409);
            return;
        }

        $resumen = $this->model->resumen($idTurno);
        $html = $this->construirComprobante($turno, $resumen);
        try {
            $pdf = $this->generarPdfComprobante($html, $idTurno);
            if (!defined('SIG_TESTING')) {
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="Recibo_caja_turno_' . $idTurno . '.pdf"');
                header('Content-Length: ' . strlen($pdf));
                header('Cache-Control: private, no-store');
            }
            echo $pdf;
        } catch (\Mpdf\MpdfException $e) {
            error_log('No se pudo generar el comprobante del turno ' . $idTurno . ': ' . $e->getMessage());
            Response::error('Error al generar el comprobante del turno.', 500);
            return;
        }
        exit;
    }

    /**
     * GET /facturacion/turno/{id}/comprobante
     * Vista HTML del recibo de caja lista para imprimir (como una factura).
     */
    public function comprobante(Request $request): void
    {
        $idTurno = filter_var($request->param('id'), FILTER_VALIDATE_INT);
        if ($idTurno === false || $idTurno <= 0) {
            Response::error('El turno seleccionado no es válido.', 422);
            return;
        }
        $turno = $this->model->obtener($idTurno);
        if ($turno === null) {
            Response::error('No se encontró el turno solicitado.', 404);
            return;
        }
        $userId = $this->session->getUserId();
        $scope = RoleMiddleware::scopeUserId();
        if ($userId === null || ($scope !== null && (int)$turno['id_usuario'] !== $scope) || (!RoleMiddleware::isAdmin() && (int)$turno['id_usuario'] !== $userId)) {
            Response::error('El turno no pertenece al cajero autenticado.', 403);
            return;
        }
        if ($turno['estado'] !== 'CERRADO') {
            Response::error('El comprobante solo está disponible para turnos cerrados.', 409);
            return;
        }

        $resumen = $this->model->resumen($idTurno);
        $html = $this->construirComprobante($turno, $resumen);
        if (!defined('SIG_TESTING')) {
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: private, no-store');
        }
        // Vista tipo factura: si se abre en una pestaña, usa el documento completo.
        if (!defined('SIG_TESTING') && !$this->session->get('turno_comprobante_embed')) {
            echo $this->construirComprobanteFactura($turno, $resumen);
            return;
        }
        echo $html;
    }

    /**
     * Documento HTML completo (tipo factura) con el recibo contable del turno.
     * Se usa cuando el cajero cierra el turno y se abre en una pestaña nueva.
     *
     * @param array<string, mixed> $turno
     * @param array<string, mixed> $resumen
     */
    private function construirComprobanteFactura(array $turno, array $resumen): string
    {
        $e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $d = static fn(mixed $v): string => '$' . number_format((float)$v, 2, ',', '.');
        $fechaHora = static function (mixed $v): string {
            if (!$v) {
                return '—';
            }
            $ts = strtotime((string)$v);
            return $ts ? date('d/m/Y H:i', $ts) : (string)$v;
        };

        $empresa = null;
        try {
            $empresa = \SIG\Core\Database::getInstance()->fetchOne(
                'SELECT nombre, nit, direccion, telefono FROM vb_empresa WHERE id_empresa = 1'
            );
        } catch (\Throwable $e) {
            $empresa = null;
        }
        $empresaNombre = (string)($empresa['nombre'] ?? 'Sistema Integral de Gestión');
        $empresaNit = (string)($empresa['nit'] ?? '');
        $empresaDireccion = (string)($empresa['direccion'] ?? '');
        $empresaTelefono = (string)($empresa['telefono'] ?? '');

        $idTurno = (int)$turno['id_turno'];
        $baseInicial = (float)($turno['base_inicial'] ?? 0);
        $baseDiaria = (float)($turno['base_diaria'] ?? $baseInicial);
        $efectivoEsperado = (float)($turno['efectivo_esperado'] ?? $resumen['efectivo_esperado'] ?? 0);
        $efectivoContado = (float)($turno['efectivo_contado'] ?? 0);
        $diferencia = (float)($turno['diferencia'] ?? ($efectivoContado - $efectivoEsperado));
        $ventasEfectivo = (float)($resumen['ventas_efectivo'] ?? 0);
        $devolucionEfectivo = (float)($resumen['devolucion_efectivo'] ?? 0);
        $egresoEfectivo = (float)($resumen['egreso_efectivo'] ?? 0);
        $diferenciaTexto = 'Sin diferencia';
        if (abs($diferencia) >= 0.005) {
            $diferenciaTexto = ($diferencia < 0 ? 'Faltante: -' : 'Sobrante: +') . $d($diferencia < 0 ? -$diferencia : $diferencia);
        }

        $metodos = array_unique(array_merge(
            array_keys($resumen['ventas_por_metodo'] ?? []),
            array_keys($resumen['devoluciones_por_metodo'] ?? []),
            array_keys($resumen['egresos_por_metodo'] ?? [])
        ));
        sort($metodos);

        $html = '<!doctype html><html lang="es"><head><meta charset="utf-8">';
        $html .= '<meta name="viewport" content="width=device-width, initial-scale=1">';
        $html .= '<title>Recibo de caja - Turno #' . $idTurno . '</title>';
        $html .= '<style>
            *{box-sizing:border-box}
            body{font-family:"Courier New",Courier,monospace;background:#eef1f5;color:#111;margin:0;padding:18px 8px}
            .ticket{width:80mm;max-width:100%;margin:0 auto;background:#fff;border:1px solid #cfd5dd;border-radius:6px;box-shadow:0 8px 24px rgba(0,0,0,.12);padding:12px 10px}
            .center{text-align:center}
            .right{text-align:right}
            .head{border-bottom:1px dashed #111;padding-bottom:8px;margin-bottom:8px;text-align:center}
            .head h1{font-size:14px;margin:0 0 3px;text-transform:uppercase;letter-spacing:.5px}
            .head p{margin:1px 0;font-size:10px}
            .title{font-size:12px;font-weight:bold;text-align:center;margin:8px 0 2px}
            .subtitle{font-size:10px;text-align:center;margin:0 0 8px}
            .divider{border-bottom:1px dashed #111;margin:8px 0}
            .section{font-size:10px;font-weight:bold;text-transform:uppercase;letter-spacing:.5px;margin:8px 0 4px}
            table{width:100%;border-collapse:collapse}
            td,th{font-size:10px;padding:2px 0;vertical-align:top}
            th{text-align:left;border-bottom:1px solid #111;font-size:9px;text-transform:uppercase}
            .kv td:first-child{color:#333}
            .kv td:last-child{text-align:right;font-weight:bold}
            .total td{font-weight:bold;border-top:1px solid #111;padding-top:4px}
            .ok{color:#166534}.bad{color:#b91c1c}.warn{color:#92400e}
            .note{font-size:9px;color:#555;margin-top:4px}
            .sign{margin-top:24px;text-align:center;font-size:10px}
            .sign .line{border-top:1px solid #111;width:80%;margin:0 auto 3px}
            .foot{text-align:center;font-size:9px;color:#555;margin-top:10px;padding-top:6px;border-top:1px dashed #111}
            @media print{body{background:#fff;padding:0}.ticket{border:0;box-shadow:none;width:80mm;max-width:none}}
        </style></head><body><div class="ticket">';
        $html .= '<div class="head"><h1>' . $e($empresaNombre) . '</h1>';
        if ($empresaNit !== '') {
            $html .= '<p>NIT: ' . $e($empresaNit) . '</p>';
        }
        if ($empresaDireccion !== '') {
            $html .= '<p>' . $e($empresaDireccion) . '</p>';
        }
        if ($empresaTelefono !== '') {
            $html .= '<p>Tel: ' . $e($empresaTelefono) . '</p>';
        }
        $html .= '<p>RECIBO DE CAJA · CIERRE DE TURNO</p></div>';

        $html .= '<div class="title">Turno #' . $idTurno . '</div>';
        $html .= '<div class="subtitle">' . $e($turno['turno_nombre'] ?? 'Turno de caja') . ($turno['turno_codigo'] ? ' · ' . $e($turno['turno_codigo']) : '') . '</div>';

        $html .= '<table class="kv"><tbody>';
        $html .= '<tr><td>Cajero</td><td>' . $e($turno['cajero_nombre'] ?? '') . '</td></tr>';
        $html .= '<tr><td>Fecha</td><td>' . $e(date('d/m/Y', strtotime((string)$turno['fecha']))) . '</td></tr>';
        $html .= '<tr><td>Apertura</td><td>' . $e($fechaHora($turno['abierto_en'] ?? null)) . '</td></tr>';
        $html .= '<tr><td>Cierre</td><td>' . $e($fechaHora($turno['cerrado_en'] ?? null)) . '</td></tr>';
        if (!empty($turno['hora_inicio_prevista']) || !empty($turno['hora_fin_prevista'])) {
            $html .= '<tr><td>Horario</td><td>' . $e(substr((string)($turno['hora_inicio_prevista'] ?? ''), 0, 5)) . ' - ' . $e(substr((string)($turno['hora_fin_prevista'] ?? ''), 0, 5)) . '</td></tr>';
        }
        $html .= '<tr><td>Estado</td><td>' . $e((string)($turno['estado'] ?? 'CERRADO')) . '</td></tr>';
        $html .= '</tbody></table>';

        $html .= '<div class="divider"></div>';
        $html .= '<div class="section">Base diaria y efectivo</div>';
        $html .= '<table class="kv"><tbody>';
        $html .= '<tr><td>Base diaria asignada</td><td>' . $d($baseDiaria) . '</td></tr>';
        $html .= '<tr><td>Base inicial recibida</td><td>' . $d($baseInicial) . '</td></tr>';
        $html .= '<tr><td>(+) Ventas en efectivo</td><td>' . $d($ventasEfectivo) . '</td></tr>';
        $html .= '<tr><td>(-) Devoluciones en efectivo</td><td>-' . $d($devolucionEfectivo) . '</td></tr>';
        $html .= '<tr><td>(-) Egresos en efectivo</td><td>-' . $d($egresoEfectivo) . '</td></tr>';
        $html .= '<tr class="total"><td>Efectivo esperado</td><td>' . $d($efectivoEsperado) . '</td></tr>';
        $html .= '<tr><td>Efectivo contado</td><td>' . $d($efectivoContado) . '</td></tr>';
        $html .= '<tr class="total"><td>Diferencia</td><td class="' . (abs($diferencia) < 0.005 ? 'ok' : ($diferencia < 0 ? 'bad' : 'warn')) . '">' . $e($diferenciaTexto) . '</td></tr>';
        $html .= '</tbody></table>';
        $html .= '<div class="note">El cambio entregado ya está descontado de las ventas en efectivo.</div>';

        $html .= '<div class="divider"></div>';
        $html .= '<div class="section">Movimientos por método de pago</div>';
        $html .= '<table><thead><tr><th>Método</th><th class="right">Ventas</th><th class="right">Devol.</th><th class="right">Egresos</th></tr></thead><tbody>';
        foreach ($metodos as $metodo) {
            $html .= '<tr><td>' . $e($metodo) . '</td><td class="right">' . $d($resumen['ventas_por_metodo'][$metodo] ?? 0) . '</td><td class="right">' . $d($resumen['devoluciones_por_metodo'][$metodo] ?? 0) . '</td><td class="right">' . $d($resumen['egresos_por_metodo'][$metodo] ?? 0) . '</td></tr>';
        }
        if (!$metodos) {
            $html .= '<tr><td colspan="4" class="center">Sin movimientos</td></tr>';
        }
        $html .= '</tbody></table>';

        $html .= '<div class="divider"></div>';
        $html .= '<div class="section">Resumen de ventas</div>';
        $html .= '<table class="kv"><tbody>';
        $html .= '<tr><td>Facturas activas</td><td>' . (int)($resumen['ventas_cantidad'] ?? 0) . '</td></tr>';
        $html .= '<tr><td>Total ventas del turno</td><td>' . $d($resumen['ventas_total'] ?? 0) . '</td></tr>';
        $html .= '<tr><td>Cambio entregado</td><td>' . $d($resumen['cambio_total'] ?? 0) . '</td></tr>';
        $html .= '</tbody></table>';

        $html .= '<div class="divider"></div>';
        $html .= '<div class="section">Transacciones del turno</div>';
        $db = \SIG\Core\Database::getInstance();
        $facturas = $db->select(
            "SELECT f.id_factura, f.codigo, f.total, f.tipo_pago, f.estado, f.hora, f.created_at,
                    COALESCE(c.nombre, 'Consumidor final') AS cliente_nombre
             FROM vb_facturas f
             LEFT JOIN vb_clientes c ON c.id_cliente = f.id_cliente
             WHERE f.id_turno = :turno
             ORDER BY f.id_factura ASC",
            ['turno' => $idTurno]
        );
        $html .= '<div class="section" style="margin-top:2px">Ventas / facturas</div>';
        if ($facturas) {
            $html .= '<table><thead><tr><th>Hora</th><th>Factura</th><th class="right">Total</th></tr></thead><tbody>';
            foreach ($facturas as $f) {
                $estado = $f['estado'] === 'ANULADA' ? ' (ANULADA)' : '';
                $hora = $f['hora'] ?? $f['created_at'] ?? '';
                $html .= '<tr><td>' . $e($hora) . '</td><td>' . $e($f['codigo']) . $estado . '<br><span style="font-size:8px">' . $e($f['cliente_nombre']) . ' · ' . $e($f['tipo_pago']) . '</span></td><td class="right">' . $d($f['total']) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<div class="note">Sin facturas registradas.</div>';
        }

        $devoluciones = $db->select(
            "SELECT d.id_devolucion, d.codigo, d.total, d.tipo_pago, d.created_at
             FROM vb_devoluciones d
             WHERE d.id_turno = :turno
             ORDER BY d.id_devolucion ASC",
            ['turno' => $idTurno]
        );
        $html .= '<div class="section">Devoluciones</div>';
        if ($devoluciones) {
            $html .= '<table><thead><tr><th>Hora</th><th>Código</th><th class="right">Total</th></tr></thead><tbody>';
            foreach ($devoluciones as $dv) {
                $html .= '<tr><td>' . $e($fechaHora($dv['created_at'])) . '</td><td>' . $e($dv['codigo']) . '<br><span style="font-size:8px">' . $e($dv['tipo_pago']) . '</span></td><td class="right">' . $d($dv['total']) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<div class="note">Sin devoluciones.</div>';
        }

        $egresos = $db->select(
            "SELECT e.valor, e.metodo_pago, e.pagado_a, e.created_at
             FROM vb_egresos e
             WHERE e.id_turno = :turno
             ORDER BY e.id_egreso ASC",
            ['turno' => $idTurno]
        );
        $html .= '<div class="section">Egresos</div>';
        if ($egresos) {
            $html .= '<table><thead><tr><th>Hora</th><th>Detalle</th><th class="right">Valor</th></tr></thead><tbody>';
            foreach ($egresos as $eg) {
                $html .= '<tr><td>' . $e($fechaHora($eg['created_at'])) . '</td><td>' . $e($eg['pagado_a']) . '<br><span style="font-size:8px">' . $e($eg['metodo_pago']) . '</span></td><td class="right">' . $d($eg['valor']) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<div class="note">Sin egresos.</div>';
        }

        $html .= '<div class="sign"><div class="line"></div>Firma del cajero<br>' . $e($turno['cajero_nombre'] ?? '') . '</div>';
        $html .= '<div class="foot">' . $e($empresaNombre) . ($empresaNit !== '' ? ' · NIT: ' . $e($empresaNit) : '') . '<br>Recibo generado el ' . date('d/m/Y H:i') . '</div>';
        $html .= '</div></body></html>';
        return $html;
    }
}
