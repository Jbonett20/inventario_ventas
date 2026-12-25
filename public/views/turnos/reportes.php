<div class="row">
    <div class="col-12">
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h4 class="fw-bold mb-1"><i class="fas fa-cash-register text-primary me-2"></i>Reporte de turnos de caja</h4>
                <p class="text-muted mb-0">Turnos abiertos y cerrados, con sus ventas y diferencias de caja</p>
            </div>
        </div>
    </div>
</div>

<!-- Filtros -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <label class="form-label fw-semibold small">Agrupar por</label>
        <select class="form-select" id="filtroAgrupacion">
            <option value="dia">Día</option>
            <option value="mes" selected>Mes</option>
            <option value="anio">Año</option>
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label fw-semibold small">Desde</label>
        <input type="date" class="form-control" id="filtroInicio" value="<?= date('Y-01-01') ?>">
    </div>
    <div class="col-md-3">
        <label class="form-label fw-semibold small">Hasta</label>
        <input type="date" class="form-control" id="filtroFin" value="<?= date('Y-m-d') ?>">
    </div>
    <div class="col-md-3 d-flex align-items-end gap-2">
        <button class="btn btn-primary flex-fill" type="button" onclick="cargarReporteTurnos()">
            <i class="fas fa-search me-2"></i>Consultar
        </button>
        <button class="btn btn-outline-secondary" type="button" onclick="imprimirReporteTurnos()" title="Imprimir">
            <i class="fas fa-print"></i>
        </button>
    </div>
</div>

<!-- Tarjetas resumen -->
<div class="row g-3 mb-4">
    <div class="col-md-4 col-6">
        <div class="card border-0 shadow-sm"><div class="card-body text-center">
            <small class="text-muted">Turnos en el período</small>
            <h3 class="fw-bold mb-0" id="rptTurnos">0</h3>
            <small class="text-muted" id="rptTurnosDetalle">0 abiertos · 0 cerrados</small>
        </div></div>
    </div>
    <div class="col-md-4 col-6">
        <div class="card border-0 shadow-sm"><div class="card-body text-center">
            <small class="text-muted">Ventas del período</small>
            <h3 class="fw-bold mb-0 text-primary" id="rptVentas">$0</h3>
            <small class="text-muted" id="rptVentasDetalle">0 facturas</small>
        </div></div>
    </div>
    <div class="col-md-4 col-12">
        <div class="card border-0 shadow-sm"><div class="card-body text-center">
            <small class="text-muted">Diferencia de caja (turnos cerrados)</small>
            <h3 class="fw-bold mb-0" id="rptDiferencia">$0</h3>
            <small class="text-muted" id="rptContadoDetalle">Contado: $0</small>
        </div></div>
    </div>
</div>

<!-- Resumen agrupado -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="fw-bold mb-0" style="cursor:pointer" data-bs-toggle="collapse" data-bs-target="#collapseResumenTurnos" aria-expanded="true" aria-controls="collapseResumenTurnos">
                    <i class="fas fa-chart-column me-2"></i>Resumen por <span id="tituloAgrupacion">mes</span>
                    <i class="fas fa-chevron-down text-muted ms-2" id="iconoResumenTurnos"></i>
                </h5>
                <select class="form-select form-select-sm" id="filtroPorPaginaGrupo" style="max-width:120px" onchange="cambiarPorPaginaGrupo()">
                    <option value="10" selected>10 / página</option>
                    <option value="20">20 / página</option>
                    <option value="50">50 / página</option>
                </select>
            </div>
            <div class="collapse show" id="collapseResumenTurnos">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Período</th>
                                <th class="text-center">Turnos</th>
                                <th class="text-center">Abiertos</th>
                                <th class="text-center">Cerrados</th>
                                <th class="text-center">Facturas</th>
                                <th class="text-end">Ventas</th>
                                <th class="text-end">Devoluciones</th>
                                <th class="text-end">Egresos</th>
                                <th class="text-end">Contado</th>
                                <th class="text-end">Diferencia</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyGrupos">
                            <tr><td colspan="10" class="text-center text-muted py-4">Consultando...</td></tr>
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td>Total</td>
                                <td class="text-center" id="totTurnos">0</td>
                                <td class="text-center" id="totAbiertos">0</td>
                                <td class="text-center" id="totCerrados">0</td>
                                <td class="text-center" id="totFacturas">0</td>
                                <td class="text-end" id="totVentas">$0</td>
                                <td class="text-end" id="totDevoluciones">$0</td>
                                <td class="text-end" id="totEgresos">$0</td>
                                <td class="text-end" id="totContado">$0</td>
                                <td class="text-end" id="totDiferencia">$0</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <small class="text-muted" id="infoPaginacionGrupos">Mostrando 0 registros</small>
                <nav aria-label="Paginación del resumen">
                    <ul class="pagination pagination-sm mb-0" id="paginacionGrupos"></ul>
                </nav>
            </div>
            </div>
        </div>
    </div>
</div>

