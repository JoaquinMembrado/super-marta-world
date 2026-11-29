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

    public function __construct(
        private readonly Database $database,
        private readonly Config $config,
        private readonly ProfileService $profileService,
        private readonly WorldService $worldService
    ) {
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
            $where[] = "(u.nickname LIKE :q1 ESCAPE '\\\\' OR u.player_id LIKE :q2 ESCAPE '\\\\' OR u.email LIKE :q3 ESCAPE '\\\\')";
            $bindings['q1'] = $like;
            $bindings['q2'] = $like;
            $bindings['q3'] = $like;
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

        $uStmt = $pdo->prepare(
            'SELECT u.id, u.player_id, u.nickname, u.email, u.birth_date, u.avatar_key, u.account_status,
                    u.email_verified_at, u.invited_by_user_id, u.created_at, u.updated_at,
                    u.last_login_at, u.last_seen_at, u.total_play_seconds,
                    inv.id AS inviter_id, inv.nickname AS inviter_nickname, inv.player_id AS inviter_player_id,
                    iu.used_at AS invite_used_at,
                    i.code_display AS invite_code_display, i.status AS invite_status
             FROM users u
             LEFT JOIN users inv ON inv.id = u.invited_by_user_id
             LEFT JOIN invitation_uses iu ON iu.invited_user_id = u.id
             LEFT JOIN invitations i ON i.id = iu.invitation_id
             WHERE u.id = :id
             LIMIT 1'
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
