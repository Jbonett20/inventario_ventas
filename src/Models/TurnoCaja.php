<?php
namespace SIG\Models;

use SIG\Core\Database;
use DomainException;
use InvalidArgumentException;
use LogicException;
use Throwable;

class TurnoCaja
{
    private Database $db;

    private const MAXIMO_MONTO = 999999999999.99;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** @return array<string, mixed>|null */
    public function obtenerAbierto(int $idUsuario): ?array
    {
        return $this->db->fetchOne(
            "SELECT t.id_turno, t.id_usuario, t.id_turno_config, t.fecha, t.base_inicial, t.base_diaria,
                    t.abierto_en, t.pausado_en, t.hora_inicio_prevista, t.hora_fin_prevista, t.estado,
                    c.nombre AS turno_nombre, c.codigo AS turno_codigo, c.id_usuario AS turno_id_usuario
             FROM vb_turnos_caja t
             LEFT JOIN vb_turnos_config c ON c.id_turno_config = t.id_turno_config
             WHERE t.id_usuario = :id_usuario AND t.estado IN ('ABIERTO', 'PAUSADO')
             ORDER BY t.id_turno DESC
             LIMIT 1",
            ['id_usuario' => $idUsuario]
        );
    }

    /**
     * Abre automáticamente el turno configurado del cajero cuando ya llegó su hora de inicio
     * y todavía no lo ha abierto. No lanza errores: si no aplica o falla, el cajero sigue
     * viendo su estado normal.
     */
    public function aperturaAutomatica(int $idUsuario): ?array
    {
        if ($idUsuario <= 0) {
            return null;
        }
        try {
            $usuario = $this->db->fetchOne(
                'SELECT tipo FROM vb_usuarios WHERE id_usuario = :id',
                ['id' => $idUsuario]
            );
            if ($usuario === null || !in_array((int)$usuario['tipo'], [0, 1], true)) {
                return null;
            }
            if ($this->obtenerAbierto($idUsuario) !== null) {
                return null;
            }

            $configModel = new TurnoCajaConfig();
            $hoy = date('Y-m-d');
            $ahora = date('H:i');
            $dia = (int)date('N');
            $candidato = null;
            foreach ($configModel->listar() as $config) {
                if ((int)$config['activo'] !== 1 || (int)($config['id_usuario'] ?? 0) !== $idUsuario) {
                    continue;
                }
                if ($config['fecha_programada'] !== null) {
                    if ((string)$config['fecha_programada'] !== $hoy) {
                        continue;
                    }
                } elseif (!in_array($dia, $config['dias'], true)) {
                    continue;
                }
                if ((string)$config['hora_inicio'] > $ahora) {
                    continue;
                }
                if ($candidato === null || (string)$config['hora_inicio'] < (string)$candidato['hora_inicio']) {
                    $candidato = $config;
                }
            }
            if ($candidato === null) {
                return null;
            }
            if ($configModel->fueCerrado((int)$candidato['id_turno_config'])) {
                return null;
            }

            $idTurno = $this->abrir($idUsuario, (float)$candidato['base_diaria'], (int)$candidato['id_turno_config']);
            return $this->obtener($idTurno);
        } catch (Throwable $e) {
            error_log('Apertura automática de turno falló para el usuario ' . $idUsuario . ': ' . $e->getMessage());
            return null;
        }
    }

        /**
     * Indica si el cajero tiene un turno abierto o pausado que debe cerrarse antes de abrir otro.
     *
     * @return array<string, mixed>|null
     */
    public function turnoPendienteCierre(int $idUsuario): ?array
    {
        return $this->obtenerAbierto($idUsuario);
    }
/**
     * Estado del turno del cajero para la vista de facturación.
     *
     * @return array<string, mixed>
     */
    public function estadoCajero(int $idUsuario): array
    {
        $usuario = $this->db->fetchOne(
            'SELECT tipo FROM vb_usuarios WHERE id_usuario = :id',
            ['id' => $idUsuario]
        );
        if ($usuario !== null && !in_array((int)$usuario['tipo'], [0, 1], true)) {
            return ['estado' => 'ACTIVO', 'turno' => null, 'mensaje' => ''];
        }
        $turno = $this->obtenerAbierto($idUsuario);
        // El administrador puede facturar sin turno; si tiene uno abierto, se le aplican sus reglas.
        if ($turno === null && $usuario !== null && (int)$usuario['tipo'] === 0) {
            return ['estado' => 'ACTIVO', 'turno' => null, 'mensaje' => ''];
        }
        if ($turno === null) {
            $turno = $this->aperturaAutomatica($idUsuario);
            if ($turno === null) {
                return ['estado' => 'SIN_TURNO', 'turno' => null, 'mensaje' => 'No tienes turno activo para este día.'];
            }
        }
        if ((string)$turno['fecha'] !== date('Y-m-d')) {
            $fecha = date('d/m/Y', strtotime((string)$turno['fecha']));
            return [
                'estado' => 'TURNO_ANTERIOR',
                'turno' => $turno,
                'mensaje' => 'Tu turno #' . (int)$turno['id_turno'] . ' sigue abierto desde el ' . $fecha . '. Ciérralo antes de abrir un turno de hoy.',
            ];
        }
        $fueraDeHorario = $this->mensajeFueraDeHorario($turno);
        if ($fueraDeHorario !== null) {
            return [
                'estado' => 'FUERA_DE_HORARIO',
                'turno' => $turno,
                'mensaje' => 'El horario de tu turno ya terminó. No puedes facturar, pero sí puedes cerrar el turno.',
            ];
        }
        if ($turno['estado'] === 'PAUSADO') {
            return ['estado' => 'PAUSADO', 'turno' => $turno, 'mensaje' => 'Tu turno está en pausa. Reanúdalo para poder facturar.'];
        }
        return ['estado' => 'ACTIVO', 'turno' => $turno, 'mensaje' => ''];
    }

