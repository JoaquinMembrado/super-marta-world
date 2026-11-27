-- Migración inicial de Fase 1: comprobación de motor InnoDB y utf8mb4.
-- Las tablas funcionales del proyecto se añadirán en fases posteriores.

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

CREATE TABLE IF NOT EXISTS `_smw_schema_health` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `note` VARCHAR(120) NOT NULL,
    `checked_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
