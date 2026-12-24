<?php
namespace SIG\Controllers;

use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\View;
use SIG\Core\Session;
use SIG\Core\Database;
use SIG\Middleware\RoleMiddleware;
use SIG\Models\TurnoCaja;

class BalanceController
{
    private Session $session;
    private Database $db;

    public function __construct()
    {
        $this->session = Session::getInstance();
        $this->db      = Database::getInstance();
    }

    public function index(Request $r): string
    {
        $view = new View();
        return $view->render('balance/index', [
            'title' => 'Balance Diario',
            'puedeCerrar' => RoleMiddleware::hasPermission('balance.cerrar'),
        ]);
    }

    /**
     * API: Resumen del balance para una fecha
     */
    public function resumen(Request $r): void
    {
        $fecha = $this->fechaValida($r->get('fecha', date('Y-m-d')));
        if ($fecha === null) {
            Response::error('Fecha no válida', 422);
            return;
        }
        $scope = RoleMiddleware::scopeUserId();
        if (RoleMiddleware::isAdmin() && ($turnoAdmin = (new TurnoCaja())->obtenerAbierto((int)$this->session->getUserId())) !== null) {
            $scope = (int)$this->session->getUserId();
        }
        if ($scope !== null) {
            $datos = $this->datosBalance($fecha, $scope);
            $datos['propietario'] = (string)$this->session->get('username');
            Response::success($datos);
            return;
        }

        // Base diaria: se toma de los turnos de caja abiertos/cerrados ese día
        $base = $this->db->fetchOne(
            "SELECT COALESCE(SUM(base_inicial), 0) AS total FROM vb_turnos_caja WHERE fecha = :fecha",
            ['fecha' => $fecha]
        );
        $turnos = $this->db->fetchOne(
            "SELECT COUNT(*) AS cantidad,
                    SUM(CASE WHEN estado = 'ABIERTO' THEN 1 ELSE 0 END) AS abiertos
             FROM vb_turnos_caja WHERE fecha = :fecha",
            ['fecha' => $fecha]
        );

        // Ventas del día
        $ventas = $this->db->fetchOne(
            "SELECT COALESCE(COUNT(*), 0) AS cantidad, COALESCE(SUM(total), 0) AS total,
                    COALESCE(SUM(cambio), 0) AS total_cambio, COALESCE(SUM(ganancia), 0) AS total_ganancia
             FROM vb_facturas WHERE fecha = :fecha AND estado = 'ACTIVA'",
            ['fecha' => $fecha]
        );

        // Devoluciones del día
        // OJO: al efectivo de la caja solo le baja lo que se devolvió EN EFECTIVO.
        // Lo devuelto por Nequi/Daviplata no toca el dinero físico.
        // Si una devolución no tiene forma registrada, se asume efectivo.
        $devoluciones = $this->db->fetchOne(
            "SELECT COALESCE(COUNT(*), 0) AS cantidad,
                    COALESCE(SUM(d.total), 0) AS total,
                    COALESCE(SUM(CASE WHEN p.dev_efectivo IS NULL THEN d.total ELSE p.dev_efectivo END), 0) AS total_efectivo
             FROM vb_devoluciones d
             LEFT JOIN (
                SELECT id_devolucion,
                       SUM(CASE WHEN metodo = 'EFECTIVO' THEN monto ELSE 0 END) AS dev_efectivo
                FROM vb_devoluciones_pagos
                GROUP BY id_devolucion
             ) p ON p.id_devolucion = d.id_devolucion
             WHERE d.fecha = :fecha",
            ['fecha' => $fecha]
        );

        // Egresos del día
        $egresos = $this->db->fetchOne(
            "SELECT COALESCE(COUNT(*), 0) AS cantidad, COALESCE(SUM(valor), 0) AS total
             FROM vb_egresos WHERE fecha = :fecha",
            ['fecha' => $fecha]
        );

        // Facturas anuladas del día
        $anuladas = $this->db->fetchOne(
            "SELECT COALESCE(COUNT(*), 0) AS cantidad, COALESCE(SUM(total), 0) AS total
             FROM vb_facturas WHERE fecha = :fecha AND estado = 'ANULADA'",
            ['fecha' => $fecha]
        );

        // Cierre del día (si existe)
        $cierre = $this->db->fetchOne(
            "SELECT id_cierre, periodo, fecha_desde, fecha_hasta, fecha_cierre, estado
             FROM vb_cierres_inventario WHERE fecha_cierre = :fecha",
            ['fecha' => $fecha]
        );

        $totalBase = (float)($base['total'] ?? 0);
        $totalVentas = (float)($ventas['total'] ?? 0);
        $totalCambio = (float)($ventas['total_cambio'] ?? 0);
        $totalGanancia = (float)($ventas['total_ganancia'] ?? 0);
        $totalDevoluciones = (float)($devoluciones['total'] ?? 0);
        $totalDevEfectivo = (float)($devoluciones['total_efectivo'] ?? 0);
        $totalEgresos = (float)($egresos['total'] ?? 0);
        $totalAnuladas = (float)($anuladas['total'] ?? 0);

        $pagosEfectivo = $this->db->fetchOne(
            "SELECT COALESCE(SUM(pg.monto), 0) AS total
             FROM vb_facturas_pagos pg JOIN vb_facturas f ON f.id_factura = pg.id_factura
             WHERE f.fecha = :fecha AND f.estado = 'ACTIVA' AND UPPER(TRIM(pg.metodo)) = 'EFECTIVO'",
            ['fecha' => $fecha]
        );
        $egresosEfectivo = $this->db->fetchOne(
            "SELECT COALESCE(SUM(valor), 0) AS total FROM vb_egresos
             WHERE fecha = :fecha AND UPPER(TRIM(metodo_pago)) = 'EFECTIVO'",
            ['fecha' => $fecha]
        );
        // Los pagos en efectivo ya descuentan el cambio. Otros medios no ingresan a esta caja.
        $saldoEsperado = round($totalBase + (float)($pagosEfectivo['total'] ?? 0) - $totalDevEfectivo - (float)($egresosEfectivo['total'] ?? 0), 2);

        Response::success([
            'fecha'          => $fecha,
            'base_diaria'    => $totalBase,
            'turnos'         => [
                'cantidad' => (int)($turnos['cantidad'] ?? 0),
                'abiertos' => (int)($turnos['abiertos'] ?? 0),
            ],
            'ventas'         => [
                'cantidad'     => (int)($ventas['cantidad'] ?? 0),
                'total'        => $totalVentas,
                'total_cambio' => $totalCambio,
                'ganancia'     => $totalGanancia,
            ],
            'devoluciones'   => [
                'cantidad'       => (int)($devoluciones['cantidad'] ?? 0),
                'total'          => $totalDevoluciones,
                'total_efectivo' => $totalDevEfectivo,
            ],
            'egresos'        => [
                'cantidad' => (int)($egresos['cantidad'] ?? 0),
                'total'    => $totalEgresos,
            ],
            'anuladas'       => [
                'cantidad' => (int)($anuladas['cantidad'] ?? 0),
                'total'    => $totalAnuladas,
            ],
            'ventas_efectivo' => (float)($pagosEfectivo['total'] ?? 0),
            'egresos_efectivo' => (float)($egresosEfectivo['total'] ?? 0),
            'saldo_esperado' => $saldoEsperado,
            'cerrado'        => $cierre ? true : false,
            'cierre'         => $cierre,
        ]);
    }

