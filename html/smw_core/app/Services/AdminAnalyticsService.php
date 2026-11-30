<?php
declare(strict_types=1);

namespace SMW\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Validators\BirthDateValidator;

/**
 * Servicio de analítica integral para el panel `/merengue`:
 * - KPIs globales de plataforma
 * - Listado maestro paginado, filtrable y ordenable sin N+1 ni productos cartesianos
 * - Ficha detallada del jugador (actividad diaria, desglose por misión/fase y progreso)
 * - Construcción de grafos de invitaciones (linaje / árbol global) y amistades (red social)
 */
final class AdminAnalyticsService
{
    private const MAX_GRAPH_DEPTH = 50;

    private ?bool $connectionsTableReady = null;
    private ?bool $userDeviceColumnsReady = null;

    public function __construct(
        private readonly Database $database,
        private readonly Config $config,
        private readonly ProfileService $profileService,
        private readonly WorldService $worldService
    ) {
    }

    public function isConnectionsSchemaReady(): bool
    {
        try {
            return $this->hasConnectionsTable($this->database->getConnection());
        } catch (\Throwable) {
            return false;
        }
    }

    public function formatConnectionDuration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0 min';
        }
        if ($seconds < 60) {
            return '< 1 min';
        }
        $totalMinutes = (int) floor($seconds / 60);
        $hours = (int) floor($totalMinutes / 60);
        $minutes = $totalMinutes % 60;

        if ($hours <= 0) {
            return $minutes . ' min';
        }
        if ($minutes === 0) {
            return $hours . ' h';
        }
        return $hours . ' h ' . $minutes . ' min';
    }

    public function formatTimeOnly(?string $utcDateTime): string
    {
        if ($utcDateTime === null || trim($utcDateTime) === '') {
            return '—';
        }
        try {
            $dt = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
            return $dt->setTimezone($this->displayTimezone())->format('H:i');
        } catch (\Throwable) {
            return $utcDateTime;
        }
    }

    public function displayTimezone(): DateTimeZone
    {
        $tzName = (string) $this->config->get('app.timezone', 'Europe/Madrid');
        if ($tzName === '') {
            $tzName = 'Europe/Madrid';
        }
        return new DateTimeZone($tzName);
    }

    public function formatDuration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0 min';
        }
        if ($seconds < 60) {
            return $seconds . ' s';
        }
        $totalMinutes = (int) floor($seconds / 60);
        $hours = (int) floor($totalMinutes / 60);
        $minutes = $totalMinutes % 60;

        if ($hours <= 0) {
            return $minutes . ' min';
        }
        if ($minutes === 0) {
            return $hours . ' h';
        }
        return $hours . ' h ' . $minutes . ' min';
    }

    public function formatDateTime(?string $utcDateTime): string
    {
        if ($utcDateTime === null || trim($utcDateTime) === '') {
            return '—';
        }
        try {
            $dt = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
            return $dt->setTimezone($this->displayTimezone())->format('d/m/Y H:i');
        } catch (\Throwable) {
            return $utcDateTime;
        }
    }

    public function formatDateOnly(?string $utcDateTime): string
    {
        if ($utcDateTime === null || trim($utcDateTime) === '') {
            return '—';
        }
        try {
            $dt = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
            return $dt->setTimezone($this->displayTimezone())->format('d/m/Y');
        } catch (\Throwable) {
            return $utcDateTime;
        }
    }

    public function formatRelativeTime(?string $utcDateTime): string
    {
        if ($utcDateTime === null || trim($utcDateTime) === '') {
            return 'Nunca conectado';
        }
        try {
            $utc = new DateTimeZone('UTC');
            $dt = new DateTimeImmutable($utcDateTime, $utc);
            $now = new DateTimeImmutable('now', $utc);
            $diff = $now->getTimestamp() - $dt->getTimestamp();

            if ($diff < 60) {
                return 'Ahora mismo';
            }
            if ($diff < 3600) {
                $mins = (int) floor($diff / 60);
                return "Hace {$mins} min";
            }
            if ($diff < 86400) {
                $hours = (int) floor($diff / 3600);
                return "Hace {$hours} h";
            }
            $days = (int) floor($diff / 86400);
            if ($days === 1) {
                return 'Hace 1 día';
            }
            if ($days < 30) {
                return "Hace {$days} días";
            }
            $months = (int) floor($days / 30);
            if ($months === 1) {
                return 'Hace 1 mes';
            }
            if ($months < 12) {
                return "Hace {$months} meses";
            }
            $years = (int) floor($days / 365);
            return $years === 1 ? 'Hace 1 año' : "Hace {$years} años";
        } catch (\Throwable) {
            return '—';
        }
    }

    /**
     * KPIs globales para la cabecera del panel `/merengue`.
     *
     * @return array<string, mixed>
     */
    public function getGlobalKpis(): array
    {
        $pdo = $this->database->getConnection();

        $uStmt = $pdo->query(
            "SELECT
                COUNT(*) AS total_users,
                SUM(CASE WHEN account_status = 'active' THEN 1 ELSE 0 END) AS active_users,
                SUM(CASE WHEN account_status = 'pending_verification' THEN 1 ELSE 0 END) AS pending_users,
                SUM(CASE WHEN account_status = 'suspended' THEN 1 ELSE 0 END) AS suspended_users,
                SUM(CASE WHEN COALESCE(last_seen_at, last_login_at) >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR) THEN 1 ELSE 0 END) AS connected_24h,
                SUM(CASE WHEN COALESCE(last_seen_at, last_login_at) >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS connected_7d,
                COALESCE(SUM(total_play_seconds), 0) AS total_play_seconds
             FROM users"
        );
        $uRow = $uStmt !== false ? ($uStmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];

        $since7d = (new DateTimeImmutable('now', $this->displayTimezone()))
            ->modify('-6 days')
            ->format('Y-m-d');
        $d7Stmt = $pdo->prepare(
            'SELECT COALESCE(SUM(active_seconds), 0) FROM user_playtime_daily WHERE play_date >= :since'
        );
        $d7Stmt->execute(['since' => $since7d]);
        $playSeconds7d = (int) $d7Stmt->fetchColumn();
        $d7Stmt->closeCursor();

        $totals = $this->getPublishedContentTotals($pdo);
        $totalPublishedMissions = $totals['missions'];
        $totalActivePhases = $totals['phases'];

        $progStmt = $pdo->query(
            "SELECT
                (SELECT COUNT(*)
                 FROM user_mission_progress ump
                 INNER JOIN missions m ON m.id = ump.mission_id AND m.status = 'published'
                 WHERE ump.status = 'completed') AS completed_missions_total,
                (SELECT COUNT(*)
                 FROM user_phase_progress upp
                 INNER JOIN mission_phases mp ON mp.id = upp.phase_id AND mp.status = 'active'
                 INNER JOIN missions m ON m.id = mp.mission_id AND m.status = 'published'
                 WHERE upp.status = 'completed') AS completed_phases_total,
                (SELECT COUNT(*) FROM invitations) AS invitations_created,
                (SELECT COUNT(*) FROM invitation_uses) AS invitations_used,
                (SELECT COUNT(*) FROM friendships) AS active_friendships,
                (SELECT COUNT(*) FROM friendship_requests WHERE status = 'pending') AS pending_friend_requests,
                (SELECT COUNT(*) FROM user_blocks) AS active_blocks"
        );
        $pRow = $progStmt !== false ? ($progStmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];

        $totalUsers = (int) ($uRow['total_users'] ?? 0);
        $completedPhasesTotal = (int) ($pRow['completed_phases_total'] ?? 0);
        $completedMissionsTotal = (int) ($pRow['completed_missions_total'] ?? 0);

        $avgProgressPercent = 0.0;
        if ($totalUsers > 0 && $totalActivePhases > 0) {
            $avgProgressPercent = round(($completedPhasesTotal / ($totalUsers * $totalActivePhases)) * 100, 1);
        } elseif ($totalUsers > 0 && $totalPublishedMissions > 0) {
            $avgProgressPercent = round(($completedMissionsTotal / ($totalUsers * $totalPublishedMissions)) * 100, 1);
        }

        $totalPlaySeconds = (int) ($uRow['total_play_seconds'] ?? 0);

        return [
            'total_users' => $totalUsers,
            'active_users' => (int) ($uRow['active_users'] ?? 0),
            'pending_users' => (int) ($uRow['pending_users'] ?? 0),
            'suspended_users' => (int) ($uRow['suspended_users'] ?? 0),
            'connected_24h' => (int) ($uRow['connected_24h'] ?? 0),
            'connected_7d' => (int) ($uRow['connected_7d'] ?? 0),
            'total_play_seconds' => $totalPlaySeconds,
            'total_play_formatted' => $this->formatDuration($totalPlaySeconds),
            'play_7d_seconds' => $playSeconds7d,
            'play_7d_formatted' => $this->formatDuration($playSeconds7d),
            'published_missions' => $totalPublishedMissions,
            'active_phases' => $totalActivePhases,
            'completed_missions_total' => $completedMissionsTotal,
            'completed_phases_total' => $completedPhasesTotal,
            'avg_progress_percent' => $avgProgressPercent,
            'invitations_created' => (int) ($pRow['invitations_created'] ?? 0),
            'invitations_used' => (int) ($pRow['invitations_used'] ?? 0),
            'active_friendships' => (int) ($pRow['active_friendships'] ?? 0),
            'pending_friend_requests' => (int) ($pRow['pending_friend_requests'] ?? 0),
            'active_blocks' => (int) ($pRow['active_blocks'] ?? 0),
        ];
    }

    /**
     * Listado maestro paginado, filtrable y ordenable en SQL (sin N+1 ni productos cartesianos).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function listUsers(array $params): array
    {
        $pdo = $this->database->getConnection();

        $search = trim((string) ($params['q'] ?? ''));
        $status = (string) ($params['status'] ?? 'all');
        if (!in_array($status, ['all', 'active', 'pending_verification', 'suspended'], true)) {
            $status = 'all';
        }

        $activity = (string) ($params['activity'] ?? 'all');
        if (!in_array($activity, ['all', 'active_7d', 'inactive_14d', 'never_seen'], true)) {
            $activity = 'all';
        }

        $deviceFilter = (string) ($params['device'] ?? 'all');
        if (!in_array($deviceFilter, ['all', 'mobile', 'tablet', 'desktop'], true)) {
            $deviceFilter = 'all';
        }

        $hasUserDeviceCols = $this->hasUserDeviceColumns($pdo);
        $hasConnTable = $this->hasConnectionsTable($pdo);

        $sort = (string) ($params['sort'] ?? 'playtime');
        $allowedSorts = ['playtime', 'last_seen', 'progress', 'created_at', 'nickname', 'friends', 'invited'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'playtime';
        }

        $dir = strtolower((string) ($params['dir'] ?? 'desc'));
        if (!in_array($dir, ['asc', 'desc'], true)) {
            $dir = 'desc';
        }
        $dirSql = $dir === 'asc' ? 'ASC' : 'DESC';

        $perPageRaw = (string) ($params['per_page'] ?? '25');
        $allowedPerPage = ['25', '50', '100', 'all'];
        if (!in_array($perPageRaw, $allowedPerPage, true)) {
            $perPageRaw = '25';
        }
        $perPage = $perPageRaw === 'all' ? 500 : (int) $perPageRaw;
        $page = max(1, (int) ($params['page'] ?? 1));

        $where = [];
        $bindings = [];

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%' . $escaped . '%';
            $searchParts = [
                "u.nickname LIKE :q1 ESCAPE '\\\\'",
                "u.player_id LIKE :q2 ESCAPE '\\\\'",
                "u.email LIKE :q3 ESCAPE '\\\\'",
            ];
            $bindings['q1'] = $like;
            $bindings['q2'] = $like;
            $bindings['q3'] = $like;

            if ($hasUserDeviceCols) {
                $searchParts[] = "u.last_ip_address LIKE :q4 ESCAPE '\\\\'";
                $bindings['q4'] = $escaped . '%';
            }
            if ($hasConnTable && preg_match('/^[0-9a-fA-F:.]{3,45}$/', $search) === 1) {
                $searchParts[] = "EXISTS (SELECT 1 FROM user_connections uc_q WHERE uc_q.user_id = u.id AND (uc_q.ip_address LIKE :q5 ESCAPE '\\\\' OR uc_q.ip_anonymized LIKE :q6 ESCAPE '\\\\'))";
                $bindings['q5'] = $escaped . '%';
                $bindings['q6'] = $escaped . '%';
            }

            $where[] = '(' . implode(' OR ', $searchParts) . ')';
        }

        if ($status !== 'all') {
            $where[] = 'u.account_status = :status';
            $bindings['status'] = $status;
        }

        if ($activity === 'active_7d') {
            $where[] = 'COALESCE(u.last_seen_at, u.last_login_at) >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)';
        } elseif ($activity === 'inactive_14d') {
            $where[] = '(COALESCE(u.last_seen_at, u.last_login_at) IS NOT NULL AND COALESCE(u.last_seen_at, u.last_login_at) < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 14 DAY))';
        } elseif ($activity === 'never_seen') {
            $where[] = 'u.last_seen_at IS NULL AND u.last_login_at IS NULL';
        }

        if ($deviceFilter !== 'all' && $hasUserDeviceCols) {
            $where[] = 'u.last_device_type = :device_type';
            $bindings['device_type'] = $deviceFilter;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM users u {$whereSql}");
        $countStmt->execute($bindings);
        $totalFiltered = (int) $countStmt->fetchColumn();
        $countStmt->closeCursor();

        $totalPages = max(1, (int) ceil($totalFiltered / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $totals = $this->getPublishedContentTotals($pdo);
        $totalMissions = $totals['missions'];
        $totalPhases = $totals['phases'];

        $progressExpr = $totalPhases > 0
            ? "ROUND((COALESCE(pp_agg.completed_phases, 0) * 100.0) / {$totalPhases}, 1)"
            : ($totalMissions > 0
                ? "ROUND((COALESCE(mp_agg.completed_missions, 0) * 100.0) / {$totalMissions}, 1)"
                : '0.0');

        // Whitelist estricta de ordenación SQL
        $orderBySql = match ($sort) {
            'playtime' => "u.total_play_seconds {$dirSql}, u.id ASC",
            'last_seen' => "(COALESCE(u.last_seen_at, u.last_login_at) IS NULL) ASC, COALESCE(u.last_seen_at, u.last_login_at) {$dirSql}, u.id ASC",
            'progress' => "{$progressExpr} {$dirSql}, COALESCE(mp_agg.completed_missions, 0) {$dirSql}, u.total_play_seconds DESC, u.id ASC",
            'created_at' => "u.created_at {$dirSql}, u.id ASC",
            'nickname' => "u.nickname_normalized {$dirSql}, u.id ASC",
            'friends' => "COALESCE(fr_agg.cnt, 0) {$dirSql}, u.id ASC",
            'invited' => "COALESCE(inv_agg.cnt, 0) {$dirSql}, u.id ASC",
            default => "u.total_play_seconds DESC, u.id ASC",
        };

        $userDeviceSelectSql = $hasUserDeviceCols
            ? 'u.total_app_seconds, u.last_device_type, u.last_device_label, u.last_os_name, u.last_resolution, u.last_display_mode, u.last_ip_address,'
            : '0 AS total_app_seconds, NULL AS last_device_type, NULL AS last_device_label, NULL AS last_os_name, NULL AS last_resolution, NULL AS last_display_mode, NULL AS last_ip_address,';

        $sql = "
            SELECT
                u.id,
                u.player_id,
                u.nickname,
                u.email,
                u.birth_date,
                u.avatar_key,
                u.account_status,
                u.email_verified_at,
                u.invited_by_user_id,
                u.created_at,
                u.last_login_at,
                u.last_seen_at,
                COALESCE(u.last_seen_at, u.last_login_at) AS effective_last_seen_at,
                u.total_play_seconds,
                {$userDeviceSelectSql}
                inv.id AS inviter_id,
                inv.nickname AS inviter_nickname,
                inv.player_id AS inviter_player_id,
                COALESCE(inv_agg.cnt, 0) AS invited_count,
                COALESCE(fr_agg.cnt, 0) AS friends_count,
                COALESCE(pr_agg.cnt, 0) AS pending_requests_count,
                COALESCE(blk_agg.cnt, 0) AS blocks_count,
                COALESCE(mp_agg.completed_missions, 0) AS completed_missions,
                COALESCE(pp_agg.completed_phases, 0) AS completed_phases,
                COALESCE(rw_agg.rewards_count, 0) AS rewards_count,
                COALESCE(gs_agg.sessions_count, 0) AS sessions_count,
                COALESCE(gs_agg.completed_sessions, 0) AS completed_sessions,
                {$progressExpr} AS progress_percent
            FROM users u
            LEFT JOIN users inv ON inv.id = u.invited_by_user_id
            LEFT JOIN (
                SELECT invited_by_user_id AS uid, COUNT(*) AS cnt
                FROM users
                WHERE invited_by_user_id IS NOT NULL
                GROUP BY invited_by_user_id
            ) inv_agg ON inv_agg.uid = u.id
            LEFT JOIN (
                SELECT user_id, COUNT(*) AS cnt
                FROM (
                    SELECT user_a_id AS user_id FROM friendships
                    UNION ALL
                    SELECT user_b_id AS user_id FROM friendships
                ) f_all
                GROUP BY user_id
            ) fr_agg ON fr_agg.user_id = u.id
            LEFT JOIN (
                SELECT user_id, COUNT(*) AS cnt
                FROM (
                    SELECT requester_user_id AS user_id FROM friendship_requests WHERE status = 'pending'
                    UNION ALL
                    SELECT recipient_user_id AS user_id FROM friendship_requests WHERE status = 'pending'
                ) pr_all
                GROUP BY user_id
            ) pr_agg ON pr_agg.user_id = u.id
            LEFT JOIN (
                SELECT user_id, COUNT(*) AS cnt
                FROM (
                    SELECT blocker_user_id AS user_id FROM user_blocks
                    UNION ALL
                    SELECT blocked_user_id AS user_id FROM user_blocks
                ) blk_all
                GROUP BY user_id
            ) blk_agg ON blk_agg.user_id = u.id
            LEFT JOIN (
                SELECT ump.user_id,
                       SUM(CASE WHEN ump.status = 'completed' THEN 1 ELSE 0 END) AS completed_missions
                FROM user_mission_progress ump
                INNER JOIN missions m ON m.id = ump.mission_id AND m.status = 'published'
                GROUP BY ump.user_id
            ) mp_agg ON mp_agg.user_id = u.id
            LEFT JOIN (
                SELECT upp.user_id, COUNT(*) AS completed_phases
                FROM user_phase_progress upp
                INNER JOIN mission_phases mp ON mp.id = upp.phase_id AND mp.status = 'active'
                INNER JOIN missions m ON m.id = mp.mission_id AND m.status = 'published'
                WHERE upp.status = 'completed'
                GROUP BY upp.user_id
            ) pp_agg ON pp_agg.user_id = u.id
            LEFT JOIN (
                SELECT user_id, COUNT(*) AS rewards_count
                FROM user_rewards
                GROUP BY user_id
            ) rw_agg ON rw_agg.user_id = u.id
            LEFT JOIN (
                SELECT user_id,
                       COUNT(*) AS sessions_count,
                       SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_sessions
                FROM game_sessions
                GROUP BY user_id
            ) gs_agg ON gs_agg.user_id = u.id
            {$whereSql}
            ORDER BY {$orderBySql}
            LIMIT {$perPage} OFFSET {$offset}
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($bindings);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        $userIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $lastMissionsMap = $this->fetchLastMissionByUserIds($pdo, $userIds);
        $play7dMap = $this->fetchPlaytime7dByUserIds($pdo, $userIds);

        $tzName = $this->displayTimezone()->getName();
        $users = [];
        foreach ($rows as $row) {
            $uid = (int) $row['id'];
            $playSeconds = (int) ($row['total_play_seconds'] ?? 0);
            $sessionsCount = (int) ($row['sessions_count'] ?? 0);
            $completedSessions = (int) ($row['completed_sessions'] ?? 0);
            $avgSession = $sessionsCount > 0 ? (int) round($playSeconds / $sessionsCount) : 0;
            $play7d = $play7dMap[$uid] ?? 0;
            $effectiveLastSeen = is_string($row['effective_last_seen_at'] ?? null) ? $row['effective_last_seen_at'] : null;
            $lastMission = $lastMissionsMap[$uid] ?? null;
            $birthDate = is_string($row['birth_date'] ?? null) && trim($row['birth_date']) !== '' ? trim($row['birth_date']) : null;
            $appSeconds = (int) ($row['total_app_seconds'] ?? 0);
            $lastDeviceType = is_string($row['last_device_type'] ?? null) && $row['last_device_type'] !== '' ? (string) $row['last_device_type'] : null;
            $lastDisplayMode = is_string($row['last_display_mode'] ?? null) && $row['last_display_mode'] !== '' ? (string) $row['last_display_mode'] : null;
            $lastIp = is_string($row['last_ip_address'] ?? null) && trim($row['last_ip_address']) !== '' ? trim($row['last_ip_address']) : null;

            $users[] = [
                'id' => $uid,
                'player_id' => (string) $row['player_id'],
                'nickname' => (string) $row['nickname'],
                'email' => (string) $row['email'],
                'birth_date' => $birthDate,
                'birth_date_formatted' => BirthDateValidator::formatDisplay($birthDate),
                'age' => BirthDateValidator::calculateAge($birthDate, $tzName),
                'avatar_url' => $this->profileService->resolveAvatarUrl((string) $row['avatar_key']),
                'account_status' => (string) $row['account_status'],
                'email_verified_at' => $row['email_verified_at'],
                'created_at' => (string) $row['created_at'],
                'created_at_formatted' => $this->formatDateOnly((string) $row['created_at']),
                'last_seen_at' => $row['last_seen_at'],
                'last_login_at' => $row['last_login_at'],
                'effective_last_seen_at' => $effectiveLastSeen,
                'last_seen_formatted' => $this->formatDateTime($effectiveLastSeen),
                'last_seen_relative' => $this->formatRelativeTime($effectiveLastSeen),
                'total_play_seconds' => $playSeconds,
                'playtime_formatted' => $this->formatDuration($playSeconds),
                'total_app_seconds' => $appSeconds,
                'app_time_formatted' => $this->formatConnectionDuration($appSeconds),
                'last_device_type' => $lastDeviceType,
                'last_device_icon' => $lastDeviceType !== null ? DeviceDetector::deviceTypeIcon($lastDeviceType) : '',
                'last_device_label' => is_string($row['last_device_label'] ?? null) && trim($row['last_device_label']) !== '' ? trim($row['last_device_label']) : null,
                'last_os_name' => is_string($row['last_os_name'] ?? null) && trim($row['last_os_name']) !== '' ? trim($row['last_os_name']) : null,
                'last_resolution' => is_string($row['last_resolution'] ?? null) && trim($row['last_resolution']) !== '' ? trim($row['last_resolution']) : null,
                'last_display_mode' => $lastDisplayMode,
                'last_display_mode_badge' => $lastDisplayMode !== null ? DeviceDetector::displayModeShortBadge($lastDisplayMode) : null,
                'last_ip_address' => $lastIp,
                'playtime_7d_seconds' => $play7d,
                'playtime_7d_formatted' => $this->formatDuration($play7d),
                'sessions_count' => $sessionsCount,
                'completed_sessions' => $completedSessions,
                'avg_session_formatted' => $this->formatDuration($avgSession),
                'completed_missions' => (int) ($row['completed_missions'] ?? 0),
                'total_missions' => $totalMissions,
                'completed_phases' => (int) ($row['completed_phases'] ?? 0),
                'total_phases' => $totalPhases,
                'rewards_count' => (int) ($row['rewards_count'] ?? 0),
                'progress_percent' => min(100.0, max(0.0, (float) ($row['progress_percent'] ?? 0.0))),
                'last_mission' => $lastMission,
                'inviter' => $row['inviter_id'] !== null ? [
                    'id' => (int) $row['inviter_id'],
                    'nickname' => (string) $row['inviter_nickname'],
                    'player_id' => (string) $row['inviter_player_id'],
                ] : null,
                'invited_count' => (int) ($row['invited_count'] ?? 0),
                'friends_count' => (int) ($row['friends_count'] ?? 0),
                'pending_requests_count' => (int) ($row['pending_requests_count'] ?? 0),
                'blocks_count' => (int) ($row['blocks_count'] ?? 0),
            ];
        }

        return [
            'users' => $users,
            'filters' => [
                'q' => $search,
                'status' => $status,
                'activity' => $activity,
                'device' => $deviceFilter,
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPageRaw,
            ],
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'per_page_param' => $perPageRaw,
                'total_items' => $totalFiltered,
                'total_pages' => $totalPages,
            ],
            'content_totals' => $totals,
            'telemetry_ready' => $hasUserDeviceCols,
        ];
    }

    /**
     * Ficha completa de un usuario para `/merengue/users/{id}`.
     *
     * @return array<string, mixed>|null
     */
    public function getUserDetail(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $pdo = $this->database->getConnection();

        $hasUserDeviceCols = $this->hasUserDeviceColumns($pdo);
        $userDeviceSelectSql = $hasUserDeviceCols
            ? 'u.total_app_seconds, u.last_device_type, u.last_device_label, u.last_os_name, u.last_resolution, u.last_display_mode, u.last_ip_address,'
            : '0 AS total_app_seconds, NULL AS last_device_type, NULL AS last_device_label, NULL AS last_os_name, NULL AS last_resolution, NULL AS last_display_mode, NULL AS last_ip_address,';

        $uStmt = $pdo->prepare(
            "SELECT u.id, u.player_id, u.nickname, u.email, u.birth_date, u.avatar_key, u.account_status,
                    u.email_verified_at, u.invited_by_user_id, u.created_at, u.updated_at,
                    u.last_login_at, u.last_seen_at, u.total_play_seconds,
                    {$userDeviceSelectSql}
                    inv.id AS inviter_id, inv.nickname AS inviter_nickname, inv.player_id AS inviter_player_id,
                    iu.used_at AS invite_used_at,
                    i.code_display AS invite_code_display, i.status AS invite_status
             FROM users u
             LEFT JOIN users inv ON inv.id = u.invited_by_user_id
             LEFT JOIN invitation_uses iu ON iu.invited_user_id = u.id
             LEFT JOIN invitations i ON i.id = iu.invitation_id
             WHERE u.id = :id
             LIMIT 1"
        );
        $uStmt->execute(['id' => $userId]);
        $user = $uStmt->fetch(PDO::FETCH_ASSOC);
        $uStmt->closeCursor();

        if (!is_array($user)) {
            return null;
        }

        $effectiveLastSeen = is_string($user['last_seen_at']) && $user['last_seen_at'] !== ''
            ? $user['last_seen_at']
            : (is_string($user['last_login_at']) ? $user['last_login_at'] : null);

        // Métricas de sesiones y actividad reciente (7 y 30 días)
        $sessStmt = $pdo->prepare(
            "SELECT COUNT(*) AS total_sessions,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_sessions,
                    COALESCE(SUM(active_seconds), 0) AS sessions_active_seconds
             FROM game_sessions
             WHERE user_id = :uid"
        );
        $sessStmt->execute(['uid' => $userId]);
        $sessStats = $sessStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $sessStmt->closeCursor();

        $tz = $this->displayTimezone();
        $todayLocal = new DateTimeImmutable('today', $tz);
        $since7d = $todayLocal->modify('-6 days')->format('Y-m-d');
        $since14d = $todayLocal->modify('-13 days')->format('Y-m-d');
        $since30d = $todayLocal->modify('-29 days')->format('Y-m-d');

        $dailyStmt = $pdo->prepare(
            'SELECT play_date, active_seconds, sessions_count
             FROM user_playtime_daily
             WHERE user_id = :uid AND play_date >= :since30
             ORDER BY play_date ASC'
        );
        $dailyStmt->execute(['uid' => $userId, 'since30' => $since30d]);
        $dailyRows = $dailyStmt->fetchAll(PDO::FETCH_ASSOC);
        $dailyStmt->closeCursor();

        $play7d = 0;
        $play30d = 0;
        $dailyByDate = [];
        foreach ($dailyRows as $d) {
            $dDate = (string) $d['play_date'];
            $sec = (int) $d['active_seconds'];
            $cnt = (int) $d['sessions_count'];
            $play30d += $sec;
            if ($dDate >= $since7d) {
                $play7d += $sec;
            }
            $dailyByDate[$dDate] = ['seconds' => $sec, 'sessions' => $cnt];
        }

        // Serie exacta de últimos 14 días (con 0 para días sin actividad)
        $dailySeries14d = [];
        $maxDailySeconds = 0;
        for ($i = 13; $i >= 0; $i--) {
            $dayObj = $todayLocal->modify("-{$i} days");
            $key = $dayObj->format('Y-m-d');
            $sec = (int) ($dailyByDate[$key]['seconds'] ?? 0);
            $cnt = (int) ($dailyByDate[$key]['sessions'] ?? 0);
            if ($sec > $maxDailySeconds) {
                $maxDailySeconds = $sec;
            }
            $dailySeries14d[] = [
                'date' => $key,
                'label' => $dayObj->format('d/m'),
                'weekday' => $this->shortWeekdayEs((int) $dayObj->format('N')),
                'active_seconds' => $sec,
                'formatted' => $this->formatDuration($sec),
                'sessions_count' => $cnt,
            ];
        }

        // Desglose de tiempo por misión y fase
        $breakdownStmt = $pdo->prepare(
            "SELECT m.id AS mission_id, m.name AS mission_name, m.code AS mission_code,
                    mp.id AS phase_id, mp.phase_code, mp.name AS phase_name,
                    COUNT(gs.id) AS sessions_count,
                    SUM(CASE WHEN gs.status = 'completed' THEN 1 ELSE 0 END) AS completed_count,
                    COALESCE(SUM(gs.active_seconds), 0) AS active_seconds,
                    MAX(COALESCE(gs.completed_at, gs.last_heartbeat_at, gs.created_at)) AS last_played_at
             FROM game_sessions gs
             INNER JOIN missions m ON m.id = gs.mission_id
             INNER JOIN mission_phases mp ON mp.id = gs.phase_id
             WHERE gs.user_id = :uid
             GROUP BY m.id, mp.id
             ORDER BY active_seconds DESC, sessions_count DESC"
        );
        $breakdownStmt->execute(['uid' => $userId]);
        $playBreakdown = [];
        foreach ($breakdownStmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $sec = (int) $b['active_seconds'];
            $playBreakdown[] = [
                'mission_name' => (string) $b['mission_name'],
                'mission_code' => (string) $b['mission_code'],
                'phase_name' => (string) $b['phase_name'],
                'phase_code' => (string) $b['phase_code'],
                'sessions_count' => (int) $b['sessions_count'],
                'completed_count' => (int) $b['completed_count'],
                'active_seconds' => $sec,
                'formatted' => $this->formatDuration($sec),
                'last_played_formatted' => $this->formatDateTime(is_string($b['last_played_at']) ? $b['last_played_at'] : null),
            ];
        }
        $breakdownStmt->closeCursor();

        // Progreso por mundo y misión (reutilizando WorldService para coherencia exacta con el mapa)
        $worldsStmt = $pdo->query("SELECT slug FROM worlds WHERE status = 'active' ORDER BY display_order ASC, id ASC");
        $worldSlugs = $worldsStmt !== false ? $worldsStmt->fetchAll(PDO::FETCH_COLUMN) : [];

        // Intentos por misión
        $attStmt = $pdo->prepare('SELECT mission_id, attempts_count, started_at FROM user_mission_progress WHERE user_id = :uid');
        $attStmt->execute(['uid' => $userId]);
        $attemptsByMission = [];
        foreach ($attStmt->fetchAll(PDO::FETCH_ASSOC) as $att) {
            $attemptsByMission[(int) $att['mission_id']] = [
                'attempts_count' => (int) $att['attempts_count'],
                'started_at' => $att['started_at'],
            ];
        }
        $attStmt->closeCursor();

        $worldsProgress = [];
        $totalMissionsAll = 0;
        $completedMissionsAll = 0;
        $totalPhasesAll = 0;
        $completedPhasesAll = 0;
        $rewardsEarnedAll = 0;
        $rewardsTotalAll = 0;

        foreach ($worldSlugs as $wSlug) {
            $mapData = $this->worldService->getWorldMapData((string) $wSlug, $userId);
            if ($mapData === null) {
                continue;
            }
            foreach ($mapData['missions'] as &$mission) {
                $mid = (int) $mission['id'];
                $mission['attempts_count'] = (int) ($attemptsByMission[$mid]['attempts_count'] ?? 0);
                $mission['started_at_formatted'] = $this->formatDateTime(
                    is_string($attemptsByMission[$mid]['started_at'] ?? null) ? $attemptsByMission[$mid]['started_at'] : null
                );
                $mission['completed_at_formatted'] = $this->formatDateTime(
                    is_string($mission['completed_at'] ?? null) ? $mission['completed_at'] : null
                );
                foreach ($mission['phases'] as &$ph) {
                    $ph['completed_at_formatted'] = $this->formatDateTime(
                        is_string($ph['completed_at'] ?? null) ? $ph['completed_at'] : null
                    );
                }
                unset($ph);
            }
            unset($mission);

            $stats = $mapData['stats'];
            $totalMissionsAll += (int) $stats['total_missions'];
            $completedMissionsAll += (int) $stats['completed_missions'];
            $totalPhasesAll += (int) $stats['total_phases'];
            $completedPhasesAll += (int) $stats['completed_phases'];
            $rewardsEarnedAll += (int) $stats['rewards_earned'];
            $rewardsTotalAll += (int) $stats['rewards_total'];
            $worldsProgress[] = $mapData;
        }

        // Recompensas obtenidas
        $rewStmt = $pdo->prepare(
            'SELECT gr.title, gr.description, gr.reward_type, gr.reward_code, m.name AS mission_name, ur.obtained_at
             FROM user_rewards ur
             INNER JOIN game_rewards gr ON gr.id = ur.reward_id
             INNER JOIN missions m ON m.id = gr.mission_id
             WHERE ur.user_id = :uid
             ORDER BY ur.obtained_at DESC'
        );
        $rewStmt->execute(['uid' => $userId]);
        $earnedRewards = [];
        foreach ($rewStmt->fetchAll(PDO::FETCH_ASSOC) as $rw) {
            $earnedRewards[] = [
                'title' => (string) $rw['title'],
                'description' => (string) $rw['description'],
                'reward_type' => (string) $rw['reward_type'],
                'reward_code' => (string) $rw['reward_code'],
                'mission_name' => (string) $rw['mission_name'],
                'obtained_at_formatted' => $this->formatDateTime((string) $rw['obtained_at']),
            ];
        }
        $rewStmt->closeCursor();

        // Conteos sociales e invitaciones
        $socStmt = $pdo->prepare(
            "SELECT
                (SELECT COUNT(*) FROM users WHERE invited_by_user_id = :u1) AS invited_count,
                (SELECT COUNT(*) FROM friendships WHERE user_a_id = :u2 OR user_b_id = :u3) AS friends_count,
                (SELECT COUNT(*) FROM friendship_requests WHERE status = 'pending' AND (requester_user_id = :u4 OR recipient_user_id = :u5)) AS pending_requests_count,
                (SELECT COUNT(*) FROM user_blocks WHERE blocker_user_id = :u6 OR blocked_user_id = :u7) AS blocks_count"
        );
        $socStmt->execute([
            'u1' => $userId,
            'u2' => $userId,
            'u3' => $userId,
            'u4' => $userId,
            'u5' => $userId,
            'u6' => $userId,
            'u7' => $userId,
        ]);
        $socialCounts = $socStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $socStmt->closeCursor();

        // Breadcrumb textual de origen de invitación
        $lineageGraph = $this->getInvitationGraph($userId, 'lineage');
        $invitationBreadcrumb = is_array($lineageGraph) ? ($lineageGraph['breadcrumb'] ?? []) : [];

        $totalPlaySeconds = (int) ($user['total_play_seconds'] ?? 0);
        $totalSessions = (int) ($sessStats['total_sessions'] ?? 0);
        $completedSessions = (int) ($sessStats['completed_sessions'] ?? 0);
        $avgSessionSeconds = $totalSessions > 0 ? (int) round($totalPlaySeconds / $totalSessions) : 0;

        $progressPercent = $totalPhasesAll > 0
            ? round(($completedPhasesAll / $totalPhasesAll) * 100, 1)
            : ($totalMissionsAll > 0 ? round(($completedMissionsAll / $totalMissionsAll) * 100, 1) : 0.0);

        $birthDate = is_string($user['birth_date'] ?? null) && trim($user['birth_date']) !== '' ? trim($user['birth_date']) : null;
        $totalAppSeconds = (int) ($user['total_app_seconds'] ?? 0);
        $lastDeviceType = is_string($user['last_device_type'] ?? null) && $user['last_device_type'] !== '' ? (string) $user['last_device_type'] : null;
        $lastDisplayMode = is_string($user['last_display_mode'] ?? null) && $user['last_display_mode'] !== '' ? (string) $user['last_display_mode'] : null;
        $lastIp = is_string($user['last_ip_address'] ?? null) && trim($user['last_ip_address']) !== '' ? trim($user['last_ip_address']) : null;

        return [
            'user' => [
                'id' => (int) $user['id'],
                'player_id' => (string) $user['player_id'],
                'nickname' => (string) $user['nickname'],
                'email' => (string) $user['email'],
                'birth_date' => $birthDate,
                'birth_date_formatted' => BirthDateValidator::formatDisplay($birthDate),
                'age' => BirthDateValidator::calculateAge($birthDate, $tz->getName()),
                'avatar_url' => $this->profileService->resolveAvatarUrl((string) $user['avatar_key']),
                'account_status' => (string) $user['account_status'],
                'created_at_formatted' => $this->formatDateTime((string) $user['created_at']),
                'email_verified_at_formatted' => $this->formatDateTime(is_string($user['email_verified_at']) ? $user['email_verified_at'] : null),
                'last_seen_at_formatted' => $this->formatDateTime($effectiveLastSeen),
                'last_seen_relative' => $this->formatRelativeTime($effectiveLastSeen),
                'last_login_at_formatted' => $this->formatDateTime(is_string($user['last_login_at']) ? $user['last_login_at'] : null),
                'last_login_relative' => $this->formatRelativeTime(is_string($user['last_login_at']) ? $user['last_login_at'] : null),
                'total_app_seconds' => $totalAppSeconds,
                'total_app_formatted' => $this->formatConnectionDuration($totalAppSeconds),
                'last_device_type' => $lastDeviceType,
                'last_device_icon' => $lastDeviceType !== null ? DeviceDetector::deviceTypeIcon($lastDeviceType) : '',
                'last_device_label' => is_string($user['last_device_label'] ?? null) && trim($user['last_device_label']) !== '' ? trim($user['last_device_label']) : null,
                'last_os_name' => is_string($user['last_os_name'] ?? null) && trim($user['last_os_name']) !== '' ? trim($user['last_os_name']) : null,
                'last_resolution' => is_string($user['last_resolution'] ?? null) && trim($user['last_resolution']) !== '' ? trim($user['last_resolution']) : null,
                'last_display_mode' => $lastDisplayMode,
                'last_display_mode_label' => $lastDisplayMode !== null ? DeviceDetector::displayModeLabel($lastDisplayMode) : null,
                'last_display_mode_badge' => $lastDisplayMode !== null ? DeviceDetector::displayModeShortBadge($lastDisplayMode) : null,
                'last_ip_address' => $lastIp,
                'inviter' => $user['inviter_id'] !== null ? [
                    'id' => (int) $user['inviter_id'],
                    'nickname' => (string) $user['inviter_nickname'],
                    'player_id' => (string) $user['inviter_player_id'],
                ] : null,
                'invitation_used' => $user['invite_code_display'] !== null ? [
                    'code_display' => (string) $user['invite_code_display'],
                    'used_at_formatted' => $this->formatDateTime(is_string($user['invite_used_at']) ? $user['invite_used_at'] : null),
                    'status' => (string) ($user['invite_status'] ?? ''),
                ] : null,
            ],
            'playtime' => [
                'total_seconds' => $totalPlaySeconds,
                'total_formatted' => $this->formatDuration($totalPlaySeconds),
                'last_7d_seconds' => $play7d,
                'last_7d_formatted' => $this->formatDuration($play7d),
                'last_30d_seconds' => $play30d,
                'last_30d_formatted' => $this->formatDuration($play30d),
                'sessions_total' => $totalSessions,
                'sessions_completed' => $completedSessions,
                'avg_session_seconds' => $avgSessionSeconds,
                'avg_session_formatted' => $this->formatDuration($avgSessionSeconds),
                'daily_14d' => $dailySeries14d,
                'daily_14d_max_seconds' => $maxDailySeconds,
                'by_mission_phase' => $playBreakdown,
            ],
            'progress' => [
                'percent' => $progressPercent,
                'completed_missions' => $completedMissionsAll,
                'total_missions' => $totalMissionsAll,
                'completed_phases' => $completedPhasesAll,
                'total_phases' => $totalPhasesAll,
                'rewards_earned' => $rewardsEarnedAll,
                'rewards_total' => $rewardsTotalAll,
                'worlds' => $worldsProgress,
                'earned_rewards' => $earnedRewards,
            ],
            'social' => [
                'invited_count' => (int) ($socialCounts['invited_count'] ?? 0),
                'friends_count' => (int) ($socialCounts['friends_count'] ?? 0),
                'pending_requests_count' => (int) ($socialCounts['pending_requests_count'] ?? 0),
                'blocks_count' => (int) ($socialCounts['blocks_count'] ?? 0),
            ],
            'invitation_breadcrumb' => $invitationBreadcrumb,
        ];
    }

    /**
     * Grafo 1: Árbol dirigido de origen y linaje de invitaciones.
     * Soporta modo 'lineage' (ancestros + usuario + descendientes) y 'global' (toda la plataforma con camino resaltado).
     *
     * @return array<string, mixed>|null
     */
    public function getInvitationGraph(int $userId, string $mode = 'lineage'): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $cleanMode = $mode === 'global' ? 'global' : 'lineage';

        $pdo = $this->database->getConnection();
        $stmt = $pdo->query(
            'SELECT u.id, u.player_id, u.nickname, u.avatar_key, u.account_status,
                    u.invited_by_user_id, u.total_play_seconds, u.last_seen_at, u.last_login_at, u.created_at,
                    i.code_display, i.status AS invitation_status, iu.used_at
             FROM users u
             LEFT JOIN invitation_uses iu ON iu.invited_user_id = u.id
             LEFT JOIN invitations i ON i.id = iu.invitation_id
             ORDER BY u.id ASC'
        );
        $allRows = $stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $byId = [];
        $childrenByParent = [];
        foreach ($allRows as $row) {
            $id = (int) $row['id'];
            $byId[$id] = $row;
            $parentId = $row['invited_by_user_id'] !== null ? (int) $row['invited_by_user_id'] : null;
            if ($parentId !== null && $parentId !== $id) {
                $childrenByParent[$parentId][] = $id;
            }
        }

        if (!isset($byId[$userId])) {
            return null;
        }

        // 1. Rama ascendente desde $userId hasta la raíz fundadora (guarda contra ciclos y tope de 50 niveles)
        $ancestorChainReversed = [];
        $visitedUp = [];
        $cursor = $userId;
        $steps = 0;

        while ($cursor !== null && isset($byId[$cursor]) && !isset($visitedUp[$cursor]) && $steps <= self::MAX_GRAPH_DEPTH) {
            $visitedUp[$cursor] = true;
            $ancestorChainReversed[] = $cursor;
            $parentRaw = $byId[$cursor]['invited_by_user_id'];
            $parentId = $parentRaw !== null ? (int) $parentRaw : null;
            if ($parentId === null || !isset($byId[$parentId]) || isset($visitedUp[$parentId])) {
                break;
            }
            $cursor = $parentId;
            $steps++;
        }

        $originPathIds = array_reverse($ancestorChainReversed);
        $originPathSet = array_fill_keys($originPathIds, true);
        $originEdgesSet = [];
        for ($i = 0; $i < count($originPathIds) - 1; $i++) {
            $originEdgesSet[$originPathIds[$i] . '->' . $originPathIds[$i + 1]] = true;
        }

        // 2. Rama descendente desde $userId (BFS con guarda de ciclos)
        $descendantSet = [];
        $queue = [[$userId, 0]];
        $visitedDown = [$userId => true];
        while ($queue !== []) {
            [$currId, $depth] = array_shift($queue);
            if ($depth >= self::MAX_GRAPH_DEPTH) {
                continue;
            }
            foreach ($childrenByParent[$currId] ?? [] as $childId) {
                if (isset($visitedDown[$childId]) || isset($originPathSet[$childId])) {
                    continue;
                }
                $visitedDown[$childId] = true;
                $descendantSet[$childId] = true;
                $queue[] = [$childId, $depth + 1];
            }
        }

        // 3. Seleccionar nodos visibles según el modo
        if ($cleanMode === 'global') {
            $visibleIds = array_keys($byId);
        } else {
            $visibleIds = array_values(array_unique(array_merge($originPathIds, array_keys($descendantSet))));
        }
        $visibleSet = array_fill_keys($visibleIds, true);

        // Enriquecer nodos visibles con % de avance y n.º de amigos (2 consultas batched, cero N+1)
        $progressMap = $this->fetchProgressPercentByUserIds($pdo, $visibleIds);
        $friendsCountMap = $this->fetchFriendsCountByUserIds($pdo, $visibleIds);

        // Calcular generación (profundidad desde la raíz de su árbol dentro del subgrafo)
        $depthCache = [];
        $computeDepth = function (int $nid) use (&$computeDepth, &$depthCache, $byId, $visibleSet): int {
            if (isset($depthCache[$nid])) {
                return $depthCache[$nid];
            }
            $seen = [];
            $cur = $nid;
            $d = 0;
            while ($d < self::MAX_GRAPH_DEPTH) {
                $seen[$cur] = true;
                $pRaw = $byId[$cur]['invited_by_user_id'] ?? null;
                $pId = $pRaw !== null ? (int) $pRaw : null;
                if ($pId === null || !isset($visibleSet[$pId]) || isset($seen[$pId])) {
                    break;
                }
                $cur = $pId;
                $d++;
            }
            $depthCache[$nid] = $d;
            return $d;
        };

        $nodes = [];
        $edges = [];
        $seenEdges = [];

        foreach ($visibleIds as $nid) {
            $row = $byId[$nid];
            $parentRaw = $row['invited_by_user_id'];
            $parentId = ($parentRaw !== null && isset($visibleSet[(int) $parentRaw]) && (int) $parentRaw !== $nid)
                ? (int) $parentRaw
                : null;
            $isRoot = $row['invited_by_user_id'] === null;
            $effectiveLastSeen = is_string($row['last_seen_at']) && $row['last_seen_at'] !== ''
                ? $row['last_seen_at']
                : (is_string($row['last_login_at']) ? $row['last_login_at'] : null);
            $playSec = (int) ($row['total_play_seconds'] ?? 0);

            $nodes[] = [
                'id' => $nid,
                'player_id' => (string) $row['player_id'],
                'nickname' => (string) $row['nickname'],
                'avatar_url' => $this->profileService->resolveAvatarUrl((string) $row['avatar_key']),
                'account_status' => (string) $row['account_status'],
                'parent_id' => $parentId,
                'is_focus' => $nid === $userId,
                'is_root' => $isRoot,
                'is_origin_path' => isset($originPathSet[$nid]),
                'is_descendant' => isset($descendantSet[$nid]),
                'depth' => $computeDepth($nid),
                'invited_count' => count($childrenByParent[$nid] ?? []),
                'friends_count' => (int) ($friendsCountMap[$nid] ?? 0),
                'total_play_seconds' => $playSec,
                'playtime_formatted' => $this->formatDuration($playSec),
                'last_seen_formatted' => $this->formatDateTime($effectiveLastSeen),
                'last_seen_relative' => $this->formatRelativeTime($effectiveLastSeen),
                'created_at_formatted' => $this->formatDateOnly((string) $row['created_at']),
                'progress_percent' => (float) ($progressMap[$nid] ?? 0.0),
                'code_used' => is_string($row['code_display']) ? $row['code_display'] : null,
                'used_at_formatted' => $this->formatDateTime(is_string($row['used_at']) ? $row['used_at'] : null),
                'detail_url' => '/merengue/users/' . $nid,
            ];

            if ($parentId !== null) {
                $edgeKey = $parentId . '->' . $nid;
                if (!isset($seenEdges[$edgeKey])) {
                    $seenEdges[$edgeKey] = true;
                    $edges[] = [
                        'from' => $parentId,
                        'to' => $nid,
                        'code_display' => is_string($row['code_display']) ? $row['code_display'] : null,
                        'used_at_formatted' => $this->formatDateTime(is_string($row['used_at']) ? $row['used_at'] : null),
                        'invitation_status' => is_string($row['invitation_status']) ? $row['invitation_status'] : null,
                        'is_origin_path' => isset($originEdgesSet[$edgeKey]),
                    ];
                }
            }
        }

        // Breadcrumb textual de origen: Raíz -> ... -> Usuario focal
        $breadcrumb = [];
        foreach ($originPathIds as $oid) {
            $r = $byId[$oid];
            $breadcrumb[] = [
                'id' => $oid,
                'nickname' => (string) $r['nickname'],
                'player_id' => (string) $r['player_id'],
                'is_root' => $r['invited_by_user_id'] === null,
                'is_focus' => $oid === $userId,
                'code_display' => is_string($r['code_display']) ? $r['code_display'] : null,
                'used_at_formatted' => $this->formatDateTime(is_string($r['used_at']) ? $r['used_at'] : null),
                'detail_url' => '/merengue/users/' . $oid,
            ];
        }

        return [
            'mode' => $cleanMode,
            'focus_user_id' => $userId,
            'breadcrumb' => $breadcrumb,
            'nodes' => $nodes,
            'edges' => $edges,
            'stats' => [
                'total_nodes' => count($nodes),
                'total_edges' => count($edges),
                'origin_depth' => max(0, count($originPathIds) - 1),
                'descendants_count' => count($descendantSet),
                'direct_invited_count' => count($childrenByParent[$userId] ?? []),
            ],
        ];
    }

    /**
     * Grafo 2: Red social de amistades (con 1 salto, 2 saltos o red completa,
     * solicitudes pendientes opcionales, bloqueos opcionales y detección de vínculo de invitación).
     *
     * @return array<string, mixed>|null
     */
    public function getFriendshipGraph(
        int $userId,
        string $depthParam = '1',
        bool $includePending = false,
        bool $includeBlocks = false
    ): ?array {
        if ($userId <= 0) {
            return null;
        }

        $depthMode = in_array($depthParam, ['1', '2', 'all'], true) ? $depthParam : '1';
        $pdo = $this->database->getConnection();

        $focusCheck = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
        $focusCheck->execute(['id' => $userId]);
        if ($focusCheck->fetchColumn() === false) {
            $focusCheck->closeCursor();
            return null;
        }
        $focusCheck->closeCursor();

        // Todas las amistades activas (el volumen comunitario es moderado y evita múltiples ida y vuelta)
        $frStmt = $pdo->query('SELECT user_a_id, user_b_id, created_at FROM friendships ORDER BY id ASC');
        $allFriendships = $frStmt !== false ? $frStmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $adj = [];
        $friendshipByPair = [];
        foreach ($allFriendships as $f) {
            $a = (int) $f['user_a_id'];
            $b = (int) $f['user_b_id'];
            if ($a === $b) {
                continue;
            }
            $min = min($a, $b);
            $max = max($a, $b);
            $key = $min . '-' . $max;
            if (isset($friendshipByPair[$key])) {
                continue;
            }
            $friendshipByPair[$key] = [
                'a' => $min,
                'b' => $max,
                'created_at' => (string) $f['created_at'],
            ];
            $adj[$min][$max] = true;
            $adj[$max][$min] = true;
        }

        $pendingRows = [];
        if ($includePending) {
            $pStmt = $pdo->query(
                "SELECT requester_user_id, recipient_user_id, created_at
                 FROM friendship_requests
                 WHERE status = 'pending'
                 ORDER BY id ASC"
            );
            $pendingRows = $pStmt !== false ? $pStmt->fetchAll(PDO::FETCH_ASSOC) : [];
        }

        $blockRows = [];
        if ($includeBlocks) {
            $bStmt = $pdo->query(
                'SELECT blocker_user_id, blocked_user_id, created_at
                 FROM user_blocks
                 ORDER BY id ASC'
            );
            $blockRows = $bStmt !== false ? $bStmt->fetchAll(PDO::FETCH_ASSOC) : [];
        }

        // BFS sobre amistades activas desde $userId para calcular distancias de salto
        $hopDistance = [$userId => 0];
        $hop1Set = [];
        $hop2Set = [];
        foreach (array_keys($adj[$userId] ?? []) as $n1) {
            $hopDistance[$n1] = 1;
            $hop1Set[$n1] = true;
        }
        foreach (array_keys($hop1Set) as $n1) {
            foreach (array_keys($adj[$n1] ?? []) as $n2) {
                if (!isset($hopDistance[$n2])) {
                    $hopDistance[$n2] = 2;
                    $hop2Set[$n2] = true;
                }
            }
        }

        // Determinar nodos visibles según profundidad
        $visibleSet = [$userId => true];
        if ($depthMode === '1') {
            foreach ($hop1Set as $id => $_) {
                $visibleSet[$id] = true;
            }
            // Incluir extremos de solicitudes pendientes o bloqueos directos del usuario focal si el filtro está activo
            foreach ($pendingRows as $pr) {
                $req = (int) $pr['requester_user_id'];
                $rec = (int) $pr['recipient_user_id'];
                if ($req === $userId || $rec === $userId) {
                    $visibleSet[$req] = true;
                    $visibleSet[$rec] = true;
                }
            }
            foreach ($blockRows as $bl) {
                $b1 = (int) $bl['blocker_user_id'];
                $b2 = (int) $bl['blocked_user_id'];
                if ($b1 === $userId || $b2 === $userId) {
                    $visibleSet[$b1] = true;
                    $visibleSet[$b2] = true;
                }
            }
        } elseif ($depthMode === '2') {
            foreach ($hop1Set as $id => $_) {
                $visibleSet[$id] = true;
            }
            foreach ($hop2Set as $id => $_) {
                $visibleSet[$id] = true;
            }
            foreach ($pendingRows as $pr) {
                $req = (int) $pr['requester_user_id'];
                $rec = (int) $pr['recipient_user_id'];
                if (isset($visibleSet[$req]) && ($req === $userId || isset($hop1Set[$req]))) {
                    $visibleSet[$rec] = true;
                } elseif (isset($visibleSet[$rec]) && ($rec === $userId || isset($hop1Set[$rec]))) {
                    $visibleSet[$req] = true;
                }
            }
            foreach ($blockRows as $bl) {
                $b1 = (int) $bl['blocker_user_id'];
                $b2 = (int) $bl['blocked_user_id'];
                if (isset($visibleSet[$b1]) && ($b1 === $userId || isset($hop1Set[$b1]))) {
                    $visibleSet[$b2] = true;
                } elseif (isset($visibleSet[$b2]) && ($b2 === $userId || isset($hop1Set[$b2]))) {
                    $visibleSet[$b1] = true;
                }
            }
        } else {
            // Red completa: todos los usuarios de la plataforma
            $allIdsStmt = $pdo->query('SELECT id FROM users ORDER BY id ASC');
            if ($allIdsStmt !== false) {
                foreach ($allIdsStmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                    $visibleSet[(int) $uid] = true;
                }
            }
        }

        $visibleIds = array_keys($visibleSet);
        sort($visibleIds);

        // Cargar detalles de los nodos visibles en 1 consulta
        $placeholders = implode(',', array_fill(0, count($visibleIds), '?'));
        $uStmt = $pdo->prepare(
            "SELECT id, player_id, nickname, avatar_key, account_status, invited_by_user_id,
                    total_play_seconds, last_seen_at, last_login_at, created_at
             FROM users
             WHERE id IN ({$placeholders})
             ORDER BY id ASC"
        );
        $uStmt->execute($visibleIds);
        $userRows = $uStmt->fetchAll(PDO::FETCH_ASSOC);
        $uStmt->closeCursor();

        // Mapa de parejas vinculadas por invitación directa (para resaltar coincidencias en el grafo social)
        $invitationPairMap = [];
        foreach ($userRows as $ur) {
            if ($ur['invited_by_user_id'] !== null) {
                $u1 = (int) $ur['id'];
                $u2 = (int) $ur['invited_by_user_id'];
                if ($u1 !== $u2) {
                    $k = min($u1, $u2) . '-' . max($u1, $u2);
                    $invitationPairMap[$k] = true;
                }
            }
        }

        $progressMap = $this->fetchProgressPercentByUserIds($pdo, $visibleIds);

        $nodes = [];
        foreach ($userRows as $row) {
            $nid = (int) $row['id'];
            $effectiveLastSeen = is_string($row['last_seen_at']) && $row['last_seen_at'] !== ''
                ? $row['last_seen_at']
                : (is_string($row['last_login_at']) ? $row['last_login_at'] : null);
            $playSec = (int) ($row['total_play_seconds'] ?? 0);
            $hop = $hopDistance[$nid] ?? null;

            $nodes[] = [
                'id' => $nid,
                'player_id' => (string) $row['player_id'],
                'nickname' => (string) $row['nickname'],
                'avatar_url' => $this->profileService->resolveAvatarUrl((string) $row['avatar_key']),
                'account_status' => (string) $row['account_status'],
                'is_focus' => $nid === $userId,
                'hop_distance' => $hop,
                'in_ego_network' => $nid === $userId || $hop === 1,
                'friends_count' => count($adj[$nid] ?? []),
                'total_play_seconds' => $playSec,
                'playtime_formatted' => $this->formatDuration($playSec),
                'last_seen_formatted' => $this->formatDateTime($effectiveLastSeen),
                'last_seen_relative' => $this->formatRelativeTime($effectiveLastSeen),
                'progress_percent' => (float) ($progressMap[$nid] ?? 0.0),
                'detail_url' => '/merengue/users/' . $nid,
            ];
        }

        $edges = [];
        $friendEdgeCount = 0;
        $mutualLinksAmongFriends = 0;
        $invitationLinkedCount = 0;

        foreach ($friendshipByPair as $pairKey => $f) {
            $a = $f['a'];
            $b = $f['b'];
            if (!isset($visibleSet[$a]) || !isset($visibleSet[$b])) {
                continue;
            }
            $touchesFocus = ($a === $userId || $b === $userId);
            $betweenDirectFriends = isset($hop1Set[$a]) && isset($hop1Set[$b]);
            if ($betweenDirectFriends) {
                $mutualLinksAmongFriends++;
            }
            $alsoInvited = isset($invitationPairMap[$pairKey]);
            if ($alsoInvited) {
                $invitationLinkedCount++;
            }

            $friendEdgeCount++;
            $edges[] = [
                'id' => 'fr:' . $pairKey,
                'type' => 'friendship',
                'directed' => false,
                'source' => $a,
                'target' => $b,
                'touches_focus' => $touchesFocus,
                'in_ego_network' => $touchesFocus || $betweenDirectFriends,
                'also_invitation_linked' => $alsoInvited,
                'created_at_formatted' => $this->formatDateTime($f['created_at']),
                'label' => $alsoInvited ? 'Amistad activa · También vinculados por invitación' : 'Amistad activa',
            ];
        }

        $pendingEdgeCount = 0;
        $seenPending = [];
        foreach ($pendingRows as $pr) {
            $req = (int) $pr['requester_user_id'];
            $rec = (int) $pr['recipient_user_id'];
            if ($req === $rec || !isset($visibleSet[$req]) || !isset($visibleSet[$rec])) {
                continue;
            }
            $pKey = $req . '->' . $rec;
            if (isset($seenPending[$pKey])) {
                continue;
            }
            $seenPending[$pKey] = true;
            $pendingEdgeCount++;
            $edges[] = [
                'id' => 'pr:' . $pKey,
                'type' => 'pending_request',
                'directed' => true,
                'source' => $req,
                'target' => $rec,
                'touches_focus' => ($req === $userId || $rec === $userId),
                'in_ego_network' => ($req === $userId || $rec === $userId),
                'also_invitation_linked' => false,
                'created_at_formatted' => $this->formatDateTime((string) $pr['created_at']),
                'label' => 'Solicitud de amistad pendiente',
            ];
        }

        $blockEdgeCount = 0;
        $seenBlocks = [];
        foreach ($blockRows as $bl) {
            $b1 = (int) $bl['blocker_user_id'];
            $b2 = (int) $bl['blocked_user_id'];
            if ($b1 === $b2 || !isset($visibleSet[$b1]) || !isset($visibleSet[$b2])) {
                continue;
            }
            $bKey = $b1 . '->' . $b2;
            if (isset($seenBlocks[$bKey])) {
                continue;
            }
            $seenBlocks[$bKey] = true;
            $blockEdgeCount++;
            $edges[] = [
                'id' => 'blk:' . $bKey,
                'type' => 'block',
                'directed' => true,
                'source' => $b1,
                'target' => $b2,
                'touches_focus' => ($b1 === $userId || $b2 === $userId),
                'in_ego_network' => ($b1 === $userId || $b2 === $userId),
                'also_invitation_linked' => false,
                'created_at_formatted' => $this->formatDateTime((string) $bl['created_at']),
                'label' => 'Bloqueo activo',
            ];
        }

        return [
            'focus_user_id' => $userId,
            'depth' => $depthMode,
            'include_pending' => $includePending,
            'include_blocks' => $includeBlocks,
            'nodes' => $nodes,
            'edges' => $edges,
            'stats' => [
                'direct_friends' => count($hop1Set),
                'second_hop_friends' => count($hop2Set),
                'mutual_links_among_friends' => $mutualLinksAmongFriends,
                'invitation_linked_friendships' => $invitationLinkedCount,
                'friendships_shown' => $friendEdgeCount,
                'pending_shown' => $pendingEdgeCount,
                'blocks_shown' => $blockEdgeCount,
                'total_nodes' => count($nodes),
                'total_edges' => count($edges),
            ],
        ];
    }

    /**
     * @return array{missions: int, phases: int}
     */
    private function getPublishedContentTotals(PDO $pdo): array
    {
        $stmt = $pdo->query(
            "SELECT
                (SELECT COUNT(*) FROM missions WHERE status = 'published') AS total_missions,
                (SELECT COUNT(*)
                 FROM mission_phases mp
                 INNER JOIN missions m ON m.id = mp.mission_id AND m.status = 'published'
                 WHERE mp.status = 'active') AS total_phases"
        );
        $row = $stmt !== false ? ($stmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];
        return [
            'missions' => (int) ($row['total_missions'] ?? 0),
            'phases' => (int) ($row['total_phases'] ?? 0),
        ];
    }

    /**
     * @param array<int, int> $userIds
     * @return array<int, array{name: string, status: string}>
     */
    private function fetchLastMissionByUserIds(PDO $pdo, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $pdo->prepare(
            "SELECT ump.user_id, ump.status, m.name, COALESCE(ump.completed_at, ump.updated_at) AS activity_at
             FROM user_mission_progress ump
             INNER JOIN missions m ON m.id = ump.mission_id AND m.status = 'published'
             WHERE ump.user_id IN ({$placeholders})
             ORDER BY ump.user_id ASC, activity_at DESC, ump.id DESC"
        );
        $stmt->execute($userIds);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $uid = (int) $row['user_id'];
            if (!isset($map[$uid])) {
                $map[$uid] = [
                    'name' => (string) $row['name'],
                    'status' => (string) $row['status'],
                ];
            }
        }
        $stmt->closeCursor();
        return $map;
    }

    /**
     * @param array<int, int> $userIds
     * @return array<int, int>
     */
    private function fetchPlaytime7dByUserIds(PDO $pdo, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $since7d = (new DateTimeImmutable('today', $this->displayTimezone()))
            ->modify('-6 days')
            ->format('Y-m-d');
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $pdo->prepare(
            "SELECT user_id, COALESCE(SUM(active_seconds), 0) AS sec7d
             FROM user_playtime_daily
             WHERE user_id IN ({$placeholders}) AND play_date >= ?
             GROUP BY user_id"
        );
        $stmt->execute(array_merge($userIds, [$since7d]));
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['user_id']] = (int) $row['sec7d'];
        }
        $stmt->closeCursor();
        return $map;
    }

    /**
     * @param array<int, int> $userIds
     * @return array<int, float>
     */
    private function fetchProgressPercentByUserIds(PDO $pdo, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $totals = $this->getPublishedContentTotals($pdo);
        $totalPhases = $totals['phases'];
        if ($totalPhases <= 0) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $pdo->prepare(
            "SELECT upp.user_id, COUNT(*) AS done_phases
             FROM user_phase_progress upp
             INNER JOIN mission_phases mp ON mp.id = upp.phase_id AND mp.status = 'active'
             INNER JOIN missions m ON m.id = mp.mission_id AND m.status = 'published'
             WHERE upp.user_id IN ({$placeholders}) AND upp.status = 'completed'
             GROUP BY upp.user_id"
        );
        $stmt->execute($userIds);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $pct = round(((int) $row['done_phases'] / $totalPhases) * 100, 1);
            $map[(int) $row['user_id']] = min(100.0, max(0.0, $pct));
        }
        $stmt->closeCursor();
        return $map;
    }

    /**
     * @param array<int, int> $userIds
     * @return array<int, int>
     */
    private function fetchFriendsCountByUserIds(PDO $pdo, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $placeholdersA = implode(',', array_fill(0, count($userIds), '?'));
        $placeholdersB = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $pdo->prepare(
            "SELECT user_id, COUNT(*) AS cnt
             FROM (
                 SELECT user_a_id AS user_id FROM friendships WHERE user_a_id IN ({$placeholdersA})
                 UNION ALL
                 SELECT user_b_id AS user_id FROM friendships WHERE user_b_id IN ({$placeholdersB})
             ) f
             GROUP BY user_id"
        );
        $stmt->execute(array_merge($userIds, $userIds));
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['user_id']] = (int) $row['cnt'];
        }
        $stmt->closeCursor();
        return $map;
    }

    /**
     * Informe detallado de conexiones y dispositivos de un jugador para `/merengue/users/{id}#tab-connections`.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getUserConnectionsReport(int $userId, array $params = []): array
    {
        $from = $this->sanitizeDateFilter((string) ($params['conn_from'] ?? ''));
        $to = $this->sanitizeDateFilter((string) ($params['conn_to'] ?? ''));
        $device = (string) ($params['conn_device'] ?? 'all');
        if (!in_array($device, ['all', 'mobile', 'tablet', 'desktop', 'unknown'], true)) {
            $device = 'all';
        }
        $mode = (string) ($params['conn_mode'] ?? 'all');
        if (!in_array($mode, ['all', 'pwa_standalone', 'browser', 'fullscreen', 'minimal_ui'], true)) {
            $mode = 'all';
        }
        $ipFilter = trim((string) ($params['conn_ip'] ?? ''));
        if (strlen($ipFilter) > 45) {
            $ipFilter = substr($ipFilter, 0, 45);
        }
        $perPageRaw = (string) ($params['conn_per_page'] ?? '20');
        if (!in_array($perPageRaw, ['10', '20', '50'], true)) {
            $perPageRaw = '20';
        }
        $perPage = (int) $perPageRaw;
        $page = max(1, (int) ($params['conn_page'] ?? 1));

        $emptyReport = [
            'migration_ready' => false,
            'summary' => [
                'total_connections' => 0,
                'total_app_seconds' => 0,
                'total_app_formatted' => '0 min',
                'avg_connection_seconds' => 0,
                'avg_connection_formatted' => '0 min',
                'distinct_devices' => 0,
                'distinct_ips_30d' => 0,
            ],
            'devices' => [],
            'connections' => [],
            'filters' => [
                'conn_from' => $from,
                'conn_to' => $to,
                'conn_device' => $device,
                'conn_mode' => $mode,
                'conn_ip' => $ipFilter,
                'conn_per_page' => $perPageRaw,
            ],
            'pagination' => [
                'page' => 1,
                'per_page' => $perPage,
                'total_items' => 0,
                'total_pages' => 1,
            ],
        ];

        $pdo = $this->database->getConnection();
        if (!$this->hasConnectionsTable($pdo)) {
            return $emptyReport;
        }

        // 1. Resumen global del jugador
        $sumStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total_connections,
                COALESCE(SUM(active_seconds), 0) AS total_seconds,
                COUNT(DISTINCT COALESCE(device_signature_hash, device_label)) AS distinct_devices,
                COUNT(DISTINCT CASE WHEN started_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY) THEN COALESCE(ip_address, ip_anonymized) END) AS distinct_ips_30d
             FROM user_connections
             WHERE user_id = :uid"
        );
        $sumStmt->execute(['uid' => $userId]);
        $sumRow = $sumStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $sumStmt->closeCursor();

        $totalConnections = (int) ($sumRow['total_connections'] ?? 0);
        $totalAppSec = (int) ($sumRow['total_seconds'] ?? 0);
        $avgConnSec = $totalConnections > 0 ? (int) round($totalAppSec / $totalConnections) : 0;

        // 2. Dispositivos detectados del jugador (agrupados por firma técnica)
        $devStmt = $pdo->prepare(
            "SELECT
                device_type,
                os_name,
                MAX(os_version) AS os_version,
                browser_name,
                resolution_bucket,
                display_mode,
                MAX(device_label) AS device_label,
                COUNT(*) AS connections_count,
                COALESCE(SUM(active_seconds), 0) AS total_seconds,
                MAX(last_activity_at) AS last_used_at
             FROM user_connections
             WHERE user_id = :uid
             GROUP BY COALESCE(device_signature_hash, CONCAT(device_type, '|', os_name, '|', browser_name, '|', COALESCE(resolution_bucket, ''), '|', display_mode)),
                      device_type, os_name, browser_name, resolution_bucket, display_mode
             ORDER BY last_used_at DESC, connections_count DESC
             LIMIT 12"
        );
        $devStmt->execute(['uid' => $userId]);
        $devices = [];
        foreach ($devStmt->fetchAll(PDO::FETCH_ASSOC) as $dRow) {
            $dType = (string) ($dRow['device_type'] ?? 'unknown');
            $dMode = (string) ($dRow['display_mode'] ?? 'unknown');
            $dSec = (int) ($dRow['total_seconds'] ?? 0);
            $lastUsed = is_string($dRow['last_used_at'] ?? null) ? (string) $dRow['last_used_at'] : null;

            $devices[] = [
                'device_type' => $dType,
                'device_icon' => DeviceDetector::deviceTypeIcon($dType),
                'device_type_label' => DeviceDetector::deviceTypeLabel($dType),
                'device_label' => (string) ($dRow['device_label'] ?? 'Dispositivo desconocido'),
                'os_name' => (string) ($dRow['os_name'] ?? 'Desconocido'),
                'os_version' => is_string($dRow['os_version'] ?? null) ? (string) $dRow['os_version'] : null,
                'browser_name' => (string) ($dRow['browser_name'] ?? 'Desconocido'),
                'resolution_bucket' => is_string($dRow['resolution_bucket'] ?? null) ? (string) $dRow['resolution_bucket'] : null,
                'display_mode' => $dMode,
                'display_mode_label' => DeviceDetector::displayModeLabel($dMode),
                'display_mode_badge' => DeviceDetector::displayModeShortBadge($dMode),
                'connections_count' => (int) ($dRow['connections_count'] ?? 0),
                'total_seconds' => $dSec,
                'total_formatted' => $this->formatConnectionDuration($dSec),
                'last_used_formatted' => $this->formatDateTime($lastUsed),
                'last_used_relative' => $this->formatRelativeTime($lastUsed),
            ];
        }
        $devStmt->closeCursor();

        // 3. Historial filtrado y paginado
        $where = ['uc.user_id = :uid'];
        $bindings = ['uid' => $userId];

        if ($from !== '') {
            $fromUtc = $this->localDateBoundaryToUtc($from, false);
            if ($fromUtc !== null) {
                $where[] = 'uc.started_at >= :conn_from';
                $bindings['conn_from'] = $fromUtc;
            }
        }
        if ($to !== '') {
            $toUtc = $this->localDateBoundaryToUtc($to, true);
            if ($toUtc !== null) {
                $where[] = 'uc.started_at <= :conn_to';
                $bindings['conn_to'] = $toUtc;
            }
        }
        if ($device !== 'all') {
            $where[] = 'uc.device_type = :conn_device';
            $bindings['conn_device'] = $device;
        }
        if ($mode !== 'all') {
            $where[] = 'uc.display_mode = :conn_mode';
            $bindings['conn_mode'] = $mode;
        }
        if ($ipFilter !== '') {
            $escapedIp = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $ipFilter);
            $where[] = "(uc.ip_address LIKE :conn_ip1 ESCAPE '\\\\' OR uc.ip_anonymized LIKE :conn_ip2 ESCAPE '\\\\')";
            $bindings['conn_ip1'] = $escapedIp . '%';
            $bindings['conn_ip2'] = $escapedIp . '%';
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);

        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM user_connections uc {$whereSql}");
        $cntStmt->execute($bindings);
        $totalFiltered = (int) $cntStmt->fetchColumn();
        $cntStmt->closeCursor();

        $totalPages = max(1, (int) ceil($totalFiltered / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $listStmt = $pdo->prepare(
            "SELECT uc.*
             FROM user_connections uc
             {$whereSql}
             ORDER BY uc.started_at DESC, uc.id DESC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $listStmt->execute($bindings);
        $rawRows = $listStmt->fetchAll(PDO::FETCH_ASSOC);
        $listStmt->closeCursor();

        $nowUtcTs = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->getTimestamp();
        $connections = [];
        foreach ($rawRows as $r) {
            $connections[] = $this->formatConnectionRow($r, $nowUtcTs);
        }

        return [
            'migration_ready' => true,
            'summary' => [
                'total_connections' => $totalConnections,
                'total_app_seconds' => $totalAppSec,
                'total_app_formatted' => $this->formatConnectionDuration($totalAppSec),
                'avg_connection_seconds' => $avgConnSec,
                'avg_connection_formatted' => $this->formatConnectionDuration($avgConnSec),
                'distinct_devices' => (int) ($sumRow['distinct_devices'] ?? 0),
                'distinct_ips_30d' => (int) ($sumRow['distinct_ips_30d'] ?? 0),
            ],
            'devices' => $devices,
            'connections' => $connections,
            'filters' => [
                'conn_from' => $from,
                'conn_to' => $to,
                'conn_device' => $device,
                'conn_mode' => $mode,
                'conn_ip' => $ipFilter,
                'conn_per_page' => $perPageRaw,
            ],
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total_items' => $totalFiltered,
                'total_pages' => $totalPages,
            ],
        ];
    }

    /**
     * Analítica global y registro paginado de conexiones para `/merengue/connections`.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getGlobalConnectionsDashboard(array $params = []): array
    {
        $period = (string) ($params['period'] ?? '30d');
        if (!in_array($period, ['7d', '30d', '90d', 'all'], true)) {
            $period = '30d';
        }

        $search = trim((string) ($params['q'] ?? ''));
        $ipFilter = trim((string) ($params['ip'] ?? ''));
        if (strlen($ipFilter) > 45) {
            $ipFilter = substr($ipFilter, 0, 45);
        }
        $from = $this->sanitizeDateFilter((string) ($params['from'] ?? ''));
        $to = $this->sanitizeDateFilter((string) ($params['to'] ?? ''));

        $deviceType = (string) ($params['device_type'] ?? 'all');
        if (!in_array($deviceType, ['all', 'mobile', 'tablet', 'desktop', 'bot', 'unknown'], true)) {
            $deviceType = 'all';
        }
        $osName = trim((string) ($params['os_name'] ?? 'all'));
        if ($osName === '' || strlen($osName) > 64) {
            $osName = 'all';
        }
        $displayMode = (string) ($params['display_mode'] ?? 'all');
        if (!in_array($displayMode, ['all', 'pwa_standalone', 'browser', 'fullscreen', 'minimal_ui', 'unknown'], true)) {
            $displayMode = 'all';
        }

        $perPageRaw = (string) ($params['per_page'] ?? '25');
        if (!in_array($perPageRaw, ['25', '50', '100'], true)) {
            $perPageRaw = '25';
        }
        $perPage = (int) $perPageRaw;
        $page = max(1, (int) ($params['page'] ?? 1));

        $filters = [
            'period' => $period,
            'q' => $search,
            'ip' => $ipFilter,
            'from' => $from,
            'to' => $to,
            'device_type' => $deviceType,
            'os_name' => $osName,
            'display_mode' => $displayMode,
            'per_page' => $perPageRaw,
        ];

        $pdo = $this->database->getConnection();
        if (!$this->hasConnectionsTable($pdo)) {
            return [
                'migration_ready' => false,
                'kpis' => [
                    'total_connections' => 0,
                    'unique_users' => 0,
                    'total_app_seconds' => 0,
                    'total_app_formatted' => '0 min',
                    'avg_connection_seconds' => 0,
                    'avg_connection_formatted' => '0 min',
                    'pwa_connections' => 0,
                    'browser_connections' => 0,
                    'pwa_percent' => 0.0,
                    'browser_percent' => 0.0,
                    'top_device_type' => null,
                    'top_device_label' => '—',
                    'top_os_name' => '—',
                    'unique_ips' => 0,
                ],
                'charts' => [
                    'by_device_type' => [],
                    'by_os' => [],
                    'by_resolution' => [],
                    'by_display_mode' => [],
                ],
                'os_options' => [],
                'connections' => [],
                'filters' => $filters,
                'pagination' => [
                    'page' => 1,
                    'per_page' => $perPage,
                    'total_items' => 0,
                    'total_pages' => 1,
                ],
            ];
        }

        // Cláusula de periodo para KPIs y gráficos globales
        $periodWhereSql = '';
        $periodBindings = [];
        $periodCutoffUtc = null;
        $periodDays = match ($period) {
            '7d' => 7,
            '30d' => 30,
            '90d' => 90,
            default => 0,
        };
        if ($periodDays > 0) {
            $periodCutoffUtc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
                ->modify("-{$periodDays} days")
                ->format('Y-m-d H:i:s');
            $periodWhereSql = 'WHERE started_at >= :period_cutoff';
            $periodBindings['period_cutoff'] = $periodCutoffUtc;
        }

        // 1. KPIs globales del periodo
        $kpiStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total_connections,
                COUNT(DISTINCT user_id) AS unique_users,
                COALESCE(SUM(active_seconds), 0) AS total_seconds,
                SUM(CASE WHEN display_mode IN ('pwa_standalone', 'fullscreen', 'minimal_ui') THEN 1 ELSE 0 END) AS pwa_connections,
                SUM(CASE WHEN display_mode = 'browser' THEN 1 ELSE 0 END) AS browser_connections,
                COUNT(DISTINCT COALESCE(ip_address, ip_anonymized)) AS unique_ips
             FROM user_connections
             {$periodWhereSql}"
        );
        $kpiStmt->execute($periodBindings);
        $kpiRow = $kpiStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $kpiStmt->closeCursor();

        $totalConns = (int) ($kpiRow['total_connections'] ?? 0);
        $totalSec = (int) ($kpiRow['total_seconds'] ?? 0);
        $avgSec = $totalConns > 0 ? (int) round($totalSec / $totalConns) : 0;
        $pwaConns = (int) ($kpiRow['pwa_connections'] ?? 0);
        $browserConns = (int) ($kpiRow['browser_connections'] ?? 0);
        $modeKnownTotal = $pwaConns + $browserConns;
        $pwaPct = $modeKnownTotal > 0 ? round(($pwaConns / $modeKnownTotal) * 100, 1) : 0.0;
        $browserPct = $modeKnownTotal > 0 ? round(($browserConns / $modeKnownTotal) * 100, 1) : 0.0;

        // 2. Gráfica 1: Distribución por tipo de dispositivo
        $devDistStmt = $pdo->prepare(
            "SELECT device_type, COUNT(*) AS cnt
             FROM user_connections
             {$periodWhereSql}
             GROUP BY device_type
             ORDER BY cnt DESC"
        );
        $devDistStmt->execute($periodBindings);
        $rawDeviceDist = $devDistStmt->fetchAll(PDO::FETCH_ASSOC);
        $devDistStmt->closeCursor();

        $deviceBuckets = [
            'mobile' => 0,
            'tablet' => 0,
            'desktop' => 0,
            'other' => 0,
        ];
        foreach ($rawDeviceDist as $row) {
            $dt = (string) ($row['device_type'] ?? 'unknown');
            $cnt = (int) ($row['cnt'] ?? 0);
            if (isset($deviceBuckets[$dt])) {
                $deviceBuckets[$dt] += $cnt;
            } else {
                $deviceBuckets['other'] += $cnt;
            }
        }

        $byDeviceType = [];
        $topDeviceType = null;
        $topDeviceCount = -1;
        $deviceMetaMap = [
            'mobile' => ['label' => 'Móvil', 'icon' => '📱', 'color' => '#4f46e5'],
            'tablet' => ['label' => 'Tablet', 'icon' => '📲', 'color' => '#0284c7'],
            'desktop' => ['label' => 'Escritorio', 'icon' => '💻', 'color' => '#059669'],
            'other' => ['label' => 'Otro', 'icon' => '🖥', 'color' => '#64748b'],
        ];
        foreach ($deviceBuckets as $key => $cnt) {
            if ($key === 'other' && $cnt === 0) {
                continue;
            }
            $pct = $totalConns > 0 ? round(($cnt / $totalConns) * 100, 1) : 0.0;
            $meta = $deviceMetaMap[$key];
            $byDeviceType[] = [
                'key' => $key,
                'label' => $meta['label'],
                'icon' => $meta['icon'],
                'color' => $meta['color'],
                'count' => $cnt,
                'percent' => $pct,
            ];
            if ($cnt > $topDeviceCount && $cnt > 0) {
                $topDeviceCount = $cnt;
                $topDeviceType = $key;
            }
        }

        // 3. Gráfica 2: Distribución por sistema operativo (Top 8)
        $osDistStmt = $pdo->prepare(
            "SELECT os_name, COUNT(*) AS cnt
             FROM user_connections
             {$periodWhereSql}
             GROUP BY os_name
             ORDER BY cnt DESC
             LIMIT 8"
        );
        $osDistStmt->execute($periodBindings);
        $rawOsDist = $osDistStmt->fetchAll(PDO::FETCH_ASSOC);
        $osDistStmt->closeCursor();

        $osPalette = ['#4f46e5', '#0284c7', '#16a34a', '#d97706', '#7c3aed', '#db2777', '#0d9488', '#64748b'];
        $byOs = [];
        $topOsName = '—';
        foreach ($rawOsDist as $idx => $row) {
            $name = (string) ($row['os_name'] ?? 'Desconocido');
            $cnt = (int) ($row['cnt'] ?? 0);
            if ($idx === 0 && $cnt > 0) {
                $topOsName = $name;
            }
            $byOs[] = [
                'label' => $name,
                'count' => $cnt,
                'percent' => $totalConns > 0 ? round(($cnt / $totalConns) * 100, 1) : 0.0,
                'color' => $osPalette[$idx % count($osPalette)],
            ];
        }

        // 4. Gráfica 3: Top 10 resoluciones de pantalla
        $resWhere = $periodWhereSql !== ''
            ? ($periodWhereSql . ' AND resolution_bucket IS NOT NULL AND resolution_bucket <> \'\'')
            : 'WHERE resolution_bucket IS NOT NULL AND resolution_bucket <> \'\'';
        $resTotalStmt = $pdo->prepare("SELECT COUNT(*) FROM user_connections {$resWhere}");
        $resTotalStmt->execute($periodBindings);
        $totalWithResolution = (int) $resTotalStmt->fetchColumn();
        $resTotalStmt->closeCursor();

        $resDistStmt = $pdo->prepare(
            "SELECT resolution_bucket, device_type, COUNT(*) AS cnt
             FROM user_connections
             {$resWhere}
             GROUP BY resolution_bucket, device_type
             ORDER BY cnt DESC
             LIMIT 10"
        );
        $resDistStmt->execute($periodBindings);
        $byResolution = [];
        foreach ($resDistStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cnt = (int) ($row['cnt'] ?? 0);
            $dt = (string) ($row['device_type'] ?? 'unknown');
            $byResolution[] = [
                'resolution' => (string) $row['resolution_bucket'],
                'device_type' => $dt,
                'device_icon' => DeviceDetector::deviceTypeIcon($dt),
                'device_label' => DeviceDetector::deviceTypeLabel($dt),
                'count' => $cnt,
                'percent' => $totalWithResolution > 0 ? round(($cnt / $totalWithResolution) * 100, 1) : 0.0,
            ];
        }
        $resDistStmt->closeCursor();

        // 5. Gráfica 4: Modo de acceso (PWA vs Navegador web)
        $modeDistStmt = $pdo->prepare(
            "SELECT display_mode, COUNT(*) AS cnt
             FROM user_connections
             {$periodWhereSql}
             GROUP BY display_mode
             ORDER BY cnt DESC"
        );
        $modeDistStmt->execute($periodBindings);
        $modeColors = [
            'pwa_standalone' => '#4f46e5',
            'browser' => '#0284c7',
            'fullscreen' => '#7c3aed',
            'minimal_ui' => '#0d9488',
            'unknown' => '#94a3b8',
        ];
        $byDisplayMode = [];
        foreach ($modeDistStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $mKey = (string) ($row['display_mode'] ?? 'unknown');
            $cnt = (int) ($row['cnt'] ?? 0);
            $byDisplayMode[] = [
                'key' => $mKey,
                'label' => DeviceDetector::displayModeLabel($mKey),
                'count' => $cnt,
                'percent' => $totalConns > 0 ? round(($cnt / $totalConns) * 100, 1) : 0.0,
                'color' => $modeColors[$mKey] ?? '#64748b',
            ];
        }
        $modeDistStmt->closeCursor();

        // Opciones de SO disponibles para el selector de filtro
        $osOptStmt = $pdo->query("SELECT DISTINCT os_name FROM user_connections WHERE os_name IS NOT NULL AND os_name <> '' ORDER BY os_name ASC LIMIT 30");
        $osOptions = $osOptStmt !== false ? $osOptStmt->fetchAll(PDO::FETCH_COLUMN) : [];

        // 6. Tabla paginada global con todos los filtros combinables
        $where = [];
        $bindings = [];

        if ($from === '' && $to === '' && $periodCutoffUtc !== null) {
            $where[] = 'uc.started_at >= :tbl_period_cutoff';
            $bindings['tbl_period_cutoff'] = $periodCutoffUtc;
        }
        if ($from !== '') {
            $fromUtc = $this->localDateBoundaryToUtc($from, false);
            if ($fromUtc !== null) {
                $where[] = 'uc.started_at >= :from_utc';
                $bindings['from_utc'] = $fromUtc;
            }
        }
        if ($to !== '') {
            $toUtc = $this->localDateBoundaryToUtc($to, true);
            if ($toUtc !== null) {
                $where[] = 'uc.started_at <= :to_utc';
                $bindings['to_utc'] = $toUtc;
            }
        }
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%' . $escaped . '%';
            $where[] = "(u.nickname LIKE :q1 ESCAPE '\\\\' OR u.player_id LIKE :q2 ESCAPE '\\\\' OR u.email LIKE :q3 ESCAPE '\\\\')";
            $bindings['q1'] = $like;
            $bindings['q2'] = $like;
            $bindings['q3'] = $like;
        }
        if ($ipFilter !== '') {
            $escapedIp = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $ipFilter);
            $where[] = "(uc.ip_address LIKE :ip1 ESCAPE '\\\\' OR uc.ip_anonymized LIKE :ip2 ESCAPE '\\\\')";
            $bindings['ip1'] = $escapedIp . '%';
            $bindings['ip2'] = $escapedIp . '%';
        }
        if ($deviceType !== 'all') {
            $where[] = 'uc.device_type = :dtype';
            $bindings['dtype'] = $deviceType;
        }
        if ($osName !== 'all') {
            $where[] = 'uc.os_name = :os_name';
            $bindings['os_name'] = $osName;
        }
        if ($displayMode !== 'all') {
            $where[] = 'uc.display_mode = :dmode';
            $bindings['dmode'] = $displayMode;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $cntStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM user_connections uc
             INNER JOIN users u ON u.id = uc.user_id
             {$whereSql}"
        );
        $cntStmt->execute($bindings);
        $totalFiltered = (int) $cntStmt->fetchColumn();
        $cntStmt->closeCursor();

        $totalPages = max(1, (int) ceil($totalFiltered / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $listStmt = $pdo->prepare(
            "SELECT uc.*,
                    u.player_id,
                    u.nickname,
                    u.avatar_key,
                    u.account_status
             FROM user_connections uc
             INNER JOIN users u ON u.id = uc.user_id
             {$whereSql}
             ORDER BY uc.started_at DESC, uc.id DESC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $listStmt->execute($bindings);
        $rawRows = $listStmt->fetchAll(PDO::FETCH_ASSOC);
        $listStmt->closeCursor();

        $nowUtcTs = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->getTimestamp();
        $connections = [];
        foreach ($rawRows as $r) {
            $item = $this->formatConnectionRow($r, $nowUtcTs);
            $item['user'] = [
                'id' => (int) $r['user_id'],
                'player_id' => (string) $r['player_id'],
                'nickname' => (string) $r['nickname'],
                'avatar_url' => $this->profileService->resolveAvatarUrl((string) $r['avatar_key']),
                'account_status' => (string) $r['account_status'],
            ];
            $connections[] = $item;
        }

        return [
            'migration_ready' => true,
            'kpis' => [
                'total_connections' => $totalConns,
                'unique_users' => (int) ($kpiRow['unique_users'] ?? 0),
                'total_app_seconds' => $totalSec,
                'total_app_formatted' => $this->formatConnectionDuration($totalSec),
                'avg_connection_seconds' => $avgSec,
                'avg_connection_formatted' => $this->formatConnectionDuration($avgSec),
                'pwa_connections' => $pwaConns,
                'browser_connections' => $browserConns,
                'pwa_percent' => $pwaPct,
                'browser_percent' => $browserPct,
                'top_device_type' => $topDeviceType,
                'top_device_label' => $topDeviceType !== null ? ($deviceMetaMap[$topDeviceType]['icon'] . ' ' . $deviceMetaMap[$topDeviceType]['label']) : '—',
                'top_os_name' => $topOsName,
                'unique_ips' => (int) ($kpiRow['unique_ips'] ?? 0),
            ],
            'charts' => [
                'by_device_type' => $byDeviceType,
                'by_os' => $byOs,
                'by_resolution' => $byResolution,
                'by_display_mode' => $byDisplayMode,
            ],
            'os_options' => $osOptions,
            'connections' => $connections,
            'filters' => $filters,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total_items' => $totalFiltered,
                'total_pages' => $totalPages,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatConnectionRow(array $row, int $nowUtcTs): array
    {
        $startedAt = is_string($row['started_at'] ?? null) ? (string) $row['started_at'] : null;
        $lastActivityAt = is_string($row['last_activity_at'] ?? null) ? (string) $row['last_activity_at'] : null;
        $endedAt = is_string($row['ended_at'] ?? null) && $row['ended_at'] !== '' ? (string) $row['ended_at'] : null;
        $isActive = (int) ($row['is_active'] ?? 0) === 1;

        $isLive = false;
        if ($isActive && $lastActivityAt !== null) {
            try {
                $lastTs = (new DateTimeImmutable($lastActivityAt, new DateTimeZone('UTC')))->getTimestamp();
                $isLive = ($nowUtcTs - $lastTs) <= 300;
            } catch (\Throwable) {
            }
        }

        $effectiveEnd = $endedAt ?? $lastActivityAt;
        $clockSeconds = 0;
        if ($startedAt !== null && $effectiveEnd !== null) {
            try {
                $utc = new DateTimeZone('UTC');
                $sTs = (new DateTimeImmutable($startedAt, $utc))->getTimestamp();
                $eTs = (new DateTimeImmutable($effectiveEnd, $utc))->getTimestamp();
                $clockSeconds = max(0, $eTs - $sTs);
            } catch (\Throwable) {
            }
        }

        $activeSeconds = (int) ($row['active_seconds'] ?? 0);
        $deviceType = (string) ($row['device_type'] ?? 'unknown');
        $displayMode = (string) ($row['display_mode'] ?? 'unknown');
        $orientation = (string) ($row['orientation'] ?? 'unknown');

        $ipAddress = is_string($row['ip_address'] ?? null) && trim($row['ip_address']) !== '' ? trim($row['ip_address']) : null;
        $ipAnonymized = is_string($row['ip_anonymized'] ?? null) && trim($row['ip_anonymized']) !== '' ? trim($row['ip_anonymized']) : null;

        return [
            'id' => (int) ($row['id'] ?? 0),
            'user_id' => (int) ($row['user_id'] ?? 0),
            'started_at' => $startedAt,
            'last_activity_at' => $lastActivityAt,
            'ended_at' => $endedAt,
            'date_formatted' => $this->formatDateOnly($startedAt),
            'start_time_formatted' => $this->formatTimeOnly($startedAt),
            'end_time_formatted' => $this->formatTimeOnly($effectiveEnd),
            'is_active' => $isActive,
            'is_live' => $isLive,
            'start_reason' => (string) ($row['start_reason'] ?? 'session_resume'),
            'start_reason_label' => $this->startReasonLabel((string) ($row['start_reason'] ?? 'session_resume')),
            'end_reason' => (string) ($row['end_reason'] ?? 'active'),
            'end_reason_label' => $this->endReasonLabel((string) ($row['end_reason'] ?? 'active')),
            'active_seconds' => $activeSeconds,
            'active_formatted' => $this->formatConnectionDuration($activeSeconds),
            'clock_duration_seconds' => $clockSeconds,
            'clock_duration_formatted' => $this->formatConnectionDuration($clockSeconds),
            'heartbeat_count' => (int) ($row['heartbeat_count'] ?? 0),
            'device_type' => $deviceType,
            'device_icon' => DeviceDetector::deviceTypeIcon($deviceType),
            'device_type_label' => DeviceDetector::deviceTypeLabel($deviceType),
            'device_brand' => is_string($row['device_brand'] ?? null) && $row['device_brand'] !== '' ? (string) $row['device_brand'] : null,
            'device_model' => is_string($row['device_model'] ?? null) && $row['device_model'] !== '' ? (string) $row['device_model'] : null,
            'os_name' => (string) ($row['os_name'] ?? 'Desconocido'),
            'os_version' => is_string($row['os_version'] ?? null) && $row['os_version'] !== '' ? (string) $row['os_version'] : null,
            'browser_name' => (string) ($row['browser_name'] ?? 'Desconocido'),
            'browser_version' => is_string($row['browser_version'] ?? null) && $row['browser_version'] !== '' ? (string) $row['browser_version'] : null,
            'device_label' => (string) ($row['device_label'] ?? 'Dispositivo desconocido'),
            'screen_width' => $row['screen_width'] !== null ? (int) $row['screen_width'] : null,
            'screen_height' => $row['screen_height'] !== null ? (int) $row['screen_height'] : null,
            'viewport_width' => $row['viewport_width'] !== null ? (int) $row['viewport_width'] : null,
            'viewport_height' => $row['viewport_height'] !== null ? (int) $row['viewport_height'] : null,
            'device_pixel_ratio' => $row['device_pixel_ratio'] !== null ? (float) $row['device_pixel_ratio'] : null,
            'orientation' => $orientation,
            'orientation_label' => DeviceDetector::orientationLabel($orientation),
            'display_mode' => $displayMode,
            'display_mode_label' => DeviceDetector::displayModeLabel($displayMode),
            'display_mode_badge' => DeviceDetector::displayModeShortBadge($displayMode),
            'resolution_bucket' => is_string($row['resolution_bucket'] ?? null) && $row['resolution_bucket'] !== '' ? (string) $row['resolution_bucket'] : null,
            'ip_address' => $ipAddress,
            'ip_anonymized' => $ipAnonymized,
            'is_ip_anonymized' => $ipAddress === null && $ipAnonymized !== null,
        ];
    }

    private function startReasonLabel(string $reason): string
    {
        return match ($reason) {
            'login' => 'Login',
            'register' => 'Registro',
            'session_resume' => 'Retoma',
            'device_change' => 'Cambio dispositivo',
            'ip_change' => 'Cambio IP',
            'idle_timeout' => 'Nueva visita',
            'heartbeat' => 'Actividad',
            default => $reason,
        };
    }

    private function endReasonLabel(string $reason): string
    {
        return match ($reason) {
            'active' => 'Activa',
            'logout' => 'Cierre de sesión',
            'idle_timeout' => 'Inactividad',
            'superseded' => 'Reemplazada',
            'revoked' => 'Revocada',
            default => $reason,
        };
    }

    private function sanitizeDateFilter(string $raw): string
    {
        $clean = trim($raw);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean) !== 1) {
            return '';
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $clean, $this->displayTimezone());
        if ($dt === false || $dt->format('Y-m-d') !== $clean) {
            return '';
        }
        return $clean;
    }

    private function localDateBoundaryToUtc(string $ymd, bool $endOfDay): ?string
    {
        try {
            $timePart = $endOfDay ? '23:59:59' : '00:00:00';
            $dt = new DateTimeImmutable($ymd . ' ' . $timePart, $this->displayTimezone());
            return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private function hasConnectionsTable(PDO $pdo): bool
    {
        if ($this->connectionsTableReady !== null) {
            return $this->connectionsTableReady;
        }
        try {
            $stmt = $pdo->query("SHOW TABLES LIKE 'user_connections'");
            $exists = $stmt !== false && $stmt->fetchColumn() !== false;
            if ($stmt !== false) {
                $stmt->closeCursor();
            }
            $this->connectionsTableReady = $exists;
            return $exists;
        } catch (\Throwable) {
            $this->connectionsTableReady = false;
            return false;
        }
    }

    private function hasUserDeviceColumns(PDO $pdo): bool
    {
        if ($this->userDeviceColumnsReady !== null) {
            return $this->userDeviceColumnsReady;
        }
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'last_device_type'");
            $exists = $stmt !== false && $stmt->fetchColumn() !== false;
            if ($stmt !== false) {
                $stmt->closeCursor();
            }
            $this->userDeviceColumnsReady = $exists;
            return $exists;
        } catch (\Throwable) {
            $this->userDeviceColumnsReady = false;
            return false;
        }
    }

    private function shortWeekdayEs(int $isoDay): string
    {
        return match ($isoDay) {
            1 => 'Lun',
            2 => 'Mar',
            3 => 'Mié',
            4 => 'Jue',
            5 => 'Vie',
            6 => 'Sáb',
            default => 'Dom',
        };
    }
}
