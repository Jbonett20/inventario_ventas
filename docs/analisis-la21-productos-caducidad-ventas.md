# Análisis del proyecto la21 — Productos, caducidad y ventas (caja / unidad / fracción)

> Documento de análisis previo a la mejora de la migración `la21 → inventario_ventas`.
> Fuentes revisadas: código de `C:\xampp\htdocs\misproyectos\la21`, la base de origen
> `u288390626_la21` (consultas reales, 10/12/2026) y el migrador
> `C:\xampp\htdocs\misproyectos\migracion\migrar_inventario.py`.
>
> Perspectiva: desarrollador fullstack + vendedor de droguería + analista de datos.

---

## 1. Resumen ejecutivo (lo que hay que saber antes de tocar la migración)

1. **la21 no maneja "caja + unidad" con dos campos claros.** Usa un solo número,
   `tbl_producto.fraccion`, con un significado que **cambia según el producto**:
   - `fraccion = 0` → producto simple (se vende de a uno).
   - `fraccion > 0` → producto que se abre: el inventario se lleva en
     **unidades sueltas** (`tbl_inventario.Unidad`), y `fraccion` es *cuántas
     unidades sueltas hay en una caja*.
   - En la práctica, ese mismo número se usa como **"caja"** (se vende la caja
     completa) y como **"unidad"** (se vende el sobre suelto). Por eso en la
     factura aparecen dos columnas: `cantidad` (cajas) y `cantidadFraccion`
     (unidades sueltas). Ejemplo real (producto 93, "block con rayas CARTA",
     `fraccion = 70`): `cantidad = 1, cantidadFraccion = 1, total_pago = 4100`
     = 1 caja ($4.000) + 1 hoja suelta ($100).
2. **El inventario de la21 está en unidades sueltas, no en cajas.**
   `Unidad = 4 y stock = 15` significa 4 cajas y 15 hojas sueltas
   (4 × 70 + 15 = 295 hojas). El campo `stock` **siempre es menor que
   `fraccion`** (validado: 0 filas con `stock >= fraccion`), lo que confirma
   que es el "suelto" de la caja.
3. **El precio de venta de la21 es por caja**, y `valor_unidad` es el precio
   del suelto. El costo (`valor`) también es **por caja**.
4. **La caducidad vive en dos tablas** (`tbl_fechacaducidad` = cabecera por
   producto, `tbl_fechacaducidaddetalle` = lotes). La cantidad del lote está
   en **unidades sueltas** y la "referencia" es en realidad una **ubicación
   física** ("VITRINA 3", "CAJÓN B", "ATRÁS"…), no una referencia de compra.
5. **El sistema nuevo (`inventario_ventas`) sí modela tres cosas separadas**:
   caja, nivel intermedio y unidad mínima, con stock en unidades mínimas y
   `tipo_venta`. La migración actual **aplana todo a `UNIDAD`**, lo que hace
   que en el POS nuevo **no se pueda vender la caja completa** de los
   productos que en la21 se abrían.
6. **El costo promedio de compras sucesivas a distinto precio no existe en
   la21**: cada compra solo registra cantidad y fecha. El costo del producto
   se edita a mano (`valor`), y la rentabilidad se recalcula con
   `(venta − costo) / venta`.
7. **El stock de la21 ya no cuadra con el histórico** (ingresos − ventas ≠
   stock) en muchos productos; el dato confiable es `tbl_inventario`.
8. **Hay datos sucios reales**: fechas de caducidad con año mal escrito
   (`0207-10-01`, `1928-02-01`, `1907-10-01`), 492 lotes ya vencidos, 62
   cabeceras de caducidad huérfanas, 337 detalles de venta sin factura,
   57 facturas con valor 0, 7 cantidades negativas, 20 productos con
   `unidadCerrada = 0`.

---

## 2. Arquitectura del proyecto la21 (visión fullstack)

| Capa | Tecnología | Archivos clave |
|---|---|---|
| Front | AngularJS 1.x (SPA) + Bootstrap + Material Dashboard + PNotify + SweetAlert2 | `index.php` (shell), `views/*.php` (plantillas), `js/controlador.js` (~13k líneas, **todo el negocio del cliente**) |
| Back | PHP "procedural" con `mysqli` | `app/operaciones/operaciones.php` (~207 KB, un solo archivo con **~200 operaciones**), `app/conexion.php` |
| BD | MySQL/MariaDB | `u288390626_la21` (tablas `tbl_*`) |
| PDF | mPDF | `views/informespdf/*` |
| FE | Facturación electrónica (rangos DIAN) | `tbl_rangofactura_electronica`, `tbl_datos_fact_electronica` |

### 2.1 Cómo fluye una operación

```
Vista AngularJS (views/*.php)
   └─ ng-click / ng-change → $scope.funcion()   (js/controlador.js)
        └─ $http.post("app/operaciones/operaciones.php?variable=X&operacion=Y", {json})
             └─ operaciones.php: extract($_REQUEST) + if ($variable == X) if ($operacion == Y)
                  └─ mysqli_query(...)   (SQL armado por concatenación)
                       └─ echo "exito" | "fallo" | json_encode($rows)
```

