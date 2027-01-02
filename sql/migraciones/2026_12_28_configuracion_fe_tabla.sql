-- ============================================================
-- SIG - Tabla de configuracion de Facturacion Electronica (DIAN)
-- Fecha: 2026-12-28
--
-- Crea la tabla vb_configuraciones VACIA (solo estructura) en
-- cualquier base de datos donde no exista.
-- Si ya existe, no la borra ni la modifica.
--
-- Despues de crear la tabla, ejecutar:
--   2026_12_28_configuracion_fe.sql  (inserta/actualiza los datos)
-- ============================================================

CREATE TABLE IF NOT EXISTS `vb_configuraciones` (
  `id_config` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `grupo` varchar(50) NOT NULL COMMENT 'Grupo de configuracion',
  `clave` varchar(100) NOT NULL COMMENT 'Clave unica dentro del grupo',
  `valor` text DEFAULT NULL COMMENT 'Valor almacenado',
  `tipo` enum('TEXTO','NUMERO','BOOLEANO','JSON') NOT NULL DEFAULT 'TEXTO',
  `comentario` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_config`),
  UNIQUE KEY `idx_config_grupo_clave` (`grupo`,`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