<!-- Detalle de turnos -->
<div class="row">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="fw-bold mb-0" style="cursor:pointer" data-bs-toggle="collapse" data-bs-target="#collapseDetalleTurnos" aria-expanded="true" aria-controls="collapseDetalleTurnos">
                    <i class="fas fa-list me-2"></i>Detalle de turnos
                    <i class="fas fa-chevron-down text-muted ms-2" id="iconoDetalleTurnos"></i>
                </h5>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <select class="form-select form-select-sm" id="filtroEstadoTurno" style="max-width:200px" onchange="filtrarTurnos()">
                        <option value="">Todos los estados</option>
                        <option value="ABIERTO">Solo abiertos</option>
                        <option value="CERRADO">Solo cerrados</option>
                    </select>
                    <select class="form-select form-select-sm" id="filtroPorPagina" style="max-width:120px" onchange="cambiarPorPagina()">
                        <option value="10" selected>10 / página</option>
                        <option value="20">20 / página</option>
                        <option value="50">50 / página</option>
                    </select>
                </div>
            </div>
            <div class="collapse show" id="collapseDetalleTurnos">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Fecha</th>
                                <th>Cajero</th>
                                <th>Turno asignado</th>
                                <th>Apertura</th>
                                <th>Cierre</th>
                                <th class="text-center">Facturas</th>
                                <th class="text-end">Ventas</th>
                                <th class="text-end">Devoluciones</th>
                                <th class="text-end">Egresos</th>
                                <th class="text-end">Esperado</th>
                                <th class="text-end">Contado</th>
                                <th class="text-end">Diferencia</th>
                                <th class="text-center">Estado</th>
                                <th class="text-center">Comprobante</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyTurnos">
                            <tr><td colspan="15" class="text-center text-muted py-4">Consultando...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <small class="text-muted" id="infoPaginacionTurnos">Mostrando 0 registros</small>
                <nav aria-label="Paginación de turnos">
                    <ul class="pagination pagination-sm mb-0" id="paginacionTurnos"></ul>
                </nav>
            </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal detalle de turno -->
<div class="modal fade" id="modalDetalleTurno" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold"><i class="fas fa-cash-register me-2"></i>Detalle del turno <span id="detalleTurnoId"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="detalleTurnoBody">
                <div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Cargando detalle...</div>
            </div>
            <div class="modal-footer bg-light">
                <a class="btn btn-outline-primary" id="detalleTurnoImprimir" target="_blank" rel="noopener"><i class="fas fa-file-invoice me-1"></i>Ver comprobante</a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
var reporteTurnos = null;

function escTurno(s) { if (s === null || s === undefined) return ''; return $('<div>').text(s).html(); }
function moneyTurno(n) { return '$' + parseFloat(n || 0).toLocaleString('es-CO', {minimumFractionDigits:1, maximumFractionDigits:1}); }
function fechaHoraTurno(v) {
    if (!v) return '<span class="text-muted">—</span>';
    var partes = String(v).replace('T', ' ').split(' ');
    var f = partes[0].split('-');
    return (f.length === 3 ? f[2] + '/' + f[1] + '/' + f[0] : partes[0]) + (partes[1] ? ' ' + partes[1].substring(0, 5) : '');
}
function etiquetaPeriodo(periodo, agrupacion) {
    var meses = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
    var p = String(periodo).split('-');
    if (agrupacion === 'dia' && p.length === 3) return p[2] + '/' + p[1] + '/' + p[0];
    if (agrupacion === 'mes' && p.length >= 2) return meses[parseInt(p[1], 10) - 1] + ' ' + p[0];
    return p[0];
}
function claseDiferencia(v) {
    if (v === null || v === undefined) return '';
    if (Math.abs(v) < 0.01) return 'text-success';
    return v < 0 ? 'text-danger' : 'text-warning';
}

function cargarReporteTurnos() {
    var agrupacion = $('#filtroAgrupacion').val();
    var inicio = $('#filtroInicio').val();
    var fin = $('#filtroFin').val();
    if (!inicio || !fin) {
        PNotify.error({ text: 'Selecciona el rango de fechas del reporte.' });
        return;
    }
    if (inicio > fin) {
        PNotify.error({ text: 'La fecha inicial no puede ser posterior a la fecha final.' });
        return;
    }

    var estado = $('#filtroEstadoTurno').val();
    var porPagina = Number($('#filtroPorPagina').val()) || 10;
    var porPaginaGrupo = Number($('#filtroPorPaginaGrupo').val()) || 10;
    $('#tituloAgrupacion').text(agrupacion === 'dia' ? 'día' : (agrupacion === 'mes' ? 'mes' : 'año'));
    $('#infoPaginacionTurnos').text('Consultando...');
    $('#paginacionTurnos').html('');
    $('#infoPaginacionGrupos').text('Consultando...');
    $('#paginacionGrupos').html('');
    $('#tbodyGrupos').html('<tr><td colspan="10" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Cargando...</td></tr>');
    $('#tbodyTurnos').html('<tr><td colspan="15" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Cargando...</td></tr>');

    $.getJSON(BASE_URL + '/turnos/reportes/datos', {
        agrupacion: agrupacion,
        inicio: inicio,
        fin: fin,
        estado: estado,
        pagina: 1,
        por_pagina: porPagina,
        pagina_grupo: 1,
        por_pagina_grupo: porPaginaGrupo
    })
        .done(function(r) {
            if (!r.success) {
                PNotify.error({ text: r.message || 'No se pudo consultar el reporte de turnos.' });
                return;
            }
            reporteTurnos = r.data;
            renderResumenTurnos(reporteTurnos);
            renderGruposTurnos(reporteTurnos);
            renderTurnosPagina(reporteTurnos);
        })
        .fail(function(xhr) {
            var mensaje = xhr.responseJSON && xhr.responseJSON.message
                ? xhr.responseJSON.message
                : 'No se pudo consultar el reporte de turnos.';
            $('#tbodyGrupos').html('<tr><td colspan="10" class="text-center text-danger py-4">' + escTurno(mensaje) + '</td></tr>');
            $('#tbodyTurnos').html('<tr><td colspan="15" class="text-center text-danger py-4">' + escTurno(mensaje) + '</td></tr>');
            PNotify.error({ text: mensaje });
        });
}

