<div class="row">
    <div class="col-12">
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h4 class="fw-bold mb-1"><i class="fas fa-file-invoice text-primary me-2"></i>Historial de Facturas</h4>
                <p class="text-muted mb-0" id="historialSubtitulo"><?= \SIG\Middleware\RoleMiddleware::isCajero() ? 'Solo consulta de tus facturas. Las reimpresiones son copias.' : 'Consulta y gestiÃƒÂ³n de todas las facturas' ?></p>
            </div>
            <div class="d-flex gap-2">
                <?php if (\SIG\Middleware\RoleMiddleware::hasPermission('reportes.exportar')): ?>
                <a href="<?= $basePath ?>/exportar/csv?sql=<?= urlencode('SELECT f.codigo AS Codigo, f.fecha AS Fecha, c.nombre AS Cliente, f.tipo AS Tipo, f.tipo_pago AS Pago, f.total AS Total, f.estado AS Estado, f.cufe AS CUFE FROM vb_facturas f LEFT JOIN vb_clientes c ON f.id_cliente=c.id_cliente ORDER BY f.id_factura DESC') ?>&nombre=facturas&titulo=Facturas" class="btn btn-outline-success btn-sm rounded-pill"><i class="fas fa-file-excel me-1"></i>Excel</a>
                <a href="<?= $basePath ?>/exportar/pdf?sql=<?= urlencode('SELECT f.codigo AS Codigo, f.fecha AS Fecha, c.nombre AS Cliente, f.tipo AS Tipo, f.tipo_pago AS Pago, f.total AS Total, f.estado AS Estado FROM vb_facturas f LEFT JOIN vb_clientes c ON f.id_cliente=c.id_cliente ORDER BY f.id_factura DESC LIMIT 2000') ?>&nombre=facturas&titulo=Facturas" class="btn btn-outline-danger btn-sm rounded-pill"><i class="fas fa-file-pdf me-1"></i>PDF</a>
                <?php endif; ?>
                <a href="<?= $basePath ?>/facturacion" class="btn btn-primary rounded-pill px-3"><i class="fas fa-plus me-1"></i>Nueva Factura</a>
            </div>
        </div>
    </div>
</div>

<!-- Filtros -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Tipo</label>
                <select class="form-select form-select-sm" id="filtroTipo">
                    <option value="">Todas</option>
                    <option value="NORMAL">Normales</option>
                    <option value="ELECTRONICA">ElectrÃƒÂ³nicas</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Pago</label>
                <select class="form-select form-select-sm" id="filtroPago">
                    <option value="">Todos</option>
                    <option value="EFECTIVO">Efectivo</option>
                    <option value="NEQUI">Nequi</option>
                    <option value="DAVIPLATA">Daviplata</option>
                    <option value="ADDI">ADDI</option>
                    <option value="TRANSFERENCIA">Transferencia</option>
                    <option value="OTROS">Otros</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Estado</label>
                <select class="form-select form-select-sm" id="filtroEstado">
                    <option value="">Todas</option>
                    <option value="ACTIVA">Activas</option>
                    <option value="ANULADA">Anuladas</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Fecha Inicio</label>
                <input type="date" class="form-control form-control-sm" id="filtroFechaIni" value="<?= date('Y-m-01') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Fecha Fin</label>
                <input type="date" class="form-control form-control-sm" id="filtroFechaFin" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button class="btn btn-primary btn-sm w-100" onclick="cargarFacturas()"><i class="fas fa-search me-1"></i>Filtrar</button>
                <button class="btn btn-outline-secondary btn-sm" onclick="limpiarFiltros()"><i class="fas fa-undo"></i></button>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Registros por pÃƒÂ¡gina</label>
                <select class="form-select form-select-sm" id="perPageFact">
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>
        <div class="row g-2 mt-2">
            <div class="col-md-3">
                <select class="form-select form-select-sm" id="filtroEstadoPago">
                    <option value="">Todos los estados de pago</option>
                    <option value="PENDIENTE">Pendiente</option>
                    <option value="PAGADA">Pagada</option>
                    <option value="EN MORA">En mora</option>
                </select>
            </div>
            <div class="col-md-4">
                <input type="text" class="form-control form-control-sm" id="filtroSearch" placeholder="Buscar por cÃƒÂ³digo, cliente o documento...">
            </div>
            <div class="col-md-2">
                <input type="number" class="form-control form-control-sm" id="filtroCodigo" placeholder="CÃƒÂ³digo exacto">
            </div>
            <div class="col-md-2">
                <select class="form-select form-select-sm" id="filtroCaja">
                    <option value="">Cajas activas</option>
                </select>
            </div>
            <div class="col-md-2">
                <input type="text" class="form-control form-control-sm" id="filtroTurnoCodigo" placeholder="CÃƒÂ³digo de turno" autocomplete="off">
            </div>
        </div>
    </div>
</div>

