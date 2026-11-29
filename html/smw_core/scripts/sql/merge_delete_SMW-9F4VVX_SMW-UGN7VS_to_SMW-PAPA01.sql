-- ============================================================================
-- Super Marta World — Fusión de linaje y amistades + eliminación de cuentas
-- ============================================================================
-- Origen a eliminar : SMW-9F4VVX, SMW-UGN7VS
-- Destino receptor  : SMW-PAPA01
-- Compatibilidad    : MySQL 8 (InnoDB / utf8mb4_unicode_ci) y phpMyAdmin (Arsys)
--
-- QUÉ HACE ESTE SCRIPT (en una única transacción atómica):
--   1. Reasigna a SMW-PAPA01 el linaje de invitación (`users.invited_by_user_id`),
--      los códigos de invitación (`invitations.inviter_user_id`) y el registro
--      de usos (`invitation_uses.inviter_user_id`) de los usuarios supervivientes.
--      (Evita auto-referencias y respeta la FK ON DELETE RESTRICT de invitation_uses.)
--   2. Migra todas las amistades activas (`friendships`) de SMW-9F4VVX y SMW-UGN7VS
--      hacia SMW-PAPA01 preservando el orden canónico (`user_a_id < user_b_id`),
--      conservando la fecha más antigua (`MIN(created_at)`), deduplicando amistades
--      ya existentes y omitiendo bloqueos activos (`user_blocks`) o auto-amistades.
--   3. Migra solicitudes de amistad pendientes (`friendship_requests`) evitando
--      duplicados, conflictos con amistades ya activas o bloqueos, y cancela
--      solicitudes pendientes obsoletas si ya pasaron a ser amigos.
--   4. Registra el evento de auditoría en `audit_logs`.
--   5. Elimina las cuentas SMW-9F4VVX y SMW-UGN7VS de `users` (el resto de datos
--      propios —tokens, sesiones, progreso, notificaciones— se limpian por CASCADE).
--
-- SEGURIDAD:
--   - Haz siempre copia de seguridad (Exportar SQL en phpMyAdmin) antes de ejecutar.
--   - Si SMW-PAPA01 no existe en `users`, NO se modifica ni elimina ninguna fila.
--   - Es idempotente: si alguna o ambas cuentas origen ya fueron eliminadas,
--     no falla ni altera otros usuarios.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ----------------------------------------------------------------------------
-- VISTA PREVIA OPCIONAL (puedes ejecutar SOLO este bloque antes para revisar)
-- ----------------------------------------------------------------------------
-- SELECT id, player_id, nickname, email, account_status, invited_by_user_id
-- FROM users
-- WHERE player_id IN ('SMW-PAPA01', 'SMW-9F4VVX', 'SMW-UGN7VS');
--
-- SELECT u.id, u.player_id, u.nickname, inv.player_id AS invited_by_player_id
-- FROM users u
-- INNER JOIN users inv ON inv.id = u.invited_by_user_id
-- WHERE inv.player_id IN ('SMW-9F4VVX', 'SMW-UGN7VS');
--
-- SELECT f.id, ua.player_id AS user_a, ub.player_id AS user_b, f.created_at
-- FROM friendships f
-- INNER JOIN users ua ON ua.id = f.user_a_id
-- INNER JOIN users ub ON ub.id = f.user_b_id
-- WHERE ua.player_id IN ('SMW-9F4VVX', 'SMW-UGN7VS')
--    OR ub.player_id IN ('SMW-9F4VVX', 'SMW-UGN7VS');
-- ----------------------------------------------------------------------------

START TRANSACTION;

-- 0. Localizar IDs internos (se usa 0 en lugar de NULL para que NOT IN nunca devuelva UNKNOWN)
SET @target_id := (SELECT `id` FROM `users` WHERE `player_id` = 'SMW-PAPA01' LIMIT 1);
SET @src1_id   := COALESCE((SELECT `id` FROM `users` WHERE `player_id` = 'SMW-9F4VVX' LIMIT 1), 0);
SET @src2_id   := COALESCE((SELECT `id` FROM `users` WHERE `player_id` = 'SMW-UGN7VS' LIMIT 1), 0);