function renderResumenTurnos(data) {
    var t = data.totales;
    $('#rptTurnos').text(t.turnos);
    $('#rptTurnosDetalle').text(t.turnos_abiertos + ' abiertos · ' + t.turnos_cerrados + ' cerrados');
    $('#rptVentas').text(moneyTurno(t.ventas_total));
    $('#rptVentasDetalle').text(t.ventas_cantidad + ' facturas');
    $('#rptDiferencia')
        .text(moneyTurno(t.diferencia))
        .removeClass('text-success text-danger text-warning')
        .addClass(claseDiferencia(t.diferencia));
    $('#rptContadoDetalle').text('Contado: ' + moneyTurno(t.efectivo_contado));
}

function renderGruposTurnos(data) {
    var html = '';
    if (!data.grupos.length) {
        html = '<tr><td colspan="10" class="text-center text-muted py-4">No hay turnos en el período seleccionado.</td></tr>';
    } else {
        $.each(data.grupos, function(i, g) {
            html += '<tr>' +
                '<td class="fw-semibold">' + escTurno(etiquetaPeriodo(g.periodo, data.agrupacion)) + '</td>' +
                '<td class="text-center">' + g.turnos + '</td>' +
                '<td class="text-center">' + g.turnos_abiertos + '</td>' +
                '<td class="text-center">' + g.turnos_cerrados + '</td>' +
                '<td class="text-center">' + g.ventas_cantidad + '</td>' +
                '<td class="text-end">' + moneyTurno(g.ventas_total) + '</td>' +
                '<td class="text-end">' + moneyTurno(g.devoluciones_total) + '</td>' +
                '<td class="text-end">' + moneyTurno(g.egresos_total) + '</td>' +
                '<td class="text-end">' + moneyTurno(g.efectivo_contado) + '</td>' +
                '<td class="text-end ' + claseDiferencia(g.diferencia) + '">' + moneyTurno(g.diferencia) + '</td>' +
                '</tr>';
        });
    }
    $('#tbodyGrupos').html(html);
    renderPaginacionGrupos(data.paginacion_grupos || {pagina: 1, por_pagina: 10, total: 0, total_paginas: 1});

    var t = data.totales;
    $('#totTurnos').text(t.turnos);
    $('#totAbiertos').text(t.turnos_abiertos);
    $('#totCerrados').text(t.turnos_cerrados);
    $('#totFacturas').text(t.ventas_cantidad);
    $('#totVentas').text(moneyTurno(t.ventas_total));
    $('#totDevoluciones').text(moneyTurno(t.devoluciones_total));
    $('#totEgresos').text(moneyTurno(t.egresos_total));
    $('#totContado').text(moneyTurno(t.efectivo_contado));
    $('#totDiferencia').text(moneyTurno(t.diferencia)).removeClass('text-success text-danger text-warning').addClass(claseDiferencia(t.diferencia));
}

function filtrarTurnos() {
    cargarReporteTurnos();
}

function cambiarPorPagina() {
    if (!reporteTurnos) return;
    cargarReporteTurnos();
}

function cambiarPorPaginaGrupo() {
    if (!reporteTurnos) return;
    cargarReporteTurnos();
}

function irPaginaGrupos(pagina) {
    if (!reporteTurnos || !reporteTurnos.paginacion_grupos) return;
    var p = reporteTurnos.paginacion_grupos;
    if (pagina < 1 || pagina > p.total_paginas) return;
    var agrupacion = $('#filtroAgrupacion').val();
    var inicio = $('#filtroInicio').val();
    var fin = $('#filtroFin').val();
    var estado = $('#filtroEstadoTurno').val();
    var porPagina = Number($('#filtroPorPagina').val()) || 10;
    var porPaginaGrupo = Number($('#filtroPorPaginaGrupo').val()) || 10;
    $('#tbodyGrupos').html('<tr><td colspan="10" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Cargando...</td></tr>');
    $.getJSON(BASE_URL + '/turnos/reportes/datos', {
        agrupacion: agrupacion,
        inicio: inicio,
        fin: fin,
        estado: estado,
        pagina: 1,
        por_pagina: porPagina,
        pagina_grupo: pagina,
        por_pagina_grupo: porPaginaGrupo
    })
        .done(function(r) {
            if (!r.success) {
                PNotify.error({ text: r.message || 'No se pudo consultar el reporte de turnos.' });
                return;
            }
            reporteTurnos = r.data;
            renderResumenTurnos(reporteTurnos);
            renderGruposTurnos(reporteTurnos);
            renderTurnosPagina(reporteTurnos);
        })
        .fail(function(xhr) {
            var mensaje = xhr.responseJSON && xhr.responseJSON.message
                ? xhr.responseJSON.message
                : 'No se pudo consultar el reporte de turnos.';
            $('#tbodyGrupos').html('<tr><td colspan="10" class="text-center text-danger py-4">' + escTurno(mensaje) + '</td></tr>');
            PNotify.error({ text: mensaje });
        });
}

