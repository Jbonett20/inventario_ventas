<?php
namespace SIG\Models;

use SIG\Core\Database;
use DomainException;
use InvalidArgumentException;

/**
 * Configuración de turnos de caja (solo administrador).
 *
 * Cada turno tiene un CÓDIGO único de letras y números (generado aleatoriamente)
 * y pertenece a un solo cajero. Un cajero puede tener varias configuraciones.
 */
class TurnoCajaConfig
{
    private Database $db;

    /** Días de la semana: 1=Lunes ... 7=Domingo (formato ISO-8601) */
    public const DIAS_SEMANA = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    private const MAXIMO_MONTO = 999999999999.99;
    private const ALFABETO_CODIGO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const LARGO_CODIGO = 8;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** @return list<array<string, mixed>> */
    public function listar(): array
    {
        // Lista solo turnos configurados que todavía no han sido cerrados definitivamente.
        // Un turno de caja cerrado ya no sirve y no debe volver a aparecer en la lista.
        $filas = $this->db->select(
            "SELECT c.id_turno_config, c.codigo, c.id_usuario, c.nombre, c.hora_inicio, c.hora_fin,
                    c.base_diaria, c.dias_semana, c.activo, c.created_at, c.updated_at,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario) AS cajero_nombre,
                    u.nombre_usuario AS cajero_usuario,
                    (SELECT t.id_turno FROM vb_turnos_caja t
                     WHERE t.id_usuario = c.id_usuario AND t.estado IN ('ABIERTO', 'PAUSADO')
                     ORDER BY t.id_turno DESC LIMIT 1) AS turno_abierto_id,
                    (SELECT t.estado FROM vb_turnos_caja t
                     WHERE t.id_usuario = c.id_usuario AND t.estado IN ('ABIERTO', 'PAUSADO')
                     ORDER BY t.id_turno DESC LIMIT 1) AS turno_abierto_estado,
                    (SELECT t.id_turno_config FROM vb_turnos_caja t
                     WHERE t.id_usuario = c.id_usuario AND t.estado IN ('ABIERTO', 'PAUSADO')
                     ORDER BY t.id_turno DESC LIMIT 1) AS turno_abierto_config
             FROM vb_turnos_config c
             LEFT JOIN vb_usuarios u ON u.id_usuario = c.id_usuario
             WHERE NOT EXISTS (
                 SELECT 1 FROM vb_turnos_caja t
                 WHERE t.id_turno_config = c.id_turno_config AND t.estado = 'CERRADO'
             )
             ORDER BY c.activo DESC, c.hora_inicio ASC, c.id_turno_config ASC"
        );
        return array_map([$this, 'normalizar'], $filas);
    }

    /** @return array<string, mixed>|null */
    public function obtener(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $fila = $this->db->fetchOne(
            "SELECT c.id_turno_config, c.codigo, c.id_usuario, c.nombre, c.hora_inicio, c.hora_fin,
                    c.base_diaria, c.dias_semana, c.activo, c.created_at, c.updated_at,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario) AS cajero_nombre,
                    u.nombre_usuario AS cajero_usuario
             FROM vb_turnos_config c
             LEFT JOIN vb_usuarios u ON u.id_usuario = c.id_usuario
             WHERE c.id_turno_config = :id",
            ['id' => $id]
        );
        return $fila ? $this->normalizar($fila) : null;
    }

    /** @return array<string, mixed>|null */
    public function obtenerPorCodigo(string $codigo): ?array
    {
        $codigo = strtoupper(trim($codigo));
        if ($codigo === '') {
            return null;
        }
        $fila = $this->db->fetchOne(
            "SELECT c.id_turno_config, c.codigo, c.id_usuario, c.nombre, c.hora_inicio, c.hora_fin,
                    c.base_diaria, c.dias_semana, c.activo, c.created_at, c.updated_at,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario) AS cajero_nombre,
                    u.nombre_usuario AS cajero_usuario
             FROM vb_turnos_config c
             LEFT JOIN vb_usuarios u ON u.id_usuario = c.id_usuario
             WHERE c.codigo = :codigo",
            ['codigo' => $codigo]
        );
        return $fila ? $this->normalizar($fila) : null;
    }

    /** @return array<string, mixed>|null */
    public function obtenerPorCajero(int $idUsuario): ?array
    {
        if ($idUsuario <= 0) {
            return null;
        }
        $fila = $this->db->fetchOne(
            "SELECT c.id_turno_config, c.codigo, c.id_usuario, c.nombre, c.hora_inicio, c.hora_fin,
                    c.base_diaria, c.dias_semana, c.activo, c.created_at, c.updated_at,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario) AS cajero_nombre,
                    u.nombre_usuario AS cajero_usuario
             FROM vb_turnos_config c
             LEFT JOIN vb_usuarios u ON u.id_usuario = c.id_usuario
             WHERE c.id_usuario = :id_usuario
               AND NOT EXISTS (
                   SELECT 1 FROM vb_turnos_caja t
                   WHERE t.id_turno_config = c.id_turno_config AND t.estado = 'CERRADO'
               )
             ORDER BY c.activo DESC, FIND_IN_SET(:dia, c.dias_semana) DESC, c.id_turno_config DESC
             LIMIT 1",
            ['id_usuario' => $idUsuario, 'dia' => (int)date('N')]
        );
        return $fila ? $this->normalizar($fila) : null;
    }

    /**
     * Turnos configurados vigentes para hoy.
     *
     * @return list<array<string, mixed>>
     */
    public function vigentesHoy(): array
    {
        $dia = (int)date('N');
        return array_values(array_filter($this->listar(), static function (array $c) use ($dia): bool {
            return (int)$c['activo'] === 1 && in_array($dia, $c['dias'], true);
        }));
    }

    /**
     * Un turno configurado ya fue cerrado definitivamente y no debe reutilizarse.
     */
    public function fueCerrado(int $idTurnoConfig): bool
    {
        if ($idTurnoConfig <= 0) {
            return false;
        }
        $fila = $this->db->fetchOne(
            "SELECT 1 AS cerrado FROM vb_turnos_caja
             WHERE id_turno_config = :id AND estado = 'CERRADO'
             LIMIT 1",
            ['id' => $idTurnoConfig]
        );
        return $fila !== null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function guardar(array $data, int $id = 0): array
    {
        $idUsuario = filter_var($data['id_usuario'] ?? null, FILTER_VALIDATE_INT);
        if ($idUsuario === false || $idUsuario <= 0) {
            throw new InvalidArgumentException('Selecciona el cajero al que pertenece el turno.');
        }
        $cajero = $this->db->fetchOne(
            "SELECT id_usuario, nombre_usuario, COALESCE(NULLIF(nombre_completo, ''), nombre_usuario) AS nombre,
                    tipo, estado, fecha_inicial, fecha_final
             FROM vb_usuarios WHERE id_usuario = :id",
            ['id' => $idUsuario]
        );
        if ($cajero === null) {
            throw new DomainException('El cajero seleccionado no existe.');
        }
        if (!in_array((int)$cajero['tipo'], [0, 1], true)) {
            throw new InvalidArgumentException('El turno solo puede asignarse a un cajero o administrador.');
        }
        $hoy = date('Y-m-d');
        if ((int)$cajero['estado'] !== 0
            || ($cajero['fecha_inicial'] !== null && $cajero['fecha_inicial'] > $hoy)
            || ($cajero['fecha_final'] !== null && $cajero['fecha_final'] < $hoy)) {
            throw new InvalidArgumentException('El cajero seleccionado no está activo.');
        }

        $horaInicio = $this->normalizarHora($data['hora_inicio'] ?? null);
        $horaFin = $this->normalizarHora($data['hora_fin'] ?? null);
        if ($horaInicio === null || $horaFin === null) {
            throw new InvalidArgumentException('Indica la hora de inicio y la hora de fin del turno.');
        }
        if ($horaInicio === $horaFin) {
            throw new InvalidArgumentException('La hora de fin debe ser distinta a la hora de inicio.');
        }

        $base = $data['base_diaria'] ?? null;
        if (!is_numeric($base) || !is_finite((float)$base)) {
            throw new InvalidArgumentException('Ingresa una base diaria válida.');
        }
        $base = (float)$base;
        if ($base < 0 || $base > self::MAXIMO_MONTO) {
            throw new InvalidArgumentException('La base diaria debe ser un número no negativo y válido.');
        }

        $dias = $this->normalizarDias($data['dias_semana'] ?? null);
        if (!$dias) {
            throw new InvalidArgumentException('Selecciona al menos un día de la semana.');
        }

        $activo = isset($data['activo']) ? (int)(bool)$data['activo'] : 1;

        $existente = null;
        if ($id > 0) {
            $existente = $this->obtener($id);
            if ($existente === null) {
                throw new DomainException('El turno configurado no existe.');
            }
            if ($this->fueCerrado($id)) {
                throw new DomainException('Este turno ya fue cerrado definitivamente y no se puede editar.');
            }
        }

        // Nombre dinámico: cajero + fecha en que se creó el turno.
        $nombre = $this->generarNombre($cajero, $id > 0 ? ($existente['created_at'] ?? null) : null);
        $nombre = $nombre !== '' ? $nombre : trim((string)($data['nombre'] ?? ''));

        $params = [
            'id_usuario'  => $idUsuario,
            'nombre'      => $nombre,
            'hora_inicio' => $horaInicio,
            'hora_fin'    => $horaFin,
            'base_diaria' => round($base, 2),
            'dias_semana' => implode(',', $dias),
            'activo'      => $activo,
        ];

        if ($id > 0) {
            $this->db->executeAffected(
                "UPDATE vb_turnos_config
                 SET id_usuario = :id_usuario, nombre = :nombre, hora_inicio = :hora_inicio, hora_fin = :hora_fin,
                     base_diaria = :base_diaria, dias_semana = :dias_semana, activo = :activo
                 WHERE id_turno_config = :id",
                $params + ['id' => $id]
            );
            return $this->obtener($id) ?? [];
        }

        $codigo = $this->generarCodigoUnico();
        $nuevoId = $this->db->insert(
            "INSERT INTO vb_turnos_config (codigo, id_usuario, nombre, hora_inicio, hora_fin, base_diaria, dias_semana, activo)
             VALUES (:codigo, :id_usuario, :nombre, :hora_inicio, :hora_fin, :base_diaria, :dias_semana, :activo)",
            $params + ['codigo' => $codigo]
        );
        return $this->obtener($nuevoId) ?? [];
    }

    /**
     * Nombre dinámico del turno: nombre del cajero + fecha de creación.
     *
     * @param array<string, mixed> $cajero
     */
    private function generarNombre(array $cajero, ?string $createdAt = null): string
    {
        $nombreCajero = trim((string)($cajero['nombre'] ?? $cajero['nombre_usuario'] ?? 'Cajero'));
        $timestamp = $createdAt !== null && $createdAt !== '' ? strtotime($createdAt) : time();
        if ($timestamp === false) {
            $timestamp = time();
        }
        $fecha = date('d/m/Y', $timestamp);
        $nombre = $nombreCajero . ' - ' . $fecha;
        if (mb_strlen($nombre) > 100) {
            $nombre = mb_substr($nombre, 0, 100);
        }
        return $nombre;
    }

    public function eliminar(int $id): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('El turno configurado no es válido.');
        }
        if ($this->obtener($id) === null) {
            throw new DomainException('El turno configurado no existe.');
        }
        if ($this->fueCerrado($id)) {
            throw new DomainException('Este turno ya fue cerrado definitivamente y no se puede eliminar.');
        }
        $this->db->executeAffected(
            'DELETE FROM vb_turnos_config WHERE id_turno_config = :id',
            ['id' => $id]
        );
    }

    /**
     * Código aleatorio único de letras y números (sin caracteres ambiguos como 0/O, 1/I).
     */
    public function generarCodigoUnico(): string
    {
        $maximo = strlen(self::ALFABETO_CODIGO) - 1;
        for ($intento = 0; $intento < 50; $intento++) {
            $codigo = '';
            for ($i = 0; $i < self::LARGO_CODIGO; $i++) {
                $codigo .= self::ALFABETO_CODIGO[random_int(0, $maximo)];
            }
            $existe = $this->db->fetchOne(
                'SELECT id_turno_config FROM vb_turnos_config WHERE codigo = :codigo',
                ['codigo' => $codigo]
            );
            if ($existe === null) {
                return $codigo;
            }
        }
        throw new DomainException('No se pudo generar un código único para el turno. Inténtalo de nuevo.');
    }

    /**
     * @param array<string, mixed> $fila
     * @return array<string, mixed>
     */
    private function normalizar(array $fila): array
    {
        $dias = array_values(array_filter(array_map('intval', explode(',', (string)($fila['dias_semana'] ?? '')))));
        sort($dias);

        $fila['id_turno_config'] = (int)$fila['id_turno_config'];
        $fila['id_usuario'] = $fila['id_usuario'] !== null ? (int)$fila['id_usuario'] : null;
        $fila['codigo'] = (string)($fila['codigo'] ?? '');
        $fila['base_diaria'] = round((float)$fila['base_diaria'], 2);
        $fila['activo'] = (int)$fila['activo'];
        $fila['dias'] = $dias;
        $fila['hora_inicio'] = substr((string)$fila['hora_inicio'], 0, 5);
        $fila['hora_fin'] = substr((string)$fila['hora_fin'], 0, 5);
        $fila['dias_semana'] = implode(',', $dias);
        $fila['dias_nombres'] = array_map(static fn(int $d): string => self::DIAS_SEMANA[$d] ?? (string)$d, $dias);
        $fila['cajero_nombre'] = (string)($fila['cajero_nombre'] ?? '');
        $fila['cajero_usuario'] = (string)($fila['cajero_usuario'] ?? '');
        $fila['turno_abierto_id'] = isset($fila['turno_abierto_id']) && $fila['turno_abierto_id'] !== null
            ? (int)$fila['turno_abierto_id'] : null;
        $fila['turno_abierto_estado'] = isset($fila['turno_abierto_estado']) && $fila['turno_abierto_estado'] !== null
            ? (string)$fila['turno_abierto_estado'] : null;
        $fila['turno_abierto_config'] = isset($fila['turno_abierto_config']) && $fila['turno_abierto_config'] !== null
            ? (int)$fila['turno_abierto_config'] : null;
        return $fila;
    }

    private function normalizarHora(mixed $valor): ?string
    {
        $texto = trim((string)$valor);
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/D', $texto, $m)) {
            return null;
        }
        return $m[1] . ':' . $m[2];
    }

    /**
     * @return list<int>
     */
    private function normalizarDias(mixed $valor): array
    {
        if (is_string($valor)) {
            $valor = explode(',', $valor);
        }
        if (!is_array($valor)) {
            return [];
        }
        $dias = [];
        foreach ($valor as $dia) {
            $dia = (int)$dia;
            if ($dia >= 1 && $dia <= 7) {
                $dias[$dia] = $dia;
            }
        }
        sort($dias);
        return array_values($dias);
    }
}