<!-- Resumen -->
<div class="row g-2 mb-4" id="resumenFacturas">
    <div class="col-md-2 col-4">
        <div class="card border-0 shadow-sm text-center p-2"><small class="text-muted">Total</small><strong id="resTotal">$0</strong></div>
    </div>
    <div class="col-md-2 col-4">
        <div class="card border-0 shadow-sm text-center p-2"><small class="text-muted">Facturas</small><strong id="resCantidad">0</strong></div>
    </div>
    <?php if (\SIG\Middleware\RoleMiddleware::hasPermission('facturacion.ver_ganancia')): ?>
    <div class="col-md-2 col-4">
        <div class="card border-0 shadow-sm text-center p-2"><small class="text-muted">ElectrÃƒÂ³nicas</small><strong id="resFE">0</strong></div>
    </div>
    <?php endif; ?>
    <div class="col-md-2 col-4">
        <div class="card border-0 shadow-sm text-center p-2"><small class="text-muted">Efectivo</small><strong id="resEfectivo">$0</strong></div>
    </div>
    <?php if (\SIG\Middleware\RoleMiddleware::hasPermission('facturacion.ver_ganancia')): ?>
    <?php if (\SIG\Middleware\RoleMiddleware::hasPermission('facturacion.ver_ganancia')): ?>
    <div class="col-md-2 col-4">
        <div class="card border-0 shadow-sm text-center p-2"><small class="text-muted">Ganancia</small><strong id="resGanancia" class="text-success">$0</strong></div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
    <div class="col-md-2 col-4">
        <div class="card border-0 shadow-sm text-center p-2"><small class="text-muted">Anuladas</small><strong id="resAnuladas" class="text-danger">0</strong></div>
    </div>
</div>

<!-- Tabla -->
<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="tablaFacturas">
                <thead class="table-light">
                    <tr>
                        <th>#</th><th>Fecha</th><th>Cliente</th><th>Vendedor</th><th>Tipo</th><th>Pago</th>
                        <th>Estado de pago</th><th>Vencimiento</th><th>Total</th><th>Estado</th><?php if (\SIG\Middleware\RoleMiddleware::hasPermission('facturacion.ver_ganancia')): ?><th>CUFE</th><?php endif; ?><th style="width:110px">Acciones</th>
                    </tr>
                </thead>
                <tbody id="tbodyFacturas">
                    <tr><td colspan="<?= \SIG\Middleware\RoleMiddleware::hasPermission('facturacion.ver_ganancia') ? 12 : 11 ?>" class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x d-block mb-3"></i>Cargando...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
<div class="d-flex justify-content-between align-items-center mt-3">
    <small class="text-muted" id="infoPagFact"></small>
    <nav><ul class="pagination pagination-sm mb-0" id="pagFact"></ul></nav>
</div>

<!-- Modal Detalle -->
<div class="modal fade" id="modalDetalle" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold"><i class="fas fa-file-invoice me-2"></i>Detalle de Factura</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="detalleBody">
                <div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x"></i></div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-outline-dark" id="btnImprimirFactura" onclick="imprimirFacturaActual()">
                    <i class="fas fa-print me-1"></i>Imprimir
                </button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<?php if (\SIG\Middleware\RoleMiddleware::hasPermission('devoluciones.gestion')): ?>
<!-- Modal DevoluciÃƒÂ³n -->
<div class="modal fade" id="modalDevolucion" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title fw-bold text-dark"><i class="fas fa-undo-alt me-2"></i>Procesar DevoluciÃƒÂ³n</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="detalleDevolucion">
                <div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x"></i>Cargando factura...</div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-warning px-4" id="btnProcesarDev" onclick="procesarDevolucion()">
                    <i class="fas fa-check me-2"></i>Procesar DevoluciÃƒÂ³n
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
const puedeDevolverFacturas = <?= \SIG\Middleware\RoleMiddleware::hasPermission('devoluciones.gestion') ? 'true' : 'false' ?>;
const puedeAnularFacturas = <?= \SIG\Middleware\RoleMiddleware::hasPermission('facturacion.anular') ? 'true' : 'false' ?>;
const puedeVerGananciaFacturas = <?= \SIG\Middleware\RoleMiddleware::hasPermission('facturacion.ver_ganancia') ? 'true' : 'false' ?>;
let pf = 1;
let perPageFact = 25;

// Funciones helper
function formatoNumero(n) { return (Math.round((parseFloat(n) || 0) * 100) / 100).toLocaleString('es-CO', {minimumFractionDigits:1, maximumFractionDigits:1}); }
function escHtml(s) { if (!s) return ''; return $('<div>').text(s).html(); }

function getFiltros() {
    return {
        page: pf,
        perPage: $('#perPageFact').val() || 25,
        search: $('#filtroSearch').val(),
        tipo: $('#filtroTipo').val(),
        tipo_pago: $('#filtroPago').val(),
        estado: $('#filtroEstado').val(),
        estado_pago: $('#filtroEstadoPago').val(),
        fecha_ini: $('#filtroFechaIni').val(),
        fecha_fin: $('#filtroFechaFin').val(),
        codigo: $('#filtroCodigo').val(),
        id_caja: $('#filtroCaja').val(),
        id_turno_codigo: ($('#filtroTurnoCodigo').val() || '').trim().toUpperCase(),
    };
}

// Opciones del filtro de caja: usuarios con rol de caja (tipo = 1).
function cargarOpcionesFiltros() {
    $.getJSON('<?= $basePath ?>/facturacion/filtros', function(r) {
        if (!r.success || !r.data) return;
        var cajas = r.data.cajas || [];
        var htmlCaja = '<option value="">Todas las cajas</option>';
        $.each(cajas, function(i, c) {
            htmlCaja += '<option value="' + c.id_usuario + '">' + escHtml(c.etiqueta) + '</option>';
        });
        $('#filtroCaja').html(htmlCaja);
    });
}

