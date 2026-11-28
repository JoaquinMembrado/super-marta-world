-- Super Marta World — Sesiones persistentes con Access Token (1 día) y Refresh Tokens rotativos.
-- Compatible con MySQL 8 (InnoDB / utf8mb4_unicode_ci) y phpMyAdmin.
-- Nota MySQL 8: No se combinan restricciones CHECK con claves foráneas CASCADE en la misma columna.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS `auth_refresh_tokens` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `family_id` CHAR(32) NOT NULL COMMENT 'Identificador de familia/dispositivo para rotación segura y revocación selectiva',
    `token_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 hex del refresh token aleatorio (nunca en texto plano)',
    `session_version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Debe coincidir con users.session_version para seguir siendo válido',
    `user_agent_hash` CHAR(64) NULL DEFAULT NULL COMMENT 'Hash SHA-256 opcional del User-Agent para auditoría',
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `expires_at` DATETIME NOT NULL COMMENT 'Caducidad UTC del refresh token (30 días por defecto, deslizable en cada rotación)',
    `last_used_at` DATETIME NULL DEFAULT NULL,
    `rotated_at` DATETIME NULL DEFAULT NULL COMMENT 'Momento UTC en que este token fue rotado por un sucesor',
    `replaced_by_token_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'ID del refresh token sucesor dentro de la misma familia',
    `revoked_at` DATETIME NULL DEFAULT NULL COMMENT 'Momento UTC de revocación (logout, cambio/reset de clave o detección de reutilización)',
    `revoked_reason` VARCHAR(48) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_auth_refresh_token_hash` (`token_hash`),
    KEY `idx_auth_refresh_user_active` (`user_id`, `revoked_at`, `expires_at`),
    KEY `idx_auth_refresh_family` (`family_id`, `revoked_at`, `expires_at`),
    KEY `idx_auth_refresh_expires` (`expires_at`),
    CONSTRAINT `fk_auth_refresh_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
