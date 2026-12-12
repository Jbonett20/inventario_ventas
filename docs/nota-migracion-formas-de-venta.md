# Nota de migración: formas de venta en `vb_productos`

> Documento de referencia para cuando se haga la migración de datos.
> No es una migración ejecutable todavía: describe el estado actual, los
> datos inconsistentes y el script propuesto.

## 1. Cómo se guarda hoy la "Forma de Venta"

El formulario de Productos ofrece 5 formas, pero en la base de datos solo
existen **3 valores** en `vb_productos.tipo_venta` (`UNIDAD`, `CAJA`,
`FRACCION_DECIMAL`). Las otras dos se traducen:

| Forma en el formulario | `tipo_venta` | `unidad_cerrada` | `fraccion` | Nivel intermedio |
|---|---|---|---|---|
| Unidad (entera) | `UNIDAD` | **1** | 0 | 0 |
| Caja completa | `CAJA` | N (≥2) | 0 | 0 |
| Caja + Unidad | `UNIDAD` | N (≥2) | 1 | 0 |
| Caja + Intermedio + Unidad | `UNIDAD` | niveles × und/nivel | 1 | > 0 |
| Fracción decimal | `FRACCION_DECIMAL` | 1 | 0 | 0 |

La traducción está en `Producto::normalizarEquivalencia()`.

Desde este cambio, **Unidad (entera) fuerza `unidad_cerrada = 1`** y limpia
el nivel intermedio, para que un producto por unidad nunca quede como caja
cerrada (causa del error del POS *"El producto no se vende por unidades
internas sueltas"*).

## 2. Datos actuales (revisión del 2026-12-11, productos activos)

| Caso | Cantidad | Estado |
|---|---|---|
| `tipo_venta = UNIDAD`, `unidad_cerrada > 1`, `fraccion = 0` | 0 | Cajas cerradas correctas |
| `tipo_venta = UNIDAD`, `unidad_cerrada > 1`, `fraccion = 1` | 43 | Caja + Unidad correctas |
| `tipo_venta = UNIDAD`, `unidad_cerrada = 1`, `fraccion = 1` | 1 | **Inconsistente**: ver abajo |
| `tipo_venta = UNIDAD`, `unidad_cerrada = 1`, `fraccion = 0` | ~2952 | Unidad (entera) correctas |

### Producto inconsistente detectado

| id | código | descripción | problema |
|---|---|---|---|
| 282 | 282 | ABRILAR | `fraccion = 1` con `unidad_cerrada = 1` y `valor_unidad = 0`. Se guardó como "Caja + Unidad" sin caja válida. El POS lo agrupa como unidad, pero el backend lo trata como unidad suelta. |

## 3. Script propuesto (a ejecutar en la migración)

```sql
-- 3.1 Unidad (entera): nunca tiene caja ni niveles intermedios.
--     (Ya lo aplica el modelo al guardar; esto corrige datos viejos.)
UPDATE vb_productos
SET unidad_cerrada = 1,
    fraccion = 0,
    unidades_intermedias = 0,
    unidades_por_intermedio = 1,
    nombre_intermedio = NULL,
    valor_intermedio = 0,
    valor_unidad = 0,
    cantidad_por_unidad = 1
WHERE tipo_venta = 'UNIDAD'
  AND unidad_cerrada <= 1
  AND fraccion = 1;

-- 3.2 Recalcular la rentabilidad de los productos que se venden por unidad
--     (antes se multiplicaba el costo por unidad_cerrada aunque fuera 1).
UPDATE vb_productos
SET rentabilidad = ROUND(((valor_venta - valor_compra) / valor_venta) * 100, 2)
WHERE valor_compra > 0
  AND valor_venta > 0
  AND (unidad_cerrada IS NULL OR unidad_cerrada <= 1)
  AND tipo_venta <> 'FRACCION_DECIMAL';
```

> Revisar el resultado de 3.1 antes de confirmar: el producto 282 (ABRILAR)
> queda como venta por unidad. Si en realidad era "Caja + Unidad", hay que
> configurarlo de nuevo desde el modal de Productos (Unidades por caja ≥ 2 y
> Precio Venta unidad suelta).

## 4. Pendiente para la migración

- [ ] Evaluar si conviene guardar la forma de venta tal cual (`CAJA_UNIDAD`,
      `CAJA_INTERMEDIO`) en `tipo_venta` en lugar de traducirla a `UNIDAD`.
      Hoy la forma se deduce de `unidad_cerrada` + `fraccion` + nivel
      intermedio, lo que permite estados imposibles (como el producto 282).
- [ ] Validar en base de datos (CHECK constraint) que `fraccion = 1` implique
      `unidad_cerrada > 1` o nivel intermedio.
- [ ] Revisar los 43 productos "Caja + Unidad": confirmar que todos tienen
      `valor_unidad > 0` (hoy sí) y que su `unidad_cerrada` es la real.
- [x] El POS ya no crea unidades sueltas (`cantidad_fraccion`) en productos por
      unidad: la cantidad va en `cantidad_unidad`. El botón "−" de una caja
      cerrada ahora quita la caja completa en lugar de abrirla.