function irPaginaTurnos(pagina) {
    if (!reporteTurnos || !reporteTurnos.paginacion) return;
    var p = reporteTurnos.paginacion;
    if (pagina < 1 || pagina > p.total_paginas) return;
    var agrupacion = $('#filtroAgrupacion').val();
    var inicio = $('#filtroInicio').val();
    var fin = $('#filtroFin').val();
    var estado = $('#filtroEstadoTurno').val();
    var porPagina = Number($('#filtroPorPagina').val()) || 10;
    var porPaginaGrupo = Number($('#filtroPorPaginaGrupo').val()) || 10;
    $('#tbodyTurnos').html('<tr><td colspan="15" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Cargando...</td></tr>');
    $.getJSON(BASE_URL + '/turnos/reportes/datos', {
        agrupacion: agrupacion,
        inicio: inicio,
        fin: fin,
        estado: estado,
        pagina: pagina,
        por_pagina: porPagina,
        pagina_grupo: 1,
        por_pagina_grupo: porPaginaGrupo
    })
        .done(function(r) {
            if (!r.success) {
                PNotify.error({ text: r.message || 'No se pudo consultar el reporte de turnos.' });
                return;
            }
            reporteTurnos = r.data;
            renderTurnosPagina(reporteTurnos);
        })
        .fail(function(xhr) {
            var mensaje = xhr.responseJSON && xhr.responseJSON.message
                ? xhr.responseJSON.message
                : 'No se pudo consultar el reporte de turnos.';
            $('#tbodyTurnos').html('<tr><td colspan="15" class="text-center text-danger py-4">' + escTurno(mensaje) + '</td></tr>');
            PNotify.error({ text: mensaje });
        });
}

function renderTurnosPagina(data) {
    var html = '';
    var mostrados = 0;
    $.each(data.turnos || [], function(i, t) {
        var enRango = t.fecha >= data.inicio && t.fecha <= data.fin;
        var cumpleEstado = !data.estado || t.estado === data.estado;
        if (!enRango || !cumpleEstado) return;
        mostrados++;
        var cerrado = t.estado === 'CERRADO';
        var badge = cerrado
            ? '<span class="badge bg-success bg-opacity-10 text-success">Cerrado</span>'
            : '<span class="badge bg-warning bg-opacity-10 text-warning">Abierto</span>';
        var comprobante = cerrado
            ? '<a class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener" href="' +
              BASE_URL + '/facturacion/turno/' + encodeURIComponent(t.id_turno) + '/comprobante" title="Comprobante de cierre">' +
              '<i class="fas fa-file-pdf"></i></a>'
            : '<span class="text-muted">—</span>';
        var turnoAsignado = t.turno_codigo || t.turno_nombre
            ? '<span class="badge bg-primary bg-opacity-10 text-primary">' + escTurno(t.turno_codigo || t.turno_nombre) + '</span>' +
              (t.turno_nombre ? '<br><small class="text-muted">' + escTurno(t.turno_nombre) + '</small>' : '')
            : '<span class="text-muted">—</span>';
        html += '<tr>' +
            '<td class="fw-semibold">' + t.id_turno + '</td>' +
            '<td>' + escTurno(fechaHoraTurno(t.fecha)) + '</td>' +
            '<td>' + escTurno(t.cajero_nombre) + '</td>' +
            '<td>' + turnoAsignado + '</td>' +
            '<td>' + fechaHoraTurno(t.abierto_en) + '</td>' +
            '<td>' + fechaHoraTurno(t.cerrado_en) + '</td>' +
            '<td class="text-center">' + t.ventas_cantidad + '</td>' +
            '<td class="text-end">' + moneyTurno(t.ventas_total) + '</td>' +
            '<td class="text-end">' + moneyTurno(t.devoluciones_total) + '</td>' +
            '<td class="text-end">' + moneyTurno(t.egresos_total) + '</td>' +
            '<td class="text-end">' + (cerrado ? moneyTurno(t.efectivo_esperado) : '<span class="text-muted">—</span>') + '</td>' +
            '<td class="text-end">' + (cerrado ? moneyTurno(t.efectivo_contado) : '<span class="text-muted">—</span>') + '</td>' +
            '<td class="text-end ' + claseDiferencia(t.diferencia) + '">' + (cerrado ? moneyTurno(t.diferencia) : '<span class="text-muted">—</span>') + '</td>' +
            '<td class="text-center">' + badge + '</td>' +
            '<td class="text-center text-nowrap">' +
                '<button class="btn btn-sm btn-outline-primary me-1" type="button" onclick="verDetalleTurno(' + Number(t.id_turno) + ')" title="Ver detalle"><i class="fas fa-eye"></i></button>' +
                comprobante +
            '</td>' +
            '</tr>';
    });
    if (!mostrados) {
        html = '<tr><td colspan="15" class="text-center text-muted py-4">No hay turnos en el rango y filtros seleccionados.</td></tr>';
    }
    $('#tbodyTurnos').html(html);
    renderPaginacionTurnos(data.paginacion || {pagina: 1, por_pagina: 10, total: 0, total_paginas: 1});
}