function cargarFacturas(resetPage) {
    if (resetPage !== false) pf = 1;
    perPageFact = parseInt($('#perPageFact').val(), 10) || 25;
    var f = getFiltros();
    $('#tbodyFacturas').html('<tr><td colspan="' + (puedeVerGananciaFacturas ? 12 : 11) + '" class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x d-block mb-3"></i>Cargando...</td></tr>');
    $('#modalDetalle').off('hidden.bs.modal.historial').on('hidden.bs.modal.historial', function() { facturaDetalleActual = 0; });
    $('#modalDetalle').off('hidden.bs.modal.historial').on('hidden.bs.modal.historial', function() { facturaDetalleActual = 0; });

    $.getJSON('<?= $basePath ?>/facturacion/listar', f, function(r) {
        if (!r.success) return;
        var d = r.data, html = '';
        var total = 0, cantFE = 0, totalEf = 0, ganancia = 0, anuladas = 0;

        if (!d.data.length) {
            html = '<tr><td colspan="' + (puedeVerGananciaFacturas ? 12 : 11) + '" class="text-center text-muted py-5"><i class="fas fa-inbox fa-2x d-block mb-2"></i>No hay facturas</td></tr>';
        } else {
            $.each(d.data, function(i, fac) {
                total += parseFloat(fac.total) || 0;
                ganancia += parseFloat(fac.ganancia) || 0;
                if (fac.tipo === 'ELECTRONICA') cantFE++;
                if (fac.tipo_pago === 'EFECTIVO') totalEf += parseFloat(fac.total) || 0;
                if (fac.estado === 'ANULADA') anuladas++;

                var tipoBadge = fac.tipo === 'ELECTRONICA' ? 'bg-info' : 'bg-secondary';
                var tieneDev = parseInt(fac.tiene_devoluciones) > 0;
                var estBadge, estLabel;
                if (fac.estado === 'ACTIVA' && tieneDev) {
                    estBadge = 'bg-warning text-dark';
                    estLabel = 'PARCIAL';
                } else if (fac.estado === 'ACTIVA') {
                    estBadge = 'bg-success';
                    estLabel = 'ACTIVA';
                } else if (tieneDev) {
                    estBadge = 'bg-warning text-dark';
                    estLabel = 'DEVUELTA';
                } else {
                    estBadge = 'bg-danger';
                    estLabel = 'ANULADA';
                }
                var cufe = fac.cufe ? '<small title="' + escHtml(fac.cufe) + '">' + fac.cufe.substring(0, 10) + '...</small>' : '-';
                var estadoPago = fac.estado_pago || 'PENDIENTE';
                var estadoPagoClase = estadoPago === 'PAGADA' ? 'bg-success'
                    : (estadoPago === 'EN MORA' ? 'bg-danger'
                        : (estadoPago === 'ANULADA' ? 'bg-secondary' : 'bg-warning text-dark'));

                html += '<tr class="' + (fac.estado === 'ANULADA' || tieneDev ? 'text-muted' : '') + '">' +
                    '<td class="fw-bold">' + (fac.codigo||'') + '</td>' +
                    '<td><small>' + fac.fecha + '<br>' + (fac.hora ? fac.hora.substring(0,5) : '') + '</small></td>' +
                    '<td><small>' + escHtml(fac.cliente_nombre || '') + '</small></td>' +
                    '<td><small>' + escHtml(fac.vendedor_nombre || '-') +
                        (parseInt(fac.vendedor_es_registrado) === 1 && fac.vendedor_codigo ? '<br><span class="badge bg-light text-dark" style="font-size:9px">' + escHtml(fac.vendedor_codigo) + '</span>' : '') +
                        '</small></td>' +
                    '<td><span class="badge ' + tipoBadge + '" style="font-size:10px">' + fac.tipo + '</span></td>' +
                    '<td><small>' + fac.tipo_pago + '</small></td>' +
                    '<td><span class="badge ' + estadoPagoClase + '" style="font-size:10px">' + estadoPago + '</span></td>' +
                    '<td><small>' + (fac.fecha_vencimiento || '-') + '</small></td>' +
                    '<td class="fw-bold">$' + formatoNumero(fac.total) + '</td>' +
                    '<td><span class="badge ' + estBadge + '" style="font-size:10px">' + estLabel + '</span></td>' +
                    (puedeVerGananciaFacturas ? '<td>' + cufe + '</td>' : '') +
                    '<td class="text-nowrap">' +
                        '<button class="btn btn-sm btn-outline-info me-1" onclick="verDetalle(' + fac.id_factura + ')" title="Ver detalle"><i class="fas fa-eye"></i></button>' +
                        '<button class="btn btn-sm btn-outline-secondary me-1" onclick="imprimirFactura(' + fac.id_factura + ')" title="Imprimir copia"><i class="fas fa-print"></i></button>' +
                        (puedeDevolverFacturas && fac.estado === 'ACTIVA' && fac.tipo !== 'ELECTRONICA' ? '<button class="btn btn-sm btn-outline-warning me-1" onclick="abrirDevolucion(' + fac.id_factura + ')" title="Devolver productos"><i class="fas fa-undo-alt"></i></button>' : '') +
                        (puedeAnularFacturas && fac.estado === 'ACTIVA' && fac.tipo !== 'ELECTRONICA' && !tieneDev ? '<button class="btn btn-sm btn-outline-danger me-1" onclick="anularFactura(' + fac.id_factura + ',' + (fac.codigo||0) + ')" title="Anular"><i class="fas fa-ban"></i></button>' : '') +
                        (fac.estado === 'ACTIVA' && fac.tipo === 'ELECTRONICA' ? '<span class="badge bg-info text-white" style="font-size:10px;cursor:help" title="Las facturas electrÃƒÂ³nicas requieren Nota CrÃƒÂ©dito DIAN para anularse"><i class="fas fa-info-circle me-1"></i>FE activa</span>' : '') +
                    '</td></tr>';
            });
        }
        $('#tbodyFacturas').html(html);

        $('#resTotal').text('$' + formatoNumero(total));
        $('#resCantidad').text(d.data.length);
        if (puedeVerGananciaFacturas) $('#resFE').text(cantFE);
        $('#resEfectivo').text('$' + formatoNumero(totalEf));
        if (puedeVerGananciaFacturas) $('#resGanancia').text('$' + formatoNumero(ganancia));
        $('#resAnuladas').text(anuladas);

        var inicio = d.total === 0 ? 0 : ((d.page - 1) * d.perPage) + 1;
        var fin = d.total === 0 ? 0 : Math.min(d.page * d.perPage, d.total);
        $('#infoPagFact').text('Mostrando ' + inicio + '-' + fin + ' de ' + d.total);
        var ph = '';
        if (d.totalPages > 1) {
            ph += '<li class="page-item ' + (d.page <= 1 ? 'disabled' : '') + '"><a class="page-link" href="#" onclick="if(pf>1){pf--;cargarFacturas(false);}return false;">Anterior</a></li>';
            var inicioPag = Math.max(1, d.page - 2);
            var finPag = Math.min(d.totalPages, d.page + 2);
            for (var i = inicioPag; i <= finPag; i++) {
                ph += '<li class="page-item ' + (i === d.page ? 'active' : '') + '"><a class="page-link" href="#" onclick="pf=' + i + ';cargarFacturas(false);return false;">' + i + '</a></li>';
            }
            ph += '<li class="page-item ' + (d.page >= d.totalPages ? 'disabled' : '') + '"><a class="page-link" href="#" onclick="if(pf<' + d.totalPages + '){pf++;cargarFacturas(false);}return false;">Siguiente</a></li>';
        }
        $('#pagFact').html(ph);
    });
}

