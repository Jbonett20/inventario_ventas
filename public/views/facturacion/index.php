<?php
$turnoEstado = $turnoEstado ?? ['estado' => $turnoAbierto ? 'ACTIVO' : 'SIN_TURNO', 'mensaje' => $turnoAbierto ? '' : 'No tienes turno activo para este día.'];
$estadoTurno = $turnoEstado['estado'];
$turnosHoy = $turnosHoy ?? [];
$puedeOperar = $estadoTurno === 'ACTIVO';
$esAdmin = $esAdmin ?? \SIG\Middleware\RoleMiddleware::isAdmin();
$puedeCerrarTurno = $turnoAbierto && in_array($estadoTurno, ['ACTIVO', 'FUERA_DE_HORARIO', 'TURNO_VENCIDO'], true);
$turnoVencido = $estadoTurno === 'FUERA_DE_HORARIO' || $estadoTurno === 'TURNO_VENCIDO';
$mensajeBloqueo = $estadoTurno === 'PAUSADO'
    ? 'Tu turno está en pausa. Reanúdalo para poder facturar.'
    : ($turnoVencido
        ? 'El horario de tu turno ya terminó. No puedes facturar, pero sí puedes cerrar el turno.'
        : 'No tienes turno activo para este día. No puedes realizar ninguna operación en facturación hasta que el administrador te asigne un turno activo.');
