<?php
namespace SIG\Controllers;

use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\View;
use SIG\Core\Session;
use SIG\Core\Database;
use SIG\Helpers\TextValidator;
use SIG\Models\Cliente;
use SIG\Models\Factura;
use SIG\Models\Producto;
use SIG\Models\TurnoCaja;
use SIG\Models\Vendedor;
use SIG\Middleware\RoleMiddleware;

class FacturaController
{
    private Factura $model;
    private Session $session;

    public function __construct()
    {
        $this->model   = new Factura();
        $this->session = Session::getInstance();
    }

    public function index(Request $r): string
    {
        if (!$r->get('tab') && !str_starts_with($r->getUri(), '/facturacion/historial') && !RoleMiddleware::hasPermission('facturacion.crear')) {
            Response::error('No tienes permiso para acceder a facturaciÃ³n.', 403);
            return '';
        }
        $view = new View();

        // Si la URL es /facturacion/historial, mostrar historial
        if ($r->getUri() === '/facturacion/historial' || $r->get('tab') === 'historial') {
            return $view->render('facturacion/historial', [
                'title' => 'Historial de Facturas',
            ]);
        }

        $db = Database::getInstance();
        $userId = $this->session->getUserId();
        $vendedores = RoleMiddleware::isCajero() ? [] : (new Vendedor())->listar(true, '');
        $turnoCaja = new TurnoCaja();
        // Cajeros y administradores pueden facturar con turno de caja; el administrador
        // además puede facturar sin turno abierto.
        $usaTurno = RoleMiddleware::isCajero() || RoleMiddleware::isAdmin();
        if ($usaTurno && $userId !== null) {
            // Si ya llegó la hora del turno configurado, se abre solo al entrar al punto de venta.
            $turnoCaja->aperturaAutomatica($userId);
        }
        $turnoAbierto = ($usaTurno && $userId !== null) ? $turnoCaja->obtenerAbierto($userId) : null;
        $turnoEstado = ($usaTurno && $userId !== null)
            ? $turnoCaja->estadoCajero($userId)
            : ['estado' => 'ACTIVO', 'turno' => null, 'mensaje' => ''];
        $turnosHoy = (new \SIG\Models\TurnoCajaConfig())->vigentesHoy();

        // Otherwise show the POS
        $prodModel = new Producto();
        // Verificar si la empresa tiene habilitada la facturaciÃ³n electrÃ³nica en POS
        $empresa = $db->fetchOne("SELECT mostrar_fe FROM vb_empresa WHERE id_empresa = 1");
        $mostrarFE = ($empresa['mostrar_fe'] ?? 1) && RoleMiddleware::hasPermission('facturacion.electronica');

        // Datos del usuario logueado (cobrador) para la opciÃ³n "yo mismo"
        $usuario = $db->fetchOne(
            "SELECT nombre_usuario, COALESCE(NULLIF(nombre_completo, ''), nombre_usuario) AS nombre_completo
             FROM vb_usuarios WHERE id_usuario = :id",
            ['id' => $userId]
        );

        return $view->render('facturacion/index', [
            'title'       => 'FacturaciÃ³n',
            'clientePredeterminado' => (new Cliente())->obtenerPredeterminado(),
            'clientes'    => (new Cliente())->listar(1, 500)['data'] ?? [],
            'vendedores'  => $vendedores,
            'productos'   => $prodModel->buscar(''),
            'catalogos'   => $prodModel->obtenerCatalogos(),
            'isAdmin'     => RoleMiddleware::isAdmin(),
            'puedeDescuento' => RoleMiddleware::hasPermission('facturacion.descuento'),
            'puedeFE'     => $mostrarFE,
            'turnoAbierto' => $turnoAbierto,
            'turnoEstado' => $turnoEstado,
            'turnosHoy'   => $turnosHoy,
            'userId'      => $userId,
            'usuarioNombre' => $usuario['nombre_completo'] ?? $this->session->get('username'),
            'username'    => $this->session->get('username'),
            'userTipo'    => $this->session->getUserType(),
            'userImagen'  => $this->session->get('user_imagen'),
        ]);
    }