Consecuencias (deuda técnica que afecta los datos):

- **Sin transacciones**: una venta son 3+ llamadas HTTP (cabecera, detalle,
  descuento de inventario). Si una falla, queda inconsistente.
- **SQL concatenado** (riesgo de inyección y de errores de tipo).
- **`extract($_REQUEST)`** mezcla GET/POST en variables globales.
- **El inventario se descuenta en el cliente**: `operaciones.php` recibe
  `cantidadU`/`cantidadF` ya "decididas" por Angular, y el servidor solo
  ejecuta la resta. La regla de negocio vive en el navegador.
- **Archivos duplicados** (`operaciones1.php`, `operacionesold.php`,
  `operaciones-corregido.php`, `operaciones12082023.php`, `controlador1.js`,
  `controladorold.js`…). El que se usa es `operaciones.php` + `controlador.js`.
- **Log de errores del servidor** (`app/operaciones/error_log`) muestra que en
  producción hubo fallos por columnas/tablas inexistentes
  (`pro.editableValor`, `tbl_creditovalores`, `pla.id_vendedor`).

### 2.2 Tablas del módulo de productos / ventas (columnas reales)

| Tabla | Columnas relevantes | Notas |
|---|---|---|
| `tbl_producto` | `id_producto`, `codigo_producto`, `codigo_barras`, `codigo_barrasUno/Dos`, `descripcion`, `presentacion`, `marca`, `id_proveedor`, `id_categoria`, `id_iva`, `id_seccion`, **`unidadCerrada`**, **`fraccion`**, **`valor`** (costo), **`valor_venta`**, **`valor_unidad`**, `rentabilidad`, `stockMinimo`, `editableValor` | `valor`, `valor_venta`, `valor_unidad` son `double` (sin decimal fijo). `unidadCerrada` casi nunca se usa (=1 en 2.821 de 2.842). |
| `tbl_inventario` | `id_inventario`, `id_producto`, **`Unidad`** (cajas), **`stock`** (sueltos), `diferenciaU`, `diferenciaF`, `fecha_movimiento` | **Una fila por producto** (7.386 filas vs 2.842 productos → hay duplicados históricos; el sistema nuevo toma `MAX(id_inventario)`). |
| `tbl_fechacaducidad` | `id_fechaCaducidad`, `id_producto`, `fecha` | Cabecera "contenedora" del producto. 1.840 filas, 62 sin producto. |
| `tbl_fechacaducidaddetalle` | `id_fechaCaducidadDetalle`, `id_fechaCaducidad`, `lote`, `referencia`, `cantidad`, `fechaCaducidad` | Un registro = un lote. `cantidad` en **unidades sueltas**. `referencia` = ubicación física. |
| `tbl_ingresos` | `id_ingresos`, `id_producto`, `cantidad`, `cantidadFraccion`, `fecha`, `operacion` | Compras/entradas. **No guarda precio de compra**. |
| `tbl_ingresofactura` / `tbl_ingresosdetallefactura` | `id_ingresofactura`, `nombre_factura`, `fecha`, `estado` / `id_producto`, `cantidadUnidad`, `cantidadFraccion` | "Factura de compra" muy básica (2 facturas, 1 detalle). |
| `tbl_factura` | `id_factura`, `codigo_factura`, `fecha_factura`, `hora`, `id_cliente`, `valor_pago`, `pagoCambio`, `cambio`, `descuento`, `ganacia`, `id_vendedor`, `tipoPago`, `tipo_factura` | 97.317 facturas (2023-06 → 2026-12). `ganacia` se calcula en el cliente. |
| `tbl_detallefactura` | `id_detalleFactura`, `id_factura`, `id_producto`, **`cantidad`** (cajas/unidades), **`cantidadFraccion`** (sueltos), `total_pago`, `descuento`, `operacion`, `fecha` | 244.027 líneas. `total_pago` es el total de la línea (con IVA si aplica). |
| `tbl_devolucion` / `tbl_detalledevoluciones` | cabecera por factura / detalle | 110 devoluciones, **0 detalles** (los detalles se borran al devolver). |
| `tbl_credito` / `tbl_detalle_credito` | créditos y cuotas | 0 créditos, 3 detalles huérfanos. |
| `tbl_plansepare` / `tbl_detalle_plansepare` | separados | 0 registros. |
| `tbl_iva` | `id_iva`, `iva` | 19 %, 5 %, 0 %. |

---

## 3. Cómo se crea un producto en la21 (paso a paso)

**Pantalla:** `views/producto.php` → modal "Nuevo producto".
**Controlador:** `js/controlador.js` → `$scope.valorUnidad()` (línea ~11.269) y `insertarProducto`.
**Servidor:** `operaciones.php` → `variable=producto&operacion=insertar` (línea ~3.366).

### 3.1 Campos que pide el formulario

