-- Super Marta World — Fase 13: Notificaciones al Super-Admin (/merengue),
-- Web Push nativo (VAPID + RFC 8291) y preferencias por administrador.
-- Compatible con MySQL 8 (InnoDB / utf8mb4_unicode_ci) y phpMyAdmin.
-- Script idempotente: puede volver a importarse con seguridad sin duplicar estructuras.
-- Nota MySQL 8: No se combinan restricciones CHECK con claves foráneas CASCADE en la misma columna.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ============================================================================
-- 1. Tabla `admin_notifications` (bandeja persistente por administrador)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `admin_notifications` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id` BIGINT UNSIGNED NOT NULL,
    `event_type` VARCHAR(64) NOT NULL,
    `category` ENUM('accounts', 'security', 'moderation', 'ideas') NOT NULL,
    `severity` ENUM('info', 'warning', 'critical') NOT NULL DEFAULT 'info',
    `title` VARCHAR(160) NOT NULL,
    `body` VARCHAR(500) NOT NULL COMMENT 'Solo resumen estructurado; nunca texto libre de menores ni credenciales',
    `action_url` VARCHAR(255) NOT NULL DEFAULT '/merengue/notifications',
    `payload_json` TEXT NULL DEFAULT NULL COMMENT 'Metadatos estructurados sin PII, tokens ni texto libre',
    `dedupe_key` VARCHAR(120) NULL DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `read_at` DATETIME NULL DEFAULT NULL,
    `push_status` ENUM('skipped', 'sent', 'failed') NOT NULL DEFAULT 'skipped',
    `email_status` ENUM('skipped', 'sent', 'failed') NOT NULL DEFAULT 'skipped',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_adm_notif_inbox` (`admin_id`, `is_read`, `created_at`, `id`),
    KEY `idx_adm_notif_cat` (`admin_id`, `category`, `created_at`),
    KEY `idx_adm_notif_dedupe` (`admin_id`, `dedupe_key`, `created_at`),
    KEY `idx_adm_notif_email_cd` (`admin_id`, `event_type`, `email_status`, `created_at`),
    CONSTRAINT `fk_adm_notif_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 2. Tabla `admin_push_subscriptions` (múltiples dispositivos por administrador)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `admin_push_subscriptions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id` BIGINT UNSIGNED NOT NULL,
    `endpoint` VARCHAR(512) NOT NULL,
    `endpoint_hash` CHAR(64) NOT NULL,
    `p256dh_key` VARCHAR(255) NOT NULL,
    `auth_secret` VARCHAR(255) NOT NULL,
    `content_encoding` VARCHAR(32) NOT NULL DEFAULT 'aes128gcm',
    `device_label` VARCHAR(120) NOT NULL DEFAULT 'Dispositivo',
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `fail_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `last_success_at` DATETIME NULL DEFAULT NULL,
    `last_error_at` DATETIME NULL DEFAULT NULL,
    `last_error_code` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_adm_push_admin_endpoint` (`admin_id`, `endpoint_hash`),
    KEY `idx_adm_push_active` (`admin_id`, `is_active`),
    CONSTRAINT `fk_adm_push_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 3. Tabla `admin_notification_preferences` (preferencias por administrador)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `admin_notification_preferences` (
    `admin_id` BIGINT UNSIGNED NOT NULL,
    `push_privacy_mode` ENUM('discreet', 'summary') NOT NULL DEFAULT 'discreet',
    `push_accounts` TINYINT(1) NOT NULL DEFAULT 1,
    `push_security` TINYINT(1) NOT NULL DEFAULT 1,
    `push_moderation` TINYINT(1) NOT NULL DEFAULT 1,
    `push_ideas` TINYINT(1) NOT NULL DEFAULT 1,
    `email_critical_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `email_fallback_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`admin_id`),
    CONSTRAINT `fk_adm_pref_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
