<?php
namespace SIG\Controllers;

use DomainException;
use InvalidArgumentException;
use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\Session;
use SIG\Core\View;
use SIG\Middleware\RoleMiddleware;
use SIG\Models\TurnoCajaConfig;

/**
 * Módulo Configuración de turnos (solo administrador).
 *
 * Lista los cajeros activos y permite configurar los turnos con su base diaria,
 * horario y días de la semana.
 */
class ConfigTurnosController
{
    private TurnoCajaConfig $model;
    private Session $session;

    public function __construct()
    {
        $this->model = new TurnoCajaConfig();
        $this->session = Session::getInstance();
    }

    public function index(Request $request): string
    {
        if (!RoleMiddleware::hasPermission('turnos.configurar')) {
            Response::error('No tienes permiso para configurar turnos.', 403);
            return '';
        }

        $view = new View();
        return $view->render('turnos/configuracion', [
            'title'      => 'Configuración de turnos',
            'username'   => $this->session->get('username'),
            'userTipo'   => $this->session->getUserType(),
            'userImagen' => $this->session->get('user_imagen'),
            'diasSemana' => TurnoCajaConfig::DIAS_SEMANA,
        ]);
    }

    /**
     * GET /turnos/configuracion/datos
     * Cajeros activos + turnos configurados.
     */
    public function datos(Request $request): void
    {
        if (!RoleMiddleware::hasPermission('turnos.configurar')) {
            Response::error('No tienes permiso para configurar turnos.', 403);
            return;
        }

        Response::success([
            'cajeros'   => $this->cajerosActivos(),
            'turnos'    => $this->model->listar(),
            'dias'      => TurnoCajaConfig::DIAS_SEMANA,
            'codigo_sugerido' => $this->model->generarCodigoUnico(),
        ]);
    }

    /**
     * POST /turnos/configuracion/guardar
     */
    public function guardar(Request $request): void
    {
        if (!RoleMiddleware::hasPermission('turnos.configurar')) {
            Response::error('No tienes permiso para configurar turnos.', 403);
            return;
        }

        $data = $request->json() ?? $request->all();
        $id = filter_var($data['id_turno_config'] ?? 0, FILTER_VALIDATE_INT);
        $id = ($id !== false && $id > 0) ? $id : 0;

        try {
            $turno = $this->model->guardar($data, $id);
            Response::success($turno, $id > 0 ? 'Turno actualizado correctamente.' : 'Turno creado correctamente.');
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        }
    }

        /**
     * POST /turnos/configuracion/clonar
     * Crea un turno independiente por cada da seleccionado a partir de una configuracin base.
     */
    public function clonar(Request $request): void
    {
        if (!RoleMiddleware::hasPermission('turnos.configurar')) {
            Response::error('No tienes permiso para configurar turnos.', 403);
            return;
        }

        $data = $request->json() ?? $request->all();

        try {
            $creados = $this->model->clonarPorDias($data);
            Response::success(
                [
                    'turnos'   => $creados,
                    'cantidad' => count($creados),
                ],
                count($creados) === 1
                    ? 'Se creo 1 turno independiente.'
                    : 'Se crearon ' . count($creados) . ' turnos independientes.'
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        }
    }

    /**
     * POST /turnos/configuracion/eliminar
     */
    public function eliminar(Request $request): void
    {
        if (!RoleMiddleware::hasPermission('turnos.configurar')) {
            Response::error('No tienes permiso para configurar turnos.', 403);
            return;
        }

        $data = $request->json() ?? $request->all();
        $id = filter_var($data['id_turno_config'] ?? 0, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            Response::error('El turno configurado no es válido.', 422);
            return;
        }

        try {
            $this->model->eliminar($id);
            Response::success(null, 'Turno eliminado correctamente.');
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 404);
        }
    }

