<?php
namespace SIG\Controllers;

use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\View;
use SIG\Core\Session;
use SIG\Core\Database;
use SIG\Middleware\RoleMiddleware;
use SIG\Models\TurnoCaja;

/**
 * Controlador del Dashboard
 * 
 * Página principal con resumen de ventas, inventario y KPIs.
 */
class DashboardController
{
    private Session $session;
    private Database $db;

    public function __construct()
    {
        $this->session = Session::getInstance();
        $this->db      = Database::getInstance();
    }

    /**
     * Mostrar el dashboard principal
     */
    public function index(Request $request): string
    {
        $view = new View();

        $data = [
            'title'      => 'Dashboard',
            'username'   => $this->session->get('username'),
            'userTipo'   => $this->session->getUserType(),
            'userImagen' => $this->session->get('user_imagen'),
        ];

        if ($this->session->getUserType() === 2) {
            return $view->render('inventario/index', $data);
        }
        if (RoleMiddleware::isCajero()) {
            return $view->render('dashboard/cajero', $data + ['turno' => $this->turnoActual()]);
        }
        return $view->render('dashboard/index', $data);
    }

    /** @return array<string, mixed>|null */
    private function turnoActual(): ?array
    {
        $turno = (new TurnoCaja())->obtenerAbierto((int)$this->session->getUserId());
        if ($turno === null) {
            return null;
        }
        $turnoCaja = new TurnoCaja();
        $resumen = $turnoCaja->resumen((int)$turno['id_turno']);
        $egresos = $this->db->fetchOne(
            "SELECT COALESCE(SUM(valor), 0) AS total FROM vb_egresos WHERE id_turno = :turno",
            ['turno' => $turno['id_turno']]
        );
        $resumen['egresos_total'] = (float)($egresos['total'] ?? 0);
        $ventasTurno = $this->db->fetchOne(
            "SELECT COUNT(*) AS cantidad, COALESCE(SUM(total), 0) AS total
             FROM vb_facturas WHERE id_turno = :turno AND estado = 'ACTIVA'",
            ['turno' => $turno['id_turno']]
        );
        $resumen['ventas_cantidad'] = (int)($ventasTurno['cantidad'] ?? 0);
        $resumen['ventas_total'] = (float)($ventasTurno['total'] ?? 0);
        $resumen['medios_no_efectivos'] = array_values(array_filter(
            $resumen['medios_no_efectivos'],
            static fn(array $medio): bool => abs((float)$medio['ventas']) > 0.009
                || abs((float)$medio['devoluciones']) > 0.009
                || abs((float)$medio['egresos']) > 0.009
        ));
        return array_merge($turno, ['resumen' => $resumen]);
    }

    /**
     * API: Resumen de datos para el dashboard
     */
    public function resumen(Request $request): void
    {
        if (RoleMiddleware::isCajero()) {
            $turno = $this->turnoActual();
            if ($turno === null) {
                Response::success([
                    'turno_abierto' => false, 'fecha' => date('Y-m-d'),
                    'ventas_turno' => 0.0, 'facturas_turno' => 0, 'base_inicial' => 0.0,
                    'ventas_efectivo' => 0.0, 'egresos_turno' => 0.0, 'efectivo_esperado' => 0.0,
                ]);
                return;
            }
            $r = $turno['resumen'];
            Response::success([
                'turno_abierto' => true, 'id_turno' => (int)$turno['id_turno'], 'fecha' => $turno['fecha'],
                'abierto_en' => $turno['abierto_en'], 'base_inicial' => $r['base_inicial'],
                'ventas_turno' => $r['ventas_total'], 'facturas_turno' => $r['ventas_cantidad'],
                'ventas_efectivo' => $r['ventas_efectivo'], 'egresos_turno' => $r['egresos_total'],
                'efectivo_esperado' => $r['efectivo_esperado'],
            ]);
            return;
        }
        $hoy = date('Y-m-d');

        $ventasHoy = $this->db->fetchOne(
            "SELECT COALESCE(SUM(total), 0) AS total FROM vb_facturas WHERE fecha = :hoy AND estado = 'ACTIVA'",
            ['hoy' => $hoy]
        );

        $totalProductos = $this->db->fetchOne("SELECT COUNT(*) AS total FROM vb_productos WHERE activo = 1");
        $totalClientes  = $this->db->fetchOne("SELECT COUNT(*) AS total FROM vb_clientes WHERE activo = 1");

        $capitalTotal = $this->db->fetchOne(
            "SELECT COALESCE(SUM(
                        CASE WHEN p.fraccion > 0 AND p.unidad_cerrada > 1 AND COALESCE(p.valor_unidad, 0) > 0
                            THEN FLOOR(inv.unidad / p.unidad_cerrada) * p.valor_venta
                               + (inv.unidad % p.unidad_cerrada) * p.valor_unidad
                            ELSE p.valor_venta * inv.unidad
                        END
                    ), 0) AS total 
             FROM vb_inventario inv 
             JOIN vb_productos p ON inv.id_producto = p.id_producto
             WHERE p.activo = 1"
        );

        Response::success([
            'ventas_hoy'      => (float)($ventasHoy['total'] ?? 0),
            'total_productos' => (int)($totalProductos['total'] ?? 0),
            'total_clientes'  => (int)($totalClientes['total'] ?? 0),
            'capital_total'   => (float)($capitalTotal['total'] ?? 0),
        ]);
    }

    /**
     * API: Últimas ventas registradas
     * GET /api/dashboard/ultimas-ventas?limite=5
     */
    public function ultimasVentas(Request $request): void
    {
        $limite = (int)$request->get('limite', 5);
        $limite = ($limite > 0 && $limite <= 20) ? $limite : 5;

        $facturaModel = new \SIG\Models\Factura();
        $scope = RoleMiddleware::scopeUserId();
        $resultado = $facturaModel->listar([
            'page' => 1,
            'perPage' => $limite,
            'id_vendedor' => $scope,
            'fecha_ini' => $scope !== null ? date('Y-m-d') : '',
        ]);

        $ventas = [];
        foreach ($resultado['data'] as $f) {
            $ventas[] = [
                'id_factura' => (int)$f['id_factura'],
                'codigo'     => $f['codigo'],
                'cliente'    => $f['cliente_nombre'] ?: 'Consumidor final',
                'total'      => (float)$f['total'],
                'tipo_pago'  => $f['tipo_pago'],
                'tipo'       => $f['tipo'],
                'fecha'      => $f['fecha'],
                'hora'       => $f['hora'],
                'estado'     => $f['estado'],
            ];
        }

        Response::success(['ventas' => $ventas, 'total' => $resultado['total']]);
    }
}
