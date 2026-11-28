-- Super Marta World — Fase 3: Mundos, mapa dinámico, misiones, fases,
-- requisitos de desbloqueo, progreso de usuarios, sesiones de minijuego y recompensas.
-- Compatible con MySQL 8 (InnoDB / utf8mb4_unicode_ci) y phpMyAdmin.
-- Nota MySQL 8: No se combinan restricciones CHECK con claves foráneas CASCADE en la misma columna.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS `worlds` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(64) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `subtitle` VARCHAR(160) NULL DEFAULT NULL,
    `description` TEXT NOT NULL,
    `map_theme` VARCHAR(48) NOT NULL DEFAULT 'tenerife_island',
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `display_order` INT UNSIGNED NOT NULL DEFAULT 1,
    `status` ENUM('draft', 'active', 'archived') NOT NULL DEFAULT 'active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_worlds_slug` (`slug`),
    KEY `idx_worlds_status_order` (`status`, `display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `missions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `world_id` BIGINT UNSIGNED NOT NULL,
    `slug` VARCHAR(64) NOT NULL,
    `code` VARCHAR(32) NOT NULL COMMENT 'Código interno de misión, ej. TFN-01',
    `name` VARCHAR(120) NOT NULL,
    `zone_label` VARCHAR(80) NOT NULL DEFAULT '',
    `short_description` VARCHAR(255) NOT NULL,
    `description` TEXT NOT NULL,
    `icon_key` VARCHAR(48) NOT NULL DEFAULT 'star',
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `game_module` VARCHAR(80) NULL DEFAULT NULL COMMENT 'Carpeta del módulo en smw_core/games/missions/ (NULL si está en preparación)',
    `map_x` DECIMAL(5,2) NOT NULL DEFAULT 50.00 COMMENT 'Coordenada X en porcentaje (0-100) sobre el mapa del mundo',
    `map_y` DECIMAL(5,2) NOT NULL DEFAULT 50.00 COMMENT 'Coordenada Y en porcentaje (0-100) sobre el mapa del mundo',
    `is_final_stage` TINYINT(1) NOT NULL DEFAULT 0,
    `is_repeatable` TINYINT(1) NOT NULL DEFAULT 1,
    `reward_first_time_only` TINYINT(1) NOT NULL DEFAULT 1,
    `display_order` INT UNSIGNED NOT NULL DEFAULT 1,
    `status` ENUM('draft', 'published', 'archived') NOT NULL DEFAULT 'published',
    `published_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_missions_slug` (`slug`),
    UNIQUE KEY `uq_missions_code` (`code`),
    KEY `idx_missions_world_status_order` (`world_id`, `status`, `display_order`),
    CONSTRAINT `fk_missions_world`
        FOREIGN KEY (`world_id`) REFERENCES `worlds` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mission_phases` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `mission_id` BIGINT UNSIGNED NOT NULL,
    `phase_code` VARCHAR(48) NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `description` TEXT NOT NULL,
    `display_order` INT UNSIGNED NOT NULL DEFAULT 1,
    `phase_type` VARCHAR(48) NOT NULL DEFAULT 'puzzle',
    `validation_type` VARCHAR(48) NOT NULL DEFAULT 'server_challenge',
    `config_json` JSON NULL DEFAULT NULL,
    `fragment_code` VARCHAR(16) NOT NULL COMMENT 'Fragmento coleccionable otorgado al completar la fase',
    `min_duration_seconds` INT UNSIGNED NOT NULL DEFAULT 3,
    `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_mission_phases_code` (`mission_id`, `phase_code`),
    KEY `idx_mission_phases_order` (`mission_id`, `status`, `display_order`),
    CONSTRAINT `fk_mission_phases_mission`
        FOREIGN KEY (`mission_id`) REFERENCES `missions` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mission_requirements` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `mission_id` BIGINT UNSIGNED NOT NULL,
    `requirement_type` ENUM('mission_completed', 'min_world_missions_completed') NOT NULL DEFAULT 'mission_completed',
    `required_mission_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `required_count` INT UNSIGNED NULL DEFAULT NULL,
    `description` VARCHAR(180) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_mission_req_unique` (`mission_id`, `requirement_type`, `required_mission_id`),
    KEY `idx_mission_req_mission` (`mission_id`),
    KEY `idx_mission_req_required` (`required_mission_id`),
    CONSTRAINT `fk_mission_req_mission`
        FOREIGN KEY (`mission_id`) REFERENCES `missions` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_mission_req_required_mission`
        FOREIGN KEY (`required_mission_id`) REFERENCES `missions` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_mission_progress` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `mission_id` BIGINT UNSIGNED NOT NULL,
    `status` ENUM('in_progress', 'completed') NOT NULL DEFAULT 'in_progress',
    `attempts_count` INT UNSIGNED NOT NULL DEFAULT 1,
    `best_score` INT UNSIGNED NULL DEFAULT NULL,
    `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at` DATETIME NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_ump_user_mission` (`user_id`, `mission_id`),
    KEY `idx_ump_user_status` (`user_id`, `status`),
    KEY `idx_ump_mission` (`mission_id`),
    CONSTRAINT `fk_ump_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ump_mission`
        FOREIGN KEY (`mission_id`) REFERENCES `missions` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_phase_progress` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `mission_id` BIGINT UNSIGNED NOT NULL,
    `phase_id` BIGINT UNSIGNED NOT NULL,
    `status` ENUM('in_progress', 'completed') NOT NULL DEFAULT 'in_progress',
    `score` INT UNSIGNED NULL DEFAULT NULL,
    `fragment_obtained` VARCHAR(16) NULL DEFAULT NULL,
    `validation_reference` CHAR(64) NULL DEFAULT NULL,
    `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at` DATETIME NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_upp_user_phase` (`user_id`, `phase_id`),
    KEY `idx_upp_user_mission` (`user_id`, `mission_id`, `status`),
    CONSTRAINT `fk_upp_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_upp_mission`
        FOREIGN KEY (`mission_id`) REFERENCES `missions` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_upp_phase`
        FOREIGN KEY (`phase_id`) REFERENCES `mission_phases` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `game_sessions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `mission_id` BIGINT UNSIGNED NOT NULL,
    `phase_id` BIGINT UNSIGNED NOT NULL,
    `session_token_hash` CHAR(64) NOT NULL,
    `challenge_json` JSON NOT NULL,
    `last_event_id` VARCHAR(64) NULL DEFAULT NULL,
    `status` ENUM('active', 'completed', 'expired', 'invalidated') NOT NULL DEFAULT 'active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME NOT NULL,
    `completed_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_game_sessions_token_hash` (`session_token_hash`),
    KEY `idx_game_sessions_user_phase` (`user_id`, `phase_id`, `status`),
    KEY `idx_game_sessions_expires` (`expires_at`),
    CONSTRAINT `fk_gs_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_gs_mission`
        FOREIGN KEY (`mission_id`) REFERENCES `missions` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_gs_phase`
        FOREIGN KEY (`phase_id`) REFERENCES `mission_phases` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `game_rewards` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `mission_id` BIGINT UNSIGNED NOT NULL,
    `phase_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `reward_type` ENUM('badge', 'stamp', 'fragment', 'trophy', 'item') NOT NULL DEFAULT 'stamp',
    `reward_code` VARCHAR(48) NOT NULL,
    `title` VARCHAR(120) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `icon_key` VARCHAR(48) NOT NULL DEFAULT 'star',
    `reward_data` JSON NULL DEFAULT NULL,
    `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_game_rewards_code` (`reward_code`),
    KEY `idx_game_rewards_mission` (`mission_id`, `status`),
    CONSTRAINT `fk_gr_mission`
        FOREIGN KEY (`mission_id`) REFERENCES `missions` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_gr_phase`
        FOREIGN KEY (`phase_id`) REFERENCES `mission_phases` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_rewards` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `reward_id` BIGINT UNSIGNED NOT NULL,
    `obtained_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_rewards_pair` (`user_id`, `reward_id`),
    KEY `idx_user_rewards_user` (`user_id`, `obtained_at`),
    CONSTRAINT `fk_ur_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ur_reward`
        FOREIGN KEY (`reward_id`) REFERENCES `game_rewards` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