-- Capturar metadatos previos para auditoría antes de borrar las cuentas origen
SET @src1_nick := (SELECT `nickname` FROM `users` WHERE `id` = @src1_id LIMIT 1);
SET @src2_nick := (SELECT `nickname` FROM `users` WHERE `id` = @src2_id LIMIT 1);

-- 1. LINAJE: Reasignar `users.invited_by_user_id` de todos los invitados hacia SMW-PAPA01
UPDATE `users`
SET `invited_by_user_id` = @target_id,
    `updated_at` = UTC_TIMESTAMP()
WHERE @target_id IS NOT NULL
  AND @target_id > 0
  AND @target_id NOT IN (@src1_id, @src2_id)
  AND `invited_by_user_id` IN (@src1_id, @src2_id)
  AND `id` NOT IN (@src1_id, @src2_id, @target_id);

-- 1b. Guarda anti-bucle: si SMW-PAPA01 apuntase a alguna cuenta origen, dejarlo como cuenta raíz (NULL)
UPDATE `users`
SET `invited_by_user_id` = NULL,
    `updated_at` = UTC_TIMESTAMP()
WHERE @target_id IS NOT NULL
  AND @target_id > 0
  AND `id` = @target_id
  AND `invited_by_user_id` IN (@src1_id, @src2_id);

-- 2. INVITACIONES: Transferir titularidad de códigos a SMW-PAPA01 antes de borrar cuentas
--    (Obligatorio antes de DELETE FROM users por FK `fk_inv_uses_invitation` ON DELETE RESTRICT)
UPDATE `invitations`
SET `inviter_user_id` = @target_id
WHERE @target_id IS NOT NULL
  AND @target_id > 0
  AND @target_id NOT IN (@src1_id, @src2_id)
  AND `inviter_user_id` IN (@src1_id, @src2_id);

-- 2b. Reasignar el invitador en `invitation_uses` para todos los usuarios invitados supervivientes
UPDATE `invitation_uses`
SET `inviter_user_id` = @target_id
WHERE @target_id IS NOT NULL
  AND @target_id > 0
  AND @target_id NOT IN (@src1_id, @src2_id)
  AND `inviter_user_id` IN (@src1_id, @src2_id)
  AND `invited_user_id` NOT IN (@src1_id, @src2_id, @target_id);

-- 2c. Evitar auto-invitación si SMW-PAPA01 figurase como invitado por alguna de las cuentas origen
DELETE FROM `invitation_uses`
WHERE @target_id IS NOT NULL
  AND @target_id > 0
  AND `invited_user_id` = @target_id
  AND `inviter_user_id` IN (@src1_id, @src2_id);

-- 2d. Limpiar registros de uso donde el invitado es una de las cuentas que se van a eliminar
DELETE FROM `invitation_uses`
WHERE @target_id IS NOT NULL
  AND @target_id > 0
  AND @target_id NOT IN (@src1_id, @src2_id)
  AND `invited_user_id` IN (@src1_id, @src2_id);

-- 3. AMISTADES ACTIVAS: Migrar amistades a SMW-PAPA01 respetando orden canónico (user_a_id < user_b_id)
INSERT IGNORE INTO `friendships` (`user_a_id`, `user_b_id`, `created_at`)
SELECT
    LEAST(@target_id, `src_friends`.`other_id`) AS `user_a_id`,
    GREATEST(@target_id, `src_friends`.`other_id`) AS `user_b_id`,
    MIN(`src_friends`.`created_at`) AS `created_at`
FROM (
    SELECT
        CASE
            WHEN `user_a_id` IN (@src1_id, @src2_id) THEN `user_b_id`
            ELSE `user_a_id`
        END AS `other_id`,
        `created_at`
    FROM `friendships`
    WHERE `user_a_id` IN (@src1_id, @src2_id)
       OR `user_b_id` IN (@src1_id, @src2_id)
) AS `src_friends`
WHERE @target_id IS NOT NULL
  AND @target_id > 0
  AND @target_id NOT IN (@src1_id, @src2_id)
  AND `src_friends`.`other_id` NOT IN (@src1_id, @src2_id, @target_id)
  AND NOT EXISTS (
      SELECT 1
      FROM `user_blocks` ub
      WHERE (ub.`blocker_user_id` = @target_id AND ub.`blocked_user_id` = `src_friends`.`other_id`)
         OR (ub.`blocker_user_id` = `src_friends`.`other_id` AND ub.`blocked_user_id` = @target_id)
  )