function limpiarFiltros() {
    $('#filtroTipo').val(''); $('#filtroPago').val(''); $('#filtroEstado').val('');
    $('#filtroEstadoPago').val('');
    $('#filtroFechaIni').val('<?= date('Y-m-01') ?>'); $('#filtroFechaFin').val('<?= date('Y-m-d') ?>');
    $('#filtroSearch').val(''); $('#filtroCodigo').val('');
    $('#filtroCaja').val(''); $('#filtroTurnoCodigo').val('');
    cargarFacturas();
}

var facturaDetalleActual = 0;

function imprimirFactura(id) {
    if (id <= 0) {
        PNotify.error({text: 'Seleccione una factura vÃƒÂ¡lida antes de imprimir'});
        return;
    }
    window.open('<?= $basePath ?>/facturacion/pdf/' + id, '_blank', 'noopener');
}

function imprimirFacturaActual() {
    imprimirFactura(facturaDetalleActual);
}

function verDetalle(id) {
    facturaDetalleActual = parseInt(id, 10) || 0;
    $('#modalDetalle').modal('show');
    $('#detalleBody').html('<div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x"></i></div>');

    $.getJSON('<?= $basePath ?>/facturacion/obtener/' + id, function(r) {
        if (parseInt(id, 10) !== facturaDetalleActual) return;
        if (!r.success) { $('#detalleBody').html('<div class="alert alert-danger">Error al cargar</div>'); return; }
        var f = r.data;
        var detHtml = '';
        $.each(f.detalles, function(i, d) {
            var esDecimalDet = parseFloat(d.cantidad_decimal || 0) > 0 && !(parseFloat(d.cantidad_unidad || 0) > 0);
            var cantDet = esDecimalDet
                ? parseFloat(d.cantidad_decimal).toFixed(1) + ' <small class="text-muted">dec.</small>'
                : (d.cantidad_unidad||0) + (parseFloat(d.cantidad_fraccion||0) > 0 ? ' + ' + d.cantidad_fraccion + ' <small class="text-muted">und</small>' : '');
            detHtml += '<tr><td>' + (i+1) + '</td><td>' + escHtml(d.descripcion || '') + '</td><td>' + cantDet + '</td><td>' + (esDecimalDet ? 'Ã¢â‚¬â€' : (d.cantidad_fraccion||0)) + '</td><td>$' + formatoNumero(d.precio_unitario) + (parseFloat(d.valor_unidad||0) > 0 && parseFloat(d.cantidad_fraccion||0) > 0 ? '<br><small class="text-muted">Und: $' + formatoNumero(d.valor_unidad) + '</small>' : '') + '</td><td>' + (d.iva||0) + '%</td><td class="fw-bold">$' + formatoNumero(d.total) + (parseFloat(d.descuento||0) > 0 ? '<br><small class="text-danger fw-normal">Desc. -$' + formatoNumero(d.descuento) + '</small>' : '') + '</td></tr>';
        });

        $('#detalleBody').html(
            '<div class="alert alert-secondary py-2"><strong>COPIA</strong> Ã‚Â· Documento de consulta. La impresiÃƒÂ³n desde el historial no es el original.</div>' +
            '<div class="row mb-3">' +
                '<div class="col-md-6"><strong>Factura #:</strong> ' + (f.codigo||'') + '</div>' +
                '<div class="col-md-6 text-md-end"><strong>Fecha:</strong> ' + f.fecha + ' ' + (f.hora ? f.hora.substring(0,5) : '') + '</div>' +
                '<div class="col-md-6"><strong>Cliente:</strong> ' + escHtml(f.cliente_nombre||'') + '</div>' +
                '<div class="col-md-6 text-md-end"><strong>Doc:</strong> ' + escHtml(f.cliente_documento||'') + '</div>' +
                '<div class="col-md-6"><strong>Tipo:</strong> ' + (f.tipo||'') + '</div>' +
                '<div class="col-md-6 text-md-end"><strong>Pago:</strong> ' + (f.tipo_pago||'') + '</div>' +
                (f.cufe ? '<div class="col-12"><small><strong>CUFE:</strong> ' + escHtml(f.cufe) + '</small></div>' : '') +
                (f.qr ? '<div class="col-12"><small><strong>QR:</strong> <a href="' + escHtml(f.qr) + '" target="_blank">Ver QR</a></small></div>' : '') +
            '</div>' +
            '<hr>' +
            '<div class="table-responsive"><table class="table table-sm"><thead><tr><th>#</th><th>Producto</th><th>Cajas</th><th>Und</th><th>P.Unit</th><th>IVA</th><th>Total</th></tr></thead><tbody>' + detHtml + '</tbody></table></div>' +
            '<hr>' +
            '<div class="row"><div class="col-md-6"><strong>Subtotal:</strong> $' + formatoNumero((parseFloat(f.subtotal)||0) + (parseFloat(f.descuento)||0)) + '</div>' +
                (parseFloat(f.descuento||0) > 0 ? '<div class="col-md-6"><strong class="text-danger">Descuento' + (f.descuento_tipo === 'PORCENTAJE' && parseFloat(f.descuento_porcentaje||0) > 0 ? ' ' + parseFloat(f.descuento_porcentaje).toLocaleString('es-CO', {maximumFractionDigits:2}) + '%' : '') + (f.descuento_codigo ? ' (' + escHtml(f.descuento_codigo) + ')' : '') + ':</strong> -$' + formatoNumero(f.descuento) + '</div>' : '') +
                (parseFloat(f.descuento||0) > 0 ? '<div class="col-md-6"><strong>Base gravable:</strong> $' + formatoNumero(f.subtotal) + '</div>' : '') +
                '<div class="col-md-6 text-md-end"><strong>IVA:</strong> $' + formatoNumero(f.total_iva) + '</div>' +
                '<div class="col-md-6 text-md-end"><strong class="fs-5">TOTAL:</strong> <span class="fs-5 fw-bold text-primary">$' + formatoNumero(f.total) + '</span></div>' +
                (puedeVerGananciaFacturas && parseFloat(f.ganancia||0) > 0 ? '<div class="col-12 text-success"><strong>Ganancia:</strong> $' + formatoNumero(f.ganancia) + '</div>' : '') +
            '</div>'
        );
    });
}

