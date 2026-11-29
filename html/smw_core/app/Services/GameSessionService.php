<?php
declare(strict_types=1);

namespace SMW\Services;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use PDO;
use SMW\Core\Database;

final class GameSessionService
{
    private const SESSION_TTL_MINUTES = 45;
    private const MAX_HEARTBEAT_CREDIT_SECONDS = 65;

    public function __construct(
        private readonly Database $database,
        private readonly WorldService $worldService,
        private readonly GameChallengeRegistry $challenges,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Inicia una sesión de juego validada en servidor para una fase concreta.
     *
     * @return array<string, mixed>
     */
    public function startPhaseSession(
        int $userId,
        string $worldSlug,
        string $missionSlug,
        string $phaseCode,
        ?string $ipAddress = null
    ): array {
        $detail = $this->worldService->getMissionDetail($worldSlug, $missionSlug, $userId);
        if ($detail === null) {
            return ['ok' => false, 'status' => 404, 'code' => 'MISSION_NOT_FOUND', 'message' => 'Misión no encontrada.'];
        }

        $mission = $detail['mission'];
        if (!$mission['unlocked']) {
            return ['ok' => false, 'status' => 403, 'code' => 'MISSION_LOCKED', 'message' => 'Esta misión todavía está bloqueada.'];
        }

        $gameModule = is_string($mission['game_module']) ? $mission['game_module'] : '';
        if (!$mission['playable'] || $gameModule === '') {
            return ['ok' => false, 'status' => 409, 'code' => 'GAME_NOT_READY', 'message' => 'El minijuego de esta misión está en preparación.'];
        }

        $targetPhase = null;
        foreach ($mission['phases'] as $ph) {
            if ((string) $ph['phase_code'] === $phaseCode) {
                $targetPhase = $ph;
                break;
            }
        }

        if ($targetPhase === null) {
            return ['ok' => false, 'status' => 404, 'code' => 'PHASE_NOT_FOUND', 'message' => 'Fase no encontrada en esta misión.'];
        }

        if ((string) $targetPhase['state'] === 'locked') {
            return ['ok' => false, 'status' => 403, 'code' => 'PHASE_LOCKED', 'message' => 'Completa primero la fase anterior de esta misión.'];
        }

        if ((string) $targetPhase['state'] === 'completed' && !$mission['is_repeatable']) {
            return ['ok' => false, 'status' => 409, 'code' => 'PHASE_NOT_REPEATABLE', 'message' => 'Esta fase ya se completó y no admite repetición.'];
        }

        $missionId = (int) $mission['id'];
        $phaseId = (int) $targetPhase['id'];

        $pdo = $this->database->getConnection();

        $cfgStmt = $pdo->prepare('SELECT config_json FROM mission_phases WHERE id = :pid LIMIT 1');
        $cfgStmt->execute(['pid' => $phaseId]);
        $rawCfg = $cfgStmt->fetchColumn();
        $cfgStmt->closeCursor();
        $phaseConfig = [];
        if (is_string($rawCfg) && $rawCfg !== '') {
            $decodedCfg = json_decode($rawCfg, true);
            if (is_array($decodedCfg)) {
                $phaseConfig = $decodedCfg;
            }
        }

        $generated = $this->challenges->createChallenge($gameModule, $phaseCode, $phaseConfig);
        $challengeJson = json_encode([
            'game_module' => $gameModule,
            'phase_code' => $phaseCode,
            'server_secret' => $generated['server_secret'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $expiresAt = $nowUtc->modify('+' . self::SESSION_TTL_MINUTES . ' minutes')->format('Y-m-d H:i:s');

        $pdo->beginTransaction();
        try {
            // Invalidar sesiones previas activas del mismo usuario y fase
            $invStmt = $pdo->prepare(
                "UPDATE game_sessions
                 SET status = 'invalidated'
                 WHERE user_id = :uid AND phase_id = :pid AND status = 'active'"
            );
            $invStmt->execute(['uid' => $userId, 'pid' => $phaseId]);

            $insSess = $pdo->prepare(
                "INSERT INTO game_sessions (user_id, mission_id, phase_id, session_token_hash, challenge_json, status, created_at, expires_at)
                 VALUES (:uid, :mid, :pid, :hash, :challenge, 'active', UTC_TIMESTAMP(), :exp)"
            );
            $insSess->execute([
                'uid' => $userId,
                'mid' => $missionId,
                'pid' => $phaseId,
                'hash' => $tokenHash,
                'challenge' => $challengeJson,
                'exp' => $expiresAt,
            ]);
            $sessionId = (int) $pdo->lastInsertId();

            // Registrar inicio de misión y fase sin degradar estado si ya estaba completada
            $upsertMission = $pdo->prepare(
                "INSERT INTO user_mission_progress (user_id, mission_id, status, attempts_count, started_at, updated_at)
                 VALUES (:uid, :mid, 'in_progress', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE
                     attempts_count = attempts_count + 1,
                     updated_at = UTC_TIMESTAMP()"
            );
            $upsertMission->execute(['uid' => $userId, 'mid' => $missionId]);

            $upsertPhase = $pdo->prepare(
                "INSERT INTO user_phase_progress (user_id, mission_id, phase_id, status, started_at, updated_at)
                 VALUES (:uid, :mid, :pid, 'in_progress', UTC_TIMESTAMP(), UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE
                     updated_at = UTC_TIMESTAMP()"
            );
            $upsertPhase->execute(['uid' => $userId, 'mid' => $missionId, 'pid' => $phaseId]);

            // Registrar actividad diaria (inicio de sesión) y última conexión de forma segura
            $this->recordDailySessionStartSafe($pdo, $userId);

            $pdo->commit();

            $this->audit->log($userId, 'game_session_started', 'mission_phase', (string) $phaseId, [
                'mission_slug' => $missionSlug,
                'phase_code' => $phaseCode,
                'session_id' => $sessionId,
            ], $ipAddress);

            return [
                'ok' => true,
                'status' => 200,
                'data' => [
                    'session_token' => $plainToken,
                    'expires_at' => $expiresAt,
                    'world_slug' => $worldSlug,
                    'mission_slug' => $missionSlug,
                    'mission_name' => (string) $mission['name'],
                    'phase_code' => $phaseCode,
                    'phase_name' => (string) $targetPhase['name'],
                    'phase_order' => (int) $targetPhase['display_order'],
                    'total_phases' => (int) $mission['total_phases'],
                    'game_module' => $gameModule,
                    'challenge' => $generated['client_payload'],
                ],
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Registra un latido (heartbeat) de tiempo activo de juego validado en servidor.
     * El servidor acota el incremento con el tiempo real transcurrido y un techo de 65 segundos.
     *
     * @return array<string, mixed>
     */
    public function recordHeartbeat(
        int $userId,
        string $sessionToken,
        int $deltaSeconds,
        ?string $ipAddress = null
    ): array {
        $cleanToken = trim($sessionToken);
        if ($cleanToken === '' || strlen($cleanToken) < 32 || ctype_xdigit($cleanToken) === false) {
            return ['ok' => false, 'status' => 400, 'code' => 'INVALID_SESSION_TOKEN', 'message' => 'Token de sesión de juego no válido.'];
        }

        $requestedDelta = max(0, min($deltaSeconds, self::MAX_HEARTBEAT_CREDIT_SECONDS));
        $tokenHash = hash('sha256', $cleanToken);
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id, user_id, status, active_seconds, last_heartbeat_at, created_at, expires_at
                 FROM game_sessions
                 WHERE session_token_hash = :hash
                 FOR UPDATE'
            );
            $stmt->execute(['hash' => $tokenHash]);
            $session = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if (!is_array($session) || (int) $session['user_id'] !== $userId) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'code' => 'SESSION_NOT_FOUND', 'message' => 'No se ha encontrado la sesión de partida.'];
            }

            if ((string) $session['status'] !== 'active') {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 409, 'code' => 'SESSION_INACTIVE', 'message' => 'La sesión de partida ya no está activa.'];
            }

            $utc = new DateTimeZone('UTC');
            $now = new DateTimeImmutable('now', $utc);
            $nowUtcStr = $now->format('Y-m-d H:i:s');
            $expiresAt = new DateTimeImmutable((string) $session['expires_at'], $utc);

            if ($expiresAt <= $now) {
                $expStmt = $pdo->prepare("UPDATE game_sessions SET status = 'expired' WHERE id = :id");
                $expStmt->execute(['id' => (int) $session['id']]);
                $pdo->commit();
                return ['ok' => false, 'status' => 410, 'code' => 'SESSION_EXPIRED', 'message' => 'La sesión de partida ha caducado.'];
            }

            $referenceStr = is_string($session['last_heartbeat_at']) && $session['last_heartbeat_at'] !== ''
                ? $session['last_heartbeat_at']
                : (string) $session['created_at'];
            $referenceTime = new DateTimeImmutable($referenceStr, $utc);
            $serverElapsed = max(0, $now->getTimestamp() - $referenceTime->getTimestamp());

            $credited = min($requestedDelta, $serverElapsed, self::MAX_HEARTBEAT_CREDIT_SECONDS);
            $sessionId = (int) $session['id'];
            $newActiveSeconds = (int) ($session['active_seconds'] ?? 0) + $credited;

            if ($credited > 0) {
                $updSession = $pdo->prepare(
                    'UPDATE game_sessions
                     SET active_seconds = active_seconds + :delta,
                         last_heartbeat_at = :now_utc
                     WHERE id = :id'
                );
                $updSession->execute([
                    'delta' => $credited,
                    'now_utc' => $nowUtcStr,
                    'id' => $sessionId,
                ]);

                $this->applyUserAndDailyPlaytime($pdo, $userId, $credited, $nowUtcStr);
            } else {
                $touchUser = $pdo->prepare(
                    'UPDATE users SET last_seen_at = :now_utc WHERE id = :uid'
                );
                $touchUser->execute([
                    'now_utc' => $nowUtcStr,
                    'uid' => $userId,
                ]);
            }

            $pdo->commit();

            return [
                'ok' => true,
                'status' => 200,
                'data' => [
                    'credited_seconds' => $credited,
                    'session_active_seconds' => $newActiveSeconds,
                ],
            ];
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($this->isMissingSchemaError($e)) {
                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => [
                        'credited_seconds' => 0,
                        'session_active_seconds' => 0,
                        'migration_pending' => true,
                    ],
                ];
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Valida en servidor la solución enviada por el jugador y actualiza progreso, fragmentos, recompensas y desbloqueos.
     *
     * @param array<string, mixed> $submission
     * @return array<string, mixed>
     */
    public function submitPhaseResult(
        int $userId,
        string $sessionToken,
        string $eventId,
        array $submission,
        ?string $ipAddress = null
    ): array {
        $cleanToken = trim($sessionToken);
        if ($cleanToken === '' || strlen($cleanToken) < 32 || ctype_xdigit($cleanToken) === false) {
            return ['ok' => false, 'status' => 400, 'code' => 'INVALID_SESSION_TOKEN', 'message' => 'Token de sesión de juego no válido.'];
        }

        $cleanEventId = trim($eventId);
        if ($cleanEventId === '' || strlen($cleanEventId) > 64) {
            $cleanEventId = bin2hex(random_bytes(8));
        }

        $tokenHash = hash('sha256', $cleanToken);
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                "SELECT gs.id, gs.user_id, gs.mission_id, gs.phase_id, gs.challenge_json, gs.last_event_id,
                        gs.status, gs.created_at, gs.expires_at,
                        m.slug AS mission_slug, m.name AS mission_name, m.world_id, m.game_module,
                        m.reward_first_time_only, w.slug AS world_slug,
                        mp.phase_code, mp.name AS phase_name, mp.fragment_code, mp.min_duration_seconds
                 FROM game_sessions gs
                 INNER JOIN missions m ON m.id = gs.mission_id
                 INNER JOIN worlds w ON w.id = m.world_id
                 INNER JOIN mission_phases mp ON mp.id = gs.phase_id
                 WHERE gs.session_token_hash = :hash
                 FOR UPDATE"
            );
            $stmt->execute(['hash' => $tokenHash]);
            $session = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if (!is_array($session) || (int) $session['user_id'] !== $userId) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'code' => 'SESSION_NOT_FOUND', 'message' => 'No se ha encontrado la sesión de partida.'];
            }

            if ((string) $session['status'] === 'completed') {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 409, 'code' => 'SESSION_ALREADY_COMPLETED', 'message' => 'Esta sesión de fase ya fue completada.'];
            }

            if ((string) $session['status'] !== 'active') {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 409, 'code' => 'SESSION_INACTIVE', 'message' => 'La sesión de partida ya no está activa. Inicia la fase de nuevo.'];
            }

            if ($session['last_event_id'] !== null && hash_equals((string) $session['last_event_id'], $cleanEventId)) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 409, 'code' => 'DUPLICATE_EVENT', 'message' => 'Evento duplicado detectado.'];
            }