| Campo UI | Columna | Qué significa de verdad |
|---|---|---|
| Descripción | `descripcion` | Nombre. |
| Presentación | `presentacion` | Texto libre ("X UNI", "X CAJA", "X PAR"). |
| Marca / Proveedor / Categoría / Sección / IVA | `marca`, `id_proveedor`, … | Catálogos. Si IVA viene vacío → `id_iva = 4` (0 %). |
| **Fracción** | `fraccion` | Si es 0 → producto simple. Si es > 0 → **cuántas unidades sueltas trae la caja**. |
| Costo del producto | `valor` | **Costo de la caja** (o de la unidad si `fraccion = 0`). |
| Costo por unidad (solo lectura) | — | `valor / fraccion`. |
| Precio de venta | `valor_venta` | **Precio de la caja**. |
| Precio venta por unidad (solo si `fraccion ≠ 0`) | `valor_unidad` | Precio del suelto. |
| Stock mínimo | `stockMinimo` | Alerta. |
| Código de barras | `codigo_barras` | Único en la práctica. |

### 3.2 Cálculos automáticos del cliente (`valorUnidad`)

```js
if (fraccion != 0) {
  valorProductoUnidad     = valor / fraccion;        // costo por suelto
  valorVentaProductoUnidad = valor_venta / fraccion; // (se sobrescribe si el usuario escribe)
} else {
  valorProductoUnidad      = valor;
  valorVentaProductoUnidad = valor_venta;
}
renta = ((valor_venta - valor) / valor_venta) * 100; // margen sobre venta
```

> **Ojo:** la rentabilidad se calcula sobre el **precio de la caja vs costo de
> la caja**, no sobre el suelto. Por eso un producto puede tener rentabilidad
> de caja del 38 % y vender el suelto por debajo del costo.

### 3.3 Lo que guarda el servidor

```sql
INSERT INTO tbl_producto (codigo_producto, codigo_barras, codigo_barrasUno, codigo_barrasDos,
  descripcion, presentacion, marca, id_proveedor, id_categoria, id_iva, id_seccion,
  unidadCerrada, fraccion, valor, valor_venta, valor_unidad, rentabilidad, stockMinimo, editableValor)
VALUES (...);

INSERT INTO tbl_inventario VALUES (null, '$id_producto', 0, 0, 0, 0, CURRENT_DATE());
```

- `codigo_producto` = último código + 1 (sin bloqueo → riesgo de duplicados).
- `unidadCerrada` se guarda pero **no se usa en ninguna venta**.
- El producto **nace con inventario 0** (`Unidad = 0`, `stock = 0`).

### 3.4 Ejemplo real (producto 93, "block con rayas CARTA")

| Campo | Valor | Lectura de negocio |
|---|---|---|
| `fraccion` | 70 | La caja trae 70 hojas. |
| `valor` | 2.900 | La caja cuesta $2.900 (≈ $41,4 por hoja). |
| `valor_venta` | 4.000 | La caja se vende a $4.000. |
| `valor_unidad` | 100 | La hoja suelta se vende a $100. |
| `rentabilidad` | 58,57 % | (4.000 − 2.900) / 4.000 **de la caja**. |
| Rentabilidad real del suelto | (100 − 41,4) / 100 = **58,6 %** | Coincide por casualidad en este producto. |

---

## 4. Ingresos (compras) en la21

**Pantallas:** `views/ingresos.php` (ingreso manual + "ingreso por factura").
**Servidor:** `operacion = insertadorIngresos` / `insertarIngresoFactura` / `insertarDetallefactura`.

### 4.1 Regla de sumar stock (`insertadorIngresos`, líneas ~180-235)

```php
INSERT INTO tbl_ingresos VALUES (NULL, id_producto, cantidadUnidad, cantidadFraccion, current_date(), 'Ingreso');

if (fraccionProducto == 0) {
    Unidad = Unidad + cantidadUnidad;               // suma directo
} else {
    sumaFraccion = stock + cantidadFraccion;
    sumaUnidad   = Unidad + cantidadUnidad;
    if (sumaFraccion >= fraccionProducto) {          // "acarreo" de cajas
        sumaUnidad   += floor(sumaFraccion / fraccionProducto);
        sumaFraccion  = sumaFraccion % fraccionProducto;
    }
    UPDATE tbl_inventario SET stock = sumaFraccion, Unidad = sumaUnidad;
}
```

- `cantidadUnidad` = **cajas**; `cantidadFraccion` = **sueltos**.
- Si el suelto llega a completar una caja, se convierte automáticamente.
- **No se registra el precio pagado** en `tbl_ingresos` (solo en la factura de
  compra, y esa tabla casi no se usa: 2 facturas).

### 4.2 Ejemplos de llenado

