<?php
namespace SIG\Models;

use SIG\Core\Database;

class Inventario
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Listar inventario con datos de productos
     */
    /** @return array<string, mixed> */
    public function listar(int $page = 1, int $perPage = 25, string $search = ''): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $where = 'WHERE p.activo = 1';
        $params = [];

        if (!empty($search)) {
            $where .= " AND (p.codigo LIKE :s1 OR p.descripcion LIKE :s2
                          OR p.codigo_barras_1 LIKE :s4 OR p.codigo_barras_2 LIKE :s5
                          OR p.codigo_barras_3 LIKE :s6)";
            $params['s1'] = "%{$search}%"; $params['s2'] = "%{$search}%";
            $params['s4'] = "%{$search}%"; $params['s5'] = "%{$search}%"; $params['s6'] = "%{$search}%";
        }

        $total = $this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM vb_productos p {$where}", $params
        );
        $totalRegistros = (int)($total['total'] ?? 0);
        $totalPages = max(1, (int)ceil($totalRegistros / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;
        $limitSql = (int)$perPage;
        $offsetSql = (int)$offset;

        $sql = "SELECT p.id_producto, p.codigo, p.descripcion, p.presentacion, p.fraccion,
                       p.valor_compra, p.valor_venta, p.valor_unidad, p.stock_minimo, p.unidad_cerrada,
                       p.precio_maximo_regulado,
                       inv.id_inventario, inv.unidad, inv.fraccion AS stock_fraccion,
                       (SELECT i.valor_compra FROM vb_ingresos i
                         WHERE i.id_producto = p.id_producto AND i.valor_compra IS NOT NULL AND i.valor_compra > 0
                         ORDER BY i.fecha ASC, i.id_ingreso ASC LIMIT 1) AS costo_primera_compra,
                       (SELECT i.valor_compra FROM vb_ingresos i
                         WHERE i.id_producto = p.id_producto AND i.valor_compra IS NOT NULL AND i.valor_compra > 0
                         ORDER BY i.fecha DESC, i.id_ingreso DESC LIMIT 1) AS costo_ultima_compra,
                       (inv.unidad - CASE WHEN inv.fraccion >= p.fraccion AND p.fraccion > 0 
                            THEN FLOOR(inv.fraccion / p.fraccion) ELSE 0 END) AS diferenciaU,
                       CASE WHEN p.fraccion > 0 THEN inv.fraccion % p.fraccion ELSE 0 END AS diferenciaF
                FROM vb_productos p
                LEFT JOIN vb_inventario inv ON p.id_producto = inv.id_producto
                {$where}
                ORDER BY p.descripcion ASC
                LIMIT {$limitSql} OFFSET {$offsetSql}";

        $data = $this->db->select($sql, $params);

        return [
            'data'       => $data,
            'total'      => $totalRegistros,
            'page'       => $page,
            'perPage'    => $perPage,
            'totalPages' => $totalPages,
        ];
    }

    /**
     * Ajustar inventario
     */
    /** @return array<string, mixed> */
    public function ajustar(int $idProducto, int $unidad, int $fraccion, string $observacion, int $idUsuario): array
    {
        // Obtener inventario actual
        $inv = $this->db->fetchOne(
            "SELECT * FROM vb_inventario WHERE id_producto = :id", ['id' => $idProducto]
        );

        if (!$inv) {
            // Crear registro si no existe
            $this->db->insert(
                "INSERT INTO vb_inventario (id_producto, unidad, fraccion) VALUES (:id, :u, :f)",
                ['id' => $idProducto, 'u' => $unidad, 'f' => $fraccion]
            );
        } else {
            // Guardar valores anteriores para el movimiento
            $unAnt = (int)$inv['unidad'];
            $fracAnt = (int)$inv['fraccion'];

            $this->db->executeAffected(
                "UPDATE vb_inventario SET unidad = :u, fraccion = :f, ultimo_egreso = NOW() WHERE id_producto = :id",
                ['u' => $unidad, 'f' => $fraccion, 'id' => $idProducto]
            );

            // Registrar movimiento
            $difU = $unidad - $unAnt;
            $difF = $fraccion - $fracAnt;

            $this->db->insert(
                "INSERT INTO vb_movimientos_inventario 
                    (id_producto, tipo, unidad, fraccion, unidad_resultante, fraccion_resultante, observacion, id_usuario, created_at)
                 VALUES (:id, 'AJUSTE', :du, :df, :ur, :fr, :obs, :uid, NOW())",
                [
                    'id'  => $idProducto,
                    'du'  => $difU,
                    'df'  => $difF,
                    'ur'  => $unidad,
                    'fr'  => $fraccion,
                    'obs' => $observacion,
                    'uid' => $idUsuario,
                ]
            );
        }

        return ['success' => true];
    }

    /**
     * Obtener resumen del inventario (totales)
     */
    /** @return array<string, mixed> */
    public function resumen(): array
    {
        $data = $this->db->fetchOne(
            "SELECT 
                COALESCE(SUM(inv.unidad), 0) AS total_unidad,
                COALESCE(SUM(inv.fraccion), 0) AS total_fraccion,
                COALESCE(SUM(p.valor_compra * inv.unidad), 0) AS capital_invertido,
                COALESCE(SUM(
                    CASE WHEN p.fraccion > 0 AND p.unidad_cerrada > 1 AND COALESCE(p.valor_unidad, 0) > 0
                        THEN FLOOR(inv.unidad / p.unidad_cerrada) * p.valor_venta
                           + (inv.unidad % p.unidad_cerrada) * p.valor_unidad
                        ELSE p.valor_venta * inv.unidad
                    END
                ), 0) AS capital_total
             FROM vb_inventario inv
             JOIN vb_productos p ON inv.id_producto = p.id_producto
             WHERE p.activo = 1"
        );

        $data['utilidad'] = ($data['capital_total'] ?? 0) - ($data['capital_invertido'] ?? 0);
        return $data;
    }

    /**
     * Productos con stock bajo (con sugerencia de reorden)
     */
    /** @return list<array<string, mixed>> */
    public function stockBajo(): array
    {
        $data = $this->db->select(
            "SELECT p.*, inv.unidad, inv.fraccion AS stock_fraccion
             FROM vb_productos p
             JOIN vb_inventario inv ON p.id_producto = inv.id_producto
             WHERE p.activo = 1 AND inv.unidad <= p.stock_minimo
             ORDER BY (inv.unidad - p.stock_minimo) ASC
             LIMIT 20"
        );

        // Agregar sugerencia de reorden a cada producto
        foreach ($data as &$item) {
            $stockMin = (int)($item['stock_minimo'] ?? 1);
            $unidad = (int)($item['unidad'] ?? 0);
            $undCerrada = (int)($item['unidad_cerrada'] ?? 1);
            $sugerido = max($stockMin * 3 - $unidad, $stockMin);
            $item['sugerencia_reorden'] = $sugerido;
            $item['sugerencia_cajas'] = $undCerrada > 0 ? ceil($sugerido / $undCerrada) : $sugerido;
        }
        unset($item);

        return $data;
    }

    /**
     * Sugerencias de reorden para todos los productos (para vista de inventario)
     */
    /** @return list<array<string, mixed>> */
    public function sugerenciasReorden(): array
    {
        return $this->db->select(
            "SELECT p.id_producto, p.codigo, p.descripcion, p.presentacion,
                    p.stock_minimo, p.unidad_cerrada,
                    inv.unidad, inv.fraccion AS stock_fraccion,
                    GREATEST(p.stock_minimo * 3 - COALESCE(inv.unidad, 0), p.stock_minimo) AS sugerido,
                    CEIL(GREATEST(p.stock_minimo * 3 - COALESCE(inv.unidad, 0), p.stock_minimo) / GREATEST(p.unidad_cerrada, 1)) AS cajas_sugeridas
             FROM vb_productos p
             LEFT JOIN vb_inventario inv ON p.id_producto = inv.id_producto
             WHERE p.activo = 1 AND COALESCE(inv.unidad, 0) <= p.stock_minimo
             ORDER BY (COALESCE(inv.unidad, 0) - p.stock_minimo) ASC"
        );
    }

    /**
     * Reporte de inventario y rentabilidad por rango de fechas.
     * Incluye productos, stock actual, precios, ventas, ganancias y lotes.
     *
     * @return array<string, mixed>
     */
    public function reportePorFecha(string $desde, string $hasta, int $page = 1, int $perPage = 25, string $search = ''): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $search = trim($search);
        $params = ['desde' => $desde, 'hasta' => $hasta];
        $paramsProducto = [];
        $filtroBusqueda = '';
        if ($search !== '') {
            $filtroBusqueda = ' AND (p.codigo LIKE :busq1 OR p.descripcion LIKE :busq2)';
            $paramsProducto['busq1'] = "%{$search}%";
            $paramsProducto['busq2'] = "%{$search}%";
        }

        $conteo = $this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM vb_productos p WHERE p.activo = 1{$filtroBusqueda}",
            $paramsProducto
        );
        $totalRegistros = (int)($conteo['total'] ?? 0);
        $totalPages = max(1, (int)ceil($totalRegistros / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;
        $limitSql = (int)$perPage;
        $offsetSql = (int)$offset;

        $productos = $this->db->select(
            "SELECT p.id_producto, p.codigo, p.descripcion, p.presentacion,
                    p.valor_compra, p.valor_venta, p.valor_unidad, p.unidad_cerrada, p.fraccion,
                    p.unidades_intermedias, p.unidades_por_intermedio, p.nombre_intermedio, p.valor_intermedio,
                    p.tipo_venta, p.unidad_medida, p.cantidad_por_unidad,
                    COALESCE(inv.unidad, 0) AS stock_unidad,
                    COALESCE(inv.fraccion, 0) AS stock_fraccion
             FROM vb_productos p
             LEFT JOIN vb_inventario inv ON inv.id_producto = p.id_producto
             WHERE p.activo = 1{$filtroBusqueda}
             ORDER BY p.descripcion ASC
             LIMIT {$limitSql} OFFSET {$offsetSql}",
            $paramsProducto
        );

        $ids = array_map(static fn(array $p): int => (int)$p['id_producto'], $productos);
        $ventasPorProducto = [];
        $lotesPorProducto = [];
        $ventasTotales = [];
        $lotesTotales = 0;
        $lotesConStock = 0;
        $lotesVencidos = 0;
        $lotesProximos = 0;
        $hoy = date('Y-m-d');
        $limiteProximo = date('Y-m-d', strtotime('+60 days'));

        if ($ids) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $ventas = $this->db->select(
                "SELECT d.id_producto,
                        COUNT(DISTINCT f.id_factura) AS facturas,
                        COALESCE(SUM(d.unidades_inventario), 0) AS unidades_vendidas,
                        COALESCE(SUM(d.subtotal), 0) AS venta_neta,
                        COALESCE(SUM(d.iva_valor), 0) AS iva,
                        COALESCE(SUM(d.total), 0) AS venta_total,
                        COALESCE(SUM(d.cantidad_unidad), 0) AS cant_cajas,
                        COALESCE(SUM(d.cantidad_intermedia), 0) AS cant_intermedia,
                        COALESCE(SUM(d.cantidad_fraccion), 0) AS cant_fraccion,
                        COALESCE(SUM(d.cantidad_decimal), 0) AS cant_decimal,
                        COALESCE(SUM(
                            CASE
                                WHEN d.cantidad_fraccion > 0 AND d.cantidad_unidad = 0
                                     AND d.cantidad_intermedia = 0 AND d.cantidad_decimal = 0
                                    THEN d.subtotal / NULLIF(d.cantidad_fraccion, 0)
                                WHEN d.cantidad_intermedia > 0 AND d.cantidad_unidad = 0
                                     AND d.cantidad_fraccion = 0 AND d.cantidad_decimal = 0
                                    THEN d.subtotal / NULLIF(d.cantidad_intermedia, 0)
                                ELSE 0
                            END
                        ), 0) AS base_sueltas,
                        COALESCE(SUM(
                            CASE
                                WHEN d.cantidad_fraccion > 0 AND d.cantidad_unidad = 0
                                     AND d.cantidad_intermedia = 0 AND d.cantidad_decimal = 0
                                    THEN d.cantidad_fraccion
                                ELSE 0
                            END
                        ), 0) AS unidades_sueltas,
                        COALESCE(SUM(
                            CASE
                                WHEN d.cantidad_intermedia > 0 AND d.cantidad_unidad = 0
                                     AND d.cantidad_fraccion = 0 AND d.cantidad_decimal = 0
                                    THEN d.cantidad_intermedia
                                ELSE 0
                            END
                        ), 0) AS unidades_intermedias
                 FROM vb_detalle_facturas d
                 JOIN vb_facturas f ON f.id_factura = d.id_factura
                 WHERE f.fecha BETWEEN ? AND ?
                   AND f.estado IN ('ACTIVA', 'ACTIVO')
                   AND d.id_producto IN ({$placeholders})
                 GROUP BY d.id_producto",
                array_merge([$desde, $hasta], $ids)
            );
            foreach ($ventas as $v) {
                $ventasPorProducto[(int)$v['id_producto']] = $v;
            }

            $lotes = $this->db->select(
                "SELECT l.id_lote, l.id_producto, l.codigo_lote, l.cantidad, l.fecha_vencimiento,
                        p.descripcion, p.codigo, p.valor_compra, p.valor_venta
                 FROM vb_lotes l
                 JOIN vb_productos p ON p.id_producto = l.id_producto
                 WHERE p.activo = 1 AND l.id_producto IN ({$placeholders})
                 ORDER BY l.fecha_vencimiento ASC, l.id_lote ASC",
                $ids
            );
            foreach ($lotes as $l) {
                $idp = (int)$l['id_producto'];
                $cantidad = (int)$l['cantidad'];
                $fecha = (string)$l['fecha_vencimiento'];
                $lotesPorProducto[$idp][] = [
                    'id_lote' => (int)$l['id_lote'],
                    'codigo_lote' => (string)$l['codigo_lote'],
                    'cantidad' => $cantidad,
                    'fecha_vencimiento' => $fecha,
                    'estado' => $cantidad <= 0 ? 'AGOTADO' : ($fecha < $hoy ? 'VENCIDO' : ($fecha <= $limiteProximo ? 'PROXIMO' : 'VIGENTE')),
                ];
                $lotesTotales++;
                if ($cantidad > 0) {
                    $lotesConStock++;
                    if ($fecha < $hoy) {
                        $lotesVencidos++;
                    } elseif ($fecha <= $limiteProximo) {
                        $lotesProximos++;
                    }
                }
            }
        }

        $lista = [];
        $totales = [
            'productos' => $totalRegistros,
            'stock_unidades' => 0,
            'capital_invertido' => 0.0,
            'capital_venta' => 0.0,
            'unidades_vendidas' => 0.0,
            'venta_neta' => 0.0,
            'iva' => 0.0,
            'venta_total' => 0.0,
            'costo_ventas' => 0.0,
            'ganancia' => 0.0,
            'rentabilidad' => 0.0,
            'lotes' => $lotesTotales,
            'lotes_con_stock' => $lotesConStock,
            'lotes_vencidos' => $lotesVencidos,
            'lotes_proximos' => $lotesProximos,
        ];

        foreach ($productos as $p) {
            $idp = (int)$p['id_producto'];
            $stockUnidad = (int)($p['stock_unidad'] ?? 0);
            $stockFraccion = (float)($p['stock_fraccion'] ?? 0);
            $costo = (float)($p['valor_compra'] ?? 0);
            $venta = (float)($p['valor_venta'] ?? 0);
            $unidad = (float)($p['valor_unidad'] ?? 0);
            $v = $ventasPorProducto[$idp] ?? [];
            $unidadesVendidas = (float)($v['unidades_vendidas'] ?? 0);
            $ventaNeta = round((float)($v['venta_neta'] ?? 0), 2);
            $iva = round((float)($v['iva'] ?? 0), 2);
            $ventaTotal = round((float)($v['venta_total'] ?? 0), 2);

            // Costo real de la venta: cada presentación (caja, nivel intermedio,
            // sueltas) consume sus propias unidades mínimas. El costo unitario
            // (valor_compra) es el de una unidad mínima.
            $porCaja = max(1, (int)($p['unidad_cerrada'] ?? 1));
            $porIntermedio = max(1, (int)($p['unidades_por_intermedio'] ?? 1));
            $cantCajas = (float)($v['cant_cajas'] ?? 0);
            $cantIntermedia = (float)($v['cant_intermedia'] ?? 0);
            $cantFraccion = (float)($v['cant_fraccion'] ?? 0);
            $cantDecimal = (float)($v['cant_decimal'] ?? 0);
            $unidadesCajas = $cantCajas * $porCaja;
            $unidadesIntermedias = $cantIntermedia * $porIntermedio;
            $unidadesSueltas = $cantFraccion;
            $unidadesDecimal = $cantDecimal;
            $unidadesCosto = $unidadesCajas + $unidadesIntermedias + $unidadesSueltas + $unidadesDecimal;
            if ($unidadesCosto <= 0) {
                // Respaldo: si el detalle no trae el desglose, usar las unidades de inventario.
                $unidadesCosto = $unidadesVendidas;
            }
            $costoVentas = round($unidadesCosto * $costo, 2);
            $ganancia = round($ventaNeta - $costoVentas, 2);
            // Margen sobre la venta: (ganancia / venta neta) × 100.
            $margen = $ventaNeta > 0 ? round(($ganancia / $ventaNeta) * 100, 2) : 0.0;
            // Rentabilidad sobre el costo (markup): (ganancia / costo) × 100.
            $rentabilidad = $costoVentas > 0 ? round(($ganancia / $costoVentas) * 100, 2) : 0.0;

            // Precio unitario real vendido (neto de IVA), útil para productos que
            // se venden por caja o por unidades sueltas a distinto precio.
            $precioVentaUnitario = $unidadesVendidas > 0 ? round($ventaNeta / $unidadesVendidas, 2) : $venta;
            $margenUnitario = $costo > 0 && $precioVentaUnitario > 0
                ? round((($precioVentaUnitario - $costo) / $precioVentaUnitario) * 100, 2)
                : 0.0;
            $rentabilidadUnitaria = $costo > 0 && $precioVentaUnitario > 0
                ? round((($precioVentaUnitario - $costo) / $costo) * 100, 2)
                : 0.0;

            $capitalInvertido = round($stockUnidad * $costo, 2);
            if ((int)($p['fraccion'] ?? 0) > 0 && $porCaja > 1 && $unidad > 0) {
                $cajasCompletas = intdiv($stockUnidad, $porCaja);
                $sueltas = $stockUnidad % $porCaja;
                $capitalVenta = round($cajasCompletas * $venta + $sueltas * $unidad, 2);
            } else {
                $capitalVenta = round($stockUnidad * $venta, 2);
            }

            $lista[] = [
                'id_producto' => $idp,
                'codigo' => (string)$p['codigo'],
                'descripcion' => (string)$p['descripcion'],
                'presentacion' => (string)($p['presentacion'] ?? ''),
                'stock_unidad' => $stockUnidad,
                'stock_fraccion' => $stockFraccion,
                'valor_compra' => $costo,
                'valor_venta' => $venta,
                'valor_unidad' => $unidad,
                'unidad_cerrada' => $porCaja,
                'unidades_intermedias' => (int)($p['unidades_intermedias'] ?? 0),
                'unidades_por_intermedio' => $porIntermedio,
                'nombre_intermedio' => (string)($p['nombre_intermedio'] ?? ''),
                'valor_intermedio' => (float)($p['valor_intermedio'] ?? 0),
                'tipo_venta' => (string)($p['tipo_venta'] ?? 'UNIDAD'),
                'facturas_vendidas' => (int)($v['facturas'] ?? 0),
                'unidades_vendidas' => round($unidadesVendidas, 2),
                'unidades_costo' => round($unidadesCosto, 2),
                'cant_cajas' => round($cantCajas, 2),
                'cant_intermedia' => round($cantIntermedia, 2),
                'cant_fraccion' => round($cantFraccion, 2),
                'cant_decimal' => round($cantDecimal, 2),
                'precio_venta_unitario' => $precioVentaUnitario,
                'margen_unitario' => $margenUnitario,
                'rentabilidad_unitaria' => $rentabilidadUnitaria,
                'venta_neta' => $ventaNeta,
                'iva' => $iva,
                'venta_total' => $ventaTotal,
                'costo_ventas' => $costoVentas,
                'ganancia' => $ganancia,
                'margen' => $margen,
                'rentabilidad' => $rentabilidad,
                'capital_invertido' => $capitalInvertido,
                'capital_venta' => $capitalVenta,
                'lotes' => $lotesPorProducto[$idp] ?? [],
            ];

            $totales['stock_unidades'] += $stockUnidad;
            $totales['capital_invertido'] += $capitalInvertido;
            $totales['capital_venta'] += $capitalVenta;
            $totales['unidades_vendidas'] += $unidadesVendidas;
            $totales['venta_neta'] += $ventaNeta;
            $totales['iva'] += $iva;
            $totales['venta_total'] += $ventaTotal;
            $totales['costo_ventas'] += $costoVentas;
            $totales['ganancia'] += $ganancia;
        }

        foreach (['capital_invertido', 'capital_venta', 'unidades_vendidas', 'venta_neta', 'iva', 'venta_total', 'costo_ventas', 'ganancia'] as $campo) {
            $totales[$campo] = round($totales[$campo], 2);
        }
        $totales['rentabilidad'] = $totales['costo_ventas'] > 0
            ? round(($totales['ganancia'] / $totales['costo_ventas']) * 100, 2)
            : 0.0;

        return [
            'desde' => $desde,
            'hasta' => $hasta,
            'data' => $lista,
            'total' => $totalRegistros,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
            'totales' => $totales,
        ];
    }

    /**
     * Historial de movimientos de un producto
     */
    /** @return list<array<string, mixed>> */
    public function movimientos(int $idProducto, int $limit = 20, int $page = 1): array
    {
        $limit = max(1, min(100, $limit));
        $page = max(1, $page);
        $total = $this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM vb_movimientos_inventario WHERE id_producto = :id",
            ['id' => $idProducto]
        );
        $totalRegistros = (int)($total['total'] ?? 0);
        $totalPages = max(1, (int)ceil($totalRegistros / $limit));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $limit;
        $limitSql = (int)$limit;
        $offsetSql = (int)$offset;

        $data = $this->db->select(
            "SELECT m.*, u.nombre_usuario
             FROM vb_movimientos_inventario m
             LEFT JOIN vb_usuarios u ON m.id_usuario = u.id_usuario
             WHERE m.id_producto = :id
             ORDER BY m.created_at DESC, m.id_movimiento DESC
             LIMIT {$limitSql} OFFSET {$offsetSql}",
            ['id' => $idProducto]
        );

        return [
            'data'       => $data,
            'total'      => $totalRegistros,
            'page'       => $page,
            'perPage'    => $limit,
            'totalPages' => $totalPages,
        ];
    }

    /**
     * Movimientos de inventario en un rango de fechas, con totales
     *
     * @param string $tipo TODOS | INGRESO | EGRESO | AJUSTE | DEVOLUCION
     */
    /** @return list<array<string, mixed>> */
    /** @return array{data: list<array<string, mixed>>, desde: string, hasta: string, totales: array<string, mixed>} */
    public function movimientosPorFecha(string $desde, string $hasta, string $tipo = 'TODOS', int $idProducto = 0, int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $where  = ['DATE(m.created_at) BETWEEN :desde AND :hasta'];
        $params = ['desde' => $desde, 'hasta' => $hasta];

        if (in_array($tipo, ['INGRESO', 'EGRESO', 'AJUSTE', 'DEVOLUCION'], true)) {
            $where[] = 'm.tipo = :tipo';
            $params['tipo'] = $tipo;
        }

        if ($idProducto > 0) {
            $where[] = 'm.id_producto = :idp';
            $params['idp'] = $idProducto;
        }

        $sqlWhere = 'WHERE ' . implode(' AND ', $where);

        $conteo = $this->db->fetchOne(
            "SELECT COUNT(*) AS total
             FROM vb_movimientos_inventario m
             JOIN vb_productos p ON m.id_producto = p.id_producto
             {$sqlWhere}",
            $params
        );
        $totalRegistros = (int)($conteo['total'] ?? 0);
        $totalPages = max(1, (int)ceil($totalRegistros / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;
        $limitSql = (int)$perPage;
        $offsetSql = (int)$offset;

        $rows = $this->db->select(
            "SELECT m.*, p.codigo, p.descripcion, p.presentacion, p.unidad_cerrada,
                    p.valor_compra, p.valor_venta, u.nombre_usuario
             FROM vb_movimientos_inventario m
             JOIN vb_productos p ON m.id_producto = p.id_producto
             LEFT JOIN vb_usuarios u ON m.id_usuario = u.id_usuario
             {$sqlWhere}
             ORDER BY m.created_at DESC, m.id_movimiento DESC
             LIMIT {$limitSql} OFFSET {$offsetSql}",
            $params
        );

        $totales = [
            'registros' => $totalRegistros,
            'unidad'    => 0,
            'fraccion'  => 0,
            'valor'     => 0.0,
            'porTipo'   => [],
        ];

        $totalesRows = $this->db->select(
            "SELECT m.tipo, m.unidad, m.fraccion, p.unidad_cerrada, p.valor_compra
             FROM vb_movimientos_inventario m
             JOIN vb_productos p ON m.id_producto = p.id_producto
             {$sqlWhere}",
            $params
        );

        foreach ($totalesRows as $r) {
            $u = (int)$r['unidad'];
            $f = (int)$r['fraccion'];
            $undCerrada = max(1, (int)($r['unidad_cerrada'] ?? 1));
            $valorCompra = (float)($r['valor_compra'] ?? 0);

            $totales['unidad']   += $u;
            $totales['fraccion'] += $f;
            $totales['valor']    += $u * $valorCompra + $f * ($valorCompra / $undCerrada);

            $t = (string)$r['tipo'];
            if (!isset($totales['porTipo'][$t])) {
                $totales['porTipo'][$t] = ['registros' => 0, 'unidad' => 0, 'fraccion' => 0];
            }
            $totales['porTipo'][$t]['registros']++;
            $totales['porTipo'][$t]['unidad']   += $u;
            $totales['porTipo'][$t]['fraccion'] += $f;
        }

        $totales['valor'] = round($totales['valor'], 2);

        return [
            'data'       => $rows,
            'desde'      => $desde,
            'hasta'      => $hasta,
            'total'      => $totalRegistros,
            'page'       => $page,
            'perPage'    => $perPage,
            'totalPages' => $totalPages,
            'totales'    => $totales,
        ];
    }
}
