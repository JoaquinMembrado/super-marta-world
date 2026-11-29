<?php
declare(strict_types=1);

namespace SMW\Services;

use PDO;
use PDOException;
use SMW\Core\Database;

/**
 * Servicio dedicado a la inspección de impacto y eliminación segura de cuentas de jugadores
 * desde el panel de administración `/merengue`.
 *
 * - Compatible tanto antes como después de la migración `008` (no consulta `age` ni `birth_date`).
 * - Soporta Modo A (`clean`) y Modo B (`transfer` con guarda anti-ciclos y transferencia opcional de amistades).
 * - Resuelve explícitamente `fk_inv_uses_invitation` (`ON DELETE RESTRICT`) en transacción atómica.
 * - Registra auditoría administrativa con minimización estricta de PII.
 */
final class AdminUserManagementService
{
    public const MODE_CLEAN = 'clean';
    public const MODE_TRANSFER = 'transfer';

    private const MAX_ANCESTOR_DEPTH = 100;
    private const MAX_REASON_NOTE_LENGTH = 240;

    /** @var array<string, string> */
    public const REASON_CODES = [
        'duplicate_account' => 'Cuenta duplicada',
        'user_or_guardian_request' => 'Solicitud de baja del usuario / familia (RGPD)',
        'test_account' => 'Cuenta de prueba',
        'unverified_stale' => 'Registro sin verificar / inactivo',
        'moderation_safety' => 'Moderación / seguridad',
        'other' => 'Otro motivo',
    ];

    public function __construct(
        private readonly Database $database,
        private readonly ProfileService $profileService,
        private readonly AdminAnalyticsService $analytics,
        private readonly AuditLogger $audit,
        private readonly ?AdminNotificationService $adminNotifications = null
    ) {
    }

    /**
     * @return array<string, string>
     */
    public static function reasonCodes(): array
    {
        return self::REASON_CODES;
    }

    public static function isValidReasonCode(string $code): bool
    {
        return array_key_exists($code, self::REASON_CODES);
    }