| # | Producto | `fraccion` | Inventario antes (`Unidad`/`stock`) | Ingreso (`cantidad`/`cantidadFraccion`) | Inventario después | `tbl_ingresos` |
|---|---|---|---|---|---|---|
| A | Block rayas (93) | 70 | 4 / 15 | 4 / 0 | 8 / 15 | (NULL, 93, 4, 0, 2026-06-03, 'Ingreso') |
| B | Block rayas (93) | 70 | 4 / 60 | 0 / 15 | 5 / 5 (60+15 = 75 → +1 caja, quedan 5) | (NULL, 93, 0, 15, …) |
| C | Guante látex (7061) | 50 | 4 / 3 | 154 / 0 | 158 / 3 | (NULL, 7061, 154, 0, …) |
| D | Pañal Winni (6065) | 30 | 0 / 0 | 0 / 2 | 0 / 2 | (NULL, 6065, 0, 2, …) |
| E | Agua Brisa (6222) | 0 | 10 / 0 | 5 / 0 | 15 / 0 | (NULL, 6222, 5, 0, …) |

> En el caso **B** se ve el "acarreo": 60 sueltos + 15 sueltos = 75 = 1 caja
> (70) + 5 sueltos. **El lote de caducidad no se toca** con el ingreso.

### 4.3 Problemas detectados

- **No hay costo por compra** → no se puede reconstruir el costo promedio por
  producto desde `tbl_ingresos`.
- `tbl_ingresos` tiene **14.536 filas** con `cantidad` en cajas para productos
  `fraccion > 0` (296 filas) y en unidades para `fraccion = 0`.
- Hay ingresos con **`cantidadFraccion > 0` en productos `fraccion = 0`**
  (p. ej. el producto 5127: `cantidad = 3, cantidadFraccion = 2`), lo que no
  tiene sentido en el modelo: son datos sucios del formulario.
- El stock **no se valida contra el histórico**: ingresos − ventas ≠ stock en
  la mayoría de productos (ver §9).

---

## 5. Caducidad en la21 (lotes)

### 5.1 Modelo

```
tbl_fechacaducidad (1 por producto)          tbl_fechacaducidaddetalle (N lotes)
 id_fechaCaducidad  ───────────────────────► id_fechaCaducidad
 id_producto                                   lote            (texto, ej. "25C31")
 fecha (alta)                                  referencia      (ubicación física)
                                               cantidad        (unidades sueltas)
                                               fechaCaducidad  (date)
```

- Se crea la cabecera **solo cuando el usuario abre el modal de caducidad** de
  un producto (`operacion = fechaCaducidad`): si no existe, la inserta con la
  fecha de hoy.
- Cada lote se agrega con `operacion = fechaCaducidadDetalle` (lote,
  referencia, cantidad, fecha).
- Se elimina con `operacion = EliminarcaducidadFactura` (borra por id de
  detalle **y** por id de cabecera; ver §5.4).

### 5.2 Dónde se usa

| Lugar | Qué hace |
|---|---|
| `views/ingresos.php` → botón amarillo por línea → modal `#myModalFechaCaducidad` | Registrar lote de lo que se está comprando. |
| `views/inventario.php` → pestaña **"Producto Por Caducar"** (`uib-tab index=5`) | Lista **todos** los lotes (producto, presentación, cantidad, lote, referencia, fecha) con búsqueda y paginación. **No filtra por fecha ni resalta vencidos.** |

### 5.3 Datos reales (10/12/2026)

| Métrica | Valor |
|---|---|
| Cabeceras | 1.840 (62 sin producto → huérfanas) |
| Lotes | 1.814 en 1.625 productos |
| Lotes vencidos | **492** |
| Cantidad total en lotes | 85.169 unidades |
| Lotes con año inválido | 3 (`0207-10-01`, `1928-02-01`, `1907-10-01`) |
| Lotes con `cantidad <= 0` | 0 |
| Productos con lotes cuyo total > stock | **1.170** |
| Referencias (ubicaciones) más usadas | VITRINA FRENTE COOPI (118), VITRINA FRENTE MEDIMARCAS (38), CAJÓN B, ATRÁS… |

Distribución por año de vencimiento:

| Año | Lotes | Unidades |
|---|---|---|
| 2024 | 4 | 112 |
| 2025 | 139 | 5.995 |
| 2026 | 349 | 21.742 |
| 2027 | 578 | 27.411 |
| 2028 | 555 | 24.181 |
| 2029 | 135 | 4.347 |
| 2030 | 32 | 875 |
| 2031 | 18 | 96 |
| 2032 | 1 | 6 |
| Inválidos | 3 | 304 |

### 5.4 Ejemplos de llenado

| Acción | `tbl_fechacaducidad` | `tbl_fechacaducidaddetalle` |
|---|---|---|
| Abrir modal del producto 7384 | (1838, 7384, 2026-11-25) | — |
| Agregar lote "25C31" de 6 unidades, vence 2027-07-01 | (219, 7384, …) | (4692, 219, '25C31', 'VITRINA 1 FARMALAY FACT: 9462', 6, 2027-07-01) |
| Agregar lote "I2503801" de 200, vence 2028-08-01 | (56, 7384, …) | (4691, 56, 'I2503801', 'VITRINA 7 FARMALAY FACT: 9462', 200, 2028-08-01) |
| Eliminar el lote 4692 | — | se borran `id_fechaCaducidadDetalle = 4692` **y** `id_fechaCaducidad = 4692` (no coincide con nada) |

