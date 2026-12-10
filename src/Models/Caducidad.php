<?php
namespace SIG\Models;

use SIG\Core\Database;
use DateTimeImmutable;

/**
 * Caducidad de productos (lotes en vb_lotes).
 *
 * El stock se lleva en unidades internas, así que la cantidad de un lote se
 * expresa en esas mismas unidades (una caja trae unidad_cerrada unidades).
 *
 * Reglas de las alertas:
 *  - Cada producto avisa con su propio umbral (umbral_alerta_caducidad) y, si
 *    no tiene uno, con los meses de aviso generales de la configuración.
 *  - Solo se avisa de lotes que aún tienen cantidad: un lote vacío (ya vendido)
 *    no es una pérdida real.
 *  - Un lote ya vencido se marca como VENCIDO aunque no tenga cantidad, para
 *    que el usuario lo pueda corregir o eliminar.
 */
class Caducidad
{
    public const ESTADO_VENCIDO = 'VENCIDO';
    public const ESTADO_PROXIMO = 'PROXIMO';
    public const ESTADO_VIGENTE = 'VIGENTE';

    private Database $db;
    private Configuracion $configuracion;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->configuracion = new Configuracion();
    }

    public static function hoy(): string
    {
        return date('Y-m-d');
    }

    /**
     * Meses de aviso de un producto: su umbral propio o, si no tiene, el general.
     */
    public static function mesesAvisoProducto(mixed $umbral, int $mesesGenerales): int
    {
        $meses = (int)($umbral ?? 0);

        return in_array($meses, Configuracion::MESES_AVISO, true) ? $meses : $mesesGenerales;
    }

    /**
     * Estado del lote frente a hoy. $meses = meses de aviso del producto.
     */
    public static function estadoLote(?string $fechaVencimiento, int $meses, ?string $hoy = null): string
    {
        if (empty($fechaVencimiento)) {
            return self::ESTADO_VIGENTE;
        }

        $hoy = $hoy ?? self::hoy();
        if ($fechaVencimiento < $hoy) {
            return self::ESTADO_VENCIDO;
        }

        $limite = (new DateTimeImmutable($hoy))->modify('+' . max(1, $meses) . ' months')->format('Y-m-d');

        return $fechaVencimiento <= $limite ? self::ESTADO_PROXIMO : self::ESTADO_VIGENTE;
    }

    /**
     * Días que faltan para caducar (negativo si ya venció).
     */
    public static function diasParaVencer(?string $fechaVencimiento, ?string $hoy = null): ?int
    {
        if (empty($fechaVencimiento)) {
            return null;
        }

        $hoyDt = new DateTimeImmutable($hoy ?? self::hoy());
        $venc  = new DateTimeImmutable($fechaVencimiento);

        return (int)$hoyDt->diff($venc)->format('%r%a');
    }

    /**
     * Meses de aviso configurados hoy (general y por producto).
     *
     * @return array{general: int, productos: array<int, int>}
     */
    public function configuracionAvisos(): array
    {
        $general = $this->configuracion->mesesAvisoCaducidad();
        $productos = [];

        $rows = $this->db->select(
            "SELECT id_producto, umbral_alerta_caducidad FROM vb_productos
             WHERE umbral_alerta_caducidad IS NOT NULL"
        );
        foreach ($rows as $r) {
            $productos[(int)$r['id_producto']] = self::mesesAvisoProducto($r['umbral_alerta_caducidad'], $general);
        }

        return ['general' => $general, 'productos' => $productos];
    }

    /**
     * Productos con lotes vencidos o próximos a caducar.
     *
     * @param string $estado   TODOS | PROXIMOS | VENCIDOS
     * @param int    $meses    Filtro manual de meses (0 = usar la configuración de cada producto)
     * @param string $buscar   Texto libre sobre descripción, código o lote
     * @param int    $limite   Máximo de productos a devolver
     *
     * @return list<array<string, mixed>>
     */
    public function proximosAVencer(int $meses = 0, string $estado = 'TODOS', string $buscar = '', int $limite = 300): array
    {
        $hoy = self::hoy();

        // Lotes con cantidad o vencidos: los agotados y vigentes no se avisan
        $rows = $this->db->select(
            "SELECT l.id_lote, l.id_producto, l.codigo_lote, l.cantidad, l.fecha_vencimiento,
                    p.codigo, p.descripcion, p.presentacion, p.unidad_cerrada, p.activo,
                    p.umbral_alerta_caducidad,
                    COALESCE(inv.unidad, 0) AS stock
             FROM vb_lotes l
             JOIN vb_productos p ON p.id_producto = l.id_producto
             LEFT JOIN vb_inventario inv ON inv.id_producto = p.id_producto
             WHERE (l.cantidad > 0 OR l.fecha_vencimiento < :hoy)
             ORDER BY l.fecha_vencimiento ASC, p.descripcion ASC",
            ['hoy' => $hoy]
        );

        $config = $this->configuracionAvisos();
        $general = $config['general'];
        $estado = strtoupper(trim($estado));
        $buscar = mb_strtolower(trim($buscar));
        $mesesFiltro = in_array($meses, Configuracion::MESES_AVISO, true) ? $meses : 0;

        $productos = [];
        foreach ($rows as $r) {
            $idProducto = (int)$r['id_producto'];
            $mesesProducto = self::mesesAvisoProducto($r['umbral_alerta_caducidad'], $general);
            $estadoLote = self::estadoLote($r['fecha_vencimiento'], $mesesProducto, $hoy);

            $pasaFiltroMeses = $mesesFiltro === 0
                || $estadoLote === self::ESTADO_VENCIDO
                || $r['fecha_vencimiento'] <= (new DateTimeImmutable($hoy))->modify('+' . $mesesFiltro . ' months')->format('Y-m-d');
            if (!$pasaFiltroMeses) {
                continue;
            }

            if (($estado === 'PROXIMOS' && $estadoLote !== self::ESTADO_PROXIMO)
                || ($estado === 'VENCIDOS' && $estadoLote !== self::ESTADO_VENCIDO)) {
                continue;
            }

            if ($buscar !== '') {
                $texto = mb_strtolower((string)$r['descripcion'] . ' ' . (string)$r['codigo'] . ' ' . (string)$r['codigo_lote']);
                if (!str_contains($texto, $buscar)) {
                    continue;
                }
            }

            if (!isset($productos[$idProducto])) {
                $productos[$idProducto] = [
                    'id_producto'        => $idProducto,
                    'codigo'             => $r['codigo'],
                    'descripcion'        => $r['descripcion'],
                    'presentacion'       => $r['presentacion'],
                    'unidad_cerrada'     => (int)($r['unidad_cerrada'] ?? 1),
                    'activo'             => (int)$r['activo'],
                    'stock'              => (int)$r['stock'],
                    'meses_aviso'        => $mesesProducto,
                    'umbral_propio'      => $r['umbral_alerta_caducidad'] !== null,
                    'lotes'              => [],
                    'lotes_vencidos'     => 0,
                    'lotes_proximos'     => 0,
                    'unidades_en_riesgo' => 0,
                    'fecha_mas_proxima'  => null,
                ];
            }

            $cantidad = (int)$r['cantidad'];
            $dias = self::diasParaVencer($r['fecha_vencimiento'], $hoy);
            $productos[$idProducto]['lotes'][] = [
                'id_lote'           => (int)$r['id_lote'],
                'codigo_lote'       => $r['codigo_lote'],
                'cantidad'          => $cantidad,
                'fecha_vencimiento' => $r['fecha_vencimiento'],
                'dias_restantes'    => $dias,
                'estado'            => $estadoLote,
            ];

            if ($estadoLote === self::ESTADO_VENCIDO) {
                $productos[$idProducto]['lotes_vencidos']++;
            } elseif ($estadoLote === self::ESTADO_PROXIMO) {
                $productos[$idProducto]['lotes_proximos']++;
            }

            if ($estadoLote !== self::ESTADO_VIGENTE && $cantidad > 0) {
                $productos[$idProducto]['unidades_en_riesgo'] += $cantidad;
            }

            $fecha = $r['fecha_vencimiento'];
            if ($fecha && ($productos[$idProducto]['fecha_mas_proxima'] === null || $fecha < $productos[$idProducto]['fecha_mas_proxima'])) {
                $productos[$idProducto]['fecha_mas_proxima'] = $fecha;
            }
        }

        $lista = array_values($productos);
        usort($lista, static function (array $a, array $b) {
            return strcmp((string)$a['fecha_mas_proxima'], (string)$b['fecha_mas_proxima']);
        });

        return array_slice($lista, 0, max(1, $limite));
    }

    /**
     * Resumen para el aviso que ve el usuario al entrar a Productos.
     *
     * @return array<string, mixed>
     */
    public function resumen(int $meses = 0): array
    {
        $lista = $this->proximosAVencer($meses, 'TODOS', '', 5000);

        $vencidos = 0;
        $proximos = 0;
        $unidades = 0;
        $detalle = [];

        foreach ($lista as $p) {
            if ($p['lotes_vencidos'] > 0) {
                $vencidos++;
            }
            if ($p['lotes_proximos'] > 0) {
                $proximos++;
            }
            $unidades += $p['unidades_en_riesgo'];

            if (count($detalle) < 8) {
                $detalle[] = [
                    'id_producto'       => $p['id_producto'],
                    'codigo'            => $p['codigo'],
                    'descripcion'       => $p['descripcion'],
                    'fecha_vencimiento' => $p['fecha_mas_proxima'],
                    'lotes_vencidos'    => $p['lotes_vencidos'],
                    'lotes_proximos'    => $p['lotes_proximos'],
                    'unidades_en_riesgo'=> $p['unidades_en_riesgo'],
                ];
            }
        }

        return [
            'meses_aviso'        => $meses > 0 ? $meses : $this->configuracion->mesesAvisoCaducidad(),
            'meses_general'      => $this->configuracion->mesesAvisoCaducidad(),
            'total_productos'    => count($lista),
            'productos_vencidos' => $vencidos,
            'productos_proximos' => $proximos,
            'unidades_en_riesgo' => $unidades,
            'detalle'            => $detalle,
        ];
    }

    /**
     * Lotes de un producto con su estado y el umbral que aplica.
     *
     * @return array{producto: array<string, mixed>, lotes: list<array<string, mixed>>}
     */
    public function lotesDeProducto(int $idProducto): array
    {
        $producto = $this->db->fetchOne(
            "SELECT p.id_producto, p.codigo, p.descripcion, p.presentacion, p.unidad_cerrada,
                    p.umbral_alerta_caducidad, p.activo, COALESCE(inv.unidad, 0) AS stock
             FROM vb_productos p
             LEFT JOIN vb_inventario inv ON inv.id_producto = p.id_producto
             WHERE p.id_producto = :id",
            ['id' => $idProducto]
        );

        if (!$producto) {
            throw new \RuntimeException('Producto no encontrado');
        }

        $general = $this->configuracion->mesesAvisoCaducidad();
        $meses = self::mesesAvisoProducto($producto['umbral_alerta_caducidad'], $general);

        $lotes = $this->db->select(
            "SELECT id_lote, codigo_lote, cantidad, fecha_vencimiento, created_at, updated_at
             FROM vb_lotes
             WHERE id_producto = :id
             ORDER BY fecha_vencimiento ASC, id_lote ASC",
            ['id' => $idProducto]
        );

        foreach ($lotes as &$lote) {
            $lote['cantidad'] = (int)$lote['cantidad'];
            $lote['estado'] = self::estadoLote($lote['fecha_vencimiento'], $meses);
            $lote['dias_restantes'] = self::diasParaVencer($lote['fecha_vencimiento']);
        }
        unset($lote);

        $producto['meses_aviso'] = $meses;
        $producto['meses_general'] = $general;
        $producto['umbral_propio'] = $producto['umbral_alerta_caducidad'] !== null;

        return ['producto' => $producto, 'lotes' => $lotes];
    }

    /**
     * Crea o actualiza un lote.
     *
     * Si el producto ya tiene un lote con el mismo número y fecha, se actualiza
     * (así se corrige la fecha de caducidad sin duplicar el registro).
     *
     * @param array<string, mixed> $data id_lote?, codigo_lote, cantidad, fecha_vencimiento
     */
    public function guardarLote(int $idProducto, array $data): int
    {
        $producto = $this->db->fetchOne(
            "SELECT id_producto FROM vb_productos WHERE id_producto = :id",
            ['id' => $idProducto]
        );
        if (!$producto) {
            throw new \RuntimeException('Producto no encontrado');
        }

        $codigo = trim((string)($data['codigo_lote'] ?? ''));
        if ($codigo === '') {
            throw new \InvalidArgumentException('Escriba el número de lote.');
        }
        $codigo = mb_substr($codigo, 0, 100);

        $cantidad = (int)($data['cantidad'] ?? 0);
        if ($cantidad < 0) {
            throw new \InvalidArgumentException('La cantidad del lote no puede ser negativa.');
        }

        $fecha = $this->validarFecha($data['fecha_vencimiento'] ?? null);
        $idLote = (int)($data['id_lote'] ?? 0);

        if ($idLote > 0) {
            $existente = $this->db->fetchOne(
                "SELECT id_lote FROM vb_lotes WHERE id_lote = :id AND id_producto = :p",
                ['id' => $idLote, 'p' => $idProducto]
            );
            if (!$existente) {
                throw new \RuntimeException('El lote no existe para este producto.');
            }

            $this->db->executeAffected(
                "UPDATE vb_lotes SET codigo_lote = :codigo, cantidad = :cantidad, fecha_vencimiento = :fecha
                 WHERE id_lote = :id",
                ['codigo' => $codigo, 'cantidad' => $cantidad, 'fecha' => $fecha, 'id' => $idLote]
            );

            return $idLote;
        }

        $duplicado = $this->db->fetchOne(
            "SELECT id_lote FROM vb_lotes
             WHERE id_producto = :p AND codigo_lote = :codigo AND fecha_vencimiento = :fecha
             LIMIT 1",
            ['p' => $idProducto, 'codigo' => $codigo, 'fecha' => $fecha]
        );

        if ($duplicado) {
            $this->db->executeAffected(
                "UPDATE vb_lotes SET cantidad = :cantidad WHERE id_lote = :id",
                ['cantidad' => $cantidad, 'id' => $duplicado['id_lote']]
            );

            return (int)$duplicado['id_lote'];
        }

        return $this->db->insert(
            "INSERT INTO vb_lotes (id_producto, codigo_lote, cantidad, fecha_vencimiento)
             VALUES (:p, :codigo, :cantidad, :fecha)",
            ['p' => $idProducto, 'codigo' => $codigo, 'cantidad' => $cantidad, 'fecha' => $fecha]
        );
    }

    public function eliminarLote(int $idLote): int
    {
        return $this->db->executeAffected(
            "DELETE FROM vb_lotes WHERE id_lote = :id",
            ['id' => $idLote]
        );
    }

    /**
     * Valida una fecha YYYY-MM-DD y la devuelve normalizada.
     */
    public function validarFecha(mixed $fecha): string
    {
        $fecha = trim((string)$fecha);
        $valida = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);

        if (!$valida || $valida->format('Y-m-d') !== $fecha) {
            throw new \InvalidArgumentException('La fecha de caducidad no es válida.');
        }

        return $fecha;
    }
}