    /**
     * API: Registrar base diaria
     */
    public function guardarBaseDiaria(Request $r): void
    {
        $data = $r->json() ?: $r->all();
        $base = (float)($data['base'] ?? 0);

        if ($base < 0) {
            Response::error('La base no puede ser negativa');
        }

        $db = Database::getInstance();
        $userId = $this->session->getUserId();

        // Verificar si ya existe base para hoy
        $existe = $db->fetchOne(
            "SELECT id_base FROM vb_base_diaria WHERE id_usuario = :uid AND fecha = CURDATE()",
            ['uid' => $userId]
        );

        try {
            if ($existe) {
                $db->executeAffected(
                    "UPDATE vb_base_diaria SET base = :base WHERE id_base = :id",
                    ['base' => $base, 'id' => $existe['id_base']]
                );
                Response::success(['id_base' => $existe['id_base'], 'base' => $base], 'Base diaria actualizada');
            } else {
                $id = $db->insert(
                    "INSERT INTO vb_base_diaria (base, id_usuario, fecha) VALUES (:base, :uid, CURDATE())",
                    ['base' => $base, 'uid' => $userId]
                );
                Response::success(['id_base' => $id, 'base' => $base], 'Base diaria registrada');
            }
        } catch (\Exception $e) {
            Response::error('Error al guardar base diaria: ' . $e->getMessage(), 500);
        }
    }

    /**
     * API: Obtener base diaria del usuario
     */
    public function obtenerBaseDiaria(Request $r): void
    {
        $db = Database::getInstance();
        $userId = $this->session->getUserId();

        $base = $db->fetchOne(
            "SELECT id_base, base, fecha FROM vb_base_diaria WHERE id_usuario = :uid AND fecha = CURDATE()",
            ['uid' => $userId]
        );

        Response::success($base ?: null);
    }

    public function store(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('facturacion.crear')) {
            Response::error('No tienes permiso para facturar.', 403);
            return;
        }
        $data = $r->json() ?: $r->all();

        if (empty($data['detalles']) || !is_array($data['detalles'])) {
            Response::error('Debe agregar al menos un producto', 422);
        }

        try {
            if (isset($data['pagos']) && is_array($data['pagos'])) {
                foreach ($data['pagos'] as &$pago) {
                    if (isset($pago['referencia'])) {
                        $pago['referencia'] = TextValidator::normalizeOptional((string)$pago['referencia'], 100);
                    }
                }
                unset($pago);
            }
        } catch (\InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        }

        $idCliente = (int)($data['id_cliente'] ?? 0);
        if ($idCliente > 0) {
            $cliente = (new Cliente())->obtenerPorId($idCliente);
            if ($cliente === null || (int)($cliente['activo'] ?? 0) !== 1) {
                Response::error('El cliente seleccionado no estÃ¡ activo.', 422);
                return;
            }
        }
        if ($idCliente <= 0) {
            $idCliente = (int)((new Cliente())->obtenerPredeterminado()['id_cliente'] ?? 0);
        }
        if ($idCliente <= 0) {
            Response::error('No hay clientes activos registrados. Crea un cliente antes de facturar.', 422);
        }