### 5.5 Problemas de la caducidad en la21

1. **La cantidad del lote no se descuenta al vender.** Se vende la caja y el
   lote sigue con la misma cantidad → 1.170 productos tienen más unidades en
   lotes que en inventario.
2. **No hay alerta** de próximos a vencer: la pestaña lista todo.
3. **No hay umbral por producto** ni por meses.
4. **La fecha no se valida**: se guardan años como `0207` (el usuario digita
   01/10/207 en lugar de 01/10/2027). La migración los copia tal cual.
5. **No se valida el lote**: `lote` es texto libre y puede quedar vacío; el
   front manda `"none"` cuando está vacío.
6. **La referencia es una ubicación**, no un dato de compra: sirve para
   saber *dónde* está el frasco, no *de qué factura* vino.
7. **`EliminarcaducidadFactura`** borra por `id_fechaCaducidad` con el id del
   detalle (bug): puede dejar lotes o borrar de más.
8. **Cabeceras huérfanas** (62) porque el producto se borró.

---

## 6. Ventas: caja entera, unidad suelta o fracción

### 6.1 Pantalla (`views/facturar.php`)

La tabla del carrito tiene **dos columnas de cantidad**:

| Columna | `ng-model` | Significado |
|---|---|---|
| Caja. | `listado.cantidadU` | Cajas completas. |
| Und | `listado.cantidadF` | Unidades sueltas (solo si `fraccion ≠ 0`). |

Para productos con `fraccion = 0` solo se muestra **Und** y `cantidadF = 0`.

Precio de la línea (cliente, `controlador.js` ~3.480):

```js
totalvalorXcantidad = cantidadU * valor_venta + cantidadF * valor_unidad;
ganancia = (valor_venta - valor) * cantidadU + (valor_unidad - valor / fraccion) * cantidadF;
```

> **"Fracción" en la21 NO es una fracción decimal** (0,5 litros): es la
> **unidad suelta de una caja**. Los productos que se venden por medida
> (litros, kilos, metros) **no existen como tales** en la21; se crean como
> "unidad" con la cantidad fraccionada en el nombre.

### 6.2 Validación de stock (cliente, `agregarProductoFactura`)

```js
if (cantidadU > inventario.Unidad)  → error "excede el inventario de Unidades"
if (cantidadF > inventario.stock)   → error "excede el inventario Por Fraccion"
```

Es decir, **la caja y el suelto se validan por separado**, no como total de
unidades mínimas.

### 6.3 Descuento de inventario (`insertarDetallefactura`, líneas ~2.393-2.466)

```php
INSERT INTO tbl_detallefactura VALUES (NULL, id_factura, id_producto, cantidadU, cantidadF, valorTotal, descuento, 'Factura', current_date());

if (cantidadF > stock) {
    if (cantidadF <= fraccion) {
        NuevaUnidad = Unidad - 1;
        newFraccion = fraccion + stock - cantidadF;        // "rompe" una caja
    } else {
        entero = ceil(cantidadF / fraccion);
        NuevaUnidad = Unidad - entero;
        newFraccion = fraccion * entero + stock - cantidadF;
    }
} else {
    NuevaUnidad = Unidad - cantidadU;
    newFraccion = stock - cantidadF;
}
UPDATE tbl_inventario SET stock = newFraccion, Unidad = NuevaUnidad;
```

> **Bug real:** cuando `cantidadF > stock` **no se resta `cantidadU`** (las
> cajas vendidas en la misma línea). Ejemplo: `Unidad = 4, stock = 15`, se
> venden 2 cajas + 20 sueltos → `cantidadF (20) > stock (15)` → se resta solo
> 1 caja → el inventario queda con 3 cajas + 65 sueltos en vez de 2 + 65.

### 6.4 Ejemplos de llenado (con datos reales)

| # | Producto | `fraccion` | Antes (`Unidad`/`stock`) | Venta (`cantidad`/`cantidadFraccion`) | `total_pago` | Después | `tbl_detallefactura` |
|---|---|---|---|---|---|---|---|
| 1 | Block rayas (93) | 70 | 4 / 15 | 1 / 1 | 4.100 | 3 / 14 | (NULL, 53472, 93, 1, 1, 4100, 0, 'Factura', 2025-08-31) |
| 2 | Block rayas (93) | 70 | 4 / 15 | 0 / 2 | 200 | 4 / 13 | (…, 0, 2, 200, …) |
| 3 | Guante látex (7061) | 50 | 4 / 3 | 1 / 0 | 22.000 | 3 / 3 | (…, 1, 0, 22000, …) |
| 4 | Pañal Winni (6029) | 30 | 0 / 0 | 0 / 2 | 3.200 | 0 / 0 (validación) | (…, 0, 2, 3200, …) |
| 5 | Tapabocas (5932) | 50 | 0 / 0 | 0 / 1 | 500 | 0 / 0 | (…, 0, 1, 500, …) |
| 6 | Agua Brisa (6222) | 0 | 10 / 0 | 1 / 0 | 2.000 | 9 / 0 | (…, 1, 0, 2000, …) |

