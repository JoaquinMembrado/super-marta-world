<?php
declare(strict_types=1);

namespace SMW\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Security\AuthTokenService;

/**
 * Servicio dedicado a la moderación reversible de acceso (bloqueo y desbloqueo)
 * de cuentas de jugadores desde el panel `/merengue`.
 *
 * - Reutiliza el esquema existente sin migraciones SQL (`users.account_status`,
 *   `users.session_version`, `users.email_verified_at`, `auth_refresh_tokens`, `audit_logs`, `admins`).
 * - Totalmente independiente de `AdminUserManagementService` (prompt 09) y sin consultar `age` ni `birth_date`.
 * - Revoca inmediatamente sesiones y tokens persistentes al bloquear, preservando progreso y red social en BD.
 * - No envía correos electrónicos y aplica minimización estricta de PII en auditoría.
 */
final class AdminAccountModerationService
{
    private const MAX_REASON_NOTE_LENGTH = 240;
    private const HISTORY_LIMIT = 10;

    /** @var array<string, string> */
    public const SUSPEND_REASON_CODES = [
        'safety_precaution' => 'Precaución de seguridad / protección de menores',
        'inappropriate_behavior' => 'Comportamiento inapropiado o incumplimiento de normas',
        'account_compromise' => 'Sospecha de acceso no autorizado / cuenta comprometida',
        'family_guardian_request' => 'Solicitud de la familia o tutor/a',
        'temporary_pause' => 'Pausa preventiva / revisión administrativa',
        'other' => 'Otro motivo',
    ];

    /** @var array<string, string> */
    public const UNSUSPEND_REASON_CODES = [
        'review_completed' => 'Revisión completada / incidencia resuelta',
        'family_guardian_request' => 'Solicitud de la familia o tutor/a',
        'precaution_lifted' => 'Fin de pausa preventiva',
        'error_correction' => 'Bloqueo aplicado por error',
        'other' => 'Otro motivo',
    ];

    public function __construct(
        private readonly Database $database,
        private readonly AuthTokenService $authTokens,
        private readonly AuditLogger $audit,
        private readonly Config $config,
        private readonly ?AdminNotificationService $adminNotifications = null,
        private readonly ?ConnectionTelemetryService $telemetry = null
    ) {
    }

    /**
     * @return array<string, string>
     */
    public static function suspendReasonCodes(): array
    {
        return self::SUSPEND_REASON_CODES;
    }

    /**
     * @return array<string, string>
     */
    public static function unsuspendReasonCodes(): array
    {
        return self::UNSUSPEND_REASON_CODES;
    }

    public static function isValidSuspendReason(string $code): bool
    {
        return array_key_exists($code, self::SUSPEND_REASON_CODES);
    }

    public static function isValidUnsuspendReason(string $code): bool
    {
        return array_key_exists($code, self::UNSUSPEND_REASON_CODES);
    }

