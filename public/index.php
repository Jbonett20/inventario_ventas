<?php
/**
 * SISTEMA INTEGRAL DE GESTIÓN (SIG)
 * Front Controller - Punto de entrada único
 * 
 * Todas las solicitudes pasan por aquí gracias al .htaccess
 * 
 * @version 1.0.0
 * @date    2026-07-23
 */

// ============================================================
// 1. CONFIGURACIÓN INICIAL
// ============================================================

// Zona horaria Colombia
date_default_timezone_set('America/Bogota');

// Forzar Content-Type UTF-8 para todas las respuestas
if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
}

// Reportar errores solo en desarrollo
$env = getenv('APP_ENV') ?? 'development';
if ($env === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// ============================================================
// 2. AUTOLOADER (Composer o manual)
// ============================================================

$autoloadPaths = [
    __DIR__ . '/../vendor/autoload.php',         // Composer
    __DIR__ . '/../src/Core/Autoloader.php',     // Manual fallback
];

$autoloadLoaded = false;
foreach ($autoloadPaths as $path) {
    if (file_exists($path)) {
        require_once $path;
        $autoloadLoaded = true;
        break;
    }
}

if (!$autoloadLoaded) {
    die('Error: No se encontró el autoloader. Ejecute "composer install"');
}

// ============================================================
// 3. CARGAR VARIABLES DE ENTORNO
// ============================================================

if (file_exists(__DIR__ . '/../.env')) {
    // createUnsafeImmutable incluye PutenvAdapter, así getenv() también ve las variables.
    $dotenv = Dotenv\Dotenv::createUnsafeImmutable(__DIR__ . '/..');
    $dotenv->safeLoad();
}

// ============================================================
// 3.1 REGISTRO GLOBAL DE ERRORES (var/logs/errores_*.log)
// ============================================================

\SIG\Core\ErrorLogger::register();

// ============================================================
// 4. INICIALIZAR COMPONENTES CORE
// ============================================================

use SIG\Core\Router;
use SIG\Core\Request;
use SIG\Core\Session;
use SIG\Core\Response;

// Iniciar sesión segura
$session = Session::getInstance();
$session->start();

// Crear request
try {
    $request = new Request();
} catch (\InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422);
}

// Crear router
$router = new Router();

// Pasar basePath a las vistas globalmente
$basePath = $request->getBasePath();
\SIG\Core\View::setGlobal('basePath', $basePath);
\SIG\Core\View::setGlobal('currentRoute', $request->getUri());

// ============================================================
// 5. REGISTRAR RUTAS
// ============================================================

// ---- Autenticación ----
$router->get('/login',                'AuthController@loginForm');
$router->post('/login',               'AuthController@login');
$router->get('/logout',               'AuthController@logout');
$router->get('/api/auth/check',       'AuthController@checkSession');
$router->post('/api/auth/change-password', 'AuthController@changePassword', ['SIG\Middleware\AuthMiddleware']);