### 6.5 Devoluciones

- Se devuelve línea por línea (`busquedaDetallefacturaselecionadaDevolucion`):
  regresa la cantidad al inventario con la **misma regla de acarreo** del
  ingreso, borra la línea de `tbl_detallefactura` y crea/actualiza
  `tbl_devolucion` + `tbl_detalledevoluciones`.
- **"Devolución total"** recorre todas las líneas y luego **borra la factura**
  (`DELETE FROM tbl_factura`). El detalle se borra línea por línea.
- `tbl_detalledevoluciones` tiene **0 filas** aunque hay 110 devoluciones:
  el detalle se pierde (o se borra junto con la factura).
- No se devuelve nada al lote de caducidad.

### 6.6 Anulación de factura

- `operacion = eliminarFactura` hace **solo** `DELETE FROM tbl_factura`.
- **No devuelve stock** y **deja el detalle huérfano** (337 líneas con
  `id_factura = 0` y $1.008.300 en ventas sin cabecera).

---

## 7. Créditos y plan separe (impacto en inventario)

| Flujo | Qué pasa con el stock |
|---|---|
| Crédito (`insertarDetalleCredito`) | Descuenta inventario igual que una factura (misma lógica, mismo bug del acarreo). |
| Plan separe (`insertarDetallePlansepare`) | **No descuenta inventario** al separar. |
| Entregar productos (`entregarProductosPl`) | `UPDATE tbl_inventario SET stock = stock - cantidad` → **resta las cajas del campo de sueltos**. Bug grave. |

> Hoy la base no tiene créditos ni plan separe activos (0 filas), pero el
> código sigue disponible y el migrador los contempla.

---

## 8. Costeo: compras sucesivas a distinto precio

### 8.1 Qué hace la21

- `tbl_ingresos` **no guarda el precio pagado**.
- El costo del producto es **un solo número** (`valor`) que el usuario edita
  a mano.
- Al cambiar el costo o el precio en la ficha, se recalcula
  `rentabilidad = (valor_venta − valor) / valor_venta`.
- En "Ingresos por factura" (`changeIngresoFacturaValor`) se puede cambiar
  `valor`, `valor_venta`, `valor_unidad` y se recalcula la rentabilidad.

**Conclusión:** la21 **no tiene costeo promedio ponderado**. Si se compra la
misma referencia a dos precios distintos, el costo queda con el último valor
digitado y no hay trazabilidad de compras.

### 8.2 Qué hace el sistema nuevo (`inventario_ventas`)

- `vb_ingresos.valor_compra` guarda el precio pagado por compra.
- `Ingreso::calcularPreciosIngreso()` aplica **costo promedio ponderado**:

```
costo_nuevo = (stock_antes × costo_actual + cantidad_nueva × precio_compra)
              ÷ (stock_antes + cantidad_nueva)
```

- Recalcula el precio de venta con el margen del producto
  (`venta = costo / (1 − rentabilidad/100)`), respeta el **precio máximo
  regulado** y deja **historial** en `vb_productos_precios_historial`.
- Si el costo actual es 0 o mayor que la compra, toma la compra real.

### 8.3 Ejemplo (para validar la migración y el sistema nuevo)

| Momento | Stock | Costo vigente | Compra | Cálculo | Costo nuevo |
|---|---|---|---|---|---|
| 1 | 10 | $1.000 | 10 und a $1.000 | (10×1.000 + 10×1.000)/20 | $1.000 |
| 2 | 20 | $1.000 | 10 und a $2.000 | (20×1.000 + 10×2.000)/30 | $1.333,33 |
| 3 | 30 | $1.333,33 | 30 und a $1.000 | (30×1.333,33 + 30×1.000)/60 | $1.166,67 |

Con margen del 50 % sobre venta: venta = costo / 0,5 → $2.666,67 → $2.333,33.

> En la21, este producto habría quedado con costo $1.000 (el último digitado)
> y la ganancia reportada sería ficticia.

---

## 9. Calidad de datos (lo que la migración debe resolver)

