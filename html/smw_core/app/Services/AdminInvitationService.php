<?php
declare(strict_types=1);

namespace SMW\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use SMW\Core\Config;
use SMW\Core\Database;

/**
 * Servicio de gestión administrativa de invitaciones para el panel `/merengue/invitations`.
 * - Sincroniza estados caducados/agotados al consultar (sin necesidad de Cron).
 * - Proporciona KPIs globales, listado paginado y filtrable sin N+1, y detalle de usos.
 * - Permite revocar invitaciones activas con auditoría administrativa sin PII y sin avisos al menor.
 */
final class AdminInvitationService
{
    private const ALLOWED_STATUSES = ['all', 'active', 'exhausted', 'expired', 'revoked'];
    private const ALLOWED_PER_PAGE = [10, 25, 50, 100];

    public function __construct(
        private readonly Database $database,
        private readonly Config $config,
        private readonly InvitationService $invitations,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @return array<string, array{label: string, badge: string}>
     */
    public static function statusMetaMap(): array
    {
        return [
            'active' => ['label' => 'Activa', 'badge' => 'adm-badge-success'],
            'exhausted' => ['label' => 'Agotada', 'badge' => 'adm-badge-neutral'],
            'expired' => ['label' => 'Caducada', 'badge' => 'adm-badge-warning'],
            'revoked' => ['label' => 'Revocada', 'badge' => 'adm-badge-danger'],
        ];
    }

    public function syncStaleStatuses(): void
    {
        $pdo = $this->database->getConnection();
        $nowUtc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $updExpired = $pdo->prepare(
            "UPDATE invitations
             SET status = 'expired'
             WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at <= :now_utc"
        );
        $updExpired->execute(['now_utc' => $nowUtc]);

        $pdo->exec(
            "UPDATE invitations
             SET status = 'exhausted'
             WHERE status = 'active' AND usage_count >= max_uses"
        );
    }

    /**
     * @return array{
     *     total: int,
     *     active_count: int,
     *     exhausted_count: int,
     *     expired_count: int,
     *     revoked_count: int,
     *     total_uses: int
     * }
     */
    public function getKpis(): array
    {
        $pdo = $this->database->getConnection();
        $stmt = $pdo->query(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
                SUM(CASE WHEN status = 'exhausted' THEN 1 ELSE 0 END) AS exhausted_count,
                SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) AS expired_count,
                SUM(CASE WHEN status = 'revoked' THEN 1 ELSE 0 END) AS revoked_count,
                (SELECT COUNT(*) FROM invitation_uses) AS total_uses
             FROM invitations"
        );
        $row = $stmt !== false ? ($stmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'active_count' => (int) ($row['active_count'] ?? 0),
            'exhausted_count' => (int) ($row['exhausted_count'] ?? 0),
            'expired_count' => (int) ($row['expired_count'] ?? 0),
            'revoked_count' => (int) ($row['revoked_count'] ?? 0),
            'total_uses' => (int) ($row['total_uses'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     filters: array{q: string, status: string, creator_id: string, per_page: string},
     *     creator_filter: ?array{id: int, nickname: string, player_id: string},
     *     pagination: array{page: int, per_page: int, total_items: int, total_pages: int}
     * }
     */
    public function listInvitations(array $params): array
    {
        $pdo = $this->database->getConnection();

        $search = trim((string) ($params['q'] ?? ''));
        if (mb_strlen($search, 'UTF-8') > 80) {
            $search = mb_substr($search, 0, 80, 'UTF-8');
        }

        $status = (string) ($params['status'] ?? 'all');
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            $status = 'all';
        }

        $rawCreatorId = trim((string) ($params['creator_id'] ?? ''));
        $creatorId = ctype_digit($rawCreatorId) && (int) $rawCreatorId > 0 ? (int) $rawCreatorId : 0;

        $perPage = (int) ($params['per_page'] ?? 25);
        if (!in_array($perPage, self::ALLOWED_PER_PAGE, true)) {
            $perPage = 25;
        }

        $page = max(1, (int) ($params['page'] ?? 1));

        $where = [];
        $bindings = [];

        if ($status !== 'all') {
            $where[] = 'i.status = :status';
            $bindings['status'] = $status;
        }

        if ($creatorId > 0) {
            $where[] = 'i.inviter_user_id = :creator_id';
            $bindings['creator_id'] = $creatorId;
        }

        if ($search !== '') {
            $like = '%' . $this->escapeLike($search) . '%';
            $where[] = "(i.code_display LIKE :q_code ESCAPE '\\\\'
                         OR u.nickname LIKE :q_nick ESCAPE '\\\\'
                         OR u.player_id LIKE :q_pid ESCAPE '\\\\')";
            $bindings['q_code'] = $like;
            $bindings['q_nick'] = $like;
            $bindings['q_pid'] = $like;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM invitations i
             INNER JOIN users u ON u.id = i.inviter_user_id
             {$whereSql}"
        );
        $countStmt->execute($bindings);
        $totalItems = (int) $countStmt->fetchColumn();
        $countStmt->closeCursor();

        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $creatorFilter = null;
        if ($creatorId > 0) {
            $cStmt = $pdo->prepare('SELECT id, nickname, player_id FROM users WHERE id = :id LIMIT 1');
            $cStmt->execute(['id' => $creatorId]);
            $cRow = $cStmt->fetch(PDO::FETCH_ASSOC);
            $cStmt->closeCursor();
            if (is_array($cRow)) {
                $creatorFilter = [
                    'id' => (int) $cRow['id'],
                    'nickname' => (string) $cRow['nickname'],
                    'player_id' => (string) $cRow['player_id'],
                ];
            }
        }

        $listSql = "SELECT i.id, i.code_display, i.inviter_user_id, i.max_uses, i.usage_count,
                           i.expires_at, i.status, i.created_at, i.revoked_at,
                           u.nickname AS creator_nickname,
                           u.player_id AS creator_player_id,
                           u.account_status AS creator_account_status
                    FROM invitations i
                    INNER JOIN users u ON u.id = i.inviter_user_id
                    {$whereSql}
                    ORDER BY i.created_at DESC, i.id DESC
                    LIMIT :lim OFFSET :off";

        $listStmt = $pdo->prepare($listSql);
        foreach ($bindings as $k => $v) {
            if ($k === 'creator_id') {
                $listStmt->bindValue($k, (int) $v, PDO::PARAM_INT);
            } else {
                $listStmt->bindValue($k, (string) $v, PDO::PARAM_STR);
            }
        }
        $listStmt->bindValue('lim', $perPage, PDO::PARAM_INT);
        $listStmt->bindValue('off', $offset, PDO::PARAM_INT);
        $listStmt->execute();
        $rows = $listStmt->fetchAll(PDO::FETCH_ASSOC);
        $listStmt->closeCursor();

        $invitationIds = [];
        foreach ($rows as $row) {
            $invitationIds[] = (int) $row['id'];
        }

        $usesByInvitation = $this->fetchUsesByInvitationIds($pdo, $invitationIds);
        $statusMap = self::statusMetaMap();

        $items = [];
        foreach ($rows as $row) {
            $invId = (int) $row['id'];
            $invStatus = (string) $row['status'];
            $codeDisplay = (string) $row['code_display'];
            $maxUses = (int) $row['max_uses'];
            $usageCount = (int) $row['usage_count'];
            $creatorStatus = (string) ($row['creator_account_status'] ?? 'active');

            $items[] = [
                'id' => $invId,
                'code_display' => $codeDisplay,
                'invite_url' => $this->invitations->buildInviteUrl($codeDisplay),
                'status' => $invStatus,
                'status_meta' => $statusMap[$invStatus] ?? ['label' => $invStatus, 'badge' => 'adm-badge-neutral'],
                'is_active' => $invStatus === 'active',
                'max_uses' => $maxUses,
                'usage_count' => $usageCount,
                'remaining_uses' => max(0, $maxUses - $usageCount),
                'created_at' => (string) $row['created_at'],
                'created_at_formatted' => $this->formatDateTime((string) $row['created_at']),
                'expires_at' => is_string($row['expires_at'] ?? null) ? (string) $row['expires_at'] : null,
                'expires_at_formatted' => $row['expires_at'] !== null
                    ? $this->formatDateTime((string) $row['expires_at'])
                    : 'Sin caducidad',
                'revoked_at' => is_string($row['revoked_at'] ?? null) ? (string) $row['revoked_at'] : null,
                'revoked_at_formatted' => $row['revoked_at'] !== null
                    ? $this->formatDateTime((string) $row['revoked_at'])
                    : null,
                'creator_id' => (int) $row['inviter_user_id'],
                'creator_nickname' => (string) $row['creator_nickname'],
                'creator_player_id' => (string) $row['creator_player_id'],
                'creator_account_status' => $creatorStatus,
                'is_creator_suspended' => $creatorStatus === 'suspended',
                'uses' => $usesByInvitation[$invId] ?? [],
            ];
        }

        return [
            'items' => $items,
            'filters' => [
                'q' => $search,
                'status' => $status,
                'creator_id' => $creatorId > 0 ? (string) $creatorId : '',
                'per_page' => (string) $perPage,
            ],
            'creator_filter' => $creatorFilter,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total_items' => $totalItems,
                'total_pages' => $totalPages,
            ],
        ];
    }

