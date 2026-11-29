-- Super Marta World — Semilla idempotente del Mundo 1: Isla de Tenerife
-- Ejecutar en phpMyAdmin DESPUÉS de 004_phase3_worlds_missions_games.sql.
-- Se puede re-importar sin duplicar registros ni borrar progreso existente.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- 1. Mundo: Isla de Tenerife
INSERT INTO `worlds` (`slug`, `name`, `subtitle`, `description`, `map_theme`, `display_order`, `status`, `created_at`, `updated_at`)
VALUES (
    'tenerife',
    'Isla de Tenerife',
    'La Isla del Volcán y el Océano',
    'Recorre Tenerife de sur a norte: aterriza en el aeropuerto, instala tu campamento base en el Hotel Hard Rock de Adeje, explora playas, acantilados, bosques y piscinas naturales, y asciende finalmente hasta el Pico del Teide.',
    'tenerife_island',
    1,
    'active',
    UTC_TIMESTAMP(),
    UTC_TIMESTAMP()
)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `subtitle` = VALUES(`subtitle`),
    `description` = VALUES(`description`),
    `map_theme` = VALUES(`map_theme`),
    `status` = VALUES(`status`),
    `updated_at` = UTC_TIMESTAMP();

SET @world_tenerife_id := (SELECT `id` FROM `worlds` WHERE `slug` = 'tenerife' LIMIT 1);