function renderPaginacionGrupos(p) {
    var total = Number(p.total) || 0;
    var pagina = Number(p.pagina) || 1;
    var totalPaginas = Number(p.total_paginas) || 1;
    var porPagina = Number(p.por_pagina) || 10;
    var desde = total ? (pagina - 1) * porPagina + 1 : 0;
    var hasta = Math.min(total, pagina * porPagina);
    $('#infoPaginacionGrupos').text('Mostrando ' + desde + '–' + hasta + ' de ' + total + ' registros');
    if (total === 0) {
        $('#paginacionGrupos').html('');
        return;
    }
    var html = '';
    html += '<li class="page-item ' + (pagina <= 1 ? 'disabled' : '') + '"><button class="page-link" type="button" onclick="irPaginaGrupos(' + (pagina - 1) + ')">Anterior</button></li>';
    var inicio = Math.max(1, pagina - 2);
    var fin = Math.min(totalPaginas, pagina + 2);
    if (inicio > 1) {
        html += '<li class="page-item"><button class="page-link" type="button" onclick="irPaginaGrupos(1)">1</button></li>';
        if (inicio > 2) html += '<li class="page-item disabled"><span class="page-link">…</span></li>';
    }
    for (var i = inicio; i <= fin; i++) {
        html += '<li class="page-item ' + (i === pagina ? 'active' : '') + '"><button class="page-link" type="button" onclick="irPaginaGrupos(' + i + ')">' + i + '</button></li>';
    }
    if (fin < totalPaginas) {
        if (fin < totalPaginas - 1) html += '<li class="page-item disabled"><span class="page-link">…</span></li>';
        html += '<li class="page-item"><button class="page-link" type="button" onclick="irPaginaGrupos(' + totalPaginas + ')">' + totalPaginas + '</button></li>';
    }
    html += '<li class="page-item ' + (pagina >= totalPaginas ? 'disabled' : '') + '"><button class="page-link" type="button" onclick="irPaginaGrupos(' + (pagina + 1) + ')">Siguiente</button></li>';
    $('#paginacionGrupos').html(html);
}

function renderPaginacionTurnos(p) {
    var total = Number(p.total) || 0;
    var pagina = Number(p.pagina) || 1;
    var totalPaginas = Number(p.total_paginas) || 1;
    var porPagina = Number(p.por_pagina) || 10;
    var desde = total ? (pagina - 1) * porPagina + 1 : 0;
    var hasta = Math.min(total, pagina * porPagina);
    $('#infoPaginacionTurnos').text('Mostrando ' + desde + '–' + hasta + ' de ' + total + ' registros');
    if (total === 0) {
        $('#paginacionTurnos').html('');
        return;
    }
    var html = '';
    html += '<li class="page-item ' + (pagina <= 1 ? 'disabled' : '') + '"><button class="page-link" type="button" onclick="irPaginaTurnos(' + (pagina - 1) + ')">Anterior</button></li>';
    var inicio = Math.max(1, pagina - 2);
    var fin = Math.min(totalPaginas, pagina + 2);
    if (inicio > 1) {
        html += '<li class="page-item"><button class="page-link" type="button" onclick="irPaginaTurnos(1)">1</button></li>';
        if (inicio > 2) html += '<li class="page-item disabled"><span class="page-link">…</span></li>';
    }
    for (var i = inicio; i <= fin; i++) {
        html += '<li class="page-item ' + (i === pagina ? 'active' : '') + '"><button class="page-link" type="button" onclick="irPaginaTurnos(' + i + ')">' + i + '</button></li>';
    }
    if (fin < totalPaginas) {
        if (fin < totalPaginas - 1) html += '<li class="page-item disabled"><span class="page-link">…</span></li>';
        html += '<li class="page-item"><button class="page-link" type="button" onclick="irPaginaTurnos(' + totalPaginas + ')">' + totalPaginas + '</button></li>';
    }
    html += '<li class="page-item ' + (pagina >= totalPaginas ? 'disabled' : '') + '"><button class="page-link" type="button" onclick="irPaginaTurnos(' + (pagina + 1) + ')">Siguiente</button></li>';
    $('#paginacionTurnos').html(html);
}

