-- Super Marta World — Migración 008: Sustitución de `users.age` por `users.birth_date`
-- Compatible con MySQL 8 (InnoDB / utf8mb4_unicode_ci) y phpMyAdmin.
-- Script idempotente: puede re-ejecutarse con seguridad aunque `age` ya haya sido eliminada
-- y sin sobrescribir ni perder valores ya existentes en `birth_date`.
--
-- Nota MySQL 8: No se añaden restricciones CHECK con CURDATE()/NOW() sobre `birth_date`
-- porque MySQL 8 prohíbe funciones no deterministas en CHECK. La validación del rango
-- lógico de edad (4–120 años respecto al día actual en Europe/Madrid) se aplica en PHP
-- mediante `SMW\Validators\BirthDateValidator`.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ============================================================================
-- 1. Añadir columna `birth_date` a `users` (si no existe)
-- ============================================================================
SET @sql := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `birth_date` DATE NULL DEFAULT NULL COMMENT ''Fecha de cumpleaños/nacimiento privada; no visible en perfil público'' AFTER `session_version`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'birth_date'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ============================================================================
-- 2. Backfill retroactivo desde `created_at` y `age` (solo si `age` aún existe)
--    Conserva mes y día de `created_at` restando `age` años.
--    Si `age` es NULL, `birth_date` permanece NULL.
--    Si `created_at` es 29 de febrero y el año resultante no es bisiesto,
--    MySQL 8 ajusta automáticamente `DATE_SUB` al 28 de febrero sin error.
-- ============================================================================
SET @sql := (
    SELECT IF(
        COUNT(*) > 0,
        'UPDATE `users` SET `birth_date` = DATE_SUB(DATE(`created_at`), INTERVAL `age` YEAR) WHERE `age` IS NOT NULL AND `birth_date` IS NULL',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'age'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ============================================================================
-- 3. Eliminar restricción CHECK `chk_users_age_range` (si existe) antes de
--    borrar la columna `age` para evitar errores de dependencia en MySQL 8.
-- ============================================================================
SET @sql := (
    SELECT IF(
        COUNT(*) > 0,
        'ALTER TABLE `users` DROP CHECK `chk_users_age_range`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`TABLE_CONSTRAINTS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `CONSTRAINT_NAME` = 'chk_users_age_range'
      AND `CONSTRAINT_TYPE` = 'CHECK'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ============================================================================
-- 4. Eliminar definitivamente la columna `age` (si existe)
-- ============================================================================
SET @sql := (
    SELECT IF(
        COUNT(*) > 0,
        'ALTER TABLE `users` DROP COLUMN `age`',
        'SELECT 1'
    )
    FROM `INFORMATION_SCHEMA`.`COLUMNS`
    WHERE `TABLE_SCHEMA` = DATABASE()
      AND `TABLE_NAME` = 'users'
      AND `COLUMN_NAME` = 'age'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