    public static function resolveReasonLabel(string $action, string $reasonCode): string
    {
        if ($action === 'admin_user_suspended') {
            return self::SUSPEND_REASON_CODES[$reasonCode] ?? ($reasonCode !== '' ? $reasonCode : 'Motivo no especificado');
        }
        if ($action === 'admin_user_unsuspended') {
            return self::UNSUSPEND_REASON_CODES[$reasonCode] ?? ($reasonCode !== '' ? $reasonCode : 'Motivo no especificado');
        }
        return self::SUSPEND_REASON_CODES[$reasonCode]
            ?? self::UNSUSPEND_REASON_CODES[$reasonCode]
            ?? ($reasonCode !== '' ? $reasonCode : 'Motivo no especificado');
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
     * Inspecciona el estado de moderación, sesiones activas, invitaciones vigentes
     * e historial reciente en `audit_logs` para alimentar `/merengue/users/{id}`.
     *
     * @return array<string, mixed>|null
     */
    public function getModerationContext(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $pdo = $this->database->getConnection();

        $userStmt = $pdo->prepare(
            'SELECT id, player_id, nickname, account_status, email_verified_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $userStmt->execute(['id' => $userId]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);
        $userStmt->closeCursor();

        if (!is_array($user)) {
            return null;
        }

        $accountStatus = (string) $user['account_status'];
        $emailVerifiedAt = is_string($user['email_verified_at'] ?? null) && trim($user['email_verified_at']) !== ''
            ? trim($user['email_verified_at'])
            : null;
        $isSuspended = $accountStatus === 'suspended';
        $restoreStatus = $emailVerifiedAt !== null ? 'active' : 'pending_verification';

        $activeSessionsCount = $this->countActiveSessionFamilies($pdo, $userId);
        $activeInvitationsCount = $this->countActiveInvitations($pdo, $userId);

        $isLastActiveUser = false;
        if ($accountStatus === 'active') {
            $activeCountStmt = $pdo->query("SELECT COUNT(*) FROM users WHERE account_status = 'active'");
            $activeTotal = $activeCountStmt !== false ? (int) $activeCountStmt->fetchColumn() : 0;
            if ($activeCountStmt !== false) {
                $activeCountStmt->closeCursor();
            }
            $isLastActiveUser = $activeTotal <= 1;
        }

        $history = $this->fetchModerationHistory($pdo, $userId, self::HISTORY_LIMIT);

        $currentSuspension = null;
        if ($isSuspended) {
            $currentSuspension = $this->fetchLatestSuspensionEvent($pdo, $userId);
        }

        return [
            'user_id' => (int) $user['id'],
            'player_id' => (string) $user['player_id'],
            'nickname' => (string) $user['nickname'],
            'account_status' => $accountStatus,
            'email_verified_at' => $emailVerifiedAt,
            'is_suspended' => $isSuspended,
            'restore_status' => $restoreStatus,
            'active_sessions_count' => $activeSessionsCount,
            'active_invitations_count' => $activeInvitationsCount,
            'is_last_active_user' => $isLastActiveUser,
            'current_suspension' => $currentSuspension,
            'history' => $history,
        ];
    }

    /**
     * Bloquea (suspende) de forma reversible una cuenta de jugador en una única transacción atómica,
     * incrementando `session_version` y revocando todos sus refresh tokens activos.
     *
     * @return array{ok: bool, error?: string, error_code?: string, result?: array<string, mixed>}
     */
    public function suspendUser(
        int $userId,
        int $adminId,
        string $reasonCode,
        string $reasonNote = '',
        ?string $ipAddress = null
    ): array {
        if ($userId <= 0) {
            return [
                'ok' => false,
                'error_code' => 'NOT_FOUND',
                'error' => 'La cuenta seleccionada no existe.',
            ];
        }

        if (!self::isValidSuspendReason($reasonCode)) {
            return [
                'ok' => false,
                'error_code' => 'INVALID_REASON',
                'error' => 'Debes seleccionar un motivo válido para bloquear la cuenta.',
            ];
        }

        $cleanNote = self::sanitizeReasonNote($reasonNote);
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $lockStmt = $pdo->prepare(
                'SELECT id, player_id, nickname, account_status, email_verified_at, session_version
                 FROM users
                 WHERE id = :id
                 FOR UPDATE'
            );
            $lockStmt->execute(['id' => $userId]);
            $user = $lockStmt->fetch(PDO::FETCH_ASSOC);
            $lockStmt->closeCursor();

            if (!is_array($user)) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'NOT_FOUND',
                    'error' => 'La cuenta seleccionada no existe en la base de datos.',
                ];
            }

            $previousStatus = (string) $user['account_status'];
            if ($previousStatus === 'suspended') {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'ALREADY_SUSPENDED',
                    'error' => 'Esta cuenta ya se encontraba bloqueada.',
                    'result' => [
                        'user_id' => $userId,
                        'player_id' => (string) $user['player_id'],
                        'nickname' => (string) $user['nickname'],
                        'account_status' => 'suspended',
                    ],
                ];
            }

            $revokedActiveSessions = $this->countActiveSessionFamilies($pdo, $userId);
            $newSessionVersion = (int) ($user['session_version'] ?? 1) + 1;

            $updStmt = $pdo->prepare(
                "UPDATE users
                 SET account_status = 'suspended',
                     session_version = session_version + 1,
                     updated_at = UTC_TIMESTAMP()
                 WHERE id = :id"
            );
            $updStmt->execute(['id' => $userId]);