function verDetalleTurno(idTurno) {
    $('#detalleTurnoId').text('#' + idTurno);
    $('#detalleTurnoBody').html('<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Cargando detalle...</div>');
    $('#detalleTurnoImprimir').attr('href', BASE_URL + '/facturacion/turno/' + encodeURIComponent(idTurno) + '/comprobante');
    $('#modalDetalleTurno').modal('show');
    $.getJSON(BASE_URL + '/turnos/reportes/turno/' + encodeURIComponent(idTurno))
        .done(function(r) {
            if (!r.success) {
                $('#detalleTurnoBody').html('<div class="text-center text-danger py-4">' + escTurno(r.message || 'No se pudo cargar el detalle del turno.') + '</div>');
                return;
            }
            renderDetalleTurno(r.data.turno, r.data.resumen);
        })
        .fail(function(xhr) {
            var mensaje = xhr.responseJSON && xhr.responseJSON.message
                ? xhr.responseJSON.message
                : 'No se pudo cargar el detalle del turno.';
            $('#detalleTurnoBody').html('<div class="text-center text-danger py-4">' + escTurno(mensaje) + '</div>');
        });
}

function renderDetalleTurno(turno, resumen) {
    var cerrado = turno.estado === 'CERRADO';
    var html = '';
    html += '<div class="row g-3 mb-3">';
    html += '<div class="col-md-6"><div class="border rounded p-3 h-100">';
    html += '<h6 class="fw-bold mb-2">Información del turno</h6>';
    html += '<div class="small"><div class="d-flex justify-content-between"><span class="text-muted">Cajero</span><strong>' + escTurno(turno.cajero_nombre) + '</strong></div>';
    html += '<div class="d-flex justify-content-between"><span class="text-muted">Turno asignado</span><strong>' + escTurno((turno.turno_codigo || '') + (turno.turno_nombre ? (turno.turno_codigo ? ' · ' : '') + turno.turno_nombre : '')) + '</strong></div>';
    html += '<div class="d-flex justify-content-between"><span class="text-muted">Fecha</span><strong>' + escTurno(fechaHoraTurno(turno.fecha)) + '</strong></div>';
    html += '<div class="d-flex justify-content-between"><span class="text-muted">Apertura</span><strong>' + fechaHoraTurno(turno.abierto_en) + '</strong></div>';
    html += '<div class="d-flex justify-content-between"><span class="text-muted">Cierre</span><strong>' + fechaHoraTurno(turno.cerrado_en) + '</strong></div>';
    html += '<div class="d-flex justify-content-between"><span class="text-muted">Estado</span><strong>' + (cerrado ? 'Cerrado' : 'Abierto') + '</strong></div>';
    html += '</div></div></div>';
    html += '<div class="col-md-6"><div class="border rounded p-3 h-100">';
    html += '<h6 class="fw-bold mb-2">Resumen de caja</h6>';
    html += '<div class="small"><div class="d-flex justify-content-between"><span class="text-muted">Base inicial</span><strong>' + moneyTurno(turno.base_inicial) + '</strong></div>';
    html += '<div class="d-flex justify-content-between"><span class="text-muted">Base diaria</span><strong>' + moneyTurno(turno.base_diaria) + '</strong></div>';
    html += '<div class="d-flex justify-content-between"><span class="text-muted">Ventas</span><strong>' + moneyTurno(resumen.ventas_total) + ' (' + resumen.ventas_cantidad + ')</strong></div>';
    html += '<div class="d-flex justify-content-between"><span class="text-muted">Efectivo esperado</span><strong>' + moneyTurno(resumen.efectivo_esperado) + '</strong></div>';
    html += '<div class="d-flex justify-content-between"><span class="text-muted">Efectivo contado</span><strong>' + (cerrado ? moneyTurno(turno.efectivo_contado) : '<span class="text-muted">—</span>') + '</strong></div>';
    html += '<div class="d-flex justify-content-between"><span class="text-muted">Diferencia</span><strong class="' + claseDiferencia(turno.diferencia) + '">' + (cerrado ? moneyTurno(turno.diferencia) : '<span class="text-muted">—</span>') + '</strong></div>';
    html += '</div></div></div>';
    html += '</div>';

    var metodos = {};
    $.each(resumen.ventas_por_metodo || {}, function(m, v) { metodos[m] = metodos[m] || {}; metodos[m].ventas = v; });
    $.each(resumen.devoluciones_por_metodo || {}, function(m, v) { metodos[m] = metodos[m] || {}; metodos[m].devoluciones = v; });
    $.each(resumen.egresos_por_metodo || {}, function(m, v) { metodos[m] = metodos[m] || {}; metodos[m].egresos = v; });
    html += '<h6 class="fw-bold mb-2">Movimientos por método de pago</h6>';
    html += '<div class="table-responsive mb-3"><table class="table table-sm table-bordered align-middle mb-0"><thead class="table-light"><tr><th>Método</th><th class="text-end">Ventas</th><th class="text-end">Devoluciones</th><th class="text-end">Egresos</th></tr></thead><tbody>';
    var hayMetodos = false;
    $.each(metodos, function(m, x) {
        hayMetodos = true;
        html += '<tr><td>' + escTurno(m) + '</td><td class="text-end">' + moneyTurno(x.ventas || 0) + '</td><td class="text-end">' + moneyTurno(x.devoluciones || 0) + '</td><td class="text-end">' + moneyTurno(x.egresos || 0) + '</td></tr>';
    });
    if (!hayMetodos) html += '<tr><td colspan="4" class="text-center text-muted">Sin movimientos</td></tr>';
    html += '</tbody></table></div>';

    html += '<h6 class="fw-bold mb-2">Ventas / facturas</h6>';
    html += '<div class="table-responsive mb-3"><table class="table table-sm table-bordered align-middle mb-0"><thead class="table-light"><tr><th>Hora</th><th>Factura</th><th>Cliente</th><th>Pago</th><th class="text-end">Total</th><th class="text-center">Estado</th></tr></thead><tbody>';
    if ((turno.ventas || []).length) {
        $.each(turno.ventas, function(i, v) {
            html += '<tr><td>' + escTurno(v.hora || '') + '</td><td>' + escTurno(v.codigo) + '</td><td>' + escTurno(v.cliente_nombre) + '</td><td>' + escTurno(v.tipo_pago) + '</td><td class="text-end">' + moneyTurno(v.total) + '</td><td class="text-center">' + escTurno(v.estado) + '</td></tr>';
        });
    } else {
        html += '<tr><td colspan="6" class="text-center text-muted">Sin facturas registradas.</td></tr>';
    }
    html += '</tbody></table></div>';

    html += '<h6 class="fw-bold mb-2">Devoluciones</h6>';
    html += '<div class="table-responsive mb-3"><table class="table table-sm table-bordered align-middle mb-0"><thead class="table-light"><tr><th>Hora</th><th>Código</th><th>Pago</th><th class="text-end">Total</th></tr></thead><tbody>';
    if ((turno.devoluciones || []).length) {
        $.each(turno.devoluciones, function(i, d) {
            html += '<tr><td>' + escTurno(fechaHoraTurno(d.created_at)) + '</td><td>' + escTurno(d.codigo) + '</td><td>' + escTurno(d.tipo_pago) + '</td><td class="text-end">' + moneyTurno(d.total) + '</td></tr>';
        });
    } else {
        html += '<tr><td colspan="4" class="text-center text-muted">Sin devoluciones.</td></tr>';
    }
    html += '</tbody></table></div>';

    html += '<h6 class="fw-bold mb-2">Egresos</h6>';
    html += '<div class="table-responsive mb-3"><table class="table table-sm table-bordered align-middle mb-0"><thead class="table-light"><tr><th>Hora</th><th>Pagado a</th><th>Método</th><th class="text-end">Valor</th></tr></thead><tbody>';
    if ((turno.egresos || []).length) {
        $.each(turno.egresos, function(i, e) {
            html += '<tr><td>' + escTurno(fechaHoraTurno(e.created_at)) + '</td><td>' + escTurno(e.pagado_a) + '</td><td>' + escTurno(e.metodo_pago) + '</td><td class="text-end">' + moneyTurno(e.valor) + '</td></tr>';
        });
    } else {
        html += '<tr><td colspan="4" class="text-center text-muted">Sin egresos.</td></tr>';
    }
    html += '</tbody></table></div>';

    $('#detalleTurnoBody').html(html);
}

