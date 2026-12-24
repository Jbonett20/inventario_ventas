<?php
$resumen = $turno['resumen'] ?? null;
$dinero = static fn(mixed $valor): string => '$' . number_format((float)$valor, 0, ',', '.');
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Mi caja · <?= \SIG\Core\View::esc($username ?? 'Cajero') ?></h4>
        <p class="text-muted mb-0">Solo ventas y movimientos de tu turno</p>
    </div>
    <span class="badge bg-primary bg-opacity-10 text-primary p-2 px-3 rounded-pill">
        <i class="fas fa-calendar me-1"></i><?= date('d/m/Y') ?>
    </span>
</div>

<?php if ($turno === null || $resumen === null): ?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body text-center py-5">
        <i class="fas fa-cash-register fa-2x text-muted mb-3"></i>
        <h5 class="fw-bold">No tienes turno activo</h5>
        <p class="text-muted">No puedes registrar ventas ni egresos hasta que tengas un turno abierto con su base diaria.</p>
        <div class="alert alert-warning d-inline-block py-2 mb-0 small">
            <i class="fas fa-info-circle me-1"></i>
            <?php if (\SIG\Middleware\RoleMiddleware::isAdmin()): ?>
                Crea y abre tu propio turno en <a href="<?= $basePath ?>/turnos/configuracion" class="fw-semibold">Configuración de Turnos</a>.
            <?php else: ?>
                Solicita al administrador que configure y active tu turno en <strong>Configuración de Turnos</strong>.
            <?php endif; ?>
        </div>
    </div>
</div>
<?php else: ?>
<div class="alert alert-success d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="fas fa-cash-register me-1"></i>Turno <strong>#<?= (int)$turno['id_turno'] ?></strong> abierto · Base inicial: <strong><?= $dinero($turno['base_inicial']) ?></strong></span>
    <a href="<?= $basePath ?>/facturacion" class="btn btn-sm btn-primary"><i class="fas fa-plus me-1"></i>Ir a facturar</a>
</div>
<div class="row g-3 mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small class="text-muted d-block">Ventas del turno</small>
            <h4 class="fw-bold text-primary mb-1"><?= $dinero($resumen['ventas_total']) ?></h4>
            <small class="text-muted"><?= (int)$resumen['ventas_cantidad'] ?> factura(s) activa(s)</small>
        </div></div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small class="text-muted d-block">Ventas en efectivo</small>
            <h4 class="fw-bold text-success mb-1"><?= $dinero($resumen['ventas_efectivo']) ?></h4>
            <small class="text-muted">Netas del cambio</small>
        </div></div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small class="text-muted d-block">Egresos del turno</small>
            <h4 class="fw-bold text-danger mb-1"><?= $dinero($resumen['egresos_total']) ?></h4>
            <small class="text-muted">Solo egresos registrados por ti</small>
        </div></div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small class="text-muted d-block">Efectivo esperado</small>
            <h4 class="fw-bold text-primary mb-1"><?= $dinero($resumen['efectivo_esperado']) ?></h4>
            <small class="text-muted">Para el cierre de tu turno</small>
        </div></div>
    </div>
</div>
<?php if (!empty($resumen['medios_no_efectivos'])): ?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white border-0 py-3"><h5 class="fw-bold mb-0">Otros medios de pago de tu turno</h5></div>
    <div class="card-body p-0"><div class="table-responsive">
        <table class="table mb-0"><thead class="table-light"><tr><th>Medio</th><th class="text-end">Ventas</th><th class="text-end">Egresos</th></tr></thead><tbody>
        <?php foreach ($resumen['medios_no_efectivos'] as $medio): ?>
        <tr><td><?= \SIG\Core\View::esc($medio['metodo']) ?></td><td class="text-end"><?= $dinero($medio['ventas']) ?></td><td class="text-end"><?= $dinero($medio['egresos']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
    </div></div>
</div>
<?php endif; ?>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
        <h5 class="fw-bold mb-0"><i class="fas fa-receipt text-primary me-2"></i>Ventas de hoy de mi turno</h5>
        <div class="d-flex gap-2">
            <a href="<?= $basePath ?>/facturacion/historial" class="btn btn-sm btn-outline-primary">Historial de facturas</a>
            <a href="<?= $basePath ?>/balance-diario" class="btn btn-sm btn-outline-primary">Mi balance diario</a>
        </div>
    </div>
    <div class="card-body p-0"><div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th># Factura</th><th>Cliente</th><th>Total</th><th>Pago</th><th>Hora</th><th>Estado</th></tr></thead>
            <tbody id="tbodyVentasTurno"><tr><td colspan="6" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin fa-2x d-block mb-2"></i>Cargando...</td></tr></tbody>
        </table>
    </div></div>
</div>

<script>
$(function() {
    function esc(valor) { return $('<div>').text(valor || '').html(); }
    $.getJSON(BASE_URL + '/api/dashboard/ultimas-ventas', { limite: 10 }).done(function(r) {
        if (!r.success || !r.data) return;
        var ventas = r.data.ventas || [];
        var html = '';
        if (!ventas.length) {
            html = '<tr><td colspan="6" class="text-center text-muted py-4">Aún no hay ventas en tu turno abierto.</td></tr>';
        } else {
            $.each(ventas, function(i, v) {
                html += '<tr><td class="fw-bold">' + esc(v.codigo) + '</td>' +
                    '<td>' + esc(v.cliente) + '</td>' +
                    '<td class="fw-bold">$' + (Number(v.total) || 0).toLocaleString('es-CO') + '</td>' +
                    '<td>' + esc(v.tipo_pago) + '</td>' +
                    '<td>' + esc((v.hora || '').substring(0, 5)) + '</td>' +
                    '<td>' + (v.estado === 'ANULADA' ? 'Anulada' : 'Activa') + '</td></tr>';
            });
        }
        $('#tbodyVentasTurno').html(html);
    }).fail(function() {
        $('#tbodyVentasTurno').html('<tr><td colspan="6" class="text-center text-muted py-4">No se pudieron cargar las ventas.</td></tr>');
    });
});
</script>