    /**
     * Indica si el turno abierto del usuario ya está fuera de su horario programado.
     * En ese caso no se permiten movimientos, pero el turno sí puede cerrarse.
     *
     * @return array<string, mixed>|null El turno si está fuera de horario; null si no.
     */
    public function turnoFueraDeHorario(int $idUsuario): ?array
    {
        $turno = $this->obtenerAbierto($idUsuario);
        if ($turno === null || $this->mensajeFueraDeHorario($turno) === null) {
            return null;
        }
        return $turno;
    }

    /** @return array<string, mixed>|null */
    public function obtener(int $idTurno): array
    {
        return $this->db->fetchOne(
            "SELECT t.id_turno, t.id_usuario, t.id_turno_config, t.fecha, t.base_inicial, t.base_diaria,
                    t.abierto_en, t.cerrado_en, t.pausado_en, t.hora_inicio_prevista, t.hora_fin_prevista,
                    t.efectivo_esperado, t.efectivo_contado, t.diferencia, t.estado,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario) AS cajero_nombre,
                    c.nombre AS turno_nombre, c.codigo AS turno_codigo
             FROM vb_turnos_caja t
             JOIN vb_usuarios u ON u.id_usuario = t.id_usuario
             LEFT JOIN vb_turnos_config c ON c.id_turno_config = t.id_turno_config
             WHERE t.id_turno = :id_turno
             LIMIT 1",
            ['id_turno' => $idTurno]
        );
    }

    /**
     * Obtiene y bloquea el turno abierto dentro de la transacción que registra el movimiento.
     * Un turno pausado no permite registrar movimientos.
     *
     * @param bool $permitirSinTurno Si es true y el usuario no tiene turno, devuelve 0
     *                               (el movimiento queda sin turno). Solo para administradores.
     */
    public function bloquearTurnoAbierto(int $idUsuario, bool $permitirSinTurno = false): ?int
    {
        if (!$this->db->getConnection()->inTransaction()) {
            throw new LogicException('El turno solo puede bloquearse dentro de una transacción.');
        }

        $sql = "SELECT id_turno, fecha, estado, hora_inicio_prevista, hora_fin_prevista FROM vb_turnos_caja
                WHERE id_usuario = :id_usuario AND estado IN ('ABIERTO', 'PAUSADO')
                ORDER BY id_turno DESC LIMIT 1";
        if ($this->db->getConnection()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $sql .= ' FOR UPDATE';
        }
        $turno = $this->db->fetchOne($sql, ['id_usuario' => $idUsuario]);

        if ($turno === null) {
            $turno = $this->aperturaAutomatica($idUsuario);
            if ($turno === null) {
                return $permitirSinTurno ? 0 : null;
            }
            $turno = $this->db->fetchOne(
                "SELECT id_turno, fecha, estado, hora_inicio_prevista, hora_fin_prevista FROM vb_turnos_caja
                 WHERE id_turno = :id_turno",
                ['id_turno' => (int)$turno['id_turno']]
            );
        }
        if ((string)$turno['fecha'] !== date('Y-m-d')) {
            $fecha = date('d/m/Y', strtotime((string)$turno['fecha']));
            throw new DomainException('Tu turno #' . (int)$turno['id_turno'] . ' sigue abierto desde el ' . $fecha . '. Ciérralo antes de registrar movimientos de hoy.');
        }
        $fueraDeHorario = $this->mensajeFueraDeHorario($turno);
        if ($fueraDeHorario !== null) {
            throw new DomainException($fueraDeHorario);
        }
        if ($turno['estado'] === 'PAUSADO') {
            throw new DomainException('Tu turno está en pausa. Reanúdalo para poder registrar movimientos.');
        }

        return (int)$turno['id_turno'];
    }

    /** @return array<string, mixed> */
    public function resumen(int $idTurno): array
    {
        if ($idTurno <= 0) {
            throw new InvalidArgumentException('El turno seleccionado no es válido.');
        }

        $turno = $this->db->fetchOne(
            "SELECT t.id_turno, t.id_usuario, t.base_inicial, t.base_diaria, t.estado,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario) AS cajero_nombre,
                    c.nombre AS turno_nombre, c.codigo AS turno_codigo
             FROM vb_turnos_caja t LEFT JOIN vb_usuarios u ON u.id_usuario = t.id_usuario
             LEFT JOIN vb_turnos_config c ON c.id_turno_config = t.id_turno_config
             WHERE t.id_turno = :id_turno",
            ['id_turno' => $idTurno]
        );
        if ($turno === null) {
            throw new DomainException('No se encontró el turno solicitado.');
        }

        // Los pagos de la factura son la fuente de verdad; una factura pagada con
        // varios medios no debe sumarse completa a cada medio.
        $ventas = $this->totalesPorMetodo($this->db->select(
            "SELECT UPPER(TRIM(pg.metodo)) AS metodo, COALESCE(SUM(pg.monto), 0) AS total
             FROM vb_facturas_pagos pg
             JOIN vb_facturas f ON f.id_factura = pg.id_factura
             WHERE pg.id_turno = :id_turno AND f.estado IN ('ACTIVA', 'ACTIVO')
             GROUP BY UPPER(TRIM(pg.metodo))",
            ['id_turno' => $idTurno]
        ));
        $devoluciones = $this->totalesPorMetodo($this->db->select(
            "SELECT UPPER(TRIM(pg.metodo)) AS metodo, COALESCE(SUM(pg.monto), 0) AS total
             FROM vb_devoluciones_pagos pg
             JOIN vb_devoluciones d ON d.id_devolucion = pg.id_devolucion
             WHERE pg.id_turno = :id_turno
             GROUP BY UPPER(TRIM(pg.metodo))",
            ['id_turno' => $idTurno]
        ));
        $egresos = $this->totalesPorMetodo($this->db->select(
            "SELECT UPPER(TRIM(metodo_pago)) AS metodo, COALESCE(SUM(valor), 0) AS total
             FROM vb_egresos WHERE id_turno = :id_turno GROUP BY UPPER(TRIM(metodo_pago))",
            ['id_turno' => $idTurno]
        ));
        $cambio = $this->db->fetchOne(
            "SELECT COALESCE(SUM(cambio), 0) AS total
             FROM vb_facturas
             WHERE id_turno = :id_turno AND estado IN ('ACTIVA', 'ACTIVO')",
            ['id_turno' => $idTurno]
        );
        $venta = $this->db->fetchOne(
            "SELECT COUNT(*) AS cantidad, COALESCE(SUM(total), 0) AS total
             FROM vb_facturas WHERE id_turno = :id_turno AND estado IN ('ACTIVA', 'ACTIVO')",
            ['id_turno' => $idTurno]
        );

        $efectivoVentas = $ventas['EFECTIVO'] ?? 0.0;
        $devolucionEfectivo = $devoluciones['EFECTIVO'] ?? 0.0;
        $egresoEfectivo = $egresos['EFECTIVO'] ?? 0.0;
        // Los pagos de factura ya guardan los importes netos después de descontar el cambio.
        $efectivoEsperado = round(
            (float)$turno['base_inicial'] + $efectivoVentas - $devolucionEfectivo - $egresoEfectivo,
            2
        );

        $metodos = array_unique(array_merge(array_keys($ventas), array_keys($devoluciones), array_keys($egresos)));
        $mediosNoEfectivos = [];
        foreach ($metodos as $metodo) {
            if ($metodo === 'EFECTIVO') {
                continue;
            }

            $ventasMetodo = $ventas[$metodo] ?? 0.0;
            $devolucionesMetodo = $devoluciones[$metodo] ?? 0.0;
            $egresosMetodo = $egresos[$metodo] ?? 0.0;
            $mediosNoEfectivos[] = [
                'metodo'       => $metodo,
                'ventas'       => $ventasMetodo,
                'devoluciones' => $devolucionesMetodo,
                'egresos'      => $egresosMetodo,
                'neto'         => round($ventasMetodo - $devolucionesMetodo - $egresosMetodo, 2),
            ];
        }

        return [
            'id_turno'              => $idTurno,
            'id_usuario'            => (int)$turno['id_usuario'],
            'cajero_nombre'         => (string)($turno['cajero_nombre'] ?? ''),
            'turno_nombre'          => (string)($turno['turno_nombre'] ?? ''),
            'turno_codigo'          => (string)($turno['turno_codigo'] ?? ''),
            'estado'                => (string)($turno['estado'] ?? ''),
            'base_inicial'          => (float)$turno['base_inicial'],
            'base_diaria'           => (float)($turno['base_diaria'] ?? $turno['base_inicial']),
            'ventas_cantidad'       => (int)($venta['cantidad'] ?? 0),
            'ventas_total'          => (float)($venta['total'] ?? 0),
            'ventas_por_metodo'     => $ventas,
            'devoluciones_por_metodo' => $devoluciones,
            'egresos_por_metodo'    => $egresos,
            'ventas_efectivo'       => $efectivoVentas,
            'cambio_total'          => (float)($cambio['total'] ?? 0),
            'devolucion_efectivo'   => $devolucionEfectivo,
            'egreso_efectivo'       => $egresoEfectivo,
            'efectivo_esperado'     => $efectivoEsperado,
            'medios_no_efectivos'   => $mediosNoEfectivos,
        ];
    }

    /**
     * Abre el turno del cajero. Si se indica un turno configurado, se valida que
     * esté activo, que corresponda al día actual y que no haya otro turno activo.
     */
    public function abrir(int $idUsuario, float $baseInicial, ?int $idTurnoConfig = null): int
    {
        $this->validarMonto($baseInicial);
        if ($idUsuario <= 0) {
            throw new InvalidArgumentException('No se pudo identificar al cajero.');
        }

        $this->db->beginTransaction();
        try {
            $usuario = $this->db->fetchOne(
                'SELECT id_usuario, tipo FROM vb_usuarios WHERE id_usuario = :id FOR UPDATE',
                ['id' => $idUsuario]
            );
            if (!$usuario) {
                throw new DomainException('El cajero no existe.');
            }
            if (!in_array((int)$usuario['tipo'], [0, 1], true)) {
                throw new DomainException('Solo los cajeros y administradores pueden tener turno de caja.');
            }

            $turnoActivo = $this->db->fetchOne(
                "SELECT id_turno, fecha, estado FROM vb_turnos_caja
                 WHERE id_usuario = :id_usuario AND estado IN ('ABIERTO', 'PAUSADO')
                 ORDER BY id_turno DESC LIMIT 1 FOR UPDATE",
                ['id_usuario' => $idUsuario]
            );
            if ($turnoActivo) {
                $nombreCajero = $this->db->fetchOne(
                    "SELECT COALESCE(NULLIF(nombre_completo, ''), nombre_usuario) AS nombre FROM vb_usuarios WHERE id_usuario = :id",
                    ['id' => $idUsuario]
                );
                $quien = $nombreCajero['nombre'] ?? 'El cajero';
                $fechaActivo = (string)($turnoActivo['fecha'] ?? '');
                if ($fechaActivo !== '' && $fechaActivo !== date('Y-m-d')) {
                    $fecha = date('d/m/Y', strtotime($fechaActivo));
                    throw new DomainException($quien . ' tiene el turno #' . (int)$turnoActivo['id_turno'] . ' abierto desde el ' . $fecha . '. Ciérralo antes de abrir un turno nuevo.');
                }
                throw new DomainException($turnoActivo['estado'] === 'PAUSADO'
                    ? $quien . ' ya tiene un turno en pausa. Reanúdalo desde Configuración de Turnos.'
                    : $quien . ' ya tiene un turno de caja abierto.');
            }

            $config = null;
            if ($idTurnoConfig !== null && $idTurnoConfig > 0) {
                $config = (new TurnoCajaConfig())->obtener($idTurnoConfig);
                if ($config === null || (int)$config['activo'] !== 1) {
                    throw new DomainException('El turno seleccionado no está disponible.');
                }
                if ((int)($config['id_usuario'] ?? 0) !== $idUsuario) {
                    throw new DomainException('Este turno pertenece a otro cajero.');
                }
                if ((new TurnoCajaConfig())->fueCerrado((int)$config['id_turno_config'])) {
                    throw new DomainException('Este turno ya fue cerrado definitivamente. Crea un turno nuevo para el cajero.');
                }
                if (!empty($config['fecha_programada']) && (string)$config['fecha_programada'] !== date('Y-m-d')) {
                    $fechaConfig = date('d/m/Y', strtotime((string)$config['fecha_programada']));
                    throw new DomainException('El turno seleccionado esta programado para el ' . $fechaConfig . '.');
                }
                if (empty($config['fecha_programada']) && !in_array((int)date('N'), $config['dias'], true)) {
                    throw new DomainException('El turno seleccionado no está programado para el día de hoy.');
                }
                $baseInicial = (float)$config['base_diaria'];
            } else {
                // Sin turno configurado: se usa la configuración activa del cajero si existe.
                $config = (new TurnoCajaConfig())->obtenerPorCajero($idUsuario);
                if ($config !== null && (new TurnoCajaConfig())->fueCerrado((int)$config['id_turno_config'])) {
                    $config = null;
                }
                if ($config !== null && (int)$config['activo'] === 1) {
                    if (!empty($config['fecha_programada']) && (string)$config['fecha_programada'] !== date('Y-m-d')) {
                        $fechaConfig = date('d/m/Y', strtotime((string)$config['fecha_programada']));
                        throw new DomainException('Tu turno esta programado para el ' . $fechaConfig . '.');
                    }
                    if (empty($config['fecha_programada']) && !in_array((int)date('N'), $config['dias'], true)) {
                        throw new DomainException('Tu turno no está programado para el día de hoy.');
                    }
                    $baseInicial = (float)$config['base_diaria'];
                }
            }

            $fecha = date('Y-m-d');
            $idTurno = $this->db->insert(
                "INSERT INTO vb_turnos_caja
                    (id_usuario, id_turno_config, fecha, base_inicial, base_diaria,
                     hora_inicio_prevista, hora_fin_prevista, estado)
                 VALUES (:id_usuario, :config, :fecha, :base_inicial, :base_diaria,
                         :hora_inicio, :hora_fin, 'ABIERTO')",
                [
                    'id_usuario'   => $idUsuario,
                    'config'       => $config ? (int)$config['id_turno_config'] : null,
                    'fecha'        => $fecha,
                    'base_inicial' => round($baseInicial, 2),
                    'base_diaria'  => $config ? round((float)$config['base_diaria'], 2) : round($baseInicial, 2),
                    'hora_inicio'  => $config['hora_inicio'] ?? null,
                    'hora_fin'     => $config['hora_fin'] ?? null,
                ]
            );

            $this->db->commit();
            return $idTurno;
        } catch (Throwable $e) {
            if ($this->db->getConnection()->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    /**
     * Pausa el turno activo del cajero. Mientras esté pausado no puede facturar.
     */
    public function pausar(int $idUsuario, ?string $motivo = null): int
    {
        if ($idUsuario <= 0) {
            throw new InvalidArgumentException('No se pudo identificar al cajero.');
        }
        $motivo = $motivo !== null ? trim($motivo) : null;
        if ($motivo !== null && mb_strlen($motivo) > 255) {
            $motivo = mb_substr($motivo, 0, 255);
        }

        $this->db->beginTransaction();
        try {
            $turno = $this->db->fetchOne(
                "SELECT id_turno, fecha, estado, hora_inicio_prevista, hora_fin_prevista FROM vb_turnos_caja
                 WHERE id_usuario = :id_usuario AND estado IN ('ABIERTO', 'PAUSADO')
                 ORDER BY id_turno DESC LIMIT 1 FOR UPDATE",
                ['id_usuario' => $idUsuario]
            );
            if (!$turno) {
                throw new DomainException('No tienes un turno activo para pausar.');
            }
            if ((string)$turno['fecha'] !== date('Y-m-d')) {
                $fecha = date('d/m/Y', strtotime((string)$turno['fecha']));
                throw new DomainException('El turno #' . (int)$turno['id_turno'] . ' es del ' . $fecha . ' y no se puede pausar como turno de hoy. Ciérralo para liberar la caja.');
            }
            $fueraDeHorario = $this->mensajeFueraDeHorario($turno);
            if ($fueraDeHorario !== null) {
                throw new DomainException($fueraDeHorario);
            }
            if ($turno['estado'] === 'PAUSADO') {
                throw new DomainException('El turno ya está en pausa.');
            }

            $this->db->executeAffected(
                "UPDATE vb_turnos_caja SET estado = 'PAUSADO', pausado_en = NOW()
                 WHERE id_turno = :id AND estado = 'ABIERTO'",
                ['id' => (int)$turno['id_turno']]
            );
            $this->db->insert(
                "INSERT INTO vb_turnos_pausas (id_turno, id_usuario, pausado_en, motivo)
                 VALUES (:turno, :usuario, NOW(), :motivo)",
                ['turno' => (int)$turno['id_turno'], 'usuario' => $idUsuario, 'motivo' => $motivo ?: null]
            );

            $this->db->commit();
            return (int)$turno['id_turno'];
        } catch (Throwable $e) {
            if ($this->db->getConnection()->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    /**
     * Reanuda el turno pausado del cajero.
     */
    public function reanudar(int $idUsuario): int
    {
        if ($idUsuario <= 0) {
            throw new InvalidArgumentException('No se pudo identificar al cajero.');
        }

        $this->db->beginTransaction();
        try {
            $turno = $this->db->fetchOne(
                "SELECT id_turno, fecha, estado, hora_inicio_prevista, hora_fin_prevista FROM vb_turnos_caja
                 WHERE id_usuario = :id_usuario AND estado IN ('ABIERTO', 'PAUSADO')
                 ORDER BY id_turno DESC LIMIT 1 FOR UPDATE",
                ['id_usuario' => $idUsuario]
            );
            if (!$turno) {
                throw new DomainException('No tienes un turno activo para reanudar.');
            }
            if ((string)$turno['fecha'] !== date('Y-m-d')) {
                $fecha = date('d/m/Y', strtotime((string)$turno['fecha']));
                throw new DomainException('El turno #' . (int)$turno['id_turno'] . ' es del ' . $fecha . ' y no se puede reanudar como turno de hoy. Ciérralo para liberar la caja.');
            }
            $fueraDeHorario = $this->mensajeFueraDeHorario($turno);
            if ($fueraDeHorario !== null) {
                throw new DomainException($fueraDeHorario);
            }
            if ($turno['estado'] !== 'PAUSADO') {
                throw new DomainException('El turno no está en pausa.');
            }

            $this->db->executeAffected(
                "UPDATE vb_turnos_caja SET estado = 'ABIERTO', pausado_en = NULL
                 WHERE id_turno = :id AND estado = 'PAUSADO'",
                ['id' => (int)$turno['id_turno']]
            );
            $this->db->executeAffected(
                "UPDATE vb_turnos_pausas SET reanudado_en = NOW()
                 WHERE id_turno = :turno AND reanudado_en IS NULL",
                ['turno' => (int)$turno['id_turno']]
            );

            $this->db->commit();
            return (int)$turno['id_turno'];
        } catch (Throwable $e) {
            if ($this->db->getConnection()->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    /** @return array<string, mixed> */
    public function cerrar(int $idUsuario, int $idTurno, float $efectivoContado): array
    {
        $this->validarMonto($efectivoContado);
        if ($idUsuario <= 0 || $idTurno <= 0) {
            throw new InvalidArgumentException('El turno o el cajero no son válidos.');
        }

        $this->db->beginTransaction();
        try {
            $usuario = $this->db->fetchOne(
                'SELECT id_usuario, tipo FROM vb_usuarios WHERE id_usuario = :id FOR UPDATE',
                ['id' => $idUsuario]
            );
            if (!$usuario) {
                throw new DomainException('El cajero no existe.');
            }
            if (!in_array((int)$usuario['tipo'], [0, 1], true)) {
                throw new DomainException('Solo los cajeros y administradores pueden tener turno de caja.');
            }

            $turno = $this->db->fetchOne(
                "SELECT id_turno, fecha, estado, hora_inicio_prevista, hora_fin_prevista FROM vb_turnos_caja
                 WHERE id_turno = :id_turno AND id_usuario = :id_usuario AND estado IN ('ABIERTO', 'PAUSADO')
                 FOR UPDATE",
                ['id_turno' => $idTurno, 'id_usuario' => $idUsuario]
            );
            if (!$turno) {
                throw new DomainException('El turno ya está cerrado o no pertenece a este cajero.');
            }

            $resumen = $this->resumen($idTurno);
            $diferencia = round($efectivoContado - (float)$resumen['efectivo_esperado'], 2);
            $actualizados = $this->db->executeAffected(
                "UPDATE vb_turnos_caja
                 SET estado = 'CERRADO', cerrado_en = NOW(), pausado_en = NULL,
                     efectivo_esperado = :efectivo_esperado,
                     efectivo_contado = :efectivo_contado, diferencia = :diferencia
                 WHERE id_turno = :id_turno AND estado IN ('ABIERTO', 'PAUSADO')",
                [
                    'efectivo_esperado' => $resumen['efectivo_esperado'],
                    'efectivo_contado'  => round($efectivoContado, 2),
                    'diferencia'        => $diferencia,
                    'id_turno'          => $idTurno,
                ]
            );
            if ($actualizados !== 1) {
                throw new DomainException('No se pudo cerrar el turno. Actualiza la página e inténtalo de nuevo.');
            }

            $turnoCerrado = $this->db->fetchOne(
                "SELECT id_turno, id_usuario, id_turno_config, fecha, base_inicial, base_diaria,
                        abierto_en, cerrado_en, efectivo_esperado, efectivo_contado, diferencia, estado
                 FROM vb_turnos_caja
                 WHERE id_turno = :id_turno",
                ['id_turno' => $idTurno]
            );

            if (!$turnoCerrado) {
                throw new DomainException('No se encontró el turno después de cerrarlo.');
            }

            $turnoCerrado['resumen'] = $resumen;
            $this->db->commit();
            return $turnoCerrado;
        } catch (Throwable $e) {
            if ($this->db->getConnection()->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    /**
     * Reporte de turnos de caja agrupados por día, mes ?? año.
     *
     * @return array{agrupacion: string, inicio: string, fin: string, periodo_inicio: string, periodo_fin: string,
     *               turnos: list<array<string, mixed>>, grupos: list<array<string, mixed>>,
     *               totales: array<string, int|float>}
     */
    public function reporte(string $agrupacion, string $inicio, string $fin, int $pagina = 1, int $porPagina = 10, string $estado = '', int $paginaGrupo = 1, int $porPaginaGrupo = 10): array
    {
        $formatos = ['dia' => 10, 'mes' => 7, 'anio' => 4];
        if (!isset($formatos[$agrupacion])) {
            throw new InvalidArgumentException('La agrupación del reporte no es válida.');
        }
        foreach ([$inicio, $fin] as $fecha) {
            if (!$this->fechaValida($fecha)) {
                throw new InvalidArgumentException('El rango de fechas del reporte no es válido.');
            }
        }
        if ($inicio > $fin) {
            throw new InvalidArgumentException('La fecha inicial no puede ser posterior a la fecha final.');
        }
        $estado = strtoupper(trim($estado));
        if ($estado !== '' && !in_array($estado, ['ABIERTO', 'CERRADO', 'PAUSADO'], true)) {
            throw new InvalidArgumentException('El estado del turno no es válido.');
        }
        $pagina = max(1, $pagina);
        $porPagina = max(1, min(100, $porPagina));
        $paginaGrupo = max(1, $paginaGrupo);
        $porPaginaGrupo = max(1, min(100, $porPaginaGrupo));

        $filtroEstado = $estado !== '' ? ' AND t.estado = :estado' : '';
        $params = ['inicio' => $inicio, 'fin' => $fin];
        if ($estado !== '') {
            $params['estado'] = $estado;
        }

        $conteo = $this->db->fetchOne(
            "SELECT COUNT(*) AS total
             FROM vb_turnos_caja t
             WHERE t.fecha BETWEEN :inicio AND :fin{$filtroEstado}",
            $params
        );
        $totalTurnos = (int)($conteo['total'] ?? 0);
        $totalPaginas = max(1, (int)ceil($totalTurnos / $porPagina));
        if ($pagina > $totalPaginas) {
            $pagina = $totalPaginas;
        }
        $offset = ($pagina - 1) * $porPagina;
        $limiteSql = (int)$porPagina;
        $offsetSql = (int)$offset;

        $totales = [
            'turnos'            => $totalTurnos,
            'turnos_abiertos'   => 0,
            'turnos_cerrados'   => 0,
            'ventas_cantidad'   => 0,
            'ventas_total'      => 0.0,
            'devoluciones_total' => 0.0,
            'egresos_total'     => 0.0,
            'efectivo_contado'  => 0.0,
            'diferencia'        => 0.0,
        ];

        $resumenSql = "SELECT t.id_turno, t.fecha, t.estado,
                    t.efectivo_contado, t.diferencia,
                    COALESCE(v.cantidad, 0) AS ventas_cantidad,
                    COALESCE(v.total, 0) AS ventas_total,
                    COALESCE(d.total, 0) AS devoluciones_total,
                    COALESCE(e.total, 0) AS egresos_total
             FROM vb_turnos_caja t
             LEFT JOIN (
                 SELECT f.id_turno, COUNT(*) AS cantidad, SUM(f.total) AS total
                 FROM vb_facturas f
                 WHERE f.id_turno IS NOT NULL AND f.estado IN ('ACTIVA', 'ACTIVO')
                 GROUP BY f.id_turno
             ) v ON v.id_turno = t.id_turno
             LEFT JOIN (
                 SELECT id_turno, SUM(monto) AS total
                 FROM vb_devoluciones_pagos
                 WHERE id_turno IS NOT NULL
                 GROUP BY id_turno
             ) d ON d.id_turno = t.id_turno
             LEFT JOIN (
                 SELECT id_turno, SUM(monto) AS total
                 FROM (
                     SELECT id_turno, valor AS monto FROM vb_egresos WHERE id_turno IS NOT NULL
                     UNION ALL
                     SELECT id_turno, monto FROM vb_ingresos_factura_pagos WHERE id_turno IS NOT NULL
                 ) movimientos
                 GROUP BY id_turno
             ) e ON e.id_turno = t.id_turno
             WHERE t.fecha BETWEEN :inicio AND :fin{$filtroEstado}";
        $resumen = $this->db->select($resumenSql, $params);

        $formato = $formatos[$agrupacion];
        $grupos = [];
        foreach ($resumen as $fila) {
            $cerrado = $fila['estado'] === 'CERRADO';
            $totales[$cerrado ? 'turnos_cerrados' : 'turnos_abiertos']++;
            $totales['ventas_cantidad'] += (int)$fila['ventas_cantidad'];
            $totales['ventas_total'] += (float)$fila['ventas_total'];
            $totales['devoluciones_total'] += (float)$fila['devoluciones_total'];
            $totales['egresos_total'] += (float)$fila['egresos_total'];
            if ($cerrado) {
                $totales['efectivo_contado'] += (float)$fila['efectivo_contado'];
                $totales['diferencia'] += (float)$fila['diferencia'];
            }

            $periodo = substr((string)$fila['fecha'], 0, $formato);
            if (!isset($grupos[$periodo])) {
                $grupos[$periodo] = [
                    'periodo'           => $periodo,
                    'turnos'            => 0,
                    'turnos_abiertos'   => 0,
                    'turnos_cerrados'   => 0,
                    'ventas_cantidad'   => 0,
                    'ventas_total'      => 0.0,
                    'devoluciones_total' => 0.0,
                    'egresos_total'     => 0.0,
                    'efectivo_contado'  => 0.0,
                    'diferencia'        => 0.0,
                ];
            }
            $grupo = &$grupos[$periodo];
            $grupo['turnos']++;
            $grupo[$cerrado ? 'turnos_cerrados' : 'turnos_abiertos']++;
            $grupo['ventas_cantidad'] += (int)$fila['ventas_cantidad'];
            $grupo['ventas_total'] += (float)$fila['ventas_total'];
            $grupo['devoluciones_total'] += (float)$fila['devoluciones_total'];
            $grupo['egresos_total'] += (float)$fila['egresos_total'];
            if ($cerrado) {
                $grupo['efectivo_contado'] += (float)$fila['efectivo_contado'];
                $grupo['diferencia'] += (float)$fila['diferencia'];
            }
            unset($grupo);
        }

        $grupos = array_values($grupos);
        foreach ($grupos as &$grupo) {
            foreach (['ventas_total', 'devoluciones_total', 'egresos_total', 'efectivo_contado', 'diferencia'] as $campo) {
                $grupo[$campo] = round($grupo[$campo], 2);
            }
        }
        unset($grupo);

        foreach (['ventas_total', 'devoluciones_total', 'egresos_total', 'efectivo_contado', 'diferencia'] as $campo) {
            $totales[$campo] = round($totales[$campo], 2);
        }

        $totalGrupos = count($grupos);
        $totalPaginasGrupo = max(1, (int)ceil($totalGrupos / $porPaginaGrupo));
        if ($paginaGrupo > $totalPaginasGrupo) {
            $paginaGrupo = $totalPaginasGrupo;
        }
        $gruposPagina = array_slice($grupos, ($paginaGrupo - 1) * $porPaginaGrupo, $porPaginaGrupo);

        $turnos = $this->db->select(
            "SELECT t.id_turno, t.id_usuario, t.id_turno_config, t.fecha, t.estado, t.abierto_en, t.cerrado_en,
                    t.base_inicial, t.base_diaria, t.efectivo_esperado, t.efectivo_contado, t.diferencia,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario) AS cajero_nombre,
                    c.codigo AS turno_codigo, c.nombre AS turno_nombre,
                    COALESCE(v.cantidad, 0) AS ventas_cantidad,
                    COALESCE(v.total, 0) AS ventas_total,
                    COALESCE(v.efectivo, 0) AS ventas_efectivo,
                    COALESCE(v.cambio, 0) AS cambio_total
             FROM vb_turnos_caja t
             JOIN vb_usuarios u ON u.id_usuario = t.id_usuario
             LEFT JOIN vb_turnos_config c ON c.id_turno_config = t.id_turno_config
             LEFT JOIN (
                 SELECT f.id_turno, COUNT(*) AS cantidad, SUM(f.total) AS total,
                        SUM(CASE WHEN f.tipo_pago = 'EFECTIVO' THEN f.total ELSE 0 END) AS efectivo,
                        SUM(f.cambio) AS cambio
                 FROM vb_facturas f
                 WHERE f.id_turno IS NOT NULL AND f.estado IN ('ACTIVA', 'ACTIVO')
                 GROUP BY f.id_turno
             ) v ON v.id_turno = t.id_turno
             WHERE t.fecha BETWEEN :inicio AND :fin{$filtroEstado}
             ORDER BY t.abierto_en DESC, t.id_turno DESC
             LIMIT {$limiteSql} OFFSET {$offsetSql}",
            $params
        );

        $devoluciones = $this->totalesPorTurno(
            "SELECT id_turno, SUM(monto) AS total
             FROM vb_devoluciones_pagos
             WHERE id_turno IS NOT NULL
             GROUP BY id_turno"
        );
        $egresos = $this->totalesPorTurno(
            "SELECT id_turno, SUM(monto) AS total
             FROM (
                 SELECT id_turno, valor AS monto FROM vb_egresos WHERE id_turno IS NOT NULL
                 UNION ALL
                 SELECT id_turno, monto FROM vb_ingresos_factura_pagos WHERE id_turno IS NOT NULL
             ) movimientos
             GROUP BY id_turno"
        );

        $lista = [];
        foreach ($turnos as $turno) {
            $idTurno = (int)$turno['id_turno'];
            $cerrado = $turno['estado'] === 'CERRADO';
            $lista[] = [
                'id_turno'          => $idTurno,
                'id_turno_config'   => $turno['id_turno_config'] !== null ? (int)$turno['id_turno_config'] : null,
                'fecha'             => (string)$turno['fecha'],
                'cajero_nombre'     => (string)$turno['cajero_nombre'],
                'turno_codigo'      => (string)($turno['turno_codigo'] ?? ''),
                'turno_nombre'      => (string)($turno['turno_nombre'] ?? ''),
                'estado'            => (string)$turno['estado'],
                'abierto_en'        => $turno['abierto_en'],
                'cerrado_en'        => $turno['cerrado_en'],
                'base_inicial'      => (float)$turno['base_inicial'],
                'base_diaria'       => (float)($turno['base_diaria'] ?? $turno['base_inicial']),
                'ventas_cantidad'   => (int)$turno['ventas_cantidad'],
                'ventas_total'      => round((float)$turno['ventas_total'], 2),
                'ventas_efectivo'   => round((float)$turno['ventas_efectivo'], 2),
                'cambio_total'      => round((float)$turno['cambio_total'], 2),
                'devoluciones_total' => $devoluciones[$idTurno] ?? 0.0,
                'egresos_total'     => $egresos[$idTurno] ?? 0.0,
                'efectivo_esperado' => $cerrado ? (float)$turno['efectivo_esperado'] : null,
                'efectivo_contado'  => $cerrado ? (float)$turno['efectivo_contado'] : null,
                'diferencia'        => $cerrado ? (float)$turno['diferencia'] : null,
            ];
        }

        return [
            'agrupacion'      => $agrupacion,
            'inicio'          => $inicio,
            'fin'             => $fin,
            'estado'          => $estado,
            'periodo_inicio'  => $grupos ? $grupos[0]['periodo'] : '',
            'periodo_fin'     => $grupos ? $grupos[count($grupos) - 1]['periodo'] : '',
            'turnos'          => $lista,
            'grupos'          => $gruposPagina,
            'totales'         => $totales,
            'paginacion'      => [
                'pagina'       => $pagina,
                'por_pagina'   => $porPagina,
                'total'        => $totalTurnos,
                'total_paginas' => $totalPaginas,
            ],
            'paginacion_grupos' => [
                'pagina'       => $paginaGrupo,
                'por_pagina'   => $porPaginaGrupo,
                'total'        => $totalGrupos,
                'total_paginas' => $totalPaginasGrupo,
            ],
        ];
    }

    /**
     * @return array<int, float>
     */
    private function totalesPorTurno(string $sql): array
    {
        $totales = [];
        foreach ($this->db->select($sql) as $fila) {
            $totales[(int)$fila['id_turno']] = round((float)$fila['total'], 2);
        }

        return $totales;
    }

    private function fechaValida(string $fecha): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha)) {
            return false;
        }

        $partes = explode('-', $fecha);
        return checkdate((int)$partes[1], (int)$partes[2], (int)$partes[0]);
    }

    private function validarMonto(float $monto): void
    {
        if (!is_finite($monto) || $monto < 0 || $monto > self::MAXIMO_MONTO) {
            throw new InvalidArgumentException('El monto debe ser un número no negativo y válido.');
        }
    }

    /** @param array<string, mixed> $turno */
    private function mensajeFueraDeHorario(array $turno): ?string
    {
        $inicio = trim((string)($turno['hora_inicio_prevista'] ?? ''));
        $fin = trim((string)($turno['hora_fin_prevista'] ?? ''));
        if ($inicio === '' || $fin === '') {
            return null;
        }
        $inicio = substr($inicio, 0, 5);
        $fin = substr($fin, 0, 5);
        $ahora = date('H:i');
        $dentro = $inicio <= $fin
            ? ($ahora >= $inicio && $ahora <= $fin)
            : ($ahora >= $inicio || $ahora <= $fin);
        if ($dentro) {
            return null;
        }
        return 'Tu turno está programado de ' . $inicio . ' a ' . $fin . '. Solo puedes operar dentro de ese horario.';
    }

    /**
     * @param list<array<string, mixed>> $filas
     * @return array<string, float>
     */
    public function totalesPorMetodo(array $filas): array
    {
        $totales = [];
        foreach ($filas as $fila) {
            $metodo = strtoupper(trim((string)($fila['metodo'] ?? '')));
            if ($metodo !== '') {
                $totales[$metodo] = round((float)($fila['total'] ?? 0), 2);
            }
        }

        return $totales;
    }
}
