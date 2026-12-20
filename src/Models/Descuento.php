<?php
namespace SIG\Models;

use SIG\Core\Database;

/**
 * Modelo Descuento
 *
 * Configuración de descuentos que el administrador define para la facturación:
 * por fecha, día, hora o rango; para todos los clientes o algunos específicos;
 * para todos los productos o productos específicos. Cada descuento tiene un
 * código único que el cajero ingresa en el POS para aplicarlo.
 */
class Descuento
{
    public const DIAS_SEMANA = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    public const TIPOS = ['PORCENTAJE', 'VALOR'];
    public const AMBITOS_FECHA = ['SIEMPRE', 'RANGO', 'FECHA', 'DIA', 'HORA'];
    public const AMBITOS = ['TODOS', 'ESPECIFICOS'];

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Listar descuentos configurados.
     *
     * @return list<array<string, mixed>>
     */
    public function listar(bool $soloActivos = false): array
    {
        $where = $soloActivos ? 'WHERE d.activo = 1' : '';
        $filas = $this->db->select(
            "SELECT d.*,
                    (SELECT COUNT(*) FROM vb_descuentos_productos dp WHERE dp.id_descuento = d.id_descuento) AS total_productos,
                    (SELECT COUNT(*) FROM vb_descuentos_clientes dc WHERE dc.id_descuento = d.id_descuento) AS total_clientes,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario, '') AS creado_por
             FROM vb_descuentos d
             LEFT JOIN vb_usuarios u ON u.id_usuario = d.id_usuario
             {$where}
             ORDER BY d.activo DESC, d.id_descuento DESC"
        );
        return array_map([$this, 'normalizar'], $filas);
    }

    /**
     * Obtener un descuento por id con sus productos y clientes.
     *
     * @return array<string, mixed>|null
     */
    public function obtener(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $fila = $this->db->fetchOne(
            "SELECT d.*,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario, '') AS creado_por
             FROM vb_descuentos d
             LEFT JOIN vb_usuarios u ON u.id_usuario = d.id_usuario
             WHERE d.id_descuento = :id",
            ['id' => $id]
        );
        if ($fila === null) {
            return null;
        }
        $descuento = $this->normalizar($fila);
        $descuento['productos'] = $this->productosDe($id);
        $descuento['clientes'] = $this->clientesDe($id);
        return $descuento;
    }

    /**
     * Obtener un descuento por su código único.
     *
     * @return array<string, mixed>|null
     */
    public function obtenerPorCodigo(string $codigo): ?array
    {
        $codigo = strtoupper(trim($codigo));
        if ($codigo === '') {
            return null;
        }
        $fila = $this->db->fetchOne(
            "SELECT d.* FROM vb_descuentos d WHERE d.codigo = :codigo LIMIT 1",
            ['codigo' => $codigo]
        );
        if ($fila === null) {
            return null;
        }
        $descuento = $this->normalizar($fila);
        $descuento['productos'] = $this->productosDe((int)$fila['id_descuento']);
        $descuento['clientes'] = $this->clientesDe((int)$fila['id_descuento']);
        return $descuento;
    }

    /**
     * @return list<int>
     */
    public function productosDe(int $idDescuento): array
    {
        $filas = $this->db->select(
            'SELECT id_producto FROM vb_descuentos_productos WHERE id_descuento = :id',
            ['id' => $idDescuento]
        );
        return array_map(static fn(array $f): int => (int)$f['id_producto'], $filas);
    }

    /**
     * @return list<int>
     */
    public function clientesDe(int $idDescuento): array
    {
        $filas = $this->db->select(
            'SELECT id_cliente FROM vb_descuentos_clientes WHERE id_descuento = :id',
            ['id' => $idDescuento]
        );
        return array_map(static fn(array $f): int => (int)$f['id_cliente'], $filas);
    }

    /**
     * Generar un código único legible para el descuento.
     */
    public function generarCodigo(): string
    {
        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($intento = 0; $intento < 50; $intento++) {
            $codigo = 'D' . strtoupper(bin2hex(random_bytes(2)));
            for ($i = 0; $i < 4; $i++) {
                $codigo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }
            $existe = $this->db->fetchOne(
                'SELECT id_descuento FROM vb_descuentos WHERE codigo = :c',
                ['c' => $codigo]
            );
            if ($existe === null) {
                return $codigo;
            }
        }
        return 'D' . strtoupper(bin2hex(random_bytes(4)));
    }

    /**
     * Crear o actualizar un descuento.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function guardar(array $data, int $id = 0): array
    {
        $nombre = trim((string)($data['nombre'] ?? ''));
        if ($nombre === '') {
            throw new \InvalidArgumentException('El nombre del descuento es obligatorio.');
        }
        if (mb_strlen($nombre) > 150) {
            throw new \InvalidArgumentException('El nombre no puede superar los 150 caracteres.');
        }

        $tipo = strtoupper(trim((string)($data['tipo'] ?? 'PORCENTAJE')));
        if (!in_array($tipo, self::TIPOS, true)) {
            throw new \InvalidArgumentException('El tipo de descuento no es válido.');
        }

        $valor = round((float)($data['valor'] ?? 0), 2);
        if ($valor <= 0) {
            throw new \InvalidArgumentException('El valor del descuento debe ser mayor que cero.');
        }
        if ($tipo === 'PORCENTAJE' && $valor > 100) {
            throw new \InvalidArgumentException('Un descuento porcentual no puede superar el 100%.');
        }

        $tope = null;
        if (($data['tope'] ?? '') !== '' && $data['tope'] !== null) {
            $tope = round((float)$data['tope'], 2);
            if ($tope < 0) {
                throw new \InvalidArgumentException('El tope no puede ser negativo.');
            }
        }

        $ambitoFecha = strtoupper(trim((string)($data['ambito_fecha'] ?? 'SIEMPRE')));
        if (!in_array($ambitoFecha, self::AMBITOS_FECHA, true)) {
            throw new \InvalidArgumentException('El ámbito de fecha no es válido.');
        }

        $fecha = $this->normalizarFecha($data['fecha'] ?? null);
        $fechaInicio = $this->normalizarFecha($data['fecha_inicio'] ?? null);
        $fechaFin = $this->normalizarFecha($data['fecha_fin'] ?? null);
        $diaSemana = isset($data['dia_semana']) && $data['dia_semana'] !== '' && $data['dia_semana'] !== null
            ? (int)$data['dia_semana'] : null;
        $horaInicio = $this->normalizarHora($data['hora_inicio'] ?? null);
        $horaFin = $this->normalizarHora($data['hora_fin'] ?? null);

        switch ($ambitoFecha) {
            case 'FECHA':
                if ($fecha === null) {
                    throw new \InvalidArgumentException('Indica la fecha del descuento.');
                }
                $fechaInicio = null;
                $fechaFin = null;
                $diaSemana = null;
                $horaInicio = null;
                $horaFin = null;
                break;
            case 'RANGO':
                if ($fechaInicio === null || $fechaFin === null) {
                    throw new \InvalidArgumentException('Indica la fecha inicial y la fecha final del rango.');
                }
                if ($fechaInicio > $fechaFin) {
                    throw new \InvalidArgumentException('La fecha inicial no puede ser mayor que la fecha final.');
                }
                $fecha = null;
                $diaSemana = null;
                $horaInicio = null;
                $horaFin = null;
                break;
            case 'DIA':
                if ($diaSemana === null || $diaSemana < 1 || $diaSemana > 7) {
                    throw new \InvalidArgumentException('Selecciona el día de la semana del descuento.');
                }
                $fecha = null;
                $fechaInicio = null;
                $fechaFin = null;
                $horaInicio = null;
                $horaFin = null;
                break;
            case 'HORA':
                if ($horaInicio === null || $horaFin === null) {
                    throw new \InvalidArgumentException('Indica la hora inicial y la hora final del descuento.');
                }
                if ($horaInicio === $horaFin) {
                    throw new \InvalidArgumentException('La hora inicial y la hora final no pueden ser iguales.');
                }
                $fecha = null;
                $fechaInicio = null;
                $fechaFin = null;
                $diaSemana = null;
                break;
            default:
                $fecha = null;
                $fechaInicio = null;
                $fechaFin = null;
                $diaSemana = null;
                $horaInicio = null;
                $horaFin = null;
        }

        $ambitoCliente = strtoupper(trim((string)($data['ambito_cliente'] ?? 'TODOS')));
        if (!in_array($ambitoCliente, self::AMBITOS, true)) {
            throw new \InvalidArgumentException('El ámbito de clientes no es válido.');
        }
        $ambitoProducto = strtoupper(trim((string)($data['ambito_producto'] ?? 'TODOS')));
        if (!in_array($ambitoProducto, self::AMBITOS, true)) {
            throw new \InvalidArgumentException('El ámbito de productos no es válido.');
        }

        $productos = $this->normalizarIds($data['productos'] ?? []);
        $clientes = $this->normalizarIds($data['clientes'] ?? []);
        if ($ambitoProducto === 'ESPECIFICOS' && !$productos) {
            throw new \InvalidArgumentException('Selecciona al menos un producto para el descuento.');
        }
        if ($ambitoCliente === 'ESPECIFICOS' && !$clientes) {
            throw new \InvalidArgumentException('Selecciona al menos un cliente para el descuento.');
        }
        if ($ambitoProducto === 'TODOS') {
            $productos = [];
        }
        if ($ambitoCliente === 'TODOS') {
            $clientes = [];
        }

        $codigo = strtoupper(trim((string)($data['codigo'] ?? '')));
        if ($codigo === '') {
            $codigo = $this->generarCodigo();
        }
        if (mb_strlen($codigo) > 30) {
            throw new \InvalidArgumentException('El código no puede superar los 30 caracteres.');
        }
        $dup = $this->db->fetchOne(
            'SELECT id_descuento FROM vb_descuentos WHERE codigo = :c AND id_descuento <> :id',
            ['c' => $codigo, 'id' => $id]
        );
        if ($dup !== null) {
            throw new \InvalidArgumentException("Ya existe un descuento con el código {$codigo}.");
        }

        $activo = ((int)($data['activo'] ?? 1) === 0) ? 0 : 1;

        $valores = [
            'codigo'          => $codigo,
            'nombre'          => $nombre,
            'descripcion'     => trim((string)($data['descripcion'] ?? '')) ?: null,
            'tipo'            => $tipo,
            'valor'           => $valor,
            'tope'            => $tope,
            'ambito_fecha'    => $ambitoFecha,
            'fecha'           => $fecha,
            'fecha_inicio'    => $fechaInicio,
            'fecha_fin'       => $fechaFin,
            'dia_semana'      => $diaSemana,
            'hora_inicio'     => $horaInicio,
            'hora_fin'        => $horaFin,
            'ambito_cliente'  => $ambitoCliente,
            'ambito_producto' => $ambitoProducto,
            'activo'          => $activo,
        ];

        $this->db->beginTransaction();
        try {
            if ($id > 0) {
                $existe = $this->db->fetchOne(
                    'SELECT id_descuento FROM vb_descuentos WHERE id_descuento = :id',
                    ['id' => $id]
                );
                if ($existe === null) {
                    throw new \DomainException('El descuento no existe.');
                }
                $sets = [];
                $params = ['__id' => $id];
                foreach ($valores as $col => $val) {
                    $sets[] = "`{$col}` = :{$col}";
                    $params[$col] = $val;
                }
                $this->db->executeAffected(
                    'UPDATE vb_descuentos SET ' . implode(', ', $sets) . ' WHERE id_descuento = :__id',
                    $params
                );
            } else {
                $valores['id_usuario'] = isset($data['id_usuario']) ? (int)$data['id_usuario'] : null;
                $cols = implode(', ', array_map(static fn(string $c): string => "`{$c}`", array_keys($valores)));
                $holders = implode(', ', array_map(static fn(string $c): string => ":{$c}", array_keys($valores)));
                $id = $this->db->insert(
                    "INSERT INTO vb_descuentos ({$cols}) VALUES ({$holders})",
                    $valores
                );
            }

            $this->db->executeAffected('DELETE FROM vb_descuentos_productos WHERE id_descuento = :id', ['id' => $id]);
            foreach ($productos as $idProducto) {
                $this->db->executeAffected(
                    'INSERT INTO vb_descuentos_productos (id_descuento, id_producto) VALUES (:d, :p)',
                    ['d' => $id, 'p' => $idProducto]
                );
            }

            $this->db->executeAffected('DELETE FROM vb_descuentos_clientes WHERE id_descuento = :id', ['id' => $id]);
            foreach ($clientes as $idCliente) {
                $this->db->executeAffected(
                    'INSERT INTO vb_descuentos_clientes (id_descuento, id_cliente) VALUES (:d, :c)',
                    ['d' => $id, 'c' => $idCliente]
                );
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }

        return $this->obtener($id) ?? [];
    }

    public function eliminar(int $id): void
    {
        if ($id <= 0) {
            throw new \InvalidArgumentException('El descuento no es válido.');
        }
        if ($this->obtener($id) === null) {
            throw new \DomainException('El descuento no existe.');
        }
        $this->db->executeAffected('DELETE FROM vb_descuentos WHERE id_descuento = :id', ['id' => $id]);
    }

    /**
     * Descuentos vigentes en un momento dado (activos y dentro de su ámbito de fecha/hora).
     *
     * @return list<array<string, mixed>>
     */
    public function vigentes(?string $fecha = null, ?string $hora = null): array
    {
        $fecha = $fecha !== null && $this->fechaValida($fecha) ? $fecha : date('Y-m-d');
        $hora = $hora !== null && $this->horaValida($hora) ? $hora : date('H:i:s');
        $dia = (int)date('N', strtotime($fecha));

        $filas = $this->db->select(
            "SELECT d.*,
                    (SELECT COUNT(*) FROM vb_descuentos_productos dp WHERE dp.id_descuento = d.id_descuento) AS total_productos,
                    (SELECT COUNT(*) FROM vb_descuentos_clientes dc WHERE dc.id_descuento = d.id_descuento) AS total_clientes
             FROM vb_descuentos d
             WHERE d.activo = 1
             ORDER BY d.id_descuento DESC"
        );

        $resultado = [];
        foreach ($filas as $fila) {
            if (!$this->vigenteEn($fila, $fecha, $hora, $dia)) {
                continue;
            }
            $descuento = $this->normalizar($fila);
            $descuento['productos'] = $this->productosDe((int)$fila['id_descuento']);
            $descuento['clientes'] = $this->clientesDe((int)$fila['id_descuento']);
            $resultado[] = $descuento;
        }
        return $resultado;
    }

    /**
     * ¿El descuento está vigente en la fecha/hora indicada?
     */
    public function vigenteEn(array $d, string $fecha, string $hora, ?int $dia = null): bool
    {
        if ((int)($d['activo'] ?? 0) !== 1) {
            return false;
        }
        $dia = $dia ?? (int)date('N', strtotime($fecha));
        $ambito = (string)($d['ambito_fecha'] ?? 'SIEMPRE');
        $porFecha = true;
        switch ($ambito) {
            case 'FECHA':
                $porFecha = (string)($d['fecha'] ?? '') === $fecha;
                break;
            case 'RANGO':
                $porFecha = (string)($d['fecha_inicio'] ?? '') <= $fecha
                    && (string)($d['fecha_fin'] ?? '') >= $fecha;
                break;
            case 'DIA':
                $porFecha = (int)($d['dia_semana'] ?? 0) === $dia;
                break;
            case 'HORA':
                $porFecha = true;
                break;
            default:
                $porFecha = true;
        }
        if (!$porFecha) {
            return false;
        }
        // Si el descuento tiene hora configurada, se exige que la hora actual
        // esté dentro del rango (aplica también a FECHA, RANGO y DIA).
        $horaInicio = trim((string)($d['hora_inicio'] ?? ''));
        $horaFin = trim((string)($d['hora_fin'] ?? ''));
        if ($horaInicio !== '' && $horaFin !== '') {
            return $this->horaEnRango($hora, $horaInicio, $horaFin);
        }
        return true;
    }

    /**
     * Valida un código de descuento contra el contexto de la venta (fecha/hora,
     * cliente y productos del carrito).
     *
     * @param array{id_cliente?: int, productos?: list<array{id_producto: int, subtotal: float}>} $contexto
     * @return array{valido: bool, mensaje: string, descuento?: array<string, mixed>, monto?: float, base?: float, aplica?: list<array<string, mixed>>}
     */
    public function validarCodigo(string $codigo, array $contexto = [], ?string $fecha = null, ?string $hora = null): array
    {
        $codigo = strtoupper(trim($codigo));
        if ($codigo === '') {
            return ['valido' => false, 'mensaje' => 'Ingresa un código de descuento.'];
        }

        $descuento = $this->obtenerPorCodigo($codigo);
        if ($descuento === null) {
            return ['valido' => false, 'mensaje' => 'El código de descuento no existe.'];
        }
        if ((int)$descuento['activo'] !== 1) {
            return ['valido' => false, 'mensaje' => 'El descuento está inactivo.'];
        }

        $fecha = $fecha !== null && $this->fechaValida($fecha) ? $fecha : date('Y-m-d');
        $hora = $hora !== null && $this->horaValida($hora) ? $hora : date('H:i:s');
        if (!$this->vigenteEn($descuento, $fecha, $hora)) {
            return ['valido' => false, 'mensaje' => 'El descuento no está vigente para esta fecha u hora.'];
        }

        $idCliente = (int)($contexto['id_cliente'] ?? 0);
        if ($descuento['ambito_cliente'] === 'ESPECIFICOS') {
            if ($idCliente <= 0 || !in_array($idCliente, $descuento['clientes'], true)) {
                return ['valido' => false, 'mensaje' => 'Este descuento no aplica para el cliente seleccionado.'];
            }
        }

        $productos = $contexto['productos'] ?? [];
        $aplica = [];
        $base = 0.0;
        if ($descuento['ambito_producto'] === 'ESPECIFICOS') {
            foreach ($productos as $p) {
                $idProducto = (int)($p['id_producto'] ?? 0);
                if (!in_array($idProducto, $descuento['productos'], true)) {
                    continue;
                }
                $subtotal = round((float)($p['subtotal'] ?? 0), 2);
                if ($subtotal <= 0) {
                    continue;
                }
                $aplica[] = ['id_producto' => $idProducto, 'subtotal' => $subtotal];
                $base += $subtotal;
            }
            if (!$aplica) {
                return ['valido' => false, 'mensaje' => 'Este descuento no aplica para los productos del carrito.'];
            }
        } else {
            foreach ($productos as $p) {
                $subtotal = round((float)($p['subtotal'] ?? 0), 2);
                if ($subtotal <= 0) {
                    continue;
                }
                $aplica[] = ['id_producto' => (int)($p['id_producto'] ?? 0), 'subtotal' => $subtotal];
                $base += $subtotal;
            }
            if ($base <= 0) {
                return ['valido' => false, 'mensaje' => 'El carrito está vacío.'];
            }
        }

        $monto = $this->calcularMonto($descuento, $base);
        if ($monto <= 0) {
            return ['valido' => false, 'mensaje' => 'El descuento no genera un monto aplicable.'];
        }

        return [
            'valido'    => true,
            'mensaje'   => 'Descuento aplicado.',
            'descuento' => $descuento,
            'monto'     => $monto,
            'base'      => round($base, 2),
            'aplica'    => $aplica,
        ];
    }

    /**
     * Calcular el monto del descuento sobre una base (subtotal neto de IVA).
     */
    public function calcularMonto(array $descuento, float $base): float
    {
        if ($base <= 0) {
            return 0.0;
        }
        $valor = (float)($descuento['valor'] ?? 0);
        $monto = ($descuento['tipo'] ?? 'PORCENTAJE') === 'PORCENTAJE'
            ? $base * $valor / 100
            : $valor;
        $tope = $descuento['tope'] ?? null;
        if ($tope !== null && $tope !== '' && (float)$tope > 0) {
            $monto = min($monto, (float)$tope);
        }
        return round(max(0, min($monto, $base)), 2);
    }

    /**
     * @param array<string, mixed> $fila
     * @return array<string, mixed>
     */
    private function normalizar(array $fila): array
    {
        $fila['id_descuento'] = (int)$fila['id_descuento'];
        $fila['valor'] = (float)$fila['valor'];
        $fila['tope'] = $fila['tope'] !== null ? (float)$fila['tope'] : null;
        $fila['activo'] = (int)$fila['activo'];
        $fila['dia_semana'] = $fila['dia_semana'] !== null ? (int)$fila['dia_semana'] : null;
        $fila['hora_inicio'] = $fila['hora_inicio'] ? substr((string)$fila['hora_inicio'], 0, 5) : null;
        $fila['hora_fin'] = $fila['hora_fin'] ? substr((string)$fila['hora_fin'], 0, 5) : null;
        $fila['total_productos'] = isset($fila['total_productos']) ? (int)$fila['total_productos'] : 0;
        $fila['total_clientes'] = isset($fila['total_clientes']) ? (int)$fila['total_clientes'] : 0;
        $fila['dia_nombre'] = $fila['dia_semana'] !== null ? (self::DIAS_SEMANA[$fila['dia_semana']] ?? '') : '';
        return $fila;
    }

    /**
     * @param mixed $valor
     * @return list<int>
     */
    private function normalizarIds(mixed $valor): array
    {
        if (is_string($valor)) {
            $valor = array_filter(array_map('trim', explode(',', $valor)), static fn(string $v): bool => $v !== '');
        }
        if (!is_array($valor)) {
            return [];
        }
        $ids = [];
        foreach ($valor as $v) {
            $id = (int)$v;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    private function normalizarFecha(mixed $valor): ?string
    {
        $texto = trim((string)$valor);
        return $this->fechaValida($texto) ? $texto : null;
    }

    private function normalizarHora(mixed $valor): ?string
    {
        $texto = trim((string)$valor);
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/D', $texto, $m)) {
            return null;
        }
        return $m[1] . ':' . $m[2] . ':00';
    }

    private function fechaValida(string $fecha): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $fecha));
        return checkdate($m, $d, $y);
    }

    private function horaValida(string $hora): bool
    {
        return (bool)preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/D', $hora);
    }

    private function horaEnRango(string $hora, string $inicio, string $fin): bool
    {
        $h = substr($hora, 0, 8);
        $i = substr($inicio, 0, 8);
        $f = substr($fin, 0, 8);
        if ($i <= $f) {
            return $h >= $i && $h <= $f;
        }
        // Rango que cruza la medianoche (ej. 22:00 a 02:00)
        return $h >= $i || $h <= $f;
    }
}
