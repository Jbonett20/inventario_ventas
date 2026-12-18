<?php
// Pruebas de integración en memoria: no escriben en la base de datos de la aplicación.
define('SIG_TESTING', true);
require dirname(__DIR__) . '/vendor/autoload.php';

use SIG\Core\Database;
use SIG\Core\Session;

final class TestFailure extends RuntimeException {}
function expect(bool $cond, string $msg): void { if (!$cond) throw new TestFailure($msg); }
function same(mixed $expected, mixed $actual, string $msg): void { if ($expected !== $actual) throw new TestFailure($msg . ' (esperado ' . json_encode($expected) . ', recibido ' . json_encode($actual) . ')'); }
function money(float $expected, mixed $actual, string $msg): void { if (abs($expected - (float)$actual) > 0.009) throw new TestFailure($msg . " (esperado $expected, recibido " . json_encode($actual) . ')'); }

$pdo = new PDO('sqlite::memory:');
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->sqliteCreateFunction('CURDATE', static fn(): string => date('Y-m-d'), 0);
$pdo->sqliteCreateFunction('NOW', static fn(): string => date('Y-m-d H:i:s'), 0);
$pdo->sqliteCreateFunction('CONCAT_WS', static fn(string $separator, ...$values): string => implode($separator, array_filter($values, static fn($v): bool => $v !== null)), -1);
$pdo->sqliteCreateFunction('GREATEST', static fn(...$values): mixed => max($values), -1);
$pdo->exec(<<<'SQL'
CREATE TABLE vb_usuarios (id_usuario INTEGER PRIMARY KEY, nombre_usuario TEXT, nombre_completo TEXT, tipo INTEGER, password_hash TEXT);
CREATE TABLE vb_clientes (id_cliente INTEGER PRIMARY KEY, documento TEXT, nombre TEXT, direccion TEXT, activo INTEGER DEFAULT 1);
CREATE TABLE vb_empresa (id_empresa INTEGER PRIMARY KEY, nombre TEXT, nit TEXT, mostrar_fe INTEGER DEFAULT 1);
CREATE TABLE vb_turnos_caja (id_turno INTEGER PRIMARY KEY, id_usuario INTEGER NOT NULL, fecha TEXT NOT NULL, base_inicial NUMERIC NOT NULL, abierto_en TEXT DEFAULT CURRENT_TIMESTAMP, cerrado_en TEXT, estado TEXT DEFAULT 'ABIERTO', efectivo_esperado NUMERIC, efectivo_contado NUMERIC, diferencia NUMERIC);
CREATE TABLE vb_facturas (id_factura INTEGER PRIMARY KEY, uuid TEXT, codigo INTEGER, id_empresa INTEGER DEFAULT 1, id_cliente INTEGER, id_vendedor INTEGER, id_turno INTEGER REFERENCES vb_turnos_caja(id_turno), id_credito INTEGER, id_vendedor_registrado INTEGER, fecha TEXT, hora TEXT, tipo TEXT, tipo_pago TEXT, subtotal NUMERIC, total_iva NUMERIC, total NUMERIC, pago_recibido NUMERIC, cambio NUMERIC, descuento NUMERIC DEFAULT 0, ganancia NUMERIC DEFAULT 0, cufe TEXT, qr TEXT, estado TEXT DEFAULT 'ACTIVA', observaciones TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE vb_facturas_pagos (id_pago INTEGER PRIMARY KEY, id_factura INTEGER REFERENCES vb_facturas(id_factura), metodo TEXT, monto NUMERIC, referencia TEXT, id_usuario INTEGER, id_turno INTEGER, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE vb_detalle_facturas (id_detalle INTEGER PRIMARY KEY, id_factura INTEGER REFERENCES vb_facturas(id_factura), id_producto INTEGER, descripcion TEXT, cantidad_unidad INTEGER DEFAULT 0, cantidad_fraccion INTEGER DEFAULT 0, cantidad_intermedia INTEGER DEFAULT 0, cantidad_decimal NUMERIC DEFAULT 0, unidades_inventario NUMERIC DEFAULT 0, precio_unitario NUMERIC, iva NUMERIC, iva_valor NUMERIC, subtotal NUMERIC, total NUMERIC);
CREATE TABLE vb_productos (id_producto INTEGER PRIMARY KEY, codigo TEXT, descripcion TEXT, valor_compra NUMERIC, valor_unidad NUMERIC, valor_venta NUMERIC, tipo_venta TEXT DEFAULT 'UNIDAD', unidad_cerrada INTEGER DEFAULT 1, fraccion INTEGER DEFAULT 0, unidades_intermedias INTEGER DEFAULT 0, unidades_por_intermedio INTEGER DEFAULT 1, valor_intermedio NUMERIC DEFAULT 0, activo INTEGER DEFAULT 1, rentabilidad NUMERIC DEFAULT 0, cantidad_por_unidad INTEGER DEFAULT 1, presentacion TEXT, stock_minimo INTEGER DEFAULT 0, unidad_medida TEXT, id_iva INTEGER DEFAULT 1, nombre_intermedio TEXT);
CREATE TABLE vb_inventario (id_producto INTEGER PRIMARY KEY, unidad INTEGER, fraccion NUMERIC DEFAULT 0);
CREATE TABLE vb_movimientos_inventario (id_movimiento INTEGER PRIMARY KEY, id_producto INTEGER, tipo TEXT, unidad INTEGER, fraccion NUMERIC, unidad_resultante INTEGER, fraccion_resultante NUMERIC, observacion TEXT, id_usuario INTEGER, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE vb_creditos (id_credito INTEGER PRIMARY KEY, codigo TEXT, id_cliente INTEGER, id_usuario INTEGER, valor_total NUMERIC, valor_aumento NUMERIC DEFAULT 0, saldo_pendiente NUMERIC, fecha_inicio TEXT, fecha_fin TEXT, estado TEXT, motivo_inhabilitado TEXT, fecha_inhabilitado TEXT, id_usuario_inhabilitado INTEGER, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE vb_creditos_abonos (id_abono INTEGER PRIMARY KEY, id_credito INTEGER REFERENCES vb_creditos(id_credito), valor NUMERIC, fecha TEXT, id_usuario INTEGER, observacion TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE vb_tipos_egreso (id_tipo_egreso INTEGER PRIMARY KEY, codigo TEXT, nombre TEXT, concepto TEXT DEFAULT '', activo INTEGER DEFAULT 1);
CREATE TABLE vb_ivas (id_iva INTEGER PRIMARY KEY, iva NUMERIC);
CREATE TABLE vb_categorias (id_categoria INTEGER PRIMARY KEY, nombre TEXT);
CREATE TABLE vb_proveedores (id_proveedor INTEGER PRIMARY KEY, nombre TEXT);
CREATE TABLE vb_lotes (id_lote INTEGER PRIMARY KEY, id_producto INTEGER, fecha_vencimiento TEXT, cantidad INTEGER);
CREATE TABLE vb_vendedores (id_vendedor INTEGER PRIMARY KEY, nombre TEXT, codigo TEXT, cedula TEXT, comision NUMERIC DEFAULT 0, activo INTEGER DEFAULT 1);
CREATE TABLE vb_rangos_facturacion (id_rango INTEGER PRIMARY KEY, tipo TEXT, inicio INTEGER, fin INTEGER, activo INTEGER DEFAULT 1);
CREATE TABLE vb_egresos (id_egreso INTEGER PRIMARY KEY, id_tipo_egreso INTEGER REFERENCES vb_tipos_egreso(id_tipo_egreso), pagado_a TEXT, valor NUMERIC, metodo_pago TEXT, fecha TEXT, mes TEXT, observacion TEXT, id_usuario INTEGER, id_turno INTEGER REFERENCES vb_turnos_caja(id_turno), created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE vb_devoluciones (id_devolucion INTEGER PRIMARY KEY, codigo TEXT, id_factura INTEGER, id_cliente INTEGER, motivo TEXT, total NUMERIC, tipo_pago TEXT, id_usuario INTEGER, id_turno INTEGER, fecha TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE vb_devoluciones_pagos (id_pago_devolucion INTEGER PRIMARY KEY, id_devolucion INTEGER, metodo TEXT, monto NUMERIC, referencia TEXT, id_usuario INTEGER, id_turno INTEGER);
CREATE TABLE vb_devoluciones_detalle (id_detalle INTEGER PRIMARY KEY, id_devolucion INTEGER, id_producto INTEGER, cantidad_unidad INTEGER, cantidad_fraccion INTEGER, cantidad_intermedia INTEGER, valor_unitario NUMERIC, subtotal NUMERIC);
CREATE TABLE vb_cierres_inventario (id_cierre INTEGER PRIMARY KEY, fecha_cierre TEXT, periodo TEXT, fecha_desde TEXT, fecha_hasta TEXT, estado TEXT);
SQL);
Database::useConnection($pdo);
$session = (new ReflectionClass(Session::class))->newInstanceWithoutConstructor();
Session::useInstance($session);
$hoy = date('Y-m-d');
$pdo->exec("INSERT INTO vb_usuarios VALUES (1,'admin','Administrador',0,''),(2,'caja01','Ana',1,''),(3,'caja02','Luis',1,''),(4,'inventario','Bodega',2,''),(5,'super','Super',3,'')");
$pdo->exec("INSERT INTO vb_empresa (id_empresa,nombre,nit) VALUES (1,'EMPRESA PRUEBA','900000000')");
$pdo->exec("INSERT INTO vb_clientes (id_cliente,documento,nombre,direccion,activo) VALUES (1,'222','Cliente cliente','',1),(2,'333','Cliente inactivo','',0)");
$pdo->exec("INSERT INTO vb_ivas VALUES (1,0)");
$pdo->exec("INSERT INTO vb_rangos_facturacion VALUES (1,'NORMAL',1,999999,1)");
$pdo->exec("INSERT INTO vb_productos (id_producto,codigo,descripcion,valor_compra,valor_unidad,valor_venta) VALUES (1,'P1','Producto de prueba',600,1000,1200)");
$pdo->exec("INSERT INTO vb_inventario VALUES (1,100,0)");
$pdo->exec("INSERT INTO vb_tipos_egreso (id_tipo_egreso,codigo,nombre) VALUES (1,'G1','Gasto de prueba')");
// Turnos de ambos cajeros, incluido un turno histórico con ventas sin id_turno.
$pdo->exec("INSERT INTO vb_turnos_caja (id_turno,id_usuario,fecha,base_inicial,estado) VALUES (10,2,'$hoy',100000,'ABIERTO'),(11,3,'$hoy',200000,'ABIERTO'),(12,2,'2026-12-08',400000,'CERRADO'),(13,1,'$hoy',500000,'ABIERTO')");
$pdo->exec("UPDATE vb_turnos_caja SET efectivo_esperado=400050, efectivo_contado=400050, diferencia=0 WHERE id_turno=12");
$pdo->exec("INSERT INTO vb_facturas (id_factura,id_cliente,id_vendedor,id_turno,fecha,hora,tipo,tipo_pago,subtotal,total_iva,total,pago_recibido,cambio,ganancia,estado) VALUES
(100,1,2,NULL,'2026-12-08','10:00:00','NORMAL','EFECTIVO',1000,0,1200,1200,0,600,'ACTIVA'),
(101,1,3,11,'$hoy','09:00:00','NORMAL','EFECTIVO',2000,0,2400,2400,0,1200,'ACTIVA'),
(102,1,2,NULL,'2026-12-08','10:01:00','NORMAL','EFECTIVO',500,0,600,600,0,100,'ANULADA')");
$pdo->exec("INSERT INTO vb_detalle_facturas (id_detalle,id_factura,id_producto,descripcion,cantidad_unidad,precio_unitario,iva,iva_valor,subtotal,total) VALUES (1,100,1,'Producto de prueba',1,1000,0,0,1000,1200),(2,101,1,'Producto de prueba',2,1000,0,0,2000,2400)");
$pdo->exec("INSERT INTO vb_egresos (id_egreso,id_tipo_egreso,pagado_a,valor,metodo_pago,fecha,mes,id_usuario,id_turno) VALUES (20,1,'Ajeno',999,'EFECTIVO','$hoy','" . substr($hoy, 0, 7) . "',3,11),(21,1,'Histórico propio',50,'EFECTIVO','2026-12-08','2026-12',2,NULL),(22,1,'Histórico ajeno',70,'EFECTIVO','2026-12-08','2026-12',3,NULL)");
$pdo->exec("INSERT INTO vb_creditos (id_credito,codigo,id_cliente,id_usuario,valor_total,saldo_pendiente,fecha_inicio,estado) VALUES (30,'C-AJENO',1,3,2000,2000,'$hoy','ACTIVO'),(31,'C-PROPIO',1,2,1000,1000,'$hoy','ACTIVO')");
$pdo->exec("INSERT INTO vb_creditos_abonos (id_abono,id_credito,valor,fecha,id_usuario) VALUES (1,30,200,'$hoy',3)");
$pdo->exec("INSERT INTO vb_devoluciones (id_devolucion,codigo,id_factura,id_cliente,motivo,total,tipo_pago,id_usuario,fecha) VALUES (40,'D-AJENA',101,1,'motivo',100,'EFECTIVO',3,'$hoy')");

function login(int $id, string $name, int $tipo): void {
    $session = Session::getInstance();
    $session->authenticate($id, $name, $tipo);
}
function request(string $method, string $uri, array $query = [], ?array $body = null): array {
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $uri;
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_GET = $query;
    $_POST = $body ?? [];
    return [new \SIG\Core\Request(), null];
}
function api(callable $handler, string $method, string $uri, array $query = [], ?array $body = null): array {
    $_GET = $query; $_POST = $body ?? []; [$request] = request($method, $uri, $query, $body); if (preg_match("#^/facturacion/(?:obtener|pdf|original)/(\d+)$#", $uri, $m)) $request->setParams(["id" => $m[1]]);
    $out = '';
    ob_start(static function (string $chunk) use (&$out): string { $out .= $chunk; return ''; });
    try { $handler($request); } finally { while (ob_get_level() > 0) ob_end_clean(); }
        $res = json_decode((string)$out, true);
    if (!is_array($res)) throw new TestFailure("Respuesta no JSON en $uri: " . substr((string)$out, 0, 500));
    return $res;
}
function render(string $view, array $vars = []): string { $v = new \SIG\Core\View(); $basePath = ""; return $v->render($view, $vars + ["basePath" => "", "username" => "caja01", "userTipo" => 1, "userImagen" => "", "currentRoute" => "/"]); }
function denied(string $method, string $uri, string $message): void {    [$request] = request($method, $uri);    $request->setParams(['_permisos' => '']);    $permissions = ['/facturacion/anular'=>'facturacion.anular','/devoluciones/guardar'=>'devoluciones.gestion','/creditos/abonar'=>'creditos.abonar','/egresos/eliminar'=>'egresos.eliminar','/api/balance-diario/resumen'=>'reportes.ver','/balance-diario/cerrar'=>'balance.cerrar','/reportes/ventas'=>'reportes.ver','/inventario'=>'inventario.ver','/exportar/csv'=>'reportes.exportar','/facturacion/base-diaria/obtener'=>'reportes.ver','/facturacion/turno/12/imprimir'=>'reportes.ver'];    $mw = new \SIG\Middleware\RoleMiddleware();    $mw->setParameters($permissions[$uri]);    $out = '';    ob_start(static function (string $chunk) use (&$out): string { $out .= $chunk; return ''; });    try { $allowed = $mw->handle($request); } finally { ob_end_clean(); }    expect($allowed === false, "Debe rechazar acceso a $uri");    expect(str_contains($out, $message), "Rechazo incorrecto en $uri: $out");}function pdf(\SIG\Controllers\FacturaController $controller, string $method, int $id): string {
    $previous = ob_get_level();
    [$request] = request('GET', '/facturacion/pdf/' . $id);
    $request->setParams(['id' => (string)$id]);
    $dir = sys_get_temp_dir() . '/sig-cashier-test-' . getmypid();
    if (!is_dir($dir)) mkdir($dir);
    register_shutdown_function(static function () use ($dir): void { if (is_dir($dir)) { foreach (glob($dir . '/*') ?: [] as $file) unlink($file); rmdir($dir); } });
    $pdf = '';
    $previous = ob_get_level();
    ob_start();
    try { $controller->$method($request); } catch (\Throwable $e) { }
    $pdf = (string)ob_get_clean();
    while (ob_get_level() > $previous) ob_end_clean();
    if (!str_starts_with($pdf, '%PDF-')) throw new TestFailure('No es PDF: '.substr($pdf,0,230));
    return $pdf;
}

$tests = [];
$tests['rol y permisos'] = function () use ($session): void {
    $roles = require dirname(__DIR__) . '/src/config/roles.php';
    $cajero = $roles['permisos'];
    login(2, 'caja01', 1);
    foreach (['facturacion.crear','facturacion.historial','facturacion.electronica','creditos.crear','egresos.gestion','balance.ver'] as $p) {
        expect(in_array(1, $cajero[$p], true), "Cajero debe tener $p");
    }
    foreach (['facturacion.anular','facturacion.descuento','facturacion.ver_ganancia','creditos.abonar','creditos.administrar','egresos.eliminar','egresos.tipos','balance.cerrar','devoluciones.gestion','inventario.ver','inventario.ingresar','clientes.crear','clientes.editar','productos.crear','productos.editar','proveedores.gestion','plan_separe.gestion','catalogos.gestion','vendedores.gestion','configuracion.ver','reportes.ver','reportes.exportar'] as $p) {
        expect(!in_array(1, $cajero[$p], true), "Cajero no debe tener $p");
    }
    login(2, 'caja01', 1);
    denied('POST', '/facturacion/anular', 'No tienes permiso');
    denied('POST', '/devoluciones/guardar', 'No tienes permiso');
    denied('POST', '/creditos/abonar', 'No tienes permiso');
    denied('POST', '/egresos/eliminar', 'No tienes permiso');
    denied('GET', '/api/balance-diario/resumen', 'No tienes permiso');
    denied('GET', '/api/balance-diario/resumen', 'No tienes permiso');
    denied('POST', '/balance-diario/cerrar', 'No tienes permiso');
    denied('GET', '/reportes/ventas', 'No tienes permiso');
    denied('GET', '/inventario', 'No tienes permiso');
    denied('GET', '/exportar/csv', 'No tienes permiso');
    denied('GET', '/facturacion/base-diaria/obtener', 'No tienes permiso');
    denied('GET', '/facturacion/turno/12/imprimir', 'No tienes permiso');
    login(1, 'admin', 0);
    [$request] = request('GET', '/reportes/ventas');
    $mw = new \SIG\Middleware\RoleMiddleware();
    $mw->setParameters('reportes.ver');
    expect($mw->handle($request), 'Administrador debe conservar acceso a reportes');
    [$request] = request('GET', '/facturacion/turno/12/imprimir');
    $mw = new \SIG\Middleware\RoleMiddleware();
    $mw->setParameters('facturacion.crear|egresos.gestion');
    expect($mw->handle($request), 'Permisos alternativos deben funcionar');
    // Todas las rutas de negocio tienen una restricción, no solo las vistas.
    $routes = (string)file_get_contents(dirname(__DIR__) . '/public/index.php');
    preg_match_all('/\$router->(?:get|post)\(\s*\'([^\']+)\'[^;]+/', $routes, $matches, PREG_SET_ORDER);
    foreach ($matches as $m) {
        if (in_array($m[1], ['/login','/logout','/api/auth/check','/api/auth/change-password','/'], true) || str_starts_with($m[1], '/api/dashboard/')) continue;
        expect(str_contains($m[0], 'RoleMiddleware:'), 'Ruta sin permiso: ' . $m[1]);
    }
};

$tests['facturas propias, historial y comprobantes'] = function () use ($hoy): void {
    login(2, 'caja01', 1);
    $fc = new \SIG\Controllers\FacturaController();
    $list = api([$fc, 'listar'], 'GET', '/facturacion/listar', ['fecha_ini' => '2026-12-01']);
    same(2, $list['data']['total'], 'Historial del cajero incluye solo sus propias facturas');
    same([102, 100], array_column($list['data']['data'], 'id_factura'), 'Solo debe incluir las facturas propias');
    expect(!array_key_exists('ganancia', $list['data']['data'][0]), 'Historial no debe revelar ganancia');
    $other = api([$fc, 'listar'], 'GET', '/facturacion/listar', ['fecha_ini' => '2026-12-08', 'id_vendedor' => '3', 'fecha_fin' => '2026-12-08']);
    same(2, $other['data']['total'], 'Filtro manipulado no puede mostrar otro cajero');
    $other = api([$fc, 'listar'], 'GET', '/facturacion/listar', ['fecha_ini' => $hoy]);
    same(0, $other['data']['total'], 'Factura ajena de hoy no debe aparecer');
    $own = api([$fc, 'obtener'], 'GET', '/facturacion/obtener/100');
    expect($own['success'] && !array_key_exists('ganancia', $own['data']), 'Detalle propio sin ganancia');
    expect(!api([$fc, 'obtener'], 'GET', '/facturacion/obtener/101')['success'], 'Detalle ajeno denegado');
    expect(!api([$fc, 'pdf'], 'GET', '/facturacion/pdf/101')['success'], 'PDF ajeno denegado');
    expect(!api([$fc, 'original'], 'GET', '/facturacion/original/101')['success'], 'Original ajeno denegado');
    $original = pdf($fc, 'original', 100);
    $copy = pdf($fc, 'pdf', 100);
    expect(!str_contains($original, 'COPIA'), 'Original no debe llevar marca de copia');
    expect(str_contains($copy, 'COPIA') && str_contains($copy, 'watermark'), 'Consulta debe llevar marca de agua COPIA');
    expect($original !== $copy, 'Original y copia deben ser documentos diferentes');
    // La reimpresión es copia incluso para una factura emitida en el POS.
    $pdo = Database::getInstance()->getConnection();
    $pdo->exec("INSERT INTO vb_facturas (id_factura,id_cliente,id_vendedor,id_turno,fecha,hora,tipo,tipo_pago,subtotal,total_iva,total,pago_recibido,cambio,ganancia,estado,cufe) VALUES (103,1,2,10,'$hoy','10:00:00','ELECTRONICA','EFECTIVO',1000,0,1200,1200,0,600,'ACTIVA','CUFE-123')");
    $pdo->exec("INSERT INTO vb_detalle_facturas (id_detalle,id_factura,id_producto,descripcion,cantidad_unidad,precio_unitario,iva,iva_valor,subtotal,total) VALUES (3,103,1,'Producto de prueba',1,1000,0,0,1000,1200)");
    expect(str_contains(pdf($fc, 'original', 103), 'CUFE-123'), 'Original electrónico incluye CUFE');
    expect(str_contains(pdf($fc, 'pdf', 103), 'COPIA'), 'Copia electrónica incluye marca de agua');
    expect(api([$fc, 'enviarElectronica'], 'POST', '/api/facturacion-electronica/enviar', [], ['id_factura' => 101])['success'] === false, 'No puede emitir FE ajena');
    login(3, 'caja02', 1);
    expect(!api([$fc, 'obtener'], 'GET', '/facturacion/obtener/100')['success'], 'Otro cajero no puede ver 100');
    expect(api([$fc, 'obtener'], 'GET', '/facturacion/obtener/101')['success'], 'Cada cajero conserva sus facturas');
    login(1, 'admin', 0);
    $all = api([$fc, 'listar'], 'GET', '/facturacion/listar', ['fecha_ini' => '2026-12-08', 'fecha_fin' => '2026-12-08']);
    same(2, $all['data']['total'], 'Admin conserva historial completo');
    expect(array_key_exists('ganancia', $all['data']['data'][0]), 'Admin conserva ganancia');
    $pdo->exec('DELETE FROM vb_facturas WHERE id_factura=103');
};

$tests['balance y turno propios'] = function () use ($hoy): void {
    login(2, 'caja01', 1);
    $bc = new \SIG\Controllers\BalanceController();
    $r = api([$bc, 'resumen'], 'GET', '/api/balance-diario/resumen', ['fecha' => '2026-12-08']);
    same(1, $r['data']['ventas']['cantidad'], 'Balance histórico solo cuenta ventas propias');
    same(1, $r['data']['egresos']['cantidad'], 'Balance histórico solo cuenta egresos propios');
    money(400050, $r['data']['saldo_esperado'], 'Efectivo esperado del cajero');
    expect(!array_key_exists('ganancia', $r['data']['ventas']), 'Balance no expone utilidad');
    $r = api([$bc, 'detalle'], 'GET', '/api/balance-diario/detalle', ['fecha' => '2026-12-08', 'tipo' => 'facturas']);
    same([100, 102], array_column($r['data'], 'id_factura'), 'Detalle de facturas propias');
    expect(!array_key_exists('ganancia', $r['data'][0]), 'Detalle de facturas sin ganancia');
    $r = api([$bc, 'detalle'], 'GET', '/api/balance-diario/detalle', ['fecha' => '2026-12-08', 'tipo' => 'egresos']);
    same([21], array_column($r['data'], 'id_egreso'), 'Detalle de egresos propios');
    $r = api([$bc, 'detalle'], 'GET', '/api/balance-diario/detalle', ['fecha' => $hoy, 'tipo' => 'facturas']);
    same(0, count($r['data']), 'No puede consultar facturas ajenas de hoy');
    $r = api([$bc, 'resumen'], 'GET', '/api/balance-diario/resumen', ['fecha' => $hoy]);
    money(100000, $r['data']['saldo_esperado'], 'Base del turno propio sin ventas ajenas');
    expect(!api([$bc, 'resumen'], 'GET', '/api/balance-diario/resumen', ['fecha' => 'fecha-inválida'])['success'], 'Debe validar fecha');
    $tc = new \SIG\Controllers\TurnoCajaController();
    $r = api([$tc, 'resumenActual'], 'GET', '/facturacion/turno/resumen');
    same(0, $r['data']['ventas_cantidad'], 'Resumen del turno no incluye venta ajena');
    money(100000, $r['data']['efectivo_esperado'], 'No incluye egresos ajenos');
    $r = api([$tc, 'cerrar'], 'POST', '/facturacion/turno/cerrar', [], ['id_turno' => 11, 'efectivo_contado' => 100000]);
    expect(!$r['success'] && str_contains($r['message'], 'no pertenece'), 'No puede cerrar turno ajeno');
    login(1, 'admin', 0);
    $r = api([$bc, 'resumen'], 'GET', '/api/balance-diario/resumen', ['fecha' => '2026-12-08']);
    same(1, $r['data']['ventas']['cantidad'], 'Admin conserva balance global');
    same(2, $r['data']['egresos']['cantidad'], 'Admin conserva egresos globales');
    money(399880, $r['data']['saldo_esperado'], 'Admin conserva efectivo global');
};

$tests['egresos propios e impresión'] = function () use ($hoy): void {
    login(2, 'caja01', 1);
    $pdo = Database::getInstance()->getConnection();
    $ec = new \SIG\Controllers\EgresoController();
    $r = api([$ec, 'listar'], 'GET', '/egresos/listar');
    same([21], array_column($r['data']['data'], 'id_egreso'), 'Listado solo contiene egresos propios');
    $r = api([$ec, 'store'], 'POST', '/egresos/guardar', [], ['id_tipo_egreso' => 1, 'valor' => 250, 'pagado_a' => 'Proveedor', 'metodo_pago' => 'NEQUI', 'fecha' => $hoy]);
    expect($r['success'], 'Cajero puede registrar egresos: ' . ($r['message'] ?? ''));
    $id = (int)$r['data']['id_egreso'];
    $row = Database::getInstance()->fetchOne('SELECT id_usuario, id_turno FROM vb_egresos WHERE id_egreso=:id', ['id' => $id]);
    same(2, (int)$row['id_usuario'], 'Egreso guarda al cajero');
    same(10, (int)$row['id_turno'], 'Egreso queda vinculado a su turno');
    $r = api([$ec, 'store'], 'POST', '/egresos/guardar', [], ['id_tipo_egreso' => 1, 'valor' => 25, 'fecha' => '2026-02-30']);
    expect(!$r['success'], 'Fecha imposible debe rechazarse');
    $r = api([$ec, 'pdf'], 'GET', '/egresos/pdf/' . $id);
    expect(!$r['success'], 'No puede imprimir egreso ajeno');
    [$request] = request('GET', '/egresos/pdf/' . $id);
    $request->setParams(['id' => (string)$id]);
    $pdf = '';
    $previous = ob_get_level();
    ob_start();
    try { $ec->pdf($request); } catch (\Throwable $e) { }
    $pdf = (string)ob_get_clean();
    while (ob_get_level() > $previous) ob_end_clean();
    if (!str_starts_with($pdf, '%PDF-')) throw new TestFailure('No es PDF: '.substr($pdf,0,230));
    login(3, 'caja02', 1);
    $r = api([$ec, 'listar'], 'GET', '/egresos/listar');
    same([20, 22], array_column($r['data']['data'], 'id_egreso'), 'Otro cajero solo ve sus egresos');
    login(1, 'admin', 0);
    $r = api([$ec, 'listar'], 'GET', '/egresos/listar');
    same(4, $r['data']['total'], 'Admin conserva todos los egresos');
};

$tests['créditos propios y creación'] = function () use ($hoy): void {
    login(2, 'caja01', 1);
    $cc = new \SIG\Controllers\CreditoController();
    $r = api([$cc, 'listar'], 'GET', '/creditos/listar');
    same([31], array_column($r['data']['data'], 'id_credito'), 'Lista solo créditos propios');
    money(1000, $r['data']['resumen']['cartera'], 'Cartera del cajero');
    $r = api([$cc, 'abonos'], 'GET', '/creditos/abonos/30');
    expect(!$r['success'], 'No puede consultar abonos ajenos');
    $r = api([$cc, 'store'], 'POST', '/creditos/guardar', [], ['id_cliente' => 1, 'valor_total' => 5000, 'fecha_inicio' => $hoy]);
    expect($r['success'], 'Cajero puede crear crédito');
    same(2, (int)Database::getInstance()->fetchOne('SELECT id_usuario FROM vb_creditos WHERE id_credito=:id', ['id' => $r['data']['id']])['id_usuario'], 'Crédito queda a nombre del cajero');
    denied('POST', '/creditos/abonar', 'No tienes permiso');
    login(3, 'caja02', 1);
    $r = api([$cc, 'listar'], 'GET', '/creditos/listar');
    same([30], array_column($r['data']['data'], 'id_credito'), 'Otro cajero no ve créditos de caja01');
    login(1, 'admin', 0);
    $r = api([$cc, 'listar'], 'GET', '/creditos/listar');
    same(3, $r['data']['total'], 'Admin conserva todos los créditos');
};

$tests['dashboard y menú del cajero'] = function () use ($hoy): void {
    login(2, 'caja01', 1);
    $dc = new \SIG\Controllers\DashboardController();
    $r = api([$dc, 'resumen'], 'GET', '/api/dashboard/resumen');
    expect($r['success'] && $r['data']['turno_abierto'], 'Dashboard de caja consulta el turno');
    money(100000, $r['data']['efectivo_esperado'], 'Efectivo en dashboard solo propio');
    same(0, $r['data']['facturas_turno'], 'Ventas del turno solo propias');
    foreach (['capital_total','total_productos','total_clientes','ganancia','ventas_hoy'] as $key) {
        expect(!array_key_exists($key, $r['data']), "Dashboard de cajero no debe exponer $key");
    }
    $r = api([$dc, 'ultimasVentas'], 'GET', '/api/dashboard/ultimas-ventas', ['limite' => 20]);
    same(0, $r['data']['total'], 'Últimas ventas del turno no incluyen ajenas');
    $html = render('dashboard/cajero', ['turno' => ['id_turno' => 10, 'base_inicial' => 100000, 'fecha' => $hoy, 'abierto_en' => $hoy, 'resumen' => ['ventas_total' => 0, 'ventas_cantidad' => 0, 'ventas_efectivo' => 0, 'egresos_total' => 0, 'efectivo_esperado' => 100000, 'medios_no_efectivos' => []]]]);
    expect(str_contains($html, 'Efectivo esperado') && !str_contains($html, 'Capital'), 'Dashboard muestra caja del turno, no capital');
    $layout = render('layouts/main', ['content' => '', 'title' => 'Caja']);
    $menu = substr($layout, strpos($layout, '<ul class="nav-menu">'), strpos($layout, '</aside>') - strpos($layout, '<ul class="nav-menu">'));
    $labels = strip_tags($menu);
    foreach (['Dashboard','Facturación','Historial Facturas','Créditos','Egresos','Balance Diario'] as $label) {
        expect(str_contains($labels, $label), "Falta acceso $label");
    }
    foreach (['Clientes','Plan Separe','Inventario','Ingresos','Productos','Proveedores','Vendedores','Catálogos','Configuración','Reportes','Reporte de Turnos','Devoluciones'] as $label) {
        expect(!str_contains($labels, $label), "El cajero no debe ver $label");
    }
    $hist = render('facturacion/historial');
    expect(!str_contains($hist, 'id="modalDevolucion"') && !str_contains($hist, 'id="resGanancia"'), 'Historial de caja es solo consulta y sin margen');
    $bal = render('balance/index', ['puedeCerrar' => false]);
    expect(!str_contains($bal, 'id="btnCerrarDia"'), 'Cajero no tiene cierre administrativo');
    $egr = render('egresos/index', ['tipos' => [], 'metodosPago' => [], 'meses' => []]);
    expect(!str_contains($egr, 'id="tabTiposEgr"') && !str_contains($egr, "onclick=\"borrarEgreso(' +") && !str_contains($egr, 'id="modalTipoEgr"'), 'Cajero no administra tipos ni elimina egresos');
    expect(str_contains($egr, 'function borrarEgreso(id)') && str_contains($egr, 'if (true) return;'), 'Cajero no elimina egresos desde el navegador');
    login(1, 'admin', 0);
    $r = api([$dc, 'resumen'], 'GET', '/api/dashboard/resumen');
    expect(array_key_exists('capital_total', $r['data']), 'Admin conserva resumen general');
    $layout = render('layouts/main', ['content' => '', 'title' => 'Admin']);
    $menu = substr($layout, strpos($layout, '<ul class="nav-menu">'), strpos($layout, '</aside>') - strpos($layout, '<ul class="nav-menu">'));
    foreach (['Clientes','Inventario','Ingresos','Productos','Reportes','Reporte de Turnos','Devoluciones','Configuración'] as $label) {
        expect(str_contains(strip_tags($menu), $label), "Admin conserva $label");
    }
};

$failed = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo "OK  $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL $name: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n";
    }
}
exit($failed === 0 ? 0 : 1);