            $utc = new DateTimeZone('UTC');
            $now = new DateTimeImmutable('now', $utc);
            $expiresAt = new DateTimeImmutable((string) $session['expires_at'], $utc);
            if ($expiresAt <= $now) {
                $expStmt = $pdo->prepare("UPDATE game_sessions SET status = 'expired' WHERE id = :id");
                $expStmt->execute(['id' => (int) $session['id']]);
                $pdo->commit();
                return ['ok' => false, 'status' => 410, 'code' => 'SESSION_EXPIRED', 'message' => 'La sesión de partida ha caducado. Reinicia la fase para volver a jugar.'];
            }

            $createdAt = new DateTimeImmutable((string) $session['created_at'], $utc);
            $elapsed = $now->getTimestamp() - $createdAt->getTimestamp();
            $minDuration = max(0, (int) $session['min_duration_seconds']);
            if ($elapsed < $minDuration) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'status' => 422,
                    'code' => 'TOO_FAST',
                    'message' => '¡Demasiado rápido! Tómate un segundo para revisar tu respuesta con calma.',
                ];
            }

            $challengeData = [];
            try {
                $decoded = json_decode((string) $session['challenge_json'], true, 512, JSON_THROW_ON_ERROR);
                if (is_array($decoded)) {
                    $challengeData = $decoded;
                }
            } catch (JsonException) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 500, 'code' => 'CORRUPT_CHALLENGE', 'message' => 'No se pudo leer el reto de la sesión.'];
            }

            $gameModule = (string) ($challengeData['game_module'] ?? $session['game_module'] ?? '');
            $phaseCode = (string) ($challengeData['phase_code'] ?? $session['phase_code'] ?? '');
            $serverSecret = is_array($challengeData['server_secret'] ?? null) ? $challengeData['server_secret'] : [];

            $validation = $this->challenges->validateSubmission($gameModule, $phaseCode, $serverSecret, $submission);

            if (!$validation['ok']) {
                $updEvt = $pdo->prepare('UPDATE game_sessions SET last_event_id = :evt WHERE id = :id');
                $updEvt->execute(['evt' => $cleanEventId, 'id' => (int) $session['id']]);
                $pdo->commit();

                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => [
                        'validated' => false,
                        'feedback' => $validation['feedback'],
                        'score' => 0,
                    ],
                ];
            }

            $sessionId = (int) $session['id'];
            $missionId = (int) $session['mission_id'];
            $phaseId = (int) $session['phase_id'];
            $worldId = (int) $session['world_id'];
            $score = max(0, (int) $validation['score']);
            $fragmentCode = (string) $session['fragment_code'];

            // Comprobar estado previo de fase y misión para notificaciones sin duplicar
            $prevPhaseStmt = $pdo->prepare(
                'SELECT status FROM user_phase_progress WHERE user_id = :uid AND phase_id = :pid LIMIT 1'
            );
            $prevPhaseStmt->execute(['uid' => $userId, 'pid' => $phaseId]);
            $wasPhaseCompleted = (string) $prevPhaseStmt->fetchColumn() === 'completed';
            $prevPhaseStmt->closeCursor();

            $prevMissionStmt = $pdo->prepare(
                'SELECT status FROM user_mission_progress WHERE user_id = :uid AND mission_id = :mid LIMIT 1'
            );
            $prevMissionStmt->execute(['uid' => $userId, 'mid' => $missionId]);
            $wasMissionCompleted = (string) $prevMissionStmt->fetchColumn() === 'completed';
            $prevMissionStmt->closeCursor();

            // Marcar sesión completada
            $compSess = $pdo->prepare(
                "UPDATE game_sessions
                 SET status = 'completed', last_event_id = :evt, completed_at = UTC_TIMESTAMP()
                 WHERE id = :id"
            );
            $compSess->execute(['evt' => $cleanEventId, 'id' => $sessionId]);

            // Consolidar tramo final de tiempo activo desde el último heartbeat (topeado a 65 s)
            $this->consolidateFinalSessionPlaytimeSafe($pdo, $sessionId, $userId, (string) $session['created_at'], $now);

            $validationRef = hash('sha256', "{$sessionId}|{$userId}|{$phaseId}|{$fragmentCode}|" . (string) $session['created_at']);

            // Guardar progreso de la fase
            $savePhase = $pdo->prepare(
                "INSERT INTO user_phase_progress (
                    user_id, mission_id, phase_id, status, score, fragment_obtained, validation_reference,
                    started_at, completed_at, updated_at
                 ) VALUES (
                    :uid, :mid, :pid, 'completed', :score, :frag, :vref,
                    UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP()
                 )
                 ON DUPLICATE KEY UPDATE
                    status = 'completed',
                    score = GREATEST(COALESCE(score, 0), VALUES(score)),
                    fragment_obtained = COALESCE(fragment_obtained, VALUES(fragment_obtained)),
                    validation_reference = VALUES(validation_reference),
                    completed_at = COALESCE(completed_at, UTC_TIMESTAMP()),
                    updated_at = UTC_TIMESTAMP()"
            );
            $savePhase->execute([
                'uid' => $userId,
                'mid' => $missionId,
                'pid' => $phaseId,
                'score' => $score,
                'frag' => $fragmentCode,
                'vref' => $validationRef,
            ]);

            if (!$wasPhaseCompleted) {
                $this->notifications->notify($pdo, $userId, 'phase_completed', [
                    'mission_name' => (string) $session['mission_name'],
                    'phase_name' => (string) $session['phase_name'],
                    'fragment_code' => $fragmentCode,
                ]);
            }

            // Comprobar si todas las fases activas de la misión están ya completadas
            $totPhStmt = $pdo->prepare("SELECT COUNT(*) FROM mission_phases WHERE mission_id = :mid AND status = 'active'");
            $totPhStmt->execute(['mid' => $missionId]);
            $totalPhases = (int) $totPhStmt->fetchColumn();
            $totPhStmt->closeCursor();

            $donePhStmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM user_phase_progress upp
                 INNER JOIN mission_phases mp ON mp.id = upp.phase_id
                 WHERE upp.user_id = :uid AND upp.mission_id = :mid AND upp.status = 'completed' AND mp.status = 'active'"
            );
            $donePhStmt->execute(['uid' => $userId, 'mid' => $missionId]);
            $completedPhases = (int) $donePhStmt->fetchColumn();
            $donePhStmt->closeCursor();

            $missionCompletedNow = $totalPhases > 0 && $completedPhases >= $totalPhases;
            $newlyUnlockedMissions = [];
            $rewardsAwarded = [];

            if ($missionCompletedNow) {
                $sumScoreStmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(score), 0) FROM user_phase_progress WHERE user_id = :uid AND mission_id = :mid AND status = 'completed'"
                );
                $sumScoreStmt->execute(['uid' => $userId, 'mid' => $missionId]);
                $missionScore = (int) $sumScoreStmt->fetchColumn();
                $sumScoreStmt->closeCursor();

                $saveMission = $pdo->prepare(
                    "INSERT INTO user_mission_progress (user_id, mission_id, status, attempts_count, best_score, started_at, completed_at, updated_at)
                     VALUES (:uid, :mid, 'completed', 1, :score, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())
                     ON DUPLICATE KEY UPDATE
                        status = 'completed',
                        best_score = GREATEST(COALESCE(best_score, 0), VALUES(best_score)),
                        completed_at = COALESCE(completed_at, UTC_TIMESTAMP()),
                        updated_at = UTC_TIMESTAMP()"
                );
                $saveMission->execute(['uid' => $userId, 'mid' => $missionId, 'score' => $missionScore]);

                // Otorgar recompensas de la misión
                $rewStmt = $pdo->prepare(
                    "SELECT id, reward_code, title, description, reward_type, icon_key
                     FROM game_rewards
                     WHERE mission_id = :mid AND phase_id IS NULL AND status = 'active'"
                );
                $rewStmt->execute(['mid' => $missionId]);
                $missionRewards = $rewStmt->fetchAll(PDO::FETCH_ASSOC);
                $rewStmt->closeCursor();

                $insRew = $pdo->prepare(
                    'INSERT IGNORE INTO user_rewards (user_id, reward_id, obtained_at) VALUES (:uid, :rid, UTC_TIMESTAMP())'
                );
                foreach ($missionRewards as $rew) {
                    $insRew->execute(['uid' => $userId, 'rid' => (int) $rew['id']]);
                    if ($insRew->rowCount() > 0) {
                        $rewardsAwarded[] = [
                            'title' => (string) $rew['title'],
                            'reward_type' => (string) $rew['reward_type'],
                            'icon_key' => (string) $rew['icon_key'],
                        ];
                    }
                }

                if (!$wasMissionCompleted) {
                    $this->notifications->notify($pdo, $userId, 'mission_completed', [
                        'mission_name' => (string) $session['mission_name'],
                        'mission_slug' => (string) $session['mission_slug'],
                    ]);

                    // Detectar qué misiones dependientes de esta misión quedan ahora desbloqueadas
                    $newlyUnlockedMissions = $this->findNewlyUnlockedMissions($pdo, $userId, $worldId, $missionId);
                    foreach ($newlyUnlockedMissions as $unlocked) {
                        $this->notifications->notify($pdo, $userId, 'mission_unlocked', [
                            'mission_name' => $unlocked['name'],
                            'mission_slug' => $unlocked['slug'],
                        ]);
                    }
                }
            }

            // Buscar siguiente fase pendiente de la misma misión
            $nextPhaseStmt = $pdo->prepare(
                "SELECT mp.phase_code, mp.name
                 FROM mission_phases mp
                 LEFT JOIN user_phase_progress upp ON upp.phase_id = mp.id AND upp.user_id = :uid
                 WHERE mp.mission_id = :mid AND mp.status = 'active'
                   AND (upp.status IS NULL OR upp.status <> 'completed')
                 ORDER BY mp.display_order ASC, mp.id ASC
                 LIMIT 1"
            );
            $nextPhaseStmt->execute(['uid' => $userId, 'mid' => $missionId]);
            $nextPhase = $nextPhaseStmt->fetch(PDO::FETCH_ASSOC);
            $nextPhaseStmt->closeCursor();

            $pdo->commit();

            $this->audit->log($userId, 'phase_completed', 'mission_phase', (string) $phaseId, [
                'mission_slug' => (string) $session['mission_slug'],
                'phase_code' => $phaseCode,
                'fragment_code' => $fragmentCode,
                'mission_completed' => $missionCompletedNow,
            ], $ipAddress);

            return [
                'ok' => true,
                'status' => 200,
                'data' => [
                    'validated' => true,
                    'feedback' => $validation['feedback'],
                    'score' => $score,
                    'fragment_code' => $fragmentCode,
                    'mission_completed' => $missionCompletedNow,
                    'newly_completed_mission' => $missionCompletedNow && !$wasMissionCompleted,
                    'rewards_awarded' => $rewardsAwarded,
                    'newly_unlocked_missions' => $newlyUnlockedMissions,
                    'next_phase' => is_array($nextPhase) ? [
                        'phase_code' => (string) $nextPhase['phase_code'],
                        'name' => (string) $nextPhase['name'],
                    ] : null,
                    'world_url' => '/worlds/' . (string) $session['world_slug'],
                    'mission_url' => '/worlds/' . (string) $session['world_slug'] . '/missions/' . (string) $session['mission_slug'],
                ],
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array<int, array{id: int, slug: string, name: string}>
     */
    private function findNewlyUnlockedMissions(PDO $pdo, int $userId, int $worldId, int $justCompletedMissionId): array
    {
        $candStmt = $pdo->prepare(
            "SELECT DISTINCT m.id, m.slug, m.name
             FROM mission_requirements mr
             INNER JOIN missions m ON m.id = mr.mission_id
             WHERE mr.required_mission_id = :just_done
               AND m.world_id = :wid
               AND m.status = 'published'"
        );
        $candStmt->execute(['just_done' => $justCompletedMissionId, 'wid' => $worldId]);
        $candidates = $candStmt->fetchAll(PDO::FETCH_ASSOC);
        $candStmt->closeCursor();

        if ($candidates === []) {
            return [];
        }

        $compStmt = $pdo->prepare(
            "SELECT mission_id FROM user_mission_progress WHERE user_id = :uid AND status = 'completed'"
        );
        $compStmt->execute(['uid' => $userId]);
        $completedSet = [];
        foreach ($compStmt->fetchAll(PDO::FETCH_COLUMN) as $mid) {
            $completedSet[(int) $mid] = true;
        }
        $compStmt->closeCursor();

        // Excluir misiones ya abiertas manualmente por administración para evitar notificaciones duplicadas
        $manualUnlockedSet = [];
        try {
            $pdo->exec('SAVEPOINT smw_manual_unlocks_check');
            $umuStmt = $pdo->prepare(
                'SELECT mission_id FROM user_mission_unlocks WHERE user_id = :uid'
            );
            $umuStmt->execute(['uid' => $userId]);
            foreach ($umuStmt->fetchAll(PDO::FETCH_COLUMN) as $umid) {
                $manualUnlockedSet[(int) $umid] = true;
            }
            $umuStmt->closeCursor();
            $pdo->exec('RELEASE SAVEPOINT smw_manual_unlocks_check');
        } catch (\PDOException $e) {
            try {
                $pdo->exec('ROLLBACK TO SAVEPOINT smw_manual_unlocks_check');
                $pdo->exec('RELEASE SAVEPOINT smw_manual_unlocks_check');
            } catch (\Throwable) {
                // Ignorar si no existe el savepoint
            }
            if (!$this->isMissingSchemaError($e)) {
                throw $e;
            }
        }

        $reqCheck = $pdo->prepare(
            'SELECT requirement_type, required_mission_id, required_count FROM mission_requirements WHERE mission_id = :mid'
        );

        $unlocked = [];
        foreach ($candidates as $cand) {
            $cid = (int) $cand['id'];
            if (isset($completedSet[$cid]) || isset($manualUnlockedSet[$cid])) {
                continue;
            }
            $reqCheck->execute(['mid' => $cid]);
            $reqs = $reqCheck->fetchAll(PDO::FETCH_ASSOC);
            $reqCheck->closeCursor();

            $allMet = true;
            foreach ($reqs as $r) {
                if ((string) $r['requirement_type'] === 'mission_completed' && $r['required_mission_id'] !== null) {
                    if (!isset($completedSet[(int) $r['required_mission_id']])) {
                        $allMet = false;
                        break;
                    }
                }
            }
            if ($allMet) {
                $unlocked[] = [
                    'id' => $cid,
                    'slug' => (string) $cand['slug'],
                    'name' => (string) $cand['name'],
                ];
            }
        }

        return $unlocked;
    }

    private function recordDailySessionStartSafe(PDO $pdo, int $userId): void
    {
        try {
            $pdo->exec('SAVEPOINT smw_telemetry_start');
            $playDate = $this->currentPlayDate();

            $updUser = $pdo->prepare('UPDATE users SET last_seen_at = UTC_TIMESTAMP() WHERE id = :uid');
            $updUser->execute(['uid' => $userId]);

            $insDaily = $pdo->prepare(
                'INSERT INTO user_playtime_daily (user_id, play_date, active_seconds, sessions_count, updated_at)
                 VALUES (:uid, :play_date, 0, 1, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE
                     sessions_count = sessions_count + 1,
                     updated_at = UTC_TIMESTAMP()'
            );
            $insDaily->execute(['uid' => $userId, 'play_date' => $playDate]);

            $pdo->exec('RELEASE SAVEPOINT smw_telemetry_start');
        } catch (\PDOException $e) {
            try {
                $pdo->exec('ROLLBACK TO SAVEPOINT smw_telemetry_start');
                $pdo->exec('RELEASE SAVEPOINT smw_telemetry_start');
            } catch (\Throwable) {
                // Ignorar si no existe el savepoint
            }
            if (!$this->isMissingSchemaError($e)) {
                throw $e;
            }
        }
    }

    private function consolidateFinalSessionPlaytimeSafe(
        PDO $pdo,
        int $sessionId,
        int $userId,
        string $createdAtStr,
        DateTimeImmutable $nowUtc
    ): void {
        try {
            $pdo->exec('SAVEPOINT smw_telemetry_submit');

            $hbStmt = $pdo->prepare('SELECT last_heartbeat_at FROM game_sessions WHERE id = :id LIMIT 1');
            $hbStmt->execute(['id' => $sessionId]);
            $lastHb = $hbStmt->fetchColumn();
            $hbStmt->closeCursor();

            $utc = new DateTimeZone('UTC');
            $refStr = is_string($lastHb) && $lastHb !== '' ? $lastHb : $createdAtStr;
            $refTime = new DateTimeImmutable($refStr, $utc);
            $finalDelta = min(max(0, $nowUtc->getTimestamp() - $refTime->getTimestamp()), self::MAX_HEARTBEAT_CREDIT_SECONDS);
            $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');

            $updSess = $pdo->prepare(
                'UPDATE game_sessions
                 SET active_seconds = active_seconds + :delta,
                     last_heartbeat_at = :now_utc
                 WHERE id = :id'
            );
            $updSess->execute([
                'delta' => $finalDelta,
                'now_utc' => $nowUtcStr,
                'id' => $sessionId,
            ]);

            if ($finalDelta > 0) {
                $this->applyUserAndDailyPlaytime($pdo, $userId, $finalDelta, $nowUtcStr);
            } else {
                $touch = $pdo->prepare('UPDATE users SET last_seen_at = :now_utc WHERE id = :uid');
                $touch->execute(['now_utc' => $nowUtcStr, 'uid' => $userId]);
            }

            $pdo->exec('RELEASE SAVEPOINT smw_telemetry_submit');
        } catch (\PDOException $e) {
            try {
                $pdo->exec('ROLLBACK TO SAVEPOINT smw_telemetry_submit');
                $pdo->exec('RELEASE SAVEPOINT smw_telemetry_submit');
            } catch (\Throwable) {
                // Ignorar si no existe el savepoint
            }
            if (!$this->isMissingSchemaError($e)) {
                throw $e;
            }
        }
    }

    private function applyUserAndDailyPlaytime(PDO $pdo, int $userId, int $deltaSeconds, string $nowUtcStr): void
    {
        $updUser = $pdo->prepare(
            'UPDATE users
             SET total_play_seconds = total_play_seconds + :delta,
                 last_seen_at = :now_utc
             WHERE id = :uid'
        );
        $updUser->execute([
            'delta' => $deltaSeconds,
            'now_utc' => $nowUtcStr,
            'uid' => $userId,
        ]);

        $playDate = $this->currentPlayDate();
        $insDaily = $pdo->prepare(
            'INSERT INTO user_playtime_daily (user_id, play_date, active_seconds, sessions_count, updated_at)
             VALUES (:uid, :play_date, :delta, 0, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE
                 active_seconds = active_seconds + VALUES(active_seconds),
                 updated_at = UTC_TIMESTAMP()'
        );
        $insDaily->execute([
            'uid' => $userId,
            'play_date' => $playDate,
            'delta' => $deltaSeconds,
        ]);
    }

    private function currentPlayDate(): string
    {
        $tzName = date_default_timezone_get();
        if ($tzName === '') {
            $tzName = 'Europe/Madrid';
        }
        return (new DateTimeImmutable('now', new DateTimeZone($tzName)))->format('Y-m-d');
    }

    private function isMissingSchemaError(\PDOException $e): bool
    {
        $sqlState = (string) $e->getCode();
        $msg = $e->getMessage();
        return $sqlState === '42S02'
            || $sqlState === '42S22'
            || str_contains($msg, 'Unknown column')
            || str_contains($msg, "doesn't exist");
    }
}
