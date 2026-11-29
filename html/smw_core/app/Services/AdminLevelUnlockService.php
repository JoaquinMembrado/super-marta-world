<?php
declare(strict_types=1);

namespace SMW\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use SMW\Core\Config;
use SMW\Core\Database;

/**
 * Servicio dedicado al desbloqueo administrativo manual y reversible de niveles (misiones)
 * desde el panel `/merengue`, tanto por participante individual como en bloque.
 *
 * Principios de integridad:
 * - Separa estrictamente el permiso de acceso (`user_mission_unlocks`) del progreso real
 *   (`user_mission_progress`, `user_phase_progress`, `user_rewards`).
 * - Degradación controlada si la migración `011_admin_mission_unlocks.sql` aún no está aplicada.
 * - Reversibilidad limpia con invalidación de sesiones activas (`game_sessions.status = 'invalidated'`)
 *   cuando una misión vuelve a quedar bloqueada, sin borrar progreso ni sellos.
 * - Cero correos electrónicos; notificación interna opcional en `/notifications` al desbloquear.
 * - Auditoría administrativa con minimización estricta de PII en `audit_logs`.
 */
final class AdminLevelUnlockService
{
    private const MAX_REASON_NOTE_LENGTH = 240;
    private const HISTORY_LIMIT = 15;

    public const SCOPE_PLAYABLE_ONLY = 'playable_only';
    public const SCOPE_ALL_PUBLISHED = 'all_published';

    public const SEGMENT_ALL_ACTIVE = 'all_active';
    public const SEGMENT_SELECTED_USERS = 'selected_users';

    /** @var array<string, string> */
    public const REASON_CODES = [
        'difficulty_assistance' => 'Ayuda por dificultad / evitar frustración',
        'free_exploration' => 'Exploración libre / probar otro nivel',
        'event_or_celebration' => 'Evento especial / celebración familiar',
        'testing_qa' => 'Pruebas o demostración',
        'other' => 'Otro motivo',
    ];

    /** @var array<int, string> */
    private const USER_HISTORY_ACTIONS = [
        'admin_mission_unlocked',
        'admin_mission_unlock_revoked',
        'admin_world_levels_unlocked',
        'admin_world_levels_revoked',
    ];

    public function __construct(
        private readonly Database $database,
        private readonly WorldService $worldService,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
        private readonly Config $config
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

    public static function resolveReasonLabel(string $code): string
    {
        return self::REASON_CODES[$code] ?? ($code !== '' ? $code : 'Motivo no especificado');
    }

    public static function isValidScope(string $scope): bool
    {
        return in_array($scope, [self::SCOPE_PLAYABLE_ONLY, self::SCOPE_ALL_PUBLISHED], true);
    }

    public static function isValidSegment(string $segment): bool
    {
        return in_array($segment, [self::SEGMENT_ALL_ACTIVE, self::SEGMENT_SELECTED_USERS], true);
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

    public function isMigrationReady(): bool
    {
        try {
            $stmt = $this->database->getConnection()->query('SELECT 1 FROM user_mission_unlocks LIMIT 1');
            if ($stmt !== false) {
                $stmt->closeCursor();
            }
            return true;
        } catch (PDOException) {
            return false;
        }
    }

    /**
     * Contexto completo de desbloqueos manuales e historial para la pestaña
     * `#tab-progress` de `/merengue/users/{id}`.
     *
     * @return array<string, mixed>
     */
    public function getUserUnlockContext(int $userId): array
    {
        $migrationReady = $this->isMigrationReady();
        $pdo = $this->database->getConnection();
        $unlocksByMission = [];

        if ($migrationReady && $userId > 0) {
            try {
                $stmt = $pdo->prepare(
                    'SELECT umu.id, umu.mission_id, umu.unlocked_by_admin_id, umu.reason_code,
                            umu.reason_note, umu.created_at,
                            a.display_name AS admin_display_name
                     FROM user_mission_unlocks umu
                     LEFT JOIN admins a ON a.id = umu.unlocked_by_admin_id
                     WHERE umu.user_id = :uid
                     ORDER BY umu.created_at DESC, umu.id DESC'
                );
                $stmt->execute(['uid' => $userId]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $mid = (int) $row['mission_id'];
                    $rCode = (string) ($row['reason_code'] ?? 'free_exploration');
                    $adminName = is_string($row['admin_display_name'] ?? null) && trim((string) $row['admin_display_name']) !== ''
                        ? trim((string) $row['admin_display_name'])
                        : ($row['unlocked_by_admin_id'] !== null ? ('Admin #' . (int) $row['unlocked_by_admin_id']) : 'Administrador');
                    $createdAt = is_string($row['created_at'] ?? null) ? $row['created_at'] : null;

                    $unlocksByMission[$mid] = [
                        'id' => (int) $row['id'],
                        'mission_id' => $mid,
                        'unlocked_by_admin_id' => $row['unlocked_by_admin_id'] !== null ? (int) $row['unlocked_by_admin_id'] : null,
                        'admin_display_name' => $adminName,
                        'reason_code' => $rCode,
                        'reason_label' => self::resolveReasonLabel($rCode),
                        'reason_note' => is_string($row['reason_note'] ?? null) ? self::sanitizeReasonNote($row['reason_note']) : '',
                        'created_at' => $createdAt,
                        'created_at_formatted' => $this->formatDateTime($createdAt),
                    ];
                }
                $stmt->closeCursor();
            } catch (PDOException) {
                $migrationReady = false;
                $unlocksByMission = [];
            }
        }

        $history = $userId > 0 ? $this->fetchUserUnlockHistory($pdo, $userId, self::HISTORY_LIMIT) : [];

        return [
            'migration_ready' => $migrationReady,
            'unlocks_by_mission' => $unlocksByMission,
            'history' => $history,
        ];
    }

    /**
     * Desbloquea manualmente una misión publicada para un participante concreto.
     *
     * @return array{ok: bool, error?: string, error_code?: string, result?: array<string, mixed>}
     */
    public function unlockMission(
        int $userId,
        int $missionId,
        int $adminId,
        string $reasonCode,
        string $reasonNote = '',
        bool $notifyPlayer = true,
        ?string $ipAddress = null
    ): array {
        if ($userId <= 0) {
            return ['ok' => false, 'error_code' => 'USER_NOT_FOUND', 'error' => 'El participante indicado no existe.'];
        }
        if ($missionId <= 0) {
            return ['ok' => false, 'error_code' => 'MISSION_NOT_FOUND', 'error' => 'La misión indicada no es válida.'];
        }
        if (!self::isValidReasonCode($reasonCode)) {
            return ['ok' => false, 'error_code' => 'INVALID_REASON', 'error' => 'Selecciona un motivo válido de la lista.'];
        }
        if (!$this->isMigrationReady()) {
            return [
                'ok' => false,
                'error_code' => 'MIGRATION_PENDING',
                'error' => 'La tabla user_mission_unlocks todavía no existe. Importa 011_admin_mission_unlocks.sql en phpMyAdmin.',
            ];
        }

        $cleanNote = self::sanitizeReasonNote($reasonNote);
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $user = $this->lockUser($pdo, $userId);
            if ($user === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error_code' => 'USER_NOT_FOUND', 'error' => 'La cuenta seleccionada no existe en la base de datos.'];
            }

            $mission = $this->fetchPublishedMission($pdo, $missionId);
            if ($mission === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error_code' => 'MISSION_NOT_FOUND', 'error' => 'La misión seleccionada no existe o no está publicada.'];
            }

            $mapData = $this->worldService->getWorldMapData((string) $mission['world_slug'], $userId);
            $missionState = $this->findMissionInMapData($mapData, $missionId);
            if ($missionState === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error_code' => 'MISSION_NOT_FOUND', 'error' => 'No se pudo evaluar el estado actual de la misión.'];
            }

            if ((string) $missionState['state'] === 'completed') {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'ALREADY_COMPLETED',
                    'error' => 'Este participante ya ha completado la misión «' . (string) $mission['name'] . '».',
                    'result' => [
                        'mission_code' => (string) $mission['code'],
                        'mission_name' => (string) $mission['name'],
                    ],
                ];
            }

            if (!empty($missionState['naturally_unlocked'])) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'ALREADY_NATURALLY_UNLOCKED',
                    'error' => 'La misión «' . (string) $mission['name'] . '» ya está desbloqueada de forma natural para este participante.',
                    'result' => [
                        'mission_code' => (string) $mission['code'],
                        'mission_name' => (string) $mission['name'],
                    ],
                ];
            }