?>
<style>
.turno-bloqueo { position: relative; }
.turno-bloqueo .turno-capa { position: absolute; inset: 0; z-index: 20; background: rgba(255,255,255,.78); backdrop-filter: blur(2px); border-radius: 12px; display: flex; align-items: center; justify-content: center; padding: 24px; }
.turno-bloqueo .turno-capa-card { max-width: 430px; width: 100%; background: #fff; border: 1px solid #f1c40f; border-radius: 14px; box-shadow: 0 12px 34px rgba(0,0,0,.14); padding: 24px; text-align: center; }
.turno-bloqueo .turno-capa-card .icono { width: 62px; height: 62px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; font-size: 26px; }
.turno-bloqueo .turno-capa-card .icono.pausa { background: #fff3cd; color: #b8860b; }
.turno-bloqueo .turno-capa-card .icono.sin-turno { background: #fde2e1; color: #c0392b; }
</style>

<div class="row">
    <div class="col-12">
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h4 class="fw-bold mb-1"><i class="fas fa-cash-register text-primary me-2"></i>Facturación</h4>
                <p class="text-muted mb-0">Punto de venta - Crear factura</p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if ($turnoAbierto && $estadoTurno === 'ACTIVO'): ?>
                <span class="badge bg-success bg-opacity-10 text-success p-2 px-3 rounded-pill">
                    <i class="fas fa-cash-register me-1"></i>
                    Turno #<?= (int)$turnoAbierto['id_turno'] ?> · Base: $<?= number_format((float)$turnoAbierto['base_inicial'], 0, ',', '.') ?>
                </span>
                <button class="btn btn-outline-danger btn-sm" type="button" onclick="mostrarModalCerrarTurno()">
                    <i class="fas fa-lock me-1"></i>Cerrar turno
                </button>
                <?php elseif ($turnoAbierto && $estadoTurno === 'PAUSADO'): ?>
                <span class="badge bg-warning bg-opacity-10 text-warning p-2 px-3 rounded-pill">
                    <i class="fas fa-pause-circle me-1"></i>
                    Turno #<?= (int)$turnoAbierto['id_turno'] ?> EN PAUSA
                </span>
                <?php elseif ($turnoAbierto && $turnoVencido): ?>
                <span class="badge bg-danger bg-opacity-10 text-danger p-2 px-3 rounded-pill">
                    <i class="fas fa-clock me-1"></i>
                    Turno #<?= (int)$turnoAbierto['id_turno'] ?> · HORARIO TERMINADO
                </span>
                <button class="btn btn-outline-danger btn-sm" type="button" onclick="mostrarModalCerrarTurno()">
                    <i class="fas fa-lock me-1"></i>Cerrar turno
                </button>
                <?php elseif ($esAdmin && !$turnoAbierto): ?>
                <span class="badge bg-secondary bg-opacity-10 text-secondary p-2 px-3 rounded-pill" title="Puedes facturar sin turno de caja. Si abres uno, se aplican sus reglas.">
                    <i class="fas fa-user-shield me-1"></i>
                    Administrador · facturando sin turno
                </span>
                <?php endif; ?>
                <span class="badge bg-primary bg-opacity-10 text-primary p-2 px-3 rounded-pill me-2">
                    <i class="fas fa-calendar me-1"></i><?= date('d/m/Y') ?>
                </span>
                <span class="badge bg-success bg-opacity-10 text-success p-2 px-3 rounded-pill" id="reloj"></span>
            </div>
        </div>
    </div>
</div>

<div class="alert alert-warning py-2 d-flex justify-content-between align-items-center gap-2">
    <span><i class="fas fa-cash-register me-1"></i>Efectivo esperado en tu turno: <strong id="efectivoTurnoPos">$0</strong></span>
    <a href="<?= $basePath ?>/balance-diario" class="btn btn-sm btn-outline-dark">Mi balance diario</a>
</div>

<?php if (!$puedeOperar): ?>
<div class="turno-bloqueo" id="turnoBloqueo" data-estado="<?= htmlspecialchars($estadoTurno, ENT_QUOTES, 'UTF-8') ?>">
    <div class="turno-capa">
        <div class="turno-capa-card">
            <?php if ($estadoTurno === 'PAUSADO'): ?>
                <div class="icono pausa"><i class="fas fa-pause-circle"></i></div>
                <h5 class="fw-bold mb-2">Tu turno está en pausa</h5>
                <p class="text-muted mb-3">No puedes facturar mientras el turno esté pausado. Solicita al administrador que reanude tu turno.</p>
                <div class="alert alert-light border py-2 mb-0 small">
                    <i class="fas fa-info-circle me-1 text-primary"></i>
                    El administrador reanuda tu turno desde <strong>Configuración de Turnos</strong>.
                </div>
            <?php elseif ($turnoVencido): ?>
                <div class="icono pausa"><i class="fas fa-clock"></i></div>
                <h5 class="fw-bold mb-2">El horario de tu turno ya terminó</h5>
                <p class="text-muted mb-3">No puedes facturar fuera del horario del turno, pero sí puedes cerrarlo para cuadrar la caja.</p>
                <?php if ($puedeCerrarTurno): ?>
                <button class="btn btn-danger" type="button" onclick="mostrarModalCerrarTurno()">
                    <i class="fas fa-lock me-1"></i>Cerrar turno #<?= (int)$turnoAbierto['id_turno'] ?>
                </button>
                <?php endif; ?>
                <div class="alert alert-light border py-2 mt-3 mb-0 small">
                    <i class="fas fa-info-circle me-1 text-primary"></i>
                    Al cerrar el turno podrás volver a facturar cuando tengas un turno activo.
                </div>
            <?php else: ?>
                <div class="icono sin-turno"><i class="fas fa-ban"></i></div>
                <h5 class="fw-bold mb-2">No tienes turno activo para este día</h5>
                <p class="text-muted mb-3">No puedes facturar ni realizar operaciones de caja hasta que el administrador abra tu turno con su base diaria.</p>
                <div class="alert alert-light border py-2 mb-0 small">
                    <i class="fas fa-info-circle me-1 text-primary"></i>
                    <?php if (\SIG\Middleware\RoleMiddleware::isAdmin()): ?>
                        Crea y abre tu propio turno desde <a href="<?= $basePath ?>/turnos/configuracion" class="fw-semibold">Configuración de Turnos</a> para poder facturar.
                    <?php else: ?>
                        Solicita al administrador que abra tu turno desde <strong>Configuración de Turnos</strong>.
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="row g-3">
    <!-- COLUMNA IZQUIERDA: Productos y búsqueda -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <div class="input-group input-group-lg">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-muted"></i></span>
                    <input type="text" class="form-control border-start-0" id="buscarProducto" 
                           placeholder="Buscar producto por código, nombre o código de barras..." autocomplete="off" autofocus>
                    <button class="btn btn-primary" type="button" onclick="focusBuscar()">
                        <i class="fas fa-barcode"></i> F1
                    </button>
                </div>
                <div id="resultadosBusqueda" class="list-group mt-2" style="max-height:300px;overflow-y:auto;display:none;"></div>
            </div>
        </div>

        <!-- Tabla de productos (paginada) -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                <h5 class="fw-bold mb-0"><i class="fas fa-boxes text-primary me-2"></i>Productos</h5>
                <div class="d-flex align-items-center gap-2">
                    <small class="text-muted" id="infoProdPag"></small>
                    <div class="input-group input-group-sm" style="width:200px">
                        <span class="input-group-text bg-white"><i class="fas fa-filter fa-xs text-muted"></i></span>
                        <input type="text" class="form-control" id="filtroProdPos" placeholder="Filtrar productos..." autocomplete="off">
                    </div>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive" style="max-height:350px;overflow-y:auto">
                    <table class="table table-hover align-middle mb-0 table-sm">
                        <thead class="table-light" style="position:sticky;top:0;z-index:1">
                            <tr>
                                <th style="width:60px">Código</th>
                                <th>Producto</th>
                                <th style="width:90px">Precio</th>
                                <th style="width:70px">Stock</th>
                                <th style="width:50px"></th>
                            </tr>
                        </thead>
                        <tbody id="tbodyProductosPos">
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">
                                    <i class="fas fa-spinner fa-spin fa-2x d-block mb-2"></i>Cargando productos...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-between align-items-center px-3 py-2 border-top bg-light">
                    <small class="text-muted" id="infoProdPagBottom"></small>
                    <ul class="pagination pagination-sm mb-0" id="pagProductos"></ul>
                </div>
            </div>
        </div>

        <!-- Tabla del carrito -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                <h5 class="fw-bold mb-0"><i class="fas fa-shopping-cart text-primary me-2"></i>Carrito</h5>
                <span class="badge bg-primary rounded-pill" id="itemsCount">0</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tablaCarrito" style="table-layout:fixed;width:100%;min-width:760px">
                        <thead class="table-light">
                            <tr>
                                <th style="width:40px">#</th>
                                <th>Producto</th>
                                <th style="width:70px" id="thColCajas">Cajas</th>
                                <th style="width:70px" id="thColIntermedia" class="d-none">Nivel</th>
                                <th style="width:80px" id="thColUnidades">Und</th>
                                <th style="width:110px">P.Unit</th>
                                <th style="width:60px">IVA</th>
                                <th style="width:90px">Total</th>
                                <th class="col-opciones text-start">Opciones</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyCarrito">
                            <tr id="filaVacia">
                                <td colspan="9" class="text-center text-muted py-5">
                                    <i class="fas fa-cart-plus fa-3x d-block mb-3 opacity-25"></i>
                                    Agregue productos al carrito
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- COLUMNA DERECHA: Cliente + Totales + Pago -->
    <div class="col-lg-4">
        <!-- Cliente -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h6 class="fw-bold mb-0"><i class="fas fa-user me-2"></i>Cliente</h6>
                    <button class="btn btn-sm btn-outline-primary" onclick="cambiarCliente()">
                        <i class="fas fa-exchange-alt"></i>
                    </button>
                </div>
                <div class="p-3 bg-light rounded-3" id="clienteInfo">
                    <?php
                        $clientePOS = $clientePredeterminado ?? null;
                        $esClienteGeneral = $clientePOS !== null
                            && mb_strtoupper(trim((string)$clientePOS['nombre']), 'UTF-8') === 'CLIENTE GENERAL';
                    ?>
                    <input type="hidden" id="id_cliente" value="<?= (int)($clientePOS['id_cliente'] ?? 0) ?>">
                    <input type="hidden" id="clienteEsGeneral" value="<?= $esClienteGeneral ? '1' : '0' ?>">
                    <?php if ($clientePOS === null): ?>
                    <strong id="clienteNombre" class="text-danger">Sin clientes activos</strong>
                    <br><small class="text-muted" id="clienteDoc">Registra un cliente para facturar</small>
                    <?php else: ?>
                    <strong id="clienteNombre"><?= \SIG\Core\View::esc($clientePOS['nombre']) ?></strong>
                    <br><small class="text-muted" id="clienteDoc"><?= \SIG\Core\View::esc($clientePOS['tipo_documento']) ?>: <?= \SIG\Core\View::esc($clientePOS['documento']) ?></small>
                    <?php endif; ?>
                </div>
                <div class="mt-2" id="busquedaCliente" style="display:none;">
                    <input type="search" class="form-control form-control-sm mb-1" id="buscarClienteSelect" placeholder="Buscar cliente por nombre o documento...">
                    <select class="form-select form-select-sm" id="selectCliente">
                        <option value="">Seleccione un cliente activo</option>
                        <?php foreach (($clientes ?? []) as $cliente): ?>
                        <option value="<?= (int)$cliente['id_cliente'] ?>"
                                data-nombre="<?= \SIG\Core\View::esc($cliente['nombre']) ?>"
                                data-tipo="<?= \SIG\Core\View::esc($cliente['tipo_documento'] ?? 'CC') ?>"
                                data-documento="<?= \SIG\Core\View::esc($cliente['documento'] ?? '') ?>"
                                <?= (int)$cliente['id_cliente'] === (int)($clientePOS['id_cliente'] ?? 0) ? 'selected' : '' ?>>
                            <?= \SIG\Core\View::esc($cliente['nombre']) ?> - <?= \SIG\Core\View::esc($cliente['documento'] ?? '') ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <!-- Vendedor -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h6 class="fw-bold mb-0"><i class="fas fa-user-tie me-2"></i>Vendedor <small class="text-muted fw-normal">(F9)</small></h6>
                    <button class="btn btn-sm btn-outline-secondary" onclick="toggleVendedorVenta()" title="Cambiar vendedor">
                        <i class="fas fa-exchange-alt"></i>
                    </button>
                </div>

                <div class="p-3 bg-light rounded-3" id="vendedorInfo">
                    <input type="hidden" id="id_vendedor_registrado" value="">
                    <strong id="vendedorNombre">Yo mismo (<?= \SIG\Core\View::esc($usuarioNombre ?? '') ?>)</strong>
                    <br><small class="text-muted" id="vendedorDetalle">Venta a nombre del usuario en caja</small>
                </div>

                <div class="mt-2" id="panelVendedorVenta" style="display:none;">
                    <div class="d-flex gap-2 mb-2">
                        <label class="btn btn-outline-primary btn-sm rounded-pill active flex-grow-1">
                            <input type="radio" name="tipoVendedor" value="MISMO" checked class="d-none" onchange="cambiarTipoVendedor(this)">
                            <i class="fas fa-user me-1"></i>Yo mismo
                        </label>
                        <label class="btn btn-outline-primary btn-sm rounded-pill flex-grow-1">
                            <input type="radio" name="tipoVendedor" value="REGISTRADO" class="d-none" onchange="cambiarTipoVendedor(this)">
                            <i class="fas fa-user-tie me-1"></i>Vendedor registrado
                        </label>
                    </div>
                    <div id="busquedaVendedor" style="display:none;">
                        <input type="search" class="form-control form-control-sm mb-1" id="buscarVendedorSelect" placeholder="Buscar vendedor por nombre, código o cédula...">
                        <select class="form-select form-select-sm" id="selectVendedor">
                            <option value="">Seleccione un vendedor registrado</option>
                            <?php foreach (($vendedores ?? []) as $vendedor): ?>
                            <option value="<?= (int)$vendedor['id_vendedor'] ?>"
                                    data-nombre="<?= \SIG\Core\View::esc($vendedor['nombre']) ?>"
                                    data-codigo="<?= \SIG\Core\View::esc($vendedor['codigo'] ?? '') ?>"
                                    data-cedula="<?= \SIG\Core\View::esc($vendedor['cedula'] ?? '') ?>"
                                    data-comision="<?= (float)($vendedor['comision'] ?? 0) ?>">
                                <?= \SIG\Core\View::esc($vendedor['nombre']) ?> - <?= \SIG\Core\View::esc($vendedor['codigo'] ?? '') ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Totales -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Subtotal</span>
                    <span id="lblSubtotal">$0</span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">IVA</span>
                    <span id="lblIva">$0</span>
                </div>
                <div class="d-flex justify-content-between mb-2" id="descuentoRow" style="display:none;">
                    <span class="text-danger">Descuento <small class="text-muted" id="lblDescuentoNombre"></small></span>
                    <span class="text-danger" id="lblDescuento">-$0</span>
                </div>
                <hr>
                <div class="d-flex justify-content-between">
                    <span class="fw-bold fs-5">TOTAL</span>
                    <span class="fw-bold fs-5 text-primary" id="lblTotal">$0</span>
                </div>
                <?php if (\SIG\Middleware\RoleMiddleware::hasPermission('facturacion.ver_ganancia')): ?>
                <div class="d-flex justify-content-between mt-1">
                    <span class="text-muted small">Ganancia</span>
                    <span class="text-success small fw-bold" id="lblGanancia">$0</span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Pago -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <h6 class="fw-bold mb-3 d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-credit-card me-2"></i>Forma de Pago</span>
                    <small class="text-muted fw-normal">se puede pagar con varias</small>
                </h6>

                <!-- Método con el que se agrega el pago -->
                <div class="d-flex flex-wrap gap-2 mb-2" id="metodosPago">
                    <?php
                    $metodos = ['EFECTIVO', 'NEQUI', 'DAVIPLATA', 'ADDI', 'TRANSFERENCIA', 'OTROS'];
                    foreach ($metodos as $i => $m):
                    ?>
                    <label class="btn btn-outline-primary btn-sm rounded-pill <?= $i === 0 ? 'active' : '' ?>">
                        <input type="radio" name="tipoPago" value="<?= $m ?>" <?= $i === 0 ? 'checked' : '' ?> 
                               class="d-none" onchange="$(this).closest('label').addClass('active').siblings().removeClass('active')">
                        <?= $m ?>
                    </label>
                    <?php endforeach; ?>
                </div>

                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" id="ventaCredito" onchange="cambiarModoCredito()">
                    <label class="form-check-label fw-semibold" for="ventaCredito">Financiar saldo pendiente al cliente</label>
                    <div class="form-text">Selecciona un cliente activo. Los pagos registrados sí ingresan a caja; el saldo queda en cartera.</div>
                </div>
                <div class="mb-2 ms-4" id="fechaCreditoWrap" style="display:none;">
                    <label class="form-label small fw-semibold" for="fechaVencimientoCredito">Vencimiento (opcional)</label>
                    <input type="date" class="form-control form-control-sm" id="fechaVencimientoCredito">
                </div>

                <div class="mb-2">
                    <div class="input-group">
                        <span class="input-group-text">$</span>
                        <input type="number" class="form-control" id="pagoMonto" min="0" step="100" value=""
                               placeholder="Monto" onkeydown="if(event.key==='Enter'){event.preventDefault();agregarPago();}">
                        <button class="btn btn-primary" type="button" onclick="agregarPago()" title="Agregar el pago con el método seleccionado">
                            <i class="fas fa-plus"></i>
                        </button>
                        <button class="btn btn-outline-secondary" type="button" onclick="agregarPagoRestante()" title="Cubrir lo que falta">
                            Resto
                        </button>
                    </div>
                </div>

                <!-- Pagos agregados -->
                <div id="listaPagos" class="mb-2"></div>

                <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">Total a pagar</span>
                    <span class="fw-bold" id="lblTotalPagar">$0</span>
                </div>
                <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">Pagado</span>
                    <span class="fw-bold text-success" id="lblPagado">$0</span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted" id="lblFaltaTxt">Falta</span>
                    <span class="fw-bold fs-5 text-danger" id="lblFalta">$0</span>
                </div>

                <!-- Descuentos por código configurados por el administrador (varios por venta) -->
                <div id="descuentoCodigoWrap" class="mb-2">
                    <label class="form-label small fw-semibold mb-1"><i class="fas fa-tag me-1 text-danger"></i>Código de descuento <small class="text-muted fw-normal">(opcional, se pueden aplicar varios)</small></label>
                    <div class="input-group input-group-sm">
                        <input type="text" class="form-control text-uppercase" id="descuentoCodigo" maxlength="30" placeholder="Ingresa el código" autocomplete="off" oninput="if (descuentosAplicados.length) { descuentoCodigoEditado(); }">
                        <button class="btn btn-outline-danger" type="button" id="btnAplicarDescuento" onclick="aplicarCodigoDescuento()">Aplicar</button>
                        <button class="btn btn-outline-secondary" type="button" id="btnQuitarDescuento" onclick="quitarDescuentoCodigo()" style="display:none;" title="Quitar todos los descuentos"><i class="fas fa-times"></i></button>
                    </div>
                    <div class="small mt-1" id="descuentoCodigoMsg"></div>
                    <div id="listaDescuentosAplicados" class="mt-2"></div>
                </div>

                <!-- Descuento manual (permiso independiente) -->
                <?php if ($puedeDescuento ?? false): ?>
                <div class="mb-2">
                    <a href="#" class="small text-decoration-none" onclick="toggleDescuento();return false;">
                        <i class="fas fa-tag me-1"></i>Agregar descuento manual
                    </a>
                    <div id="descuentoInput" style="display:none;" class="mt-2">
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input type="number" class="form-control" id="descuentoValor" min="0" value="0" onchange="calcularCambio()">
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="d-grid gap-2 mt-3">
                    <button class="btn btn-primary btn-lg" onclick="facturar('NORMAL')" id="btnFacturar" disabled>
                        <i class="fas fa-receipt me-2"></i>Facturar (F2)
                    </button>
                    <?php if ($puedeFE): ?>
                    <button class="btn btn-info btn-lg" onclick="facturar('ELECTRONICA')" id="btnFacturarFE" disabled>
                        <i class="fas fa-cloud-upload-alt me-2"></i>Factura Electrónica (F3)
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php if ($turnoAbierto): ?>
<div class="modal fade" id="modalCerrarTurno" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger bg-opacity-10">
                <h5 class="modal-title fw-bold"><i class="fas fa-lock me-2"></i>Cerrar turno #<?= (int)$turnoAbierto['id_turno'] ?></h5>
            </div>
            <div class="modal-body">
                <div id="resumenTurnoCaja" class="mb-3">
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-spinner fa-spin me-1"></i> Cargando resumen del turno...
                    </div>
                </div>
                <div id="errorResumenTurno" class="alert alert-danger d-none" role="alert"></div>
                <p class="mb-2">Cuenta e ingresa el efectivo que queda en caja (sin puntos ni comas, por ejemplo 107100):</p>
                <div class="input-group input-group-lg">
                    <span class="input-group-text">$</span>
                    <input type="text" class="form-control" id="inputEfectivoContado" inputmode="numeric" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" value="" placeholder="107100">
                </div>
                <div class="small mt-2" id="diferenciaTurno" aria-live="polite"></div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger w-100" id="btnConfirmarCierreTurno" type="button" onclick="cerrarTurno()" disabled>
                    <i class="fas fa-check me-1"></i>Confirmar cierre
                </button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="modalTurnoCerrado" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-success bg-opacity-10">
                <h5 class="modal-title fw-bold"><i class="fas fa-check-circle me-2 text-success"></i>Turno cerrado</h5>
            </div>
            <div class="modal-body">
                <div id="resumenCierreFinal" class="mb-3"></div>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-bold mb-0"><i class="fas fa-receipt me-1 text-primary"></i>Comprobante de cierre</h6>
                    <small class="text-muted">Así como una factura, puedes imprimirlo o descargarlo</small>
                </div>
                <div id="vistaComprobanteCierre" class="border rounded bg-light p-2" style="max-height:420px;overflow:auto;">
                    <div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Generando comprobante...</div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary" type="button" onclick="imprimirComprobanteTurno()">
                    <i class="fas fa-print me-1"></i>Imprimir comprobante
                </button>
                <a class="btn btn-outline-primary" id="linkComprobanteTurno" href="#" target="_blank" rel="noopener">
                    <i class="fas fa-file-pdf me-1"></i>Ver / descargar PDF
                </a>
                <button class="btn btn-success" type="button" onclick="window.location.reload()">
                    Volver al punto de venta
                </button>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>
<script>
var resumenTurnoActual = null;
var idTurnoComprobante = 0;

function cargarComprobanteCierre(idTurno) {
    idTurnoComprobante = idTurno;
    var $cont = $('#vistaComprobanteCierre');
    if (!$cont.length) return;
    $cont.html('<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Generando comprobante...</div>');
    $.get(BASE_URL + '/facturacion/turno/' + encodeURIComponent(idTurno) + '/comprobante')
        .done(function(html) {
            $cont.html(html);
        })
        .fail(function(xhr) {
            $cont.html('<div class="alert alert-danger mb-0">' + escHtml2((xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo cargar el comprobante.') + '</div>');
        });
}

function imprimirComprobanteTurno() {
    if (!idTurnoComprobante) {
        PNotify.error({ text: 'No hay un turno cerrado para imprimir.' });
        return;
    }
    window.open(
        BASE_URL + '/facturacion/turno/' + encodeURIComponent(idTurnoComprobante) + '/imprimir',
        '_blank',
        'noopener'
    );
}

function mostrarModalCerrarTurno() {
    if (carrito.length > 0) {
        PNotify.error({ text: 'Finaliza o limpia la venta actual antes de cerrar el turno' });
        return;
    }
    $('#modalCerrarTurno').modal('show');
}

function cargarResumenTurno() {
    resumenTurnoActual = null;
    $('#btnConfirmarCierreTurno').prop('disabled', true);
    $('#errorResumenTurno').addClass('d-none').text('');
    $('#resumenTurnoCaja').html('<div class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin me-1"></i> Cargando resumen del turno...</div>');

    $.ajax({
        url: BASE_URL + '/facturacion/turno/resumen',
        method: 'GET',
        dataType: 'json',
        success: function(r) {
            if (!r.success || !r.data) {
                $('#errorResumenTurno').removeClass('d-none').text(r.message || 'No se pudo cargar el resumen del turno.');
                return;
            }

            resumenTurnoActual = r.data;
            var html = '<div class="table-responsive"><table class="table table-sm mb-2">' +
                '<tbody>' +
                '<tr><td>Base inicial</td><td class="text-end">$' + formatoNumero(r.data.base_inicial) + '</td></tr>' +
                '<tr><td>Ventas en efectivo (netas del cambio)</td><td class="text-end">$' + formatoNumero(r.data.ventas_efectivo) + '</td></tr>' +
                '<tr><td>Cambio entregado (ya descontado)</td><td class="text-end">$' + formatoNumero(r.data.cambio_total) + '</td></tr>' +
                '<tr><td>Devoluciones en efectivo</td><td class="text-end">-$' + formatoNumero(r.data.devolucion_efectivo) + '</td></tr>' +
                '<tr><td>Egresos en efectivo</td><td class="text-end">-$' + formatoNumero(r.data.egreso_efectivo) + '</td></tr>' +
                '<tr class="table-light fw-bold"><td>Efectivo esperado</td><td class="text-end">$' + formatoNumero(r.data.efectivo_esperado) + '</td></tr>' +
                '</tbody></table></div>' +
                '<div class="small text-muted mb-2">El cambio ya está descontado de los pagos de efectivo y no se vuelve a restar.</div>';

            if (r.data.medios_no_efectivos && r.data.medios_no_efectivos.length) {
                html += '<div class="small fw-bold mb-1">Movimientos por medios no efectivos</div>' +
                    '<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr>' +
                    '<th>Método</th><th class="text-end">Ventas</th><th class="text-end">Devoluciones</th><th class="text-end">Egresos</th>' +
                    '</tr></thead><tbody>';
                $.each(r.data.medios_no_efectivos, function(i, m) {
                    html += '<tr><td>' + escHtml2(m.metodo) + '</td>' +
                        '<td class="text-end">$' + formatoNumero(m.ventas) + '</td>' +
                        '<td class="text-end">$' + formatoNumero(m.devoluciones) + '</td>' +
                        '<td class="text-end">$' + formatoNumero(m.egresos) + '</td></tr>';
                });
                html += '</tbody></table></div>';
            } else {
                html += '<div class="small text-muted">Sin movimientos por medios no efectivos.</div>';
            }

            $('#resumenTurnoCaja').html(html);
            $('#btnConfirmarCierreTurno').prop('disabled', false);
            actualizarDiferenciaTurno();
        },
        error: function(xhr) {
            var mensaje = xhr.responseJSON && xhr.responseJSON.message
                ? xhr.responseJSON.message
                : 'No se pudo cargar el resumen del turno.';
            $('#errorResumenTurno').removeClass('d-none').text(mensaje);
        }
    });
}

function leerEfectivoContado() {
    var texto = String($('#inputEfectivoContado').val() || '').replace(/[.,\s]/g, '');
    if (!/^\d+$/.test(texto)) return NaN;
    return Number(texto);
}

function actualizarDiferenciaTurno() {
    if (!resumenTurnoActual) return;
    var contado = leerEfectivoContado();
    if (!Number.isFinite(contado) || contado < 0) return;

    var diferencia = Math.round((contado - Number(resumenTurnoActual.efectivo_esperado)) * 100) / 100;
    var texto = diferencia === 0
        ? 'Sin diferencia'
        : (diferencia < 0 ? 'Faltante: -$' : 'Sobrante: +$') + formatoNumero(Math.abs(diferencia));
    $('#diferenciaTurno')
        .removeClass('text-danger text-success text-muted')
        .addClass(diferencia < 0 ? 'text-danger' : (diferencia > 0 ? 'text-success' : 'text-muted'))
        .text(texto);
}

if ($('#modalCerrarTurno').length) {
    $('#modalCerrarTurno').on('shown.bs.modal', cargarResumenTurno);
    // El efectivo contado se digita a mano: no se permite pegar ni arrastrar texto.
    $('#inputEfectivoContado').on('input', function() {
        this.value = this.value.replace(/[^\d]/g, '');
        actualizarDiferenciaTurno();
    }).on('paste drop', function(e) {
        e.preventDefault();
        PNotify.info({ text: 'Escribe el efectivo contado manualmente, no se permite pegar.' });
    });
}

function construirMediosNoEfectivos(resumen) {
    if (!resumen || !resumen.medios_no_efectivos || !resumen.medios_no_efectivos.length) {
        return '<hr class="my-2"><div class="small text-muted">Sin movimientos por medios no efectivos.</div>';
    }
    var html = '<hr class="my-2"><div class="small fw-bold mb-1">Movimientos por medios no efectivos</div>' +
        '<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr>' +
        '<th>Metodo</th><th class="text-end">Ventas</th><th class="text-end">Devoluciones</th><th class="text-end">Egresos</th>' +
        '</tr></thead><tbody>';
    $.each(resumen.medios_no_efectivos, function(i, m) {
        html += '<tr><td>' + escHtml2(m.metodo) + '</td>' +
            '<td class="text-end">$' + formatoNumero(m.ventas) + '</td>' +
            '<td class="text-end">$' + formatoNumero(m.devoluciones) + '</td>' +
            '<td class="text-end">$' + formatoNumero(m.egresos) + '</td></tr>';
    });
    html += '</tbody></table></div>';
    return html;
}
function cerrarTurno() {
    var efectivoContado = leerEfectivoContado();
    if (!Number.isFinite(efectivoContado) || efectivoContado < 0) {
        PNotify.error({ text: 'Ingresa un efectivo contado válido (solo números, sin puntos ni comas)' });
        return;
    }
    if (!resumenTurnoActual) {
        PNotify.error({ text: 'Espera a que se cargue el resumen del turno' });
        return;
    }

    $.ajax({
        url: BASE_URL+'/facturacion/turno/cerrar',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify({
            id_turno: <?= (int)($turnoAbierto['id_turno'] ?? 0) ?>,
            efectivo_contado: efectivoContado
        }),
        success: function(r) {
            if (r.success) {
                var diferencia = Number(r.data.diferencia || 0);
                var diferenciaTexto = diferencia < 0
                    ? 'Faltante: -$' + formatoNumero(Math.abs(diferencia))
                    : (diferencia > 0 ? 'Sobrante: +$' + formatoNumero(diferencia) : 'Sin diferencia');
                $('#resumenCierreFinal').html(
                    '<div class="d-flex justify-content-between"><span>Efectivo esperado</span><strong>$' + formatoNumero(r.data.efectivo_esperado) + '</strong></div>' +
                    '<div class="d-flex justify-content-between"><span>Efectivo contado</span><strong>$' + formatoNumero(r.data.efectivo_contado) + '</strong></div>' +
                    '<div class="d-flex justify-content-between"><span>Diferencia</span><strong>' + diferenciaTexto + '</strong></div>' +
                    construirMediosNoEfectivos(r.data.resumen)
                );
                $('#linkComprobanteTurno').attr(
                    'href',
                    BASE_URL + '/facturacion/turno/' + encodeURIComponent(r.data.id_turno) + '/pdf'
                );
                $('#efectivoTurnoPos').text('$' + formatoNumero(r.data.efectivo_esperado));
                $('#modalCerrarTurno').modal('hide');
                cargarComprobanteCierre(r.data.id_turno);
                $('#modalTurnoCerrado').modal({ backdrop: 'static', keyboard: false });
                // Abrir el recibo contable del turno en una pestaña nueva, como una factura.
                window.open(
                    BASE_URL + '/facturacion/turno/' + encodeURIComponent(r.data.id_turno) + '/comprobante',
                    '_blank',
                    'noopener'
                );
            } else {
                PNotify.error({ text: r.message });
            }
        },
        error: function(xhr) {
            PNotify.error({
                text: xhr.responseJSON && xhr.responseJSON.message
                    ? xhr.responseJSON.message
                    : 'No se pudo cerrar el turno'
            });
        }
    });
}

</script>

<script>
let carrito = [];
let idCounter = 0;
let totalGanancia = 0;

// ===== RELOJ =====
function actualizarReloj() {
    var d = new Date();
    $('#reloj').text(d.toLocaleTimeString('es-CO'));
}
setInterval(actualizarReloj, 1000);
actualizarReloj();

// ===== DETECCIÓN DE ESCÁNER DE CÓDIGO DE BARRAS =====
var scannerTimer;
var scannerBuffer = '';
var scannerLastTime = 0;
// Si hay menos de 50ms entre teclas, es un escáner
var SCANNER_THRESHOLD = 50;

$(document).on('keydown', function(e) {
    // Si el foco está en el input de búsqueda
    if (!$('#buscarProducto').is(':focus')) return;

    var now = Date.now();
    var timeDiff = now - scannerLastTime;
    scannerLastTime = now;

    // Enter del escáner o manual
    if (e.key === 'Enter') {
        e.preventDefault();
        var q = $('#buscarProducto').val().trim();

        if (scannerBuffer.length > 3 && timeDiff < SCANNER_THRESHOLD) {
            // Vino de un escáner - usar buffer
            q = scannerBuffer;
        }

        if (q.length > 0) {
            // Buscar y agregar directamente el primer resultado
            $.getJSON(BASE_URL+'/productos/buscar', { q: q }, function(r) {
                if (r.success && r.data && r.data.length > 0) {
                    var p = r.data[0];
                    agregarAlCarrito(p.id_producto,
                        escHtml2(p.descripcion).replace(/'/g,"\\'"),
                        escHtml2(p.codigo_producto||p.codigo),
                        p.valor_venta||0,
                        p.iva_valor||0,
                        p.fraccion||0,
                        p.valor_unidad||0,
                        parseInt(p.stock_vendible, 10) || 0,
                        p.tipo_venta||'UNIDAD',
                        escHtml2(p.unidad_medida||''),
                        p.cantidad_por_unidad||1,
                        p.valor_intermedio||0,
                        escHtml2(p.nombre_intermedio||''),
                        p.unidades_por_intermedio||1,
                        p.unidades_intermedias||0,
                        p.unidad_cerrada||1
                    );
                    // Si hay más de un resultado, mostrar los demás
                    if (r.data.length > 1) {
                        mostrarResultadosBusqueda(r.data);
                    }
                } else {
                    PNotify.error({ text: 'Producto no encontrado: ' + q });
                }
            });
        }

        scannerBuffer = '';
        return;
    }

    // Detectar escáner por velocidad de tipeo
    if (timeDiff < SCANNER_THRESHOLD && e.key.length === 1) {
        scannerBuffer += e.key;
    } else if (e.key.length === 1) {
        scannerBuffer = e.key;
    } else {
        scannerBuffer = '';
    }

    // Reset buffer si pasa mucho tiempo sin teclear
    clearTimeout(scannerTimer);
    scannerTimer = setTimeout(function() { scannerBuffer = ''; }, 200);
});

// ===== BÚSQUEDA DE PRODUCTOS (manual) =====
var timerBusqueda;
$('#buscarProducto').on('keyup', function(e) {
    if (e.key === 'Enter') return; // Ya lo manejamos arriba

    clearTimeout(timerBusqueda);
    var q = $(this).val().trim();
    if (q.length < 1) { $('#resultadosBusqueda').hide(); return; }
    timerBusqueda = setTimeout(function() {
        $.getJSON(BASE_URL+'/productos/buscar', { q: q }, function(r) {
            if (!r.success || !r.data || !r.data.length) { $('#resultadosBusqueda').hide(); return; }
            mostrarResultadosBusqueda(r.data);
        });
    }, 250);
});

function mostrarResultadosBusqueda(data) {
    var html = '';
    $.each(data, function(i, p) {
        var esDecimal = p.tipo_venta === 'FRACCION_DECIMAL';
        var stockVendible = parseInt(p.stock_vendible, 10) || 0;
        var stockVal = textoStockProducto(p, stockVendible);
        var stockClass = stockVendible <= (parseInt(p.stock_minimo, 10) || 0) ? 'text-danger' : 'text-muted';
        html += '<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" ' +
            'onclick="agregarAlCarrito(' + p.id_producto + ',\'' + escHtml2(p.descripcion).replace(/'/g,"\\'") + '\',\'' + escHtml2(p.codigo_producto||p.codigo) + '\',' + (p.valor_venta||0) + ',' + (p.iva_valor||0) + ',' + (p.fraccion||0) + ',' + (p.valor_unidad||0) + ',' + stockVendible + ',\'' + (p.tipo_venta||'UNIDAD') + '\',\'' + escHtml2(p.unidad_medida||'') + '\',' + (p.cantidad_por_unidad||1) + ',' + (p.valor_intermedio||0) + ',\'' + escHtml2(p.nombre_intermedio||'') + '\',' + (p.unidades_por_intermedio||1) + ',' + (p.unidades_intermedias||0) + ',' + (p.unidad_cerrada||1) + ');$(\'#resultadosBusqueda\').hide()" title="Agregar al carrito">' +
            '<div><strong>' + escHtml2(p.codigo_producto||p.codigo) + '</strong> - ' + escHtml2(p.descripcion) +
            (p.presentacion ? ' <small class="text-muted">' + escHtml2(p.presentacion) + '</small>' : '') +
            '</div><div class="text-end"><small class="' + stockClass + '">Stock: ' + stockVal + '</small>' +
            '<br><strong>' + etiquetaPrecio(p) + '</strong></div></button>';
    });
    $('#resultadosBusqueda').html(html).show();
}

// Precio que se muestra según la presentación configurada.
function etiquetaPrecio(p) {
    if (p.tipo_venta === 'FRACCION_DECIMAL') {
        return '$' + formatoNumero(p.valor_venta) + ' <small class="text-muted">/' + escHtml2(p.unidad_medida || 'und') + '</small>';
    }
    var porCaja = parseInt(p.unidad_cerrada, 10) || 1;
    var intermedios = parseInt(p.unidades_intermedias, 10) || 0;
    var tieneIntermedio = intermedios > 0 && parseFloat(p.valor_intermedio) > 0;
    var permiteSueltas = parseInt(p.fraccion, 10) > 0;

    // Sin caja (venta por unidad): el precio es por unidad, no por caja.
    if (porCaja <= 1) {
        return '$' + formatoNumero(p.valor_venta) + ' <small class="text-muted">und</small>';
    }

    var texto = '$' + formatoNumero(p.valor_venta) + ' <small class="text-muted">caja</small>';
    if (tieneIntermedio) {
        texto += ' · $' + formatoNumero(p.valor_intermedio) + ' <small class="text-muted">' + escHtml2(p.nombre_intermedio || 'nivel') + '</small>';
    }
    if (permiteSueltas) {
        var precioUnidad = parseFloat(p.valor_unidad) > 0 ? p.valor_unidad : p.valor_venta;
        texto += ' · $' + formatoNumero(precioUnidad) + ' <small class="text-muted">' + escHtml2(etiquetaUnidadMinima(p)) + '</small>';
    }
    return texto;
}

// Cantidades del producto en texto (caja / nivel intermedio / unidad mínima)
function unidadMinimaEtiqueta(p) {
    return escHtml2(p.nombre_intermedio || 'und');
}

// Equivalencia de la caja que se vende abierta: "1 caja = 50 sobres x 10 pastillas"
function textoAbreCaja(p, porCaja) {
    var intermedios = parseInt(p.unidades_intermedias, 10) || 0;
    var porIntermedio = parseInt(p.unidades_por_intermedio, 10) || 1;
    var plural = function(t) { return t + 's'; };
    if (intermedios > 0 && (parseFloat(p.valor_intermedio) || 0) > 0) {
        if (porIntermedio <= 1) {
            return '1 caja = ' + intermedios + ' ' + escHtml2(p.nombre_intermedio || 'nivel') + '(es)';
        }
        return '1 caja = ' + intermedios + ' ' + escHtml2(p.nombre_intermedio || 'nivel') + '(es) × ' + porIntermedio + ' ' + plural(etiquetaMinimaCorta(p));
    }
    return '1 caja = ' + porCaja + ' ' + plural(etiquetaMinimaCorta(p));
}

// Etiqueta corta de la unidad mínima para los botones +/- del carrito
function etiquetaMinimaCorta(p) {
    return etiquetaUnidadMinima(p);
}

// Un producto tiene nivel intermedio (caja -> sobre -> pastilla) cuando
// trae sobres configurados con precio de venta.
function tieneNivelIntermedio(p) {
    return (parseInt(p.unidades_intermedias, 10) || 0) > 0 && (parseFloat(p.valor_intermedio) || 0) > 0;
}

// Unidades mínimas que entran en una caja completa (caja -> nivel intermedio -> unidad)
// Se calcula con la configuración real del producto, no con cantidad_por_unidad
// (que puede venir en 1 según cómo se guardó).
function unidadesPorCajaCompleta(p) {
    var porCaja = parseInt(p.unidad_cerrada, 10) || 0;
    var intermedios = parseInt(p.unidades_intermedias, 10) || 0;
    var porIntermedio = parseInt(p.unidades_por_intermedio, 10) || 1;
    if (intermedios > 0 && (parseFloat(p.valor_intermedio) || 0) > 0) {
        return intermedios * porIntermedio;
    }
    if (porCaja > 1) {
        return porCaja;
    }
    return parseInt(p.cantidad_por_unidad, 10) || 1;
}

// Forma de venta del producto según su configuración guardada:
//  UNIDAD | CAJA | CAJA_UNIDAD | CAJA_INTERMEDIO | FRACCION_DECIMAL
function formaVentaProducto(p) {
    if (p.tipo_venta === 'FRACCION_DECIMAL') return 'FRACCION_DECIMAL';
    var porCaja = unidadesPorCajaCompleta(p);
    var intermedios = parseInt(p.unidades_intermedias, 10) || 0;
    var tieneInter = intermedios > 0 && (parseFloat(p.valor_intermedio) || 0) > 0;
    var sueltas = parseInt(p.fraccion, 10) > 0;
    if (porCaja <= 1) return 'UNIDAD';
    if (tieneInter) return 'CAJA_INTERMEDIO';
    return sueltas ? 'CAJA_UNIDAD' : 'CAJA';
}

function nombreNivelIntermedio(p) {
    return escHtml2(p.nombre_intermedio || 'nivel');
}

// Texto del stock que queda de un producto, desglosado en cajas, sobres y
// unidades mínimas según su configuración de empaque.
function textoDisponibleProducto(p, unidades) {
    if (p.tipo_venta === 'FRACCION_DECIMAL') {
        return (parseFloat(unidades) || 0).toFixed(1) + ' ' + (p.unidad_medida || 'und');
    }
    var porCaja = unidadesPorCajaCompleta(p);
    if (porCaja <= 1) {
        return unidades + ' und';
    }
    var cajas = Math.floor(unidades / porCaja);
    var resto = unidades % porCaja;
    var conIntermedio = (parseInt(p.unidades_intermedias, 10) || 0) > 0 && (parseFloat(p.valor_intermedio) || 0) > 0;
    var permiteSueltas = parseInt(p.fraccion, 10) > 0;

    // Caja completa: solo cajas (lo que sobre se informa aparte)
    if (!permiteSueltas && !conIntermedio) {
        return cajas + ' caja(s)' + (resto > 0 ? ' (+' + resto + ' und)' : '');
    }

    var texto = cajas + ' caja(s)';
    if (conIntermedio) {
        var porIntermedio = parseInt(p.unidades_por_intermedio, 10) || 1;
        var intermedios = Math.floor(resto / porIntermedio);
        var minimas = resto % porIntermedio;
        if (intermedios > 0) texto += ' + ' + intermedios + ' ' + nombreNivelIntermedio(p) + '(es)';
        if (minimas > 0) texto += ' + ' + minimas + ' ' + etiquetaUnidadMinima(p) + '(s)';
    } else if (resto > 0) {
        texto += ' + ' + resto + ' ' + etiquetaUnidadMinima(p) + '(s)';
    }
    return texto;
}

// Nombre de la unidad mínima que se vende suelta (pastilla, sobre, unidad...).
// Se deduce de la presentación del producto ("Caja x 50 sobres x 10 pastillas").
function etiquetaUnidadMinima(p) {
    if (p.tipo_venta === 'FRACCION_DECIMAL') return escHtml2(p.unidad_medida || 'und');
    if ((parseInt(p.unidades_intermedias, 10) || 0) > 0) {
        var m = /x\s*\d+\s+[^\s]+\s+x\s*\d+\s+([^\s(]+)/i.exec(p.descripcion || '');
        if (m) return m[1].toLowerCase().replace(/s$/, '');
        return 'pastilla';
    }
    if ((parseInt(p.cantidad_por_unidad, 10) || 1) > 1) {
        // "Caja x 12 sobres de café" -> sobre; sin nombre se usa "unidad"
        var m2 = /x\s*\d+\s+([^\s(]+)/i.exec(p.descripcion || '');
        if (m2 && !/^\d+$/.test(m2[1])) return m2[1].toLowerCase().replace(/s$/, '');
        return 'unidad';
    }
    return 'unidad';
}
function textoStockProducto(p, stock) {
    if (p.tipo_venta === 'FRACCION_DECIMAL') {
        return stock.toFixed(1) + ' ' + (p.unidad_medida || 'und');
    }
    var intermedios = parseInt(p.unidades_intermedias, 10) || 0;
    if (intermedios > 0) {
        var porIntermedio = parseInt(p.unidades_por_intermedio, 10) || 1;
        var total = stock;
        var sobres = porIntermedio > 0 ? Math.floor(total / porIntermedio) : 0;
        return total + ' und mín. (' + sobres + ' ' + (p.nombre_intermedio || 'nivel') + '(s) + ' + (total % porIntermedio) + ')';
    }
    return stock + ' und internas';
}
let prodPagina = 1;
let prodSearch = '';

function escHtml2(s) { if (!s) return ''; return $('<div>').text(s).html(); }
function formatoNumero(n) { return (Math.round((parseFloat(n) || 0) * 100) / 100).toLocaleString('es-CO', {minimumFractionDigits:1, maximumFractionDigits:1}); }

// ===== PRODUCTOS PAGINADOS =====
function cargarProductosPos() {
    $('#tbodyProductosPos').html('<tr><td colspan="5" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin fa-2x d-block mb-2"></i>Cargando...</td></tr>');
    $.getJSON(BASE_URL+'/productos/listar-pos', { page: prodPagina, search: prodSearch }, function(r) {
        if (!r.success) return;
        var d = r.data;
        var html = '';
        if (!d.data.length) {
            html = '<tr><td colspan="5" class="text-center text-muted py-4"><i class="fas fa-box-open fa-2x d-block mb-2"></i>No hay productos</td></tr>';
        } else {
            $.each(d.data, function(i, p) {
                var esDecimal = p.tipo_venta === 'FRACCION_DECIMAL';
                var stockVendible = parseInt(p.stock_vendible, 10) || 0;
                var stockClass, stockIcon, stockLabel;

                if (stockVendible <= 0) {
                    stockClass = 'text-danger fw-bold';
                    stockIcon = '<i class="fas fa-times-circle text-danger me-1"></i>';
                    stockLabel = 'AGOTADO';
                } else if (stockVendible <= (parseInt(p.stock_minimo, 10) || 0)) {
                    stockClass = 'text-warning fw-bold';
                    stockIcon = '<i class="fas fa-exclamation-triangle text-warning me-1"></i>';
                    stockLabel = textoStockProducto(p, stockVendible);
                } else {
                    stockClass = 'text-success';
                    stockIcon = '<i class="fas fa-check-circle text-success me-1"></i>';
                    stockLabel = textoStockProducto(p, stockVendible);
                }

                var disabled = stockVendible <= 0 ? 'disabled' : '';
                var fracLabel = '';
                if (esDecimal) {
                    fracLabel = '<i class="fas fa-balance-scale text-warning ms-1" title="Venta por fracción decimal (' + (p.unidad_medida || 'und') + ')"></i>';
                } else if (parseInt(p.unidades_intermedias, 10) > 0) {
                    fracLabel = '<i class="fas fa-layer-group text-info ms-1" title="Caja de ' + p.unidades_intermedias + ' ' + escHtml2(p.nombre_intermedio || 'nivel') + '(s) × ' + p.unidades_por_intermedio + ' = ' + p.unidad_cerrada + ' unidades mínimas"></i>';
                } else if (parseInt(p.unidad_cerrada, 10) > 1) {
                    fracLabel = '<i class="fas fa-cubes text-info ms-1" title="Caja de ' + p.unidad_cerrada + ' unidades internas' + (parseInt(p.fraccion, 10) > 0 ? ', se venden sueltas' : '') + '"></i>';
                } else {
                    fracLabel = '<i class="fas fa-cube text-secondary ms-1" title="Venta por unidad"></i>';
                }
                html += '<tr class="' + (stockVendible <= 0 ? 'opacity-50' : '') + '">' +
                    '<td><small class="text-muted">' + escHtml2(p.codigo) + '</small></td>' +
                    '<td><strong>' + escHtml2(p.descripcion) + '</strong>' + fracLabel +
                    (p.presentacion ? '<br><small class="text-muted">' + escHtml2(p.presentacion) + '</small>' : '') + '</td>' +
                    '<td class="fw-bold">' + etiquetaPrecio(p) + '</td>' +
                    '<td><span class="' + stockClass + '" style="font-size:12px">' + stockIcon + stockLabel + '</span></td>' +
                    '<td><button class="btn btn-sm btn-outline-primary" ' + disabled +
                    ' onclick="agregarAlCarrito(' + p.id_producto + ',\'' + escHtml2(p.descripcion).replace(/'/g,"\\'") + '\',\'' + escHtml2(p.codigo) + '\',' + (p.valor_venta||0) + ',' + (p.iva_porcentaje||0) + ',' + (p.fraccion||0) + ',' + (p.valor_unidad||0) + ',' + stockVendible + ',\'' + (p.tipo_venta||'UNIDAD') + '\',\'' + escHtml2(p.unidad_medida||'') + '\',' + (p.cantidad_por_unidad||1) + ',' + (p.valor_intermedio||0) + ',\'' + escHtml2(p.nombre_intermedio||'') + '\',' + (p.unidades_por_intermedio||1) + ',' + (p.unidades_intermedias||0) + ',' + (p.unidad_cerrada||1) + ')" title="Agregar al carrito">' +
                    '<i class="fas fa-cart-plus"></i></button></td></tr>';
            });
        }        $('#tbodyProductosPos').html(html);
        $('#infoProdPag').text('Pág ' + d.page + ' de ' + d.totalPages + ' (' + d.total + ' prod.)');
        $('#infoProdPagBottom').text('Página ' + d.page + ' de ' + d.totalPages + ' — ' + d.total + ' producto(s)');

        // Paginación
        var pagHtml = '';
        if (d.totalPages > 1) {
            pagHtml += '<li class="page-item ' + (d.page <= 1 ? 'disabled' : '') + '"><a class="page-link" href="#" onclick="prodPagina=' + (d.page-1) + ';cargarProductosPos();return false;">&laquo;</a></li>';
            for (var pi = Math.max(1, d.page-2); pi <= Math.min(d.totalPages, d.page+2); pi++) {
                pagHtml += '<li class="page-item ' + (pi === d.page ? 'active' : '') + '"><a class="page-link" href="#" onclick="prodPagina=' + pi + ';cargarProductosPos();return false;">' + pi + '</a></li>';
            }
            pagHtml += '<li class="page-item ' + (d.page >= d.totalPages ? 'disabled' : '') + '"><a class="page-link" href="#" onclick="prodPagina=' + (d.page+1) + ';cargarProductosPos();return false;">&raquo;</a></li>';
        }
        $('#pagProductos').html(pagHtml);
    });
}

// Filtro de productos en POS
$('#filtroProdPos').on('keyup', function() {
    prodSearch = $(this).val().trim();
    prodPagina = 1;
    cargarProductosPos();
});

// ===== AGREGAR AL CARRITO =====
function agregarAlCarrito(id, nombre, codigo, precio, iva, fraccion, valorUnd, stockDisponible, tipoVenta, unidadMedida, cantidadPorUnidad, valorIntermedio, nombreIntermedio, unidadesPorIntermedio, unidadesIntermedias, unidadCerrada) {
    if (!<?= $puedeOperar ? 'true' : 'false' ?>) {
        PNotify.error({ text: '<?= $mensajeBloqueo ?>' });
        return;
    }
    stockDisponible = parseInt(stockDisponible, 10) || 0;
    tipoVenta = tipoVenta || 'UNIDAD';
    unidadMedida = unidadMedida || '';
    cantidadPorUnidad = parseFloat(cantidadPorUnidad) || 1;
    unidadCerrada = parseInt(unidadCerrada, 10) || 0;
    valorUnd = parseFloat(valorUnd) || 0;
    valorIntermedio = parseFloat(valorIntermedio) || 0;
    nombreIntermedio = nombreIntermedio || '';
    unidadesPorIntermedio = parseInt(unidadesPorIntermedio, 10) || 1;
    unidadesIntermedias = parseInt(unidadesIntermedias, 10) || 0;
    // La equivalencia de la caja se envía como unidades_intermedias ×
    // unidades_por_intermedio, así que con nivel intermedio se deduce de ahí.
    if (unidadesIntermedias > 0) {
        cantidadPorUnidad = unidadesIntermedias * unidadesPorIntermedio;
    }

    var existente = carrito.findIndex(function(p) { return p.id_producto === id; });

    // La línea ya está en el carrito: se conserva su configuración (la caja
    // pudo haberse abierto) y solo se suma una caja o un sobre.
    if (existente >= 0 && tipoVenta !== 'FRACCION_DECIMAL') {
        return sumarUnaCaja(carrito[existente].idCarrito);
    }

    if (tipoVenta === 'FRACCION_DECIMAL') {
        if (existente >= 0) {
            var itemDec = carrito[existente];
            if (unidadesInternasLinea(itemDec) + 0.5 > stockDisponible) {
                PNotify.error({ text: 'Stock insuficiente. Disponible: ' + stockDisponible + ' ' + (unidadMedida || 'unidades') });
            } else {
                itemDec.cantidad_decimal = (itemDec.cantidad_decimal || 0) + 0.5;
                itemDec.total = itemDec.cantidad_decimal * itemDec.precio_unitario;
            }
        } else {
            idCounter++;
            carrito.push({
                idCarrito: idCounter,
                id_producto: id,
                descripcion: nombre,
                codigo: codigo,
                precio_unitario: precio,
                valor_unidad: valorUnd,
                iva: iva || 0,
                fraccion: 0,
                cantidad_unidad: 0,
                cantidad_fraccion: 0,
                cantidad_decimal: 0.5,
                tipo_venta: 'FRACCION_DECIMAL',
                unidad_medida: unidadMedida,
                cantidad_por_unidad: cantidadPorUnidad,
                stock_maximo: stockDisponible,
                total: precio * 0.5
            });
        }
    } else {
        var porIntermedio = unidadesPorIntermedio || 1;
        // Unidades internas que trae una caja completa (24 latas, 500 pastillas…)
        var porCajaReal = unidadesIntermedias > 0
            ? unidadesIntermedias * porIntermedio
            : (parseInt(unidadCerrada, 10) || cantidadPorUnidad);
        // La línea nace como una caja cerrada; los campos de sobre y unidad
        // se editan directamente en el carrito según lo que permita el producto.
        // Venta por unidad: la unidad va en cantidad_unidad (unidad mínima), no
        // en cantidad_fraccion, que solo aplica a sueltas de una caja.
        var inicio = { und: 1, inter: 0, frac: 0 };

        if (unidadesInternasLinea(inicio) > stockDisponible) {
            PNotify.error({ text: 'Stock insuficiente. Disponible: ' + stockDisponible + ' unidades mínimas' });
            return;
        }
        idCounter++;
        carrito.push({
            idCarrito: idCounter,
            id_producto: id,
            descripcion: nombre,
            codigo: codigo,
            precio_unitario: precio,
            valor_unidad: valorUnd,
            valor_intermedio: valorIntermedio,
            nombre_intermedio: nombreIntermedio,
            unidades_por_intermedio: porIntermedio,
            unidades_intermedias: unidadesIntermedias,
            iva: iva || 0,
            fraccion: parseInt(fraccion, 10) > 0 ? 1 : 0,
            cantidad_unidad: inicio.und,
            cantidad_intermedia: inicio.inter,
            cantidad_fraccion: inicio.frac,
            tipo_venta: tipoVenta,
            unidad_medida: unidadMedida,
            // Unidades internas por caja: la columna "Cant." siempre son cajas
            // (24 latas por caja, 500 pastillas por caja, etc.)
            cantidad_por_unidad: porCajaReal,
            unidad_cerrada: porCajaReal,
            stock_maximo: stockDisponible,
            total: precio
        });
    }

    $('#buscarProducto').val('').focus();
    $('#resultadosBusqueda').hide();
    programarRevalidacionDescuento();
    actualizarCarrito();
}

// Un producto se vende por unidad cuando no tiene caja (unidad_cerrada = 1)
// y no maneja nivel intermedio: cada unidad es una unidad mínima.
function esVentaPorUnidad(p) {
    return p.tipo_venta !== 'FRACCION_DECIMAL'
        && unidadesPorCajaCompleta(p) <= 1
        && !tieneNivelIntermedio(p);
}

// Unidades mínimas que representa una línea del carrito.
function unidadesInternasLinea(p) {
    if (p.tipo_venta === 'FRACCION_DECIMAL') return parseFloat(p.cantidad_decimal) || 0;
    var porCaja = parseFloat(p.cantidad_por_unidad) || 1;
    var porIntermedio = parseFloat(p.unidades_por_intermedio) || 1;
    // Venta por unidad (sin caja): la cantidad va en cantidad_unidad, que es la
    // unidad mínima. cantidad_fraccion es solo para sueltas de una caja.
    if (esVentaPorUnidad(p)) {
        return (parseFloat(p.cantidad_unidad) || 0) + (parseFloat(p.cantidad_fraccion) || 0);
    }
    return ((parseFloat(p.cantidad_unidad) || 0) * porCaja)
        + ((parseFloat(p.cantidad_intermedia) || 0) * porIntermedio)
        + (parseFloat(p.cantidad_fraccion) || 0);
}

// Precio de una línea: cajas a precio de caja, nivel intermedio y unidades mínimas a su precio.
function subtotalLinea(p) {
    if (p.tipo_venta === 'FRACCION_DECIMAL') {
        return (parseFloat(p.cantidad_decimal) || 0) * (parseFloat(p.precio_unitario) || 0);
    }
    var precioInterno = parseFloat(p.valor_unidad) > 0 ? parseFloat(p.valor_unidad) : parseFloat(p.precio_unitario);
    var precioIntermedio = parseFloat(p.valor_intermedio) || 0;
    if (esVentaPorUnidad(p)) {
        return ((parseFloat(p.cantidad_unidad) || 0) + (parseFloat(p.cantidad_fraccion) || 0)) * (parseFloat(p.precio_unitario) || 0);
    }
    return ((parseFloat(p.cantidad_unidad) || 0) * (parseFloat(p.precio_unitario) || 0))
        + ((parseFloat(p.cantidad_intermedia) || 0) * precioIntermedio)
        + ((parseFloat(p.cantidad_fraccion) || 0) * precioInterno);
}

// ===== ACTUALIZAR CARRITO =====
function actualizarCarrito() {
    var html = '';
    var subtotal = 0, totalIva = 0, total = 0;
    totalGanancia = 0;

    if (carrito.length === 0) {
        $('#filaVacia').show();
        $('#itemsCount').text('0');
        $('#btnFacturar').prop('disabled', true);
        $('#btnFacturarFE').prop('disabled', true);
    } else {
        $('#filaVacia').hide();
        $('#itemsCount').text(carrito.length);

        $.each(carrito, function(i, p) {
            var esDecimal = p.tipo_venta === 'FRACCION_DECIMAL';
            var esFrac = parseInt(p.fraccion, 10) > 0;
            // Equivalencia real de la caja (en 3 niveles cantidad_por_unidad llega en 1)
            var porCaja = unidadesPorCajaCompleta(p);
            var sub = subtotalLinea(p);
            var ivaV = sub * (p.iva / 100);
            var tot = sub + ivaV;
            subtotal += sub;
            totalIva += ivaV;
            total += tot;

            var precioLabel = '$' + formatoNumero(p.precio_unitario);
            var inputCajas, inputUnd, inputInter;
            var tieneIntermedio = (parseFloat(p.valor_intermedio) || 0) > 0;
            var conCaja = porCaja > 1;
            var esFrac = parseInt(p.fraccion, 10) > 0;
            var etiquetaInter = escHtml2(p.nombre_intermedio || 'Sobre');
            var etiquetaUnd = etiquetaUnidadMinima(p);
            var campo = 'class="form-control form-control-sm"';
            var campoBloqueado = 'class="form-control form-control-sm bg-light text-muted" disabled';
            // Forma de venta real del producto (según su configuración guardada)
            var forma = formaVentaProducto(p);
            var editaCajas = (forma === 'CAJA' || forma === 'CAJA_UNIDAD' || forma === 'CAJA_INTERMEDIO');
            var editaIntermedio = (forma === 'CAJA_INTERMEDIO');
            var editaSueltas = (forma === 'CAJA_UNIDAD' || forma === 'CAJA_INTERMEDIO');
            var editaUnidadMinima = (forma === 'CAJA_INTERMEDIO');

            if (esDecimal) {
                var undLabel = p.unidad_medida ? ' <small class="text-muted">(' + escHtml2(p.unidad_medida) + ')</small>' : '';
                precioLabel += undLabel;
                inputCajas = '<input type="number" ' + campo + ' value="' + (parseFloat(p.cantidad_decimal) || 0).toFixed(4) + '" min="0" step="0.25" onchange="cambiarCantidadDecimal(' + p.idCarrito + ', this.value)">';
                inputUnd = '<input type="text" ' + campoBloqueado + ' value="—">';
                inputInter = '';
            } else {
                precioLabel += editaCajas ? ' <small class="text-muted">caja</small>' : ' <small class="text-muted">und</small>';
                if (tieneIntermedio) {
                    precioLabel += '<br><small class="text-muted">' + etiquetaInter + ': $' + formatoNumero(p.valor_intermedio) + '</small>';
                }
                if (editaSueltas) {
                    var precioSueltas = parseFloat(p.valor_unidad) > 0 ? p.valor_unidad : p.precio_unitario;
                    precioLabel += '<br><small class="text-muted">' + etiquetaUnd + ': $' + formatoNumero(precioSueltas) + '</small>';
                }

                // Columna principal: cajas si el producto tiene caja, si no unidades
                if (editaCajas) {
                    inputCajas = '<input type="number" ' + campo + ' value="' + (parseInt(p.cantidad_unidad, 10) || 0) + '" min="0" onchange="cambiarCantidad(' + p.idCarrito + ', this.value, \'und\')" title="Cajas">';
                } else {
                    inputCajas = '<input type="number" ' + campo + ' value="' + (parseInt(p.cantidad_unidad, 10) || 0) + '" min="0" onchange="cambiarCantidad(' + p.idCarrito + ', this.value, \'und\')" title="Unidades">';
                }

                // Nivel intermedio: solo editable en Caja + Intermedio + Unidad
                if (editaIntermedio) {
                    inputInter = '<input type="number" ' + campo + ' value="' + (parseInt(p.cantidad_intermedia, 10) || 0) + '" min="0" onchange="cambiarCantidad(' + p.idCarrito + ', this.value, \'inter\')" title="' + etiquetaInter + '(es)">';
                } else {
                    inputInter = '';
                }

                // Unidades sueltas: editables en Caja + Unidad y en Caja + Intermedio + Unidad
                if (editaSueltas) {
                    inputUnd = '<input type="number" ' + campo + ' value="' + (parseInt(p.cantidad_fraccion, 10) || 0) + '" min="0" onchange="cambiarCantidad(' + p.idCarrito + ', this.value, \'frac\')" title="' + etiquetaUnd + '(s)">';
                } else if (conCaja) {
                    inputUnd = '<input type="text" ' + campoBloqueado + ' value="—" title="Este producto no vende unidades sueltas">';
                } else {
                    inputUnd = '<input type="text" ' + campoBloqueado + ' value="—">';
                }
            }

            var avisoStock = '';
            if (p.stock_maximo > 0 && unidadesInternasLinea(p) > p.stock_maximo) {
                avisoStock = '<br><small class="text-danger"><i class="fas fa-exclamation-triangle me-1"></i>Supera el stock (' + p.stock_maximo + ')</small>';
            }

            // Disponible del producto después de lo que va en la línea
            var restante = Math.max(0, (parseInt(p.stock_maximo, 10) || 0) - unidadesInternasLinea(p));
            var textoRestante = textoDisponibleProducto(p, restante);
            var disponible = '<br><small class="text-muted"><i class="fas fa-warehouse me-1"></i>Quedan: ' + textoRestante + '</small>';

            html += '<tr>' +
                '<td>' + (i + 1) + '</td>' +
                '<td><label class="d-flex align-items-start gap-1" title="Selecciona el producto para aplicarle el código de descuento"><input type="checkbox" class="chk-desc-prod mt-1" value="' + p.id_producto + '" ' + (productoDescuentoSeleccionado === p.id_producto ? 'checked' : '') + ' onchange="seleccionarProductoDescuento(' + p.id_producto + ', this.checked)"><span><strong>' + escHtml2(p.descripcion) + '</strong><br><small class="text-muted">' + p.codigo +
                    (conCaja ? ' · ' + textoAbreCaja(p, porCaja) : '') + '</small>' + avisoStock + disponible + '</span></label></td>' +
                '<td>' + inputCajas + '</td>' +
                '<td class="col-intermedia' + (editaIntermedio ? ' nivel-visible' : '') + '">' + (inputInter || '') + '</td>' +
                '<td class="col-unidad' + (editaSueltas ? ' nivel-visible' : '') + '">' + (inputUnd || '') + '</td>' +
                '<td>' + precioLabel + '</td>' +
                '<td>' + p.iva + '%</td>' +
                '<td class="fw-bold">$' + formatoNumero(tot) + '</td>' +
                '<td class="opciones-carrito">' +
                    // Siempre los mismos 4 botones en el mismo orden; si el
                    // producto no vende sueltas, el botón queda oculto pero
                    // conserva su espacio para que la fila no se desplace.
                    '<div class="d-flex flex-nowrap align-items-center gap-1">' +
                        '<button class="btn btn-sm btn-outline-success" onclick="sumarUnaCaja(' + p.idCarrito + ')" title="Agregar ' + (conCaja ? 'una caja' : 'una unidad') + '"><i class="fas fa-plus"></i></button>' +
                        '<button class="btn btn-sm btn-outline-primary' + (editaSueltas ? '' : ' btn-opcion-oculta') + '" onclick="sumarUnaSuelta(' + p.idCarrito + ')" title="Agregar ' + etiquetaMinimaCorta(p) + ' suelta"' + (editaSueltas ? '' : ' tabindex="-1" aria-hidden="true"') + '><i class="fas fa-plus-circle"></i></button>' +
                        '<button class="btn btn-sm btn-outline-secondary" onclick="restarUnaUnidad(' + p.idCarrito + ')" title="Quitar una ' + etiquetaMinimaCorta(p) + '"><i class="fas fa-minus"></i></button>' +
                        '<button class="btn btn-sm btn-outline-danger" onclick="eliminarDelCarrito(' + p.idCarrito + ')" title="Quitar del carrito"><i class="fas fa-times"></i></button>' +
                    '</div>' +
                '</td>' +
                '</tr>';
        });
    }

    $('#tbodyCarrito').html(html);

    var hayIntermedio = carrito.some(function(p) { return (parseFloat(p.valor_intermedio) || 0) > 0; });
    var nombreIntermedio = '';
    $.each(carrito, function(i, p) {
        if (!nombreIntermedio && (parseFloat(p.valor_intermedio) || 0) > 0) {
            nombreIntermedio = p.nombre_intermedio || 'Sobre';
        }
    });
    $('#thColIntermedia').text(nombreIntermedio || 'Sobre');

    // Encabezados según lo que realmente se vende: cajas, sobres o unidades
    var hayCajas = carrito.some(function(p) { return p.tipo_venta !== 'FRACCION_DECIMAL' && unidadesPorCajaCompleta(p) > 1; });
    var hayPastillas = carrito.some(function(p) { return (parseFloat(p.valor_intermedio) || 0) > 0; });
    var haySueltas = carrito.some(function(p) {
        return p.tipo_venta !== 'FRACCION_DECIMAL'
            && unidadesPorCajaCompleta(p) > 1
            && (parseInt(p.fraccion, 10) || 0) > 0;
    });
    // Cajas que se pueden abrir con el botón de la fila (café: caja o sobre)
    var hayCajasAbribles = carrito.some(function(p) {
        return p.tipo_venta !== 'FRACCION_DECIMAL'
            && unidadesPorCajaCompleta(p) > 1
            && (parseInt(p.fraccion, 10) || 0) > 0
            && (parseFloat(p.valor_intermedio) || 0) <= 0;
    });
    var unidadMinima = '';
    $.each(carrito, function(i, p) {
        if (!unidadMinima) unidadMinima = etiquetaUnidadMinima(p);
    });
    var hayCantidadesSueltas = hayPastillas || haySueltas || hayCajasAbribles;
    // La columna de la cantidad principal se llama según lo que se vende:
    // "Cant. caja" si hay cajas, "Cant. sobre" si el nivel intermedio es la unidad, o "Cant."
    var algunaConCaja = hayCajas;
    var algunaConIntermedio = hayPastillas;
    var algunaSoloUnidad = carrito.some(function(p) {
        return p.tipo_venta !== 'FRACCION_DECIMAL' && unidadesPorCajaCompleta(p) <= 1;
    });
    var hayFraccionDecimal = carrito.some(function(p) { return p.tipo_venta === 'FRACCION_DECIMAL'; });
    var nombreColCant = 'Cant.';
    if (algunaConCaja && !algunaSoloUnidad) {
        nombreColCant = 'Cant. caja';
    } else if (algunaConIntermedio && !algunaConCaja && !algunaSoloUnidad) {
        nombreColCant = 'Cant. ' + (nombreIntermedio || 'nivel').toLowerCase();
    } else if (hayFraccionDecimal && !algunaConCaja && !algunaConIntermedio) {
        var prodDecimal = carrito.find(function(p) { return p.tipo_venta === 'FRACCION_DECIMAL'; });
        nombreColCant = 'Cant. ' + ((prodDecimal && prodDecimal.unidad_medida) || 'und').toLowerCase();
    }
    $('#thColCajas').text(nombreColCant);
    // El nombre de la columna de unidades sueltas se toma del producto que la usa
    var productoSueltas = null;
    $.each(carrito, function(i, p) {
        if (!productoSueltas && (parseFloat(p.valor_intermedio) || 0) > 0) productoSueltas = p;
    });
    $.each(carrito, function(i, p) {
        if (!productoSueltas && hayCajasAbribles && (parseInt(p.cantidad_por_unidad, 10) || 1) > 1) productoSueltas = p;
    });
    var nombreColUnidades = productoSueltas ? etiquetaUnidadMinima(productoSueltas) : (unidadMinima || 'Und');
    $('#thColUnidades').text(nombreColUnidades.charAt(0).toUpperCase() + nombreColUnidades.slice(1));
    // Las columnas de nivel intermedio y unidades sueltas solo se muestran si
    // algún producto del carrito realmente se vende en ese nivel.
    $('#thColIntermedia').toggleClass('d-none', !hayPastillas);
    $('#thColUnidades').toggleClass('d-none', !haySueltas && !hayPastillas);

    // Descuentos por código aplicados (uno o varios, cada uno con su base) y descuento manual.
    var descuentoManual = <?= ($puedeDescuento ?? false) ? 'true' : 'false' ?> ? redondearDos($('#descuentoValor').val()) : 0;
    var baseNeta = redondearDos(subtotal);
    var ivaFinal = 0;
    var descuentoCodigosTotal = 0;
    var descuentoLineas = [];
    $.each(carrito, function(i, p) {
        descuentoLineas.push({ subtotal: subtotalLinea(p), desc: 0 });
    });
    $.each(descuentosAplicados, function(k, da) {
        var montoDa = redondearDos(da.monto);
        if (montoDa <= 0) return;
        var idsAplican = {};
        var tieneIds = false;
        $.each(da.aplica || [], function(t, ap) { idsAplican[ap.id_producto] = true; tieneIds = true; });
        var baseDa = 0;
        $.each(carrito, function(i, p) {
            if (tieneIds && !idsAplican[p.id_producto]) return;
            baseDa += descuentoLineas[i].subtotal;
        });
        if (baseDa <= 0) return;
        var asignado = 0;
        $.each(carrito, function(i, p) {
            if (tieneIds && !idsAplican[p.id_producto]) return;
            var subL = descuentoLineas[i].subtotal;
            if (subL <= 0) return;
            var parte = redondearDos(montoDa * (subL / baseDa));
            descuentoLineas[i].desc = redondearDos(descuentoLineas[i].desc + parte);
            asignado += parte;
        });
        descuentoCodigosTotal = redondearDos(descuentoCodigosTotal + montoDa);
    });
    // Descuento manual: se reparte entre todas las líneas.
    if (descuentoManual > 0 && subtotal > 0) {
        $.each(carrito, function(i, p) {
            var subL = descuentoLineas[i].subtotal;
            if (subL <= 0) return;
            var parte = redondearDos(descuentoManual * (subL / subtotal));
            descuentoLineas[i].desc = redondearDos(descuentoLineas[i].desc + parte);
        });
    }
    var descuento = 0;
    $.each(carrito, function(i, p) {
        var subL = descuentoLineas[i].subtotal;
        var descL = Math.min(subL, descuentoLineas[i].desc);
        descuentoLineas[i].desc = descL;
        var baseLinea = Math.max(0, redondearDos(subL - descL));
        ivaFinal += baseLinea * ((parseFloat(p.iva) || 0) / 100);
        descuento += descL;
        baseNeta -= descL;
    });
    descuento = redondearDos(descuento);
    baseNeta = Math.max(0, redondearDos(baseNeta));
    ivaFinal = redondearDos(ivaFinal);
    var totalFinal = redondearDos(baseNeta + ivaFinal);

    if (descuento > 0) {
        $('#descuentoRow').show();
        $('#lblDescuento').text('-$' + formatoNumero(descuento));
        var nombresDesc = [];
        $.each(descuentosAplicados, function(k, da) { if (da.nombre) nombresDesc.push(da.nombre); });
        $('#lblDescuentoNombre').text(nombresDesc.length ? '(' + nombresDesc.join(', ') + ')' : '');
    } else {
        $('#descuentoRow').hide();
    }

    $('#lblSubtotal').text('$' + formatoNumero(redondearDos(subtotal)));
    $('#lblIva').text('$' + formatoNumero(ivaFinal));
    $('#lblTotal').text('$' + formatoNumero(totalFinal > 0 ? totalFinal : 0));
    // Si ya se registraron pagos por el total sin descuento, se ajustan al total
    // real con descuento para que el saldo, el pagado y el cambio queden al día.
    if (descuento > 0 && pagos.length) {
        var sumaPagos = redondearDos(totalPagado());
        var totalSinDesc = redondearDos(totalFinal + descuento);
        if (Math.abs(sumaPagos - totalSinDesc) < 0.01) {
            var asignado = 0;
            $.each(pagos, function(i, pg) {
                if (i === pagos.length - 1) {
                    pg.monto = redondearDos(totalFinal - asignado);
                } else {
                    pg.monto = redondearDos(pg.monto * totalFinal / sumaPagos);
                    asignado += pg.monto;
                }
            });
        }
    }

    calcularCambio();
    actualizarBotonesFacturar();
}

function cambiarCantidad(id, val, tipo) {
    var item = carrito.find(function(p) { return p.idCarrito === id; });
    if (!item) return;
    val = parseInt(val, 10) || 0;
    if (val < 0) val = 0;

    var maxStock = parseInt(item.stock_maximo, 10) || 0;
    var anterior;
    var cambioCantidad = (tipo === 'und' ? parseInt(item.cantidad_unidad, 10) || 0
        : (tipo === 'inter' ? parseInt(item.cantidad_intermedia, 10) || 0 : parseInt(item.cantidad_fraccion, 10) || 0));
    if (cambioCantidad !== val) { programarRevalidacionDescuento(); }

    // Cajas, nivel intermedio y unidades mínimas se editan libremente.
    // La columna "Cantidad" de los productos sin caja también es de unidades mínimas.
    if (tipo === 'und') {
        anterior = parseInt(item.cantidad_unidad, 10) || 0;
        item.cantidad_unidad = val;
    } else if (tipo === 'inter') {
        anterior = parseInt(item.cantidad_intermedia, 10) || 0;
        item.cantidad_intermedia = val;
    } else {
        anterior = parseInt(item.cantidad_fraccion, 10) || 0;
        item.cantidad_fraccion = val;
    }

    if (maxStock > 0 && unidadesInternasLinea(item) > maxStock) {
        PNotify.error({ text: 'Stock insuficiente. Disponible: ' + maxStock + ' unidades mínimas' });
        if (tipo === 'und') {
            item.cantidad_unidad = anterior;
        } else if (tipo === 'inter') {
            item.cantidad_intermedia = anterior;
        } else {
            item.cantidad_fraccion = anterior;
        }
    }

    actualizarCarrito();
}

function cambiarCantidadDecimal(id, val) {
    var item = carrito.find(function(p) { return p.idCarrito === id; });
    if (!item) return;
    val = parseFloat(val) || 0;
    if (val < 0) val = 0;
    var maxStock = parseFloat(item.stock_maximo) || 0;
    if (maxStock > 0 && val > maxStock) {
        PNotify.error({ text: 'Stock insuficiente. Disponible: ' + maxStock + ' ' + (item.unidad_medida || 'unidades') });
        val = maxStock;
    }
    if ((parseFloat(item.cantidad_decimal) || 0) !== val) { programarRevalidacionDescuento(); }
    item.cantidad_decimal = val;
    actualizarCarrito();
}

function eliminarDelCarrito(id) {
    programarRevalidacionDescuento();
    carrito = carrito.filter(function(p) { return p.idCarrito !== id; });
    actualizarCarrito();
}

// Abre una caja cerrada para vender sus unidades sueltas.
// La caja se cambia por sus niveles: 1 caja -> 50 sobres o 12 sobres.
// Si la caja tiene nivel intermedio (caja -> sobre -> pastilla) las unidades
// se reparten entre sobres y pastillas; si no, quedan como unidades sueltas.
function abrirCaja(id) {
    var item = carrito.find(function(p) { return p.idCarrito === id; });
    if (!item || item.tipo_venta === 'FRACCION_DECIMAL') return;

    var porCaja = unidadesPorCajaCompleta(item);
    if (porCaja <= 1) return;

    // Todas las cajas del carrito se convierten en unidades sueltas
    var unidades = (parseInt(item.cantidad_unidad, 10) || 0) * porCaja;
    if (unidades <= 0) {
        PNotify.error({ text: 'Indique al menos una caja en el campo Cajas para abrirla.' });
        return;
    }

    item.fraccion = 1;
    item.cantidad_unidad = 0;
    var texto = unidades + ' ' + etiquetaMinimaCorta(item) + 's';
    if (tieneNivelIntermedio(item)) {
        var porIntermedio = parseInt(item.unidades_por_intermedio, 10) || 1;
        item.cantidad_intermedia = Math.floor(unidades / porIntermedio);
        item.cantidad_fraccion = unidades % porIntermedio;
        texto = item.cantidad_intermedia + ' ' + nombreNivelIntermedio(item) + '(es)'
            + (item.cantidad_fraccion > 0 ? ' + ' + item.cantidad_fraccion + ' ' + etiquetaMinimaCorta(item) + '(s)' : '');
    } else {
        item.cantidad_intermedia = 0;
        item.cantidad_fraccion = unidades;
    }

    PNotify.success({ text: 'Caja abierta: ' + texto + ' disponibles en el carrito' });
    programarRevalidacionDescuento();
    actualizarCarrito();
}

// Cierra las unidades sueltas del carrito y las vuelve a empacar en cajas.
// Lo que no complete una caja se puede dejar como sobre o unidad suelta.
function cerrarCaja(id) {
    var item = carrito.find(function(p) { return p.idCarrito === id; });
    if (!item || item.tipo_venta === 'FRACCION_DECIMAL') return;

    var porCaja = unidadesPorCajaCompleta(item);
    if (porCaja <= 1) return;

    var unidades = unidadesInternasLinea(item);
    if (unidades <= 0) return;

    var cajas = Math.floor(unidades / porCaja);
    var sobrantes = unidades % porCaja;
    item.cantidad_unidad = cajas;
    var texto = cajas + ' caja(s)';
    if (tieneNivelIntermedio(item)) {
        var porIntermedio = parseInt(item.unidades_por_intermedio, 10) || 1;
        item.cantidad_intermedia = Math.floor(sobrantes / porIntermedio);
        item.cantidad_fraccion = sobrantes % porIntermedio;
        if (item.cantidad_intermedia > 0) texto += ' + ' + item.cantidad_intermedia + ' ' + nombreNivelIntermedio(item) + '(es)';
        if (item.cantidad_fraccion > 0) texto += ' + ' + item.cantidad_fraccion + ' ' + etiquetaMinimaCorta(item) + '(es)';
    } else {
        item.cantidad_intermedia = 0;
        item.cantidad_fraccion = sobrantes;
        if (sobrantes > 0) texto += ' + ' + sobrantes + ' ' + etiquetaMinimaCorta(item) + '(s) sueltas';
    }

    PNotify.success({ text: 'Empacado: ' + texto });
    programarRevalidacionDescuento();
    actualizarCarrito();
}

// Agrega una caja (o una unidad si el producto no tiene caja)
function sumarUnaCaja(id) {
    var item = carrito.find(function(p) { return p.idCarrito === id; });
    if (!item) return;
    programarRevalidacionDescuento();

    if (item.tipo_venta === 'FRACCION_DECIMAL') {
        item.cantidad_decimal = (parseFloat(item.cantidad_decimal) || 0) + 0.5;
    } else {
        // Una caja suma una caja; un producto por unidad suma una unidad.
        item.cantidad_unidad = (parseInt(item.cantidad_unidad, 10) || 0) + 1;
    }

    var maxStock = parseInt(item.stock_maximo, 10) || 0;
    if (unidadesInternasLinea(item) > maxStock) {
        if (item.tipo_venta === 'FRACCION_DECIMAL') {
            item.cantidad_decimal = Math.max(0, (parseFloat(item.cantidad_decimal) || 0) - 0.5);
        } else {
            item.cantidad_unidad = Math.max(0, (parseInt(item.cantidad_unidad, 10) || 0) - 1);
        }
        PNotify.error({ text: 'Stock insuficiente. Disponible: ' + maxStock + ' unidades mínimas' });
    }

    actualizarCarrito();
}

// Agrega una unidad suelta (lata, sobre, pastilla) sin abrir la caja
function sumarUnaSuelta(id) {
    var item = carrito.find(function(p) { return p.idCarrito === id; });
    if (!item) return;
    programarRevalidacionDescuento();

    if (item.tipo_venta === 'FRACCION_DECIMAL') {
        item.cantidad_decimal = (parseFloat(item.cantidad_decimal) || 0) + 0.25;
    } else if (tieneNivelIntermedio(item)) {
        item.cantidad_intermedia = (parseInt(item.cantidad_intermedia, 10) || 0) + 1;
    } else {
        // Caja que se puede abrir: suma una unidad suelta de la caja.
        item.cantidad_fraccion = (parseInt(item.cantidad_fraccion, 10) || 0) + 1;
    }

    var maxStock = parseInt(item.stock_maximo, 10) || 0;
    if (maxStock > 0 && unidadesInternasLinea(item) > maxStock) {
        if (item.tipo_venta === 'FRACCION_DECIMAL') {
            item.cantidad_decimal = Math.max(0, (parseFloat(item.cantidad_decimal) || 0) - 0.25);
        } else if (tieneNivelIntermedio(item)) {
            item.cantidad_intermedia = Math.max(0, (parseInt(item.cantidad_intermedia, 10) || 0) - 1);
        } else {
            item.cantidad_fraccion = Math.max(0, (parseInt(item.cantidad_fraccion, 10) || 0) - 1);
        }
        PNotify.error({ text: 'Stock insuficiente. Disponible: ' + maxStock + ' unidades mínimas' });
    }

    actualizarCarrito();
}

// Quita una unidad mínima de la línea (pastilla, sobre, unidad o caja suelta)
function restarUnaUnidad(id) {
    var item = carrito.find(function(p) { return p.idCarrito === id; });
    if (!item) return;
    programarRevalidacionDescuento();

    var porCaja = unidadesPorCajaCompleta(item);
    var permiteSueltas = parseInt(item.fraccion, 10) > 0;

    if (item.tipo_venta === 'FRACCION_DECIMAL') {
        item.cantidad_decimal = Math.max(0, (parseFloat(item.cantidad_decimal) || 0) - 0.25);
    } else if (permiteSueltas && (item.cantidad_fraccion || 0) > 0) {
        // Si hay unidades sueltas en la línea, se quitan primero esas
        item.cantidad_fraccion--;
    } else if ((item.cantidad_intermedia || 0) > 0) {
        item.cantidad_intermedia--;
    } else if (porCaja <= 1) {
        // Venta por unidad: se quita una unidad
        item.cantidad_unidad = Math.max(0, (parseInt(item.cantidad_unidad, 10) || 0) - 1);
    } else if ((item.cantidad_unidad || 0) > 0) {
        // Caja cerrada: no se abren cajas para sacar sueltas (el producto no las
        // vende). Se quita la caja completa.
        item.cantidad_unidad--;
    }

    actualizarCarrito();
}

// ===== PAGOS FRACCIONADOS =====
var pagos = [];   // [{ metodo, monto }]

function metodoSeleccionado() {
    return $('input[name="tipoPago"]:checked').val() || 'EFECTIVO';
}

function totalAPagar() {
    var totalTexto = $('#lblTotal').text().replace(/[^0-9.,-]/g, '');
    var normalizado = totalTexto.replace(/\./g, '').replace(',', '.');
    return Math.round((parseFloat(normalizado) || 0) * 100) / 100;
}

function totalPagado() {
    return pagos.reduce(function(s, p) { return s + (parseFloat(p.monto) || 0); }, 0);
}

function redondearDos(n) {
    return Math.round((parseFloat(n) || 0) * 100) / 100;
}

function agregarPago() {
    var monto = redondearDos($('#pagoMonto').val());
    if (monto <= 0) { PNotify.error({ text: 'Escriba el monto del pago' }); return; }

    pagos.push({ metodo: metodoSeleccionado(), monto: monto });
    $('#pagoMonto').val('');
    calcularCambio();
    $('#pagoMonto').focus();
}

function agregarPagoRestante() {
    var falta = totalAPagar() - totalPagado();
    if (falta <= 0) { PNotify.info({ text: 'La venta ya está cubierta' }); return; }

    pagos.push({ metodo: metodoSeleccionado(), monto: Math.round(falta * 100) / 100 });
    $('#pagoMonto').val('');
    calcularCambio();
}

function quitarPago(i) {
    pagos.splice(i, 1);
    calcularCambio();
}

function actualizarBotonesFacturar() {
    var puede = <?= $puedeOperar ? 'true' : 'false' ?>;
    var pagado = redondearDos(totalPagado());
    var listo = puede && carrito.length > 0 && pagado > 0;
    $('#btnFacturar').prop('disabled', !listo);
    $('#btnFacturarFE').prop('disabled', !listo);
}

function calcularCambio() {
    var total = totalAPagar();
    var pagado = redondearDos(totalPagado());
    var falta = redondearDos(total - pagado);
    actualizarBotonesFacturar();

    var html = '';
    $.each(pagos, function(i, p) {
        html += '<div class="d-flex justify-content-between align-items-center border rounded-3 px-2 py-1 mb-1 bg-light">' +
                '<span><span class="badge bg-primary">' + escHtml2(p.metodo) + '</span> <strong>$' + formatoNumero(p.monto) + '</strong></span>' +
                '<button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="quitarPago(' + i + ')" title="Quitar"><i class="fas fa-times"></i></button>' +
                '</div>';
    });
    $('#listaPagos').html(html);

    $('#lblTotalPagar').text('$' + formatoNumero(total));
    $('#lblPagado').text('$' + formatoNumero(pagado));

    if (falta > 0.009 && $('#ventaCredito').is(':checked')) {
        $('#lblFaltaTxt').text('Saldo a crédito');
        $('#lblFalta').removeClass('text-success text-danger').addClass('text-warning').text('$' + formatoNumero(falta));
    } else if (falta > 0.009) {
        $('#lblFaltaTxt').text('Falta');
        $('#lblFalta').removeClass('text-success text-warning').addClass('text-danger').text('$' + formatoNumero(falta));
    } else if (falta < -0.009) {
        $('#lblFaltaTxt').text('Cambio');
        $('#lblFalta').removeClass('text-danger text-warning').addClass('text-success').text('$' + formatoNumero(Math.abs(falta)));
    } else {
        $('#lblFaltaTxt').text('Falta');
        $('#lblFalta').removeClass('text-danger text-warning').addClass('text-success').text('$0');
    }
}

function limpiarPagos() {
    pagos = [];
    $('#pagoMonto').val('');
    calcularCambio();
}

// ===== CLIENTE =====
var clientePOSSeleccionado = false;

// El cliente por defecto viene de la base de datos (vb_clientes), no está fijado en el código.
function esClienteGeneralPOS() {
    return $('#clienteEsGeneral').val() === '1';
}

function cambiarModoCredito() {
    $('#fechaCreditoWrap').toggle($('#ventaCredito').is(':checked'));
    if ($('#ventaCredito').is(':checked')
        && (!clientePOSSeleccionado || esClienteGeneralPOS())) {
        PNotify.info({ text: 'Selecciona un cliente distinto de CLIENTE GENERAL para financiar la venta.' });
    }
    calcularCambio();
}

function cambiarCliente() {
    $('#busquedaCliente').toggle();
    if ($('#busquedaCliente').is(':visible')) $('#buscarClienteSelect').focus();
}

$('#buscarClienteSelect').on('input', function() {
    var texto = $(this).val().trim().toLowerCase();
    $('#selectCliente option').each(function() {
        if (!$(this).val()) {
            $(this).prop('hidden', false);
            return;
        }
        var contenido = ($(this).text() + ' ' + ($(this).data('documento') || '')).toLowerCase();
        $(this).prop('hidden', texto !== '' && contenido.indexOf(texto) === -1);
    });
});

$('#selectCliente').on('change', function() {
    var option = $(this).find('option:selected');
    var id = parseInt($(this).val(), 10);
    if (!id) return;
    seleccionarCliente(
        id,
        option.data('nombre') || '',
        option.data('tipo') || 'CC',
        option.data('documento') || ''
    );
});

function seleccionarCliente(id, nombre, tipoDoc, doc) {
    $('#id_cliente').val(id);
    clientePOSSeleccionado = true;
    $('#clienteEsGeneral').val(nombre.trim().toUpperCase() === 'CLIENTE GENERAL' ? '1' : '0');
    $('#clienteNombre').text(nombre);
    $('#clienteDoc').text(tipoDoc + ': ' + doc);
    $('#busquedaCliente').hide();
    calcularCambio();
    programarRevalidacionDescuento();
}

// ===== VENDEDOR DE LA VENTA =====
// Por defecto la venta queda a nombre del usuario logueado (caja).
// Opcionalmente se puede asignar a un vendedor registrado.
var usuarioCajaNombre = <?= json_encode($usuarioNombre ?? 'Usuario') ?>;
function toggleVendedorVenta() {
    // Si ya está abierto, cerrar
    if ($('#panelVendedorVenta').is(':visible')) {
        $('#panelVendedorVenta').hide();
        return;
    }

    // Sincronizar el modo con el vendedor asignado actualmente
    var asignado = parseInt($('#id_vendedor_registrado').val()) > 0;
    var modo = asignado ? 'REGISTRADO' : 'MISMO';

    $('input[name="tipoVendedor"][value="' + modo + '"]')
        .prop('checked', true)
        .closest('label').addClass('active')
        .siblings().removeClass('active');

    $('#busquedaVendedor').toggle(asignado);
    $('#panelVendedorVenta').show();

    if (asignado) {
        $('#buscarVendedorSelect').focus();
    }
}

function cambiarTipoVendedor(el) {
    $(el).closest('label').addClass('active').siblings().removeClass('active');

    if ($(el).val() === 'REGISTRADO') {
        $('#busquedaVendedor').show();
        $('#buscarVendedorSelect').focus();
    } else {
        $('#busquedaVendedor').hide();
        resetVendedorVenta();
    }
}

$('#buscarVendedorSelect').on('input', function() {
    var texto = $(this).val().trim().toLowerCase();
    $('#selectVendedor option').each(function() {
        if (!$(this).val()) {
            $(this).prop('hidden', false);
            return;
        }
        var contenido = (
            $(this).text() + ' ' +
            ($(this).data('codigo') || '') + ' ' +
            ($(this).data('cedula') || '')
        ).toLowerCase();
        $(this).prop('hidden', texto !== '' && contenido.indexOf(texto) === -1);
    });
});

function resetVendedorVenta() {
    $('#id_vendedor_registrado').val('');
    $('#vendedorNombre').text('Yo mismo (' + usuarioCajaNombre + ')');
    $('#vendedorDetalle').text('Venta a nombre del usuario en caja');
    $('#vendedorInfo').removeClass('border border-primary');
}

$('#selectVendedor').on('change', function() {
    var option = $(this).find('option:selected');
    var id = parseInt($(this).val(), 10);
    if (!id) return;
    seleccionarVendedor(
        id,
        option.data('nombre') || '',
        option.data('codigo') || '',
        option.data('cedula') || '',
        parseFloat(option.data('comision')) || 0
    );
});

function seleccionarVendedor(id, nombre, codigo, cedula, comision) {
    $('#id_vendedor_registrado').val(id);
    $('#vendedorNombre').text(nombre);
    $('#vendedorDetalle').text(codigo + (cedula ? ' A· CC: ' + cedula : '') + ' A· Comisión ' + comision + '%');
    $('#vendedorInfo').addClass('border border-primary');
    $('#busquedaVendedor').hide();
    $('#panelVendedorVenta').hide();
    PNotify.success({ text: 'Venta asignada a ' + nombre });
}

// ===== DESCUENTO (admin) =====
var descuentoVisible = false;
function toggleDescuento() {
    if (descuentosAplicados.length) {
        PNotify.error({ text: 'Ya hay un descuento por código aplicado. Quítalo antes de usar un descuento manual.' });
        return;
    }
    descuentoVisible = !descuentoVisible;
    $('#descuentoInput').toggle();
    if (!descuentoVisible) { $('#descuentoValor').val(0); actualizarCarrito(); }
}

$(document).on('change', '#descuentoValor', function() { actualizarCarrito(); });
$(document).on('keyup', '#descuentoValor', function() { actualizarCarrito(); });

// ===== DESCUENTOS POR CÓDIGO CONFIGURADOS =====
// Se pueden aplicar varios códigos en la misma venta (uno por producto o grupo de
// productos). Cada uno queda en la lista con su base y su monto; al facturar se
// envían todos al servidor, que recalcula y guarda cada uno para trazabilidad.
var descuentosAplicados = [];
// Producto seleccionado para aplicar el código (null = todos los del carrito).
var productoDescuentoSeleccionado = null;

function descuentoAplicado() {
    return descuentosAplicados.length ? descuentosAplicados[descuentosAplicados.length - 1] : { codigo: '', nombre: '', monto: 0, id_descuento: null };
}

function descuentoVigenteHay() {
    return $('#descuentoCodigoWrap').is(':visible');
}

function cargarDescuentosVigentes() {
    // El campo de código siempre está visible en facturación: el cajero puede
    // escribir un código aunque no haya descuentos vigentes ahora mismo (el
    // servidor valida activo, fecha, hora, cliente y productos al aplicarlo).
    $('#descuentoCodigoWrap').show();
    $.getJSON(BASE_URL + '/descuentos/vigentes', function(r) {
        if (!(r.success && r.data && r.data.length)) {
            if (descuentosAplicados.length) { limpiarDescuentoAplicado(); }
        }
    });
}

function productosParaDescuento() {
    var lista = [];
    $.each(carrito, function(i, p) {
        var sub = subtotalLinea(p);
        if (sub > 0) lista.push({ id_producto: p.id_producto, subtotal: sub });
    });
    return lista;
}

function pintarDescuentosAplicados() {
    var html = '';
    $.each(descuentosAplicados, function(i, da) {
        html += '<div class="d-flex justify-content-between align-items-center border rounded-3 px-2 py-1 mb-1 bg-light small">' +
            '<span><span class="badge bg-danger bg-opacity-75">' + escHtml2(da.codigo) + '</span> ' +
            escHtml2(da.nombre) + ' · -$' + formatoNumero(da.monto) + '</span>' +
            '<button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="quitarDescuentoAplicado(' + i + ')" title="Quitar"><i class="fas fa-times"></i></button>' +
            '</div>';
    });
    $('#listaDescuentosAplicados').html(html);
    $('#descuentoCodigo').val('').prop('readonly', false).removeClass('bg-light');
    $('#descuentoCodigo').attr('placeholder', descuentosAplicados.length ? 'Otro código (opcional)' : 'Ingresa el código');
}

var validandoDescuento = false;
function aplicarCodigoDescuento() {
    if (validandoDescuento) return;
    var codigo = ($('#descuentoCodigo').val() || '').trim().toUpperCase();
    if (codigo === '') { PNotify.error({ text: 'Ingresa un código de descuento' }); return; }
    if (!carrito.length) { PNotify.error({ text: 'Agrega productos al carrito antes de aplicar el descuento' }); return; }
    if (redondearDos($('#descuentoValor').val()) > 0) {
        PNotify.error({ text: 'Ya hay un descuento manual aplicado. Quítalo antes de usar un código de descuento.' });
        return;
    }
    var yaAplicado = false;
    $.each(descuentosAplicados, function(i, da) { if (da.codigo === codigo) yaAplicado = true; });
    if (yaAplicado) { PNotify.error({ text: 'Ese código ya está aplicado en esta venta.' }); return; }

    // El producto al que se le aplica: el seleccionado en el carrito, o todos si no hay selección.
    var productos = productosParaDescuento();
    if (productoDescuentoSeleccionado) {
        productos = $.grep(productos, function(p) { return p.id_producto === productoDescuentoSeleccionado; });
    }

    validandoDescuento = true;
    $('#btnAplicarDescuento').prop('disabled', true);
    var payload = {
        codigo: codigo,
        id_cliente: parseInt($('#id_cliente').val(), 10) || 0,
        productos: productos
    };
    $.ajax({
        url: BASE_URL + '/descuentos/validar',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify(payload),
        success: function(r) {
            if (!r.success) { PNotify.error({ text: r.message || 'Código no válido' }); return; }
            var d = r.data || {};
            if (!d.valido) {
                $('#descuentoCodigoMsg').html('<span class="text-danger"><i class="fas fa-times-circle me-1"></i>' + escHtml2(d.mensaje || 'Código no válido') + '</span>');
                PNotify.error({ text: d.mensaje || 'Código no válido' });
                return;
            }
            descuentosAplicados.push({
                codigo: d.descuento.codigo,
                nombre: d.descuento.nombre,
                tipo: d.descuento.tipo,
                valor: parseFloat(d.descuento.valor) || 0,
                monto: parseFloat(d.monto) || 0,
                base: parseFloat(d.base) || 0,
                id_descuento: d.descuento.id_descuento,
                aplica: d.aplica || [],
                productos: productos
            });
            $('#descuentoCodigoMsg').html('<span class="text-success"><i class="fas fa-check-circle me-1"></i>' + escHtml2(d.descuento.nombre) + ' · -$' + formatoNumero(parseFloat(d.monto) || 0) + '</span>');
            $('#descuentoCodigo').val('');
            pintarDescuentosAplicados();
            actualizarCarrito();
        },
        error: function(xhr) {
            PNotify.error({ text: (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo validar el descuento' });
        },
        complete: function() {
            validandoDescuento = false;
            $('#btnAplicarDescuento').prop('disabled', false);
        }
    });
}

function limpiarDescuentoAplicado() {
    descuentosAplicados = [];
    $('#descuentoCodigo').val('').prop('readonly', false).removeClass('bg-light');
    $('#descuentoCodigoMsg').html('');
    $('#btnQuitarDescuento').hide();
    pintarDescuentosAplicados();
}

function quitarDescuentoCodigo() {
    limpiarDescuentoAplicado();
    actualizarCarrito();
}

// Marca el producto al que se le aplicará el código de descuento (solo uno).
function seleccionarProductoDescuento(idProducto, marcado) {
    productoDescuentoSeleccionado = marcado ? idProducto : null;
    if (marcado) {
        $('.chk-desc-prod').each(function() {
            if (parseInt($(this).val(), 10) !== idProducto) { $(this).prop('checked', false); }
        });
    }
}

function quitarDescuentoAplicado(i) {
    descuentosAplicados.splice(i, 1);
    pintarDescuentosAplicados();
    actualizarCarrito();
}

// Si el usuario edita el código después de aplicarlo, el descuento deja de estar
// aplicado hasta que pulse Aplicar de nuevo.
function descuentoCodigoEditado() {
    if (!descuentosAplicados.length) return;
    descuentosAplicados = [];
    $('#descuentoCodigo').prop('readonly', false).removeClass('bg-light');
    $('#descuentoCodigoMsg').html('<span class="text-warning"><i class="fas fa-exclamation-triangle me-1"></i>El código cambió. Pulsa Aplicar para recalcular el descuento.</span>');
    $('#btnQuitarDescuento').hide();
    pintarDescuentosAplicados();
    actualizarCarrito();
}

// El descuento por código solo se valida al pulsar "Aplicar" (o Enter).
// Si cambia el carrito o el cliente, se quitan los descuentos aplicados para que
// el usuario los vuelva a aplicar (no se llama al servidor solo).
function programarRevalidacionDescuento() {
    if (!descuentosAplicados.length) return;
    descuentosAplicados = [];
    $('#descuentoCodigo').val('').prop('readonly', false).removeClass('bg-light');
    $('#descuentoCodigoMsg').html('<span class="text-warning"><i class="fas fa-exclamation-triangle me-1"></i>El carrito o el cliente cambió. Pulsa Aplicar para recalcular el descuento.</span>');
    $('#btnQuitarDescuento').hide();
    pintarDescuentosAplicados();
}

$(document).on('keydown', '#descuentoCodigo', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); aplicarCodigoDescuento(); }
});

$(function() {
    cargarDescuentosVigentes();
    setInterval(function() {
        if (carrito.length === 0) { cargarDescuentosVigentes(); }
    }, 120000);
});
// ===== FACTURAR =====
function facturar(tipo) {
    if (!<?= $puedeOperar ? 'true' : 'false' ?>) {
        PNotify.error({ text: '<?= $mensajeBloqueo ?>' });
        return;
    }
    if (carrito.length === 0) { PNotify.error({ text: 'Carrito vacío' }); return; }

    // Validar stock de todos los productos antes de enviar
    for (var i = 0; i < carrito.length; i++) {
        var p = carrito[i];
        var maxStock = parseInt(p.stock_maximo, 10) || 0;
        var esDecimal = p.tipo_venta === 'FRACCION_DECIMAL';
        var unidades = unidadesInternasLinea(p);

        if (unidades <= 0) {
            PNotify.error({ text: 'Indique la cantidad a vender de ' + p.descripcion });
            return;
        }
        if (maxStock > 0 && unidades > maxStock) {
            PNotify.error({ text: 'Stock insuficiente de ' + p.descripcion + '. Disponible: ' + maxStock + (esDecimal ? ' ' + (p.unidad_medida || 'unidades') : ' unidades internas') });
            return;
        }
    }
    var detalles = [];
    $.each(carrito, function(i, p) {
        var det = {
            id_producto: p.id_producto,
            descripcion: p.descripcion,
            cantidad_unidad: p.cantidad_unidad || 0,
            cantidad_fraccion: p.cantidad_fraccion || 0,
            cantidad_intermedia: p.cantidad_intermedia || 0,
            precio_unitario: p.precio_unitario,
            iva: p.iva,
            fraccion: p.fraccion
        };
        if (p.tipo_venta === 'FRACCION_DECIMAL') {
            det.cantidad_decimal = parseFloat(p.cantidad_decimal) || 0;
            det.cantidad_unidad = 0;
            det.cantidad_fraccion = 0;
            det.cantidad_intermedia = 0;
        }
        detalles.push(det);
    });

    var totalPagar = totalAPagar();
    var ventaCredito = $('#ventaCredito').is(':checked');

    if (ventaCredito && (!clientePOSSeleccionado || esClienteGeneralPOS())) {
        PNotify.error({ text: 'Selecciona un cliente activo distinto de CLIENTE GENERAL para vender a crédito.' });
        return;
    }

    if (totalPagado() <= 0) {
        PNotify.error({ text: 'Ingresa el pago recibido antes de facturar' });
        return;
    }

    if (!ventaCredito && totalPagado() + 0.009 < totalPagar) {
        PNotify.error({ text: 'Faltan $' + formatoNumero(totalPagar - totalPagado()) + ' por cubrir' });
        return;
    }

    // Descuentos por código aplicados: se envían TODOS al servidor, cada uno con
    // los productos a los que aplica. El servidor recalcula y guarda cada uno.
    var descuentoVenta = redondearDos(descuentosAplicados.length
        ? descuentosAplicados.reduce(function(s, da) { return s + (parseFloat(da.monto) || 0); }, 0)
        : (<?= ($puedeDescuento ?? false) ? 'true' : 'false' ?> ? redondearDos($('#descuentoValor').val()) : 0));
    if (descuentosAplicados.length) {
        var sumaDesc = 0;
        $.each(productosParaDescuento(), function(i, p) { sumaDesc += p.subtotal; });
        if (sumaDesc <= 0) { PNotify.error({ text: 'El descuento aplicado ya no es válido para este carrito' }); return; }
    }
    var descuentosParaEnviar = [];
    $.each(descuentosAplicados, function(k, da) {
        descuentosParaEnviar.push({
            codigo: da.codigo,
            productos: da.productos || productosParaDescuento()
        });
    });
    // El total a pagar y los pagos ya se mantienen al día en actualizarCarrito():
    // si el cliente pagó el total sin descuento, los pagos se ajustan al total
    // con descuento y el sobrante queda como cambio.
    totalPagar = totalAPagar();
    if (!ventaCredito && totalPagado() + 0.009 < totalPagar) {
        PNotify.error({ text: 'Faltan $' + formatoNumero(totalPagar - totalPagado()) + ' por cubrir' });
        return;
    }

    var data = {
        id_cliente: parseInt($('#id_cliente').val(), 10) || 0,
        tipo_pago: ventaCredito ? 'CREDITO' : metodoSeleccionado(),
        venta_credito: ventaCredito,
        fecha_vencimiento: ventaCredito ? ($('#fechaVencimientoCredito').val() || null) : null,
        pagos: pagos,
        pago_recibido: totalPagado(),
        descuento: descuentosAplicados.length ? 0 : descuentoVenta,
        descuento_codigo: descuentosAplicados.length ? descuentosAplicados[0].codigo : null,
        descuentos_codigos: descuentosParaEnviar,
        tipo: tipo,
        id_vendedor_registrado: parseInt($('#id_vendedor_registrado').val()) || null,
        detalles: detalles
    };
    var btn = tipo === 'ELECTRONICA' ? '#btnFacturarFE' : '#btnFacturar';
    $(btn).prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Procesando...');

    $.ajax({
        url: BASE_URL+'/facturacion/guardar',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify(data),
        success: function(r) {
            if (r.success) {
                var idFactura = r.data.id_factura;
                PNotify.success({ text: 'Factura #' + r.data.codigo + ' creada' });
                $('#descuentoValor').val(0);
                limpiarDescuentoAplicado();

                // Si es FE, enviar a DIAN
                if (tipo === 'ELECTRONICA' && r.data.fe_pendiente) {
                    enviarFE(idFactura, r.data.codigo);
                } else {
                    // El primer comprobante es el original; las consultas posteriores generan copias.
                    window.open(r.data.comprobante_original || (BASE_URL+'/facturacion/original/' + idFactura), '_blank');
                }

                // Limpiar carrito y recargar productos
                carrito = [];
                idCounter = 0;
                actualizarCarrito();
                resetVendedorVenta();
                $('#ventaCredito').prop('checked', false);
                $('#fechaVencimientoCredito').val('');
                $('#fechaCreditoWrap').hide();
                limpiarPagos();
                cargarProductosPos();
                $('#buscarProducto').focus();
            } else {
                PNotify.error({ text: r.message });
            }
            $(btn).prop('disabled', false).html('<i class="fas fa-receipt me-2"></i>Facturar (F2)');
        },
        error: function(xhr) {
            var msg = xhr.responseJSON?.message || 'Error al crear factura';
            PNotify.error({ text: msg });
            $(btn).prop('disabled', false).html('<i class="fas fa-receipt me-2"></i>Facturar (F2)');
        }
    });
}

// ===== ENVÍO A DIAN (Factura Electrónica) =====
function enviarFE(idFactura, codigo) {
    PNotify.info({ text: 'Enviando factura #' + codigo + ' a la DIAN...', hide: false });

    $.ajax({
        url: BASE_URL+'/api/facturacion-electronica/enviar',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify({ id_factura: idFactura }),
        success: function(r) {
            if (r.success) {
                PNotify.success({ 
                    text: 'âœ… Factura Electrónica #' + codigo + ' emitida exitosamente' + (r.data?.cufe ? ' - CUFE generado' : '')
                });
                var params = '?factura=' + idFactura;
                if (r.data?.cufe) params += '&cufe=' + encodeURIComponent(r.data.cufe);
                if (r.data?.qr) params += '&qr=' + encodeURIComponent(r.data.qr);
                window.open(r.data?.comprobante_original || (BASE_URL+'/facturacion/original/' + idFactura), '_blank');
            } else {
                PNotify.error({ 
                    text: 'âŒ ' + (r.message || 'Error al emitir factura Electrónica'),
                    hide: false
                });
            }
        },
        error: function() {
            PNotify.error({ text: 'Error de conexión con la DIAN', hide: false });
        }
    });
}

// ===== TECLAS RÁPIDAS =====
$(document).on('keydown', function(e) {
    if (e.key === 'F1') { e.preventDefault(); $('#buscarProducto').focus().select(); }
    if (e.key === 'F2') { e.preventDefault(); facturar('NORMAL'); }
    if (e.key === 'F3') { e.preventDefault(); facturar('ELECTRONICA'); }
    if (e.key === 'F4') { e.preventDefault(); $('#pagoMonto').focus().select(); }
    if (e.key === 'Escape') { carrito = []; actualizarCarrito(); }
    if (e.key === 'F8') { cambiarCliente(); }
    if (e.key === 'F9') { e.preventDefault(); toggleVendedorVenta(); }
});

// Recargar productos después de facturar
function recargarVista() {
    cargarProductosPos();
    $('#buscarProducto').focus();
}

// Al inicio, cargar productos y enfocar búsqueda
$(function() {
    cargarProductosPos();
    $('#buscarProducto').focus();
    $.getJSON(BASE_URL + '/api/dashboard/resumen').done(function(r) {
        if (r.success && r.data && r.data.turno_abierto) {
            $('#efectivoTurnoPos').text('$' + formatoNumero(r.data.efectivo_esperado));
        }
    });
});

// Si el cajero está bloqueado por falta de turno, consulta el estado periódicamente:
// el turno configurado se abre solo al llegar su hora y la página se recarga para operar.
if ($('#turnoBloqueo').length && ['SIN_TURNO', 'FUERA_DE_HORARIO', 'TURNO_VENCIDO'].indexOf($('#turnoBloqueo').data('estado')) !== -1) {
    var verificandoTurno = false;
    setInterval(function() {
        if (verificandoTurno || document.hidden) return;
        verificandoTurno = true;
        $.getJSON(BASE_URL + '/facturacion/turno/estado')
            .done(function(r) {
                if (r.success && r.data && r.data.turno && (r.data.estado === 'ACTIVO' || r.data.estado === 'PAUSADO' || r.data.estado === 'FUERA_DE_HORARIO' || r.data.estado === 'TURNO_VENCIDO')) {
                    window.location.reload();
                }
            })
            .always(function() { verificandoTurno = false; });
    }, 30000);
}

// Evitar submit con Enter en el input de búsqueda que agregue producto
$('#buscarProducto').on('keydown', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        var q = $(this).val().trim();
        if (q.length > 0) {
            // Forzar búsqueda y seleccionar primer resultado
            $('#resultadosBusqueda button:first').click();
        }
    }
});
</script>

<style>
#tbodyCarrito input[type="number"] {
    text-align: center;
    min-width: 60px;
}
.list-group-item:hover {
    background-color: #f0f0ff;
}
#buscarProducto:focus {
    box-shadow: 0 0 0 3px rgba(118,75,162,0.25);
    border-color: #764ba2;
}
/* Los botones +, - y × siempre en una sola línea, alineados a la izquierda y
   en el mismo orden, sin importar el producto ni su forma de venta. */
#tablaCarrito th.col-opciones,
#tablaCarrito td.opciones-carrito {
    width: 130px;
    min-width: 130px;
    padding-left: 0.5rem;
    padding-right: 0.5rem;
    white-space: nowrap;
    text-align: left;
    vertical-align: middle;
}
#tablaCarrito td.opciones-carrito > div {
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
    justify-content: flex-start;
    gap: 0.25rem;
    min-width: 106px;
}
#tablaCarrito td.opciones-carrito .btn {
    flex: 0 0 30px;
    width: 30px;
    height: 30px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
}
/* Cuando el producto no permite unidades sueltas, el botón se oculta pero
   conserva su espacio para que los demás botones no se muevan. */
#tablaCarrito td.opciones-carrito .btn-opcion-oculta {
    visibility: hidden;
    pointer-events: none;
}
/* Las columnas de nivel solo ocupan espacio cuando el producto realmente
   usa ese nivel (se marcan con .nivel-visible). Se ocultan con visibility
   (no con display:none) para que la celda siga existiendo en la fila y el
   resto de columnas no se corra: IVA queda siempre bajo IVA, Total bajo
   Total y los botones siempre en la columna Opciones. */
#tablaCarrito td.col-intermedia:not(.nivel-visible),
#tablaCarrito td.col-unidad:not(.nivel-visible) {
    visibility: hidden;
    padding-left: 0;
    padding-right: 0;
}
#tablaCarrito td.col-intermedia:not(.nivel-visible) > *,
#tablaCarrito td.col-unidad:not(.nivel-visible) > * {
    display: none;
}
</style>