// ---- Devoluciones ----
$router->get('/devoluciones',               'DevolucionController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:devoluciones.gestion']);
$router->get('/devoluciones/listar',         'DevolucionController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:devoluciones.gestion']);
$router->post('/devoluciones/guardar',       'DevolucionController@store', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:devoluciones.gestion']);
$router->get('/devoluciones/obtener/{id}',   'DevolucionController@obtener', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:devoluciones.gestion']);
$router->get('/devoluciones/factura/{id}',   'DevolucionController@obtenerFactura', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:devoluciones.gestion']);

// ---- Dashboard ----
$router->get('/',                     'DashboardController@index', ['SIG\Middleware\AuthMiddleware']);

// ---- Balance Diario ----
$router->get('/balance-diario',                'BalanceController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:balance.ver']);
$router->get('/api/balance-diario/resumen',    'BalanceController@resumen', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:balance.ver']);
$router->get('/api/balance-diario/detalle',    'BalanceController@detalle', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:balance.ver']);
$router->post('/balance-diario/cerrar',        'BalanceController@cerrar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:balance.cerrar']);
$router->get('/balance-diario/exportar/pdf',   'BalanceController@exportarPdf', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:balance.ver']);
$router->get('/balance-diario/exportar/csv',   'BalanceController@exportarCsv', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:balance.ver']);

// ---- Productos ----
$router->get('/productos',            'ProductoController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:pos.consultar|productos.crear']);
$router->get('/productos/listar',     'ProductoController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:pos.consultar|productos.crear']);
$router->get('/productos/listar-pos', 'ProductoController@listarPos', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:pos.consultar|productos.crear']);
$router->get('/productos/buscar',     'ProductoController@search', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:pos.consultar|productos.crear']);
$router->get('/productos/obtener/{id}','ProductoController@obtener', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:pos.consultar|productos.crear']);
$router->post('/productos/guardar',   'ProductoController@store', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:pos.consultar|productos.crear']);
$router->post('/productos/eliminar',  'ProductoController@delete', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:pos.consultar|productos.crear']);
$router->get('/productos/catalogos',  'ProductoController@catalogos', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:pos.consultar|productos.crear']);

// ---- Caducidad de productos ----
$router->get('/caducidad/resumen',            'CaducidadController@resumen', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:caducidad.gestion']);
$router->get('/caducidad/proximos',           'CaducidadController@proximos', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:caducidad.gestion']);
$router->get('/caducidad/producto/{id}',      'CaducidadController@porProducto', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:caducidad.gestion']);
$router->post('/caducidad/lote/guardar',      'CaducidadController@guardarLote', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:caducidad.gestion']);
$router->post('/caducidad/lote/eliminar',     'CaducidadController@eliminarLote', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:caducidad.gestion']);
$router->get('/caducidad/configuracion',      'CaducidadController@configuracion', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:caducidad.gestion']);
$router->post('/caducidad/configuracion',     'CaducidadController@guardarConfiguracion', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:caducidad.gestion']);

// ---- Clientes ----
$router->get('/clientes',             'ClienteController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:clientes.consultar|creditos.crear']);
$router->get('/clientes/listar',      'ClienteController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:clientes.consultar|creditos.crear']);
$router->get('/clientes/buscar',      'ClienteController@search', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:clientes.consultar|creditos.crear']);
$router->get('/clientes/obtener/{id}','ClienteController@obtener', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:clientes.consultar|creditos.crear']);
$router->post('/clientes/guardar',    'ClienteController@store', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:clientes.crear']);
$router->post('/clientes/eliminar',   'ClienteController@delete', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:clientes.editar']);

// ---- Proveedores ----
$router->get('/proveedores',          'ProveedorController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:proveedores.gestion']);
$router->get('/proveedores/listar',   'ProveedorController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:proveedores.gestion']);
$router->post('/proveedores/guardar', 'ProveedorController@store', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:proveedores.gestion']);
$router->post('/proveedores/eliminar','ProveedorController@delete', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:proveedores.gestion']);

// ---- Catálogos: categorías, secciones y tipos de IVA ----
$router->get('/catalogos',           'CatalogoController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:catalogos.gestion']);
$router->get('/catalogos/listar',    'CatalogoController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:catalogos.gestion']);
$router->post('/catalogos/guardar',  'CatalogoController@guardar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:catalogos.gestion']);
$router->post('/catalogos/eliminar', 'CatalogoController@eliminar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:catalogos.gestion']);

// ---- Vendedores ----
$router->get('/vendedores',                  'VendedorController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:vendedores.gestion']);
$router->get('/vendedores/listar',           'VendedorController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:vendedores.gestion']);
$router->get('/vendedores/buscar',           'VendedorController@buscar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:vendedores.gestion']);
$router->get('/vendedores/siguiente-codigo', 'VendedorController@siguienteCodigo', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:vendedores.gestion']);
$router->get('/vendedores/ventas',           'VendedorController@ventas', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:vendedores.gestion']);
$router->get('/vendedores/detalle',          'VendedorController@detalle', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:vendedores.gestion']);
$router->get('/vendedores/reporte-contable',          'VendedorController@reporteContable', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:vendedores.gestion']);
$router->get('/vendedores/reporte-contable/filtros',  'VendedorController@reporteContableFiltros', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:vendedores.gestion']);
$router->get('/vendedores/reporte-contable/exportar', 'VendedorController@exportarReporteContable', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:vendedores.gestion']);
$router->post('/vendedores/guardar',         'VendedorController@guardar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:vendedores.gestion']);
$router->post('/vendedores/eliminar',        'VendedorController@eliminar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:vendedores.gestion']);

// ---- Inventario ----
$router->get('/inventario',           'InventarioController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->get('/inventario/listar',    'InventarioController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->post('/inventario/ajustar',  'InventarioController@adjust', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->post('/inventario/ajuste-inventario', 'IngresoController@ajusteInventario', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->get('/inventario/resumen',   'InventarioController@resumen', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->get('/inventario/stock-bajo','InventarioController@stockBajo', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->get('/inventario/sugerencias-reorden','InventarioController@sugerenciasReorden', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->get('/inventario/movimientos/{id}','InventarioController@movimientos', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->get('/inventario/movimientos-por-fecha','InventarioController@movimientosPorFecha', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->get('/inventario/reporte-por-fecha', 'InventarioController@reportePorFecha', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->get('/inventario/reporte-por-fecha/exportar', 'InventarioController@exportarReportePorFecha', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.exportar']);

// ---- Cierre de inventario (por periodos) ----
$router->get('/inventario/cierres',              'CierreInventarioController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->get('/inventario/cierres/rango',        'CierreInventarioController@rango', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->get('/inventario/cierres/calcular',     'CierreInventarioController@calcular', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->get('/inventario/cierres/detalle',      'CierreInventarioController@detalle', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->post('/inventario/cierres/cerrar',      'CierreInventarioController@cerrar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->post('/inventario/cierres/programar',   'CierreInventarioController@programar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->post('/inventario/cierres/ejecutar',    'CierreInventarioController@ejecutar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);
$router->post('/inventario/cierres/anular',      'CierreInventarioController@anular', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ver']);

// ---- Ingresos ----
$router->get('/ingresos',             'IngresoController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->get('/ingresos/listar',      'IngresoController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->post('/ingresos/guardar',    'IngresoController@store', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->get('/ingresos/buscar-productos','IngresoController@buscarProductos', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->get('/ingresos/previsualizar',   'IngresoController@previsualizar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->get('/ingresos/historial-precios','IngresoController@historialPrecios', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->post('/ingresos/rapido',     'IngresoController@rapido', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->get('/ingresos/por-fecha',   'IngresoController@porFecha', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->get('/ingresos/obtener/{id}','IngresoController@obtener', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->post('/ingresos/actualizar', 'IngresoController@actualizar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->post('/ingresos/eliminar',   'IngresoController@eliminar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);

// ---- Ingresos por factura (facturas de compra) ----
$router->get('/ingresos/facturas',            'IngresoController@facturas', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->get('/ingresos/factura/detalle',     'IngresoController@detalleFactura', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->post('/ingresos/factura/crear',      'IngresoController@crearFactura', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->post('/ingresos/factura/actualizar', 'IngresoController@actualizarFactura', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->post('/ingresos/factura/pagar',      'IngresoController@pagarFactura', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->post('/ingresos/factura/agregar',    'IngresoController@agregarProductoFactura', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->post('/ingresos/factura/quitar',     'IngresoController@quitarProductoFactura', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->post('/ingresos/factura/pasar',      'IngresoController@pasarFactura', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->post('/ingresos/factura/revertir',   'IngresoController@revertirFactura', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);
$router->post('/ingresos/factura/eliminar',   'IngresoController@eliminarFactura', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:inventario.ingresar']);

// ---- Plan Separe ----
$router->get('/plan-separe',                'PlanSepareController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:plan_separe.gestion']);
$router->get('/plan-separe/listar',          'PlanSepareController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:plan_separe.gestion']);
$router->post('/plan-separe/guardar',        'PlanSepareController@store', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:plan_separe.gestion']);
$router->post('/plan-separe/abonar',         'PlanSepareController@abonar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:plan_separe.gestion']);
$router->post('/plan-separe/cancelar',       'PlanSepareController@cancelar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:plan_separe.gestion']);
$router->get('/plan-separe/abonos/{id}',     'PlanSepareController@abonos', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:plan_separe.gestion']);
$router->get('/plan-separe/obtener/{id}',    'PlanSepareController@obtener', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:plan_separe.gestion']);
$router->get('/plan-separe/detalle/{id}',    'PlanSepareController@obtenerConDetalle', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:plan_separe.gestion']);
$router->get('/plan-separe/buscar-productos','PlanSepareController@buscarProductos', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:plan_separe.gestion']);

// ---- Facturación ----
$router->get('/facturacion/historial','FacturaController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.historial']);
$router->get('/facturacion',          'FacturaController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear']);
$router->post('/facturacion/guardar', 'FacturaController@store', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear']);
$router->get('/facturacion/listar',   'FacturaController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.historial']);
$router->get('/facturacion/filtros',  'FacturaController@filtros', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.historial']);
$router->get('/facturacion/obtener/{id}','FacturaController@obtener', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.historial']);
$router->get('/facturacion/pdf/{id}', 'FacturaController@pdf', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.historial']);
$router->get('/facturacion/original/{id}', 'FacturaController@original', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear']);
$router->post('/facturacion/anular',  'FacturaController@anular', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.anular']);
$router->post('/facturacion/base-diaria/guardar', 'FacturaController@guardarBaseDiaria', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear']);
$router->get('/facturacion/base-diaria/obtener', 'FacturaController@obtenerBaseDiaria', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear']);
$router->post('/facturacion/turno/abrir', 'TurnoCajaController@abrir', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear|egresos.gestion']);
$router->get('/facturacion/turno/resumen', 'TurnoCajaController@resumenActual', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear|egresos.gestion']);
$router->post('/facturacion/turno/cerrar', 'TurnoCajaController@cerrar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear|egresos.gestion']);
$router->get('/facturacion/turno/{id}/imprimir', 'TurnoCajaController@imprimir', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear|egresos.gestion']);
$router->get('/facturacion/turno/{id}/pdf', 'TurnoCajaController@pdf', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear|egresos.gestion']);
$router->get('/facturacion/turno/{id}/comprobante', 'TurnoCajaController@comprobante', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear|egresos.gestion']);
$router->get('/facturacion/turno/estado', 'TurnoCajaController@estado', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear|egresos.gestion']);
$router->post('/facturacion/turno/pausar', 'TurnoCajaController@pausar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear|egresos.gestion']);
$router->post('/facturacion/turno/reanudar', 'TurnoCajaController@reanudar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear|egresos.gestion']);

// ---- Configuración de turnos (solo administrador) ----
$router->get('/turnos/configuracion',           'ConfigTurnosController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:turnos.configurar']);
$router->get('/turnos/configuracion/datos',     'ConfigTurnosController@datos', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:turnos.configurar']);
$router->post('/turnos/configuracion/guardar',  'ConfigTurnosController@guardar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:turnos.configurar']);
$router->post('/turnos/configuracion/clonar', 'ConfigTurnosController@clonar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:turnos.configurar']);
$router->post('/turnos/configuracion/eliminar', 'ConfigTurnosController@eliminar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:turnos.configurar']);
$router->post('/turnos/configuracion/abrir',    'ConfigTurnosController@abrir', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:turnos.configurar']);
$router->post('/turnos/configuracion/pausar',   'ConfigTurnosController@pausar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:turnos.configurar']);
$router->post('/turnos/configuracion/reanudar', 'ConfigTurnosController@reanudar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:turnos.configurar']);

// ---- Configuración de descuentos ----
$router->get('/descuentos/configuracion',           'DescuentoController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:turnos.configurar']);
$router->get('/descuentos/configuracion/datos',     'DescuentoController@datos', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:turnos.configurar']);
$router->post('/descuentos/configuracion/guardar',  'DescuentoController@guardar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:turnos.configurar']);
$router->post('/descuentos/configuracion/eliminar', 'DescuentoController@eliminar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:turnos.configurar']);
$router->get('/descuentos/vigentes',                'DescuentoController@vigentes', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear']);
$router->post('/descuentos/validar',                'DescuentoController@validar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.crear']);

// ---- Reporte de turnos de caja ----
$router->get('/turnos/reportes', 'TurnoCajaController@reportes', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.ver']);
$router->get('/turnos/reportes/datos', 'TurnoCajaController@reporte', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.ver']);
$router->get('/turnos/reportes/turno/{id}', 'TurnoCajaController@reporteTurno', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.ver']);

// ---- Facturación Electrónica (API DIAN) ----

// ---- Créditos ----
$router->get('/creditos',             'CreditoController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:creditos.gestion']);
$router->get('/creditos/listar',      'CreditoController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:creditos.gestion']);
$router->post('/creditos/guardar',    'CreditoController@store', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:creditos.crear']);
$router->post('/creditos/abonar',     'CreditoController@abonar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:creditos.abonar']);
$router->post('/creditos/inhabilitar','CreditoController@inhabilitar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:creditos.administrar']);
$router->post('/creditos/reactivar',  'CreditoController@reactivar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:creditos.administrar']);
$router->get('/creditos/abonos/{id}', 'CreditoController@abonos', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:creditos.gestion']);

// ---- Egresos ----
$router->get('/egresos',              'EgresoController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:egresos.gestion']);
$router->get('/egresos/listar',       'EgresoController@listar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:egresos.gestion']);
$router->post('/egresos/guardar',     'EgresoController@store', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:egresos.gestion']);
$router->post('/egresos/eliminar',    'EgresoController@delete', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:egresos.eliminar']);
$router->get('/egresos/pdf/{id}',     'EgresoController@pdf', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:egresos.gestion']);

// ---- Tipos de egreso ----
$router->get('/egresos/tipos',          'EgresoController@tiposListar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:egresos.gestion']);
$router->post('/egresos/tipos/guardar', 'EgresoController@tiposGuardar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:egresos.tipos']);
$router->post('/egresos/tipos/eliminar','EgresoController@tiposEliminar', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:egresos.tipos']);

// ---- Reportes ----
$router->get('/reportes',             'ReporteController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.ver']);
$router->get('/reportes/ventas',      'ReporteController@ventas', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.ver']);
$router->get('/reportes/top-productos','ReporteController@topProductos', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.ver']);
$router->get('/reportes/metodos-pago','ReporteController@metodosPago', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.ver']);
$router->get('/reportes/ventas-diarias','ReporteController@ventasDiarias', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.ver']);
$router->get('/reportes/ventas-por-cajero','ReporteController@ventasPorCajero', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.ver']);
$router->get('/reportes/ventas-por-cajero/imprimir','ReporteController@imprimirVentasPorCajero', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.ver']);
$router->get('/configuracion',        'ConfiguracionController@index', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:configuracion.ver']);
$router->post('/configuracion/empresa/guardar', 'ConfiguracionController@guardarEmpresa', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:configuracion.ver']);
$router->post('/configuracion/fe/guardar', 'ConfiguracionController@guardarFE', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:configuracion.ver']);
$router->post('/configuracion/fe/test', 'ConfiguracionController@testFE', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:configuracion.ver']);
$router->post('/configuracion/rangos/guardar', 'ConfiguracionController@guardarRango', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:configuracion.ver']);
$router->post('/configuracion/usuarios/guardar', 'ConfiguracionController@guardarUsuario', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:configuracion.ver']);

// ---- Exportación CSV/PDF ----
$router->get('/exportar/csv', 'ExportController@csv', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.exportar']);
$router->get('/exportar/pdf', 'ExportController@pdf', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:reportes.exportar']);

// ---- Errores de JavaScript (navegador) ----
$router->post('/api/logs/error', 'LogController@errorJs');

// ---- API Dashboard ----
$router->get('/api/dashboard/resumen','DashboardController@resumen', ['SIG\Middleware\AuthMiddleware']);
$router->get('/api/dashboard/ultimas-ventas','DashboardController@ultimasVentas', ['SIG\Middleware\AuthMiddleware']);

// ---- API Facturación electrónica (DIAN) ----
$router->post('/api/facturacion-electronica/enviar','FacturaController@enviarElectronica', ['SIG\Middleware\AuthMiddleware', 'SIG\Middleware\RoleMiddleware:facturacion.electronica']);

// ============================================================
// 6. EJECUTAR ROUTER
// ============================================================

try {
    $output = $router->resolve($request);
    
    if ($output !== null) {
        echo $output;
    }
} catch (\Exception $e) {
    if ($env === 'development') {
        Response::error($e->getMessage(), 500, [
            'file'  => $e->getFile(),
            'line'  => $e->getLine(),
            'trace' => $e->getTraceAsString(),
        ]);
    } else {
        // Loggear el error
        error_log('SIG Error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        Response::error('Error interno del servidor', 500);
    }
}