    /**
     * POST /turnos/configuracion/abrir
     * El administrador abre el turno configurado para su cajero asignado.
     */
    public function abrir(Request $request): void
    {
        if (!RoleMiddleware::hasPermission('turnos.configurar')) {
            Response::error('No tienes permiso para abrir turnos.', 403);
            return;
        }

        $data = $request->json() ?? $request->all();
        $codigo = strtoupper(trim((string)($data['codigo'] ?? '')));
        $id = filter_var($data['id_turno_config'] ?? 0, FILTER_VALIDATE_INT);
        $id = ($id !== false && $id > 0) ? $id : 0;

        $config = null;
        if ($codigo !== '') {
            $config = $this->model->obtenerPorCodigo($codigo);
        } elseif ($id > 0) {
            $config = $this->model->obtener($id);
        }

        if ($config === null) {
            Response::error('El turno configurado no existe.', 404);
            return;
        }
        if ((int)$config['activo'] !== 1) {
            Response::error('El turno está inactivo. Actívalo antes de abrirlo.', 409);
            return;
        }
        if ($this->model->fueCerrado((int)$config['id_turno_config'])) {
            Response::error('Este turno ya fue cerrado definitivamente. Crea un turno nuevo para el cajero.', 409);
            return;
        }
        $idCajero = (int)($config['id_usuario'] ?? 0);
        if ($idCajero <= 0) {
            Response::error('El turno no tiene un cajero asignado.', 422);
            return;
        }
        $turnoCaja = new \SIG\Models\TurnoCaja();
        $pendiente = $turnoCaja->turnoPendienteCierre($idCajero);
        if ($pendiente !== null) {
            $fecha = date('d/m/Y', strtotime((string)($pendiente['fecha'] ?? '')));
            $estado = ($pendiente['estado'] ?? '') === 'PAUSADO' ? 'en pausa' : 'abierto';
            Response::error(
                'El cajero tiene el turno #' . (int)$pendiente['id_turno'] . ' ' . $estado . ' desde el ' . $fecha . '. Debe cerrarlo antes de abrir otro turno.',
                409
            );
            return;
        }
        if (!empty($config['fecha_programada']) && (string)$config['fecha_programada'] !== date('Y-m-d')) {
            $fechaConfig = date('d/m/Y', strtotime((string)$config['fecha_programada']));
            Response::error('El turno esta programado para el ' . $fechaConfig . '.', 409);
            return;
        }
        if (empty($config['fecha_programada']) && !in_array((int)date('N'), $config['dias'], true)) {
            Response::error('El turno no está programado para el día de hoy.', 409);
            return;
        }

        try {
            $idTurno = $turnoCaja->abrir($idCajero, (float)$config['base_diaria'], (int)$config['id_turno_config']);
            Response::success(
                ['id_turno' => $idTurno, 'id_usuario' => $idCajero, 'turno' => $turnoCaja->obtenerAbierto($idCajero)],
                'Turno abierto correctamente para ' . ($config['cajero_nombre'] ?? 'el cajero') . '.'
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        }
    }

    /**
     * POST /turnos/configuracion/pausar
     * El administrador pausa el turno activo de un cajero.
     */
    public function pausar(Request $request): void
    {
        if (!RoleMiddleware::hasPermission('turnos.configurar')) {
            Response::error('No tienes permiso para pausar turnos.', 403);
            return;
        }

        $data = $request->json() ?? $request->all();
        $idCajero = $this->resolverCajero($data);
        if ($idCajero <= 0) {
            Response::error('Selecciona el cajero cuyo turno deseas pausar.', 422);
            return;
        }
        $motivo = isset($data['motivo']) ? (string)$data['motivo'] : null;

        try {
            $turnoCaja = new \SIG\Models\TurnoCaja();
            $idTurno = $turnoCaja->pausar($idCajero, $motivo);
            Response::success(
                ['id_turno' => $idTurno, 'id_usuario' => $idCajero, 'turno' => $turnoCaja->obtenerAbierto($idCajero)],
                'Turno pausado. El cajero no podrá facturar hasta que se reanude.'
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        }
    }

    /**
     * POST /turnos/configuracion/reanudar
     * El administrador reanuda el turno pausado de un cajero.
     */
    public function reanudar(Request $request): void
    {
        if (!RoleMiddleware::hasPermission('turnos.configurar')) {
            Response::error('No tienes permiso para reanudar turnos.', 403);
            return;
        }

        $data = $request->json() ?? $request->all();
        $idCajero = $this->resolverCajero($data);
        if ($idCajero <= 0) {
            Response::error('Selecciona el cajero cuyo turno deseas reanudar.', 422);
            return;
        }

        try {
            $turnoCaja = new \SIG\Models\TurnoCaja();
            $idTurno = $turnoCaja->reanudar($idCajero);
            Response::success(
                ['id_turno' => $idTurno, 'id_usuario' => $idCajero, 'turno' => $turnoCaja->obtenerAbierto($idCajero)],
                'Turno reanudado correctamente.'
            );
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        }
    }

    /**
     * Resuelve el cajero a partir de id_usuario, id_turno_config o id_turno.
     *
     * @param array<string, mixed> $data
     */
    private function resolverCajero(array $data): int
    {
        $idCajero = filter_var($data['id_usuario'] ?? 0, FILTER_VALIDATE_INT);
        if ($idCajero !== false && $idCajero > 0) {
            return (int)$idCajero;
        }
        $idConfig = filter_var($data['id_turno_config'] ?? 0, FILTER_VALIDATE_INT);
        if ($idConfig !== false && $idConfig > 0) {
            $config = $this->model->obtener((int)$idConfig);
            return $config ? (int)($config['id_usuario'] ?? 0) : 0;
        }
        $idTurno = filter_var($data['id_turno'] ?? 0, FILTER_VALIDATE_INT);
        if ($idTurno !== false && $idTurno > 0) {
            $turno = (new \SIG\Models\TurnoCaja())->obtener((int)$idTurno);
            return $turno ? (int)$turno['id_usuario'] : 0;
        }
        return 0;
    }

    /**
     * Cajeros activos del negocio (tipo 1, estado activo y vigentes).
     *
     * @return list<array<string, mixed>>
     */
    private function cajerosActivos(): array
    {
        $hoy = date('Y-m-d');
        $filas = \SIG\Core\Database::getInstance()->select(
            "SELECT u.id_usuario, u.nombre_usuario, u.nombre_completo, u.email, u.ultimo_login,
                    t.id_turno, t.id_turno_config, t.estado AS estado_turno, t.fecha AS fecha_turno, t.base_inicial,
                    t.base_diaria, t.abierto_en, t.pausado_en,
                    c.nombre AS turno_nombre, c.codigo AS turno_codigo, c.hora_inicio, c.hora_fin,
                    tc.id_turno_config AS config_id, tc.codigo AS config_codigo, tc.nombre AS config_nombre,
                    tc.hora_inicio AS config_hora_inicio, tc.hora_fin AS config_hora_fin,
                    tc.base_diaria AS config_base_diaria, tc.dias_semana AS config_dias, tc.activo AS config_activo
             FROM vb_usuarios u
             LEFT JOIN vb_turnos_caja t
                    ON t.id_turno = (
                        SELECT t2.id_turno FROM vb_turnos_caja t2
                        WHERE t2.id_usuario = u.id_usuario AND t2.estado IN ('ABIERTO', 'PAUSADO')
                        ORDER BY t2.id_turno DESC LIMIT 1
                    )
             LEFT JOIN vb_turnos_config c ON c.id_turno_config = t.id_turno_config
             LEFT JOIN vb_turnos_config tc
                    ON tc.id_turno_config = (
                        SELECT tc2.id_turno_config FROM vb_turnos_config tc2
                        WHERE tc2.id_usuario = u.id_usuario
                          AND NOT EXISTS (
                              SELECT 1 FROM vb_turnos_caja t3
                              WHERE t3.id_turno_config = tc2.id_turno_config AND t3.estado = 'CERRADO'
                          )
                        ORDER BY tc2.id_turno_config DESC LIMIT 1
                    )
             WHERE u.tipo IN (0, 1) AND u.estado = 0
               AND (u.fecha_inicial IS NULL OR u.fecha_inicial <= :hoy1)
               AND (u.fecha_final IS NULL OR u.fecha_final >= :hoy2)
             ORDER BY COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario) ASC",
            ['hoy1' => $hoy, 'hoy2' => $hoy]
        );

        return array_map(static function (array $f): array {
            $f['id_usuario'] = (int)$f['id_usuario'];
            $f['id_turno'] = $f['id_turno'] !== null ? (int)$f['id_turno'] : null;
            $f['id_turno_config'] = $f['id_turno_config'] !== null ? (int)$f['id_turno_config'] : null;
            $f['nombre_completo'] = (string)($f['nombre_completo'] ?? $f['nombre_usuario']);
            $f['estado_turno'] = $f['estado_turno'] ?? 'SIN_TURNO';
            $f['fecha_turno'] = $f['fecha_turno'] ?? null;
            $f['turno_anterior'] = $f['fecha_turno'] !== null && (string)$f['fecha_turno'] !== date('Y-m-d');
            $f['base_inicial'] = $f['base_inicial'] !== null ? (float)$f['base_inicial'] : null;
            $f['base_diaria'] = $f['base_diaria'] !== null ? (float)$f['base_diaria'] : null;
            $f['hora_inicio'] = $f['hora_inicio'] ? substr((string)$f['hora_inicio'], 0, 5) : null;
            $f['hora_fin'] = $f['hora_fin'] ? substr((string)$f['hora_fin'], 0, 5) : null;
            $f['turno_codigo'] = $f['turno_codigo'] ?? null;
            $f['config_id'] = $f['config_id'] !== null ? (int)$f['config_id'] : null;
            $f['config_codigo'] = $f['config_codigo'] ?? null;
            $f['config_nombre'] = $f['config_nombre'] ?? null;
            $f['config_base_diaria'] = $f['config_base_diaria'] !== null ? (float)$f['config_base_diaria'] : null;
            $f['config_hora_inicio'] = $f['config_hora_inicio'] ? substr((string)$f['config_hora_inicio'], 0, 5) : null;
            $f['config_hora_fin'] = $f['config_hora_fin'] ? substr((string)$f['config_hora_fin'], 0, 5) : null;
            $f['config_dias'] = $f['config_dias'] ?? null;
            $f['config_activo'] = $f['config_activo'] !== null ? (int)$f['config_activo'] : null;
            return $f;
        }, $filas);
    }
}