function anularFactura(id, codigo) {
    SIG_confirmar('Ã‚Â¿Anular factura #' + codigo + '? Se devolverÃƒÂ¡n los productos al inventario.','Anular Factura',function(){
    $.ajax({
        url: '<?= $basePath ?>/facturacion/anular', method: 'POST', contentType: 'application/json',
        data: JSON.stringify({ id_factura: id }),
        success: function(r) {
            if (r.success) { PNotify.success({text: r.message}); cargarFacturas(); }
            else PNotify.error({text: r.message});
        }
    });
    });
}

// ===== DEVOLUCIONES =====
var devFacturaActual = 0;

function abrirDevolucion(idFactura) {
    devFacturaActual = idFactura;
    $('#modalDevolucion').modal('show');
    $('#detalleDevolucion').html('<div class="text-center py-3"><i class="fas fa-spinner fa-spin fa-2x"></i></div>');
    $('#btnProcesarDev').prop('disabled', true);

    $.getJSON('<?= $basePath ?>/devoluciones/factura/' + idFactura, function(r) {
        if (!r.success) { $('#detalleDevolucion').html('<p class="text-danger">Error al cargar factura</p>'); return; }
        var f = r.data;
        var html = '<div class="mb-3"><strong>Factura #' + f.codigo + '</strong> - ' + f.fecha + ' - ' + escHtml(f.cliente_nombre) + '</div>' +
            '<table class="table table-sm table-bordered"><thead><tr><th>Producto</th><th style="width:90px">Facturado</th><th style="width:170px">Devolver</th><th style="width:100px">Valor Und.</th><th style="width:100px">Subtotal</th></tr></thead><tbody>';
        $.each(f.detalles, function(i, det) {
            // Cantidades restantes por devolver (descontando devoluciones previas)
            var maxU = parseInt(det.restante_unidad) || 0;
            var maxI = parseInt(det.restante_intermedia) || 0;
            var maxF = parseInt(det.restante_fraccion) || 0;
            var factU = parseInt(det.cantidad_unidad) || 0;
            var factI = parseInt(det.cantidad_intermedia) || 0;
            var factF = parseInt(det.cantidad_fraccion) || 0;
            var esFraccionable = parseInt(det.fraccion) > 0;
            var porCaja = parseInt(det.unidad_cerrada, 10) || 1;
            var tieneIntermedio = factI > 0 || ((parseInt(det.unidades_intermedias, 10) || 0) > 0 && (parseFloat(det.valor_intermedio) || 0) > 0);
            var nombreInter = det.nombre_intermedio || 'nivel';

            // Texto de lo facturado segÃƒÂºn los niveles que realmente se usaron
            var factTexto = [];
            if (factU > 0) factTexto.push(factU + ' cja');
            if (factI > 0) factTexto.push(factI + ' ' + escHtml(nombreInter) + '(es)');
            if (factF > 0) factTexto.push(factF + ' und');
            if (!factTexto.length) factTexto.push('0');

            if (maxU <= 0 && maxI <= 0 && maxF <= 0) {
                html += '<tr class="text-muted">' +
                    '<td>' + escHtml(det.descripcion) + ' <span class="badge bg-secondary">Ya devuelto</span></td>' +
                    '<td class="text-center">' + factTexto.join(' + ') + '</td>' +
                    '<td class="text-center text-muted small">Completamente devuelto</td>' +
                    '<td></td><td></td></tr>';
                return;
            }

            // Inputs solo de los niveles que la factura usÃƒÂ³ y que aÃƒÂºn tienen saldo
            var inputs = [];
            if (porCaja > 1 && maxU > 0) {
                inputs.push('<input type="number" class="form-control form-control-sm cant-dev-und" data-idprod="' + det.id_producto + '" data-valor="' + (det.precio_unitario||0) + '" data-max="' + maxU + '" min="0" max="' + maxU + '" value="' + maxU + '" onchange="calcularTotalDev()" style="width:60px" placeholder="Cj" title="Cajas">');
            }
            if (tieneIntermedio && maxI > 0) {
                inputs.push('<input type="number" class="form-control form-control-sm cant-dev-inter" data-idprod="' + det.id_producto + '" data-valor="' + (det.valor_intermedio||0) + '" data-max="' + maxI + '" min="0" max="' + maxI + '" value="' + maxI + '" onchange="calcularTotalDev()" style="width:60px" placeholder="' + escHtml(nombreInter.substring(0, 4)) + '" title="' + escHtml(nombreInter) + '(es)">');
            }
            if (esFraccionable && maxF > 0) {
                inputs.push('<input type="number" class="form-control form-control-sm cant-dev-frac" data-idprod="' + det.id_producto + '" data-valor="' + (det.valor_unidad||det.precio_unitario||0) + '" data-max="' + maxF + '" min="0" max="' + maxF + '" value="' + maxF + '" onchange="calcularTotalDev()" style="width:60px" placeholder="Und" title="Unidades sueltas">');
            }
            // Producto que se vende solo por unidades (sin caja ni nivel intermedio)
            if (!inputs.length) {
                inputs.push('<input type="number" class="form-control form-control-sm cant-dev-frac" data-idprod="' + det.id_producto + '" data-valor="' + (det.precio_unitario||0) + '" data-max="' + maxF + '" min="0" max="' + maxF + '" value="' + maxF + '" onchange="calcularTotalDev()">');
            }

            var restan = [];
            if (maxU > 0 && porCaja > 1) restan.push(maxU + ' cja(s)');
            if (maxI > 0) restan.push(maxI + ' ' + escHtml(nombreInter) + '(es)');
            if (maxF > 0) restan.push(maxF + ' und');

            html += '<tr>' +
                '<td>' + escHtml(det.descripcion) + (restan.length ? '<br><small class="text-muted">Restan: ' + restan.join(', ') + '</small>' : '') + '</td>' +
                '<td class="text-center">' + factTexto.join(' + ') + '</td>' +
                '<td><div class="d-flex gap-1">' + inputs.join('') + '</div></td>' +
                '<td class="text-end">$' + formatoNumero(det.precio_unitario) +
                    (det.valor_intermedio > 0 ? '<br><small class="text-muted">' + escHtml(nombreInter) + ': $' + formatoNumero(det.valor_intermedio) + '</small>' : '') +
                    (esFraccionable && det.valor_unidad ? '<br><small class="text-muted">Und: $' + formatoNumero(det.valor_unidad) + '</small>' : '') + '</td>' +
                '<td class="text-end"><span class="subtot-dev" data-idprod="' + det.id_producto + '">$' + formatoNumero((maxU * (det.precio_unitario||0)) + (maxI * (det.valor_intermedio||0)) + (maxF * (det.valor_unidad||det.precio_unitario||0))) + '</span></td></tr>';
        });
        html += '</tbody></table>' +
            '<div class="d-flex justify-content-between align-items-center">' +
            '<div class="mb-3"><label class="form-label fw-semibold">Motivo de la devoluciÃƒÂ³n <span class="text-danger">*</span></label>' +
            '<textarea class="form-control" id="motivoDev" rows="2" placeholder="Ej: Producto defectuoso, error en la venta..."></textarea></div>' +
            '<div class="text-end"><strong>Total a devolver: </strong><span class="fw-bold fs-5 text-danger" id="totalDev">$0</span></div></div>' +
            '<hr class="my-2">' +
            '<label class="form-label fw-semibold mb-1">Ã‚Â¿CÃƒÂ³mo se le devuelve la plata? ' +
            '<small class="text-muted">(si no elige nada, se asume todo en efectivo)</small></label>' +
            '<div class="d-flex flex-wrap gap-2 mb-2" id="metodosDev"></div>' +
            '<div class="input-group input-group-sm mb-2">' +
            '<span class="input-group-text">$</span>' +
            '<input type="number" id="pagoDevMonto" class="form-control" min="0" step="100" placeholder="Monto" ' +
            'onkeydown="if(event.key===\'Enter\'){event.preventDefault();agregarPagoDev();}">' +
            '<button class="btn btn-outline-primary" type="button" onclick="agregarPagoDev()"><i class="fas fa-plus"></i></button>' +
            '<button class="btn btn-outline-secondary" type="button" onclick="agregarRestoDev()" title="Cubrir todo el total">Resto</button>' +
            '</div>' +
            '<div id="listaPagosDev"></div>' +
            '<div class="d-flex justify-content-between small mt-1"><span class="text-muted">Devolviendo</span>' +
            '<span id="devFalta" class="fw-bold text-muted">$0</span></div>';
        $('#detalleDevolucion').html(html);
        pintarMetodosDev();
        pagosDev = [];
        // Calcular el total de una vez con las cantidades que vienen por defecto
        calcularTotalDev();
        refrescarPagosDev();
        $('#btnProcesarDev').prop('disabled', false);
    });
}