        try {
            $descuentoCodigo = strtoupper(trim((string)($data['descuento_codigo'] ?? '')));
            $productosDescuento = [];
            $descuentosCodigos = [];
            // Varios códigos de descuento en la misma venta (uno por producto o grupo).
            if (is_array($data['descuentos_codigos'] ?? null)) {
                foreach ($data['descuentos_codigos'] as $dc) {
                    if (!is_array($dc)) {
                        continue;
                    }
                    $codigo = strtoupper(trim((string)($dc['codigo'] ?? '')));
                    if ($codigo === '') {
                        continue;
                    }
                    $prods = is_array($dc['productos'] ?? null) ? $dc['productos'] : [];
                    $descuentosCodigos[] = ['codigo' => $codigo, 'productos' => $prods];
                }
            } elseif ($descuentoCodigo !== '') {
                $descuentosCodigos[] = ['codigo' => $descuentoCodigo, 'productos' => []];
            }

            if ($descuentosCodigos) {
                // Base del descuento: subtotal neto de cada lÃ­nea del carrito.
                // El POS envÃ­a cantidad y precio (no el subtotal), asÃ­ que se
                // calcula aquÃ­ igual que en Factura::crear().
                $db = Database::getInstance();
                $subtotalesLinea = [];
                foreach ($data['detalles'] as $idx => $det) {
                    if (!is_array($det)) {
                        continue;
                    }
                    $idProd = (int)($det['id_producto'] ?? 0);
                    $producto = $db->fetchOne(
                        "SELECT valor_unidad, unidad_cerrada, unidades_intermedias, unidades_por_intermedio,
                                valor_intermedio, tipo_venta, fraccion
                         FROM vb_productos WHERE id_producto = :id",
                        ['id' => $idProd]
                    );
                    if (!$producto) {
                        continue;
                    }
                    $tipoVenta = $producto['tipo_venta'] ?? 'UNIDAD';
                    if ($tipoVenta === 'FRACCION_DECIMAL') {
                        $sub = (float)($det['cantidad_decimal'] ?? 0) * (float)($det['precio_unitario'] ?? 0);
                    } else {
                        $precioInterno = (float)($producto['valor_unidad'] ?? 0) > 0
                            ? (float)$producto['valor_unidad']
                            : (float)($det['precio_unitario'] ?? 0);
                        $precioIntermedio = (float)($producto['valor_intermedio'] ?? 0);
                        $porCaja = max(1, (int)($producto['unidad_cerrada'] ?? 1));
                        $porIntermedio = max(1, (int)($producto['unidades_por_intermedio'] ?? 1));
                        $cantU = max(0, (int)($det['cantidad_unidad'] ?? 0));
                        $cantI = max(0, (int)($det['cantidad_intermedia'] ?? 0));
                        $cantF = max(0, (int)($det['cantidad_fraccion'] ?? 0));
                        $esUnidad = $porCaja <= 1 && (int)($producto['unidades_intermedias'] ?? 0) <= 0;
                        if ($esUnidad) {
                            $sub = ($cantU + $cantF) * (float)($det['precio_unitario'] ?? 0);
                        } else {
                            $sub = ($cantU * (float)($det['precio_unitario'] ?? 0))
                                + ($cantI * $precioIntermedio)
                                + ($cantF * $precioInterno);
                        }
                    }
                    $sub = round($sub, 2);
                    if ($sub > 0) {
                        $subtotalesLinea[] = ['id_producto' => $idProd, 'subtotal' => $sub];
                    }
                }

                if (count($descuentosCodigos) === 1 && empty($descuentosCodigos[0]['productos'])) {
                    $productosDescuento = $subtotalesLinea;
                } else {
                    foreach ($descuentosCodigos as &$dc) {
                        if (!empty($dc['productos'])) {
                            continue;
                        }
                        // Sin productos indicados: el código aplica a todo el carrito.
                        $dc['productos'] = $subtotalesLinea;
                    }
                    unset($dc);
                }
            }

            $result = $this->model->crear(
                [
                    'id_cliente'   => $idCliente,
                    'tipo_pago'    => $data['tipo_pago'] ?? 'EFECTIVO',
                    'venta_credito' => filter_var($data['venta_credito'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'fecha_vencimiento' => $data['fecha_vencimiento'] ?? null,
                    'descuento'    => RoleMiddleware::hasPermission('facturacion.descuento') ? (float)($data['descuento'] ?? 0) : 0,
                    'descuento_codigo' => $descuentoCodigo,
                    'productos_descuento' => $productosDescuento,
                    'descuentos_codigos' => $descuentosCodigos,
                    'pago_recibido'=> (float)($data['pago_recibido'] ?? 0),
                    'pagos'        => is_array($data['pagos'] ?? null) ? $data['pagos'] : null,
                    'tipo'         => $data['tipo'] ?? 'NORMAL',
                    'id_vendedor_registrado' => RoleMiddleware::isCajero() ? null : ((int)($data['id_vendedor_registrado'] ?? 0) ?: null),
                ],
                $data['detalles'],
                $this->session->getUserId()
            );

            // Si es factura electrÃ³nica, enviar a DIAN
            if (($data['tipo'] ?? 'NORMAL') === 'ELECTRONICA') {
                $result['fe_pendiente'] = true;
            }

            $result['comprobante_original'] = $r->getBasePath() . '/facturacion/original/' . (int)$result['id_factura'];
            Response::success($result, 'Factura creada exitosamente');

        } catch (\Exception $e) {
            Response::error('Error al crear factura: ' . $e->getMessage(), 422);
        }
    }

    /**
     * GET /facturacion/filtros
     * Opciones para los filtros del historial:
     *   - cajas: usuarios con rol de caja (tipo = 1).
     *   - turnos: los turnos configurados (se filtran por cÃ³digo en la vista).
     */
    public function filtros(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('facturacion.historial')) {
            Response::error('No tienes permiso para consultar facturas.', 403);
            return;
        }
        $db = Database::getInstance();

        // Cajas = usuarios con rol de caja (tipo = 1).
        $cajas = $db->select(
            "SELECT u.id_usuario,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario) AS nombre
             FROM vb_usuarios u
             WHERE u.tipo = 1
             ORDER BY u.nombre_usuario ASC"
        );
        $cajasOut = [];
        foreach ($cajas as $c) {
            $cajasOut[] = [
                'id_usuario' => (int)$c['id_usuario'],
                'etiqueta'   => (string)$c['nombre'],
            ];
        }

        // Turnos configurados: se identifican por su cÃ³digo.
        $turnos = $db->select(
            "SELECT tc.id_turno_config, tc.codigo, tc.nombre, tc.hora_inicio, tc.hora_fin,
                    COALESCE(NULLIF(u.nombre_completo, ''), u.nombre_usuario) AS cajero
             FROM vb_turnos_config tc
             LEFT JOIN vb_usuarios u ON u.id_usuario = tc.id_usuario
             WHERE tc.activo = 1
             ORDER BY tc.id_turno_config DESC
             LIMIT 200"
        );
        $turnosOut = [];
        foreach ($turnos as $t) {
            $turnosOut[] = [
                'id_turno_config' => (int)$t['id_turno_config'],
                'codigo' => (string)($t['codigo'] ?? ''),
                'etiqueta' => $t['nombre'] . ' Â· ' . substr((string)$t['hora_inicio'], 0, 5) . ' - ' . substr((string)$t['hora_fin'], 0, 5) . ($t['cajero'] ? ' Â· ' . $t['cajero'] : ''),
            ];
        }

        Response::success(['cajas' => $cajasOut, 'turnos' => $turnosOut]);
    }

