-- Super Marta World — Misión 3 jugable del Mundo 1 (Isla de Tenerife): Excursión en buggy por el Teide (TFN-08)
-- Script idempotente para importar en phpMyAdmin (MySQL 8 · InnoDB · utf8mb4_unicode_ci)
-- DESPUÉS de 004_phase3_worlds_missions_games.sql y 002_seed_world_tenerife.sql.
--
-- Comportamiento seguro de claves foráneas (comprobado en 004_phase3_worlds_missions_games.sql):
--   * user_phase_progress.phase_id -> mission_phases.id (ON DELETE CASCADE)
--   * game_sessions.phase_id       -> mission_phases.id (ON DELETE CASCADE)
--   * game_rewards.phase_id        -> mission_phases.id (ON DELETE CASCADE)
--     (STAMP-TFN-BUGGY tiene phase_id = NULL, por lo que permanece completamente intacto)
--   * mission_requirements         -> referencia a missions.id, no a mission_phases.id (intacto)
-- Las fases provisionales 'pista-volcanica' y 'rocas-volcan' nunca tuvieron módulo jugable,
-- por lo que su eliminación no afecta a ningún progreso válido de jugadores.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- 1. Localizar IDs necesarios
SET @m_hardrock := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-hard-rock-adeje' LIMIT 1);
SET @m_buggy    := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-buggy-teide' LIMIT 1);
SET @m_teide    := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-pico-teide' LIMIT 1);

-- 2. Actualizar metadatos y módulo jugable de la misión Excursión en buggy por el Teide (TFN-08)
UPDATE `missions`
SET
    `game_module` = 'tenerife-buggy-teide',
    `short_description` = 'Compite en un rally 3D estilo 16 bits por Las Cañadas del Teide contra máquinas piloto IA en buggies volcánicos.',
    `description` = '¡Arranca motores en Las Cañadas del Teide! Elige tu nivel de dificultad y tu buggy, compite contra máquinas piloto autónomas por pistas de tierra, barro, ceniza y asfalto, sigue las señales del copiloto y cruza los checkpoints hasta la meta para conseguir tu Sello Volcánico.',
    `is_repeatable` = 1,
    `reward_first_time_only` = 1,
    `status` = 'published',
    `updated_at` = UTC_TIMESTAMP()
WHERE `id` = @m_buggy;

-- 3. Eliminar las antiguas fases provisionales no jugables ('pista-volcanica' y 'rocas-volcan')
DELETE FROM `mission_phases`
WHERE `mission_id` = @m_buggy
  AND `phase_code` IN ('pista-volcanica', 'rocas-volcan');

-- 4. Insertar o actualizar la fase jugable única real ('rally-buggy-teide')
INSERT INTO `mission_phases` (
    `mission_id`, `phase_code`, `name`, `description`, `display_order`,
    `phase_type`, `validation_type`, `config_json`, `fragment_code`, `min_duration_seconds`, `status`
)
SELECT
    @m_buggy,
    'rally-buggy-teide',
    'Rally Volcánico en Buggy · Las Cañadas',
    'Elige tu nivel de dificultad y tu buggy, compite contra las máquinas piloto por las pistas del Teide, sigue las señales de curva y cruza los checkpoints hasta la meta.',
    1,
    'skill',
    'server_challenge',
    JSON_OBJECT(
        'difficulties', JSON_ARRAY('easy', 'normal', 'hard', 'arcade1993'),
        'buggies', JSON_ARRAY('merengue-gt', 'teide-4x4', 'lava-turbo', 'arena-drift'),
        'laps', 2,
        'checkpoint_count', 4,
        'rival_count', 3,
        'mineral_count', 10
    ),
    'BUG-8R3',
    20,
    'active'
WHERE @m_buggy IS NOT NULL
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

-- 5. Garantizar que los requisitos de desbloqueo (Hard Rock -> Buggy Teide -> Pico del Teide) siguen intactos
INSERT IGNORE INTO `mission_requirements` (`mission_id`, `requirement_type`, `required_mission_id`, `description`)
SELECT @m_buggy, 'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'
WHERE @m_buggy IS NOT NULL AND @m_hardrock IS NOT NULL
UNION ALL
SELECT @m_teide, 'mission_completed', @m_buggy, 'Completa la Excursión en buggy por el Teide.'
WHERE @m_teide IS NOT NULL AND @m_buggy IS NOT NULL;

-- 6. Mantener intacto y activo el sello de recompensa STAMP-TFN-BUGGY (phase_id = NULL)
INSERT INTO `game_rewards` (`mission_id`, `phase_id`, `reward_type`, `reward_code`, `title`, `description`, `icon_key`, `status`)
SELECT
    @m_buggy,
    NULL,
    'stamp',
    'STAMP-TFN-BUGGY',
    'Sello Volcánico · Ruta en Buggy',
    'Recorriste las pistas volcánicas alrededor del Teide compitiendo en buggy contra las máquinas piloto.',
    'buggy',
    'active'
WHERE @m_buggy IS NOT NULL
ON DUPLICATE KEY UPDATE
    `mission_id` = VALUES(`mission_id`),
    `phase_id` = NULL,
    `reward_type` = VALUES(`reward_type`),
    `title` = VALUES(`title`),
    `description` = VALUES(`description`),
    `icon_key` = VALUES(`icon_key`),
    `status` = VALUES(`status`);