// ===== FORMA DE DEVOLUCIÃƒâ€œN DEL DINERO =====
var METODOS_DEV = ['EFECTIVO', 'NEQUI', 'DAVIPLATA', 'ADDI', 'TRANSFERENCIA', 'OTROS'];
var pagosDev = [];

function pintarMetodosDev() {
    var h = '';
    $.each(METODOS_DEV, function(i, m) {
        h += '<label class="btn btn-outline-primary btn-sm rounded-pill' + (i === 0 ? ' active' : '') + '">' +
             '<input type="radio" name="tipoDev" value="' + m + '"' + (i === 0 ? ' checked' : '') +
             ' class="d-none" onchange="$(this).closest(\'label\').addClass(\'active\').siblings().removeClass(\'active\')">' +
             m + '</label>';
    });
    $('#metodosDev').html(h);
}

function metodoDevSeleccionado() {
    return $('input[name="tipoDev"]:checked').val() || 'EFECTIVO';
}

function totalDevActual() {
    return parseFloat(($('#totalDev').text() || '').replace(/[^0-9]/g, '')) || 0;
}

function totalPagosDev() {
    return pagosDev.reduce(function(s, p) { return s + (parseFloat(p.monto) || 0); }, 0);
}

function agregarPagoDev() {
    var monto = parseFloat($('#pagoDevMonto').val()) || 0;
    if (monto <= 0) { PNotify.error({ text: 'Escriba el monto' }); return; }
    pagosDev.push({ metodo: metodoDevSeleccionado(), monto: monto });
    $('#pagoDevMonto').val('');
    refrescarPagosDev();
}

