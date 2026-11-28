-- Super Marta World — Fase 2: Usuarios, verificación, recuperación,
-- invitaciones, perfil, amistades, bloqueos, notificaciones, rate limit y auditoría.
-- Compatible con MySQL 8 (InnoDB / utf8mb4_unicode_ci).

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id` VARCHAR(16) NOT NULL COMMENT 'Identificador público único, ej. SMW-7K4P9X',
    `nickname` VARCHAR(24) NOT NULL,
    `nickname_normalized` VARCHAR(24) NOT NULL,
    `email` VARCHAR(190) NOT NULL,
    `email_normalized` VARCHAR(190) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `session_version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Permite invalidar todas las sesiones activas tras cambiar o restablecer contraseña',
    `age` TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'Dato privado por defecto; no visible en perfil público',
    `avatar_key` VARCHAR(48) NOT NULL DEFAULT 'marta_explorer',
    `account_status` ENUM('pending_verification', 'active', 'suspended') NOT NULL DEFAULT 'pending_verification',
    `email_verified_at` DATETIME NULL DEFAULT NULL,
    `invited_by_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `last_login_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_player_id` (`player_id`),
    UNIQUE KEY `uq_users_nickname_normalized` (`nickname_normalized`),
    UNIQUE KEY `uq_users_email_normalized` (`email_normalized`),
    KEY `idx_users_account_status` (`account_status`),
    KEY `idx_users_invited_by` (`invited_by_user_id`),
    CONSTRAINT `chk_users_age_range` CHECK (`age` IS NULL OR (`age` >= 4 AND `age` <= 120)),
    CONSTRAINT `fk_users_invited_by`
        FOREIGN KEY (`invited_by_user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_verification_tokens` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 hex del token aleatorio',
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_evt_token_hash` (`token_hash`),
    KEY `idx_evt_user_expires` (`user_id`, `expires_at`, `used_at`),
    CONSTRAINT `fk_evt_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 hex del token aleatorio',
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_prt_token_hash` (`token_hash`),
    KEY `idx_prt_user_expires` (`user_id`, `expires_at`, `used_at`),
    CONSTRAINT `fk_prt_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `invitations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 hex normalizado del código de invitación',
    `code_display` VARCHAR(32) NOT NULL COMMENT 'Código legible para mostrar/copiar por el creador',
    `inviter_user_id` BIGINT UNSIGNED NOT NULL,
    `max_uses` INT UNSIGNED NOT NULL DEFAULT 1,
    `usage_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `status` ENUM('active', 'exhausted', 'expired', 'revoked') NOT NULL DEFAULT 'active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `revoked_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_invitations_code_hash` (`code_hash`),
    KEY `idx_invitations_inviter_status` (`inviter_user_id`, `status`),
    KEY `idx_invitations_expires_at` (`expires_at`),
    CONSTRAINT `chk_invitations_counts` CHECK (`max_uses` >= 1 AND `usage_count` <= `max_uses`),
    CONSTRAINT `fk_invitations_inviter`
        FOREIGN KEY (`inviter_user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `invitation_uses` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invitation_id` BIGINT UNSIGNED NOT NULL,
    `invited_user_id` BIGINT UNSIGNED NOT NULL,
    `inviter_user_id` BIGINT UNSIGNED NOT NULL,
    `used_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_invitation_uses_invited_user` (`invited_user_id`),
    KEY `idx_invitation_uses_invitation` (`invitation_id`, `used_at`),
    KEY `idx_invitation_uses_inviter` (`inviter_user_id`, `used_at`),
    CONSTRAINT `fk_inv_uses_invitation`
        FOREIGN KEY (`invitation_id`) REFERENCES `invitations` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_inv_uses_invited`
        FOREIGN KEY (`invited_user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_inv_uses_inviter`
        FOREIGN KEY (`inviter_user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `friendship_requests` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `requester_user_id` BIGINT UNSIGNED NOT NULL,
    `recipient_user_id` BIGINT UNSIGNED NOT NULL,
    `status` ENUM('pending', 'accepted', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `responded_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_fr_recipient_status` (`recipient_user_id`, `status`, `created_at`),
    KEY `idx_fr_requester_status` (`requester_user_id`, `status`, `created_at`),
    KEY `idx_fr_pair_status` (`requester_user_id`, `recipient_user_id`, `status`),
    CONSTRAINT `fk_fr_requester`
        FOREIGN KEY (`requester_user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_fr_recipient`
        FOREIGN KEY (`recipient_user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `friendships` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_a_id` BIGINT UNSIGNED NOT NULL COMMENT 'Siempre menor que user_b_id (orden canónico garantizado por SocialService)',
    `user_b_id` BIGINT UNSIGNED NOT NULL COMMENT 'Siempre mayor que user_a_id (orden canónico garantizado por SocialService)',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_friendships_canonical_pair` (`user_a_id`, `user_b_id`),
    KEY `idx_friendships_user_a` (`user_a_id`),
    KEY `idx_friendships_user_b` (`user_b_id`),
    CONSTRAINT `fk_friendships_user_a`
        FOREIGN KEY (`user_a_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_friendships_user_b`
        FOREIGN KEY (`user_b_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_blocks` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `blocker_user_id` BIGINT UNSIGNED NOT NULL,
    `blocked_user_id` BIGINT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_blocks_pair` (`blocker_user_id`, `blocked_user_id`),
    KEY `idx_user_blocks_blocked` (`blocked_user_id`),
    CONSTRAINT `fk_blocks_blocker`
        FOREIGN KEY (`blocker_user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_blocks_blocked`
        FOREIGN KEY (`blocked_user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `type` VARCHAR(48) NOT NULL COMMENT 'friendship_received | friendship_accepted | invitation_used | invitation_revoked',
    `payload_json` JSON NULL DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `read_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_user_read_date` (`user_id`, `is_read`, `created_at`),
    CONSTRAINT `fk_notifications_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `bucket_key` VARCHAR(128) NOT NULL,
    `hits` INT UNSIGNED NOT NULL DEFAULT 1,
    `window_expires_at` DATETIME NOT NULL,
    `blocked_until` DATETIME NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_rate_limits_bucket` (`bucket_key`),
    KEY `idx_rate_limits_window_expires` (`window_expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `actor_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `action` VARCHAR(64) NOT NULL,
    `target_type` VARCHAR(32) NULL DEFAULT NULL,
    `target_id` VARCHAR(64) NULL DEFAULT NULL,
    `metadata_json` JSON NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_actor_created` (`actor_user_id`, `created_at`),
    KEY `idx_audit_action_created` (`action`, `created_at`),
    CONSTRAINT `fk_audit_actor`
        FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