    /**
     * API: Detalle de transacciones del día
     */
    public function detalle(Request $r): void
    {
        $fecha = $this->fechaValida($r->get('fecha', date('Y-m-d')));
        if ($fecha === null) {
            Response::error('Fecha no válida', 422);
            return;
        }
        $tipo  = $r->get('tipo', 'facturas');
        if (!in_array($tipo, ['facturas', 'devoluciones', 'egresos'], true)) {
            Response::error('Tipo inválido', 422);
            return;
        }
        $userId = $this->session->getUserId();
        if ($userId === null) {
            Response::error('La sesión no tiene un usuario válido.', 401);
            return;
        }
        $scope = RoleMiddleware::scopeUserId();
        if (RoleMiddleware::isAdmin() && (new TurnoCaja())->obtenerAbierto((int)$this->session->getUserId()) !== null) {
            $scope = (int)$this->session->getUserId();
        }
        $propietario = $scope !== null ? ' AND COALESCE(t.id_usuario, f.id_vendedor) = :propietario' : '';
        $propietarioEgreso = $scope !== null ? ' AND e.id_usuario = :propietario' : '';
        $propietarioDev = $scope !== null ? ' AND d.id_usuario = :propietario' : '';
        $params = ['fecha' => $fecha];
        if ($scope !== null) {
            $params['propietario'] = $scope;
        }

        switch ($tipo) {
            case 'facturas':
                $data = $this->db->select(
                    "SELECT f.id_factura, f.codigo, f.fecha, f.hora, f.tipo, f.tipo_pago,
                            f.total, f.cambio, f.descuento, f.estado,
                            c.nombre AS cliente_nombre
                     FROM vb_facturas f
                     LEFT JOIN vb_clientes c ON f.id_cliente = c.id_cliente
                     LEFT JOIN vb_turnos_caja t ON f.id_turno = t.id_turno
                     WHERE f.fecha = :fecha {$propietario}
                     ORDER BY f.hora ASC",
                    $params
                );
                if ($scope !== null) {
                    foreach ($data as &$fila) {
                        unset($fila['ganancia']);
                    }
                    unset($fila);
                }
                break;
            case 'devoluciones':
                $data = $this->db->select(
                    "SELECT d.*, f.codigo AS factura_codigo, c.nombre AS cliente_nombre
                     FROM vb_devoluciones d
                     LEFT JOIN vb_facturas f ON d.id_factura = f.id_factura
                     LEFT JOIN vb_clientes c ON d.id_cliente = c.id_cliente
                     WHERE d.fecha = :fecha {$propietarioDev}
                     ORDER BY d.created_at ASC",
                    $params
                );
                break;
            case 'egresos':
                $data = $this->db->select(
                    "SELECT e.*, te.nombre AS tipo_egreso_nombre
                     FROM vb_egresos e
                     LEFT JOIN vb_tipos_egreso te ON e.id_tipo_egreso = te.id_tipo_egreso
                     WHERE e.fecha = :fecha {$propietarioEgreso}
                     ORDER BY e.created_at ASC",
                    $params
                );
                break;
            default:
                Response::error('Tipo inválido', 422);
                return;
        }

        Response::success($data);
    }

