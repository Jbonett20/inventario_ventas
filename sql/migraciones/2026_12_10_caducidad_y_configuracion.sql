-- ============================================================
-- SIG - Caducidad de productos y configuración general
-- Fecha: 2026-12-10
--
-- 1. vb_productos.umbral_alerta_caducidad: meses de aviso por producto
--    (NULL = usa el valor general de la configuración).
-- 2. vb_ingresos.lote_id: vincula cada compra con el lote que la originó.
--    Así, si se anula la compra, el lote se devuelve al stock y no queda
--    como si todavía hubiera mercancía (ni se pierde la fecha de caducidad).
-- 3. vb_configuracion: parámetros generales editables (meses de aviso).
--
-- Es idempotente: se puede ejecutar varias veces sin error.
-- ============================================================

-- 1. Umbral de aviso por producto (1, 2 o 3 meses)
SET @col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'vb_productos'
      AND COLUMN_NAME = 'umbral_alerta_caducidad'
);
SET @sql := IF(@col = 0,
    'ALTER TABLE `vb_productos` ADD COLUMN `umbral_alerta_caducidad` tinyint(3) UNSIGNED DEFAULT NULL COMMENT ''Meses de aviso antes de caducar (1, 2 o 3). NULL = usa la configuración general'' AFTER `stock_minimo`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. Lote que originó cada compra
SET @col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'vb_ingresos'
      AND COLUMN_NAME = 'lote_id'
);
SET @sql := IF(@col = 0,
    'ALTER TABLE `vb_ingresos` ADD COLUMN `lote_id` int(10) UNSIGNED DEFAULT NULL COMMENT ''Lote (caducidad) que originó este ingreso'' AFTER `id_factura_compra`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'vb_ingresos'
      AND INDEX_NAME = 'idx_ingreso_lote'
);
SET @sql := IF(@idx = 0,
    'ALTER TABLE `vb_ingresos` ADD KEY `idx_ingreso_lote` (`lote_id`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. Configuración general del sistema
CREATE TABLE IF NOT EXISTS `vb_configuracion` (
  `clave` varchar(80) NOT NULL,
  `valor` varchar(255) DEFAULT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `vb_configuracion` (`clave`, `valor`, `descripcion`) VALUES
('caducidad_meses_aviso', '1', 'Meses de aviso por defecto para productos próximos a caducar (1, 2 o 3)')
ON DUPLICATE KEY UPDATE `clave` = `clave`;