GROUP BY `src_friends`.`other_id`;

-- 4. SOLICITUDES PENDIENTES: Migrar solicitudes salientes pendientes hacia SMW-PAPA01
INSERT INTO `friendship_requests` (`requester_user_id`, `recipient_user_id`, `status`, `created_at`, `updated_at`)
SELECT
    @target_id AS `requester_user_id`,
    `src_req`.`recipient_user_id`,
    'pending' AS `status`,
    MIN(`src_req`.`created_at`) AS `created_at`,
    UTC_TIMESTAMP() AS `updated_at`
FROM (
    SELECT `recipient_user_id`, `created_at`
    FROM `friendship_requests`
    WHERE `status` = 'pending'
      AND `requester_user_id` IN (@src1_id, @src2_id)
) AS `src_req`
WHERE @target_id IS NOT NULL
  AND @target_id > 0
  AND @target_id NOT IN (@src1_id, @src2_id)
  AND `src_req`.`recipient_user_id` NOT IN (@src1_id, @src2_id, @target_id)
  AND NOT EXISTS (
      SELECT 1
      FROM `friendships` f
      WHERE f.`user_a_id` = LEAST(@target_id, `src_req`.`recipient_user_id`)
        AND f.`user_b_id` = GREATEST(@target_id, `src_req`.`recipient_user_id`)
  )
  AND NOT EXISTS (
      SELECT 1
      FROM `user_blocks` ub
      WHERE (ub.`blocker_user_id` = @target_id AND ub.`blocked_user_id` = `src_req`.`recipient_user_id`)
         OR (ub.`blocker_user_id` = `src_req`.`recipient_user_id` AND ub.`blocked_user_id` = @target_id)
  )
  AND NOT EXISTS (
      SELECT 1
      FROM `friendship_requests` fr
      WHERE fr.`status` = 'pending'
        AND (
            (fr.`requester_user_id` = @target_id AND fr.`recipient_user_id` = `src_req`.`recipient_user_id`)
            OR (fr.`requester_user_id` = `src_req`.`recipient_user_id` AND fr.`recipient_user_id` = @target_id)
        )
  )
GROUP BY `src_req`.`recipient_user_id`;

-- 4b. Migrar solicitudes entrantes pendientes hacia SMW-PAPA01
INSERT INTO `friendship_requests` (`requester_user_id`, `recipient_user_id`, `status`, `created_at`, `updated_at`)
SELECT
    `src_req`.`requester_user_id`,
    @target_id AS `recipient_user_id`,
    'pending' AS `status`,
    MIN(`src_req`.`created_at`) AS `created_at`,
    UTC_TIMESTAMP() AS `updated_at`
FROM (
    SELECT `requester_user_id`, `created_at`
    FROM `friendship_requests`
    WHERE `status` = 'pending'
      AND `recipient_user_id` IN (@src1_id, @src2_id)
) AS `src_req`
WHERE @target_id IS NOT NULL
  AND @target_id > 0
  AND @target_id NOT IN (@src1_id, @src2_id)
  AND `src_req`.`requester_user_id` NOT IN (@src1_id, @src2_id, @target_id)
  AND NOT EXISTS (
      SELECT 1
      FROM `friendships` f
      WHERE f.`user_a_id` = LEAST(@target_id, `src_req`.`requester_user_id`)
        AND f.`user_b_id` = GREATEST(@target_id, `src_req`.`requester_user_id`)
  )
  AND NOT EXISTS (
      SELECT 1
      FROM `user_blocks` ub
      WHERE (ub.`blocker_user_id` = @target_id AND ub.`blocked_user_id` = `src_req`.`requester_user_id`)
         OR (ub.`blocker_user_id` = `src_req`.`requester_user_id` AND ub.`blocked_user_id` = @target_id)
  )
  AND NOT EXISTS (
      SELECT 1
      FROM `friendship_requests` fr
      WHERE fr.`status` = 'pending'
        AND (
            (fr.`requester_user_id` = @target_id AND fr.`recipient_user_id` = `src_req`.`requester_user_id`)
            OR (fr.`requester_user_id` = `src_req`.`requester_user_id` AND fr.`recipient_user_id` = @target_id)
        )
  )
