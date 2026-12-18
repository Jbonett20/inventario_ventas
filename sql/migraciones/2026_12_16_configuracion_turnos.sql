-- ============================================================
-- SIG - Configuración de turnos de caja
-- Fecha: 2026-12-16
--
-- 1. vb_turnos_config: turnos definidos por el administrador
--    (nombre, hora de inicio y fin, base diaria, días de la semana).
-- 2. vb_turnos_caja: columnas para vincular el turno operativo con su
--    configuración, guardar la base diaria, la hora programada y el
--    estado PAUSADO.
-- 3. vb_turnos_pausas: historial de pausas/reanudaciones del turno.
--
-- Es idempotente: se puede ejecutar varias veces sin error.
-- ============================================================

CREATE TABLE IF NOT EXISTS `vb_turnos_config` (
  `id_turno_config` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fin` time NOT NULL,
  `base_diaria` decimal(14,2) NOT NULL DEFAULT 0.00,
  `dias_semana` varchar(20) NOT NULL DEFAULT '1,2,3,4,5,6,7' COMMENT '1=Lunes ... 7=Domingo',
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_turno_config`),
  KEY `idx_turno_config_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `vb_turnos_pausas` (
  `id_pausa` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_turno` int(10) UNSIGNED NOT NULL,
  `id_usuario` int(10) UNSIGNED NOT NULL,
  `pausado_en` datetime NOT NULL,
  `reanudado_en` datetime DEFAULT NULL,
  `motivo` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_pausa`),
  KEY `idx_turno_pausa_turno` (`id_turno`),
  CONSTRAINT `fk_turno_pausa_turno` FOREIGN KEY (`id_turno`) REFERENCES `vb_turnos_caja` (`id_turno`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 1. Columnas nuevas en vb_turnos_caja
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vb_turnos_caja' AND COLUMN_NAME = 'id_turno_config');
SET @sql := IF(@col = 0, 'ALTER TABLE `vb_turnos_caja` ADD COLUMN `id_turno_config` int(10) UNSIGNED DEFAULT NULL COMMENT ''Turno configurado por el administrador'' AFTER `id_usuario`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vb_turnos_caja' AND COLUMN_NAME = 'base_diaria');
SET @sql := IF(@col = 0, 'ALTER TABLE `vb_turnos_caja` ADD COLUMN `base_diaria` decimal(14,2) NOT NULL DEFAULT 0.00 COMMENT ''Base diaria asignada al turno'' AFTER `base_inicial`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vb_turnos_caja' AND COLUMN_NAME = 'hora_inicio_prevista');
SET @sql := IF(@col = 0, 'ALTER TABLE `vb_turnos_caja` ADD COLUMN `hora_inicio_prevista` time DEFAULT NULL COMMENT ''Hora de inicio programada'' AFTER `base_diaria`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vb_turnos_caja' AND COLUMN_NAME = 'hora_fin_prevista');
SET @sql := IF(@col = 0, 'ALTER TABLE `vb_turnos_caja` ADD COLUMN `hora_fin_prevista` time DEFAULT NULL COMMENT ''Hora de fin programada'' AFTER `hora_inicio_prevista`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vb_turnos_caja' AND COLUMN_NAME = 'pausado_en');
SET @sql := IF(@col = 0, 'ALTER TABLE `vb_turnos_caja` ADD COLUMN `pausado_en` datetime DEFAULT NULL COMMENT ''Momento en que el turno fue pausado'' AFTER `cerrado_en`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Ampliar el enum de estado para incluir PAUSADO
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vb_turnos_caja' AND COLUMN_NAME = 'estado' AND COLUMN_TYPE NOT LIKE '%PAUSADO%');
SET @sql := IF(@col > 0, 'ALTER TABLE `vb_turnos_caja` MODIFY COLUMN `estado` enum(''ABIERTO'',''PAUSADO'',''CERRADO'') NOT NULL DEFAULT ''ABIERTO''', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. Índices de apoyo
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vb_turnos_caja' AND INDEX_NAME = 'idx_turno_config');
SET @sql := IF(@idx = 0, 'ALTER TABLE `vb_turnos_caja` ADD KEY `idx_turno_config` (`id_turno_config`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vb_turnos_caja' AND INDEX_NAME = 'idx_turno_usuario_estado');
SET @sql := IF(@idx = 0, 'ALTER TABLE `vb_turnos_caja` ADD KEY `idx_turno_usuario_estado` (`id_usuario`, `estado`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Propietario del crédito (cajero que lo crea)
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vb_creditos' AND COLUMN_NAME = 'id_usuario');
SET @sql := IF(@col = 0, 'ALTER TABLE `vb_creditos` ADD COLUMN `id_usuario` int(10) UNSIGNED DEFAULT NULL COMMENT ''Usuario/cajero que creó el crédito'' AFTER `id_cliente`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vb_creditos' AND INDEX_NAME = 'idx_credito_usuario');
SET @sql := IF(@idx = 0, 'ALTER TABLE `vb_creditos` ADD KEY `idx_credito_usuario` (`id_usuario`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;