function agregarRestoDev() {
    var falta = totalDevActual() - totalPagosDev();
    if (falta <= 0.009) { PNotify.info({ text: 'Ya estÃƒÂ¡ cubierto el total' }); return; }
    pagosDev.push({ metodo: metodoDevSeleccionado(), monto: Math.round(falta * 100) / 100 });
    $('#pagoDevMonto').val('');
    refrescarPagosDev();
}

function quitarPagoDev(i) {
    pagosDev.splice(i, 1);
    refrescarPagosDev();
}

function refrescarPagosDev() {
    var h = '';
    $.each(pagosDev, function(i, p) {
        h += '<div class="d-flex justify-content-between align-items-center border rounded-3 px-2 py-1 mb-1 bg-light">' +
             '<span><span class="badge bg-warning text-dark">' + escHtml(p.metodo) + '</span> <strong>$' + formatoNumero(p.monto) + '</strong></span>' +
             '<button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="quitarPagoDev(' + i + ')"><i class="fas fa-times"></i></button>' +
             '</div>';
    });
    $('#listaPagosDev').html(h);

    var total = totalDevActual();
    var puesto = totalPagosDev();

    if (!pagosDev.length) {
        $('#devFalta').removeClass('text-danger text-success').addClass('text-muted')
            .text('todo en efectivo ($' + formatoNumero(total) + ')');
    } else if (Math.abs(puesto - total) < 0.01) {
        $('#devFalta').removeClass('text-muted text-danger').addClass('text-success').text('cuadra con el total');
    } else {
        $('#devFalta').removeClass('text-muted text-success').addClass('text-danger')
            .text('$' + formatoNumero(puesto) + ' de $' + formatoNumero(total));
    }
}