    /**
     * Revoca una invitación activa por acción del administrador (silenciosa para el jugador).
     *
     * @return array{ok: bool, error_code?: string, error?: string, code_display?: string}
     */
    public function revokeByAdmin(int $invitationId, int $adminId, ?string $ipAddress = null): array
    {
        if ($invitationId <= 0) {
            return [
                'ok' => false,
                'error_code' => 'INVALID_ID',
                'error' => 'El identificador de invitación no es válido.',
            ];
        }

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT i.id, i.code_display, i.inviter_user_id, i.status, i.usage_count, i.max_uses, i.expires_at,
                        u.player_id AS creator_player_id
                 FROM invitations i
                 INNER JOIN users u ON u.id = i.inviter_user_id
                 WHERE i.id = :id
                 FOR UPDATE'
            );
            $stmt->execute(['id' => $invitationId]);
            $inv = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if (!is_array($inv)) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'NOT_FOUND',
                    'error' => 'No se ha encontrado la invitación indicada.',
                ];
            }

            $codeDisplay = (string) $inv['code_display'];
            $status = (string) $inv['status'];
            $usageCount = (int) $inv['usage_count'];
            $maxUses = (int) $inv['max_uses'];

            if ($status === 'revoked') {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'ALREADY_REVOKED',
                    'error' => "La invitación {$codeDisplay} ya estaba revocada.",
                ];
            }

            if ($status === 'exhausted' || $usageCount >= $maxUses) {
                if ($status === 'active') {
                    $pdo->prepare("UPDATE invitations SET status = 'exhausted' WHERE id = :id")
                        ->execute(['id' => $invitationId]);
                    $pdo->commit();
                } else {
                    $pdo->rollBack();
                }
                return [
                    'ok' => false,
                    'error_code' => 'NOT_ACTIVE',
                    'error' => "La invitación {$codeDisplay} ya agotó sus usos y no necesita revocarse.",
                ];
            }

            if ($status === 'expired') {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'NOT_ACTIVE',
                    'error' => "La invitación {$codeDisplay} ya ha caducado.",
                ];
            }

            if ($inv['expires_at'] !== null) {
                $nowUtc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
                if ((string) $inv['expires_at'] <= $nowUtc) {
                    $pdo->prepare("UPDATE invitations SET status = 'expired' WHERE id = :id")
                        ->execute(['id' => $invitationId]);
                    $pdo->commit();
                    return [
                        'ok' => false,
                        'error_code' => 'NOT_ACTIVE',
                        'error' => "La invitación {$codeDisplay} ya ha caducado.",
                    ];
                }
            }

            $upd = $pdo->prepare(
                "UPDATE invitations
                 SET status = 'revoked', revoked_at = UTC_TIMESTAMP()
                 WHERE id = :id"
            );
            $upd->execute(['id' => $invitationId]);

            $pdo->commit();

            $this->audit->logAdmin($adminId, 'admin_invitation_revoked', 'invitation', (string) $invitationId, [
                'code_display' => $codeDisplay,
                'creator_user_id' => (int) $inv['inviter_user_id'],
                'creator_player_id' => (string) $inv['creator_player_id'],
                'usage_count' => $usageCount,
                'max_uses' => $maxUses,
            ], $ipAddress);

            return [
                'ok' => true,
                'code_display' => $codeDisplay,
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<int, int> $invitationIds
     * @return array<int, array<int, array{user_id: int, nickname: string, player_id: string, account_status: string, used_at_formatted: string}>>
     */
    private function fetchUsesByInvitationIds(PDO $pdo, array $invitationIds): array
    {
        if ($invitationIds === []) {
            return [];
        }

        $placeholders = [];
        $bindings = [];
        foreach (array_values($invitationIds) as $idx => $invId) {
            $key = 'inv_' . $idx;
            $placeholders[] = ':' . $key;
            $bindings[$key] = $invId;
        }

        $sql = 'SELECT iu.invitation_id, iu.invited_user_id, iu.used_at,
                       u.nickname, u.player_id, u.account_status
                FROM invitation_uses iu
                INNER JOIN users u ON u.id = iu.invited_user_id
                WHERE iu.invitation_id IN (' . implode(', ', $placeholders) . ')
                ORDER BY iu.used_at DESC, iu.id DESC';

        $stmt = $pdo->prepare($sql);
        foreach ($bindings as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        $grouped = [];
        foreach ($rows as $row) {
            $invId = (int) $row['invitation_id'];
            $grouped[$invId][] = [
                'user_id' => (int) $row['invited_user_id'],
                'nickname' => (string) $row['nickname'],
                'player_id' => (string) $row['player_id'],
                'account_status' => (string) ($row['account_status'] ?? 'active'),
                'used_at_formatted' => $this->formatDateTime((string) $row['used_at']),
            ];
        }

        return $grouped;
    }

    private function formatDateTime(?string $utcDateTime): string
    {
        if ($utcDateTime === null || trim($utcDateTime) === '') {
            return '—';
        }
        try {
            $tzName = trim((string) $this->config->get('app.timezone', 'Europe/Madrid'));
            $tz = new DateTimeZone($tzName !== '' ? $tzName : 'Europe/Madrid');
            $dt = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
            return $dt->setTimezone($tz)->format('d/m/Y H:i');
        } catch (\Throwable) {
            return $utcDateTime;
        }
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
