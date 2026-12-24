<?php
/**
 * Vista: Configuración de descuentos (solo administrador)
 *
 * Configura códigos de descuento por fecha/día/hora/rango, para todos o
 * algunos clientes, y para todos o algunos productos.
 */
$esc = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<style>
.desc-card { border: 0; box-shadow: 0 6px 18px rgba(0,0,0,.06); border-radius: 14px; }
.desc-chip { cursor: pointer; user-select: none; }
.desc-lista { max-height: 260px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: .5rem; }
.desc-lista .form-check { padding: .35rem .5rem .35rem 2rem; border-bottom: 1px solid #f1f3f5; }
.desc-lista .form-check:last-child { border-bottom: 0; }
.desc-lista .form-check:hover { background: #f8f9fa; }
</style>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="fas fa-tags text-primary me-2"></i>Configuración de descuentos</h4>
        <p class="text-muted mb-0">Crea códigos de descuento que el cajero podrá aplicar al facturar</p>
    </div>
    <button class="btn btn-primary rounded-pill px-3" type="button" onclick="nuevoDescuento()">
        <i class="fas fa-plus me-1"></i>Nuevo descuento
    </button>
</div>

<div class="card desc-card mb-4">
    <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
        <h6 class="fw-bold mb-0"><i class="fas fa-list me-2 text-primary"></i>Descuentos configurados</h6>
        <span class="badge bg-secondary" id="descBadgeTotal">0</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Código</th>
                        <th>Nombre</th>
                        <th>Descuento</th>
                        <th>Vigencia</th>
                        <th>Clientes</th>
                        <th>Productos</th>
                        <th class="text-center">Activo</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="tbodyDescuentos">
                    <tr><td colspan="8" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Cargando descuentos...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal de descuento -->
<div class="modal fade" id="modalDescuento" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold"><i class="fas fa-tag me-2"></i><span id="modalDescuentoTitulo">Nuevo descuento</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="formDescuento">
                <input type="hidden" id="d_id" value="0">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label fw-semibold">Nombre <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="d_nombre" maxlength="150" required placeholder="Ej: Descuento navideño 10%">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Código</label>
                            <div class="input-group">
                                <input type="text" class="form-control text-uppercase" id="d_codigo" maxlength="30" placeholder="Se genera solo">
                                <button class="btn btn-outline-secondary" type="button" onclick="generarCodigoDesc()" title="Generar código"><i class="fas fa-sync"></i></button>
                            </div>
                            <small class="text-muted">Único. El cajero lo ingresa en facturación.</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Tipo <span class="text-danger">*</span></label>
                            <select class="form-select" id="d_tipo" onchange="actualizarVistaDescuento()">
                                <option value="PORCENTAJE">Porcentaje (%)</option>
                                <option value="VALOR">Valor fijo ($)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Valor <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text" id="d_valor_prefijo">%</span>
                                <input type="number" class="form-control" id="d_valor" min="0" step="0.01" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Tope máximo <small class="text-muted">(opcional)</small></label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" id="d_tope" min="0" step="0.01" placeholder="Sin tope">
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Descripción <small class="text-muted">(opcional)</small></label>
                            <input type="text" class="form-control" id="d_descripcion" maxlength="255">
                        </div>

                        <div class="col-12">
                            <hr class="my-1">
                            <label class="form-label fw-semibold">Vigencia</label>
                            <div class="d-flex flex-wrap gap-2 mb-2" id="d_ambito_fecha">
                                <button type="button" class="btn btn-sm btn-outline-primary desc-chip" data-valor="SIEMPRE">Siempre</button>
                                <button type="button" class="btn btn-sm btn-outline-primary desc-chip" data-valor="RANGO">Rango de fechas</button>
                                <button type="button" class="btn btn-sm btn-outline-primary desc-chip" data-valor="FECHA">Una fecha</button>
                                <button type="button" class="btn btn-sm btn-outline-primary desc-chip" data-valor="DIA">Un día de la semana</button>
                                <button type="button" class="btn btn-sm btn-outline-primary desc-chip" data-valor="HORA">Rango de horas</button>
                            </div>
                            <div id="d_campo_fecha" class="row g-2 d-none">
                                <div class="col-md-4">
                                    <label class="form-label small">Fecha</label>
                                    <input type="date" class="form-control" id="d_fecha">
                                </div>
                            </div>
                            <div id="d_campo_rango" class="row g-2 d-none">
                                <div class="col-md-4">
                                    <label class="form-label small">Fecha inicial</label>
                                    <input type="date" class="form-control" id="d_fecha_inicio">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Fecha final</label>
                                    <input type="date" class="form-control" id="d_fecha_fin">
                                </div>
                            </div>
                            <div id="d_campo_dia" class="row g-2 d-none">
                                <div class="col-md-4">
                                    <label class="form-label small">Día de la semana</label>
                                    <select class="form-select" id="d_dia_semana">
                                        <option value="">Selecciona...</option>
                                        <option value="1">Lunes</option>
                                        <option value="2">Martes</option>
                                        <option value="3">Miércoles</option>
                                        <option value="4">Jueves</option>
                                        <option value="5">Viernes</option>
                                        <option value="6">Sábado</option>
                                        <option value="7">Domingo</option>
                                    </select>
                                </div>
                            </div>
                            <div id="d_campo_hora" class="row g-2 d-none">
                                <div class="col-md-4">
                                    <label class="form-label small">Hora inicial</label>
                                    <input type="time" class="form-control" id="d_hora_inicio">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Hora final</label>
                                    <input type="time" class="form-control" id="d_hora_fin">
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <hr class="my-1">
                            <label class="form-label fw-semibold">Clientes</label>
                            <div class="d-flex gap-2 mb-2" id="d_ambito_cliente">
                                <button type="button" class="btn btn-sm btn-outline-primary desc-chip" data-valor="TODOS">Todos los clientes</button>
                                <button type="button" class="btn btn-sm btn-outline-primary desc-chip" data-valor="ESPECIFICOS">Clientes específicos</button>
                            </div>
                            <div id="d_clientes_wrap" class="d-none">
                                <input type="text" class="form-control form-control-sm mb-2" id="d_clientes_buscar" placeholder="Buscar cliente..." onkeyup="filtrarLista('d_clientes_lista', this.value)">
                                <div class="desc-lista" id="d_clientes_lista"></div>
                                <small class="text-muted" id="d_clientes_cont">0 seleccionados</small>
                            </div>
                        </div>

                        <div class="col-12">
                            <hr class="my-1">
                            <label class="form-label fw-semibold">Productos</label>
                            <div class="d-flex gap-2 mb-2" id="d_ambito_producto">
                                <button type="button" class="btn btn-sm btn-outline-primary desc-chip" data-valor="TODOS">Todos los productos</button>
                                <button type="button" class="btn btn-sm btn-outline-primary desc-chip" data-valor="ESPECIFICOS">Productos específicos</button>
                            </div>
                            <div id="d_productos_wrap" class="d-none">
                                <input type="text" class="form-control form-control-sm mb-2" id="d_productos_buscar" placeholder="Buscar producto por código o descripción..." onkeyup="filtrarLista('d_productos_lista', this.value)">
                                <div class="desc-lista" id="d_productos_lista"></div>
                                <small class="text-muted" id="d_productos_cont">0 seleccionados</small>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="d_activo" checked>
                                <label class="form-check-label fw-semibold" for="d_activo">Activo</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary px-4"><i class="fas fa-save me-2"></i>Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
var descuentosData = [];
var productosDesc = [];
var clientesDesc = [];
var ambitoFechaSel = 'SIEMPRE';
var ambitoClienteSel = 'TODOS';
var ambitoProductoSel = 'TODOS';

function escD(s) { if (s === null || s === undefined) return ''; return $('<div>').text(s).html(); }
function moneyD(n) { return '$' + parseFloat(n || 0).toLocaleString('es-CO', {minimumFractionDigits:1, maximumFractionDigits:1}); }
function fechaD(v) { if (!v) return ''; var p = String(v).substring(0, 10).split('-'); return p.length === 3 ? (p[2] + '/' + p[1] + '/' + p[0]) : String(v); }

function cargarDescuentos() {
    $('#tbodyDescuentos').html('<tr><td colspan="8" class="text-center py-4"><i class="fas fa-spinner fa-spin"></i></td></tr>');
    $.getJSON(BASE_URL + '/descuentos/configuracion/datos', function(r) {
        if (!r.success) { PNotify.error({ text: r.message || 'No se pudieron cargar los descuentos' }); return; }
        var d = r.data || {};
        descuentosData = d.descuentos || [];
        productosDesc = d.productos || [];
        clientesDesc = d.clientes || [];
        pintarDescuentos(descuentosData);
    }).fail(function(xhr) {
        PNotify.error({ text: (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudieron cargar los descuentos' });
    });
}

function pintarDescuentos(lista) {
    $('#descBadgeTotal').text(lista.length);
    if (!lista.length) {
        $('#tbodyDescuentos').html('<tr><td colspan="8" class="text-center text-muted py-4"><i class="fas fa-tags fa-2x d-block mb-2"></i>No hay descuentos configurados. Crea el primero con "Nuevo descuento".</td></tr>');
        return;
    }
    var html = '';
    $.each(lista, function(i, d) {
        var valor = d.tipo === 'PORCENTAJE' ? (d.valor + '%') : moneyD(d.valor);
        if (d.tope !== null && d.tope !== undefined) valor += ' <small class="text-muted">(tope ' + moneyD(d.tope) + ')</small>';
        var vigencia = '';
        if (d.ambito_fecha === 'FECHA') vigencia = 'Fecha: ' + fechaD(d.fecha);
        else if (d.ambito_fecha === 'RANGO') vigencia = 'Del ' + fechaD(d.fecha_inicio) + ' al ' + fechaD(d.fecha_fin);
        else if (d.ambito_fecha === 'DIA') vigencia = 'Cada ' + escD(d.dia_nombre || '');
        else if (d.ambito_fecha === 'HORA') vigencia = 'De ' + escD(d.hora_inicio || '') + ' a ' + escD(d.hora_fin || '');
        else vigencia = 'Siempre';
        var clientes = d.ambito_cliente === 'TODOS' ? 'Todos' : (d.total_clientes + ' cliente(s)');
        var productos = d.ambito_producto === 'TODOS' ? 'Todos' : (d.total_productos + ' producto(s)');
        var activo = Number(d.activo) === 1
            ? '<span class="badge bg-success">Sí</span>'
            : '<span class="badge bg-secondary">No</span>';
        html += '<tr>' +
            '<td><span class="badge bg-dark" style="letter-spacing:1px">' + escD(d.codigo) + '</span></td>' +
            '<td><strong>' + escD(d.nombre) + '</strong>' + (d.descripcion ? '<br><small class="text-muted">' + escD(d.descripcion) + '</small>' : '') + '</td>' +
            '<td class="fw-semibold text-primary">' + valor + '</td>' +
            '<td><small>' + vigencia + '</small></td>' +
            '<td><small>' + clientes + '</small></td>' +
            '<td><small>' + productos + '</small></td>' +
            '<td class="text-center">' + activo + '</td>' +
            '<td class="text-center text-nowrap">' +
                '<button class="btn btn-sm btn-outline-primary me-1" type="button" onclick="editarDescuento(' + Number(d.id_descuento) + ')" title="Editar"><i class="fas fa-edit"></i></button>' +
                '<button class="btn btn-sm btn-outline-danger" type="button" onclick="eliminarDescuento(' + Number(d.id_descuento) + ')" title="Eliminar"><i class="fas fa-trash"></i></button>' +
            '</td>' +
            '</tr>';
    });
    $('#tbodyDescuentos').html(html);
}

function generarCodigoDesc() {
    var alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    var codigo = 'D';
    for (var i = 0; i < 6; i++) codigo += alfabeto.charAt(Math.floor(Math.random() * alfabeto.length));
    $('#d_codigo').val(codigo);
}

function actualizarVistaDescuento() {
    var tipo = $('#d_tipo').val();
    $('#d_valor_prefijo').text(tipo === 'PORCENTAJE' ? '%' : '$');
    $('#d_valor').attr('max', tipo === 'PORCENTAJE' ? 100 : null);
}

function marcarAmbito(selector, valor) {
    $('#' + selector + ' .desc-chip').each(function() {
        var activo = $(this).data('valor') === valor;
        $(this).toggleClass('btn-primary', activo).toggleClass('btn-outline-primary', !activo);
    });
}

function setAmbitoFecha(valor) {
    ambitoFechaSel = valor;
    marcarAmbito('d_ambito_fecha', valor);
    $('#d_campo_fecha').toggleClass('d-none', valor !== 'FECHA');
    $('#d_campo_rango').toggleClass('d-none', valor !== 'RANGO');
    $('#d_campo_dia').toggleClass('d-none', valor !== 'DIA');
    $('#d_campo_hora').toggleClass('d-none', valor !== 'HORA');
}

function setAmbitoCliente(valor) {
    ambitoClienteSel = valor;
    marcarAmbito('d_ambito_cliente', valor);
    $('#d_clientes_wrap').toggleClass('d-none', valor !== 'ESPECIFICOS');
}

function setAmbitoProducto(valor) {
    ambitoProductoSel = valor;
    marcarAmbito('d_ambito_producto', valor);
    $('#d_productos_wrap').toggleClass('d-none', valor !== 'ESPECIFICOS');
}

function pintarListaClientes(seleccionados) {
    var sel = (seleccionados || []).map(Number);
    var html = '';
    $.each(clientesDesc, function(i, c) {
        var checked = sel.indexOf(Number(c.id_cliente)) !== -1 ? ' checked' : '';
        html += '<div class="form-check"><input class="form-check-input d-cliente" type="checkbox" value="' + c.id_cliente + '" id="dc_' + c.id_cliente + '"' + checked + '>' +
            '<label class="form-check-label" for="dc_' + c.id_cliente + '">' + escD(c.nombre) + ' <small class="text-muted">' + escD(c.documento || '') + '</small></label></div>';
    });
    $('#d_clientes_lista').html(html || '<div class="text-muted p-2 small">No hay clientes activos</div>');
    actualizarContadoresDesc();
}

function pintarListaProductos(seleccionados) {
    var sel = (seleccionados || []).map(Number);
    var html = '';
    $.each(productosDesc, function(i, p) {
        var checked = sel.indexOf(Number(p.id_producto)) !== -1 ? ' checked' : '';
        html += '<div class="form-check"><input class="form-check-input d-producto" type="checkbox" value="' + p.id_producto + '" id="dp_' + p.id_producto + '"' + checked + '>' +
            '<label class="form-check-label" for="dp_' + p.id_producto + '"><span class="badge bg-light text-dark">' + escD(p.codigo) + '</span> ' + escD(p.descripcion) + '</label></div>';
    });
    $('#d_productos_lista').html(html || '<div class="text-muted p-2 small">No hay productos activos</div>');
    actualizarContadoresDesc();
}

function actualizarContadoresDesc() {
    $('#d_clientes_cont').text($('#d_clientes_lista .d-cliente:checked').length + ' seleccionados');
    $('#d_productos_cont').text($('#d_productos_lista .d-producto:checked').length + ' seleccionados');
}

function filtrarLista(idLista, texto) {
    texto = (texto || '').trim().toLowerCase();
    $('#' + idLista + ' .form-check').each(function() {
        var contenido = $(this).text().toLowerCase();
        $(this).toggle(texto === '' || contenido.indexOf(texto) !== -1);
    });
}

function nuevoDescuento() {
    $('#modalDescuentoTitulo').text('Nuevo descuento');
    $('#formDescuento')[0].reset();
    $('#d_id').val(0);
    $('#d_codigo').val('');
    $('#d_tipo').val('PORCENTAJE');
    $('#d_valor').val('');
    $('#d_tope').val('');
    $('#d_activo').prop('checked', true);
    setAmbitoFecha('SIEMPRE');
    setAmbitoCliente('TODOS');
    setAmbitoProducto('TODOS');
    pintarListaClientes([]);
    pintarListaProductos([]);
    actualizarVistaDescuento();
    generarCodigoDesc();
    $('#modalDescuento').modal('show');
}

function editarDescuento(id) {
    var d = descuentosData.find(function(x) { return Number(x.id_descuento) === Number(id); });
    if (!d) { PNotify.error({ text: 'No se encontró el descuento' }); return; }
    $('#modalDescuentoTitulo').text('Editar descuento');
    $('#d_id').val(d.id_descuento);
    $('#d_nombre').val(d.nombre || '');
    $('#d_codigo').val(d.codigo || '');
    $('#d_tipo').val(d.tipo || 'PORCENTAJE');
    $('#d_valor').val(d.valor);
    $('#d_tope').val(d.tope !== null && d.tope !== undefined ? d.tope : '');
    $('#d_descripcion').val(d.descripcion || '');
    $('#d_fecha').val(d.fecha || '');
    $('#d_fecha_inicio').val(d.fecha_inicio || '');
    $('#d_fecha_fin').val(d.fecha_fin || '');
    $('#d_dia_semana').val(d.dia_semana || '');
    $('#d_hora_inicio').val(d.hora_inicio || '');
    $('#d_hora_fin').val(d.hora_fin || '');
    $('#d_activo').prop('checked', Number(d.activo) === 1);
    setAmbitoFecha(d.ambito_fecha || 'SIEMPRE');
    setAmbitoCliente(d.ambito_cliente || 'TODOS');
    setAmbitoProducto(d.ambito_producto || 'TODOS');
    pintarListaClientes(d.clientes || []);
    pintarListaProductos(d.productos || []);
    actualizarVistaDescuento();
    $('#modalDescuento').modal('show');
}

$('#formDescuento').on('submit', function(e) {
    e.preventDefault();
    var data = {
        id_descuento: parseInt($('#d_id').val(), 10) || 0,
        nombre: ($('#d_nombre').val() || '').trim(),
        codigo: ($('#d_codigo').val() || '').trim(),
        tipo: $('#d_tipo').val(),
        valor: parseFloat($('#d_valor').val()) || 0,
        tope: $('#d_tope').val(),
        descripcion: ($('#d_descripcion').val() || '').trim(),
        ambito_fecha: ambitoFechaSel,
        fecha: $('#d_fecha').val() || null,
        fecha_inicio: $('#d_fecha_inicio').val() || null,
        fecha_fin: $('#d_fecha_fin').val() || null,
        dia_semana: $('#d_dia_semana').val() || null,
        hora_inicio: $('#d_hora_inicio').val() || null,
        hora_fin: $('#d_hora_fin').val() || null,
        ambito_cliente: ambitoClienteSel,
        ambito_producto: ambitoProductoSel,
        clientes: $('#d_clientes_lista .d-cliente:checked').map(function() { return parseInt($(this).val(), 10); }).get(),
        productos: $('#d_productos_lista .d-producto:checked').map(function() { return parseInt($(this).val(), 10); }).get(),
        activo: $('#d_activo').is(':checked') ? 1 : 0
    };
    if (!data.nombre) { PNotify.error({ text: 'El nombre es obligatorio' }); return; }
    if (!(data.valor > 0)) { PNotify.error({ text: 'El valor debe ser mayor que cero' }); return; }

    $.ajax({
        url: BASE_URL + '/descuentos/configuracion/guardar',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify(data),
        success: function(r) {
            if (r.success) {
                $('#modalDescuento').modal('hide');
                PNotify.success({ text: r.message || 'Descuento guardado' });
                cargarDescuentos();
            } else {
                PNotify.error({ text: r.message || 'No se pudo guardar' });
            }
        },
        error: function(xhr) {
            PNotify.error({ text: (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo guardar el descuento' });
        }
    });
});

function eliminarDescuento(id) {
    if (!confirm('¿Eliminar este descuento? Los códigos ya usados en facturas no se borran.')) return;
    $.ajax({
        url: BASE_URL + '/descuentos/configuracion/eliminar',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify({ id_descuento: id }),
        success: function(r) {
            if (r.success) { PNotify.success({ text: r.message || 'Descuento eliminado' }); cargarDescuentos(); }
            else { PNotify.error({ text: r.message || 'No se pudo eliminar' }); }
        },
        error: function(xhr) {
            PNotify.error({ text: (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo eliminar el descuento' });
        }
    });
}

$(function() {
    cargarDescuentos();
    $('#d_ambito_fecha').on('click', '.desc-chip', function() { setAmbitoFecha($(this).data('valor')); });
    $('#d_ambito_cliente').on('click', '.desc-chip', function() { setAmbitoCliente($(this).data('valor')); });
    $('#d_ambito_producto').on('click', '.desc-chip', function() { setAmbitoProducto($(this).data('valor')); });
    $(document).on('change', '#d_clientes_lista .d-cliente, #d_productos_lista .d-producto', actualizarContadoresDesc);
});
</script>
