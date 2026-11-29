-- Super Marta World — Fase 12: Taller de Ideas (Buzón visual y guiado de sugerencias infantil)
-- Tabla `user_suggestions` con gestión y respuesta unidireccional desde `/merengue/suggestions`.
-- Compatible con MySQL 8 (InnoDB / utf8mb4_unicode_ci) y phpMyAdmin.
-- Script idempotente: puede volver a importarse con seguridad sin duplicar estructuras.
-- Nota MySQL 8: No se combinan restricciones CHECK con claves foráneas CASCADE en la misma columna.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS `user_suggestions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `category` ENUM('new_idea', 'bug', 'improvement', 'confusion', 'praise') NOT NULL,
    `area_code` VARCHAR(64) NOT NULL,
    `sub_area_code` VARCHAR(64) NULL DEFAULT NULL,
    `feeling_code` VARCHAR(32) NOT NULL,
    `quick_tags_json` JSON NULL DEFAULT NULL,
    `prompt_primary` TEXT NOT NULL,
    `prompt_secondary` TEXT NULL DEFAULT NULL,
    `context_json` JSON NULL DEFAULT NULL COMMENT 'Solo metadatos técnicos no personales (device_class, display_mode, source_path)',
    `status` ENUM('new', 'reviewing', 'planned', 'done', 'archived') NOT NULL DEFAULT 'new',
    `admin_public_reply` VARCHAR(280) NULL DEFAULT NULL,
    `admin_internal_note` VARCHAR(500) NULL DEFAULT NULL,
    `reviewed_by_admin_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `reviewed_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_suggestions_status_created` (`status`, `created_at`),
    KEY `idx_suggestions_user_created` (`user_id`, `created_at`),
    KEY `idx_suggestions_category_area` (`category`, `area_code`),
    KEY `idx_suggestions_feeling` (`feeling_code`),
    CONSTRAINT `fk_suggestions_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_suggestions_admin`
        FOREIGN KEY (`reviewed_by_admin_id`) REFERENCES `admins` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