| Problema | Cantidad | Impacto | Acción sugerida |
|---|---|---|---|
| Fechas de caducidad con año inválido | 3 lotes (304 und) | Lotes "vencidos" en 1907/1928/207 | Corregir con regla (si año < 2000 → +100 años) y reportar |
| Lotes vencidos | 492 | Inventario muerto | Migrar como `VENCIDO` y alertar |
| Lotes con más unidades que el stock | 1.170 productos | Caducidad no confiable | Reconciliar por FIFO contra `tbl_inventario` |
| Cabeceras de caducidad huérfanas | 62 | Ruido | Omitir |
| Detalles de venta sin factura | 337 ($1.008.300) | Ventas perdidas | Cabecera histórica (ya lo hace el migrador) |
| Facturas con valor 0 | 57 | Reportes | Recalcular desde el detalle |
| Facturas cuyo total ≠ suma del detalle | 626 | Reportes de venta | Recalcular `total` desde detalle |
| Cantidades negativas en ventas | 7 | Stock | Revisar manualmente |
| Productos con `unidadCerrada = 0` | 20 | División por cero | Normalizar a 1 |
| Productos con `fraccion > 0` y `fraccion ≠ unidadCerrada` | 43 | Semántica | Usar `fraccion` como unidades por caja |
| `tbl_inventario` duplicado por producto | 7.386 filas / 2.842 productos | Stock erróneo | Usar `MAX(id_inventario)` (ya lo hace) |
| Inventarios con `Unidad` negativa | 7 | Stock | Revisar |
| Ingresos con `cantidadFraccion` en productos sin fracción | 25 | Ruido | Sumar a `cantidad` |
| `tbl_detalledevoluciones` vacía con 110 devoluciones | 110 | Sin trazabilidad | Migrar solo cabeceras y avisar |
| Créditos/plan separe sin registros | 0 | — | No migrar (o migrar vacío) |

---

## 10. Cómo la migración actual traduce la21 → inventario_ventas

Archivo: `C:\xampp\htdocs\misproyectos\migracion\migrar_inventario.py`.

| Origen | Destino (hoy) | Observación |
|---|---|---|
| `tbl_producto.fraccion > 0` | `tipo_venta = 'UNIDAD'`, `fraccion = 1`, `unidad_cerrada = fraccion`, `valor_venta` = caja, `valor_unidad` = suelto | **Se pierde la venta por caja**: el POS nuevo solo deja vender unidades. |
| `tbl_producto.fraccion = 0` | `tipo_venta = 'UNIDAD'`, `unidad_cerrada = unidadCerrada` | Si `unidadCerrada = 0` → 1. |
| `tbl_inventario.Unidad` (cajas) | `vb_inventario.unidad = Unidad` (sin multiplicar) | Queda en **cajas**, no en unidades mínimas (ej.: 4 cajas de 70 → 4 en vez de 280). |
| `tbl_detallefactura.cantidad` / `cantidadFraccion` | `cantidad_unidad` / `cantidad_fraccion` + `unidades_inventario = cantidad × por_caja + fraccion` | Correcto como dato histórico, pero `precio_unitario` queda igual al total de la línea. |
| `tbl_fechacaducidaddetalle` | `vb_lotes` (producto, lote, cantidad, fecha) | Copia la fecha tal cual (incluye las inválidas). |
| `tbl_ingresos` | `vb_ingresos` (sin `valor_compra`) | No hay costo histórico que migrar. |
| Devoluciones | `vb_devoluciones` (sin detalle) | El detalle de origen está vacío. |

### 10.1 El problema central: la "fracción" de la21 no es la "fracción" del sistema nuevo

| Concepto | la21 | inventario_ventas |
|---|---|---|
| Caja | `fraccion` (n.º de sueltos) + `valor_venta` | `unidad_cerrada` + `valor_venta` + `tipo_venta = CAJA` o `CAJA_UNIDAD` |
| Unidad suelta | `valor_unidad`, se vende con `cantidadFraccion` | `valor_unidad`, se vende con `cantidad_fraccion` |
| Stock | `Unidad` (cajas) + `stock` (sueltos) | `unidad` (unidades mínimas) + `fraccion` (decimal) |
| Fracción decimal (0,5 L) | **No existe** | `tipo_venta = FRACCION_DECIMAL` |

La traducción correcta para un producto con `fraccion > 0` es:

```
tipo_venta     = 'CAJA_UNIDAD'          (o 'CAJA' si nunca se vendió el suelto)
unidad_cerrada = fraccion               (70)
valor_venta    = valor_venta            (precio de la caja: 4.000)
valor_unidad   = valor_unidad           (precio del suelto: 100)
valor_compra   = valor / fraccion       (41,43 por hoja)
stock          = Unidad × fraccion + stock   (4 × 70 + 15 = 295)
```

Y para `fraccion = 0`:

```
tipo_venta     = 'UNIDAD'
unidad_cerrada = 1
valor_compra   = valor
stock          = Unidad
```

---

## 11. Propuesta de modelo destino (para discutir antes del prompt)

### 11.1 Producto

| Campo destino | Regla desde la21 |
|---|---|
| `tipo_venta` | `CAJA_UNIDAD` si `fraccion > 0`; `UNIDAD` si `fraccion = 0` |
| `unidad_cerrada` | `fraccion` si > 0; si no, 1 |
| `valor_compra` | `valor / max(1, fraccion)` (costo por unidad mínima) |
| `valor_venta` | `valor_venta` (caja) o `valor_venta` (unidad) |
| `valor_unidad` | `valor_unidad` si `fraccion > 0`; 0 si no |
| `rentabilidad` | recalcular con costo por unidad × unidades de la caja |
| `umbral_alerta_caducidad` | 1 mes por defecto (configurable) |

