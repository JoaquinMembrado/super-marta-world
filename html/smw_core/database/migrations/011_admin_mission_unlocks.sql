-- Super Marta World — Fase 17: Desbloqueo administrativo reversible de niveles (misiones)
-- Permite conceder acceso manual a misiones concretas por jugador o en bloque desde /merengue
-- sin alterar el progreso real (user_mission_progress, user_phase_progress ni user_rewards).
-- Compatible con MySQL 8 (InnoDB / utf8mb4_unicode_ci) y phpMyAdmin.
-- Script idempotente: puede volver a importarse con seguridad sin duplicar filas ni perder datos.
-- Nota MySQL 8: No se combinan restricciones CHECK con claves foráneas CASCADE en la misma columna.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS `user_mission_unlocks` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `mission_id` BIGINT UNSIGNED NOT NULL,
    `unlocked_by_admin_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `reason_code` VARCHAR(48) NOT NULL DEFAULT 'free_exploration',
    `reason_note` VARCHAR(240) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_umu_user_mission` (`user_id`, `mission_id`),
    KEY `idx_umu_mission` (`mission_id`, `created_at`),
    KEY `idx_umu_admin_created` (`unlocked_by_admin_id`, `created_at`),
    CONSTRAINT `fk_umu_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_umu_mission`
        FOREIGN KEY (`mission_id`) REFERENCES `missions` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_umu_admin`
        FOREIGN KEY (`unlocked_by_admin_id`) REFERENCES `admins` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