GROUP BY `src_req`.`requester_user_id`;

-- 4c. Cancelar cualquier solicitud pendiente de SMW-PAPA01 con usuarios que ya son amigos tras el paso 3
UPDATE `friendship_requests` fr
INNER JOIN `friendships` f
  ON f.`user_a_id` = LEAST(fr.`requester_user_id`, fr.`recipient_user_id`)
 AND f.`user_b_id` = GREATEST(fr.`requester_user_id`, fr.`recipient_user_id`)
SET fr.`status` = 'cancelled',
    fr.`responded_at` = UTC_TIMESTAMP(),
    fr.`updated_at` = UTC_TIMESTAMP()
WHERE @target_id IS NOT NULL
  AND @target_id > 0
  AND fr.`status` = 'pending'
  AND (fr.`requester_user_id` = @target_id OR fr.`recipient_user_id` = @target_id);

-- 5. AUDITORÍA: Dejar constancia de la fusión y eliminación (solo si existía al menos una cuenta origen)
INSERT INTO `audit_logs` (`actor_user_id`, `action`, `target_type`, `target_id`, `metadata_json`, `ip_address`, `created_at`)
SELECT
    NULL,
    'accounts_merged_and_deleted',
    'user',
    CAST(@target_id AS CHAR),
    JSON_OBJECT(
        'target_player_id', 'SMW-PAPA01',
        'deleted_sources', JSON_ARRAY(
            JSON_OBJECT('player_id', 'SMW-9F4VVX', 'user_id', NULLIF(@src1_id, 0), 'nickname', @src1_nick),
            JSON_OBJECT('player_id', 'SMW-UGN7VS', 'user_id', NULLIF(@src2_id, 0), 'nickname', @src2_nick)
        ),
        'moved_scope', JSON_ARRAY('lineage', 'invitations', 'friendships', 'pending_friendship_requests'),
        'source_script', 'merge_delete_SMW-9F4VVX_SMW-UGN7VS_to_SMW-PAPA01.sql'
    ),
    'sql-script',
    UTC_TIMESTAMP()
WHERE @target_id IS NOT NULL
  AND @target_id > 0
  AND @target_id NOT IN (@src1_id, @src2_id)
  AND (@src1_id > 0 OR @src2_id > 0);

-- 6. ELIMINACIÓN DE LAS CUENTAS ORIGEN (cascada segura sobre tokens, sesiones, progreso y vínculos antiguos)
DELETE FROM `users`
WHERE @target_id IS NOT NULL
  AND @target_id > 0
  AND @target_id NOT IN (@src1_id, @src2_id)
  AND `id` IN (@src1_id, @src2_id)
  AND `id` <> @target_id;

COMMIT;

-- 7. RESUMEN DE VERIFICACIÓN POST-EJECUCIÓN
SELECT
    u.`id` AS `target_user_id`,
    u.`player_id` AS `target_player_id`,
    u.`nickname` AS `target_nickname`,
    (SELECT COUNT(*) FROM `users` c WHERE c.`invited_by_user_id` = u.`id`) AS `direct_invitees_count`,
    (SELECT COUNT(*) FROM `invitations` i WHERE i.`inviter_user_id` = u.`id`) AS `owned_invitations_count`,
    (SELECT COUNT(*) FROM `friendships` f WHERE f.`user_a_id` = u.`id` OR f.`user_b_id` = u.`id`) AS `active_friendships_count`,
    (SELECT COUNT(*) FROM `users` rem WHERE rem.`player_id` IN ('SMW-9F4VVX', 'SMW-UGN7VS')) AS `remaining_source_accounts`
FROM `users` u
WHERE u.`player_id` = 'SMW-PAPA01';