### 11.2 Inventario

| Campo destino | Regla |
|---|---|
| `unidad` | `Unidad × fraccion + stock` (unidades mínimas) |
| `fraccion` | 0 (la21 no tiene fracción decimal) |

### 11.3 Lotes

| Campo destino | Regla |
|---|---|
| `codigo_lote` | `lote` (o `L{id}` si viene vacío/"none") |
| `cantidad` | `cantidad` del lote (ya está en unidades mínimas) |
| `fecha_vencimiento` | `fechaCaducidad`; si el año es < 2000 → sumar 100 años y reportar |
| Ubicación | **no hay campo destino**: proponer `vb_lotes.ubicacion` o usar `referencia` en un campo nuevo |
| Reconciliación | si Σ lotes > stock → ajustar por FIFO al stock real |

### 11.4 Ventas históricas

- Migrar `cantidad` → `cantidad_unidad` y `cantidadFraccion` → `cantidad_fraccion`.
- `unidades_inventario = cantidad × fraccion + cantidadFraccion`.
- `precio_unitario`: si `cantidad > 0` → `valor_venta`; si solo sueltos →
  `valor_unidad`; si no hay precio → `total_pago / unidades`.
- Recalcular `total` de factura desde el detalle cuando no coincida.

### 11.5 Ingresos históricos

- Migrar como `MANUAL` sin `valor_compra` (no existe en origen) o con el costo
  actual del producto para no dejar el historial vacío (decisión a tomar).

---

## 12. Preguntas para el prompt (decisiones pendientes)

1. ¿Los productos con `fraccion > 0` deben migrar como **`CAJA_UNIDAD`**
   siempre, o como `CAJA` cuando no haya ventas de suelto?
2. ¿La **ubicación** de la referencia ("VITRINA 3", "CAJÓN B") se conserva?
   ¿En un campo nuevo de `vb_lotes`, en la observación o se descarta?
3. Para lotes con más unidades que el stock: ¿ajustar por **FIFO** (consumir
   los más viejos) o dejar el dato y solo reportar?
4. Fechas con año < 2000: ¿corregir (+100 años) o marcar como "fecha
   inválida" para revisión manual?
5. ¿Los ingresos históricos deben llevar un `valor_compra` estimado (costo
   actual) para que el historial de precios tenga datos?
6. ¿Se migran devoluciones sin detalle? ¿Se reconstruyen desde la factura?
7. ¿Se crea una alerta inicial (umbral) para todos los productos o solo para
   los que tienen lotes?

---

## 13. Anexos

### A. Consultas usadas para el análisis (repetibles)

```sql
-- Inventario en unidades mínimas de un producto con caja
SELECT p.id_producto, p.descripcion, p.fraccion, i.Unidad, i.stock,
       i.Unidad * p.fraccion + i.stock AS unidades_minimas
FROM tbl_producto p JOIN tbl_inventario i ON i.id_producto = p.id_producto
WHERE p.fraccion > 0;

-- Lotes con su estado
SELECT p.descripcion, d.lote, d.referencia, d.cantidad, d.fechaCaducidad,
       CASE WHEN d.fechaCaducidad < CURDATE() THEN 'VENCIDO' ELSE 'VIGENTE' END AS estado
FROM tbl_fechacaducidaddetalle d
JOIN tbl_fechacaducidad f ON f.id_fechaCaducidad = d.id_fechaCaducidad
JOIN tbl_producto p ON p.id_producto = f.id_producto
ORDER BY d.fechaCaducidad;

-- Ventas por tipo de producto
SELECT (p.fraccion > 0) AS es_caja,
       SUM(d.cantidad) AS cajas, SUM(d.cantidadFraccion) AS sueltos
FROM tbl_detallefactura d JOIN tbl_producto p ON p.id_producto = d.id_producto
GROUP BY es_caja;
```

### B. Archivos clave de la21

| Archivo | Para qué |
|---|---|
| `app/operaciones/operaciones.php` | Todo el backend (productos, ingresos, ventas, caducidad, créditos). |
| `js/controlador.js` | Toda la lógica del cliente (cálculos de precio, stock, modal de caducidad). |
| `views/producto.php` | Alta/edición de producto. |
| `views/ingresos.php` | Ingresos + modal de caducidad. |
| `views/facturar.php` | POS (caja / unidad). |
| `views/inventario.php` | Inventario, ajustes y pestaña "Producto Por Caducar". |
| `app/conexion.php` | Conexión a BD con reintentos. |

### C. Glosario rápido (droguería)

- **Caja / empaque**: presentación cerrada que trae N unidades (70 hojas, 50 guantes, 30 pañales).
- **Unidad suelta / fracción**: una unidad dentro de la caja (una hoja, un guante, un pañal).
- **Lote**: grupo de unidades fabricadas juntas, con una fecha de vencimiento.
- **Ubicación**: dónde está físicamente el producto (vitrina, cajón, atrás).
- **FIFO**: primero en entrar, primero en salir (se vende lo más viejo primero).
