-- Super Marta World — Fase 7: Panel de Administración (/merengue),
-- telemetría real de última conexión (last_seen_at), horas activas de juego
-- y tabla diaria de actividad (user_playtime_daily).
-- Compatible con MySQL 8 (InnoDB / utf8mb4_unicode_ci) y phpMyAdmin.
-- Script idempotente: puede volver a importarse con seguridad sin duplicar columnas ni métricas.
-- Nota MySQL 8: No se combinan restricciones CHECK con claves foráneas CASCADE en la misma columna.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ============================================================================
-- 1. Tabla `admins` (cuentas de administración aisladas de `users`)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `admins` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(190) NOT NULL,
    `email_normalized` VARCHAR(190) NOT NULL,
    `display_name` VARCHAR(80) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `status` ENUM('active', 'disabled') NOT NULL DEFAULT 'active',
    `session_version` INT UNSIGNED NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `last_login_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admins_email_normalized` (`email_normalized`),
    KEY `idx_admins_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 2. Ampliar `audit_logs` con `actor_admin_id` (nullable, FK a `admins`)
-- ============================================================================
SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `audit_logs` ADD COLUMN `actor_admin_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `actor_user_id`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'audit_logs'
      AND `COLUMN_NAME` = 'actor_admin_id'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `audit_logs` ADD KEY `idx_audit_admin_created` (`actor_admin_id`, `created_at`)',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`STATISTICS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'audit_logs'
      AND `INDEX_NAME` = 'idx_audit_admin_created'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_admin` FOREIGN KEY (`actor_admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`TABLE_CONSTRAINTS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'audit_logs'
      AND `CONSTRAINT_NAME` = 'fk_audit_admin'
      AND `CONSTRAINT_TYPE` = 'FOREIGN KEY'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ============================================================================
-- 3. Ampliar `users` con `last_seen_at` y `total_play_seconds`
-- ============================================================================
SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `last_seen_at` DATETIME NULL DEFAULT NULL COMMENT ''Última actividad real del jugador en UTC'' AFTER `last_login_at`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'last_seen_at'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `total_play_seconds` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''Segundos activos de juego acumulados'' AFTER `last_seen_at`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'total_play_seconds'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD KEY `idx_users_last_seen_at` (`last_seen_at`)',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`STATISTICS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `INDEX_NAME` = 'idx_users_last_seen_at'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD KEY `idx_users_total_play_seconds` (`total_play_seconds`)',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`STATISTICS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `INDEX_NAME` = 'idx_users_total_play_seconds'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ============================================================================
-- 4. Ampliar `game_sessions` con `active_seconds` y `last_heartbeat_at`
-- ============================================================================
SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `game_sessions` ADD COLUMN `active_seconds` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''Tiempo activo validado por servidor en esta sesión'' AFTER `status`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'game_sessions'
      AND `COLUMN_NAME` = 'active_seconds'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `game_sessions` ADD COLUMN `last_heartbeat_at` DATETIME NULL DEFAULT NULL COMMENT ''Último latido de actividad validado en UTC'' AFTER `active_seconds`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'game_sessions'
      AND `COLUMN_NAME` = 'last_heartbeat_at'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `game_sessions` ADD KEY `idx_game_sessions_user_mission` (`user_id`, `mission_id`, `status`)',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`STATISTICS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'game_sessions'
      AND `INDEX_NAME` = 'idx_game_sessions_user_mission'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ============================================================================
-- 5. Tabla `user_playtime_daily` (agregado diario para analítica rápida)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `user_playtime_daily` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `play_date` DATE NOT NULL,
    `active_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
    `sessions_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_playtime_daily_user_date` (`user_id`, `play_date`),
    KEY `idx_user_playtime_daily_date` (`play_date`),
    CONSTRAINT `fk_upd_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 6. Backfill inicial seguro (idempotente)
-- ============================================================================

-- 6.1. Backfill de `game_sessions.active_seconds` para sesiones históricas completadas (máx. 1800 s)
UPDATE `game_sessions`
SET `active_seconds` = LEAST(GREATEST(TIMESTAMPDIFF(SECOND, `created_at`, `completed_at`), 0), 1800)
WHERE `status` = 'completed'
  AND `completed_at` IS NOT NULL
  AND `active_seconds` = 0;

-- 6.2. Backfill de `user_playtime_daily` desde `game_sessions` (idempotente mediante GREATEST)
INSERT INTO `user_playtime_daily` (`user_id`, `play_date`, `active_seconds`, `sessions_count`, `updated_at`)
SELECT
    gs.`user_id`,
    DATE(COALESCE(gs.`completed_at`, gs.`created_at`)) AS `play_date`,
    SUM(gs.`active_seconds`) AS `active_seconds`,
    COUNT(*) AS `sessions_count`,
    UTC_TIMESTAMP()
FROM `game_sessions` gs
GROUP BY gs.`user_id`, DATE(COALESCE(gs.`completed_at`, gs.`created_at`))
ON DUPLICATE KEY UPDATE
    `active_seconds` = GREATEST(`user_playtime_daily`.`active_seconds`, VALUES(`active_seconds`)),
    `sessions_count` = GREATEST(`user_playtime_daily`.`sessions_count`, VALUES(`sessions_count`)),
    `updated_at` = UTC_TIMESTAMP();

-- 6.3. Recalcular `users.total_play_seconds` a partir de `game_sessions`
UPDATE `users` u
LEFT JOIN (
    SELECT `user_id`, COALESCE(SUM(`active_seconds`), 0) AS `total_sec`
    FROM `game_sessions`
    GROUP BY `user_id`
) agg ON agg.`user_id` = u.`id`
SET u.`total_play_seconds` = GREATEST(u.`total_play_seconds`, COALESCE(agg.`total_sec`, 0));

-- 6.4. Backfill de `users.last_seen_at` con el máximo timestamp no nulo disponible
UPDATE `users` u
LEFT JOIN (
    SELECT
        `user_id`,
        MAX(GREATEST(COALESCE(`last_used_at`, '1970-01-01 00:00:00'), COALESCE(`created_at`, '1970-01-01 00:00:00'))) AS `max_rt_at`
    FROM `auth_refresh_tokens`
    GROUP BY `user_id`
) rt ON rt.`user_id` = u.`id`
LEFT JOIN (
    SELECT
        `user_id`,
        MAX(GREATEST(COALESCE(`completed_at`, '1970-01-01 00:00:00'), COALESCE(`created_at`, '1970-01-01 00:00:00'))) AS `max_gs_at`
    FROM `game_sessions`
    GROUP BY `user_id`
) gs ON gs.`user_id` = u.`id`
LEFT JOIN (
    SELECT
        `actor_user_id` AS `user_id`,
        MAX(`created_at`) AS `max_audit_at`
    FROM `audit_logs`
    WHERE `actor_user_id` IS NOT NULL
    GROUP BY `actor_user_id`
) al ON al.`user_id` = u.`id`
SET u.`last_seen_at` = NULLIF(
    GREATEST(
        COALESCE(u.`last_seen_at`, '1970-01-01 00:00:00'),
        COALESCE(u.`last_login_at`, '1970-01-01 00:00:00'),
        COALESCE(rt.`max_rt_at`, '1970-01-01 00:00:00'),
        COALESCE(gs.`max_gs_at`, '1970-01-01 00:00:00'),
        COALESCE(al.`max_audit_at`, '1970-01-01 00:00:00')
    ),
    '1970-01-01 00:00:00'
);
