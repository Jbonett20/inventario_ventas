<?php
$diasSemana = $diasSemana ?? [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
$esc = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<style>
.turno-card { border: 0; box-shadow: 0 6px 18px rgba(0,0,0,.06); border-radius: 14px; }
.turno-dia { cursor: pointer; user-select: none; }
.turno-dia input { pointer-events: none; }
.turno-cajero-estado { font-size: 11px; }
</style>

<div class="row">
    <div class="col-12">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
            <div>
                <h4 class="fw-bold mb-1"><i class="fas fa-clock text-primary me-2"></i>Configuración de turnos</h4>
                <p class="text-muted mb-0">Cajeros y administradores activos: crea y abre turnos con su base diaria</p>
            </div>
            <button class="btn btn-primary rounded-pill px-3" type="button" onclick="nuevoTurnoConfig()">
                <i class="fas fa-plus me-1"></i>Nuevo turno
            </button>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-xl-5">
        <div class="card turno-card h-100">
            <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0"><i class="fas fa-users me-2 text-primary"></i>Cajeros y administradores activos</h6>
                <span class="badge bg-primary bg-opacity-10 text-primary" id="badgeCajerosActivos">0</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Cajero / Administrador</th>
                                <th>Turno actual</th>
                                <th>Base</th>
                                <th>Último turno configurado</th>
                                <th class="text-center">Estado</th>
                                <th class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyCajeros">
                            <tr><td colspan="6" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Cargando cajeros...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-7">
        <div class="card turno-card h-100">
            <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0"><i class="fas fa-list me-2 text-primary"></i>Turnos configurados</h6>
                <span class="badge bg-secondary" id="badgeTurnosConfig">0</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Código</th>
                                <th>Cajero</th>
                                <th>Turno</th>
                                <th>Horario</th>
                                <th class="text-end">Base diaria</th>
                                <th>Días</th>
                                <th class="text-center">Activo</th>
                                <th class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyTurnosConfig">
                            <tr><td colspan="8" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i>Cargando turnos...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal de turno configurado -->
<div class="modal fade" id="modalTurnoConfig" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold"><i class="fas fa-clock me-2"></i><span id="modalTurnoConfigTitle">Nuevo turno</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="formTurnoConfig">
                <input type="hidden" name="id_turno_config" id="tc_id" value="0">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Cajero o administrador asignado <span class="text-danger">*</span></label>
                            <select class="form-select" name="id_usuario" id="tc_usuario" required>
                                <option value="">Selecciona un cajero o administrador activo</option>
                            </select>
                            <small class="text-muted">Cada turno es único y se asigna a un cajero o administrador. Puedes crear otro turno para ese usuario o programarlo para toda la semana.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Código del turno</label>
                            <input type="text" class="form-control" id="tc_codigo" readonly placeholder="Se genera al guardar" style="letter-spacing:2px;font-weight:700">
                            <small class="text-muted">Código único de letras y números (se genera automáticamente).</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Nombre del turno</label>
                            <input type="text" class="form-control bg-light" name="nombre" id="tc_nombre" maxlength="100" placeholder="Se genera automáticamente" readonly>
                            <small class="text-muted">Se genera con el nombre del cajero y la fecha de creación.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Base diaria <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" name="base_diaria" id="tc_base" min="0" step="0.01" value="0" required>
                            </div>
                            <small class="text-muted">Monto con el que el cajero inicia el turno.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Hora de inicio <span class="text-danger">*</span></label>
                            <input type="time" class="form-control" name="hora_inicio" id="tc_inicio" value="08:00" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Hora de fin <span class="text-danger">*</span></label>
                            <input type="time" class="form-control" name="hora_fin" id="tc_fin" value="16:00" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Días de la semana <span class="text-danger">*</span></label>
                            <div class="d-flex flex-wrap gap-2" id="tc_dias">
                                <?php foreach ($diasSemana as $num => $nombre): ?>
                                <label class="btn btn-outline-primary btn-sm rounded-pill turno-dia" for="tc_dia_<?= (int)$num ?>">
                                    <input type="checkbox" class="form-check-input d-none" id="tc_dia_<?= (int)$num ?>" name="dias_semana[]" value="<?= (int)$num ?>" checked>
                                    <?= $esc($nombre) ?>
                                </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="mt-2 d-flex gap-2">
                                <button type="button" class="btn btn-link btn-sm p-0" onclick="marcarDias(true)">Todos</button>
                                <button type="button" class="btn btn-link btn-sm p-0" onclick="marcarDias(false)">Ninguno</button>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="activo" id="tc_activo" value="1" checked>
                                <label class="form-check-label fw-semibold" for="tc_activo">Turno activo (disponible para los cajeros)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary px-4"><i class="fas fa-save me-2"></i>Guardar turno</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
var turnosConfigData = [];
var cajerosActivosData = [];
var codigoSugerido = '';

function cargarSelectCajeros(seleccionado) {
    var $sel = $('#tc_usuario');
    $sel.html('<option value="">Selecciona un cajero o administrador activo</option>');
    $.each(cajerosActivosData, function(i, c) {
        var texto = c.nombre_completo + ' (' + c.nombre_usuario + ')';
        $sel.append($('<option>').val(c.id_usuario).text(texto));
    });
    if (seleccionado) $sel.val(String(seleccionado));
}

function escCfg(s) { if (s === null || s === undefined) return ''; return $('<div>').text(s).html(); }
function moneyCfg(n) { return '$' + parseFloat(n || 0).toLocaleString('es-CO', {minimumFractionDigits: 1, maximumFractionDigits: 1}); }

function cargarDatosTurnos() {
    $.getJSON(BASE_URL + '/turnos/configuracion/datos')
        .done(function(r) {
            if (!r.success) {
                PNotify.error({ text: r.message || 'No se pudieron cargar los datos de turnos.' });
                return;
            }
            turnosConfigData = r.data.turnos || [];
            cajerosActivosData = r.data.cajeros || [];
            codigoSugerido = r.data.codigo_sugerido || '';
            renderCajerosActivos(cajerosActivosData);
            renderTurnosConfig(turnosConfigData);
        })
        .fail(function(xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudieron cargar los datos de turnos.';
            $('#tbodyCajeros').html('<tr><td colspan="4" class="text-center text-danger py-4">' + escCfg(msg) + '</td></tr>');
            $('#tbodyTurnosConfig').html('<tr><td colspan="6" class="text-center text-danger py-4">' + escCfg(msg) + '</td></tr>');
            PNotify.error({ text: msg });
        });
}

function renderCajerosActivos(cajeros) {
    $('#badgeCajerosActivos').text(cajeros.length);
    if (!cajeros.length) {
        $('#tbodyCajeros').html('<tr><td colspan="6" class="text-center text-muted py-4">No hay cajeros activos registrados.</td></tr>');
        return;
    }
    var html = '';
    $.each(cajeros, function(i, c) {
        var estado = c.estado_turno || 'SIN_TURNO';
        var badge;
        if (estado === 'ABIERTO') badge = '<span class="badge bg-success">Activo</span>';
        else if (estado === 'PAUSADO') badge = '<span class="badge bg-warning text-dark">En pausa</span>';
        else badge = '<span class="badge bg-secondary">Sin turno</span>';

        var turnoActual = '—';
        if (estado !== 'SIN_TURNO') {
            turnoActual = '<strong>#' + c.id_turno + '</strong>';
            if (c.turno_codigo || c.turno_nombre) {
                turnoActual += ' <span class="badge bg-primary bg-opacity-10 text-primary">' + escCfg(c.turno_codigo || c.turno_nombre) + '</span>';
            }
            if (c.hora_inicio && c.hora_fin) turnoActual += '<br><small class="text-muted">' + escCfg(c.hora_inicio) + ' - ' + escCfg(c.hora_fin) + '</small>';
        }
        var base = '—';
        if (estado !== 'SIN_TURNO' && c.base_diaria !== null) base = moneyCfg(c.base_diaria);
        else if (c.base_diaria !== null) base = '<small class="text-muted">' + moneyCfg(c.base_diaria) + '</small>';

        var configurado = '<span class="text-muted">Sin configurar</span>';
        if (c.config_id) {
            configurado = '<span class="badge bg-info bg-opacity-10 text-info">' + escCfg(c.config_codigo) + '</span>' +
                '<br><small class="text-muted">' + escCfg(c.config_nombre) + '</small>';
        }

        var acciones = '—';
        if (estado === 'ABIERTO') {
            acciones = '<button class="btn btn-sm btn-outline-warning" type="button" onclick="pausarTurnoAdmin(' + c.id_usuario + ')" title="Pausar turno"><i class="fas fa-pause"></i> Pausar</button>';
        } else if (estado === 'PAUSADO') {
            acciones = '<button class="btn btn-sm btn-success" type="button" onclick="reanudarTurnoAdmin(' + c.id_usuario + ')" title="Reanudar turno"><i class="fas fa-play"></i> Reanudar</button>';
        }

        html += '<tr>' +
            '<td><strong>' + escCfg(c.nombre_completo) + '</strong><br><small class="text-muted">' + escCfg(c.nombre_usuario) + '</small></td>' +
            '<td>' + turnoActual + '</td>' +
            '<td class="text-end">' + base + '</td>' +
            '<td>' + configurado + '</td>' +
            '<td class="text-center">' + badge + '</td>' +
            '<td class="text-center text-nowrap">' + acciones + '</td>' +
            '</tr>';
    });
    $('#tbodyCajeros').html(html);
}

function renderTurnosConfig(turnos) {
    $('#badgeTurnosConfig').text(turnos.length);
    if (!turnos.length) {
        $('#tbodyTurnosConfig').html('<tr><td colspan="8" class="text-center text-muted py-4">No hay turnos configurados. Crea el primero con "Nuevo turno".</td></tr>');
        return;
    }
    var html = '';
    $.each(turnos, function(i, t) {
        var dias = (t.dias_nombres || []).map(function(d) { return escCfg(d.substring(0, 3)); }).join(', ');
        var activo = Number(t.activo) === 1
            ? '<span class="badge bg-success">Sí</span>'
            : '<span class="badge bg-secondary">No</span>';
        var estadoAbierto = t.turno_abierto_estado || '';
        var abierto = estadoAbierto === 'ABIERTO' || estadoAbierto === 'PAUSADO';
        // Un turno en pausa solo "pertenece" a esta fila si fue abierto con esta misma configuración.
        if (estadoAbierto === 'PAUSADO' && Number(t.turno_abierto_config) !== Number(t.id_turno_config)) {
            abierto = false;
        }
        var botonEstado;
        if (abierto) {
            botonEstado = estadoAbierto === 'PAUSADO'
                ? '<button class="btn btn-sm btn-warning me-1" type="button" disabled title="El turno de este cajero está en pausa"><i class="fas fa-pause-circle"></i> En pausa</button>'
                : '<button class="btn btn-sm btn-success me-1" type="button" disabled title="El turno de este cajero está abierto"><i class="fas fa-check-circle"></i> Abierto</button>';
        } else if (Number(t.activo) === 1) {
            botonEstado = '<button class="btn btn-sm btn-outline-success me-1" type="button" onclick="abrirTurnoAdmin(' + Number(t.id_turno_config) + ')" title="Abrir este turno"><i class="fas fa-play"></i> Abrir</button>';
        } else {
            botonEstado = '<button class="btn btn-sm btn-outline-secondary me-1" type="button" disabled title="Activa el turno para poder abrirlo"><i class="fas fa-ban"></i> Inactivo</button>';
        }
        html += '<tr>' +
            '<td><span class="badge bg-dark" style="letter-spacing:1px">' + escCfg(t.codigo) + '</span></td>' +
            '<td>' + escCfg(t.cajero_nombre || '—') + '<br><small class="text-muted">' + escCfg(t.cajero_usuario || '') + '</small></td>' +
            '<td><strong>' + escCfg(t.nombre) + '</strong></td>' +
            '<td>' + escCfg(t.hora_inicio) + ' - ' + escCfg(t.hora_fin) + '</td>' +
            '<td class="text-end fw-semibold text-primary">' + moneyCfg(t.base_diaria) + '</td>' +
            '<td><small>' + dias + '</small></td>' +
            '<td class="text-center">' + activo + '</td>' +
            '<td class="text-center text-nowrap">' +
                botonEstado +
                '<button class="btn btn-sm btn-outline-primary me-1" type="button" onclick="editarTurnoConfig(' + Number(t.id_turno_config) + ')" title="Editar"><i class="fas fa-edit"></i></button>' +
                '<button class="btn btn-sm btn-outline-danger" type="button" onclick="eliminarTurnoConfig(' + Number(t.id_turno_config) + ')" title="Eliminar"><i class="fas fa-trash"></i></button>' +
            '</td>' +
            '</tr>';
    });
    $('#tbodyTurnosConfig').html(html);
}

function actualizarBotonesDias() {
    $('#tc_dias .turno-dia').each(function() {
        var checked = $(this).find('input[type="checkbox"]').is(':checked');
        $(this).toggleClass('btn-primary', checked).toggleClass('btn-outline-primary', !checked);
    });
}

function marcarDias(valor) {
    $('#tc_dias input[type="checkbox"]').prop('checked', valor);
    actualizarBotonesDias();
}

function nuevoTurnoConfig() {
    $('#modalTurnoConfigTitle').text('Nuevo turno');
    $('#formTurnoConfig')[0].reset();
    $('#tc_id').val(0);
    cargarSelectCajeros('');
    $('#tc_codigo').val(codigoSugerido || '');
    $('#tc_nombre').val('');
    $('#tc_inicio').val('08:00');
    $('#tc_fin').val('16:00');
    $('#tc_activo').prop('checked', true);
    marcarDias(true);
    $('#modalTurnoConfig').modal('show');
}

function editarTurnoConfig(id) {
    var t = turnosConfigData.find(function(x) { return Number(x.id_turno_config) === Number(id); });
    if (!t) return;
    $('#modalTurnoConfigTitle').text('Editar turno');
    $('#tc_id').val(t.id_turno_config);
    cargarSelectCajeros(t.id_usuario);
    $('#tc_codigo').val(t.codigo || '');
    $('#tc_nombre').val(t.nombre || '');
    $('#tc_base').val(t.base_diaria);
    $('#tc_inicio').val(t.hora_inicio);
    $('#tc_fin').val(t.hora_fin);
    $('#tc_activo').prop('checked', Number(t.activo) === 1);
    $('#tc_dias input[type="checkbox"]').each(function() {
        $(this).prop('checked', (t.dias || []).indexOf(Number($(this).val())) !== -1);
    });
    actualizarBotonesDias();
    $('#modalTurnoConfig').modal('show');
}

function pausarTurnoAdmin(idUsuario) {
    if (!confirm('¿Pausar el turno de este cajero? Mientras esté en pausa no podrá facturar.')) return;
    $.ajax({
        url: BASE_URL + '/turnos/configuracion/pausar',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify({ id_usuario: idUsuario }),
        success: function(r) {
            if (r.success) {
                PNotify.success({ text: r.message || 'Turno pausado' });
                cargarDatosTurnos();
            } else {
                PNotify.error({ text: r.message || 'No se pudo pausar el turno' });
            }
        },
        error: function(xhr) {
            PNotify.error({ text: (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo pausar el turno' });
        }
    });
}

function reanudarTurnoAdmin(idUsuario) {
    $.ajax({
        url: BASE_URL + '/turnos/configuracion/reanudar',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify({ id_usuario: idUsuario }),
        success: function(r) {
            if (r.success) {
                PNotify.success({ text: r.message || 'Turno reanudado' });
                cargarDatosTurnos();
            } else {
                PNotify.error({ text: r.message || 'No se pudo reanudar el turno' });
            }
        },
        error: function(xhr) {
            PNotify.error({ text: (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo reanudar el turno' });
        }
    });
}

function abrirTurnoAdmin(id) {
    var t = turnosConfigData.find(function(x) { return Number(x.id_turno_config) === Number(id); });
    if (!t) return;
    if (!confirm('¿Abrir el turno ' + (t.codigo || '') + ' para ' + (t.cajero_nombre || 'el cajero asignado') + '?\\n\\nSe cargará la base diaria de $' + moneyCfg(t.base_diaria) + '.')) return;
    $.ajax({
        url: BASE_URL + '/turnos/configuracion/abrir',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify({ id_turno_config: id }),
        success: function(r) {
            if (r.success) {
                PNotify.success({ text: r.message || 'Turno abierto' });
                cargarDatosTurnos();
            } else {
                PNotify.error({ text: r.message || 'No se pudo abrir el turno' });
            }
        },
        error: function(xhr) {
            PNotify.error({ text: (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo abrir el turno' });
        }
    });
}

function eliminarTurnoConfig(id) {
    if (!confirm('¿Eliminar este turno configurado?')) return;
    $.ajax({
        url: BASE_URL + '/turnos/configuracion/eliminar',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify({ id_turno_config: id }),
        success: function(r) {
            if (r.success) {
                PNotify.success({ text: r.message || 'Turno eliminado' });
                cargarDatosTurnos();
            } else {
                PNotify.error({ text: r.message || 'No se pudo eliminar el turno' });
            }
        },
        error: function(xhr) {
            PNotify.error({ text: (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo eliminar el turno' });
        }
    });
}

$(function() {
    $('#tc_dias').on('click', '.turno-dia', function(e) {
        e.preventDefault();
        var cb = $(this).find('input[type="checkbox"]');
        cb.prop('checked', !cb.is(':checked'));
        actualizarBotonesDias();
    });

    $('#formTurnoConfig').on('submit', function(e) {
        e.preventDefault();
        var dias = [];
        $('#tc_dias input[type="checkbox"]:checked').each(function() { dias.push(Number($(this).val())); });
        var data = {
            id_turno_config: Number($('#tc_id').val()) || 0,
            id_usuario: Number($('#tc_usuario').val()) || 0,
            nombre: $('#tc_nombre').val().trim(),
            base_diaria: Number($('#tc_base').val()),
            hora_inicio: $('#tc_inicio').val(),
            hora_fin: $('#tc_fin').val(),
            dias_semana: dias,
            activo: $('#tc_activo').is(':checked') ? 1 : 0
        };
        if (!data.id_usuario) { PNotify.error({ text: 'Selecciona el cajero o administrador al que pertenece el turno.' }); return; }
        if (!Number.isFinite(data.base_diaria) || data.base_diaria < 0) { PNotify.error({ text: 'Ingresa una base diaria válida.' }); return; }
        if (!data.hora_inicio || !data.hora_fin) { PNotify.error({ text: 'Indica la hora de inicio y fin.' }); return; }
        if (!dias.length) { PNotify.error({ text: 'Selecciona al menos un día de la semana.' }); return; }

        $.ajax({
            url: BASE_URL + '/turnos/configuracion/guardar',
            method: 'POST',
            contentType: 'application/json',
            data: JSON.stringify(data),
            success: function(r) {
                if (r.success) {
                    $('#modalTurnoConfig').modal('hide');
                    PNotify.success({ text: r.message || 'Turno guardado' });
                    cargarDatosTurnos();
                } else {
                    PNotify.error({ text: r.message || 'No se pudo guardar el turno' });
                }
            },
            error: function(xhr) {
                PNotify.error({ text: (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo guardar el turno' });
            }
        });
    });

    cargarDatosTurnos();
    actualizarBotonesDias();
});
</script>