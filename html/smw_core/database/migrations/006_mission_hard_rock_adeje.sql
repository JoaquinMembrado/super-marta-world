-- Super Marta World — Misión 2 del Mundo 1 (Isla de Tenerife): Hotel Hard Rock (Adeje)
-- Script idempotente para importar en phpMyAdmin (MySQL 8 · InnoDB · utf8mb4_unicode_ci)
-- DESPUÉS de 004_phase3_worlds_missions_games.sql y 002_seed_world_tenerife.sql.
--
-- Comportamiento seguro de claves foráneas (comprobado en 004_phase3_worlds_missions_games.sql):
--   * user_phase_progress.phase_id -> mission_phases.id (ON DELETE CASCADE)
--   * game_sessions.phase_id       -> mission_phases.id (ON DELETE CASCADE)
--   * game_rewards.phase_id        -> mission_phases.id (ON DELETE CASCADE)
--     (STAMP-TFN-HARDROCK tiene phase_id = NULL, por lo que permanece completamente intacto)
--   * mission_requirements         -> referencia a missions.id, no a mission_phases.id (intacto)
-- Las fases provisionales 'check-in-ritmo' y 'llave-suite' no tenían módulo jugable,
-- por lo que su eliminación no afecta a ningún progreso válido de jugadores.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- 1. Localizar IDs necesarios
SET @m_airport  := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-aeropuerto' LIMIT 1);
SET @m_hardrock := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-hard-rock-adeje' LIMIT 1);
SET @m_siam     := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-siam-park' LIMIT 1);
SET @m_parasail := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-parasailing-playa' LIMIT 1);
SET @m_kayak    := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-kayak-los-gigantes' LIMIT 1);
SET @m_norte    := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-norte-isla' LIMIT 1);
SET @m_bajamar  := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-piscinas-bajamar' LIMIT 1);
SET @m_buggy    := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-buggy-teide' LIMIT 1);

-- 2. Actualizar metadatos y módulo jugable de la misión Hotel Hard Rock (Adeje)
UPDATE `missions`
SET
    `game_module` = 'tenerife-hard-rock',
    `short_description` = 'Explora el plano del Hotel Hard Rock, vence en el torneo de pin-pon y sumérgete en una aventura de snorkel.',
    `description` = '¡Bienvenida al Hotel Hard Rock de Adeje! Recorre el plano interactivo del resort para elegir tus retos: demuestra tu habilidad en el torneo de pin-pon de la terraza y bucea en el arcade submarino de snorkel para conseguir tu sello y abrir todas las excursiones de Tenerife.',
    `is_repeatable` = 1,
    `reward_first_time_only` = 1,
    `updated_at` = UTC_TIMESTAMP()
WHERE `id` = @m_hardrock;

-- 3. Eliminar las antiguas fases provisionales no jugables ('check-in-ritmo' y 'llave-suite')
DELETE FROM `mission_phases`
WHERE `mission_id` = @m_hardrock
  AND `phase_code` IN ('check-in-ritmo', 'llave-suite');

-- 4. Insertar o actualizar las 2 fases reales de la misión Hotel Hard Rock (Adeje)
INSERT INTO `mission_phases` (
    `mission_id`, `phase_code`, `name`, `description`, `display_order`,
    `phase_type`, `validation_type`, `config_json`, `fragment_code`, `min_duration_seconds`, `status`
)
SELECT
    @m_hardrock,
    'ping-pong',
    'Pin-Pon en la Terraza',
    'Elige el nivel de tu contrincante y la duración del partido (5, 7 u 11 puntos) y gana el torneo de pin-pon del hotel.',
    1,
    'skill',
    'server_challenge',
    JSON_OBJECT('difficulties', JSON_ARRAY('easy', 'normal', 'pro'), 'target_scores', JSON_ARRAY(5, 7, 11), 'deuce_max_extra', 3),
    'HRK-3P1',
    10,
    'active'
WHERE @m_hardrock IS NOT NULL
UNION ALL
SELECT
    @m_hardrock,
    'snorkel',
    'Snorkel en la Laguna Atlántica',
    'Bucea al estilo arcade clásico desde la playa del hotel, esquiva la fauna marina, recoge tesoros y alcanza la boya final.',
    2,
    'skill',
    'server_challenge',
    JSON_OBJECT('course_length', 3600, 'collectible_count', 12, 'min_collectibles', 6, 'checkpoint_count', 3, 'time_limit_sec', 95, 'max_hearts', 3),
    'HRK-8S5',
    12,
    'active'
WHERE @m_hardrock IS NOT NULL
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `display_order` = VALUES(`display_order`),
    `phase_type` = VALUES(`phase_type`),
    `validation_type` = VALUES(`validation_type`),
    `config_json` = VALUES(`config_json`),
    `fragment_code` = VALUES(`fragment_code`),
    `min_duration_seconds` = VALUES(`min_duration_seconds`),
    `status` = VALUES(`status`),
    `updated_at` = UTC_TIMESTAMP();

-- 5. Garantizar que los requisitos de desbloqueo (Aeropuerto -> Hard Rock -> 6 excursiones) siguen intactos
INSERT IGNORE INTO `mission_requirements` (`mission_id`, `requirement_type`, `required_mission_id`, `description`)
SELECT @m_hardrock, 'mission_completed', @m_airport, 'Completa el Aeropuerto de Tenerife para llegar al hotel.'
WHERE @m_hardrock IS NOT NULL AND @m_airport IS NOT NULL
UNION ALL
SELECT @m_siam, 'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'
WHERE @m_siam IS NOT NULL AND @m_hardrock IS NOT NULL
UNION ALL
SELECT @m_parasail, 'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'
WHERE @m_parasail IS NOT NULL AND @m_hardrock IS NOT NULL
UNION ALL
SELECT @m_kayak, 'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'
WHERE @m_kayak IS NOT NULL AND @m_hardrock IS NOT NULL
UNION ALL
SELECT @m_norte, 'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'
WHERE @m_norte IS NOT NULL AND @m_hardrock IS NOT NULL
UNION ALL
SELECT @m_bajamar, 'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'
WHERE @m_bajamar IS NOT NULL AND @m_hardrock IS NOT NULL
UNION ALL
SELECT @m_buggy, 'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'
WHERE @m_buggy IS NOT NULL AND @m_hardrock IS NOT NULL;

-- 6. Mantener actualizado el sello de recompensa STAMP-TFN-HARDROCK (phase_id = NULL)
INSERT INTO `game_rewards` (`mission_id`, `phase_id`, `reward_type`, `reward_code`, `title`, `description`, `icon_key`, `status`)
SELECT
    @m_hardrock,
    NULL,
    'stamp',
    'STAMP-TFN-HARDROCK',
    'Sello del Resort · Hard Rock Adeje',
    'Superaste el torneo de pin-pon y la aventura de snorkel en el Hotel Hard Rock de Adeje.',
    'hotel',
    'active'
WHERE @m_hardrock IS NOT NULL
ON DUPLICATE KEY UPDATE
    `mission_id` = VALUES(`mission_id`),
    `phase_id` = NULL,
    `reward_type` = VALUES(`reward_type`),
    `title` = VALUES(`title`),
    `description` = VALUES(`description`),
    `icon_key` = VALUES(`icon_key`),
    `status` = VALUES(`status`);