    public function listar(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('facturacion.historial')) {
            Response::error('No tienes permiso para consultar facturas.', 403);
            return;
        }
        $estadoPago = strtoupper(trim((string)$r->get('estado_pago', '')));
        if (!in_array($estadoPago, ['', 'PENDIENTE', 'PAGADA', 'EN MORA'], true)) {
            Response::error('El estado de pago seleccionado no es vÃ¡lido', 422);
            return;
        }

        $filtros = [
            'page'      => (int)$r->get('page', 1),
            'perPage'   => (int)$r->get('perPage', 25),
            'search'    => $r->get('search', ''),
            'tipo'      => $r->get('tipo', ''),
            'tipo_pago' => $r->get('tipo_pago', ''),
            'estado'    => $r->get('estado', ''),
            'estado_pago' => $estadoPago,
            'fecha_ini' => $r->get('fecha_ini', ''),
            'fecha_fin' => $r->get('fecha_fin', ''),
            'codigo'    => $r->get('codigo', ''),
            'id_cliente'=> $r->get('id_cliente', ''),
            'id_caja'   => $r->get('id_caja', ''),
            'id_turno_codigo' => $r->get('id_turno_codigo', ''),
        ];
        // El alcance siempre proviene de la sesiÃ³n, nunca de un filtro del navegador.
        $filtros['id_vendedor'] = RoleMiddleware::scopeUserId();
        $resultado = $this->model->listar($filtros);
        if ($filtros['id_vendedor'] !== null) {
            foreach ($resultado['data'] as &$factura) {
                unset($factura['ganancia']);
            }
            unset($factura);
        }
        Response::success($resultado);
    }

    public function obtener(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('facturacion.historial')) {
            Response::error('No tienes permiso para consultar facturas.', 403);
            return;
        }
        $id = (int)$r->param('id');
        $fac = $this->model->obtenerConDetallePara($id, RoleMiddleware::scopeUserId());
        if (!$fac) {
            Response::error('Factura no encontrada', 404);
            return;
        }
        if (RoleMiddleware::isCajero()) {
            unset($fac['ganancia']);
        }
        Response::success($fac);
    }

    /** Comprobante original: solo se entrega al emitir, no desde consultas o reimpresiones. */
    public function original(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('facturacion.crear')) {
            Response::error('No tienes permiso para emitir comprobantes.', 403);
            return;
        }
        $id = (int)$r->param('id');
        $factura = $this->model->obtenerConDetallePara($id, RoleMiddleware::scopeUserId());
        if (!$factura) {
            Response::error('Factura no encontrada', 404);
            return;
        }
        $this->generarPdf($factura, false);
    }

    public function pdf(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('facturacion.historial')) {
            Response::error('No tienes permiso para consultar facturas.', 403);
            return;
        }
        $id = (int)$r->param('id');
        $factura = $this->model->obtenerConDetallePara($id, RoleMiddleware::scopeUserId());

        if (!$factura) {
            Response::error('Factura no encontrada', 404);
            return;
        }
        $this->generarPdf($factura, true);
    }

    /** @param array<string, mixed> $factura */
    private function generarPdf(array $factura, bool $copia): void
    {
        if (RoleMiddleware::isCajero()) {
            unset($factura['ganancia']);
        }

        // Datos de la empresa
        $config = require __DIR__ . '/../config/app.php';

        // Generar HTML de la factura (formato ticket 80mm)
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8">';
        $html .= '<style>';
        $html .= '@page{size:80mm 297mm;margin:0}';
        $html .= 'body{font-family:"Courier New",monospace;font-size:16px;color:#000;margin:0;padding:0;width:72mm}';
        $html .= '.center{text-align:center}';
        $html .= '.header{border-bottom:1px dashed #000;padding-bottom:6px;margin-bottom:6px}';
        $html .= '.header h1{font-size:16px;margin:0;text-transform:uppercase}';
        $html .= '.header p{margin:1px 0;font-size:15px}';
        $html .= '.divider{border-bottom:1px dashed #000;margin:4px 0}';
        $html .= 'table.items{width:100%;border-collapse:collapse}';
        $html .= 'table.items td{padding:1px 0;font-size:16px}';
        $html .= 'table.items .prod-desc{font-size:15px}';
        $html .= '.totals{width:100%;margin-top:4px;padding-right:6mm}';
        $html .= '.totals td{padding:1px 0;font-size:16px}';
        $html .= '.totals td:last-child{text-align:right}';
        $html .= '.total-row td{font-weight:bold;font-size:19px}';
        $html .= '.footer{text-align:center;font-size:13px;margin-top:8px;padding-top:4px;border-top:1px dashed #000}';
        $html .= '.cufe-block{font-size:13px;word-break:break-all;margin-top:6px;padding:4px;border-top:1px dashed #000}';
        $html .= '.watermark{position:fixed;top:58mm;left:0;width:72mm;text-align:center;font-size:26px;font-weight:bold;color:rgba(0,0,0,0.13);transform:rotate(-45deg);letter-spacing:3px;z-index:-1000}';
        $html .= '</style></head><body>';
        if ($copia) {
            $html .= '<div class="watermark">COPIA</div>';
        }

        $empresa = htmlspecialchars($factura['empresa_nombre'] ?? 'SISTEMA INTEGRAL DE GESTIÃ“N');
        $nit = htmlspecialchars($factura['empresa_nit'] ?? '');

        $html .= '<div class="header center">';
        $html .= '<h1>' . $empresa . '</h1>';
        if ($nit) $html .= '<p>NIT: ' . $nit . '</p>';
        $html .= '<p style="margin-top:2px"><strong>FACTURA No. ' . htmlspecialchars($factura['codigo'] ?? '') . '</strong></p>';
        if ($copia) {
            $html .= '<p><strong>COPIA Â· Documento de consulta</strong></p>';
        }
        $html .= '<p>' . htmlspecialchars($factura['fecha'] ?? '') . ' ' . htmlspecialchars(substr($factura['hora'] ?? '', 0, 5)) . ' | ' . htmlspecialchars($factura['tipo'] ?? '') . '</p>';
        $html .= '</div>';

        $html .= '<div>';
        $html .= '<strong>Cliente:</strong> ' . htmlspecialchars($factura['cliente_nombre'] ?? 'CLIENTE GENERAL') . '<br>';
        $html .= '<strong>Doc:</strong> ' . htmlspecialchars($factura['cliente_documento'] ?? '') . '<br>';
        if (!empty($factura['cliente_direccion'])) {
            $html .= '<strong>Dir:</strong> ' . htmlspecialchars($factura['cliente_direccion']) . '<br>';
        }
        $html .= '<strong>Vendedor:</strong> ' . htmlspecialchars($factura['vendedor_nombre'] ?? '') . '<br>';
        $html .= '<strong>Pago:</strong> ' . htmlspecialchars($factura['tipo_pago'] ?? '');
        $html .= '</div>';
        $html .= '<div class="divider"></div>';

        // Tabla de productos
        $html .= '<table class="items">';
        $detalles = $factura['detalles'] ?? [];
        foreach ($detalles as $i => $det) {
            $cantidad = '';
            $cantDec = (float)($det['cantidad_decimal'] ?? 0);
            if ($cantDec > 0) {
                $cantidad = number_format($cantDec, 2, ',', '.') . ' und';
            } else {
                $cantidad = (int)($det['cantidad_unidad'] ?? 0);
                if (($det['cantidad_fraccion'] ?? 0) > 0) {
                    $cantidad .= '+' . (int)$det['cantidad_fraccion'] . '/u';
                }
            }
            $total = number_format($det['total'] ?? 0, 2, ',', '.');
            $pUnit = number_format($det['precio_unitario'] ?? 0, 2, ',', '.');
            $html .= '<tr>';
            $html .= '<td style="width:20px">' . ($i + 1) . '</td>';
            $html .= '<td class="prod-desc">' . htmlspecialchars($det['descripcion'] ?? '') . '</td>';
            $html .= '<td style="text-align:right;width:55px">$' . $total . '</td>';
            $html .= '</tr>';
            $html .= '<tr><td></td><td style="font-size:13px;color:#555">' . $cantidad . ' x $' . $pUnit . ' | IVA ' . ($det['iva'] ?? 0) . '%</td><td></td></tr>';
        }
        $html .= '</table>';

        $html .= '<div class="divider"></div>';

        // Totales
        $html .= '<table class="totals">';
        $descuentoFactura = (float)($factura['descuento'] ?? 0);
        $subtotalNeto = (float)($factura['subtotal'] ?? 0);
        $subtotalBruto = $subtotalNeto + $descuentoFactura;
        // Base gravable: solo la parte del stock gravada con IVA. Lo exento (IVA 0%) no es base gravable.
        $baseGravable = 0.0;
        $baseExenta = 0.0;
        foreach ($detalles as $detBase) {
            if ((float)($detBase['iva'] ?? 0) > 0) {
                $baseGravable += (float)($detBase['subtotal'] ?? 0);
            } else {
                $baseExenta += (float)($detBase['subtotal'] ?? 0);
            }
        }
        $baseGravable = round($baseGravable, 2);
        $baseExenta = round($baseExenta, 2);
        $html .= '<tr><td>Subtotal:</td><td style="text-align:right">$' . number_format($subtotalBruto, 2, ',', '.') . '</td></tr>';
        if ($descuentoFactura > 0) {
            $etiquetaDesc = 'Descuento' . (!empty($factura['descuento_codigo']) ? ' (' . htmlspecialchars((string)$factura['descuento_codigo'], ENT_QUOTES, 'UTF-8') . ')' : '') . ':';
            $pctDesc = (float)($factura['descuento_porcentaje'] ?? 0);
            if (($factura['descuento_tipo'] ?? '') === 'PORCENTAJE' && $pctDesc > 0) {
                $etiquetaDesc = 'Descuento ' . rtrim(rtrim(number_format($pctDesc, 2, ',', '.'), '0'), ',') . '%'
                    . (!empty($factura['descuento_codigo']) ? ' (' . htmlspecialchars((string)$factura['descuento_codigo'], ENT_QUOTES, 'UTF-8') . ')' : '') . ':';
            }
            $html .= '<tr><td style="color:#c00">' . $etiquetaDesc . '</td><td style="text-align:right;color:#c00">-$' . number_format($descuentoFactura, 2, ',', '.') . '</td></tr>';
        }
        if ($baseGravable > 0 || $baseExenta > 0) {
            $html .= '<tr><td>Base gravable:</td><td style="text-align:right">$' . number_format($baseGravable, 2, ',', '.') . '</td></tr>';
            if ($baseExenta > 0) {
                $html .= '<tr><td>Base exenta:</td><td style="text-align:right">$' . number_format($baseExenta, 2, ',', '.') . '</td></tr>';
            }
        }
        $html .= '<tr><td>IVA:</td><td style="text-align:right">$' . number_format($factura['total_iva'] ?? 0, 2, ',', '.') . '</td></tr>';
        $html .= '<tr class="total-row"><td>TOTAL:</td><td style="text-align:right">$' . number_format($factura['total'] ?? 0, 2, ',', '.') . '</td></tr>';

        // Detalle de pagos (cuando la venta se pagÃ³ con varias formas)
        $pagosFac = $factura['pagos'] ?? [];
        if (count($pagosFac) > 1) {
            foreach ($pagosFac as $pg) {
                $metodoPago = mb_strtoupper(trim((string)($pg['metodo'] ?? '')), 'UTF-8');
                $metodoPago = mb_substr($metodoPago, 0, 5, 'UTF-8');
                $html .= '<tr><td style="font-size:13px">' . htmlspecialchars($metodoPago, ENT_QUOTES, 'UTF-8') . ':</td>' .
                         '<td style="text-align:right;font-size:13px">$' . number_format($pg['monto'] ?? 0, 2, ',', '.') . '</td></tr>';
            }
        }

        if ($factura['pago_recibido'] > 0) {
            $html .= '<tr><td>Recibido:</td><td style="text-align:right">$' . number_format($factura['pago_recibido'], 2, ',', '.') . '</td></tr>';
            $html .= '<tr><td>Cambio:</td><td style="text-align:right">$' . number_format($factura['cambio'] ?? 0, 2, ',', '.') . '</td></tr>';
        }
        $html .= '</table>';

        // CUFE / Notas
        if (!empty($factura['cufe'])) {
            $html .= '<div class="cufe-block center">';
            $html .= '<strong>CUFE</strong><br>' . htmlspecialchars($factura['cufe']);
            $html .= '</div>';
        }

        $html .= '<div class="footer">';
        $html .= $empresa . ' | NIT: ' . ($nit ?: 'N/A') . '<br>';
        $html .= 'Documento generado electrónicamente<br>' . date('d/m/Y H:i');
        $html .= '</div>';

        $html .= '</body></html>';

        // Generar PDF con mpdf (tamaÃ±o ticket 80mm)
        try {
            $mpdf = new \Mpdf\Mpdf([
                'mode'          => 'utf-8',
                'format'        => [80, 297],
                'margin_left'   => 2,
                'margin_right'  => 2,
                'margin_top'    => 2,
                'margin_bottom' => 2,
                'tempDir'       => sys_get_temp_dir() . '/mpdf',
            ]);
            $mpdf->SetTitle(($copia ? 'COPIA - ' : '') . 'Factura #' . ($factura['codigo'] ?? ''));
            if ($copia) {
                $mpdf->SetHTMLFooter('<div style="text-align:center;font-size:13px;color:#555">COPIA Â· Documento de consulta</div>');
            }
            $mpdf->WriteHTML($html);
            $pdf = $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
            if (!defined('SIG_TESTING')) {
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="' . ($copia ? 'Copia_' : 'Factura_') . ($factura['codigo'] ?? '') . '.pdf"');
                header('Content-Length: ' . strlen($pdf));
                header('Cache-Control: private, no-store');
            }
            echo $pdf;
        } catch (\Mpdf\MpdfException $e) {
            error_log('No se pudo generar el comprobante de la factura ' . $id . ': ' . $e->getMessage());
            Response::error('Error al generar el comprobante de la factura.', 500);
            return;
        }
        exit;
    }

    /**
     * POST /api/facturacion-electronica/enviar
     * Emite la factura electrÃ³nica ante la DIAN vÃ­a el servicio de FE
     */
    public function enviarElectronica(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('facturacion.electronica') || !RoleMiddleware::hasPermission('facturacion.crear')) {
            Response::error('No tiene permisos para emitir facturas electrÃ³nicas', 403);
            return;
        }

        $data = $r->json() ?: $r->all();
        $idFactura = (int)($data['id_factura'] ?? 0);
        if ($idFactura <= 0) {
            Response::error('Debe indicar la factura a enviar', 422);
        }
        $fac = $this->model->obtenerConDetallePara($idFactura, RoleMiddleware::scopeUserId());
        if (!$fac) {
            Response::error('Factura no encontrada', 404);
            return;
        }
        if ($fac['tipo'] !== 'ELECTRONICA') {
            Response::error('La factura seleccionada no es electrÃ³nica', 422);
            return;
        }
        if ($fac['estado'] !== 'ACTIVA') {
            Response::error('La factura no estÃ¡ activa', 422);
            return;
        }
        if (!empty($fac['cufe'])) {
            Response::error('La factura electrÃ³nica ya fue emitida. Consulta su copia en el historial.', 409);
            return;
        }

        try {
            $service = new \SIG\Services\FacturacionElectronicaService();

            // Verificar configuraciÃ³n mÃ­nima antes de intentar conectar
            $cfg = $service->getConfiguracion();
            $requeridos = [
                'nit'         => 'NIT',
                'software_id' => 'Software ID',
                'llave_api'   => 'Llave API',
                'usuario_api' => 'Usuario API',
            ];
            $faltantes = [];
            foreach ($requeridos as $clave => $etiqueta) {
                if (empty($cfg[$clave])) {
                    $faltantes[] = $etiqueta;
                }
            }

            if (!empty($faltantes)) {
                Response::error(
                    'Falta configurar la facturaciÃ³n electrÃ³nica: ' . implode(', ', $faltantes) .
                    '. Complete los datos en ConfiguraciÃ³n â†’ FacturaciÃ³n ElectrÃ³nica.',
                    422
                );
            }

            $res = $service->enviarFactura($idFactura);

            if (empty($res['success'])) {
                Response::error($res['message'] ?? 'Error al emitir la factura electrÃ³nica', 422);
                return;
            }

            Response::success([
                'id_factura' => $idFactura,
                'cufe'       => $res['cufe'] ?? null,
                'qr'         => $res['qr'] ?? null,
                'comprobante_original' => $r->getBasePath() . '/facturacion/original/' . $idFactura,
            ], $res['message'] ?? 'Factura electrÃ³nica emitida exitosamente');
            return;
        } catch (\Exception $e) {
            Response::error('Error al emitir la factura electrÃ³nica: ' . $e->getMessage(), 500);
        }
    }

    public function anular(Request $r): void
    {
        if (!RoleMiddleware::hasPermission('facturacion.anular')) {
            Response::error('No tienes permiso para anular facturas.', 403);
            return;
        }
        $id = (int)(($r->json() ?: $r->all())['id_factura'] ?? 0);
        if ($id <= 0) {
            Response::error('ID invÃ¡lido');
            return;
        }

        try {
            $this->model->anular($id);
            Response::success(null, 'Factura anulada. Productos devueltos al inventario.');
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
        }
    }
}
