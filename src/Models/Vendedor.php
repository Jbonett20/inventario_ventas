<?php
namespace SIG\Models;

use SIG\Core\Database;

/**
 * Modelo Vendedor
 *
 * Catálogo de vendedores independiente de los usuarios del sistema.
 * El usuario logueado (cajero) es quien cobra; la venta se puede asignar
 * a un vendedor registrado o al propio usuario.
 */
class Vendedor
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Listar vendedores con su total vendido (histórico)
     *
     * @return list<array<string, mixed>>
     */
    public function listar(bool $soloActivos = false, string $buscar = ''): array
    {
        $where  = [];
        $params = [];

        if ($soloActivos) {
            $where[] = 'v.activo = 1';
        }

        if ($buscar !== '') {
            $where[] = '(v.codigo LIKE :b1 OR v.cedula LIKE :b2 OR v.nombre LIKE :b3)';
            $params['b1'] = "%{$buscar}%";
            $params['b2'] = "%{$buscar}%";
            $params['b3'] = "%{$buscar}%";
        }

        $sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        return $this->db->select(
            "SELECT v.*,
                    (SELECT COUNT(*) FROM vb_facturas f
                      WHERE f.id_vendedor_registrado = v.id_vendedor AND f.estado = 'ACTIVA') AS ventas,
                    (SELECT COALESCE(SUM(f.total), 0) FROM vb_facturas f
                      WHERE f.id_vendedor_registrado = v.id_vendedor AND f.estado = 'ACTIVA') AS total_vendido
             FROM vb_vendedores v
             {$sqlWhere}
             ORDER BY v.activo DESC, v.nombre ASC",
            $params
        );
    }

    /**
     * Buscar vendedores por código, cédula o nombre (para el POS)
     *
     * @return list<array<string, mixed>>
     */
    public function buscar(string $q, int $limite = 20): array
    {
        $limite = ($limite > 0 && $limite <= 50) ? $limite : 20;

        return $this->db->select(
            "SELECT id_vendedor, codigo, cedula, nombre, comision
             FROM vb_vendedores
             WHERE activo = 1
               AND (codigo LIKE :q1 OR cedula LIKE :q2 OR nombre LIKE :q3)
             ORDER BY nombre ASC
             LIMIT :lim",
            [
                'q1'  => "%{$q}%",
                'q2'  => "%{$q}%",
                'q3'  => "%{$q}%",
                'lim' => $limite,
            ]
        );
    }

    /**
     * Obtener un vendedor por id
     *
     * @return array<string, mixed>|null
     */
    public function obtener(int $id): ?array
    {
        return $this->db->fetchOne(
            "SELECT * FROM vb_vendedores WHERE id_vendedor = :id",
            ['id' => $id]
        );
    }

    /**
     * Generar un código único con formato V0001, V0002, ...
     */
    public function siguienteCodigo(): string
    {
        $row = $this->db->fetchOne(
            "SELECT MAX(CAST(SUBSTRING(codigo, 2) AS UNSIGNED)) AS max_num
             FROM vb_vendedores
             WHERE codigo REGEXP '^V[0-9]+$'"
        );

        $numero = (int)($row['max_num'] ?? 0) + 1;

        // Garantizar que no se repita (por si hay códigos creados a mano)
        do {
            $codigo = 'V' . str_pad((string)$numero, 4, '0', STR_PAD_LEFT);
            $existe = $this->db->fetchOne(
                "SELECT id_vendedor FROM vb_vendedores WHERE codigo = :c",
                ['c' => $codigo]
            );
            $numero++;
        } while ($existe);

        return $codigo;
    }

    /**
     * Crear o actualizar un vendedor
     *
     * @param array<string, mixed> $data
     */
    public function guardar(array $data): int
    {
        $id     = (int)($data['id_vendedor'] ?? 0);
        $nombre = trim((string)($data['nombre'] ?? ''));
        $codigo = strtoupper(trim((string)($data['codigo'] ?? '')));
        $cedula = trim((string)($data['cedula'] ?? ''));

        if ($nombre === '') {
            throw new \RuntimeException('El nombre del vendedor es obligatorio');
        }
        if ($codigo === '') {
            $codigo = $this->siguienteCodigo();
        }
        if (mb_strlen($codigo) > 20) {
            throw new \RuntimeException('El código no puede superar los 20 caracteres');
        }

        $comision = (float)($data['comision'] ?? 0);
        if ($comision < 0 || $comision > 100) {
            throw new \RuntimeException('La comisión debe estar entre 0 y 100');
        }

        // Código único
        $dupCodigo = $this->db->fetchOne(
            "SELECT id_vendedor FROM vb_vendedores WHERE codigo = :c AND id_vendedor <> :id",
            ['c' => $codigo, 'id' => $id]
        );
        if ($dupCodigo) {
            throw new \RuntimeException("Ya existe un vendedor con el código {$codigo}");
        }

        // Cédula única (solo si se informa)
        if ($cedula !== '') {
            $dupCedula = $this->db->fetchOne(
                "SELECT id_vendedor, nombre FROM vb_vendedores WHERE cedula = :c AND id_vendedor <> :id",
                ['c' => $cedula, 'id' => $id]
            );
            if ($dupCedula) {
                throw new \RuntimeException("La cédula {$cedula} ya está registrada para {$dupCedula['nombre']}");
            }
        }

        $valores = [
            'codigo'    => $codigo,
            'cedula'    => ($cedula === '') ? null : $cedula,
            'nombre'    => $nombre,
            'telefono'  => trim((string)($data['telefono'] ?? '')) ?: null,
            'email'     => trim((string)($data['email'] ?? '')) ?: null,
            'direccion' => trim((string)($data['direccion'] ?? '')) ?: null,
            'comision'  => $comision,
            'activo'    => ((int)($data['activo'] ?? 1) === 0) ? 0 : 1,
        ];

        if ($id > 0) {
            $sets = [];
            $params = [];
            foreach ($valores as $col => $val) {
                $sets[] = "`{$col}` = :{$col}";
                $params[$col] = $val;
            }
            $params['__id'] = $id;

            $this->db->executeAffected(
                "UPDATE vb_vendedores SET " . implode(', ', $sets) . " WHERE id_vendedor = :__id",
                $params
            );
            return $id;
        }

        $cols    = implode(', ', array_map(fn($c) => "`{$c}`", array_keys($valores)));
        $holders = implode(', ', array_map(fn($c) => ":{$c}", array_keys($valores)));

        return $this->db->insert(
            "INSERT INTO vb_vendedores ({$cols}) VALUES ({$holders})",
            $valores
        );
    }

    /**
     * Eliminar un vendedor.
     * Si tiene ventas asignadas, la FK es ON DELETE SET NULL, así que se
     * recomienda desactivarlo en su lugar para no perder el histórico.
     *
     * @return array{nombre: mixed, codigo: mixed}
     */
    public function eliminar(int $id): array
    {
        $vendedor = $this->obtener($id);
        if (!$vendedor) {
            throw new \RuntimeException('El vendedor no existe');
        }

        $uso = $this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM vb_facturas WHERE id_vendedor_registrado = :id",
            ['id' => $id]
        );
        $ventas = (int)($uso['total'] ?? 0);

        if ($ventas > 0) {
            throw new \RuntimeException(
                "No se puede eliminar: tiene {$ventas} venta(s) asignada(s). " .
                "Desactívelo para conservar el historial."
            );
        }

        $this->db->executeAffected("DELETE FROM vb_vendedores WHERE id_vendedor = :id", ['id' => $id]);

        return ['nombre' => $vendedor['nombre'], 'codigo' => $vendedor['codigo']];
    }

    /**
     * Reporte de ventas por vendedor en un rango de fechas.
     *
     * Devuelve dos tipos de vendedor en una sola lista:
     *   REGISTRADO -> vb_vendedores (ventas con id_vendedor_registrado)
     *   USUARIO    -> usuarios del sistema que vendieron sin vendedor asignado
     *
     * @param bool $soloConVentas Omitir los que no vendieron nada en el rango
     * @return list<array<string, mixed>>
     */
    public function ventasPorVendedor(string $desde, string $hasta, bool $soloConVentas = true): array
    {
        $filas = $this->db->select(
            "SELECT 'REGISTRADO' AS tipo, v.id_vendedor AS id, v.codigo, v.cedula, v.nombre,
                    v.comision,
                    COUNT(f.id_factura) AS ventas,
                    COALESCE(SUM(f.total), 0) AS total,
                    COALESCE(SUM(f.ganancia), 0) AS ganancia
             FROM vb_vendedores v
             LEFT JOIN vb_facturas f
                    ON f.id_vendedor_registrado = v.id_vendedor
                   AND f.estado = 'ACTIVA'
                   AND f.fecha BETWEEN :desde1 AND :hasta1
             GROUP BY v.id_vendedor, v.codigo, v.cedula, v.nombre, v.comision

             UNION ALL

             SELECT 'USUARIO' AS tipo, u.id_usuario AS id, u.nombre_usuario AS codigo, NULL AS cedula,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario) AS nombre,
                    0 AS comision,
                    COUNT(f.id_factura) AS ventas,
                    COALESCE(SUM(f.total), 0) AS total,
                    COALESCE(SUM(f.ganancia), 0) AS ganancia
             FROM vb_usuarios u
             LEFT JOIN vb_facturas f
                    ON f.id_vendedor = u.id_usuario
                   AND f.id_vendedor_registrado IS NULL
                   AND f.estado = 'ACTIVA'
                   AND f.fecha BETWEEN :desde2 AND :hasta2
             GROUP BY u.id_usuario, u.nombre_usuario, u.nombre_completo

             ORDER BY total DESC, nombre ASC",
            [
                'desde1' => $desde,
                'hasta1' => $hasta,
                'desde2' => $desde,
                'hasta2' => $hasta,
            ]
        );

        $resultado = [];
        foreach ($filas as $f) {
            $f['ventas'] = (int)$f['ventas'];
            $f['total'] = (float)$f['total'];
            $f['ganancia'] = (float)$f['ganancia'];
            $f['comision'] = (float)$f['comision'];
            $f['promedio'] = $f['ventas'] > 0 ? round($f['total'] / $f['ventas'], 2) : 0.0;

            if ($soloConVentas && $f['ventas'] === 0) {
                continue;
            }
            $resultado[] = $f;
        }

        return $resultado;
    }

    /**
     * Detalle de las facturas de un vendedor en un rango de fechas
     *
     * @param string $tipo REGISTRADO | USUARIO
     * @return list<array<string, mixed>>
     */
    public function detalleVentas(string $desde, string $hasta, string $tipo, int $id): array
    {
        $condicion = ($tipo === 'USUARIO')
            ? 'f.id_vendedor = :id AND f.id_vendedor_registrado IS NULL'
            : 'f.id_vendedor_registrado = :id';

        return $this->db->select(
            "SELECT f.id_factura, f.codigo, f.fecha, f.hora, f.tipo, f.tipo_pago,
                    f.subtotal, f.total_iva, f.total, f.ganancia, f.estado,
                    c.nombre AS cliente_nombre, c.documento AS cliente_documento
             FROM vb_facturas f
             LEFT JOIN vb_clientes c ON f.id_cliente = c.id_cliente
             WHERE {$condicion}
               AND f.fecha BETWEEN :desde AND :hasta
             ORDER BY f.fecha DESC, f.id_factura DESC
             LIMIT 500",
            ['id' => $id, 'desde' => $desde, 'hasta' => $hasta]
        );
    }

    /**
     * Reporte contable de ventas por vendedor, filtrable por rango de fechas
     * y por turno de caja (cajero / turno).
     *
     * El vendedor de cada factura es el vendedor registrado si existe; si no,
     * el usuario (cajero) que la facturó.
     *
     * @param array{desde?: string, hasta?: string, id_turno?: int, id_usuario?: int, id_vendedor?: int, buscar?: string} $filtros
     * @return array{
     *   data: list<array<string, mixed>>,
     *   totales: array<string, mixed>,
     *   paginacion: array<string, int>,
     *   paginacion_turnos: array<string, int>,
     *   paginacion_vendedores: array<string, int>,
     *   filtros: array<string, mixed>
     * }
     */
    public function reporteContable(array $filtros = []): array
    {
        $where = ["f.estado IN ('ACTIVA', 'ACTIVO')"];
        $params = [];

        $desde = trim((string)($filtros['desde'] ?? ''));
        $hasta = trim((string)($filtros['hasta'] ?? ''));
        if ($desde !== '') {
            $where[] = 'f.fecha >= :desde';
            $params['desde'] = $desde;
        }
        if ($hasta !== '') {
            $where[] = 'f.fecha <= :hasta';
            $params['hasta'] = $hasta;
        }

        $idTurno = (int)($filtros['id_turno'] ?? 0);
        if ($idTurno > 0) {
            $where[] = 'f.id_turno = :id_turno';
            $params['id_turno'] = $idTurno;
        }

        $idUsuario = (int)($filtros['id_usuario'] ?? 0);
        if ($idUsuario > 0) {
            $where[] = 't.id_usuario = :id_usuario';
            $params['id_usuario'] = $idUsuario;
        }

        $idVendedor = (int)($filtros['id_vendedor'] ?? 0);
        if ($idVendedor > 0) {
            $where[] = '(v.id_vendedor = :id_vendedor_reg OR (f.id_vendedor_registrado IS NULL AND f.id_vendedor = :id_vendedor_usr))';
            $params['id_vendedor_reg'] = $idVendedor;
            $params['id_vendedor_usr'] = $idVendedor;
        }

        $buscar = trim((string)($filtros['buscar'] ?? ''));
        if ($buscar !== '') {
            $where[] = "(COALESCE(v.nombre, COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario, '')) LIKE :buscar
                        OR COALESCE(v.codigo, u.nombre_usuario, '') LIKE :buscar2)";
            $params['buscar'] = "%{$buscar}%";
            $params['buscar2'] = "%{$buscar}%";
        }

        $sqlWhere = implode(' AND ', $where);

        $filas = $this->db->select(
            "SELECT f.id_factura, f.codigo, f.fecha, f.hora, f.tipo, f.tipo_pago, f.estado,
                    f.subtotal, f.total_iva, f.total, f.descuento, f.ganancia,
                    f.pago_recibido, f.cambio, f.id_turno,
                    COALESCE(v.nombre, COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario, 'Sin vendedor')) AS vendedor_nombre,
                    COALESCE(v.codigo, u.nombre_usuario, '') AS vendedor_codigo,
                    CASE WHEN v.id_vendedor IS NOT NULL THEN 'REGISTRADO' ELSE 'USUARIO' END AS vendedor_tipo,
                    v.id_vendedor AS id_vendedor_registrado,
                    u.id_usuario AS id_usuario_vendedor,
                    COALESCE(NULLIF(c.nombre, ''), 'Consumidor final') AS cliente_nombre,
                    COALESCE(c.documento, '') AS cliente_documento,
                    t.id_turno, t.fecha AS turno_fecha, t.estado AS turno_estado,
                    t.abierto_en, t.cerrado_en, t.base_inicial AS turno_base_inicial,
                    COALESCE(t.efectivo_contado, 0) AS turno_efectivo_contado,
                    COALESCE(t.diferencia, 0) AS turno_diferencia,
                    COALESCE(NULLIF(caj.nombre_completo, ''), caj.nombre_usuario, '') AS cajero_nombre,
                    caj.nombre_usuario AS cajero_usuario,
                    cfg.codigo AS turno_codigo, cfg.nombre AS turno_nombre
             FROM vb_facturas f
             LEFT JOIN vb_vendedores v ON v.id_vendedor = f.id_vendedor_registrado
             LEFT JOIN vb_usuarios u ON u.id_usuario = f.id_vendedor
             LEFT JOIN vb_clientes c ON c.id_cliente = f.id_cliente
             LEFT JOIN vb_turnos_caja t ON t.id_turno = f.id_turno
             LEFT JOIN vb_usuarios caj ON caj.id_usuario = t.id_usuario
             LEFT JOIN vb_turnos_config cfg ON cfg.id_turno_config = t.id_turno_config
             WHERE {$sqlWhere}
             ORDER BY f.fecha DESC, f.id_factura DESC",
            $params
        );

        $totales = [
            'facturas'         => 0,
            'subtotal'         => 0.0,
            'iva'              => 0.0,
            'descuento'        => 0.0,
            'total'            => 0.0,
            'ganancia'         => 0.0,
            'pago_recibido'    => 0.0,
            'cambio'           => 0.0,
            'vendedores'       => [],
            'turnos'           => [],
            'por_metodo_pago'  => [],
        ];

        $data = [];
        foreach ($filas as $f) {
            $f['total'] = (float)$f['total'];
            $f['subtotal'] = (float)$f['subtotal'];
            $f['total_iva'] = (float)$f['total_iva'];
            $f['descuento'] = (float)$f['descuento'];
            $f['ganancia'] = (float)$f['ganancia'];
            $f['pago_recibido'] = (float)$f['pago_recibido'];
            $f['cambio'] = (float)$f['cambio'];
            $f['turno_base_inicial'] = (float)$f['turno_base_inicial'];
            $f['turno_efectivo_contado'] = (float)$f['turno_efectivo_contado'];
            $f['turno_diferencia'] = (float)$f['turno_diferencia'];
            $f['id_turno'] = $f['id_turno'] !== null ? (int)$f['id_turno'] : null;
            $f['id_vendedor_registrado'] = $f['id_vendedor_registrado'] !== null ? (int)$f['id_vendedor_registrado'] : null;
            $f['id_usuario_vendedor'] = $f['id_usuario_vendedor'] !== null ? (int)$f['id_usuario_vendedor'] : null;

            $totales['facturas']++;
            $totales['subtotal'] += $f['subtotal'];
            $totales['iva'] += $f['total_iva'];
            $totales['descuento'] += $f['descuento'];
            $totales['total'] += $f['total'];
            $totales['ganancia'] += $f['ganancia'];
            $totales['pago_recibido'] += $f['pago_recibido'];
            $totales['cambio'] += $f['cambio'];

            $claveVend = $f['vendedor_tipo'] . ':' . ($f['id_vendedor_registrado'] ?? $f['id_usuario_vendedor'] ?? 0);
            if (!isset($totales['vendedores'][$claveVend])) {
                $totales['vendedores'][$claveVend] = [
                    'nombre'   => $f['vendedor_nombre'],
                    'codigo'   => $f['vendedor_codigo'],
                    'tipo'     => $f['vendedor_tipo'],
                    'facturas' => 0,
                    'total'    => 0.0,
                    'ganancia' => 0.0,
                ];
            }
            $totales['vendedores'][$claveVend]['facturas']++;
            $totales['vendedores'][$claveVend]['total'] += $f['total'];
            $totales['vendedores'][$claveVend]['ganancia'] += $f['ganancia'];

            $claveTurno = $f['id_turno'] !== null ? (string)$f['id_turno'] : 'SIN';
            if (!isset($totales['turnos'][$claveTurno])) {
                $totales['turnos'][$claveTurno] = [
                    'id_turno'        => $f['id_turno'],
                    'turno_codigo'    => $f['turno_codigo'],
                    'turno_nombre'    => $f['turno_nombre'],
                    'cajero_nombre'   => $f['cajero_nombre'],
                    'cajero_usuario'  => $f['cajero_usuario'],
                    'turno_fecha'     => $f['turno_fecha'],
                    'turno_estado'    => $f['turno_estado'],
                    'base_inicial'    => $f['turno_base_inicial'],
                    'facturas'        => 0,
                    'total'           => 0.0,
                    'ganancia'        => 0.0,
                ];
            }
            $totales['turnos'][$claveTurno]['facturas']++;
            $totales['turnos'][$claveTurno]['total'] += $f['total'];
            $totales['turnos'][$claveTurno]['ganancia'] += $f['ganancia'];

            $metodo = strtoupper(trim((string)$f['tipo_pago'])) ?: 'EFECTIVO';
            if (!isset($totales['por_metodo_pago'][$metodo])) {
                $totales['por_metodo_pago'][$metodo] = ['metodo' => $metodo, 'facturas' => 0, 'total' => 0.0];
            }
            $totales['por_metodo_pago'][$metodo]['facturas']++;
            $totales['por_metodo_pago'][$metodo]['total'] += $f['total'];

            $data[] = $f;
        }

        $totales['vendedores'] = array_values($totales['vendedores']);
        foreach ($totales['vendedores'] as &$v) {
            $v['total'] = round($v['total'], 2);
            $v['ganancia'] = round($v['ganancia'], 2);
        }
        unset($v);
        usort($totales['vendedores'], static fn($a, $b) => $b['total'] <=> $a['total']);
        $totales['turnos'] = array_values($totales['turnos']);
        foreach ($totales['turnos'] as &$t) {
            $t['total'] = round($t['total'], 2);
            $t['ganancia'] = round($t['ganancia'], 2);
        }
        unset($t);
        $totales['por_metodo_pago'] = array_values($totales['por_metodo_pago']);
        foreach ($totales['por_metodo_pago'] as &$m) {
            $m['total'] = round($m['total'], 2);
        }
        unset($m);

        foreach (['subtotal', 'iva', 'descuento', 'total', 'ganancia', 'pago_recibido', 'cambio'] as $k) {
            $totales[$k] = round($totales[$k], 2);
        }

        $paginacion = $this->paginacion($data, (int)($filtros['pagina'] ?? 1), (int)($filtros['por_pagina'] ?? 10));
        $paginacionTurnos = $this->paginacion($totales['turnos'], (int)($filtros['pagina_turnos'] ?? 1), (int)($filtros['por_pagina_turnos'] ?? 10));
        $paginacionVendedores = $this->paginacion($totales['vendedores'], (int)($filtros['pagina_vendedores'] ?? 1), (int)($filtros['por_pagina_vendedores'] ?? 10));

        $dataPagina = array_slice($data, $paginacion['offset'], $paginacion['por_pagina']);
        $turnosPagina = array_slice($totales['turnos'], $paginacionTurnos['offset'], $paginacionTurnos['por_pagina']);
        $vendedoresPagina = array_slice($totales['vendedores'], $paginacionVendedores['offset'], $paginacionVendedores['por_pagina']);
        $totales['turnos'] = $turnosPagina;
        $totales['vendedores'] = $vendedoresPagina;

        foreach ([$paginacion, $paginacionTurnos, $paginacionVendedores] as &$p) {
            unset($p['offset']);
        }
        unset($p);

        return [
            'data'                  => $dataPagina,
            'totales'               => $totales,
            'paginacion'            => $paginacion,
            'paginacion_turnos'     => $paginacionTurnos,
            'paginacion_vendedores' => $paginacionVendedores,
            'filtros'               => $filtros,
        ];
    }

    /**
     * Calcula la paginación de una lista.
     *
     * @param list<mixed> $filas
     * @return array{pagina: int, por_pagina: int, total: int, total_paginas: int, offset: int}
     */
    private function paginacion(array $filas, int $pagina, int $porPagina): array
    {
        $total = count($filas);
        $porPagina = max(1, min(200, $porPagina));
        $totalPaginas = max(1, (int)ceil($total / $porPagina));
        $pagina = max(1, min($pagina, $totalPaginas));
        $offset = ($pagina - 1) * $porPagina;

        return [
            'pagina'        => $pagina,
            'por_pagina'    => $porPagina,
            'total'         => $total,
            'total_paginas' => $totalPaginas,
            'offset'        => $offset,
        ];
    }

    /**
     * Reporte contable completo (todas las facturas del filtro) para exportar.
     *
     * @param array<string, mixed> $filtros
     * @return array{data: list<array<string, mixed>>, totales: array<string, mixed>}
     */
    public function reporteContableCompleto(array $filtros = []): array
    {
        $filtros['pagina'] = 1;
        $filtros['por_pagina'] = 100000;
        $filtros['pagina_turnos'] = 1;
        $filtros['por_pagina_turnos'] = 100000;
        $filtros['pagina_vendedores'] = 1;
        $filtros['por_pagina_vendedores'] = 100000;
        return $this->reporteContable($filtros);
    }

    /**
     * Turnos de caja para el filtro del reporte contable.
     * Si se indica fecha, devuelve los turnos de ese día.
     *
     * @return list<array<string, mixed>>
     */
    public function turnosParaFiltro(?string $fecha = null): array
    {
        $where = '';
        $params = [];
        if ($fecha !== null && $fecha !== '') {
            $where = 'WHERE t.fecha = :fecha';
            $params['fecha'] = $fecha;
        }

        return $this->db->select(
            "SELECT t.id_turno, t.fecha, t.estado, t.id_usuario, t.id_turno_config,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario, '') AS cajero_nombre,
                    u.nombre_usuario AS cajero_usuario,
                    cfg.codigo AS turno_codigo, cfg.nombre AS turno_nombre,
                    t.base_inicial, t.abierto_en, t.cerrado_en,
                    (SELECT COUNT(*) FROM vb_facturas f WHERE f.id_turno = t.id_turno AND f.estado IN ('ACTIVA', 'ACTIVO')) AS ventas,
                    (SELECT COALESCE(SUM(f.total), 0) FROM vb_facturas f WHERE f.id_turno = t.id_turno AND f.estado IN ('ACTIVA', 'ACTIVO')) AS total
             FROM vb_turnos_caja t
             LEFT JOIN vb_usuarios u ON u.id_usuario = t.id_usuario
             LEFT JOIN vb_turnos_config cfg ON cfg.id_turno_config = t.id_turno_config
             {$where}
             ORDER BY t.fecha DESC, t.id_turno DESC
             LIMIT 300",
            $params
        );
    }

    /**
     * Cajeros (usuarios) para el filtro del reporte contable.
     *
     * @return list<array<string, mixed>>
     */
    public function cajerosParaFiltro(): array
    {
        return $this->db->select(
            "SELECT u.id_usuario, u.nombre_usuario,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario) AS nombre
             FROM vb_usuarios u
             WHERE u.tipo = 1 OR EXISTS (SELECT 1 FROM vb_turnos_caja t WHERE t.id_usuario = u.id_usuario)
             ORDER BY nombre ASC"
        );
    }

    /**
     * Vendedores (registrados) para el filtro del reporte contable.
     *
     * @return list<array<string, mixed>>
     */
    public function vendedoresParaFiltro(): array
    {
        return $this->db->select(
            "SELECT id_vendedor, codigo, nombre
             FROM vb_vendedores
             ORDER BY activo DESC, nombre ASC"
        );
    }
}
