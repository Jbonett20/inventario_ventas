<?php
namespace SIG\Models;

use SIG\Core\Database;
use RuntimeException;

class Devolucion
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Procesar una devoluciÃ³n con reversiÃ³n de inventario
     * Soporta devoluciones parciales mÃºltiples
     *
     * @param array<string, mixed> $data
     */
    public function crear(array $data, int $idUsuario): int
    {
        $idFactura = (int)($data['id_factura'] ?? 0);
        $motivo = $data['motivo'] ?? '';
        $detalles = $data['detalles'] ?? [];

        if (empty($motivo)) throw new RuntimeException('El motivo es obligatorio');
        if (empty($detalles)) throw new RuntimeException('Debe seleccionar al menos un producto');

        // Obtener factura
        $factura = $this->db->fetchOne(
            "SELECT * FROM vb_facturas WHERE id_factura = :id AND estado IN ('ACTIVA','ACTIVO')",
            ['id' => $idFactura]
        );
        if (!$factura) throw new RuntimeException('Factura no encontrada o no estÃ¡ activa');

        // No permitir devoluciones en facturas electrÃ³nicas (requieren Nota CrÃ©dito DIAN)
        if ($factura['tipo'] === 'ELECTRONICA') {
            throw new RuntimeException(
                'Las facturas electrÃ³nicas no admiten devoluciones por este medio. ' .
                'Debe generar una Nota CrÃ©dito desde el mÃ³dulo de facturaciÃ³n electrÃ³nica.'
            );
        }

        $this->db->beginTransaction();
        try {
            $idTurno = (new TurnoCaja())->bloquearTurnoAbierto($idUsuario);
            if ($idTurno === null) {
                throw new RuntimeException('Debes abrir un turno de caja antes de registrar devoluciones.');
            }

            // Generar cÃ³digo de devoluciÃ³n
            $codigo = 'DEV-' . $factura['codigo'] . '-' . date('YmdHis');

            // Calcular total: cajas a su precio, nivel intermedio al suyo y unidades minimas al suyo.
            // Si la factura tuvo descuento, se devuelve el valor neto (con IVA sobre base neta),
            // no el bruto, para no pagar mas de lo que el cliente pago.
            $lineasFactura = $this->db->select(
                "SELECT id_producto, subtotal, descuento, iva, iva_valor, total
                 FROM vb_detalle_facturas WHERE id_factura = :id",
                ['id' => $idFactura]
            );
            $netosPorProducto = [];
            foreach ($lineasFactura as $lf) {
                $netosPorProducto[(int)$lf['id_producto']][] = $lf;
            }

            $total = 0;
            foreach ($detalles as &$det) {
                $cantU = (int)($det['cantidad_unidad'] ?? 0);
                $cantI = (int)($det['cantidad_intermedia'] ?? 0);
                $cantF = (int)($det['cantidad_fraccion'] ?? 0);
                $precioCaja = (float)($det['valor_unitario'] ?? 0);
                $precioIntermedio = (float)($det['valor_intermedio'] ?? 0);
                $precioInterno = (float)($det['valor_unidad'] ?? 0) > 0 ? (float)$det['valor_unidad'] : $precioCaja;
                $brutoLinea = ($cantU * $precioCaja) + ($cantI * $precioIntermedio) + ($cantF * $precioInterno);

                $netoLinea = $brutoLinea;
                $idProd = (int)($det['id_producto'] ?? 0);
                if (isset($netosPorProducto[$idProd]) && count($netosPorProducto[$idProd]) === 1) {
                    $lf = $netosPorProducto[$idProd][0];
                    $descLinea = (float)($lf['descuento'] ?? 0);
                    if ($descLinea > 0 && $brutoLinea > 0) {
                        $brutoFactura = (float)$lf['subtotal'] + $descLinea;
                        $descProporcional = $brutoFactura > 0 ? $descLinea * ($brutoLinea / $brutoFactura) : 0;
                        $baseNeta = max(0, $brutoLinea - $descProporcional);
                        $ivaValor = $baseNeta * ((float)$lf['iva'] / 100);
                        $netoLinea = $baseNeta + $ivaValor;
                    }
                }
                $det['subtotal'] = round($netoLinea, 2);
                $total += $det['subtotal'];
            }
            unset($det);

            // CÃ³mo se le devuelve la plata al cliente (puede ser solo una forma
            // o varias: una parte en efectivo y otra por Nequi, por ejemplo)
            $infoPagos = $this->procesarPagosDevolucion($data, (float)$total);

            // Insertar devoluciÃ³n
            $idDev = $this->db->insert(
                "INSERT INTO vb_devoluciones (codigo, id_factura, id_cliente, motivo, total, tipo_pago, id_usuario, id_turno, fecha)
                 VALUES (:cod, :fac, :cli, :mot, :tot, :tpago, :uid, :turno, CURDATE())",
                [
                    'cod'   => $codigo,
                    'fac'   => $idFactura,
                    'cli'   => $factura['id_cliente'],
                    'mot'   => $motivo,
                    'tot'   => $total,
                    'tpago' => $infoPagos['resumen'],
                    'uid'   => $idUsuario,
                    'turno' => $idTurno,
                ]
            );

            // Con quÃ© se le devolviÃ³ la plata al cliente
            foreach ($infoPagos['pagos'] as $pg) {
                $this->db->insert(
                    "INSERT INTO vb_devoluciones_pagos (id_devolucion, metodo, monto, referencia, id_usuario, id_turno, created_at)
                     VALUES (:dev, :metodo, :monto, :ref, :uid, :turno, NOW())",
                    [
                        'dev'    => $idDev,
                        'metodo' => $pg['metodo'],
                        'monto'  => $pg['monto'],
                        'ref'    => $pg['referencia'],
                        'uid'    => $idUsuario,
                        'turno'  => $idTurno,
                    ]
                );
            }

            // Insertar detalle y revertir inventario
            foreach ($detalles as $det) {
                $cantU = (int)($det['cantidad_unidad'] ?? 0);
                $cantI = (int)($det['cantidad_intermedia'] ?? 0);
                $cantF = (int)($det['cantidad_fraccion'] ?? 0);
                if ($cantU <= 0 && $cantI <= 0 && $cantF <= 0) continue;

                $producto = $this->db->fetchOne(
                    "SELECT unidad_cerrada, unidades_por_intermedio FROM vb_productos WHERE id_producto = :id",
                    ['id' => $det['id_producto']]
                );
                $porCaja = max(1, (int)($producto['unidad_cerrada'] ?? 1));
                $porIntermedio = max(1, (int)($producto['unidades_por_intermedio'] ?? 1));
                $internasDevueltas = ($cantU * $porCaja) + ($cantI * $porIntermedio) + $cantF;

                $this->db->insert(
                    "INSERT INTO vb_devoluciones_detalle (id_devolucion, id_producto, cantidad_unidad, cantidad_fraccion, cantidad_intermedia, valor_unitario, subtotal)
                     VALUES (:dev, :prod, :cu, :cf, :ci, :vu, :sub)",
                    [
                        'dev'  => $idDev,
                        'prod' => $det['id_producto'],
                        'cu'   => $cantU,
                        'cf'   => $cantF,
                        'ci'   => $cantI,
                        'vu'   => $det['valor_unitario'] ?? 0,
                        'sub'  => $det['subtotal'] ?? 0,
                    ]
                );

                // Revertir inventario en unidades internas
                $this->db->executeAffected(
                    "UPDATE vb_inventario SET unidad = unidad + :u WHERE id_producto = :id",
                    ['u' => $internasDevueltas, 'id' => $det['id_producto']]
                );

                // Registrar movimiento
                $this->db->insert(
                    "INSERT INTO vb_movimientos_inventario (id_producto, tipo, unidad, fraccion, observacion, id_usuario, created_at)
                     VALUES (:id, 'DEVOLUCION', :u, 0, :obs, :uid, NOW())",
                    [
                        'id'  => $det['id_producto'],
                        'u'   => $internasDevueltas,
                        'obs' => "DevoluciÃ³n #{$codigo} - {$motivo}",
                        'uid' => $idUsuario,
                    ]
                );
            }

            // Verificar si TODOS los productos de la factura han sido devueltos en su totalidad
            $productosFactura = $this->db->select(
                "SELECT df.id_producto, df.cantidad_unidad AS fact_u, df.cantidad_fraccion AS fact_f,
                        df.cantidad_intermedia AS fact_i,
                        COALESCE(SUM(dd.cantidad_unidad), 0) AS dev_u,
                        COALESCE(SUM(dd.cantidad_fraccion), 0) AS dev_f,
                        COALESCE(SUM(dd.cantidad_intermedia), 0) AS dev_i
                 FROM vb_detalle_facturas df
                 LEFT JOIN vb_devoluciones_detalle dd ON df.id_producto = dd.id_producto
                    AND dd.id_devolucion IN (SELECT id_devolucion FROM vb_devoluciones WHERE id_factura = :fac)
                 WHERE df.id_factura = :fac2
                 GROUP BY df.id_producto, df.cantidad_unidad, df.cantidad_fraccion, df.cantidad_intermedia",
                ['fac' => $idFactura, 'fac2' => $idFactura]
            );

            $todosCompletos = true;
            foreach ($productosFactura as $pf) {
                $restaU = (int)$pf['fact_u'] - (int)$pf['dev_u'];
                $restaF = (int)$pf['fact_f'] - (int)$pf['dev_f'];
                $restaI = (int)$pf['fact_i'] - (int)$pf['dev_i'];
                if ($restaU > 0 || $restaF > 0 || $restaI > 0) {
                    $todosCompletos = false;
                    break;
                }
            }

            if ($todosCompletos) {
                $this->db->executeAffected(
                    "UPDATE vb_facturas SET estado = 'ANULADA' WHERE id_factura = :id",
                    ['id' => $idFactura]
                );
            }

            // Ajustar la ganancia de la factura por lo devuelto: la devoluciÃ³n
            // revierte la venta (y su margen). Si la factura tenÃ­a descuento,
            // el descuento ya se restÃ³ de la ganancia al facturar, asÃ­ que aquÃ­
            // solo se revierte el margen de las unidades devueltas.
            $gananciaFactura = (float)($factura['ganancia'] ?? 0);
            $totalFactura = (float)($factura['total'] ?? 0);
            $factorDevuelto = $totalFactura > 0 ? min(1.0, (float)$total / $totalFactura) : 0.0;
            $gananciaDevuelta = round($gananciaFactura * $factorDevuelto, 2);
            $this->db->executeAffected(
                "UPDATE vb_facturas SET ganancia = ROUND(ganancia - :g, 2) WHERE id_factura = :id",
                ['g' => $gananciaDevuelta, 'id' => $idFactura]
            );

            $this->db->commit();
            return $idDev;

        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Normaliza y valida con quÃ© se le devuelve la plata al cliente.
     *
     * Acepta varias formas en la misma devoluciÃ³n:
     *   $data['pagos'] = [ ['metodo' => 'EFECTIVO', 'monto' => 10000], ... ]
     *
     * Si no llega el arreglo, se asume una sola forma ($data['tipo_pago']).
     * AquÃ­ NO hay cambio: la suma debe dar exactamente el total devuelto,
     * porque lo que sale de caja es justo lo que se le entrega al cliente.
     *
     * @param array<string, mixed> $data
     * @return array{pagos: list<array{metodo: string, monto: float, referencia: string|null}>, resumen: string}
     */
    private function procesarPagosDevolucion(array $data, float $total): array
    {
        $pagos  = [];
        $brutos = $data['pagos'] ?? null;

        if (is_array($brutos) && count($brutos)) {
            foreach ($brutos as $p) {
                if (!is_array($p)) continue;

                $metodo = strtoupper(trim((string)($p['metodo'] ?? '')));
                $monto  = round((float)($p['monto'] ?? 0), 2);

                if ($metodo === '' || $monto <= 0) continue;

                $ref = isset($p['referencia']) ? trim((string)$p['referencia']) : '';

                $pagos[] = [
                    'metodo'     => mb_substr($metodo, 0, 50),
                    'monto'      => $monto,
                    'referencia' => $ref !== '' ? mb_substr($ref, 0, 100) : null,
                ];
            }
        }

        // Compatibilidad: sin arreglo, una sola forma de devoluciÃ³n
        if (!$pagos) {
            $metodo = strtoupper(trim((string)($data['tipo_pago'] ?? ''))) ?: 'EFECTIVO';
            $pagos[] = [
                'metodo'     => mb_substr($metodo, 0, 50),
                'monto'      => round($total, 2),
                'referencia' => null,
            ];
        }

        $suma = round(array_sum(array_column($pagos, 'monto')), 2);

        if (abs($suma - round($total, 2)) > 0.01) {
            throw new RuntimeException(
                'Lo que se devuelve ($' . number_format($suma, 1, ',', '.') . ') no coincide con el total de la devoluciÃ³n ($' .
                number_format($total, 1, ',', '.') . '). Ajuste los montos.'
            );
        }

        $metodos = array_values(array_unique(array_column($pagos, 'metodo')));

        return [
            'pagos'   => $pagos,
            'resumen' => count($metodos) > 1 ? 'MIXTO' : $metodos[0],
        ];
    }

    /**
     * Listar devoluciones con paginaciÃ³n
     */
    /** @return array<string, mixed> */
    public function listar(int $page = 1, int $perPage = 25, string $search = '', ?int $idUsuario = null): array
    {
        $offset = ($page - 1) * $perPage;
        $where = 'WHERE 1=1';
        $params = [];
        if ($idUsuario !== null) {
            $where .= ' AND d.id_usuario = :propietario';
            $params['propietario'] = $idUsuario;
        }

        if (!empty($search)) {
            $where .= " AND (d.codigo LIKE :s1 OR f.codigo LIKE :s2 OR c.nombre LIKE :s3)";
            $params['s1'] = "%{$search}%";
            $params['s2'] = "%{$search}%";
            $params['s3'] = "%{$search}%";
        }

        $data = $this->db->select(
            "SELECT d.*, f.codigo AS factura_codigo, c.nombre AS cliente_nombre, u.nombre_usuario
             FROM vb_devoluciones d
             LEFT JOIN vb_facturas f ON d.id_factura = f.id_factura
             LEFT JOIN vb_clientes c ON d.id_cliente = c.id_cliente
             LEFT JOIN vb_usuarios u ON d.id_usuario = u.id_usuario
             {$where}
             ORDER BY d.fecha DESC, d.created_at DESC
             LIMIT :lim OFFSET :off",
            array_merge($params, ['lim' => $perPage, 'off' => $offset])
        );

        $total = $this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM vb_devoluciones d
             LEFT JOIN vb_facturas f ON d.id_factura = f.id_factura
             LEFT JOIN vb_clientes c ON d.id_cliente = c.id_cliente
             {$where}", $params
        );

        return [
            'data'       => $data,
            'total'      => (int)($total['total'] ?? 0),
            'page'       => $page,
            'perPage'    => $perPage,
            'totalPages' => max(1, ceil(($total['total'] ?? 0) / $perPage)),
        ];
    }

    /**
     * Obtener detalles de una devoluciÃ³n
     *
     * @return array<string, mixed>|null
     */
    public function obtenerConDetalle(int $id, ?int $idUsuario = null): ?array
    {
        $where = 'WHERE d.id_devolucion = :id';
        $params = ['id' => $id];
        if ($idUsuario !== null) {
            $where .= ' AND d.id_usuario = :propietario';
            $params['propietario'] = $idUsuario;
        }
        $dev = $this->db->fetchOne(
            "SELECT d.*, f.codigo AS factura_codigo, c.nombre AS cliente_nombre, u.nombre_usuario
             FROM vb_devoluciones d
             LEFT JOIN vb_facturas f ON d.id_factura = f.id_factura
             LEFT JOIN vb_clientes c ON d.id_cliente = c.id_cliente
             LEFT JOIN vb_usuarios u ON d.id_usuario = u.id_usuario
             {$where}",
            $params
        );

        if (!$dev) return null;

        $dev['detalles'] = $this->db->select(
            "SELECT dd.*, p.codigo, p.descripcion
             FROM vb_devoluciones_detalle dd
             LEFT JOIN vb_productos p ON dd.id_producto = p.id_producto
             WHERE dd.id_devolucion = :id",
            ['id' => $id]
        );

        // Con quÃ© se le devolviÃ³ la plata al cliente
        $dev['pagos'] = $this->db->select(
            "SELECT id_pago_devolucion, metodo, monto, referencia, created_at
             FROM vb_devoluciones_pagos
             WHERE id_devolucion = :id
             ORDER BY id_pago_devolucion ASC",
            ['id' => $id]
        );

        return $dev;
    }

    /**
     * Resumen de devoluciones por mÃ©todo en un rango de fechas.
     * Sirve para el cuadre de caja y para el cierre de inventario.
     *
     * @return list<array<string, mixed>>
     */
    public function resumenPorMetodo(string $desde, string $hasta): array
    {
        return $this->db->select(
            "SELECT pg.metodo,
                    COUNT(DISTINCT pg.id_devolucion) AS devoluciones,
                    COALESCE(SUM(pg.monto), 0) AS total
             FROM vb_devoluciones_pagos pg
             JOIN vb_devoluciones d ON d.id_devolucion = pg.id_devolucion
             WHERE d.fecha BETWEEN :desde AND :hasta
             GROUP BY pg.metodo
             ORDER BY total DESC",
            ['desde' => $desde, 'hasta' => $hasta]
        );
    }
}
