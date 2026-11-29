-- Super Marta World — Misión 4 jugable del Mundo 1 (Isla de Tenerife): Kayak con delfines en Los Gigantes (TFN-05)
-- Script idempotente para importar en phpMyAdmin (MySQL 8 · InnoDB · utf8mb4_unicode_ci)
-- DESPUÉS de 004_phase3_worlds_missions_games.sql y 002_seed_world_tenerife.sql.
--
-- Comportamiento seguro de claves foráneas (comprobado en 004_phase3_worlds_missions_games.sql):
--   * user_phase_progress.phase_id -> mission_phases.id (ON DELETE CASCADE)
--   * game_sessions.phase_id       -> mission_phases.id (ON DELETE CASCADE)
--   * game_rewards.phase_id        -> mission_phases.id (ON DELETE CASCADE)
--     (STAMP-TFN-KAYAK tiene phase_id = NULL, por lo que permanece completamente intacto)
--   * mission_requirements         -> referencia a missions.id, no a mission_phases.id (intacto)
-- Las fases provisionales 'remada-acantilados' y 'avistamiento-delfines' nunca tuvieron módulo jugable,
-- por lo que su eliminación no afecta a ningún progreso válido de jugadores.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- 1. Localizar IDs necesarios
SET @m_hardrock := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-hard-rock-adeje' LIMIT 1);
SET @m_kayak    := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-kayak-los-gigantes' LIMIT 1);
SET @m_teide    := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-pico-teide' LIMIT 1);

-- 2. Actualizar metadatos y módulo jugable de la misión Kayak con delfines en Los Gigantes (TFN-05)
UPDATE `missions`
SET
    `game_module` = 'tenerife-kayak-los-gigantes',
    `short_description` = 'Sube al kayak en 3D en primera persona frente a Los Gigantes, sigue la ruta luminosa sobre el agua, entra y sal de las 4 cuevas marinas y avista delfines en libertad.',
    `description` = '¡Zarpa desde la caleta de Los Gigantes! Sube a tu kayak en primera persona, sigue el trazado luminoso sobre el Atlántico y el minimapa para entrar y salir de las 4 cuevas marinas volcánicas, acompaña a los delfines en libertad y cruza la boya final para conseguir tu Sello Marino.',
    `is_repeatable` = 1,
    `reward_first_time_only` = 1,
    `status` = 'published',
    `updated_at` = UTC_TIMESTAMP()
WHERE `id` = @m_kayak;

-- 3. Eliminar las antiguas fases provisionales no jugables ('remada-acantilados' y 'avistamiento-delfines')
DELETE FROM `mission_phases`
WHERE `mission_id` = @m_kayak
  AND `phase_code` IN ('remada-acantilados', 'avistamiento-delfines');

-- 4. Insertar o actualizar la fase jugable única real ('kayak-cuevas-delfines')
INSERT INTO `mission_phases` (
    `mission_id`, `phase_code`, `name`, `description`, `display_order`,
    `phase_type`, `validation_type`, `config_json`, `fragment_code`, `min_duration_seconds`, `status`
)
SELECT
    @m_kayak,
    'kayak-cuevas-delfines',
    'Travesía 3D en Kayak · 4 Cuevas y Delfines',
    'Sube al kayak en Los Gigantes, sigue el trazado luminoso sobre el agua y el minimapa, entra y sal de las 4 cuevas marinas y avista a los delfines en libertad.',
    1,
    'exploration',
    'server_challenge',
    JSON_OBJECT(
        'modes', JSON_ARRAY('calm', 'explorer'),
        'kayaks', JSON_ARRAY('merengue-coral', 'atlantico-azul', 'sol-canario', 'turquesa-wave'),
        'cave_count', 4,
        'dolphin_pod_count', 4,
        'shell_count', 8
    ),
    'KAY-8R4',
    25,
    'active'
WHERE @m_kayak IS NOT NULL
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

-- 5. Garantizar que los requisitos de desbloqueo (Hard Rock -> Kayak Los Gigantes -> Pico del Teide) siguen intactos
INSERT IGNORE INTO `mission_requirements` (`mission_id`, `requirement_type`, `required_mission_id`, `description`)
SELECT @m_kayak, 'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'
WHERE @m_kayak IS NOT NULL AND @m_hardrock IS NOT NULL
UNION ALL
SELECT @m_teide, 'mission_completed', @m_kayak, 'Completa Kayak con delfines en Los Gigantes.'
WHERE @m_teide IS NOT NULL AND @m_kayak IS NOT NULL;

-- 6. Mantener intacto y activo el sello de recompensa STAMP-TFN-KAYAK (phase_id = NULL)
INSERT INTO `game_rewards` (`mission_id`, `phase_id`, `reward_type`, `reward_code`, `title`, `description`, `icon_key`, `status`)
SELECT
    @m_kayak,
    NULL,
    'stamp',
    'STAMP-TFN-KAYAK',
    'Sello Marino · Los Gigantes',
    'Remaste en kayak por los acantilados de Los Gigantes, exploraste sus 4 cuevas marinas y avistaste delfines en libertad.',
    'dolphin',
    'active'
WHERE @m_kayak IS NOT NULL
ON DUPLICATE KEY UPDATE
    `mission_id` = VALUES(`mission_id`),
    `phase_id` = NULL,
    `reward_type` = VALUES(`reward_type`),
    `title` = VALUES(`title`),
    `description` = VALUES(`description`),
    `icon_key` = VALUES(`icon_key`),
    `status` = VALUES(`status`);