            $this->authTokens->revokeAllUserTokens($userId, 'admin_account_suspended', $pdo);
            if ($this->telemetry !== null) {
                try {
                    $this->telemetry->closeAllUserConnections($userId, 'revoked', $pdo);
                } catch (\Throwable) {
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        // Limpieza segura de sesión local en el mismo navegador sin llamar a resetSession(),
        // preservando intacta $_SESSION['_smw_admin'].
        $this->clearSameBrowserPlayerSession($userId);

        // Auditoría administrativa con minimización estricta de PII
        $auditMeta = [
            'user_id' => $userId,
            'player_id' => (string) $user['player_id'],
            'previous_status' => $previousStatus,
            'new_status' => 'suspended',
            'reason_code' => $reasonCode,
            'revoked_active_sessions' => $revokedActiveSessions,
            'new_session_version' => $newSessionVersion,
        ];
        if ($cleanNote !== '') {
            $auditMeta['reason_note'] = $cleanNote;
        }

        $this->audit->logAdmin(
            $adminId,
            'admin_user_suspended',
            'user',
            (string) $userId,
            $auditMeta,
            $ipAddress
        );

        $reasonLabel = self::resolveReasonLabel('admin_user_suspended', $reasonCode);
        $this->adminNotifications?->notifyAdminAccountSuspended(
            $userId,
            (string) $user['nickname'],
            (string) $user['player_id'],
            $reasonLabel
        );

        return [
            'ok' => true,
            'result' => [
                'user_id' => $userId,
                'player_id' => (string) $user['player_id'],
                'nickname' => (string) $user['nickname'],
                'previous_status' => $previousStatus,
                'new_status' => 'suspended',
                'reason_code' => $reasonCode,
                'reason_label' => $reasonLabel,
                'reason_note' => $cleanNote,
                'revoked_active_sessions' => $revokedActiveSessions,
                'new_session_version' => $newSessionVersion,
            ],
        ];
    }

    /**
     * Desbloquea una cuenta previamente suspendida, restaurando `active` si el correo
     * está verificado o `pending_verification` en caso contrario (nunca omite la verificación).
     *
     * @return array{ok: bool, error?: string, error_code?: string, result?: array<string, mixed>}
     */
    public function unsuspendUser(
        int $userId,
        int $adminId,
        string $reasonCode,
        string $reasonNote = '',
        ?string $ipAddress = null
    ): array {
        if ($userId <= 0) {
            return [
                'ok' => false,
                'error_code' => 'NOT_FOUND',
                'error' => 'La cuenta seleccionada no existe.',
            ];
        }

        if (!self::isValidUnsuspendReason($reasonCode)) {
            return [
                'ok' => false,
                'error_code' => 'INVALID_REASON',
                'error' => 'Debes seleccionar un motivo válido para desbloquear la cuenta.',
            ];
        }

        $cleanNote = self::sanitizeReasonNote($reasonNote);
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $lockStmt = $pdo->prepare(
                'SELECT id, player_id, nickname, account_status, email_verified_at
                 FROM users
                 WHERE id = :id
                 FOR UPDATE'
            );
            $lockStmt->execute(['id' => $userId]);
            $user = $lockStmt->fetch(PDO::FETCH_ASSOC);
            $lockStmt->closeCursor();

            if (!is_array($user)) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'NOT_FOUND',
                    'error' => 'La cuenta seleccionada no existe en la base de datos.',
                ];
            }