function imprimirReporteTurnos() {
    if (!reporteTurnos) {
        PNotify.error({ text: 'Primero consulta el reporte.' });
        return;
    }

    var data = reporteTurnos;
    var t = data.totales;
    var esc = escTurno;
    var filasGrupos = '';
    $.each(data.grupos, function(i, g) {
        filasGrupos += '<tr><td>' + esc(etiquetaPeriodo(g.periodo, data.agrupacion)) + '</td>' +
            '<td class="center">' + g.turnos + '</td><td class="center">' + g.turnos_abiertos + '</td><td class="center">' + g.turnos_cerrados + '</td>' +
            '<td class="center">' + g.ventas_cantidad + '</td><td class="right">' + moneyTurno(g.ventas_total) + '</td>' +
            '<td class="right">' + moneyTurno(g.devoluciones_total) + '</td><td class="right">' + moneyTurno(g.egresos_total) + '</td>' +
            '<td class="right">' + moneyTurno(g.efectivo_contado) + '</td><td class="right">' + moneyTurno(g.diferencia) + '</td></tr>';
    });
    if (!filasGrupos) {
        filasGrupos = '<tr><td colspan="10" class="center">Sin turnos en el período.</td></tr>';
    }

    var filasTurnos = '';
    $.each(data.turnos, function(i, x) {
        var cerrado = x.estado === 'CERRADO';
        var turnoAsignado = x.turno_codigo || x.turno_nombre
            ? esc(x.turno_codigo || x.turno_nombre) + (x.turno_nombre ? ' - ' + esc(x.turno_nombre) : '')
            : '-';
        filasTurnos += '<tr><td>' + x.id_turno + '</td><td>' + esc(fechaHoraTurno(x.fecha)) + '</td><td>' + esc(x.cajero_nombre) + '</td>' +
            '<td>' + turnoAsignado + '</td>' +
            '<td>' + fechaHoraTurno(x.abierto_en) + '</td><td>' + fechaHoraTurno(x.cerrado_en) + '</td>' +
            '<td class="center">' + x.ventas_cantidad + '</td><td class="right">' + moneyTurno(x.ventas_total) + '</td>' +
            '<td class="right">' + moneyTurno(x.devoluciones_total) + '</td><td class="right">' + moneyTurno(x.egresos_total) + '</td>' +
            '<td class="right">' + (cerrado ? moneyTurno(x.efectivo_esperado) : '-') + '</td>' +
            '<td class="right">' + (cerrado ? moneyTurno(x.efectivo_contado) : '-') + '</td>' +
            '<td class="right">' + (cerrado ? moneyTurno(x.diferencia) : '-') + '</td>' +
            '<td class="center">' + (cerrado ? 'Cerrado' : 'Abierto') + '</td></tr>';
    });
    if (!filasTurnos) {
        filasTurnos = '<tr><td colspan="14" class="center">Sin turnos en el período.</td></tr>';
    }

    var html = '<!doctype html><html><head><meta charset="utf-8"><title>Reporte de turnos</title><style>' +
        'body{font-family:sans-serif;font-size:11px;color:#222}' +
        'h1{text-align:center;font-size:18px;margin:0 0 4px}h2{font-size:13px;margin:18px 0 6px}' +
        '.subtitle{text-align:center;color:#666;margin:0 0 16px}' +
        'table{width:100%;border-collapse:collapse;margin-bottom:10px}' +
        'th{background:#eee;text-align:left}th,td{padding:5px;border:1px solid #ccc}' +
        '.right{text-align:right}.center{text-align:center}.total{font-weight:bold;background:#f5f5f5}' +
        '</style></head><body>';
    html += '<h1>Reporte de turnos de caja</h1>';
    html += '<p class="subtitle">Del ' + esc(data.inicio) + ' al ' + esc(data.fin) + ' · Agrupado por ' +
        (data.agrupacion === 'dia' ? 'día' : (data.agrupacion === 'mes' ? 'mes' : 'año')) + '</p>';
    html += '<p><strong>Turnos:</strong> ' + t.turnos + ' (' + t.turnos_abiertos + ' abiertos, ' + t.turnos_cerrados + ' cerrados) · ' +
        '<strong>Ventas:</strong> ' + moneyTurno(t.ventas_total) + ' en ' + t.ventas_cantidad + ' facturas · ' +
        '<strong>Diferencia de caja:</strong> ' + moneyTurno(t.diferencia) + '</p>';
    html += '<h2>Resumen por período</h2>';
    html += '<table><thead><tr><th>Período</th><th class="center">Turnos</th><th class="center">Abiertos</th><th class="center">Cerrados</th>' +
        '<th class="center">Facturas</th><th class="right">Ventas</th><th class="right">Devoluciones</th><th class="right">Egresos</th>' +
        '<th class="right">Contado</th><th class="right">Diferencia</th></tr></thead><tbody>' + filasGrupos + '</tbody>' +
        '<tfoot><tr class="total"><td>Total</td><td class="center">' + t.turnos + '</td><td class="center">' + t.turnos_abiertos + '</td>' +
        '<td class="center">' + t.turnos_cerrados + '</td><td class="center">' + t.ventas_cantidad + '</td>' +
        '<td class="right">' + moneyTurno(t.ventas_total) + '</td><td class="right">' + moneyTurno(t.devoluciones_total) + '</td>' +
        '<td class="right">' + moneyTurno(t.egresos_total) + '</td><td class="right">' + moneyTurno(t.efectivo_contado) + '</td>' +
        '<td class="right">' + moneyTurno(t.diferencia) + '</td></tr></tfoot></table>';
    html += '<h2>Detalle de turnos</h2>';
    html += '<table><thead><tr><th>#</th><th>Fecha</th><th>Cajero</th><th>Turno asignado</th><th>Apertura</th><th>Cierre</th><th class="center">Facturas</th>' +
        '<th class="right">Ventas</th><th class="right">Devoluciones</th><th class="right">Egresos</th><th class="right">Esperado</th>' +
        '<th class="right">Contado</th><th class="right">Diferencia</th><th class="center">Estado</th></tr></thead><tbody>' + filasTurnos + '</tbody></table>';
    html += '<p class="subtitle">Generado el ' + new Date().toLocaleString('es-CO') + '</p></body></html>';

    var ventana = window.open('', '_blank');
    if (!ventana) {
        PNotify.error({ text: 'Permite las ventanas emergentes para imprimir el reporte.' });
        return;
    }
    ventana.document.open();
    ventana.document.write(html);
    ventana.document.close();
    ventana.focus();
    ventana.print();
}

$(function() {
    $('#filtroAgrupacion').on('change', function() {
        if ($('#filtroInicio').val() && $('#filtroFin').val()) cargarReporteTurnos();
    });
    $('#filtroInicio, #filtroFin').on('change', function() {
        if ($('#filtroInicio').val() && $('#filtroFin').val()) cargarReporteTurnos();
    });
    $('#collapseResumenTurnos').on('show.bs.collapse hide.bs.collapse', function() {
        var abierto = $(this).hasClass('show');
        $('#iconoResumenTurnos').toggleClass('fa-chevron-down', !abierto).toggleClass('fa-chevron-up', abierto);
    });
    $('#collapseDetalleTurnos').on('show.bs.collapse hide.bs.collapse', function() {
        var abierto = $(this).hasClass('show');
        $('#iconoDetalleTurnos').toggleClass('fa-chevron-down', !abierto).toggleClass('fa-chevron-up', abierto);
    });
    cargarReporteTurnos();
});
</script>