            if (!empty($missionState['manually_unlocked'])) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'ALREADY_UNLOCKED',
                    'error' => 'La misión «' . (string) $mission['name'] . '» ya disponía de un desbloqueo administrativo activo.',
                    'result' => [
                        'mission_code' => (string) $mission['code'],
                        'mission_name' => (string) $mission['name'],
                    ],
                ];
            }

            $insStmt = $pdo->prepare(
                'INSERT IGNORE INTO user_mission_unlocks (
                    user_id, mission_id, unlocked_by_admin_id, reason_code, reason_note, created_at
                 ) VALUES (
                    :uid, :mid, :aid, :rc, :rn, UTC_TIMESTAMP()
                 )'
            );
            $insStmt->execute([
                'uid' => $userId,
                'mid' => $missionId,
                'aid' => $adminId > 0 ? $adminId : null,
                'rc' => $reasonCode,
                'rn' => $cleanNote !== '' ? $cleanNote : null,
            ]);

            if ($insStmt->rowCount() === 0) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'ALREADY_UNLOCKED',
                    'error' => 'La misión «' . (string) $mission['name'] . '» ya disponía de un desbloqueo administrativo activo.',
                ];
            }

            if ($notifyPlayer) {
                $this->notifications->notify($pdo, $userId, 'mission_admin_unlocked', [
                    'mission_name' => (string) $mission['name'],
                    'mission_slug' => (string) $mission['slug'],
                    'world_slug' => (string) $mission['world_slug'],
                ]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $auditMeta = [
            'user_id' => $userId,
            'player_id' => (string) $user['player_id'],
            'world_id' => (int) $mission['world_id'],
            'mission_id' => $missionId,
            'mission_code' => (string) $mission['code'],
            'reason_code' => $reasonCode,
            'notify_player' => $notifyPlayer,
        ];
        if ($cleanNote !== '') {
            $auditMeta['reason_note'] = $cleanNote;
        }

        $this->audit->logAdmin(
            $adminId,
            'admin_mission_unlocked',
            'user',
            (string) $userId,
            $auditMeta,
            $ipAddress
        );

        return [
            'ok' => true,
            'result' => [
                'user_id' => $userId,
                'player_id' => (string) $user['player_id'],
                'nickname' => (string) $user['nickname'],
                'account_status' => (string) $user['account_status'],
                'world_id' => (int) $mission['world_id'],
                'mission_id' => $missionId,
                'mission_code' => (string) $mission['code'],
                'mission_name' => (string) $mission['name'],
                'playable' => !empty($missionState['playable']),
                'reason_code' => $reasonCode,
                'reason_label' => self::resolveReasonLabel($reasonCode),
                'notify_player' => $notifyPlayer,
            ],
        ];
    }

    /**
     * Retira un desbloqueo manual vigente de una misión para un participante concreto.
     * Invalida sesiones activas de esa misión si vuelve a quedar bloqueada, preservando
     * todo el progreso real, fases completadas, recompensas y tiempo de juego.
     *
     * @return array{ok: bool, error?: string, error_code?: string, result?: array<string, mixed>}
     */
    public function revokeMissionUnlock(
        int $userId,
        int $missionId,
        int $adminId,
        string $reasonNote = '',
        ?string $ipAddress = null
    ): array {
        if ($userId <= 0) {
            return ['ok' => false, 'error_code' => 'USER_NOT_FOUND', 'error' => 'El participante indicado no existe.'];
        }
        if ($missionId <= 0) {
            return ['ok' => false, 'error_code' => 'MISSION_NOT_FOUND', 'error' => 'La misión indicada no es válida.'];
        }
        if (!$this->isMigrationReady()) {
            return [
                'ok' => false,
                'error_code' => 'MIGRATION_PENDING',
                'error' => 'La tabla user_mission_unlocks todavía no existe. Importa 011_admin_mission_unlocks.sql en phpMyAdmin.',
            ];
        }

        $cleanNote = self::sanitizeReasonNote($reasonNote);
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        $invalidatedSessions = 0;
        $nowLocked = false;
        $previousReasonCode = '';

        try {
            $user = $this->lockUser($pdo, $userId);
            if ($user === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error_code' => 'USER_NOT_FOUND', 'error' => 'La cuenta seleccionada no existe en la base de datos.'];
            }

            $missionStmt = $pdo->prepare(
                'SELECT m.id, m.world_id, m.slug, m.code, m.name, w.slug AS world_slug, w.name AS world_name
                 FROM missions m
                 INNER JOIN worlds w ON w.id = m.world_id
                 WHERE m.id = :mid
                 LIMIT 1'
            );
            $missionStmt->execute(['mid' => $missionId]);
            $mission = $missionStmt->fetch(PDO::FETCH_ASSOC);
            $missionStmt->closeCursor();

            if (!is_array($mission)) {
                $pdo->rollBack();
                return ['ok' => false, 'error_code' => 'MISSION_NOT_FOUND', 'error' => 'La misión seleccionada no existe.'];
            }

            $existingStmt = $pdo->prepare(
                'SELECT id, reason_code
                 FROM user_mission_unlocks
                 WHERE user_id = :uid AND mission_id = :mid
                 FOR UPDATE'
            );
            $existingStmt->execute(['uid' => $userId, 'mid' => $missionId]);
            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
            $existingStmt->closeCursor();

            if (!is_array($existing)) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'NOT_MANUALLY_UNLOCKED',
                    'error' => 'La misión «' . (string) $mission['name'] . '» no tenía un desbloqueo manual activo.',
                ];
            }

            $previousReasonCode = (string) ($existing['reason_code'] ?? '');

            $delStmt = $pdo->prepare(
                'DELETE FROM user_mission_unlocks WHERE user_id = :uid AND mission_id = :mid'
            );
            $delStmt->execute(['uid' => $userId, 'mid' => $missionId]);

            // Comprobar si tras retirar el override la misión queda nuevamente bloqueada
            $mapData = $this->worldService->getWorldMapData((string) $mission['world_slug'], $userId);
            $missionAfter = $this->findMissionInMapData($mapData, $missionId);
            $nowLocked = $missionAfter !== null && (string) ($missionAfter['state'] ?? '') === 'locked';

            if ($nowLocked) {
                $invStmt = $pdo->prepare(
                    "UPDATE game_sessions
                     SET status = 'invalidated'
                     WHERE user_id = :uid AND mission_id = :mid AND status = 'active'"
                );
                $invStmt->execute(['uid' => $userId, 'mid' => $missionId]);
                $invalidatedSessions = $invStmt->rowCount();
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $auditMeta = [
            'user_id' => $userId,
            'player_id' => (string) $user['player_id'],
            'world_id' => (int) $mission['world_id'],
            'mission_id' => $missionId,
            'mission_code' => (string) $mission['code'],
            'now_locked' => $nowLocked,
            'invalidated_sessions' => $invalidatedSessions,
        ];
        if ($previousReasonCode !== '') {
            $auditMeta['previous_reason_code'] = $previousReasonCode;
        }
        if ($cleanNote !== '') {
            $auditMeta['reason_note'] = $cleanNote;
        }

        $this->audit->logAdmin(
            $adminId,
            'admin_mission_unlock_revoked',
            'user',
            (string) $userId,
            $auditMeta,
            $ipAddress
        );

        return [
            'ok' => true,
            'result' => [
                'user_id' => $userId,
                'player_id' => (string) $user['player_id'],
                'nickname' => (string) $user['nickname'],
                'world_id' => (int) $mission['world_id'],
                'mission_id' => $missionId,
                'mission_code' => (string) $mission['code'],
                'mission_name' => (string) $mission['name'],
                'now_locked' => $nowLocked,
                'invalidated_sessions' => $invalidatedSessions,
            ],
        ];
    }

    /**
     * Desbloquea todas las misiones bloqueadas de un mundo (`playable_only` o `all_published`)
     * para un participante concreto en una sola transacción atómica.
     *
     * @return array{ok: bool, error?: string, error_code?: string, result?: array<string, mixed>}
     */
    public function unlockWorldForUser(
        int $userId,
        int $worldId,
        string $scope,
        int $adminId,
        string $reasonCode,
        string $reasonNote = '',
        bool $notifyPlayer = true,
        ?string $ipAddress = null
    ): array {
        if ($userId <= 0) {
            return ['ok' => false, 'error_code' => 'USER_NOT_FOUND', 'error' => 'El participante indicado no existe.'];
        }
        if ($worldId <= 0) {
            return ['ok' => false, 'error_code' => 'WORLD_NOT_FOUND', 'error' => 'El mundo seleccionado no es válido.'];
        }
        if (!self::isValidScope($scope)) {
            return ['ok' => false, 'error_code' => 'INVALID_SCOPE', 'error' => 'El alcance de desbloqueo seleccionado no es válido.'];
        }
        if (!self::isValidReasonCode($reasonCode)) {
            return ['ok' => false, 'error_code' => 'INVALID_REASON', 'error' => 'Selecciona un motivo válido de la lista.'];
        }
        if (!$this->isMigrationReady()) {
            return [
                'ok' => false,
                'error_code' => 'MIGRATION_PENDING',
                'error' => 'La tabla user_mission_unlocks todavía no existe. Importa 011_admin_mission_unlocks.sql en phpMyAdmin.',
            ];
        }

        $cleanNote = self::sanitizeReasonNote($reasonNote);
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        $unlockedCodes = [];
        $unlockedCount = 0;
        $skippedCount = 0;

        try {
            $user = $this->lockUser($pdo, $userId);
            if ($user === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error_code' => 'USER_NOT_FOUND', 'error' => 'La cuenta seleccionada no existe en la base de datos.'];
            }

            $world = $this->fetchActiveWorld($pdo, $worldId);
            if ($world === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error_code' => 'WORLD_NOT_FOUND', 'error' => 'El mundo seleccionado no existe o no está activo.'];
            }

            $mapData = $this->worldService->getWorldMapData((string) $world['slug'], $userId);
            $missions = is_array($mapData['missions'] ?? null) ? $mapData['missions'] : [];

            $insStmt = $pdo->prepare(
                'INSERT IGNORE INTO user_mission_unlocks (
                    user_id, mission_id, unlocked_by_admin_id, reason_code, reason_note, created_at
                 ) VALUES (
                    :uid, :mid, :aid, :rc, :rn, UTC_TIMESTAMP()
                 )'
            );

            foreach ($missions as $m) {
                if ((string) ($m['state'] ?? '') !== 'locked') {
                    $skippedCount++;
                    continue;
                }
                if ($scope === self::SCOPE_PLAYABLE_ONLY && empty($m['playable'])) {
                    $skippedCount++;
                    continue;
                }

                $mid = (int) $m['id'];
                $insStmt->execute([
                    'uid' => $userId,
                    'mid' => $mid,
                    'aid' => $adminId > 0 ? $adminId : null,
                    'rc' => $reasonCode,
                    'rn' => $cleanNote !== '' ? $cleanNote : null,
                ]);

                if ($insStmt->rowCount() > 0) {
                    $unlockedCount++;
                    $unlockedCodes[] = (string) $m['code'];

                    if ($notifyPlayer) {
                        $this->notifications->notify($pdo, $userId, 'mission_admin_unlocked', [
                            'mission_name' => (string) $m['name'],
                            'mission_slug' => (string) $m['slug'],
                            'world_slug' => (string) $world['slug'],
                        ]);
                    }
                } else {
                    $skippedCount++;
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        if ($unlockedCount > 0) {
            $auditMeta = [
                'user_id' => $userId,
                'player_id' => (string) $user['player_id'],
                'world_id' => $worldId,
                'scope' => $scope,
                'reason_code' => $reasonCode,
                'notify_player' => $notifyPlayer,
                'unlocked_count' => $unlockedCount,
                'skipped_count' => $skippedCount,
                'mission_codes' => $unlockedCodes,
            ];
            if ($cleanNote !== '') {
                $auditMeta['reason_note'] = $cleanNote;
            }

            $this->audit->logAdmin(
                $adminId,
                'admin_world_levels_unlocked',
                'user',
                (string) $userId,
                $auditMeta,
                $ipAddress
            );
        }

        return [
            'ok' => true,
            'result' => [
                'user_id' => $userId,
                'player_id' => (string) $user['player_id'],
                'nickname' => (string) $user['nickname'],
                'account_status' => (string) $user['account_status'],
                'world_id' => $worldId,
                'world_name' => (string) $world['name'],
                'scope' => $scope,
                'unlocked_count' => $unlockedCount,
                'skipped_count' => $skippedCount,
                'mission_codes' => $unlockedCodes,
                'notify_player' => $notifyPlayer,
            ],
        ];
    }

    /**
     * Retira todos los desbloqueos manuales de un usuario en un mundo concreto,
     * restaurando su progresión natural e invalidando sesiones activas de misiones rebloqueadas.
     *
     * @return array{ok: bool, error?: string, error_code?: string, result?: array<string, mixed>}
     */
    public function revokeWorldUnlocksForUser(
        int $userId,
        int $worldId,
        int $adminId,
        string $reasonNote = '',
        ?string $ipAddress = null
    ): array {
        if ($userId <= 0) {
            return ['ok' => false, 'error_code' => 'USER_NOT_FOUND', 'error' => 'El participante indicado no existe.'];
        }
        if ($worldId <= 0) {
            return ['ok' => false, 'error_code' => 'WORLD_NOT_FOUND', 'error' => 'El mundo seleccionado no es válido.'];
        }
        if (!$this->isMigrationReady()) {
            return [
                'ok' => false,
                'error_code' => 'MIGRATION_PENDING',
                'error' => 'La tabla user_mission_unlocks todavía no existe. Importa 011_admin_mission_unlocks.sql en phpMyAdmin.',
            ];
        }

        $cleanNote = self::sanitizeReasonNote($reasonNote);
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        $revokedCodes = [];
        $revokedMissionIds = [];
        $invalidatedSessions = 0;

        try {
            $user = $this->lockUser($pdo, $userId);
            if ($user === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error_code' => 'USER_NOT_FOUND', 'error' => 'La cuenta seleccionada no existe en la base de datos.'];
            }

            $world = $this->fetchActiveWorld($pdo, $worldId);
            if ($world === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error_code' => 'WORLD_NOT_FOUND', 'error' => 'El mundo seleccionado no existe o no está activo.'];
            }

            $listStmt = $pdo->prepare(
                'SELECT umu.mission_id, m.code
                 FROM user_mission_unlocks umu
                 INNER JOIN missions m ON m.id = umu.mission_id
                 WHERE umu.user_id = :uid AND m.world_id = :wid
                 ORDER BY m.display_order ASC, m.id ASC
                 FOR UPDATE'
            );
            $listStmt->execute(['uid' => $userId, 'wid' => $worldId]);
            $rows = $listStmt->fetchAll(PDO::FETCH_ASSOC);
            $listStmt->closeCursor();

            if ($rows === []) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error_code' => 'NO_MANUAL_UNLOCKS',
                    'error' => 'Este participante no tiene desbloqueos manuales activos en «' . (string) $world['name'] . '».',
                ];
            }

            foreach ($rows as $row) {
                $mid = (int) $row['mission_id'];
                $revokedMissionIds[$mid] = true;
                $revokedCodes[] = (string) $row['code'];
            }

            $delStmt = $pdo->prepare(
                'DELETE umu
                 FROM user_mission_unlocks umu
                 INNER JOIN missions m ON m.id = umu.mission_id
                 WHERE umu.user_id = :uid AND m.world_id = :wid'
            );
            $delStmt->execute(['uid' => $userId, 'wid' => $worldId]);
            $revokedCount = $delStmt->rowCount();

            // Invalidar sesiones activas de cualquier misión que haya vuelto a estado locked
            $mapDataAfter = $this->worldService->getWorldMapData((string) $world['slug'], $userId);
            $missionsAfter = is_array($mapDataAfter['missions'] ?? null) ? $mapDataAfter['missions'] : [];

            $invStmt = $pdo->prepare(
                "UPDATE game_sessions
                 SET status = 'invalidated'
                 WHERE user_id = :uid AND mission_id = :mid AND status = 'active'"
            );
            foreach ($missionsAfter as $mAfter) {
                $mid = (int) $mAfter['id'];
                if (isset($revokedMissionIds[$mid]) && (string) ($mAfter['state'] ?? '') === 'locked') {
                    $invStmt->execute(['uid' => $userId, 'mid' => $mid]);
                    $invalidatedSessions += $invStmt->rowCount();
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $auditMeta = [
            'user_id' => $userId,
            'player_id' => (string) $user['player_id'],
            'world_id' => $worldId,
            'revoked_count' => $revokedCount,
            'invalidated_sessions' => $invalidatedSessions,
            'mission_codes' => $revokedCodes,
        ];
        if ($cleanNote !== '') {
            $auditMeta['reason_note'] = $cleanNote;
        }

        $this->audit->logAdmin(
            $adminId,
            'admin_world_levels_revoked',
            'user',
            (string) $userId,
            $auditMeta,
            $ipAddress
        );

        return [
            'ok' => true,
            'result' => [
                'user_id' => $userId,
                'player_id' => (string) $user['player_id'],
                'nickname' => (string) $user['nickname'],
                'world_id' => $worldId,
                'world_name' => (string) $world['name'],
                'revoked_count' => $revokedCount,
                'invalidated_sessions' => $invalidatedSessions,
                'mission_codes' => $revokedCodes,
            ],
        ];
    }

    /**
     * Resumen agregado de mundos, misiones, contadores de bloqueo/desbloqueo y lista
     * compacta de participantes elegibles para `/merengue/levels`.
     *
     * @return array<string, mixed>
     */
    public function getLevelsOverview(): array
    {
        $migrationReady = $this->isMigrationReady();
        $pdo = $this->database->getConnection();

        $worldsStmt = $pdo->query(
            "SELECT id, slug, name, subtitle, display_order
             FROM worlds
             WHERE status = 'active'
             ORDER BY display_order ASC, id ASC"
        );
        $rawWorlds = $worldsStmt !== false ? $worldsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $missionsStmt = $pdo->query(
            "SELECT id, world_id, slug, code, name, zone_label, game_module, is_final_stage, display_order
             FROM missions
             WHERE status = 'published'
             ORDER BY world_id ASC, display_order ASC, id ASC"
        );
        $rawMissions = $missionsStmt !== false ? $missionsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $phasesStmt = $pdo->query(
            "SELECT mission_id, phase_code
             FROM mission_phases
             WHERE status = 'active'
             ORDER BY mission_id ASC, display_order ASC, id ASC"
        );
        $phaseCodesByMission = [];
        if ($phasesStmt !== false) {
            foreach ($phasesStmt->fetchAll(PDO::FETCH_ASSOC) as $ph) {
                $phaseCodesByMission[(int) $ph['mission_id']][] = (string) $ph['phase_code'];
            }
        }

        $reqsStmt = $pdo->query(
            'SELECT mr.mission_id, mr.requirement_type, mr.required_mission_id, mr.required_count,
                    mr.description, rm.name AS required_mission_name, rm.code AS required_mission_code
             FROM mission_requirements mr
             LEFT JOIN missions rm ON rm.id = mr.required_mission_id
             ORDER BY mr.mission_id ASC, mr.id ASC'
        );
        $reqsByMission = [];
        if ($reqsStmt !== false) {
            foreach ($reqsStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $reqsByMission[(int) $r['mission_id']][] = $r;
            }
        }

        // Lista compacta de participantes elegibles (activos primero)
        $usersStmt = $pdo->query(
            "SELECT id, player_id, nickname, account_status
             FROM users
             ORDER BY
                CASE account_status
                    WHEN 'active' THEN 0
                    WHEN 'pending_verification' THEN 1
                    ELSE 2
                END ASC,
                nickname_normalized ASC,
                id ASC"
        );
        $rawUsers = $usersStmt !== false ? $usersStmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $users = [];
        $activeUserIds = [];
        foreach ($rawUsers as $u) {
            $uid = (int) $u['id'];
            $status = (string) $u['account_status'];
            if ($status === 'active') {
                $activeUserIds[$uid] = true;
            }
            $users[] = [
                'id' => $uid,
                'player_id' => (string) $u['player_id'],
                'nickname' => (string) $u['nickname'],
                'account_status' => $status,
            ];
        }

        // Progreso completado global por usuario y misión (sin N+1)
        $completedByUser = [];
        $completedCountByMission = [];
        $umpStmt = $pdo->query(
            "SELECT ump.user_id, ump.mission_id, m.world_id
             FROM user_mission_progress ump
             INNER JOIN missions m ON m.id = ump.mission_id AND m.status = 'published'
             WHERE ump.status = 'completed'"
        );
        $completedWorldCountByUser = [];
        if ($umpStmt !== false) {
            foreach ($umpStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $uid = (int) $row['user_id'];
                $mid = (int) $row['mission_id'];
                $wid = (int) $row['world_id'];
                $completedByUser[$uid][$mid] = true;
                $completedCountByMission[$mid] = ($completedCountByMission[$mid] ?? 0) + 1;
                $completedWorldCountByUser[$uid][$wid] = ($completedWorldCountByUser[$uid][$wid] ?? 0) + 1;
            }
        }

        // Desbloqueos manuales vigentes por usuario y misión
        $manualByUser = [];
        $manualCountByMission = [];
        $totalManualUnlocks = 0;
        if ($migrationReady) {
            try {
                $umuStmt = $pdo->query('SELECT user_id, mission_id FROM user_mission_unlocks');
                if ($umuStmt !== false) {
                    foreach ($umuStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $uid = (int) $row['user_id'];
                        $mid = (int) $row['mission_id'];
                        $manualByUser[$uid][$mid] = true;
                        $manualCountByMission[$mid] = ($manualCountByMission[$mid] ?? 0) + 1;
                        $totalManualUnlocks++;
                    }
                }
            } catch (PDOException) {
                $migrationReady = false;
            }
        }

        $missionsByWorld = [];
        $totalMissions = 0;
        $playableMissions = 0;

        foreach ($rawMissions as $m) {
            $mid = (int) $m['id'];
            $wid = (int) $m['world_id'];
            $phaseCodes = $phaseCodesByMission[$mid] ?? [];
            $playable = $this->worldService->isModuleInstalled(
                is_string($m['game_module']) ? $m['game_module'] : null,
                $phaseCodes
            );
            $reqs = $reqsByMission[$mid] ?? [];
            $hasRequirements = $reqs !== [];

            // Evaluar exactamente cuántos usuarios activos tienen esta misión actualmente bloqueada
            $lockedActiveCount = 0;
            if ($hasRequirements) {
                foreach ($activeUserIds as $uid => $_) {
                    if (isset($completedByUser[$uid][$mid]) || isset($manualByUser[$uid][$mid])) {
                        continue;
                    }
                    $userWorldDone = (int) ($completedWorldCountByUser[$uid][$wid] ?? 0);
                    $userCompletedSet = $completedByUser[$uid] ?? [];
                    if (!$this->meetsRequirements($reqs, $userCompletedSet, $userWorldDone)) {
                        $lockedActiveCount++;
                    }
                }
            }

            $totalMissions++;
            if ($playable) {
                $playableMissions++;
            }

            $missionsByWorld[$wid][] = [
                'id' => $mid,
                'world_id' => $wid,
                'slug' => (string) $m['slug'],
                'code' => (string) $m['code'],
                'name' => (string) $m['name'],
                'zone_label' => (string) ($m['zone_label'] ?? ''),
                'is_final_stage' => !empty($m['is_final_stage']),
                'playable' => $playable,
                'has_requirements' => $hasRequirements,
                'requirements_summary' => $this->buildRequirementsSummary($reqs),
                'completed_count' => (int) ($completedCountByMission[$mid] ?? 0),
                'manual_unlocks_count' => (int) ($manualCountByMission[$mid] ?? 0),
                'locked_active_users_count' => $lockedActiveCount,
            ];
        }

        $worlds = [];
        foreach ($rawWorlds as $w) {
            $wid = (int) $w['id'];
            $wMissions = $missionsByWorld[$wid] ?? [];
            $wManualTotal = 0;
            $wPlayableLocked = 0;
            $wAllLocked = 0;

            foreach ($wMissions as $wm) {
                $wManualTotal += (int) $wm['manual_unlocks_count'];
                if ((int) $wm['locked_active_users_count'] > 0) {
                    $wAllLocked++;
                    if (!empty($wm['playable'])) {
                        $wPlayableLocked++;
                    }
                }
            }

            $worlds[] = [
                'id' => $wid,
                'slug' => (string) $w['slug'],
                'name' => (string) $w['name'],
                'subtitle' => (string) ($w['subtitle'] ?? ''),
                'missions' => $wMissions,
                'manual_unlocks_total' => $wManualTotal,
                'playable_missions_with_locked_users' => $wPlayableLocked,
                'missions_with_locked_users' => $wAllLocked,
            ];
        }

        return [
            'migration_ready' => $migrationReady,
            'worlds' => $worlds,
            'users' => $users,
            'summary' => [
                'total_users' => count($users),
                'active_users' => count($activeUserIds),
                'total_missions' => $totalMissions,
                'playable_missions' => $playableMissions,
                'total_manual_unlocks' => $totalManualUnlocks,
            ],
        ];
    }

    /**
     * Desbloqueo masivo para todos los participantes activos o una selección manual.
     *
     * @param array<string, mixed> $options
     * @return array{ok: bool, error?: string, error_code?: string, result?: array<string, mixed>}
     */
    public function bulkUnlock(array $options, int $adminId, ?string $ipAddress = null): array
    {
        if (!$this->isMigrationReady()) {
            return [
                'ok' => false,
                'error_code' => 'MIGRATION_PENDING',
                'error' => 'La tabla user_mission_unlocks todavía no existe. Importa 011_admin_mission_unlocks.sql en phpMyAdmin.',
            ];
        }

        $targetType = (string) ($options['target_type'] ?? '');
        $missionId = (int) ($options['mission_id'] ?? 0);
        $worldId = (int) ($options['world_id'] ?? 0);
        $scope = (string) ($options['scope'] ?? self::SCOPE_PLAYABLE_ONLY);
        $segment = (string) ($options['segment'] ?? self::SEGMENT_ALL_ACTIVE);
        $rawUserIds = is_array($options['user_ids'] ?? null) ? $options['user_ids'] : [];
        $reasonCode = (string) ($options['reason_code'] ?? '');
        $cleanNote = self::sanitizeReasonNote((string) ($options['reason_note'] ?? ''));
        $notifyPlayer = !empty($options['notify_player']);

        if (!in_array($targetType, ['mission', 'world'], true)) {
            return ['ok' => false, 'error_code' => 'INVALID_TARGET', 'error' => 'Selecciona un nivel o mundo objetivo válido.'];
        }
        if ($targetType === 'world' && !self::isValidScope($scope)) {
            return ['ok' => false, 'error_code' => 'INVALID_SCOPE', 'error' => 'El alcance de desbloqueo seleccionado no es válido.'];
        }
        if (!self::isValidSegment($segment)) {
            return ['ok' => false, 'error_code' => 'INVALID_SEGMENT', 'error' => 'El segmento de destinatarios seleccionado no es válido.'];
        }
        if (!self::isValidReasonCode($reasonCode)) {
            return ['ok' => false, 'error_code' => 'INVALID_REASON', 'error' => 'Selecciona un motivo válido de la lista.'];
        }

        $pdo = $this->database->getConnection();
        $targetResolution = $this->resolveBulkTargetMissions($pdo, $targetType, $missionId, $worldId, $targetType === 'world' ? $scope : null);
        if (!$targetResolution['ok']) {
            return $targetResolution;
        }

        /** @var array<int, array<string, mixed>> $targetMissions */
        $targetMissions = $targetResolution['missions'];
        $resolvedWorldId = (int) $targetResolution['world_id'];
        $resolvedWorldSlug = (string) $targetResolution['world_slug'];
        $resolvedTargetLabel = (string) $targetResolution['label'];
        $singleMissionCode = $targetResolution['mission_code'];

        $targetUsers = $this->resolveTargetUsers($pdo, $segment, $rawUserIds);
        if (!$targetUsers['ok']) {
            return $targetUsers;
        }
        /** @var array<int, array<string, mixed>> $users */
        $users = $targetUsers['users'];
        $userIds = array_map(static fn (array $u): int => (int) $u['id'], $users);

        if ($targetMissions === [] || $userIds === []) {
            return [
                'ok' => true,
                'result' => [
                    'target_label' => $resolvedTargetLabel,
                    'target_users_count' => count($userIds),
                    'affected_users' => 0,
                    'unlocked_count' => 0,
                    'skipped_count' => 0,
                    'notify_player' => $notifyPlayer,
                ],
            ];
        }

        $targetMissionIds = array_map(static fn (array $m): int => (int) $m['id'], $targetMissions);

        // Requisitos de las misiones objetivo
        $reqsByMission = $this->fetchRequirementsByMissionIds($pdo, $targetMissionIds);

        $pdo->beginTransaction();

        $unlockedCount = 0;
        $skippedCount = 0;
        $affectedUsersSet = [];

        try {
            // Progreso completado en el mundo para todos los usuarios objetivo
            $userPlaceholders = implode(',', array_fill(0, count($userIds), '?'));
            $compStmt = $pdo->prepare(
                "SELECT ump.user_id, ump.mission_id
                 FROM user_mission_progress ump
                 INNER JOIN missions m ON m.id = ump.mission_id AND m.status = 'published'
                 WHERE ump.user_id IN ({$userPlaceholders})
                   AND m.world_id = ?
                   AND ump.status = 'completed'"
            );
            $compStmt->execute(array_merge($userIds, [$resolvedWorldId]));
            $completedByUser = [];
            foreach ($compStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $completedByUser[(int) $row['user_id']][(int) $row['mission_id']] = true;
            }
            $compStmt->closeCursor();

            // Overrides manuales ya existentes
            $missionPlaceholders = implode(',', array_fill(0, count($targetMissionIds), '?'));
            $existStmt = $pdo->prepare(
                "SELECT user_id, mission_id
                 FROM user_mission_unlocks
                 WHERE user_id IN ({$userPlaceholders})
                   AND mission_id IN ({$missionPlaceholders})"
            );
            $existStmt->execute(array_merge($userIds, $targetMissionIds));
            $existingManual = [];
            foreach ($existStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $existingManual[(int) $row['user_id']][(int) $row['mission_id']] = true;
            }
            $existStmt->closeCursor();

            $insStmt = $pdo->prepare(
                'INSERT IGNORE INTO user_mission_unlocks (
                    user_id, mission_id, unlocked_by_admin_id, reason_code, reason_note, created_at
                 ) VALUES (
                    :uid, :mid, :aid, :rc, :rn, UTC_TIMESTAMP()
                 )'
            );

            foreach ($userIds as $uid) {
                $userCompleted = $completedByUser[$uid] ?? [];
                $userWorldDoneCount = count($userCompleted);

                foreach ($targetMissions as $m) {
                    $mid = (int) $m['id'];

                    if (isset($userCompleted[$mid]) || isset($existingManual[$uid][$mid])) {
                        $skippedCount++;
                        continue;
                    }

                    $reqs = $reqsByMission[$mid] ?? [];
                    if ($this->meetsRequirements($reqs, $userCompleted, $userWorldDoneCount)) {
                        $skippedCount++;
                        continue;
                    }

                    $insStmt->execute([
                        'uid' => $uid,
                        'mid' => $mid,
                        'aid' => $adminId > 0 ? $adminId : null,
                        'rc' => $reasonCode,
                        'rn' => $cleanNote !== '' ? $cleanNote : null,
                    ]);

                    if ($insStmt->rowCount() > 0) {
                        $unlockedCount++;
                        $affectedUsersSet[$uid] = true;

                        if ($notifyPlayer) {
                            $this->notifications->notify($pdo, $uid, 'mission_admin_unlocked', [
                                'mission_name' => (string) $m['name'],
                                'mission_slug' => (string) $m['slug'],
                                'world_slug' => $resolvedWorldSlug,
                            ]);
                        }
                    } else {
                        $skippedCount++;
                    }
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $affectedUsersCount = count($affectedUsersSet);

        $auditMeta = [
            'target_type' => $targetType,
            'world_id' => $resolvedWorldId,
            'segment' => $segment,
            'reason_code' => $reasonCode,
            'notify_player' => $notifyPlayer,
            'target_users_count' => count($userIds),
            'affected_users' => $affectedUsersCount,
            'unlocked_count' => $unlockedCount,
            'skipped_count' => $skippedCount,
        ];
        if ($targetType === 'mission') {
            $auditMeta['mission_id'] = $missionId;
            if ($singleMissionCode !== null) {
                $auditMeta['mission_code'] = $singleMissionCode;
            }
        } else {
            $auditMeta['scope'] = $scope;
        }
        if ($cleanNote !== '') {
            $auditMeta['reason_note'] = $cleanNote;
        }

        $this->audit->logAdmin(
            $adminId,
            'admin_bulk_levels_unlocked',
            $targetType === 'mission' ? 'mission' : 'world',
            (string) ($targetType === 'mission' ? $missionId : $resolvedWorldId),
            $auditMeta,
            $ipAddress
        );

        return [
            'ok' => true,
            'result' => [
                'target_label' => $resolvedTargetLabel,
                'target_users_count' => count($userIds),
                'affected_users' => $affectedUsersCount,
                'unlocked_count' => $unlockedCount,
                'skipped_count' => $skippedCount,
                'notify_player' => $notifyPlayer,
            ],
        ];
    }

    /**
     * Retirada masiva de desbloqueos manuales de una misión o de todo un mundo para el segmento elegido.
     * Invalida sesiones activas de quienes vuelvan a quedar bloqueados sin afectar al progreso real.
     *
     * @param array<string, mixed> $options
     * @return array{ok: bool, error?: string, error_code?: string, result?: array<string, mixed>}
     */
    public function bulkRevoke(array $options, int $adminId, ?string $ipAddress = null): array
    {
        if (!$this->isMigrationReady()) {
            return [
                'ok' => false,
                'error_code' => 'MIGRATION_PENDING',
                'error' => 'La tabla user_mission_unlocks todavía no existe. Importa 011_admin_mission_unlocks.sql en phpMyAdmin.',
            ];
        }

        $targetType = (string) ($options['target_type'] ?? '');
        $missionId = (int) ($options['mission_id'] ?? 0);
        $worldId = (int) ($options['world_id'] ?? 0);
        $segment = (string) ($options['segment'] ?? self::SEGMENT_ALL_ACTIVE);
        $rawUserIds = is_array($options['user_ids'] ?? null) ? $options['user_ids'] : [];
        $cleanNote = self::sanitizeReasonNote((string) ($options['reason_note'] ?? ''));

        if (!in_array($targetType, ['mission', 'world'], true)) {
            return ['ok' => false, 'error_code' => 'INVALID_TARGET', 'error' => 'Selecciona un nivel o mundo objetivo válido.'];
        }
        if (!self::isValidSegment($segment)) {
            return ['ok' => false, 'error_code' => 'INVALID_SEGMENT', 'error' => 'El segmento de destinatarios seleccionado no es válido.'];
        }

        $pdo = $this->database->getConnection();
        $targetResolution = $this->resolveBulkTargetMissions($pdo, $targetType, $missionId, $worldId, null);
        if (!$targetResolution['ok']) {
            return $targetResolution;
        }

        /** @var array<int, array<string, mixed>> $targetMissions */
        $targetMissions = $targetResolution['missions'];
        $resolvedWorldId = (int) $targetResolution['world_id'];
        $resolvedTargetLabel = (string) $targetResolution['label'];
        $singleMissionCode = $targetResolution['mission_code'];

        $targetUsers = $this->resolveTargetUsers($pdo, $segment, $rawUserIds);
        if (!$targetUsers['ok']) {
            return $targetUsers;
        }
        /** @var array<int, array<string, mixed>> $users */
        $users = $targetUsers['users'];
        $userIds = array_map(static fn (array $u): int => (int) $u['id'], $users);

        if ($targetMissions === [] || $userIds === []) {
            return [
                'ok' => true,
                'result' => [
                    'target_label' => $resolvedTargetLabel,
                    'affected_users' => 0,
                    'revoked_count' => 0,
                    'invalidated_sessions' => 0,
                ],
            ];
        }

        $targetMissionIds = array_map(static fn (array $m): int => (int) $m['id'], $targetMissions);
        $reqsByMission = $this->fetchRequirementsByMissionIds($pdo, $targetMissionIds);

        $pdo->beginTransaction();

        $revokedCount = 0;
        $invalidatedSessions = 0;
        $affectedUsersSet = [];

        try {
            $userPlaceholders = implode(',', array_fill(0, count($userIds), '?'));
            $missionPlaceholders = implode(',', array_fill(0, count($targetMissionIds), '?'));
            $pairBindings = array_merge($userIds, $targetMissionIds);

            $existStmt = $pdo->prepare(
                "SELECT user_id, mission_id
                 FROM user_mission_unlocks
                 WHERE user_id IN ({$userPlaceholders})
                   AND mission_id IN ({$missionPlaceholders})
                 FOR UPDATE"
            );
            $existStmt->execute($pairBindings);
            $existingPairs = $existStmt->fetchAll(PDO::FETCH_ASSOC);
            $existStmt->closeCursor();

            if ($existingPairs !== []) {
                $delStmt = $pdo->prepare(
                    "DELETE FROM user_mission_unlocks
                     WHERE user_id IN ({$userPlaceholders})
                       AND mission_id IN ({$missionPlaceholders})"
                );
                $delStmt->execute($pairBindings);
                $revokedCount = $delStmt->rowCount();

                $affectedUserIds = [];
                foreach ($existingPairs as $pair) {
                    $uid = (int) $pair['user_id'];
                    $affectedUsersSet[$uid] = true;
                    $affectedUserIds[$uid] = $uid;
                }
                $affectedUserIdList = array_values($affectedUserIds);

                // Consultar progreso completado en el mundo de los usuarios afectados
                $affPlaceholders = implode(',', array_fill(0, count($affectedUserIdList), '?'));
                $compStmt = $pdo->prepare(
                    "SELECT ump.user_id, ump.mission_id
                     FROM user_mission_progress ump
                     INNER JOIN missions m ON m.id = ump.mission_id AND m.status = 'published'
                     WHERE ump.user_id IN ({$affPlaceholders})
                       AND m.world_id = ?
                       AND ump.status = 'completed'"
                );
                $compStmt->execute(array_merge($affectedUserIdList, [$resolvedWorldId]));
                $completedByUser = [];
                foreach ($compStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $completedByUser[(int) $row['user_id']][(int) $row['mission_id']] = true;
                }
                $compStmt->closeCursor();

                $invStmt = $pdo->prepare(
                    "UPDATE game_sessions
                     SET status = 'invalidated'
                     WHERE user_id = :uid AND mission_id = :mid AND status = 'active'"
                );

                foreach ($existingPairs as $pair) {
                    $uid = (int) $pair['user_id'];
                    $mid = (int) $pair['mission_id'];
                    $userCompleted = $completedByUser[$uid] ?? [];
                    if (isset($userCompleted[$mid])) {
                        continue;
                    }
                    $reqs = $reqsByMission[$mid] ?? [];
                    if (!$this->meetsRequirements($reqs, $userCompleted, count($userCompleted))) {
                        $invStmt->execute(['uid' => $uid, 'mid' => $mid]);
                        $invalidatedSessions += $invStmt->rowCount();
                    }
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $affectedUsersCount = count($affectedUsersSet);

        $auditMeta = [
            'target_type' => $targetType,
            'world_id' => $resolvedWorldId,
            'segment' => $segment,
            'affected_users' => $affectedUsersCount,
            'revoked_count' => $revokedCount,
            'invalidated_sessions' => $invalidatedSessions,
        ];
        if ($targetType === 'mission') {
            $auditMeta['mission_id'] = $missionId;
            if ($singleMissionCode !== null) {
                $auditMeta['mission_code'] = $singleMissionCode;
            }
        }
        if ($cleanNote !== '') {
            $auditMeta['reason_note'] = $cleanNote;
        }

        $this->audit->logAdmin(
            $adminId,
            'admin_bulk_levels_revoked',
            $targetType === 'mission' ? 'mission' : 'world',
            (string) ($targetType === 'mission' ? $missionId : $resolvedWorldId),
            $auditMeta,
            $ipAddress
        );

        return [
            'ok' => true,
            'result' => [
                'target_label' => $resolvedTargetLabel,
                'affected_users' => $affectedUsersCount,
                'revoked_count' => $revokedCount,
                'invalidated_sessions' => $invalidatedSessions,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lockUser(PDO $pdo, int $userId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT id, player_id, nickname, account_status
             FROM users
             WHERE id = :id
             FOR UPDATE'
        );
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchPublishedMission(PDO $pdo, int $missionId): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT m.id, m.world_id, m.slug, m.code, m.name, m.game_module,
                    w.slug AS world_slug, w.name AS world_name
             FROM missions m
             INNER JOIN worlds w ON w.id = m.world_id
             WHERE m.id = :mid AND m.status = 'published' AND w.status = 'active'
             LIMIT 1"
        );
        $stmt->execute(['mid' => $missionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchActiveWorld(PDO $pdo, int $worldId): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT id, slug, name
             FROM worlds
             WHERE id = :wid AND status = 'active'
             LIMIT 1"
        );
        $stmt->execute(['wid' => $worldId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed>|null $mapData
     * @return array<string, mixed>|null
     */
    private function findMissionInMapData(?array $mapData, int $missionId): ?array
    {
        if (!is_array($mapData) || !is_array($mapData['missions'] ?? null)) {
            return null;
        }
        foreach ($mapData['missions'] as $m) {
            if ((int) ($m['id'] ?? 0) === $missionId) {
                return $m;
            }
        }
        return null;
    }

    /**
     * @return array{ok: bool, error?: string, error_code?: string, world_id?: int, world_slug?: string, label?: string, mission_code?: ?string, missions?: array<int, array<string, mixed>>}
     */
    private function resolveBulkTargetMissions(
        PDO $pdo,
        string $targetType,
        int $missionId,
        int $worldId,
        ?string $scope
    ): array {
        if ($targetType === 'mission') {
            if ($missionId <= 0) {
                return ['ok' => false, 'error_code' => 'MISSION_NOT_FOUND', 'error' => 'Selecciona una misión válida.'];
            }
            $mission = $this->fetchPublishedMission($pdo, $missionId);
            if ($mission === null) {
                return ['ok' => false, 'error_code' => 'MISSION_NOT_FOUND', 'error' => 'La misión seleccionada no existe o no está publicada.'];
            }

            return [
                'ok' => true,
                'world_id' => (int) $mission['world_id'],
                'world_slug' => (string) $mission['world_slug'],
                'label' => (string) $mission['code'] . ' · ' . (string) $mission['name'],
                'mission_code' => (string) $mission['code'],
                'missions' => [$mission],
            ];
        }

        if ($worldId <= 0) {
            return ['ok' => false, 'error_code' => 'WORLD_NOT_FOUND', 'error' => 'Selecciona un mundo válido.'];
        }
        $world = $this->fetchActiveWorld($pdo, $worldId);
        if ($world === null) {
            return ['ok' => false, 'error_code' => 'WORLD_NOT_FOUND', 'error' => 'El mundo seleccionado no existe o no está activo.'];
        }

        $mStmt = $pdo->prepare(
            "SELECT id, world_id, slug, code, name, game_module
             FROM missions
             WHERE world_id = :wid AND status = 'published'
             ORDER BY display_order ASC, id ASC"
        );
        $mStmt->execute(['wid' => $worldId]);
        $allMissions = $mStmt->fetchAll(PDO::FETCH_ASSOC);
        $mStmt->closeCursor();

        if ($scope === self::SCOPE_PLAYABLE_ONLY && $allMissions !== []) {
            $mIds = array_map(static fn (array $m): int => (int) $m['id'], $allMissions);
            $phPlaceholders = implode(',', array_fill(0, count($mIds), '?'));
            $phStmt = $pdo->prepare(
                "SELECT mission_id, phase_code
                 FROM mission_phases
                 WHERE mission_id IN ({$phPlaceholders}) AND status = 'active'
                 ORDER BY mission_id ASC, display_order ASC, id ASC"
            );
            $phStmt->execute($mIds);
            $phasesByMission = [];
            foreach ($phStmt->fetchAll(PDO::FETCH_ASSOC) as $ph) {
                $phasesByMission[(int) $ph['mission_id']][] = (string) $ph['phase_code'];
            }
            $phStmt->closeCursor();

            $filtered = [];
            foreach ($allMissions as $m) {
                $mid = (int) $m['id'];
                if ($this->worldService->isModuleInstalled(is_string($m['game_module']) ? $m['game_module'] : null, $phasesByMission[$mid] ?? [])) {
                    $filtered[] = $m;
                }
            }
            $allMissions = $filtered;
        }

        $scopeSuffix = match ($scope) {
            self::SCOPE_PLAYABLE_ONLY => ' (solo jugables)',
            self::SCOPE_ALL_PUBLISHED => ' (todas las misiones)',
            default => ' (todos los niveles)',
        };

        return [
            'ok' => true,
            'world_id' => $worldId,
            'world_slug' => (string) $world['slug'],
            'label' => (string) $world['name'] . $scopeSuffix,
            'mission_code' => null,
            'missions' => $allMissions,
        ];
    }

    /**
     * @param array<int, mixed> $rawUserIds
     * @return array{ok: bool, error?: string, error_code?: string, users?: array<int, array<string, mixed>>}
     */
    private function resolveTargetUsers(PDO $pdo, string $segment, array $rawUserIds): array
    {
        if ($segment === self::SEGMENT_ALL_ACTIVE) {
            $stmt = $pdo->query(
                "SELECT id, player_id, nickname, account_status
                 FROM users
                 WHERE account_status = 'active'
                 ORDER BY id ASC"
            );
            $users = $stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            return ['ok' => true, 'users' => $users];
        }

        $cleanIds = [];
        foreach ($rawUserIds as $raw) {
            if (is_int($raw) && $raw > 0) {
                $cleanIds[$raw] = $raw;
            } elseif (is_string($raw) && ctype_digit(trim($raw)) && (int) trim($raw) > 0) {
                $val = (int) trim($raw);
                $cleanIds[$val] = $val;
            }
        }
        $idList = array_values($cleanIds);

        if ($idList === []) {
            return [
                'ok' => false,
                'error_code' => 'USERS_REQUIRED',
                'error' => 'Selecciona al menos un participante para aplicar esta operación.',
            ];
        }

        $placeholders = implode(',', array_fill(0, count($idList), '?'));
        $stmt = $pdo->prepare(
            "SELECT id, player_id, nickname, account_status
             FROM users
             WHERE id IN ({$placeholders})
             ORDER BY id ASC"
        );
        $stmt->execute($idList);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        if ($users === []) {
            return [
                'ok' => false,
                'error_code' => 'USERS_NOT_FOUND',
                'error' => 'Ninguno de los participantes seleccionados existe en la base de datos.',
            ];
        }

        return ['ok' => true, 'users' => $users];
    }

    /**
     * @param array<int, int> $missionIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function fetchRequirementsByMissionIds(PDO $pdo, array $missionIds): array
    {
        if ($missionIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($missionIds), '?'));
        $stmt = $pdo->prepare(
            "SELECT mission_id, requirement_type, required_mission_id, required_count
             FROM mission_requirements
             WHERE mission_id IN ({$placeholders})"
        );
        $stmt->execute($missionIds);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['mission_id']][] = $row;
        }
        $stmt->closeCursor();
        return $map;
    }

    /**
     * @param array<int, array<string, mixed>> $requirements
     * @param array<int, bool> $completedMissionSet
     */
    private function meetsRequirements(array $requirements, array $completedMissionSet, int $completedWorldCount): bool
    {
        foreach ($requirements as $req) {
            $type = (string) ($req['requirement_type'] ?? '');
            if ($type === 'mission_completed' && $req['required_mission_id'] !== null) {
                if (!isset($completedMissionSet[(int) $req['required_mission_id']])) {
                    return false;
                }
            } elseif ($type === 'min_world_missions_completed' && $req['required_count'] !== null) {
                if ($completedWorldCount < (int) $req['required_count']) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * @param array<int, array<string, mixed>> $requirements
     */
    private function buildRequirementsSummary(array $requirements): string
    {
        if ($requirements === []) {
            return 'Nivel inicial (sin requisitos)';
        }
        $parts = [];
        foreach ($requirements as $req) {
            $type = (string) ($req['requirement_type'] ?? '');
            if ($type === 'mission_completed') {
                $code = is_string($req['required_mission_code'] ?? null) ? trim($req['required_mission_code']) : '';
                $name = is_string($req['required_mission_name'] ?? null) ? trim($req['required_mission_name']) : '';
                if ($code !== '' && $name !== '') {
                    $parts[] = $code . ' (' . $name . ')';
                } elseif ($name !== '') {
                    $parts[] = $name;
                } else {
                    $parts[] = (string) ($req['description'] ?? 'Misión previa');
                }
            } elseif ($type === 'min_world_missions_completed' && $req['required_count'] !== null) {
                $parts[] = 'Completar ' . (int) $req['required_count'] . ' misiones del mundo';
            }
        }
        if (count($parts) > 2) {
            return 'Completar ' . count($parts) . ' misiones previas';
        }
        return 'Requiere: ' . implode(', ', $parts);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchUserUnlockHistory(PDO $pdo, int $userId, int $limit): array
    {
        $safeLimit = max(1, min(50, $limit));
        $placeholders = [];
        $bindings = ['tid' => (string) $userId];
        foreach (self::USER_HISTORY_ACTIONS as $idx => $act) {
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

        // Mapa de códigos -> nombres de misiones y mundos para presentación legible
        $missionNamesByCode = [];
        $worldNamesById = [];
        try {
            $mStmt = $pdo->query('SELECT code, name FROM missions');
            if ($mStmt !== false) {
                foreach ($mStmt->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                    $missionNamesByCode[(string) $mr['code']] = (string) $mr['name'];
                }
            }
            $wStmt = $pdo->query('SELECT id, name FROM worlds');
            if ($wStmt !== false) {
                foreach ($wStmt->fetchAll(PDO::FETCH_ASSOC) as $wr) {
                    $worldNamesById[(int) $wr['id']] = (string) $wr['name'];
                }
            }
        } catch (PDOException) {
            // Degradación silenciosa
        }

        $items = [];
        foreach ($rawRows as $row) {
            $action = (string) ($row['action'] ?? '');
            $meta = $this->decodeMetadataJson($row['metadata_json'] ?? null);

            $isUnlock = in_array($action, ['admin_mission_unlocked', 'admin_world_levels_unlocked'], true);
            $actionLabel = match ($action) {
                'admin_mission_unlocked' => 'Desbloqueado',
                'admin_world_levels_unlocked' => 'Desbloqueo de mundo',
                'admin_mission_unlock_revoked' => 'Retirado',
                'admin_world_levels_revoked' => 'Mundo restaurado',
                default => $action,
            };

            $targetSummary = '—';
            if (in_array($action, ['admin_mission_unlocked', 'admin_mission_unlock_revoked'], true)) {
                $mCode = is_string($meta['mission_code'] ?? null) ? trim($meta['mission_code']) : '';
                if ($mCode !== '') {
                    $mName = $missionNamesByCode[$mCode] ?? '';
                    $targetSummary = $mName !== '' ? "{$mCode} · {$mName}" : $mCode;
                } elseif (isset($meta['mission_id'])) {
                    $targetSummary = 'Misión #' . (int) $meta['mission_id'];
                }
            } else {
                $wid = isset($meta['world_id']) ? (int) $meta['world_id'] : 0;
                $wName = $worldNamesById[$wid] ?? ($wid > 0 ? "Mundo #{$wid}" : 'Mundo');
                $codes = is_array($meta['mission_codes'] ?? null) ? $meta['mission_codes'] : [];
                $cnt = $isUnlock
                    ? (int) ($meta['unlocked_count'] ?? count($codes))
                    : (int) ($meta['revoked_count'] ?? count($codes));
                $codesText = $codes !== [] ? (' (' . implode(', ', array_slice(array_map('strval', $codes), 0, 5)) . (count($codes) > 5 ? '…' : '') . ')') : '';
                $targetSummary = "{$wName} · {$cnt} " . ($cnt === 1 ? 'nivel' : 'niveles') . $codesText;
            }

            $reasonCode = is_string($meta['reason_code'] ?? null) ? trim($meta['reason_code']) : '';
            $reasonLabel = $reasonCode !== ''
                ? self::resolveReasonLabel($reasonCode)
                : ($isUnlock ? 'Sin motivo' : 'Restauración a progresión natural');
            $reasonNote = is_string($meta['reason_note'] ?? null) ? self::sanitizeReasonNote($meta['reason_note']) : '';
            $invalidatedSessions = isset($meta['invalidated_sessions']) ? (int) $meta['invalidated_sessions'] : null;

            $adminName = is_string($row['admin_display_name'] ?? null) && trim((string) $row['admin_display_name']) !== ''
                ? trim((string) $row['admin_display_name'])
                : ($row['actor_admin_id'] !== null ? ('Admin #' . (int) $row['actor_admin_id']) : 'Administrador');

            $createdAt = is_string($row['created_at'] ?? null) ? $row['created_at'] : null;

            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'action' => $action,
                'is_unlock' => $isUnlock,
                'action_label' => $actionLabel,
                'target_summary' => $targetSummary,
                'reason_code' => $reasonCode,
                'reason_label' => $reasonLabel,
                'reason_note' => $reasonNote,
                'invalidated_sessions' => $invalidatedSessions,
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
}
