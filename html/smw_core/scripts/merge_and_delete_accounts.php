<?php
declare(strict_types=1);

/**
 * Super Marta World — Script CLI para fusionar linaje y amistades y eliminar cuentas origen.
 *
 * Por defecto está configurado para mover el linaje de invitaciones y amistades desde:
 *   SMW-9F4VVX, SMW-UGN7VS  --->  SMW-PAPA01
 * y eliminar las cuentas origen dentro de una única transacción atómica.
 *
 * Uso (siempre ejecuta primero en modo simulación):
 *   php html/smw_core/scripts/merge_and_delete_accounts.php --dry-run
 *   php html/smw_core/scripts/merge_and_delete_accounts.php --execute
 *
 * También reutilizable para cualquier otra combinación de cuentas:
 *   php html/smw_core/scripts/merge_and_delete_accounts.php --from=SMW-AAA111,SMW-BBB222 --to=SMW-PAPA01 --dry-run
 *   php html/smw_core/scripts/merge_and_delete_accounts.php --from=SMW-AAA111,SMW-BBB222 --to=SMW-PAPA01 --execute
 *
 * Seguridad: solo ejecutable por CLI (protegido por .htaccess + guarda PHP_SAPI).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

$coreRoot = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($coreRoot): void {
    $prefix = 'SMW\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relativeClass = substr($class, strlen($prefix));
    $file = $coreRoot . '/app/' . str_replace('\\', '/', $relativeClass) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Core\Logger;
use SMW\Services\AuditLogger;

$defaultFrom = ['SMW-9F4VVX', 'SMW-UGN7VS'];
$defaultTo = 'SMW-PAPA01';

$options = getopt('', ['from::', 'to::', 'dry-run', 'execute', 'help']);
if (isset($options['help'])) {
    echo "Uso:\n";
    echo "  php html/smw_core/scripts/merge_and_delete_accounts.php [--from=SMW-9F4VVX,SMW-UGN7VS] [--to=SMW-PAPA01] [--dry-run|--execute]\n\n";
    echo "Opciones:\n";
    echo "  --from     Lista de player_id a eliminar separados por coma (defecto: SMW-9F4VVX,SMW-UGN7VS)\n";
    echo "  --to       player_id receptor del linaje y amistades (defecto: SMW-PAPA01)\n";
    echo "  --dry-run  Simulación sin confirmar cambios en BD (comportamiento por defecto)\n";
    echo "  --execute  Aplica los cambios y elimina las cuentas origen en una transacción atómica\n";
    exit(0);
}

$execute = isset($options['execute']) && !isset($options['dry-run']);

$rawFrom = isset($options['from']) && is_string($options['from']) && trim($options['from']) !== ''
    ? explode(',', $options['from'])
    : $defaultFrom;
$sourcePlayerIds = [];
foreach ($rawFrom as $pid) {
    $clean = strtoupper(trim($pid));
    if ($clean !== '') {
        $sourcePlayerIds[] = $clean;
    }
}
$sourcePlayerIds = array_values(array_unique($sourcePlayerIds));

$targetPlayerId = isset($options['to']) && is_string($options['to']) && trim($options['to']) !== ''
    ? strtoupper(trim($options['to']))
    : $defaultTo;

$validatePlayerId = static fn (string $pid): bool => preg_match('/^SMW-[A-Z0-9]{6}$/', $pid) === 1;

if (!$validatePlayerId($targetPlayerId)) {
    fwrite(STDERR, "[ERROR] El player_id destino '{$targetPlayerId}' no tiene formato válido SMW-XXXXXX.\n");
    exit(1);
}

if ($sourcePlayerIds === []) {
    fwrite(STDERR, "[ERROR] Debes indicar al menos un player_id origen en --from.\n");
    exit(1);
}

foreach ($sourcePlayerIds as $pid) {
    if (!$validatePlayerId($pid)) {
        fwrite(STDERR, "[ERROR] El player_id origen '{$pid}' no tiene formato válido SMW-XXXXXX.\n");
        exit(1);
    }
    if ($pid === $targetPlayerId) {
        fwrite(STDERR, "[ERROR] La cuenta destino '{$targetPlayerId}' no puede estar en la lista --from.\n");
        exit(1);
    }
}

$config = Config::load($coreRoot . '/config');
$logger = new Logger($config);
$database = new Database($config, $logger);
$audit = new AuditLogger($database, $logger);

if (!$database->ping()) {
    fwrite(STDERR, "[ERROR] No se pudo conectar con MySQL. Revisa html/smw_core/config/config.local.php.\n");
    exit(1);
}

$pdo = $database->getConnection();

echo "========================================================================\n";
echo "Super Marta World — Fusión de linaje y amistades + eliminación de cuentas\n";
echo "========================================================================\n";
echo 'Modo    : ' . ($execute ? 'EJECUCIÓN REAL (--execute)' : 'SIMULACIÓN (--dry-run, sin cambios)') . "\n";
echo 'Origen  : ' . implode(', ', $sourcePlayerIds) . "\n";
echo 'Destino : ' . $targetPlayerId . "\n\n";

$makePlaceholders = static fn (int $count): string => implode(',', array_fill(0, $count, '?'));

// 1. Localizar cuenta destino
$targetStmt = $pdo->prepare(
    'SELECT id, player_id, nickname, email, account_status, invited_by_user_id
     FROM users
     WHERE player_id = ?
     LIMIT 1'
);
$targetStmt->execute([$targetPlayerId]);
$targetUser = $targetStmt->fetch(PDO::FETCH_ASSOC);

if (!is_array($targetUser)) {
    fwrite(STDERR, "[ERROR] No se encontró la cuenta destino {$targetPlayerId} en la tabla `users`.\n");
    exit(1);
}

$targetId = (int) $targetUser['id'];
echo "[DESTINO] #{$targetId} {$targetUser['player_id']} · {$targetUser['nickname']} ({$targetUser['email']}) · estado={$targetUser['account_status']}\n";

// 2. Localizar cuentas origen
$srcPlaceholders = $makePlaceholders(count($sourcePlayerIds));
$srcStmt = $pdo->prepare(
    "SELECT id, player_id, nickname, email, account_status, invited_by_user_id
     FROM users
     WHERE player_id IN ({$srcPlaceholders})
     ORDER BY id ASC"
);
$srcStmt->execute($sourcePlayerIds);
$sourceUsers = $srcStmt->fetchAll(PDO::FETCH_ASSOC);

$foundPlayerIds = array_map(static fn (array $r): string => (string) $r['player_id'], $sourceUsers);
$missingPlayerIds = array_values(array_diff($sourcePlayerIds, $foundPlayerIds));

foreach ($sourceUsers as $su) {
    echo "[ORIGEN ] #{$su['id']} {$su['player_id']} · {$su['nickname']} ({$su['email']}) · estado={$su['account_status']}\n";
}
foreach ($missingPlayerIds as $missing) {
    echo "[AVISO  ] {$missing} no existe en `users` (posiblemente ya eliminada).\n";
}

if ($sourceUsers === []) {
    echo "\nNo queda ninguna cuenta origen pendiente de fusionar o eliminar. Nada que hacer.\n";
    exit(0);
}

$sourceIds = array_map(static fn (array $r): int => (int) $r['id'], $sourceUsers);
if (in_array($targetId, $sourceIds, true)) {
    fwrite(STDERR, "[ERROR] Guarda de seguridad activada: el ID destino coincide con un ID origen.\n");
    exit(1);
}

$excludedIds = array_values(array_unique(array_merge($sourceIds, [$targetId])));
$srcIdPh = $makePlaceholders(count($sourceIds));
$exclIdPh = $makePlaceholders(count($excludedIds));

// 3. Inspección previa detallada (lectura antes de transacción)
$inviteesStmt = $pdo->prepare(
    "SELECT id, player_id, nickname, invited_by_user_id
     FROM users
     WHERE invited_by_user_id IN ({$srcIdPh})
       AND id NOT IN ({$exclIdPh})
     ORDER BY id ASC"
);
$inviteesStmt->execute(array_merge($sourceIds, $excludedIds));
$inviteesToMove = $inviteesStmt->fetchAll(PDO::FETCH_ASSOC);

$invCodesStmt = $pdo->prepare(
    "SELECT id, code_display, inviter_user_id, usage_count, max_uses, status
     FROM invitations
     WHERE inviter_user_id IN ({$srcIdPh})
     ORDER BY id ASC"
);
$invCodesStmt->execute($sourceIds);
$invitationsToMove = $invCodesStmt->fetchAll(PDO::FETCH_ASSOC);

$friendsStmt = $pdo->prepare(
    "SELECT
        src_friends.other_id,
        u.player_id,
        u.nickname,
        src_friends.earliest_created_at,
        EXISTS (
            SELECT 1 FROM friendships ef
            WHERE ef.user_a_id = LEAST(?, src_friends.other_id)
              AND ef.user_b_id = GREATEST(?, src_friends.other_id)
        ) AS already_friends,
        EXISTS (
            SELECT 1 FROM user_blocks ub
            WHERE (ub.blocker_user_id = ? AND ub.blocked_user_id = src_friends.other_id)
               OR (ub.blocker_user_id = src_friends.other_id AND ub.blocked_user_id = ?)
        ) AS has_block
     FROM (
         SELECT
             CASE WHEN f.user_a_id IN ({$srcIdPh}) THEN f.user_b_id ELSE f.user_a_id END AS other_id,
             MIN(f.created_at) AS earliest_created_at
         FROM friendships f
         WHERE f.user_a_id IN ({$srcIdPh}) OR f.user_b_id IN ({$srcIdPh})
         GROUP BY other_id
     ) AS src_friends
     INNER JOIN users u ON u.id = src_friends.other_id
     WHERE src_friends.other_id NOT IN ({$exclIdPh})
     ORDER BY u.nickname ASC"
);
$friendsStmt->execute(array_merge(
    [$targetId, $targetId, $targetId, $targetId],
    $sourceIds,
    $sourceIds,
    $sourceIds,
    $excludedIds
));
$candidateFriends = $friendsStmt->fetchAll(PDO::FETCH_ASSOC);

$newFriends = [];
$existingFriends = [];
$blockedFriends = [];
foreach ($candidateFriends as $cf) {
    if ((int) $cf['has_block'] === 1) {
        $blockedFriends[] = $cf;
    } elseif ((int) $cf['already_friends'] === 1) {
        $existingFriends[] = $cf;
    } else {
        $newFriends[] = $cf;
    }
}

echo "\n--- PLAN DE MIGRACIÓN ---\n";
echo '1. Invitados directos cuyo linaje pasará a ' . $targetPlayerId . ': ' . count($inviteesToMove) . "\n";
foreach ($inviteesToMove as $inv) {
    echo "   - #{$inv['id']} {$inv['player_id']} ({$inv['nickname']})\n";
}

echo '2. Códigos de invitación que pasarán a titularidad de ' . $targetPlayerId . ': ' . count($invitationsToMove) . "\n";
foreach ($invitationsToMove as $code) {
    echo "   - #{$code['id']} {$code['code_display']} ({$code['status']}, usos {$code['usage_count']}/{$code['max_uses']})\n";
}

echo '3. Amistades activas nuevas a crear para ' . $targetPlayerId . ': ' . count($newFriends) . "\n";
foreach ($newFriends as $nf) {
    echo "   - #{$nf['other_id']} {$nf['player_id']} ({$nf['nickname']}) [desde {$nf['earliest_created_at']}]\n";
}
if ($existingFriends !== []) {
    echo '   (Ya eran amigos de ' . $targetPlayerId . ', se mantienen sin duplicar: ' . count($existingFriends) . ")\n";
}
if ($blockedFriends !== []) {
    echo '   (Omitidos por existir bloqueo activo en user_blocks con ' . $targetPlayerId . ': ' . count($blockedFriends) . ")\n";
}

echo '4. Cuentas que se eliminarán de `users`: ' . count($sourceUsers) . "\n";
foreach ($sourceUsers as $su) {
    echo "   - #{$su['id']} {$su['player_id']} ({$su['nickname']})\n";
}

// 4. Ejecutar dentro de transacción (si --dry-run, se hace ROLLBACK al final para verificar integridad real en MySQL)
$pdo->beginTransaction();

try {
    // Bloquear filas implicadas en `users`
    $lockStmt = $pdo->prepare("SELECT id FROM users WHERE id IN ({$exclIdPh}) FOR UPDATE");
    $lockStmt->execute($excludedIds);
    $lockStmt->fetchAll(PDO::FETCH_COLUMN);

    // 4.1. Reasignar linaje `users.invited_by_user_id`
    $updLineage = $pdo->prepare(
        "UPDATE users
         SET invited_by_user_id = ?, updated_at = UTC_TIMESTAMP()
         WHERE invited_by_user_id IN ({$srcIdPh})
           AND id NOT IN ({$exclIdPh})"
    );
    $updLineage->execute(array_merge([$targetId], $sourceIds, $excludedIds));
    $movedLineageCount = $updLineage->rowCount();

    // Guarda anti-bucle para el destino
    $guardRoot = $pdo->prepare(
        "UPDATE users
         SET invited_by_user_id = NULL, updated_at = UTC_TIMESTAMP()
         WHERE id = ? AND invited_by_user_id IN ({$srcIdPh})"
    );
    $guardRoot->execute(array_merge([$targetId], $sourceIds));

    // 4.2. Transferir titularidad de `invitations` (antes de borrar usuarios por FK ON DELETE RESTRICT)
    $updInv = $pdo->prepare(
        "UPDATE invitations
         SET inviter_user_id = ?
         WHERE inviter_user_id IN ({$srcIdPh})"
    );
    $updInv->execute(array_merge([$targetId], $sourceIds));
    $movedInvitationsCount = $updInv->rowCount();

    // 4.3. Reasignar `invitation_uses.inviter_user_id` para usuarios supervivientes
    $updInvUses = $pdo->prepare(
        "UPDATE invitation_uses
         SET inviter_user_id = ?
         WHERE inviter_user_id IN ({$srcIdPh})
           AND invited_user_id NOT IN ({$exclIdPh})"
    );
    $updInvUses->execute(array_merge([$targetId], $sourceIds, $excludedIds));
    $movedInvUsesCount = $updInvUses->rowCount();

    // Limpiar posible auto-invitación del destino y usos donde el invitado era una cuenta a eliminar
    $delSelfInvUse = $pdo->prepare(
        "DELETE FROM invitation_uses
         WHERE invited_user_id = ? AND inviter_user_id IN ({$srcIdPh})"
    );
    $delSelfInvUse->execute(array_merge([$targetId], $sourceIds));

    $delSrcInvUse = $pdo->prepare(
        "DELETE FROM invitation_uses
         WHERE invited_user_id IN ({$srcIdPh})"
    );
    $delSrcInvUse->execute($sourceIds);

    // 4.4. Migrar amistades activas respetando orden canónico (user_a_id < user_b_id)
    $insFriends = $pdo->prepare(
        "INSERT IGNORE INTO friendships (user_a_id, user_b_id, created_at)
         SELECT
             LEAST(?, src_friends.other_id) AS user_a_id,
             GREATEST(?, src_friends.other_id) AS user_b_id,
             MIN(src_friends.created_at) AS created_at
         FROM (
             SELECT
                 CASE WHEN user_a_id IN ({$srcIdPh}) THEN user_b_id ELSE user_a_id END AS other_id,
                 created_at
             FROM friendships
             WHERE user_a_id IN ({$srcIdPh}) OR user_b_id IN ({$srcIdPh})
         ) AS src_friends
         WHERE src_friends.other_id NOT IN ({$exclIdPh})
           AND NOT EXISTS (
               SELECT 1
               FROM user_blocks ub
               WHERE (ub.blocker_user_id = ? AND ub.blocked_user_id = src_friends.other_id)
                  OR (ub.blocker_user_id = src_friends.other_id AND ub.blocked_user_id = ?)
           )
         GROUP BY src_friends.other_id"
    );
    $insFriends->execute(array_merge(
        [$targetId, $targetId],
        $sourceIds,
        $sourceIds,
        $sourceIds,
        $excludedIds,
        [$targetId, $targetId]
    ));
    $insertedFriendsCount = $insFriends->rowCount();

    // 4.5. Migrar solicitudes pendientes salientes hacia destino
    $insOutReq = $pdo->prepare(
        "INSERT INTO friendship_requests (requester_user_id, recipient_user_id, status, created_at, updated_at)
         SELECT
             ? AS requester_user_id,
             src_req.recipient_user_id,
             'pending' AS status,
             MIN(src_req.created_at) AS created_at,
             UTC_TIMESTAMP() AS updated_at
         FROM (
             SELECT recipient_user_id, created_at
             FROM friendship_requests
             WHERE status = 'pending' AND requester_user_id IN ({$srcIdPh})
         ) AS src_req
         WHERE src_req.recipient_user_id NOT IN ({$exclIdPh})
           AND NOT EXISTS (
               SELECT 1 FROM friendships f
               WHERE f.user_a_id = LEAST(?, src_req.recipient_user_id)
                 AND f.user_b_id = GREATEST(?, src_req.recipient_user_id)
           )
           AND NOT EXISTS (
               SELECT 1 FROM user_blocks ub
               WHERE (ub.blocker_user_id = ? AND ub.blocked_user_id = src_req.recipient_user_id)
                  OR (ub.blocker_user_id = src_req.recipient_user_id AND ub.blocked_user_id = ?)
           )
           AND NOT EXISTS (
               SELECT 1 FROM friendship_requests fr
               WHERE fr.status = 'pending'
                 AND (
                     (fr.requester_user_id = ? AND fr.recipient_user_id = src_req.recipient_user_id)
                     OR (fr.requester_user_id = src_req.recipient_user_id AND fr.recipient_user_id = ?)
                 )
           )
         GROUP BY src_req.recipient_user_id"
    );
    $insOutReq->execute(array_merge(
        [$targetId],
        $sourceIds,
        $excludedIds,
        [$targetId, $targetId, $targetId, $targetId, $targetId, $targetId]
    ));
    $movedPendingOut = $insOutReq->rowCount();

    // 4.6. Migrar solicitudes pendientes entrantes hacia destino
    $insInReq = $pdo->prepare(
        "INSERT INTO friendship_requests (requester_user_id, recipient_user_id, status, created_at, updated_at)
         SELECT
             src_req.requester_user_id,
             ? AS recipient_user_id,
             'pending' AS status,
             MIN(src_req.created_at) AS created_at,
             UTC_TIMESTAMP() AS updated_at
         FROM (
             SELECT requester_user_id, created_at
             FROM friendship_requests
             WHERE status = 'pending' AND recipient_user_id IN ({$srcIdPh})
         ) AS src_req
         WHERE src_req.requester_user_id NOT IN ({$exclIdPh})
           AND NOT EXISTS (
               SELECT 1 FROM friendships f
               WHERE f.user_a_id = LEAST(?, src_req.requester_user_id)
                 AND f.user_b_id = GREATEST(?, src_req.requester_user_id)
           )
           AND NOT EXISTS (
               SELECT 1 FROM user_blocks ub
               WHERE (ub.blocker_user_id = ? AND ub.blocked_user_id = src_req.requester_user_id)
                  OR (ub.blocker_user_id = src_req.requester_user_id AND ub.blocked_user_id = ?)
           )
           AND NOT EXISTS (
               SELECT 1 FROM friendship_requests fr
               WHERE fr.status = 'pending'
                 AND (
                     (fr.requester_user_id = ? AND fr.recipient_user_id = src_req.requester_user_id)
                     OR (fr.requester_user_id = src_req.requester_user_id AND fr.recipient_user_id = ?)
                 )
           )
         GROUP BY src_req.requester_user_id"
    );
    $insInReq->execute(array_merge(
        [$targetId],
        $sourceIds,
        $excludedIds,
        [$targetId, $targetId, $targetId, $targetId, $targetId, $targetId]
    ));
    $movedPendingIn = $insInReq->rowCount();

    // 4.7. Cancelar solicitudes pendientes obsoletas con usuarios que ahora ya son amigos
    $cancelStaleReq = $pdo->prepare(
        "UPDATE friendship_requests fr
         INNER JOIN friendships f
           ON f.user_a_id = LEAST(fr.requester_user_id, fr.recipient_user_id)
          AND f.user_b_id = GREATEST(fr.requester_user_id, fr.recipient_user_id)
         SET fr.status = 'cancelled',
             fr.responded_at = UTC_TIMESTAMP(),
             fr.updated_at = UTC_TIMESTAMP()
         WHERE fr.status = 'pending'
           AND (fr.requester_user_id = ? OR fr.recipient_user_id = ?)"
    );
    $cancelStaleReq->execute([$targetId, $targetId]);
    $cancelledStaleReq = $cancelStaleReq->rowCount();

    // 4.8. Eliminar las cuentas origen
    $delUsers = $pdo->prepare("DELETE FROM users WHERE id IN ({$srcIdPh}) AND id <> ?");
    $delUsers->execute(array_merge($sourceIds, [$targetId]));
    $deletedUsersCount = $delUsers->rowCount();

    if ($execute) {
        $pdo->commit();

        $audit->log(
            null,
            'accounts_merged_and_deleted',
            'user',
            (string) $targetId,
            [
                'target_player_id' => $targetPlayerId,
                'deleted_sources' => array_map(static fn (array $r): array => [
                    'user_id' => (int) $r['id'],
                    'player_id' => (string) $r['player_id'],
                    'nickname' => (string) $r['nickname'],
                ], $sourceUsers),
                'moved_lineage_users' => $movedLineageCount,
                'moved_invitations' => $movedInvitationsCount,
                'moved_invitation_uses' => $movedInvUsesCount,
                'inserted_friendships' => $insertedFriendsCount,
                'moved_pending_out' => $movedPendingOut,
                'moved_pending_in' => $movedPendingIn,
                'cancelled_stale_requests' => $cancelledStaleReq,
                'deleted_users' => $deletedUsersCount,
            ],
            'cli-script'
        );

        echo "\n[OK] Transacción CONFIRMADA (COMMIT).\n";
    } else {
        $pdo->rollBack();
        echo "\n[DRY-RUN] Transacción simulada sin errores y REVERTIDA (ROLLBACK).\n";
    }

    echo "\n--- RESULTADO DE LA OPERACIÓN ---\n";
    echo "Linaje reasignado (`users.invited_by_user_id`) : {$movedLineageCount}\n";
    echo "Códigos de invitación transferidos             : {$movedInvitationsCount}\n";
    echo "Usos de invitación reasignados                 : {$movedInvUsesCount}\n";
    echo "Nuevas amistades añadidas a {$targetPlayerId}  : {$insertedFriendsCount}\n";
    echo "Solicitudes pendientes transferidas (sal/ent)  : {$movedPendingOut} / {$movedPendingIn}\n";
    echo "Solicitudes pendientes obsoletas canceladas    : {$cancelledStaleReq}\n";
    echo "Cuentas eliminadas de `users`                  : {$deletedUsersCount}\n";

    if (!$execute) {
        echo "\nPara aplicar estos cambios de forma definitiva, ejecuta:\n";
        echo '  php html/smw_core/scripts/merge_and_delete_accounts.php --from=' . implode(',', $sourcePlayerIds) . " --to={$targetPlayerId} --execute\n";
    }
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "\n[ERROR] Operación abortada y revertida (ROLLBACK): " . $e->getMessage() . "\n");
    exit(1);
}