    public static function sanitizeReasonNote(string $note): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $note) ?? '';
        $clean = preg_replace('/\s+/u', ' ', trim($clean)) ?? '';
        if ($clean === '') {
            return '';
        }
        return mb_substr($clean, 0, self::MAX_REASON_NOTE_LENGTH, 'UTF-8');
    }

    /**
     * Calcula el informe exacto de impacto antes de confirmar la eliminación de una cuenta.
     *
     * @return array<string, mixed>|null
     */
    public function getDeletionImpact(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $pdo = $this->database->getConnection();

        $userStmt = $pdo->prepare(
            'SELECT u.id, u.player_id, u.nickname, u.email, u.avatar_key, u.account_status,
                    u.invited_by_user_id, u.created_at, u.last_login_at, u.last_seen_at, u.total_play_seconds,
                    inv.id AS inviter_id, inv.player_id AS inviter_player_id,
                    inv.nickname AS inviter_nickname, inv.account_status AS inviter_account_status
             FROM users u
             LEFT JOIN users inv ON inv.id = u.invited_by_user_id
             WHERE u.id = :id
             LIMIT 1'
        );
        $userStmt->execute(['id' => $userId]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);
        $userStmt->closeCursor();

        if (!is_array($user)) {
            return null;
        }

        $totalUsersStmt = $pdo->query('SELECT COUNT(*) FROM users');
        $totalUsersCount = $totalUsersStmt !== false ? (int) $totalUsersStmt->fetchColumn() : 0;
        if ($totalUsersStmt !== false) {
            $totalUsersStmt->closeCursor();
        }

        // Conteos de datos propios (ON DELETE CASCADE)
        $ownStmt = $pdo->prepare(
            "SELECT
                (SELECT COUNT(*) FROM game_sessions WHERE user_id = :u1) AS game_sessions,
                (SELECT COUNT(*) FROM user_mission_progress WHERE user_id = :u2) AS mission_progress,
                (SELECT COUNT(*) FROM user_phase_progress WHERE user_id = :u3 AND status = 'completed') AS completed_phases,
                (SELECT COUNT(*) FROM user_rewards WHERE user_id = :u4) AS rewards,
                (SELECT COUNT(*) FROM user_playtime_daily WHERE user_id = :u5) AS playtime_days,
                (SELECT COUNT(*) FROM auth_refresh_tokens WHERE user_id = :u6 AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()) AS active_refresh_tokens,
                (SELECT COUNT(*) FROM notifications WHERE user_id = :u7) AS own_notifications"
        );
        $ownStmt->execute([
            'u1' => $userId,
            'u2' => $userId,
            'u3' => $userId,
            'u4' => $userId,
            'u5' => $userId,
            'u6' => $userId,
            'u7' => $userId,
        ]);
        $ownRow = $ownStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $ownStmt->closeCursor();

        // Desbloqueos administrativos de niveles (degradación segura si la migración 011 aún no existe)
        $manualLevelUnlocks = 0;
        try {
            $umuStmt = $pdo->prepare('SELECT COUNT(*) FROM user_mission_unlocks WHERE user_id = :uid');
            $umuStmt->execute(['uid' => $userId]);
            $manualLevelUnlocks = (int) $umuStmt->fetchColumn();
            $umuStmt->closeCursor();
        } catch (PDOException) {
            $manualLevelUnlocks = 0;
        }

        // Conteos de impacto en terceros
        $impactStmt = $pdo->prepare(
            "SELECT
                (SELECT COUNT(*) FROM users WHERE invited_by_user_id = :u1) AS direct_invitees_count,
                (SELECT COUNT(*) FROM invitations WHERE inviter_user_id = :u2) AS invitations_created_count,
                (SELECT COUNT(*)
                 FROM invitation_uses iu
                 LEFT JOIN invitations i ON i.id = iu.invitation_id
                 WHERE (i.inviter_user_id = :u3 OR iu.inviter_user_id = :u4)
                   AND iu.invited_user_id <> :u5) AS third_party_invitation_uses_count,
                (SELECT COUNT(*) FROM friendships WHERE user_a_id = :u6 OR user_b_id = :u7) AS active_friendships_count,
                (SELECT COUNT(*) FROM friendship_requests WHERE status = 'pending' AND (requester_user_id = :u8 OR recipient_user_id = :u9)) AS pending_requests_count,
                (SELECT COUNT(*) FROM user_blocks WHERE blocker_user_id = :u10 OR blocked_user_id = :u11) AS blocks_count"
        );
        $impactStmt->execute([
            'u1' => $userId,
            'u2' => $userId,
            'u3' => $userId,
            'u4' => $userId,
            'u5' => $userId,
            'u6' => $userId,
            'u7' => $userId,
            'u8' => $userId,
            'u9' => $userId,
            'u10' => $userId,
            'u11' => $userId,
        ]);
        $impactRow = $impactStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $impactStmt->closeCursor();

        // Muestra de hasta 10 invitados directos
        $inviteesStmt = $pdo->prepare(
            'SELECT id, player_id, nickname, account_status
             FROM users
             WHERE invited_by_user_id = :uid
             ORDER BY created_at ASC, id ASC
             LIMIT 10'
        );
        $inviteesStmt->execute(['uid' => $userId]);
        $inviteesSample = [];
        foreach ($inviteesStmt->fetchAll(PDO::FETCH_ASSOC) as $invRow) {
            $inviteesSample[] = [
                'id' => (int) $invRow['id'],
                'player_id' => (string) $invRow['player_id'],
                'nickname' => (string) $invRow['nickname'],
                'account_status' => (string) $invRow['account_status'],
            ];
        }
        $inviteesStmt->closeCursor();

        $directInviteesCount = (int) ($impactRow['direct_invitees_count'] ?? 0);
        $thirdPartyUsesCount = (int) ($impactRow['third_party_invitation_uses_count'] ?? 0);
        $isRootAccount = $user['invited_by_user_id'] === null;
        $isLastUser = $totalUsersCount <= 1;
        $hasInvitationImpact = $directInviteesCount > 0 || $thirdPartyUsesCount > 0;
        $recommendedMode = $hasInvitationImpact ? self::MODE_TRANSFER : self::MODE_CLEAN;

        $inviter = $user['inviter_id'] !== null ? [
            'id' => (int) $user['inviter_id'],
            'player_id' => (string) $user['inviter_player_id'],
            'nickname' => (string) $user['inviter_nickname'],
            'account_status' => (string) ($user['inviter_account_status'] ?? 'active'),
        ] : null;

        $transferTargets = $this->listTransferTargets($userId);

        $suggestedTarget = null;
        if ($inviter !== null) {
            $suggestedTarget = $inviter;
        } elseif ($isRootAccount && $hasInvitationImpact && $transferTargets !== []) {
            foreach ($transferTargets as $candidate) {
                if ((string) $candidate['account_status'] === 'active') {
                    $suggestedTarget = [
                        'id' => (int) $candidate['id'],
                        'player_id' => (string) $candidate['player_id'],
                        'nickname' => (string) $candidate['nickname'],
                        'account_status' => (string) $candidate['account_status'],
                    ];
                    break;
                }
            }
            if ($suggestedTarget === null) {
                $first = $transferTargets[0];
                $suggestedTarget = [
                    'id' => (int) $first['id'],
                    'player_id' => (string) $first['player_id'],
                    'nickname' => (string) $first['nickname'],
                    'account_status' => (string) $first['account_status'],
                ];
            }
        }

        $effectiveLastSeen = is_string($user['last_seen_at']) && $user['last_seen_at'] !== ''
            ? $user['last_seen_at']
            : (is_string($user['last_login_at']) && $user['last_login_at'] !== '' ? $user['last_login_at'] : null);
        $totalPlaySeconds = (int) ($user['total_play_seconds'] ?? 0);

        return [
            'user' => [
                'id' => (int) $user['id'],
                'player_id' => (string) $user['player_id'],
                'nickname' => (string) $user['nickname'],
                'email' => (string) $user['email'],
                'account_status' => (string) $user['account_status'],
                'avatar_url' => $this->profileService->resolveAvatarUrl((string) $user['avatar_key']),
                'created_at' => (string) $user['created_at'],
                'created_at_formatted' => $this->analytics->formatDateTime((string) $user['created_at']),
                'last_seen_at' => $effectiveLastSeen,
                'last_seen_at_formatted' => $this->analytics->formatDateTime($effectiveLastSeen),
                'last_seen_relative' => $this->analytics->formatRelativeTime($effectiveLastSeen),
                'total_play_seconds' => $totalPlaySeconds,
                'playtime_formatted' => $this->analytics->formatDuration($totalPlaySeconds),
                'is_root_account' => $isRootAccount,
                'inviter' => $inviter,
            ],
            'own_data' => [
                'game_sessions' => (int) ($ownRow['game_sessions'] ?? 0),
                'mission_progress' => (int) ($ownRow['mission_progress'] ?? 0),
                'completed_phases' => (int) ($ownRow['completed_phases'] ?? 0),
                'rewards' => (int) ($ownRow['rewards'] ?? 0),
                'playtime_days' => (int) ($ownRow['playtime_days'] ?? 0),
                'active_refresh_tokens' => (int) ($ownRow['active_refresh_tokens'] ?? 0),
                'own_notifications' => (int) ($ownRow['own_notifications'] ?? 0),
                'manual_level_unlocks' => $manualLevelUnlocks,
            ],
            'third_party_impact' => [
                'direct_invitees_count' => $directInviteesCount,
                'direct_invitees_sample' => $inviteesSample,
                'invitations_created_count' => (int) ($impactRow['invitations_created_count'] ?? 0),
                'third_party_invitation_uses_count' => $thirdPartyUsesCount,
                'active_friendships_count' => (int) ($impactRow['active_friendships_count'] ?? 0),
                'pending_requests_count' => (int) ($impactRow['pending_requests_count'] ?? 0),
                'blocks_count' => (int) ($impactRow['blocks_count'] ?? 0),
            ],
            'guards' => [
                'total_users_count' => $totalUsersCount,
                'is_last_user' => $isLastUser,
                'has_invitation_impact' => $hasInvitationImpact,
                'recommended_mode' => $recommendedMode,
                'suggested_target_user' => $suggestedTarget,
            ],
            'transfer_targets' => $transferTargets,
        ];
    }

    /**
     * Lista el resto de cuentas de `users` elegibles como receptoras de linaje,
     * priorizando cuentas `active` y antigüedad.
     *
     * @return array<int, array{id: int, player_id: string, nickname: string, account_status: string, invited_count: int}>
     */
    public function listTransferTargets(int $excludeUserId): array
    {
        $pdo = $this->database->getConnection();

        $stmt = $pdo->prepare(
            "SELECT
                u.id,
                u.player_id,
                u.nickname,
                u.account_status,
                COALESCE(inv_agg.cnt, 0) AS invited_count
             FROM users u
             LEFT JOIN (
                 SELECT invited_by_user_id AS uid, COUNT(*) AS cnt
                 FROM users
                 WHERE invited_by_user_id IS NOT NULL
                 GROUP BY invited_by_user_id
             ) inv_agg ON inv_agg.uid = u.id
             WHERE u.id <> :exclude
             ORDER BY
                 CASE u.account_status
                     WHEN 'active' THEN 0
                     WHEN 'pending_verification' THEN 1
                     ELSE 2
                 END ASC,
                 u.created_at ASC,
                 u.id ASC"
        );
        $stmt->execute(['exclude' => $excludeUserId]);

        $targets = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $targets[] = [
                'id' => (int) $row['id'],
                'player_id' => (string) $row['player_id'],
                'nickname' => (string) $row['nickname'],
                'account_status' => (string) $row['account_status'],
                'invited_count' => (int) ($row['invited_count'] ?? 0),
            ];
        }
        $stmt->closeCursor();

        return $targets;
    }

    /**
     * Ejecuta la eliminación atómica de una cuenta de jugador en Modo A (`clean`)
     * o Modo B (`transfer`).
     *
     * @param array{
     *     mode?: string,
     *     target_user_id?: int|null,
     *     transfer_friendships?: bool,
     *     reason_code?: string,
     *     reason_note?: string
     * } $options
     * @return array{ok: bool, error?: string, error_code?: string, result?: array<string, mixed>}
     */
    public function deleteUser(
        int $sourceUserId,
        int $actorAdminId,
        array $options,
        ?string $ipAddress = null
    ): array {
        $mode = (string) ($options['mode'] ?? self::MODE_CLEAN);
        if (!in_array($mode, [self::MODE_CLEAN, self::MODE_TRANSFER], true)) {
            return [
                'ok' => false,
                'error_code' => 'INVALID_MODE',
                'error' => 'El modo de eliminación seleccionado no es válido.',
            ];
        }

        $reasonCode = (string) ($options['reason_code'] ?? '');
        if (!self::isValidReasonCode($reasonCode)) {
            return [
                'ok' => false,
                'error_code' => 'INVALID_REASON',
                'error' => 'Debes seleccionar un motivo válido para registrar la baja.',
            ];
        }

        $reasonNote = self::sanitizeReasonNote((string) ($options['reason_note'] ?? ''));
        $targetUserId = isset($options['target_user_id']) ? (int) $options['target_user_id'] : 0;
        $transferFriendships = $mode === self::MODE_TRANSFER && !empty($options['transfer_friendships']);

        if ($mode === self::MODE_TRANSFER) {
            if ($targetUserId <= 0) {
                return [
                    'ok' => false,
                    'error_code' => 'TARGET_REQUIRED',
                    'error' => 'Selecciona una cuenta receptora válida para transferir el linaje.',
                ];
            }
            if ($targetUserId === $sourceUserId) {
                return [
                    'ok' => false,
                    'error_code' => 'TARGET_SAME_AS_SOURCE',
                    'error' => 'La cuenta receptora debe ser distinta de la cuenta que vas a eliminar.',
                ];
            }
        }

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            if ($mode === self::MODE_CLEAN) {
                $execution = $this->executeCleanDeletion($pdo, $sourceUserId);
            } else {
                $execution = $this->executeTransferDeletion($pdo, $sourceUserId, $targetUserId, $transferFriendships);
            }

            if (!$execution['ok']) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $this->audit->logAdmin(
                    $actorAdminId,
                    'admin_user_delete_failed',
                    'user',
                    (string) $sourceUserId,
                    [
                        'reason' => (string) ($execution['error_code'] ?? 'DELETE_BLOCKED'),
                        'mode' => $mode,
                        'reason_code' => $reasonCode,
                    ],
                    $ipAddress
                );

                return $execution;
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        // Caso borde en el mismo navegador: limpiar sesión de jugador si correspondía al usuario borrado,
        // sin llamar nunca a resetSession() para mantener intacta $_SESSION['_smw_admin'].
        $this->clearSameBrowserPlayerSession($sourceUserId);

        /** @var array<string, mixed> $result */
        $result = $execution['result'];

        // Auditoría con minimización estricta de PII (sin email, sin age/birth_date, sin contraseñas ni tokens)
        $auditMeta = [
            'deleted_user_id' => (int) $result['deleted_user_id'],
            'deleted_player_id' => (string) $result['deleted_player_id'],
            'deleted_account_status' => (string) $result['deleted_account_status'],
            'mode' => $mode,
            'transfer_friendships' => $transferFriendships,
            'reason_code' => $reasonCode,
            'moved_lineage_users' => (int) $result['moved_lineage_users'],
            'moved_invitations' => (int) $result['moved_invitations'],
            'moved_invitation_uses' => (int) $result['moved_invitation_uses'],
            'deleted_invitation_uses' => (int) $result['deleted_invitation_uses'],
            'inserted_friendships' => (int) $result['inserted_friendships'],
            'moved_pending_requests' => (int) $result['moved_pending_requests'],
            'cancelled_stale_requests' => (int) $result['cancelled_stale_requests'],
            'cleaned_notifications' => (int) $result['cleaned_notifications'],
        ];

        if ($mode === self::MODE_TRANSFER) {
            $auditMeta['target_user_id'] = (int) $result['target_user_id'];
            $auditMeta['target_player_id'] = (string) $result['target_player_id'];
        }
        if ($reasonNote !== '') {
            $auditMeta['reason_note'] = $reasonNote;
        }

        $auditAction = $mode === self::MODE_TRANSFER
            ? 'admin_user_merged_and_deleted'
            : 'admin_user_deleted';

        $this->audit->logAdmin(
            $actorAdminId,
            $auditAction,
            'user',
            (string) $sourceUserId,
            $auditMeta,
            $ipAddress
        );

        $this->adminNotifications?->notifyAdminAccountDeleted(
            (int) $result['deleted_user_id'],
            (string) $result['deleted_nickname'],
            (string) $result['deleted_player_id'],
            $mode,
            $reasonCode
        );

        $result['mode'] = $mode;
        $result['transfer_friendships'] = $transferFriendships;
        $result['reason_code'] = $reasonCode;

        return [
            'ok' => true,
            'result' => $result,
        ];
    }

    /**
     * Modo A — Eliminación limpia (desvincula invitados directos y elimina códigos/usos previos).
     *
     * @return array{ok: bool, error?: string, error_code?: string, result?: array<string, mixed>}
     */
    private function executeCleanDeletion(PDO $pdo, int $sourceUserId): array
    {
        $lockStmt = $pdo->prepare(
            'SELECT id, player_id, nickname, account_status, invited_by_user_id
             FROM users
             WHERE id = :id
             FOR UPDATE'
        );
        $lockStmt->execute(['id' => $sourceUserId]);
        $source = $lockStmt->fetch(PDO::FETCH_ASSOC);
        $lockStmt->closeCursor();

        if (!is_array($source)) {
            return [
                'ok' => false,
                'error_code' => 'USER_NOT_FOUND',
                'error' => 'La cuenta ya no existe en la base de datos.',
            ];
        }

        $countStmt = $pdo->query('SELECT COUNT(*) FROM users');
        $totalUsers = $countStmt !== false ? (int) $countStmt->fetchColumn() : 0;
        if ($countStmt !== false) {
            $countStmt->closeCursor();
        }

        if ($totalUsers <= 1) {
            return [
                'ok' => false,
                'error_code' => 'LAST_USER',
                'error' => 'No se puede eliminar la única cuenta restante de la plataforma: debe existir al menos un jugador capaz de generar invitaciones.',
            ];
        }

        // Resolver explícitamente `fk_inv_uses_invitation` (`ON DELETE RESTRICT`) antes de eliminar `invitations` y `users`
        $delInvUses = $pdo->prepare(
            'DELETE FROM invitation_uses
             WHERE invited_user_id = :u1
                OR inviter_user_id = :u2
                OR invitation_id IN (
                    SELECT id FROM invitations WHERE inviter_user_id = :u3
                )'
        );
        $delInvUses->execute([
            'u1' => $sourceUserId,
            'u2' => $sourceUserId,
            'u3' => $sourceUserId,
        ]);
        $deletedInvitationUses = $delInvUses->rowCount();

        $delInv = $pdo->prepare('DELETE FROM invitations WHERE inviter_user_id = :uid');
        $delInv->execute(['uid' => $sourceUserId]);

        $cleanedNotifications = $this->cleanOrphanFriendshipNotifications($pdo, $sourceUserId, (string) $source['player_id']);

        $delUser = $pdo->prepare('DELETE FROM users WHERE id = :uid');
        $delUser->execute(['uid' => $sourceUserId]);

        if ($delUser->rowCount() !== 1) {
            return [
                'ok' => false,
                'error_code' => 'DELETE_NOOP',
                'error' => 'No se pudo completar la eliminación de la cuenta seleccionada.',
            ];
        }

        return [
            'ok' => true,
            'result' => [
                'deleted_user_id' => $sourceUserId,
                'deleted_player_id' => (string) $source['player_id'],
                'deleted_nickname' => (string) $source['nickname'],
                'deleted_account_status' => (string) $source['account_status'],
                'target_user_id' => null,
                'target_player_id' => null,
                'target_nickname' => null,
                'moved_lineage_users' => 0,
                'moved_invitations' => 0,
                'moved_invitation_uses' => 0,
                'deleted_invitation_uses' => $deletedInvitationUses,
                'inserted_friendships' => 0,
                'moved_pending_requests' => 0,
                'cancelled_stale_requests' => 0,
                'cleaned_notifications' => $cleanedNotifications,
            ],
        ];
    }

    /**
     * Modo B — Transferencia de linaje de invitaciones (y opcionalmente amistades) + eliminación.
     *
     * @return array{ok: bool, error?: string, error_code?: string, result?: array<string, mixed>}
     */
    private function executeTransferDeletion(
        PDO $pdo,
        int $sourceUserId,
        int $targetUserId,
        bool $transferFriendships
    ): array {
        // 1. Bloqueo ordenado anti-deadlock en orden ascendente de ID
        $minId = min($sourceUserId, $targetUserId);
        $maxId = max($sourceUserId, $targetUserId);

        $lockStmt = $pdo->prepare(
            'SELECT id, player_id, nickname, account_status, invited_by_user_id
             FROM users
             WHERE id IN (?, ?)
             ORDER BY id ASC
             FOR UPDATE'
        );
        $lockStmt->execute([$minId, $maxId]);
        $lockedRows = $lockStmt->fetchAll(PDO::FETCH_ASSOC);
        $lockStmt->closeCursor();

        $source = null;
        $target = null;
        foreach ($lockedRows as $row) {
            $rid = (int) $row['id'];
            if ($rid === $sourceUserId) {
                $source = $row;
            } elseif ($rid === $targetUserId) {
                $target = $row;
            }
        }

        if (!is_array($source)) {
            return [
                'ok' => false,
                'error_code' => 'USER_NOT_FOUND',
                'error' => 'La cuenta a eliminar ya no existe en la base de datos.',
            ];
        }

        if (!is_array($target)) {
            return [
                'ok' => false,
                'error_code' => 'TARGET_NOT_FOUND',
                'error' => 'La cuenta receptora seleccionada no existe o ya fue eliminada.',
            ];
        }

        $countStmt = $pdo->query('SELECT COUNT(*) FROM users');
        $totalUsers = $countStmt !== false ? (int) $countStmt->fetchColumn() : 0;
        if ($countStmt !== false) {
            $countStmt->closeCursor();
        }
        if ($totalUsers <= 1) {
            return [
                'ok' => false,
                'error_code' => 'LAST_USER',
                'error' => 'No se puede eliminar la única cuenta restante de la plataforma.',
            ];
        }

        // 2. Guarda anti-ciclos completa en el árbol de invitaciones:
        // Recorrer la cadena ascendente de ancestros de `target_user_id` (máx. 100 niveles).
        $cycleGuardChildId = $this->findDirectChildOnPathToTarget($pdo, $sourceUserId, $targetUserId);
        if ($cycleGuardChildId !== null) {
            $rawSourceParent = $source['invited_by_user_id'] !== null ? (int) $source['invited_by_user_id'] : null;
            $safeSourceParent = ($rawSourceParent !== null
                && $rawSourceParent > 0
                && $rawSourceParent !== $sourceUserId
                && $rawSourceParent !== $cycleGuardChildId)
                ? $rawSourceParent
                : null;

            $reattachStmt = $pdo->prepare(
                'UPDATE users
                 SET invited_by_user_id = :parent_id, updated_at = UTC_TIMESTAMP()
                 WHERE id = :child_id'
            );
            $reattachStmt->execute([
                'parent_id' => $safeSourceParent,
                'child_id' => $cycleGuardChildId,
            ]);
        }

        // 3. Reasignación de linaje e invitaciones
        if ($cycleGuardChildId !== null) {
            $updLineage = $pdo->prepare(
                'UPDATE users
                 SET invited_by_user_id = :target, updated_at = UTC_TIMESTAMP()
                 WHERE invited_by_user_id = :source
                   AND id NOT IN (:excl_src, :excl_tgt, :excl_guard)'
            );
            $updLineage->execute([
                'target' => $targetUserId,
                'source' => $sourceUserId,
                'excl_src' => $sourceUserId,
                'excl_tgt' => $targetUserId,
                'excl_guard' => $cycleGuardChildId,
            ]);
        } else {
            $updLineage = $pdo->prepare(
                'UPDATE users
                 SET invited_by_user_id = :target, updated_at = UTC_TIMESTAMP()
                 WHERE invited_by_user_id = :source
                   AND id NOT IN (:excl_src, :excl_tgt)'
            );
            $updLineage->execute([
                'target' => $targetUserId,
                'source' => $sourceUserId,
                'excl_src' => $sourceUserId,
                'excl_tgt' => $targetUserId,
            ]);
        }
        $movedLineageUsers = $updLineage->rowCount();

        $updInv = $pdo->prepare(
            'UPDATE invitations
             SET inviter_user_id = :target
             WHERE inviter_user_id = :source'
        );
        $updInv->execute([
            'target' => $targetUserId,
            'source' => $sourceUserId,
        ]);
        $movedInvitations = $updInv->rowCount();

        $updInvUses = $pdo->prepare(
            'UPDATE invitation_uses
             SET inviter_user_id = :target
             WHERE inviter_user_id = :source
               AND invited_user_id NOT IN (:excl_src, :excl_tgt)'
        );
        $updInvUses->execute([
            'target' => $targetUserId,
            'source' => $sourceUserId,
            'excl_src' => $sourceUserId,
            'excl_tgt' => $targetUserId,
        ]);
        $movedInvitationUses = $updInvUses->rowCount();

        // Limpiar usos donde el invitado era la cuenta eliminada y evitar auto-invitación del receptor
        $delInvUses = $pdo->prepare(
            'DELETE FROM invitation_uses
             WHERE invited_user_id = :src1
                OR (invited_user_id = :tgt1 AND inviter_user_id = :src2)'
        );
        $delInvUses->execute([
            'src1' => $sourceUserId,
            'tgt1' => $targetUserId,
            'src2' => $sourceUserId,
        ]);
        $deletedInvitationUses = $delInvUses->rowCount();

        // 4. Transferencia opcional de red social (amistades y solicitudes pendientes)
        $insertedFriendships = 0;
        $movedPendingRequests = 0;
        $cancelledStaleRequests = 0;

        if ($transferFriendships) {
            $socialCounts = $this->transferSocialGraph($pdo, $sourceUserId, $targetUserId);
            $insertedFriendships = $socialCounts['inserted_friendships'];
            $movedPendingRequests = $socialCounts['moved_pending_requests'];
            $cancelledStaleRequests = $socialCounts['cancelled_stale_requests'];
        }

        // 5. Limpiar notificaciones pendientes `friendship_received` de terceros hacia el `player_id` eliminado
        $cleanedNotifications = $this->cleanOrphanFriendshipNotifications($pdo, $sourceUserId, (string) $source['player_id']);

        // 6. Eliminar la cuenta origen
        $delUser = $pdo->prepare('DELETE FROM users WHERE id = :source AND id <> :target');
        $delUser->execute([
            'source' => $sourceUserId,
            'target' => $targetUserId,
        ]);

        if ($delUser->rowCount() !== 1) {
            return [
                'ok' => false,
                'error_code' => 'DELETE_NOOP',
                'error' => 'No se pudo completar la eliminación de la cuenta origen.',
            ];
        }

        return [
            'ok' => true,
            'result' => [
                'deleted_user_id' => $sourceUserId,
                'deleted_player_id' => (string) $source['player_id'],
                'deleted_nickname' => (string) $source['nickname'],
                'deleted_account_status' => (string) $source['account_status'],
                'target_user_id' => $targetUserId,
                'target_player_id' => (string) $target['player_id'],
                'target_nickname' => (string) $target['nickname'],
                'moved_lineage_users' => $movedLineageUsers,
                'moved_invitations' => $movedInvitations,
                'moved_invitation_uses' => $movedInvitationUses,
                'deleted_invitation_uses' => $deletedInvitationUses,
                'inserted_friendships' => $insertedFriendships,
                'moved_pending_requests' => $movedPendingRequests,
                'cancelled_stale_requests' => $cancelledStaleRequests,
                'cleaned_notifications' => $cleanedNotifications,
            ],
        ];
    }

    /**
     * Recorre la cadena ascendente de ancestros de `$targetUserId` (máx. 100 niveles).
     * Si `$sourceUserId` aparece en cualquier nivel, devuelve el ID del hijo directo de
     * `$sourceUserId` que pertenece a esa cadena (puede ser el propio `$targetUserId` o un
     * ancestro intermedio). Si `$sourceUserId` no es ancestro, devuelve `null`.
     */
    private function findDirectChildOnPathToTarget(PDO $pdo, int $sourceUserId, int $targetUserId): ?int
    {
        $stmt = $pdo->prepare('SELECT invited_by_user_id FROM users WHERE id = :id LIMIT 1');
        $cursor = $targetUserId;
        $visited = [];

        for ($depth = 0; $depth < self::MAX_ANCESTOR_DEPTH; $depth++) {
            if (isset($visited[$cursor])) {
                break;
            }
            $visited[$cursor] = true;

            $stmt->execute(['id' => $cursor]);
            $parentRaw = $stmt->fetchColumn();
            $stmt->closeCursor();

            if ($parentRaw === false || $parentRaw === null) {
                return null;
            }

            $parentId = (int) $parentRaw;
            if ($parentId <= 0) {
                return null;
            }

            if ($parentId === $sourceUserId) {
                return $cursor;
            }

            $cursor = $parentId;
        }

        return null;
    }

    /**
     * Migra amistades activas (en orden canónico y respetando bloqueos en `user_blocks`),
     * solicitudes pendientes salientes/entrantes y cancela solicitudes obsoletas.
     *
     * @return array{inserted_friendships: int, moved_pending_requests: int, cancelled_stale_requests: int}
     */
    private function transferSocialGraph(PDO $pdo, int $sourceId, int $targetId): array
    {
        $insFriends = $pdo->prepare(
            'INSERT IGNORE INTO friendships (user_a_id, user_b_id, created_at)
             SELECT
                 LEAST(?, src_friends.other_id) AS user_a_id,
                 GREATEST(?, src_friends.other_id) AS user_b_id,
                 MIN(src_friends.created_at) AS created_at
             FROM (
                 SELECT
                     CASE WHEN user_a_id = ? THEN user_b_id ELSE user_a_id END AS other_id,
                     created_at
                 FROM friendships
                 WHERE user_a_id = ? OR user_b_id = ?
             ) AS src_friends
             WHERE src_friends.other_id NOT IN (?, ?)
               AND NOT EXISTS (
                   SELECT 1
                   FROM user_blocks ub
                   WHERE (ub.blocker_user_id = ? AND ub.blocked_user_id = src_friends.other_id)
                      OR (ub.blocker_user_id = src_friends.other_id AND ub.blocked_user_id = ?)
               )
             GROUP BY src_friends.other_id'
        );
        $insFriends->execute([
            $targetId,
            $targetId,
            $sourceId,
            $sourceId,
            $sourceId,
            $sourceId,
            $targetId,
            $targetId,
            $targetId,
        ]);
        $insertedFriendships = $insFriends->rowCount();

        // Solicitudes pendientes salientes (source -> tercero) pasan a (target -> tercero)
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
                 WHERE status = 'pending' AND requester_user_id = ?
             ) AS src_req
             WHERE src_req.recipient_user_id NOT IN (?, ?)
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
        $insOutReq->execute([
            $targetId,
            $sourceId,
            $sourceId,
            $targetId,
            $targetId,
            $targetId,
            $targetId,
            $targetId,
            $targetId,
            $targetId,
        ]);
        $movedOut = $insOutReq->rowCount();

        // Solicitudes pendientes entrantes (tercero -> source) pasan a (tercero -> target)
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
                 WHERE status = 'pending' AND recipient_user_id = ?
             ) AS src_req
             WHERE src_req.requester_user_id NOT IN (?, ?)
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
        $insInReq->execute([
            $targetId,
            $sourceId,
            $sourceId,
            $targetId,
            $targetId,
            $targetId,
            $targetId,
            $targetId,
            $targetId,
            $targetId,
        ]);
        $movedIn = $insInReq->rowCount();

        // Cancelar solicitudes pendientes obsoletas con usuarios que ahora ya son amigos
        $cancelStale = $pdo->prepare(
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
        $cancelStale->execute([$targetId, $targetId]);
        $cancelledStaleRequests = $cancelStale->rowCount();

        return [
            'inserted_friendships' => $insertedFriendships,
            'moved_pending_requests' => $movedOut + $movedIn,
            'cancelled_stale_requests' => $cancelledStaleRequests,
        ];
    }

    /**
     * Elimina notificaciones no leídas `friendship_received` dirigidas a terceros que
     * referencien al `player_id` eliminado (degradación segura si no hay coincidencias).
     */
    private function cleanOrphanFriendshipNotifications(PDO $pdo, int $deletedUserId, string $deletedPlayerId): int
    {
        if ($deletedPlayerId === '') {
            return 0;
        }

        try {
            $stmt = $pdo->prepare(
                "DELETE FROM notifications
                 WHERE user_id <> :uid
                   AND type = 'friendship_received'
                   AND is_read = 0
                   AND payload_json IS NOT NULL
                   AND JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.actor_player_id')) = :player_id"
            );
            $stmt->execute([
                'uid' => $deletedUserId,
                'player_id' => $deletedPlayerId,
            ]);
            return $stmt->rowCount();
        } catch (PDOException) {
            return 0;
        }
    }

    /**
     * Si el administrador tenía abierta una sesión de jugador en este mismo navegador
     * correspondiente a la cuenta recién eliminada, limpia exclusivamente la sesión de jugador
     * sin invocar `resetSession()` para mantener intacta `$_SESSION['_smw_admin']`.
     */
    private function clearSameBrowserPlayerSession(int $deletedUserId): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        if (
            isset($_SESSION['_smw_user'])
            && is_array($_SESSION['_smw_user'])
            && (int) ($_SESSION['_smw_user']['id'] ?? 0) === $deletedUserId
        ) {
            unset($_SESSION['_smw_user']);
        }

        if (
            isset($_SESSION['_smw_last_seen_touch'])
            && is_array($_SESSION['_smw_last_seen_touch'])
            && array_key_exists($deletedUserId, $_SESSION['_smw_last_seen_touch'])
        ) {
            unset($_SESSION['_smw_last_seen_touch'][$deletedUserId]);
        }
    }
}
