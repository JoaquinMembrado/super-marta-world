-- Super Marta World — Fase 20: Registro de dispositivos, SO, resolución e historial de conexiones en /merengue
-- Crea la tabla `user_connections` para sesiones de visita continuas con tiempo activo real,
-- metadatos técnicos de dispositivo/SO/resolución/modo PWA, dirección IP y política de retención,
-- además de ampliar `users` con caché del último dispositivo/IP y tiempo acumulado en app/PWA.
-- Compatible con MySQL 8 (InnoDB / utf8mb4_unicode_ci) y phpMyAdmin.
-- Script 100% idempotente: puede volver a importarse con seguridad sin duplicar columnas ni perder datos.
-- Nota MySQL 8: No se combinan restricciones CHECK con claves foráneas CASCADE en la misma columna.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ============================================================================
-- 1. Tabla `user_connections` (historial de sesiones de visita y dispositivos)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `user_connections` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `connection_token` CHAR(32) NOT NULL,
    `refresh_family_id` CHAR(32) NULL DEFAULT NULL,
    `started_at` DATETIME NOT NULL,
    `last_activity_at` DATETIME NOT NULL,
    `ended_at` DATETIME NULL DEFAULT NULL,
    `active_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
    `heartbeat_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_heartbeat_at` DATETIME NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `start_reason` ENUM('login', 'register', 'session_resume', 'device_change', 'ip_change', 'idle_timeout', 'heartbeat') NOT NULL DEFAULT 'session_resume',
    `end_reason` ENUM('active', 'logout', 'idle_timeout', 'superseded', 'revoked') NOT NULL DEFAULT 'active',
    `device_type` ENUM('mobile', 'tablet', 'desktop', 'bot', 'unknown') NOT NULL DEFAULT 'unknown',
    `device_brand` VARCHAR(64) NULL DEFAULT NULL,
    `device_model` VARCHAR(80) NULL DEFAULT NULL,
    `os_name` VARCHAR(64) NOT NULL DEFAULT 'Desconocido',
    `os_version` VARCHAR(32) NULL DEFAULT NULL,
    `browser_name` VARCHAR(64) NOT NULL DEFAULT 'Desconocido',
    `browser_version` VARCHAR(32) NULL DEFAULT NULL,
    `device_label` VARCHAR(140) NOT NULL DEFAULT 'Dispositivo desconocido',
    `device_signature_hash` CHAR(64) NULL DEFAULT NULL,
    `screen_width` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `screen_height` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `viewport_width` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `viewport_height` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `device_pixel_ratio` DECIMAL(4,2) NULL DEFAULT NULL,
    `orientation` ENUM('portrait', 'landscape', 'unknown') NOT NULL DEFAULT 'unknown',
    `display_mode` ENUM('pwa_standalone', 'browser', 'fullscreen', 'minimal_ui', 'unknown') NOT NULL DEFAULT 'unknown',
    `resolution_bucket` VARCHAR(32) NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `ip_anonymized` VARCHAR(45) NULL DEFAULT NULL,
    `ip_anonymized_at` DATETIME NULL DEFAULT NULL,
    `user_agent_hash` CHAR(64) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_connections_token` (`connection_token`),
    KEY `idx_uc_user_started` (`user_id`, `started_at`),
    KEY `idx_uc_user_active` (`user_id`, `is_active`, `last_activity_at`),
    KEY `idx_uc_started_at` (`started_at`),
    KEY `idx_uc_ip_started` (`ip_address`, `started_at`),
    KEY `idx_uc_device_os_started` (`device_type`, `os_name`, `started_at`),
    KEY `idx_uc_resolution_started` (`resolution_bucket`, `started_at`),
    KEY `idx_uc_display_mode_started` (`display_mode`, `started_at`),
    KEY `idx_uc_retention` (`ip_anonymized_at`, `started_at`),
    CONSTRAINT `fk_user_connections_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 2. Ampliar `users` (idempotente) con tiempo total en app y último dispositivo/IP
-- ============================================================================
SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `total_app_seconds` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''Segundos activos acumulados en la app/PWA'' AFTER `total_play_seconds`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'total_app_seconds'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `last_device_type` ENUM(''mobile'', ''tablet'', ''desktop'', ''bot'', ''unknown'') NULL DEFAULT NULL AFTER `total_app_seconds`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'last_device_type'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `last_device_label` VARCHAR(140) NULL DEFAULT NULL AFTER `last_device_type`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'last_device_label'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `last_os_name` VARCHAR(64) NULL DEFAULT NULL AFTER `last_device_label`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'last_os_name'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `last_resolution` VARCHAR(32) NULL DEFAULT NULL AFTER `last_os_name`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'last_resolution'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `last_display_mode` ENUM(''pwa_standalone'', ''browser'', ''fullscreen'', ''minimal_ui'', ''unknown'') NULL DEFAULT NULL AFTER `last_resolution`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'last_display_mode'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `last_ip_address` VARCHAR(45) NULL DEFAULT NULL AFTER `last_display_mode`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'last_ip_address'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Índices idempotentes en `users`
SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD KEY `idx_users_last_device_type` (`last_device_type`)',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`STATISTICS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `INDEX_NAME` = 'idx_users_last_device_type'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD KEY `idx_users_last_ip_address` (`last_ip_address`)',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`STATISTICS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `INDEX_NAME` = 'idx_users_last_ip_address'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