function calcularTotalDev() {
    var total = 0;
    var productos = {};

    // Se recorren los tres niveles: cajas, nivel intermedio (sobres) y unidades sueltas
    $('.cant-dev-und, .cant-dev-inter, .cant-dev-frac').each(function() {
        var el = $(this);
        var cant = parseInt(el.val(), 10) || 0;
        var max = parseInt(el.data('max'), 10) || 0;
        if (cant > max) { el.val(max); cant = max; }
        if (cant < 0) { el.val(0); cant = 0; }
        var idProd = el.data('idprod');
        if (!productos[idProd]) productos[idProd] = { total: 0 };
        productos[idProd].total += cant * (parseFloat(el.data('valor')) || 0);
        total += cant * (parseFloat(el.data('valor')) || 0);
    });

    $.each(productos, function(idProd, p) {
        $('.subtot-dev[data-idprod="' + idProd + '"]').text('$' + formatoNumero(p.total));
    });

    $('#totalDev').text('$' + formatoNumero(total));

    // Si ya eligiÃƒÂ³ una sola forma de devoluciÃƒÂ³n, se ajusta al nuevo total
    if (pagosDev.length === 1) {
        pagosDev[0].monto = total;
    }
    refrescarPagosDev();
}

function procesarDevolucion() {
    var detalles = [];
    var productosProcesados = {};
    $('.cant-dev-und, .cant-dev-inter, .cant-dev-frac').each(function() {
        var idProd = $(this).data('idprod');
        if (productosProcesados[idProd]) return;

        var cantU = parseInt($('.cant-dev-und[data-idprod="' + idProd + '"]').val(), 10) || 0;
        var cantI = parseInt($('.cant-dev-inter[data-idprod="' + idProd + '"]').val(), 10) || 0;
        var cantF = parseInt($('.cant-dev-frac[data-idprod="' + idProd + '"]').val(), 10) || 0;

        if (cantU > 0 || cantI > 0 || cantF > 0) {
            detalles.push({
                id_producto: idProd,
                cantidad_unidad: cantU,
                cantidad_intermedia: cantI,
                cantidad_fraccion: cantF,
                valor_unitario: parseFloat($('.cant-dev-und[data-idprod="' + idProd + '"]').data('valor')) || 0,
                valor_intermedio: parseFloat($('.cant-dev-inter[data-idprod="' + idProd + '"]').data('valor')) || 0,
                valor_unidad: parseFloat($('.cant-dev-frac[data-idprod="' + idProd + '"]').data('valor')) || 0
            });
            productosProcesados[idProd] = true;
        }
    });
    var motivo = $('#motivoDev').val().trim();
    if (detalles.length === 0) { PNotify.error({ text: 'Debe devolver al menos un producto' }); return; }
    if (!motivo) { PNotify.error({ text: 'Debe indicar el motivo de la devoluciÃƒÂ³n' }); return; }

    // Si eligiÃƒÂ³ formas de devoluciÃƒÂ³n, tienen que cuadrar con el total
    if (pagosDev.length) {
        var totalDev = totalDevActual();
        var puestoDev = totalPagosDev();
        if (Math.abs(puestoDev - totalDev) > 0.01) {
            PNotify.error({ text: 'Lo que se devuelve ($' + formatoNumero(puestoDev) + ') no coincide con el total ($' + formatoNumero(totalDev) + '). Ajuste los montos o quÃƒÂ­telos para devolver todo en efectivo.' });
            return;
        }
    }

    $('#btnProcesarDev').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Procesando...');

    $.ajax({
        url: '<?= $basePath ?>/devoluciones/guardar', method: 'POST', contentType: 'application/json',
        data: JSON.stringify({ id_factura: devFacturaActual, motivo: motivo, detalles: detalles, pagos: pagosDev.length ? pagosDev : null }),
        success: function(r) {
            if (r.success) {
                PNotify.success({ text: r.message });
                $('#modalDevolucion').modal('hide');
                cargarFacturas();
            } else {
                PNotify.error({ text: r.message });
            }
            $('#btnProcesarDev').prop('disabled', false).html('<i class="fas fa-check me-2"></i>Procesar DevoluciÃƒÂ³n');
        },
        error: function(xhr) {
            PNotify.error({ text: xhr.responseJSON?.message || 'Error al procesar devoluciÃƒÂ³n' });
            $('#btnProcesarDev').prop('disabled', false).html('<i class="fas fa-check me-2"></i>Procesar DevoluciÃƒÂ³n');
        }
    });
}

// Auto-bÃƒÂºsqueda con debounce
var stF;
$('#filtroSearch, #filtroCodigo').on('keyup', function() { clearTimeout(stF); stF = setTimeout(cargarFacturas, 400); });
$('#filtroTipo, #filtroPago, #filtroEstado, #filtroCaja').on('change', cargarFacturas);
$('#filtroTurnoCodigo').on('keyup', function() { clearTimeout(stF); stF = setTimeout(cargarFacturas, 400); });
$('#perPageFact').on('change', cargarFacturas);

$(function() { cargarOpcionesFiltros(); cargarFacturas(); });
</script>
