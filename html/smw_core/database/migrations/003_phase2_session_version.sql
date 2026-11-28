-- Super Marta World — Migración incremental segura (MySQL 8 / phpMyAdmin)
-- Añade la columna `session_version` a la tabla `users` únicamente si todavía no existe.
-- Útil si la tabla `users` ya había sido creada antes de incorporar `session_version` en 002.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

SET @smw_has_session_version := (
    SELECT COUNT(*)
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'session_version'
);

SET @smw_sql := IF(
    @smw_has_session_version = 0,
    'ALTER TABLE `users` ADD COLUMN `session_version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''Permite invalidar todas las sesiones activas tras cambiar o restablecer contraseña'' AFTER `password_hash`',
    'SELECT ''La columna session_version ya existe en users.'' AS info'
);

PREPARE `smw_stmt` FROM @smw_sql;
EXECUTE `smw_stmt`;
DEALLOCATE PREPARE `smw_stmt`;