    /**
     * API: Cerrar el día
     *
     * Se apoya en el modelo de cierre de inventario para que el cierre diario
     * quede igual de completo que los demás (ventas, devoluciones, ingresos,
     * egresos y capital del inventario).
     */
    public function cerrar(Request $r): void
    {
        $data  = $r->json() ?: $r->all();
        $fecha = $this->fechaValida($data['fecha'] ?? date('Y-m-d'));
        if ($fecha === null) {
            Response::error('Fecha no válida', 422);
            return;
        }
        if ($fecha !== date('Y-m-d')) {
            Response::error('Solo se puede cerrar la fecha actual.', 422);
            return;
        }
        if (!RoleMiddleware::isAdmin() && !(new TurnoCaja())->obtenerAbierto((int)$this->session->getUserId())) {
            Response::error('No tienes un turno de caja abierto.', 409);
            return;
        }

        try {
            $res = (new \SIG\Models\CierreInventario())->cerrar(
                $fecha,
                $fecha,
                'DIARIO',
                $this->session->getUserId(),
                'Cierre del día desde Balance Diario'
            );

            Response::success(['id_cierre' => $res['id_cierre']], 'Día cerrado correctamente');
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
        }
    }

    private function fechaValida(mixed $fecha): ?string
    {
        if (!is_string($fecha) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha)) {
            return null;
        }
        $partes = explode('-', $fecha);
        return checkdate((int)$partes[1], (int)$partes[2], (int)$partes[0]) ? $fecha : null;
    }

    /** @return array<string, mixed> */
    private function datosBalance(string $fecha, ?int $idUsuario): array
    {
        $filtro = $idUsuario !== null ? ' AND id_usuario = :propietario' : '';
        $params = ['fecha' => $fecha];
        if ($idUsuario !== null) {
            $params['propietario'] = $idUsuario;
        }
        $turnoCaja = new TurnoCaja();
        $base = $this->db->fetchOne(
            "SELECT COALESCE(SUM(base_inicial), 0) AS total FROM vb_turnos_caja WHERE fecha = :fecha {$filtro}",
            $params
        );
        $turnos = $this->db->select(
            "SELECT id_turno, fecha, abierto_en, cerrado_en, estado, base_inicial, efectivo_esperado, efectivo_contado, diferencia
             FROM vb_turnos_caja WHERE fecha = :fecha {$filtro} ORDER BY id_turno ASC",
            $params
        );
        $filtroVenta = $idUsuario !== null ? ' AND COALESCE(t.id_usuario, f.id_vendedor) = :propietario' : '';
        $ventas = $this->db->fetchOne(
            "SELECT COUNT(*) AS cantidad, COALESCE(SUM(f.total), 0) AS total, COALESCE(SUM(f.cambio), 0) AS cambio
             FROM vb_facturas f LEFT JOIN vb_turnos_caja t ON f.id_turno = t.id_turno
             WHERE f.fecha = :fecha AND f.estado = 'ACTIVA' {$filtroVenta}",
            $params
        );
        $devoluciones = $this->db->fetchOne(
            "SELECT COUNT(*) AS cantidad, COALESCE(SUM(total), 0) AS total
             FROM vb_devoluciones WHERE fecha = :fecha {$filtro}",
            $params
        );
        $egresos = $this->db->fetchOne(
            "SELECT COUNT(*) AS cantidad, COALESCE(SUM(valor), 0) AS total
             FROM vb_egresos WHERE fecha = :fecha {$filtro}",
            $params
        );
        $pagos = $turnoCaja->totalesPorMetodo($this->db->select(
            "SELECT UPPER(TRIM(pg.metodo)) AS metodo, COALESCE(SUM(pg.monto), 0) AS total
             FROM vb_facturas_pagos pg JOIN vb_facturas f ON f.id_factura = pg.id_factura
             LEFT JOIN vb_turnos_caja t ON f.id_turno = t.id_turno
             WHERE f.fecha = :fecha AND f.estado = 'ACTIVA' {$filtroVenta}
             GROUP BY UPPER(TRIM(pg.metodo))",
            $params
        ));
        $egresosEfectivo = $this->db->fetchOne(
            "SELECT COALESCE(SUM(valor), 0) AS total FROM vb_egresos
             WHERE fecha = :fecha AND UPPER(TRIM(metodo_pago)) = 'EFECTIVO' {$filtro}",
            $params
        );
        $devEfectivo = $this->db->fetchOne(
            "SELECT COALESCE(SUM(CASE WHEN p.dev_efectivo IS NULL THEN d.total ELSE p.dev_efectivo END), 0) AS total
             FROM vb_devoluciones d
             LEFT JOIN (SELECT id_devolucion, SUM(CASE WHEN UPPER(TRIM(metodo)) = 'EFECTIVO' THEN monto ELSE 0 END) AS dev_efectivo
                        FROM vb_devoluciones_pagos GROUP BY id_devolucion) p ON p.id_devolucion = d.id_devolucion
             WHERE d.fecha = :fecha {$filtro}",
            $params
        );
        $totalBase = (float)($base['total'] ?? 0);
        $totalVentas = (float)($ventas['total'] ?? 0);
        $totalCambio = (float)($ventas['cambio'] ?? 0);
        $totalDev = (float)($devoluciones['total'] ?? 0);
        $totalDevEfectivo = (float)($devEfectivo['total'] ?? 0);
        $totalEgresos = (float)($egresos['total'] ?? 0);
        $efectivoEgresos = (float)($egresosEfectivo['total'] ?? 0);
        $efectivoVentas = (float)($pagos['EFECTIVO'] ?? 0);
        $saldo = round($totalBase + $efectivoVentas - $totalDevEfectivo - $efectivoEgresos, 2);
        // Para consultar días ya cerrados, mostrar el efectivo contado de cada turno.
        if ($turnos !== [] && !in_array('ABIERTO', array_column($turnos, 'estado'), true)) {
            $saldo = round(array_sum(array_map(static fn(array $t): float => (float)($t['efectivo_contado'] ?? 0), $turnos)), 2);
        }
        $medios = [];
        foreach ($pagos as $metodo => $monto) {
            if ($metodo !== 'EFECTIVO' && abs($monto) > 0.009) {
                $medios[] = ['metodo' => $metodo, 'ventas' => $monto];
            }
        }
        return [
            'fecha' => $fecha,
            'base_diaria' => $totalBase,
            'turnos' => ['cantidad' => count($turnos), 'abiertos' => count(array_filter($turnos, static fn(array $t): bool => $t['estado'] === 'ABIERTO'))],
            'lista_turnos' => $turnos,
            'ventas' => ['cantidad' => (int)($ventas['cantidad'] ?? 0), 'total' => $totalVentas, 'total_cambio' => $totalCambio],
            'devoluciones' => ['cantidad' => (int)($devoluciones['cantidad'] ?? 0), 'total' => $totalDev, 'total_efectivo' => $totalDevEfectivo],
            'egresos' => ['cantidad' => (int)($egresos['cantidad'] ?? 0), 'total' => $totalEgresos, 'total_efectivo' => $efectivoEgresos],
            'ventas_efectivo' => $efectivoVentas,
            'medios_no_efectivos' => $medios,
            'saldo_esperado' => $saldo,
            'cerrado' => $turnos !== [] && !in_array('ABIERTO', array_column($turnos, 'estado'), true),
            'propio' => $idUsuario !== null,
        ];
    }

    /**
     * Exportar balance a PDF
     */
    public function exportarPdf(Request $r): void
    {
        $fecha = $this->fechaValida($r->get('fecha', date('Y-m-d')));
        if ($fecha === null) {
            Response::error('Fecha no válida', 422);
            return;
        }
        $scope = RoleMiddleware::scopeUserId();
        $datos = $this->datosBalance($fecha, $scope);
        $resumen = $datos;
        $ventas = (float)$datos['ventas']['total'];
        $cambio = (float)$datos['ventas']['total_cambio'];
        $devoluciones = (float)$datos['devoluciones']['total_efectivo'];
        $egresos = (float)$datos['egresos']['total_efectivo'];
        $base = (float)$datos['base_diaria'];
        $saldo = (float)$datos['saldo_esperado'];
        $nombreCajero = $scope !== null ? (string)$this->session->get('username') : '';

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8">';
        $html .= '<style>
            body{font-family:sans-serif;font-size:12px;color:#333;margin:20px}
            h1{text-align:center;color:#764ba2;font-size:18px}
            .fecha{text-align:center;color:#999;font-size:12px;margin-bottom:20px}
            table{width:100%;border-collapse:collapse;margin-bottom:15px}
            th{background:#764ba2;color:#fff;padding:8px;text-align:left;font-size:11px}
            td{padding:6px 8px;border-bottom:1px solid #ddd;font-size:11px}
            .total-row td{font-weight:bold;font-size:13px;color:#764ba2}
            .label{color:#666;width:200px}
            .right{text-align:right}
            hr{border:1px dashed #ddd;margin:15px 0}
        </style></head><body>';
        $html .= '<h1>Balance Diario</h1>';
        $html .= '<p class="fecha">' . $fecha . '</p>';
        if ($nombreCajero !== '') {
            $html .= '<p class="fecha">Cajero: ' . htmlspecialchars($nombreCajero, ENT_QUOTES, 'UTF-8') . '</p>';
        }
        $html .= '<hr>';
        $html .= '<table><tr><td class="label">Base diaria:</td><td class="right">$' . number_format($base, 1, ',', '.') . '</td></tr>';
        $html .= '<tr><td class="label">Ventas (' . $datos['ventas']['cantidad'] . '):</td><td class="right">$' . number_format($ventas, 1, ',', '.') . '</td></tr>';
        $html .= '<tr><td class="label">Ventas en efectivo (netas de cambio):</td><td class="right">$' . number_format($datos['ventas_efectivo'], 1, ',', '.') . '</td></tr>';
        $html .= '<tr><td class="label">Cambio entregado (ya descontado):</td><td class="right">$' . number_format($cambio, 1, ',', '.') . '</td></tr>';
        $html .= '<tr><td class="label">Devoluciones en efectivo (' . $datos['devoluciones']['cantidad'] . '):</td><td class="right">-$' . number_format($devoluciones, 1, ',', '.') . '</td></tr>';
        $html .= '<tr><td class="label">Egresos en efectivo (' . $datos['egresos']['cantidad'] . '):</td><td class="right">-$' . number_format($egresos, 1, ',', '.') . '</td></tr>';
        $html .= '<tr class="total-row"><td>EFECTIVO ESPERADO:</td><td class="right">$' . number_format($saldo, 1, ',', '.') . '</td></tr>';
        $html .= '</table>';
        if ($datos['medios_no_efectivos']) {
            $html .= '<p><strong>Otros medios de pago (no suman al efectivo)</strong></p><table><tr><th>Medio</th><th class="right">Ventas</th></tr>';
            foreach ($datos['medios_no_efectivos'] as $medio) {
                $html .= '<tr><td>' . htmlspecialchars($medio['metodo'], ENT_QUOTES, 'UTF-8') . '</td><td class="right">$' . number_format($medio['ventas'], 1, ',', '.') . '</td></tr>';
            }
            $html .= '</table>';
        }
        if ($datos['propio']) {
            $html .= '<p><strong>Turnos del cajero</strong></p><table><tr><th>Turno</th><th>Estado</th><th>Base</th><th class="right">Efectivo contado</th></tr>';
            foreach ($datos['lista_turnos'] as $turno) {
                $html .= '<tr><td>#' . (int)$turno['id_turno'] . '</td><td>' . htmlspecialchars($turno['estado'], ENT_QUOTES, 'UTF-8') . '</td><td>$' . number_format((float)$turno['base_inicial'], 1, ',', '.') . '</td><td class="right">'
                    . ($turno['efectivo_contado'] !== null ? '$' . number_format((float)$turno['efectivo_contado'], 1, ',', '.') : 'En curso') . '</td></tr>';
            }
            if (!$datos['lista_turnos']) {
                $html .= '<tr><td colspan="4">Sin turnos registrados</td></tr>';
            }
            $html .= '</table>';
        }
        $html .= '<hr>';
        $html .= '<p style="text-align:center;font-size:10px;color:#999">Generado el ' . date('d/m/Y H:i') . '</p>';
        $html .= '</body></html>';

        try {
            $mpdf = new \Mpdf\Mpdf([
                'margin_left'   => 10,
                'margin_right'  => 10,
                'margin_top'    => 10,
                'margin_bottom' => 15,
                'format'        => 'A4',
            ]);
            $mpdf->SetTitle('Balance Diario ' . $fecha);
            $mpdf->WriteHTML($html);
            $mpdf->Output('Balance_' . $fecha . '.pdf', 'D');
        } catch (\Exception $e) {
            Response::error('Error al generar PDF: ' . $e->getMessage(), 500);
        }
        exit;
    }

    /**
     * Exportar balance a CSV
     */
    public function exportarCsv(Request $r): void
    {
        $fecha = $this->fechaValida($r->get('fecha', date('Y-m-d')));
        if ($fecha === null) {
            Response::error('Fecha no válida', 422);
            return;
        }
        $scope = RoleMiddleware::scopeUserId();
        $params = ['fecha' => $fecha];
        $propietario = '';
        $joinTurno = '';
        if ($scope !== null) {
            $joinTurno = 'LEFT JOIN vb_turnos_caja t ON f.id_turno = t.id_turno';
            $propietario = ' AND COALESCE(t.id_usuario, f.id_vendedor) = :propietario';
            $params['propietario'] = $scope;
        }

        // Facturas del día
        $facturas = $this->db->select(
            "SELECT f.codigo AS Codigo, f.fecha AS Fecha, f.hora AS Hora,
                    c.nombre AS Cliente, f.tipo AS Tipo, f.tipo_pago AS Pago,
                    f.total AS Total, f.cambio AS Cambio, f.estado AS Estado
             FROM vb_facturas f
             LEFT JOIN vb_clientes c ON f.id_cliente = c.id_cliente
             {$joinTurno}
             WHERE f.fecha = :fecha {$propietario}
             ORDER BY f.hora ASC",
            $params
        );

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="balance_' . $fecha . '.csv"');
        header('Cache-Control: no-cache');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

        fputcsv($output, ['BALANCE DIARIO - ' . $fecha], ';', '"', '');
        fputcsv($output, [], ';', '"', '');

        if (!empty($facturas)) {
            fputcsv($output, array_keys($facturas[0]), ';', '"', '');
            foreach ($facturas as $row) {
                fputcsv($output, $row, ';', '"', '');
            }
        }

        fclose($output);
        exit;
    }
}