            $currentStatus = (string) $user['account_status'];
            if ($currentStatus !== 'suspended') {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'NOT_SUSPENDED',
                    'error' => 'Esta cuenta no se encuentra bloqueada actualmente.',
                    'result' => [
                        'user_id' => $userId,
                        'player_id' => (string) $user['player_id'],
                        'nickname' => (string) $user['nickname'],
                        'account_status' => $currentStatus,
                    ],
                ];
            }

            // Regla estricta: nunca activar sin verificación previa de correo
            $emailVerified = $user['email_verified_at'] !== null && trim((string) $user['email_verified_at']) !== '';
            $restoredStatus = $emailVerified ? 'active' : 'pending_verification';

            $updStmt = $pdo->prepare(
                'UPDATE users
                 SET account_status = :status,
                     updated_at = UTC_TIMESTAMP()
                 WHERE id = :id'
            );
            $updStmt->execute([
                'status' => $restoredStatus,
                'id' => $userId,
            ]);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        // Auditoría administrativa con minimización estricta de PII
        $auditMeta = [
            'user_id' => $userId,
            'player_id' => (string) $user['player_id'],
            'previous_status' => 'suspended',
            'new_status' => $restoredStatus,
            'reason_code' => $reasonCode,
            'email_verified' => $emailVerified,
        ];
        if ($cleanNote !== '') {
            $auditMeta['reason_note'] = $cleanNote;
        }

        $this->audit->logAdmin(
            $adminId,
            'admin_user_unsuspended',
            'user',
            (string) $userId,
            $auditMeta,
            $ipAddress
        );

        $this->adminNotifications?->notifyAdminAccountUnsuspended(
            $userId,
            (string) $user['nickname'],
            (string) $user['player_id'],
            $restoredStatus
        );

        return [
            'ok' => true,
            'result' => [
                'user_id' => $userId,
                'player_id' => (string) $user['player_id'],
                'nickname' => (string) $user['nickname'],
                'previous_status' => 'suspended',
                'new_status' => $restoredStatus,
                'email_verified' => $emailVerified,
                'reason_code' => $reasonCode,
                'reason_label' => self::resolveReasonLabel('admin_user_unsuspended', $reasonCode),
                'reason_note' => $cleanNote,
            ],
        ];
    }

    private function countActiveSessionFamilies(PDO $pdo, int $userId): int
    {
        try {
            $stmt = $pdo->prepare(
                'SELECT COUNT(DISTINCT family_id)
                 FROM auth_refresh_tokens
                 WHERE user_id = :uid
                   AND revoked_at IS NULL
                   AND rotated_at IS NULL
                   AND expires_at > UTC_TIMESTAMP()'
            );
            $stmt->execute(['uid' => $userId]);
            $count = (int) $stmt->fetchColumn();
            $stmt->closeCursor();
            return max(0, $count);
        } catch (PDOException) {
            // Degradación controlada si la tabla auth_refresh_tokens aún no existe
            return 0;
        }
    }

    private function countActiveInvitations(PDO $pdo, int $userId): int
    {
        try {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM invitations
                 WHERE inviter_user_id = :uid
                   AND status = 'active'
                   AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())"
            );
            $stmt->execute(['uid' => $userId]);
            $count = (int) $stmt->fetchColumn();
            $stmt->closeCursor();
            return max(0, $count);
        } catch (PDOException) {
            return 0;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchLatestSuspensionEvent(PDO $pdo, int $userId): ?array
    {
        $rows = $this->queryModerationAuditRows($pdo, $userId, ['admin_user_suspended'], 1);
        return $rows[0] ?? null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchModerationHistory(PDO $pdo, int $userId, int $limit): array
    {
        return $this->queryModerationAuditRows(
            $pdo,
            $userId,
            ['admin_user_suspended', 'admin_user_unsuspended'],
            $limit
        );
    }

    /**
     * Consulta segura del historial de moderación en `audit_logs` con `LEFT JOIN admins`.
     * Incluye degradación controlada si `actor_admin_id` aún no existiera en un entorno parcial.
     *
     * @param array<int, string> $actions
     * @return array<int, array<string, mixed>>
     */
    private function queryModerationAuditRows(PDO $pdo, int $userId, array $actions, int $limit): array
    {
        if ($actions === []) {
            return [];
        }

        $safeLimit = max(1, min(50, $limit));
        $placeholders = [];
        $bindings = ['tid' => (string) $userId];
        foreach (array_values($actions) as $idx => $act) {
            $key = 'act_' . $idx;
            $placeholders[] = ':' . $key;
            $bindings[$key] = $act;
        }
        $inSql = implode(', ', $placeholders);

        $rawRows = [];
        try {
            $stmt = $pdo->prepare(
                "SELECT al.id, al.action, al.actor_admin_id, al.metadata_json, al.created_at,
                        a.display_name AS admin_display_name
                 FROM audit_logs al
                 LEFT JOIN admins a ON a.id = al.actor_admin_id
                 WHERE al.target_type = 'user'
                   AND al.target_id = :tid
                   AND al.action IN ({$inSql})
                 ORDER BY al.id DESC
                 LIMIT {$safeLimit}"
            );
            $stmt->execute($bindings);
            $rawRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
        } catch (PDOException) {
            try {
                $stmt = $pdo->prepare(
                    "SELECT al.id, al.action, NULL AS actor_admin_id, al.metadata_json, al.created_at,
                            NULL AS admin_display_name
                     FROM audit_logs al
                     WHERE al.target_type = 'user'
                       AND al.target_id = :tid
                       AND al.action IN ({$inSql})
                     ORDER BY al.id DESC
                     LIMIT {$safeLimit}"
                );
                $stmt->execute($bindings);
                $rawRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $stmt->closeCursor();
            } catch (PDOException) {
                return [];
            }
        }

        $items = [];
        foreach ($rawRows as $row) {
            $action = (string) ($row['action'] ?? '');
            $meta = $this->decodeMetadataJson($row['metadata_json'] ?? null);

            $reasonCode = is_string($meta['reason_code'] ?? null) ? trim((string) $meta['reason_code']) : '';
            $reasonNote = is_string($meta['reason_note'] ?? null) ? self::sanitizeReasonNote((string) $meta['reason_note']) : '';
            $previousStatus = is_string($meta['previous_status'] ?? null) ? (string) $meta['previous_status'] : null;
            $newStatus = is_string($meta['new_status'] ?? null) ? (string) $meta['new_status'] : null;

            $adminName = is_string($row['admin_display_name'] ?? null) && trim((string) $row['admin_display_name']) !== ''
                ? trim((string) $row['admin_display_name'])
                : ($row['actor_admin_id'] !== null ? ('Admin #' . (int) $row['actor_admin_id']) : 'Administrador');

            $createdAt = is_string($row['created_at'] ?? null) ? (string) $row['created_at'] : null;

            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'action' => $action,
                'is_suspend' => $action === 'admin_user_suspended',
                'action_label' => $action === 'admin_user_suspended' ? 'Bloqueada' : 'Desbloqueada',
                'reason_code' => $reasonCode,
                'reason_label' => self::resolveReasonLabel($action, $reasonCode),
                'reason_note' => $reasonNote,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'revoked_active_sessions' => isset($meta['revoked_active_sessions']) ? (int) $meta['revoked_active_sessions'] : null,
                'admin_display_name' => $adminName,
                'created_at' => $createdAt,
                'created_at_formatted' => $this->formatDateTime($createdAt),
            ];
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeMetadataJson(mixed $raw): array
    {
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function formatDateTime(?string $utcDateTime): string
    {
        if ($utcDateTime === null || trim($utcDateTime) === '') {
            return '—';
        }
        try {
            $tzName = (string) $this->config->get('app.timezone', 'Europe/Madrid');
            if ($tzName === '') {
                $tzName = 'Europe/Madrid';
            }
            $dt = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
            return $dt->setTimezone(new DateTimeZone($tzName))->format('d/m/Y H:i');
        } catch (\Throwable) {
            return $utcDateTime;
        }
    }

    /**
     * Si el administrador tenía abierta una sesión de jugador en este mismo navegador
     * correspondiente a la cuenta bloqueada, limpia únicamente `$_SESSION['_smw_user']`
     * y `$_SESSION['_smw_last_seen_touch'][$userId]` sin llamar a `resetSession()`,
     * preservando intacta `$_SESSION['_smw_admin']`.
     */
    private function clearSameBrowserPlayerSession(int $suspendedUserId): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        if (
            isset($_SESSION['_smw_user'])
            && is_array($_SESSION['_smw_user'])
            && (int) ($_SESSION['_smw_user']['id'] ?? 0) === $suspendedUserId
        ) {
            unset($_SESSION['_smw_user']);
            unset($_SESSION['_smw_conn_token']);
        }

        if (
            isset($_SESSION['_smw_last_seen_touch'])
            && is_array($_SESSION['_smw_last_seen_touch'])
            && array_key_exists($suspendedUserId, $_SESSION['_smw_last_seen_touch'])
        ) {
            unset($_SESSION['_smw_last_seen_touch'][$suspendedUserId]);
        }

        if (
            isset($_SESSION['_smw_conn_touch'])
            && is_array($_SESSION['_smw_conn_touch'])
            && array_key_exists($suspendedUserId, $_SESSION['_smw_conn_touch'])
        ) {
            unset($_SESSION['_smw_conn_touch'][$suspendedUserId]);
        }
    }
}