-- 2. Las 9 misiones del mapa de Tenerife
INSERT INTO `missions` (
    `world_id`, `slug`, `code`, `name`, `zone_label`, `short_description`, `description`,
    `icon_key`, `game_module`, `map_x`, `map_y`, `is_final_stage`, `is_repeatable`,
    `reward_first_time_only`, `display_order`, `status`, `published_at`, `created_at`, `updated_at`
) VALUES
(
    @world_tenerife_id, 'tenerife-aeropuerto', 'TFN-01',
    'Aeropuerto de Tenerife', 'Sur · Llegada',
    'Pilota tu avioneta estilo Pilotwings sobre Tenerife y salta en paracaídas hacia la diana.',
    '¡Bienvenida a Tenerife! Primero despega y pilota tu avioneta entre aros dorados, nubes y merengues hasta alcanzar la zona de salto; después lánzate en paracaídas sobre la costa sur y aterriza en la diana para conseguir tu primer sello y abrir el camino hacia el Hotel Hard Rock de Adeje.',
    'plane', 'tenerife-airport', 59.50, 81.50, 0, 1, 1, 1, 'published', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
),
(
    @world_tenerife_id, 'tenerife-hard-rock-adeje', 'TFN-02',
    'Hotel Hard Rock (Adeje)', 'Costa Adeje · Base',
    'Explora el plano del Hotel Hard Rock, vence en el torneo de pin-pon y sumérgete en una aventura de snorkel.',
    '¡Bienvenida al Hotel Hard Rock de Adeje! Recorre el plano interactivo del resort para elegir tus retos: demuestra tu habilidad en el torneo de pin-pon de la terraza y bucea en el arcade submarino de snorkel para conseguir tu sello y abrir todas las excursiones de Tenerife.',
    'hotel', 'tenerife-hard-rock', 27.50, 73.50, 0, 1, 1, 2, 'published', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
),
(
    @world_tenerife_id, 'tenerife-siam-park', 'TFN-03',
    'Siam Park', 'Costa Adeje · Parque Acuático',
    'Atrévete con los toboganes gigantes, el río lento y las olas del reino tailandés del agua.',
    'Sumérgete en el parque acuático más espectacular de la isla. Esquiva olas, elige la mejor ruta por los toboganes y consigue el sello acuático de Siam Park.',
    'wave', NULL, 36.00, 80.50, 0, 1, 1, 3, 'published', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
),
(
    @world_tenerife_id, 'tenerife-parasailing-playa', 'TFN-04',
    'Parasailing en la playa', 'Costa Sur · Cielo y Mar',
    'Elévate sobre la bahía en paracaídas impulsado por lancha y descubre la costa desde las nubes.',
    'Siente la brisa atlántica desde el cielo. Aprovecha las corrientes de aire sobre la playa, recoge estrellas doradas en el vuelo y aterriza con precisión.',
    'parasail', NULL, 45.50, 85.50, 0, 1, 1, 4, 'published', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
),
(
    @world_tenerife_id, 'tenerife-kayak-los-gigantes', 'TFN-05',
    'Kayak con delfines en Los Gigantes', 'Costa Oeste · Acantilados',
    'Sube al kayak en 3D en primera persona frente a Los Gigantes, sigue la ruta luminosa sobre el agua, entra y sal de las 4 cuevas marinas y avista delfines en libertad.',
    '¡Zarpa desde la caleta de Los Gigantes! Sube a tu kayak en primera persona, sigue el trazado luminoso sobre el Atlántico y el minimapa para entrar y salir de las 4 cuevas marinas volcánicas, acompaña a los delfines en libertad y cruza la boya final para conseguir tu Sello Marino.',
    'dolphin', 'tenerife-kayak-los-gigantes', 21.50, 56.50, 0, 1, 1, 5, 'published', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
),
(
    @world_tenerife_id, 'tenerife-norte-isla', 'TFN-06',
    'El Norte de la isla', 'Norte · Bosques y Tradición',
    'Explora los senderos verdes de laurisilva, miradores entre nubes y pueblos con encanto del norte.',
    'El norte de Tenerife es un paisaje mágico de bosques milenarios, plataneras y niebla encantada. Descubre sus tesoros naturales y resuelve sus acertijos.',
    'forest', NULL, 54.00, 38.00, 0, 1, 1, 6, 'published', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
),
(
    @world_tenerife_id, 'tenerife-piscinas-bajamar', 'TFN-07',
    'Piscinas naturales de Bajamar', 'Noreste · Costa Volcánica',
    'Salta entre charcos volcánicos de agua cristalina observando las mareas y estrellas de mar.',
    'En Bajamar el océano rellena piscinas de piedra volcánica junto al faro. Calcula el ritmo de las olas, encuentra caracolas brillantes y supera los retos costeros.',
    'pool', NULL, 74.00, 25.00, 0, 1, 1, 7, 'published', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
),
(
    @world_tenerife_id, 'tenerife-buggy-teide', 'TFN-08',
    'Excursión en buggy por el Teide', 'Las Cañadas · Pistas Volcánicas',
    'Compite en un rally 3D estilo 16 bits por Las Cañadas del Teide contra máquinas piloto IA en buggies volcánicos.',
    '¡Arranca motores en Las Cañadas del Teide! Elige tu nivel de dificultad y tu buggy, compite contra máquinas piloto autónomas por pistas de tierra, barro, ceniza y asfalto, sigue las señales del copiloto y cruza los checkpoints hasta la meta para conseguir tu Sello Volcánico.',
    'buggy', 'tenerife-buggy-teide', 56.50, 63.50, 0, 1, 1, 8, 'published', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
),
(
    @world_tenerife_id, 'tenerife-pico-teide', 'TFN-09',
    'Pico del Teide', 'Cumbre · 3.715 m (Etapa Final)',
    'La gran etapa final: asciende sobre el mar de nubes hasta el techo de Tenerife.',
    'Has recorrido toda la isla y reunido los sellos de cada aventura. Ahora te espera la cumbre del Teide, a 3.715 metros sobre el Atlántico, para completar el gran desafío final de Tenerife.',
    'volcano', NULL, 46.50, 56.50, 1, 1, 1, 9, 'published', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `zone_label` = VALUES(`zone_label`),
    `short_description` = VALUES(`short_description`),
    `description` = VALUES(`description`),
    `icon_key` = VALUES(`icon_key`),
    `game_module` = COALESCE(`missions`.`game_module`, VALUES(`game_module`)),
    `map_x` = VALUES(`map_x`),
    `map_y` = VALUES(`map_y`),
    `is_final_stage` = VALUES(`is_final_stage`),
    `display_order` = VALUES(`display_order`),
    `updated_at` = UTC_TIMESTAMP();

-- IDs de las 9 misiones
SET @m_airport   := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-aeropuerto' LIMIT 1);
SET @m_hardrock  := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-hard-rock-adeje' LIMIT 1);
SET @m_siam      := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-siam-park' LIMIT 1);
SET @m_parasail  := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-parasailing-playa' LIMIT 1);
SET @m_kayak     := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-kayak-los-gigantes' LIMIT 1);
SET @m_norte     := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-norte-isla' LIMIT 1);
SET @m_bajamar   := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-piscinas-bajamar' LIMIT 1);
SET @m_buggy     := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-buggy-teide' LIMIT 1);
SET @m_teide     := (SELECT `id` FROM `missions` WHERE `slug` = 'tenerife-pico-teide' LIMIT 1);

-- Eliminar las antiguas fases descartadas del Aeropuerto para dejar únicamente las 2 fases Pilotwings (Avioneta + Paracaídas)
DELETE FROM `mission_phases`
WHERE `mission_id` = @m_airport
  AND `phase_code` IN ('checkin-maleta', 'puerta-embarque', 'pista-aterrizaje');

-- Eliminar las antiguas fases provisionales del Hotel Hard Rock para dejar las 2 fases reales (Pin-Pon + Snorkel)
DELETE FROM `mission_phases`
WHERE `mission_id` = @m_hardrock
  AND `phase_code` IN ('check-in-ritmo', 'llave-suite');

-- Eliminar las antiguas fases provisionales de Kayak con delfines en Los Gigantes para dejar la fase jugable real
DELETE FROM `mission_phases`
WHERE `mission_id` = @m_kayak
  AND `phase_code` IN ('remada-acantilados', 'avistamiento-delfines');

-- Eliminar las antiguas fases provisionales de Excursión en buggy por el Teide para dejar la fase jugable real
DELETE FROM `mission_phases`
WHERE `mission_id` = @m_buggy
  AND `phase_code` IN ('pista-volcanica', 'rocas-volcan');

-- 3. Fases de cada misión (Misión 1: Pilotwings SNES Mode 7 · Misión 2: Hotel Hard Rock Adeje)
INSERT INTO `mission_phases` (
    `mission_id`, `phase_code`, `name`, `description`, `display_order`,
    `phase_type`, `validation_type`, `config_json`, `fragment_code`, `min_duration_seconds`, `status`
) VALUES
-- Misión 1: Aeropuerto de Tenerife (Fase 1: Avioneta · Fase 2: Paracaídas)
(@m_airport, 'vuelo-avioneta', 'Pilotwings · Vuelo en avioneta sobre Tenerife', 'Despega desde la pista de Tenerife Sur, atraviesa al menos 4 aros dorados entre nubes, recoge insignias de merengue y alcanza la Zona de Salto a 800 m.', 1, 'skill', 'server_challenge', JSON_OBJECT('ring_count', 6, 'min_rings', 4, 'collectible_count', 5, 'time_limit_sec', 65), 'AER-1V4', 8, 'active'),
(@m_airport, 'salto-paracaidas', 'Pilotwings · Salto en paracaídas hacia la diana', 'Salta desde los 800 m sobre la bahía de Tenerife, atraviesa al menos 2 aros en caída libre, abre el paracaídas a tiempo y aterriza sobre la diana.', 2, 'skill', 'server_challenge', JSON_OBJECT('ring_count', 4, 'min_rings', 2), 'AER-6P9', 6, 'active'),

-- Misión 2: Hotel Hard Rock (Adeje) (Fase 1: Pin-Pon · Fase 2: Snorkel)
(@m_hardrock, 'ping-pong', 'Pin-Pon en la Terraza', 'Elige el nivel de tu contrincante y la duración del partido (5, 7 u 11 puntos) y gana el torneo de pin-pon del hotel.', 1, 'skill', 'server_challenge', JSON_OBJECT('difficulties', JSON_ARRAY('easy', 'normal', 'pro'), 'target_scores', JSON_ARRAY(5, 7, 11), 'deuce_max_extra', 3), 'HRK-3P1', 10, 'active'),
(@m_hardrock, 'snorkel', 'Snorkel en la Laguna Atlántica', 'Bucea al estilo arcade clásico desde la playa del hotel, esquiva la fauna marina, recoge tesoros y alcanza la boya final.', 2, 'skill', 'server_challenge', JSON_OBJECT('course_length', 3600, 'collectible_count', 12, 'min_collectibles', 6, 'checkpoint_count', 3, 'time_limit_sec', 95, 'max_hearts', 3), 'HRK-8S5', 12, 'active'),

-- Misiones 3 a 9: Fases planificadas (minijuegos en preparación)

(@m_siam, 'rio-lento', 'Travesía por el Mai Thai River', 'Elige la corriente adecuada y recoge flotadores dorados.', 1, 'exploration', 'server_challenge', NULL, 'SIA-4F2', 3, 'active'),
(@m_siam, 'palacio-olas', 'El Palacio de las Olas', 'Calcula el impulso perfecto para surfear la gran ola.', 2, 'skill', 'server_challenge', NULL, 'SIA-9H7', 3, 'active'),

(@m_parasail, 'despegue-lancha', 'Preparar el paracaídas', 'Comprueba el viento y engancha el arnés con seguridad.', 1, 'quiz', 'server_challenge', NULL, 'PAR-2N6', 3, 'active'),
(@m_parasail, 'vuelo-bahia', 'Vuelo sobre la costa sur', 'Planea entre las corrientes cálidas recogiendo estrellas del cielo.', 2, 'skill', 'server_challenge', NULL, 'PAR-6V9', 3, 'active'),

-- Misión 4 jugable: Kayak con delfines en Los Gigantes (TFN-05 · Fase única: Travesía 3D en Kayak)
(@m_kayak, 'kayak-cuevas-delfines', 'Travesía 3D en Kayak · 4 Cuevas y Delfines', 'Sube al kayak en Los Gigantes, sigue el trazado luminoso sobre el agua y el minimapa, entra y sal de las 4 cuevas marinas y avista a los delfines en libertad.', 1, 'exploration', 'server_challenge', JSON_OBJECT('modes', JSON_ARRAY('calm', 'explorer'), 'kayaks', JSON_ARRAY('merengue-coral', 'atlantico-azul', 'sol-canario', 'turquesa-wave'), 'cave_count', 4, 'dolphin_pod_count', 4, 'shell_count', 8), 'KAY-8R4', 25, 'active'),

(@m_norte, 'sendero-laurisilva', 'El bosque de laurisilva', 'Encuentra las pistas ocultas entre helechos y niebla mágica.', 1, 'exploration', 'server_challenge', NULL, 'NOR-3T7', 3, 'active'),
(@m_norte, 'mirador-nubes', 'Acertijo del mirador del norte', 'Resuelve los enigmas botánicos y geográficos del valle.', 2, 'quiz', 'server_challenge', NULL, 'NOR-7W2', 3, 'active'),

(@m_bajamar, 'ritmo-mareas', 'El ritmo de las mareas', 'Observa cuándo calma el oleaje para cruzar entre charcos volcánicos.', 1, 'sequence', 'server_challenge', NULL, 'BAJ-4C8', 3, 'active'),
(@m_bajamar, 'tesoro-charcos', 'Colección de caracolas', 'Encuentra las parejas de tesoros marinos en las piscinas naturales.', 2, 'memory', 'server_challenge', NULL, 'BAJ-9L1', 3, 'active'),

-- Misión 3 jugable: Excursión en buggy por el Teide (TFN-08 · Fase única: Rally Volcánico en Buggy)
(@m_buggy, 'rally-buggy-teide', 'Rally Volcánico en Buggy · Las Cañadas', 'Elige tu nivel de dificultad y tu buggy, compite contra las máquinas piloto por las pistas del Teide, sigue las señales de curva y cruza los checkpoints hasta la meta.', 1, 'skill', 'server_challenge', JSON_OBJECT('difficulties', JSON_ARRAY('easy', 'normal', 'hard', 'arcade1993'), 'buggies', JSON_ARRAY('merengue-gt', 'teide-4x4', 'lava-turbo', 'arena-drift'), 'laps', 2, 'checkpoint_count', 4, 'rival_count', 3, 'mineral_count', 10), 'BUG-8R3', 20, 'active'),

(@m_teide, 'teleferico-nubes', 'Ascenso sobre el mar de nubes', 'Supera las pruebas de altitud y orientación hacia La Rambleta.', 1, 'quiz', 'server_challenge', NULL, 'TEI-1S4', 3, 'active'),
(@m_teide, 'sendero-cumbre', 'Sendero Telesforo Bravo', 'Combina las pistas aprendidas en tu viaje por Tenerife.', 2, 'puzzle', 'server_challenge', NULL, 'TEI-5Z8', 3, 'active'),
(@m_teide, 'cumbre-estelar', 'La Cumbre del Teide (3.715 m)', 'Enciende el faro estelar en lo más alto de la isla.', 3, 'sequence', 'server_challenge', NULL, 'TEI-9X0', 3, 'active')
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

-- 4. Requisitos de desbloqueo (Progresión semi-abierta)
-- Aeropuerto -> Hotel Hard Rock -> 6 excursiones abiertas -> Pico del Teide (requiere las 6 excursiones)
INSERT IGNORE INTO `mission_requirements` (`mission_id`, `requirement_type`, `required_mission_id`, `description`) VALUES
(@m_hardrock, 'mission_completed', @m_airport,  'Completa el Aeropuerto de Tenerife para llegar al hotel.'),
(@m_siam,     'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'),
(@m_parasail, 'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'),
(@m_kayak,    'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'),
(@m_norte,    'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'),
(@m_bajamar,  'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'),
(@m_buggy,    'mission_completed', @m_hardrock, 'Completa el Hotel Hard Rock (Adeje) para abrir las excursiones.'),
(@m_teide,    'mission_completed', @m_siam,     'Completa Siam Park.'),
(@m_teide,    'mission_completed', @m_parasail, 'Completa Parasailing en la playa.'),
(@m_teide,    'mission_completed', @m_kayak,    'Completa Kayak con delfines en Los Gigantes.'),
(@m_teide,    'mission_completed', @m_norte,    'Completa El Norte de la isla.'),
(@m_teide,    'mission_completed', @m_bajamar,  'Completa las Piscinas naturales de Bajamar.'),
(@m_teide,    'mission_completed', @m_buggy,    'Completa la Excursión en buggy por el Teide.');

-- 5. Recompensas (Sellos del Cuaderno de Viaje de Tenerife y Trofeo Final)
INSERT INTO `game_rewards` (`mission_id`, `phase_id`, `reward_type`, `reward_code`, `title`, `description`, `icon_key`, `status`) VALUES
(@m_airport,  NULL, 'stamp',  'STAMP-TFN-AIRPORT',  'Sello de Llegada · Tenerife Sur',     'Aterrizaste con éxito en la isla de Tenerife.',                         'plane',   'active'),
(@m_hardrock, NULL, 'stamp',  'STAMP-TFN-HARDROCK', 'Sello del Resort · Hard Rock Adeje',  'Superaste el torneo de pin-pon y la aventura de snorkel en el Hotel Hard Rock de Adeje.', 'hotel',   'active'),
(@m_siam,     NULL, 'stamp',  'STAMP-TFN-SIAM',     'Sello Acuático · Siam Park',          'Superaste las olas y toboganes de Siam Park.',                          'wave',    'active'),
(@m_parasail, NULL, 'stamp',  'STAMP-TFN-PARASAIL', 'Sello Celeste · Parasailing',         'Volaste sobre la costa sur de Tenerife.',                               'parasail','active'),
(@m_kayak,    NULL, 'stamp',  'STAMP-TFN-KAYAK',    'Sello Marino · Los Gigantes',         'Remaste junto a los delfines y los acantilados de Los Gigantes.',       'dolphin', 'active'),
(@m_norte,    NULL, 'stamp',  'STAMP-TFN-NORTE',    'Sello Verde · Norte de Tenerife',     'Exploraste los bosques y miradores del norte de la isla.',              'forest',  'active'),
(@m_bajamar,  NULL, 'stamp',  'STAMP-TFN-BAJAMAR',  'Sello Atlántico · Bajamar',           'Conquistaste las piscinas naturales de piedra volcánica de Bajamar.',   'pool',    'active'),
(@m_buggy,    NULL, 'stamp',  'STAMP-TFN-BUGGY',    'Sello Volcánico · Ruta en Buggy',     'Recorriste las pistas volcánicas alrededor del Teide.',                 'buggy',   'active'),
(@m_teide,    NULL, 'trophy', 'TROPHY-TFN-TEIDE',   'Gran Trofeo · Cumbre del Teide',      'Completaste todas las misiones y coronaste el Pico del Teide (3.715m).','volcano', 'active')
ON DUPLICATE KEY UPDATE
    `title` = VALUES(`title`),
    `description` = VALUES(`description`),
    `icon_key` = VALUES(`icon_key`),
    `status` = VALUES(`status`);
