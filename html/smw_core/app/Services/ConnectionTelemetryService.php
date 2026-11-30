<?php
declare(strict_types=1);

namespace SMW\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Core\Logger;
use SMW\Core\Request;

/**
 * Servicio central de telemetría ligera de conexiones, tiempo real de uso en app/PWA,
 * detección de dispositivos/resoluciones y retención respetuosa de IPs sin Cron.
 *
 * - Degrada con seguridad si la migración `014_user_connections_and_devices.sql` aún no existe.
 * - Valida y acota el tiempo de uso en servidor (anti-manipulación y anti-doble-conteo multi-pestaña).
 * - Nunca expone IPs ni historial de conexiones en rutas públicas ni APIs de jugadores.
 */
final class ConnectionTelemetryService
{
    private const SESSION_CONN_TOKEN_KEY = '_smw_conn_token';
    private const SESSION_CONN_TOUCH_KEY = '_smw_conn_touch';
    private const RETENTION_BATCH_LIMIT = 500;
    private const RETENTION_STAMP_FILENAME = 'telemetry_retention.stamp';

    private ?bool $schemaReadyCache = null;
    private ?bool $userColumnsReadyCache = null;

    public function __construct(
        private readonly Database $database,
        private readonly Config $config,
        private readonly DeviceDetector $deviceDetector,
        private readonly Logger $logger,
        private readonly ?AuditLogger $audit = null
    ) {
    }

    public function isEnabled(): bool
    {
        return (bool) $this->config->get('telemetry.enabled', true);
    }

    public function idleTimeoutSeconds(): int
    {
        $minutes = (int) $this->config->get('telemetry.idle_timeout_minutes', 30);
        return max(300, min(86400, $minutes * 60));
    }

    public function heartbeatIntervalSeconds(): int
    {
        $seconds = (int) $this->config->get('telemetry.heartbeat_interval_seconds', 60);
        return max(15, min(300, $seconds));
    }

    public function maxHeartbeatDeltaSeconds(): int
    {
        $seconds = (int) $this->config->get('telemetry.max_heartbeat_delta_seconds', 75);
        return max(15, min(180, $seconds));
    }

    public function ipRetentionDays(): int
    {
        return max(0, (int) $this->config->get('telemetry.ip_retention_days', 180));
    }

    public function connectionRetentionDays(): int
    {
        return max(0, (int) $this->config->get('telemetry.connection_retention_days', 0));
    }

    /**
     * Comprueba si la tabla `user_connections` ya está creada en MySQL.
     */
    public function isSchemaReady(): bool
    {
        if ($this->schemaReadyCache !== null) {
            return $this->schemaReadyCache;
        }

        try {
            $pdo = $this->database->getConnection();
            $stmt = $pdo->query("SHOW TABLES LIKE 'user_connections'");
            $exists = $stmt !== false && $stmt->fetchColumn() !== false;
            if ($stmt !== false) {
                $stmt->closeCursor();
            }
            $this->schemaReadyCache = $exists;
            return $exists;
        } catch (\Throwable) {
            $this->schemaReadyCache = false;
            return false;
        }
    }

    /**
     * Comprueba si las columnas nuevas de `users` (migración 014) ya existen.
     */
    public function areUserColumnsReady(): bool
    {
        if ($this->userColumnsReadyCache !== null) {
            return $this->userColumnsReadyCache;
        }

        try {
            $pdo = $this->database->getConnection();
            $stmt = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'total_app_seconds'");
            $exists = $stmt !== false && $stmt->fetchColumn() !== false;
            if ($stmt !== false) {
                $stmt->closeCursor();
            }
            $this->userColumnsReadyCache = $exists;
            return $exists;
        } catch (\Throwable) {
            $this->userColumnsReadyCache = false;
            return false;
        }
    }

    /**
     * Abre una nueva conexión explícita tras login o activación/registro con sesión.
     * Cierra cualquier conexión previa vinculada a la misma sesión PHP (`superseded`).
     */
    public function recordLogin(
        int $userId,
        Request $request,
        ?string $refreshFamilyId = null,
        string $reason = 'login'
    ): void {
        if ($userId <= 0 || !$this->isEnabled() || !$this->isSchemaReady()) {
            return;
        }

        $safeReason = in_array($reason, ['login', 'register'], true) ? $reason : 'login';
        $previousToken = $this->getSessionConnectionToken();

        try {
            $pdo = $this->database->getConnection();
            $ip = $this->resolveClientIp($request);
            $ipAnon = Request::anonymizeIp($ip);
            $device = $this->deviceDetector->detect($request);

            $pdo->beginTransaction();

            if ($previousToken !== null) {
                $closePrev = $pdo->prepare(
                    "UPDATE user_connections
                     SET is_active = 0,
                         ended_at = last_activity_at,
                         end_reason = 'superseded'
                     WHERE connection_token = :tok
                       AND is_active = 1"
                );
                $closePrev->execute(['tok' => $previousToken]);
            }

            $token = $this->insertConnection($pdo, $userId, $refreshFamilyId, $safeReason, $device, $ip, $ipAnon);
            $this->updateUserDeviceSnapshotSafe($pdo, $userId, 0, $device, $ip);

            $pdo->commit();

            $this->setSessionConnectionToken($token);
            $this->markSessionTouch($userId, $ip);
        } catch (\Throwable $e) {
            try {
                $pdo = $this->database->getConnection();
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (\Throwable) {
            }
            $this->logger->error('Error al registrar conexión en login.', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Asegura que exista una conexión activa coherente durante la navegación autenticada
     * con throttling ligero para no escribir en BD en cada petición.
     */
    public function touchSessionActivity(
        int $userId,
        Request $request,
        ?string $refreshFamilyId = null
    ): void {
        if ($userId <= 0 || !$this->isEnabled() || !$this->isSchemaReady()) {
            return;
        }

        $ip = $this->resolveClientIp($request);
        $sessionToken = $this->getSessionConnectionToken();

        if ($sessionToken !== null && !$this->shouldTouchNow($userId, $ip)) {
            return;
        }

        try {
            $pdo = $this->database->getConnection();
            $ipAnon = Request::anonymizeIp($ip);
            $device = $this->deviceDetector->detect($request);
            $idleLimit = $this->idleTimeoutSeconds();
            $nowUtc = $this->nowUtc();
            $nowStr = $nowUtc->format('Y-m-d H:i:s');
            $nowTs = $nowUtc->getTimestamp();

            $pdo->beginTransaction();

            $active = $this->findActiveConnectionForUpdate($pdo, $userId, $sessionToken, $refreshFamilyId, $ip);

            if ($active === null) {
                $newToken = $this->insertConnection($pdo, $userId, $refreshFamilyId, 'session_resume', $device, $ip, $ipAnon);
                $this->updateUserDeviceSnapshotSafe($pdo, $userId, 0, $device, $ip);
                $pdo->commit();

                $this->setSessionConnectionToken($newToken);
                $this->markSessionTouch($userId, $ip);
                return;
            }

            $idleSeconds = $this->elapsedSecondsSince((string) $active['last_activity_at'], $nowTs);
            if ($idleSeconds > $idleLimit) {
                $this->closeConnectionRow($pdo, (int) $active['id'], 'idle_timeout', true);
                $newToken = $this->insertConnection($pdo, $userId, $refreshFamilyId, 'idle_timeout', $device, $ip, $ipAnon);
                $this->updateUserDeviceSnapshotSafe($pdo, $userId, 0, $device, $ip);
                $pdo->commit();

                $this->setSessionConnectionToken($newToken);
                $this->markSessionTouch($userId, $ip);
                return;
            }

            $ipChanged = $this->hasIpChanged($active['ip_address'] ?? null, $ip);
            $deviceChanged = !$ipChanged && $this->hasSubstantialDeviceChange($active, $device, false, $nowTs);

            if ($ipChanged || $deviceChanged) {
                $this->closeConnectionRow($pdo, (int) $active['id'], 'superseded', true);
                $startReason = $ipChanged ? 'ip_change' : 'device_change';
                $newToken = $this->insertConnection($pdo, $userId, $refreshFamilyId, $startReason, $device, $ip, $ipAnon);
                $this->updateUserDeviceSnapshotSafe($pdo, $userId, 0, $device, $ip);
                $pdo->commit();

                $this->setSessionConnectionToken($newToken);
                $this->markSessionTouch($userId, $ip);
                return;
            }

            // Continuar la misma conexión sin crear nueva fila
            $upd = $pdo->prepare(
                'UPDATE user_connections
                 SET last_activity_at = :now_utc,
                     refresh_family_id = COALESCE(refresh_family_id, :fid)
                 WHERE id = :id'
            );
            $upd->execute([
                'now_utc' => $nowStr,
                'fid' => $this->sanitizeFamilyId($refreshFamilyId),
                'id' => (int) $active['id'],
            ]);

            $pdo->commit();

            $this->setSessionConnectionToken((string) $active['connection_token']);
            $this->markSessionTouch($userId, $ip);
        } catch (\Throwable $e) {
            try {
                $pdo = $this->database->getConnection();
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (\Throwable) {
            }
            $this->logger->error('Error al actualizar actividad de conexión.', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Procesa un pulso (`init`, `heartbeat` o `flush`) enviado por `smw-telemetry.js`.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function recordHeartbeat(
        int $userId,
        Request $request,
        array $payload,
        ?string $refreshFamilyId = null
    ): array {
        if ($userId <= 0) {
            return ['ok' => false, 'status' => 401, 'code' => 'UNAUTHENTICATED', 'message' => 'Sesión no válida.'];
        }

        if (!$this->isEnabled()) {
            return [
                'ok' => true,
                'status' => 200,
                'data' => [
                    'telemetry_enabled' => false,
                    'added_seconds' => 0,
                ],
            ];
        }

        if (!$this->isSchemaReady()) {
            return [
                'ok' => true,
                'status' => 200,
                'data' => [
                    'migration_pending' => true,
                    'added_seconds' => 0,
                ],
            ];
        }

        $eventRaw = is_string($payload['event'] ?? null) ? strtolower(trim((string) $payload['event'])) : 'heartbeat';
        if (!in_array($eventRaw, ['init', 'heartbeat', 'flush'], true)) {
            $eventRaw = 'heartbeat';
        }

        $rawDelta = $payload['delta_seconds'] ?? 0;
        $clientDelta = is_numeric($rawDelta) ? max(0, (int) round((float) $rawDelta)) : 0;

        $ip = $this->resolveClientIp($request);
        $ipAnon = Request::anonymizeIp($ip);
        $device = $this->deviceDetector->detect($request, $payload);

        $idleLimit = $this->idleTimeoutSeconds();
        $maxDelta = $this->maxHeartbeatDeltaSeconds();
        $sessionToken = $this->getSessionConnectionToken();

        $nowUtc = $this->nowUtc();
        $nowStr = $nowUtc->format('Y-m-d H:i:s');
        $nowTs = $nowUtc->getTimestamp();

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $active = $this->findActiveConnectionForUpdate($pdo, $userId, $sessionToken, $refreshFamilyId, $ip);

            $startNewReason = null;
            if ($active === null) {
                $startNewReason = $eventRaw === 'init' ? 'session_resume' : 'heartbeat';
            } else {
                $idleSeconds = $this->elapsedSecondsSince((string) $active['last_activity_at'], $nowTs);
                if ($idleSeconds > $idleLimit) {
                    $this->closeConnectionRow($pdo, (int) $active['id'], 'idle_timeout', true);
                    $startNewReason = 'idle_timeout';
                    $active = null;
                } else {
                    $ipChanged = $this->hasIpChanged($active['ip_address'] ?? null, $ip);
                    $deviceChanged = !$ipChanged && $this->hasSubstantialDeviceChange($active, $device, true, $nowTs);
                    if ($ipChanged || $deviceChanged) {
                        $this->closeConnectionRow($pdo, (int) $active['id'], 'superseded', true);
                        $startNewReason = $ipChanged ? 'ip_change' : 'device_change';
                        $active = null;
                    }
                }
            }

            if ($active === null) {
                $newToken = $this->insertConnection(
                    $pdo,
                    $userId,
                    $refreshFamilyId,
                    $startNewReason ?? 'session_resume',
                    $device,
                    $ip,
                    $ipAnon,
                    $nowStr
                );
                $this->updateUserDeviceSnapshotSafe($pdo, $userId, 0, $device, $ip);
                $pdo->commit();

                $this->setSessionConnectionToken($newToken);
                $this->markSessionTouch($userId, $ip);

                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => [
                        'connection_opened' => true,
                        'start_reason' => $startNewReason ?? 'session_resume',
                        'added_seconds' => 0,
                        'active_seconds' => 0,
                        'interval_seconds' => $this->heartbeatIntervalSeconds(),
                    ],
                ];
            }

            // Conexión activa existente: enriquecer metadatos y acreditar tiempo real validado
            $mergedDevice = $this->mergeDeviceMetadata($active, $device);
            $addedSeconds = 0;
            $incrementHeartbeats = 0;
            $newLastHeartbeatAt = is_string($active['last_heartbeat_at'] ?? null) && $active['last_heartbeat_at'] !== ''
                ? (string) $active['last_heartbeat_at']
                : null;

            if ($eventRaw === 'init') {
                // `init` actualiza metadatos de dispositivo/pantalla/viewport sin inflar el tiempo activo.
                // Si todavía no había last_heartbeat_at, lo inicializamos solo si la conexión acaba de nacer.
                if ($newLastHeartbeatAt === null) {
                    $newLastHeartbeatAt = $nowStr;
                }
            } else {
                $refTimeStr = $newLastHeartbeatAt ?? (string) $active['started_at'];
                $serverElapsed = $this->elapsedSecondsSince($refTimeStr, $nowTs);
                $addedSeconds = min($clientDelta, $serverElapsed, $maxDelta);
                $newLastHeartbeatAt = $nowStr;
                $incrementHeartbeats = 1;
            }

            $connId = (int) $active['id'];
            $newActiveSeconds = (int) ($active['active_seconds'] ?? 0) + $addedSeconds;

            $updConn = $pdo->prepare(
                'UPDATE user_connections
                 SET refresh_family_id = COALESCE(refresh_family_id, :fid),
                     last_activity_at = :now_utc,
                     active_seconds = active_seconds + :add_sec,
                     heartbeat_count = heartbeat_count + :inc_hb,
                     last_heartbeat_at = :last_hb,
                     device_type = :device_type,
                     device_brand = :device_brand,
                     device_model = :device_model,
                     os_name = :os_name,
                     os_version = :os_version,
                     browser_name = :browser_name,
                     browser_version = :browser_version,
                     device_label = :device_label,
                     device_signature_hash = :sig_hash,
                     screen_width = :sw,
                     screen_height = :sh,
                     viewport_width = :vw,
                     viewport_height = :vh,
                     device_pixel_ratio = :dpr,
                     orientation = :orientation,
                     display_mode = :display_mode,
                     resolution_bucket = :res_bucket
                 WHERE id = :id'
            );
            $updConn->execute([
                'fid' => $this->sanitizeFamilyId($refreshFamilyId),
                'now_utc' => $nowStr,
                'add_sec' => $addedSeconds,
                'inc_hb' => $incrementHeartbeats,
                'last_hb' => $newLastHeartbeatAt,
                'device_type' => $mergedDevice['device_type'],
                'device_brand' => $mergedDevice['device_brand'],
                'device_model' => $mergedDevice['device_model'],
                'os_name' => $mergedDevice['os_name'],
                'os_version' => $mergedDevice['os_version'],
                'browser_name' => $mergedDevice['browser_name'],
                'browser_version' => $mergedDevice['browser_version'],
                'device_label' => $mergedDevice['device_label'],
                'sig_hash' => $mergedDevice['device_signature_hash'],
                'sw' => $mergedDevice['screen_width'],
                'sh' => $mergedDevice['screen_height'],
                'vw' => $mergedDevice['viewport_width'],
                'vh' => $mergedDevice['viewport_height'],
                'dpr' => $mergedDevice['device_pixel_ratio'],
                'orientation' => $mergedDevice['orientation'],
                'display_mode' => $mergedDevice['display_mode'],
                'res_bucket' => $mergedDevice['resolution_bucket'],
                'id' => $connId,
            ]);

            $this->updateUserDeviceSnapshotSafe($pdo, $userId, $addedSeconds, $mergedDevice, $ip);

            $pdo->commit();

            $this->setSessionConnectionToken((string) $active['connection_token']);
            $this->markSessionTouch($userId, $ip);

            return [
                'ok' => true,
                'status' => 200,
                'data' => [
                    'connection_opened' => false,
                    'added_seconds' => $addedSeconds,
                    'active_seconds' => $newActiveSeconds,
                    'interval_seconds' => $this->heartbeatIntervalSeconds(),
                ],
            ];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($this->isMissingSchemaException($e)) {
                $this->schemaReadyCache = false;
                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => [
                        'migration_pending' => true,
                        'added_seconds' => 0,
                    ],
                ];
            }
            $this->logger->error('Error al registrar heartbeat de telemetría.', ['code' => $e->getCode()]);
            return ['ok' => false, 'status' => 500, 'code' => 'TELEMETRY_ERROR', 'message' => 'No se pudo registrar la telemetría.'];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->logger->error('Error inesperado en telemetría.', ['error' => $e->getMessage()]);
            return ['ok' => false, 'status' => 500, 'code' => 'TELEMETRY_ERROR', 'message' => 'No se pudo registrar la telemetría.'];
        }
    }

    /**
     * Cierra la conexión activa vinculada a la sesión/dispositivo actual (p. ej. logout).
     */
    public function closeCurrentSessionConnection(
        ?int $userId,
        ?string $refreshFamilyId = null,
        string $reason = 'logout'
    ): void {
        $sessionToken = $this->getSessionConnectionToken();
        $this->clearSessionConnectionState($userId);

        if (!$this->isSchemaReady()) {
            return;
        }

        $safeReason = in_array($reason, ['logout', 'superseded', 'revoked', 'idle_timeout'], true) ? $reason : 'logout';

        try {
            $pdo = $this->database->getConnection();

            if ($sessionToken !== null) {
                $stmt = $pdo->prepare(
                    'UPDATE user_connections
                     SET is_active = 0,
                         ended_at = UTC_TIMESTAMP(),
                         end_reason = :reason
                     WHERE connection_token = :tok
                       AND is_active = 1'
                );
                $stmt->execute([
                    'reason' => $safeReason,
                    'tok' => $sessionToken,
                ]);
                if ($stmt->rowCount() > 0) {
                    return;
                }
            }

            $cleanFamily = $this->sanitizeFamilyId($refreshFamilyId);
            if ($userId !== null && $userId > 0 && $cleanFamily !== null) {
                $stmt = $pdo->prepare(
                    'UPDATE user_connections
                     SET is_active = 0,
                         ended_at = UTC_TIMESTAMP(),
                         end_reason = :reason
                     WHERE user_id = :uid
                       AND refresh_family_id = :fid
                       AND is_active = 1'
                );
                $stmt->execute([
                    'reason' => $safeReason,
                    'uid' => $userId,
                    'fid' => $cleanFamily,
                ]);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Error al cerrar conexión de sesión.', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Cierra todas las conexiones activas de un usuario (suspensión de cuenta, cambio/reset de contraseña).
     * Seguro si se llama dentro de una transacción externa y degradación silenciosa si la tabla aún no existe.
     */
    public function closeAllUserConnections(
        int $userId,
        string $reason = 'revoked',
        ?PDO $existingPdo = null
    ): void {
        if ($userId <= 0) {
            return;
        }

        $safeReason = in_array($reason, ['revoked', 'logout', 'superseded', 'idle_timeout'], true) ? $reason : 'revoked';

        try {
            $pdo = $existingPdo ?? $this->database->getConnection();
            $stmt = $pdo->prepare(
                'UPDATE user_connections
                 SET is_active = 0,
                     ended_at = UTC_TIMESTAMP(),
                     end_reason = :reason
                 WHERE user_id = :uid
                   AND is_active = 1'
            );
            $stmt->execute([
                'reason' => $safeReason,
                'uid' => $userId,
            ]);
        } catch (PDOException $e) {
            if ($this->isMissingSchemaException($e)) {
                return;
            }
            throw $e;
        }
    }

    /**
     * Retención oportunista sin Cron (lotes acotados a 500 filas para ejecución en milisegundos).
     * - Anonimiza IPs completas más antiguas que `ip_retention_days` (conservando `ip_anonymized`).
     * - Limpia `users.last_ip_address` en usuarios sin actividad reciente más allá de `ip_retention_days`.
     * - Si `connection_retention_days > 0`, purga filas antiguas del historial.
     *
     * @return array<string, mixed>
     */
    public function runRetentionMaintenanceIfDue(
        bool $force = false,
        ?int $adminId = null,
        ?string $adminIp = null
    ): array {
        $result = [
            'executed' => false,
            'schema_ready' => false,
            'anonymized_connections' => 0,
            'cleared_user_ips' => 0,
            'purged_connections' => 0,
            'ip_retention_days' => $this->ipRetentionDays(),
            'connection_retention_days' => $this->connectionRetentionDays(),
            'last_run_at' => $this->getLastRetentionRunAt(),
        ];

        if (!$this->isSchemaReady()) {
            return $result;
        }
        $result['schema_ready'] = true;

        $stampPath = $this->retentionStampPath();
        if (!$force && is_file($stampPath)) {
            $mtime = @filemtime($stampPath);
            if ($mtime !== false && (time() - $mtime) < 86400) {
                return $result;
            }
        }

        $ipDays = $this->ipRetentionDays();
        $connDays = $this->connectionRetentionDays();
        $anonymizedCount = 0;
        $clearedUserIps = 0;
        $purgedCount = 0;

        try {
            $pdo = $this->database->getConnection();
            $limit = self::RETENTION_BATCH_LIMIT;

            if ($ipDays > 0) {
                $ipCutoffUtc = $this->nowUtc()->modify("-{$ipDays} days")->format('Y-m-d H:i:s');
                $sel = $pdo->prepare(
                    "SELECT id, ip_address, ip_anonymized
                     FROM user_connections
                     WHERE ip_address IS NOT NULL
                       AND ip_anonymized_at IS NULL
                       AND started_at < :cutoff
                     ORDER BY id ASC
                     LIMIT {$limit}"
                );
                $sel->execute(['cutoff' => $ipCutoffUtc]);
                $rows = $sel->fetchAll(PDO::FETCH_ASSOC);
                $sel->closeCursor();

                if ($rows !== []) {
                    $upd = $pdo->prepare(
                        'UPDATE user_connections
                         SET ip_anonymized = :anon,
                             ip_address = NULL,
                             ip_anonymized_at = UTC_TIMESTAMP()
                         WHERE id = :id'
                    );
                    foreach ($rows as $row) {
                        $existingAnon = is_string($row['ip_anonymized'] ?? null) && trim((string) $row['ip_anonymized']) !== ''
                            ? (string) $row['ip_anonymized']
                            : Request::anonymizeIp(is_string($row['ip_address'] ?? null) ? (string) $row['ip_address'] : null);

                        $upd->execute([
                            'anon' => $existingAnon,
                            'id' => (int) $row['id'],
                        ]);
                        $anonymizedCount++;
                    }
                }

                if ($this->areUserColumnsReady()) {
                    $updUsers = $pdo->prepare(
                        'UPDATE users
                         SET last_ip_address = NULL
                         WHERE last_ip_address IS NOT NULL
                           AND COALESCE(last_seen_at, last_login_at, created_at) < :cutoff'
                    );
                    $updUsers->execute(['cutoff' => $ipCutoffUtc]);
                    $clearedUserIps = $updUsers->rowCount();
                }
            }

            if ($connDays > 0) {
                $connCutoffUtc = $this->nowUtc()->modify("-{$connDays} days")->format('Y-m-d H:i:s');
                $del = $pdo->prepare(
                    "DELETE FROM user_connections
                     WHERE started_at < :cutoff
                     ORDER BY id ASC
                     LIMIT {$limit}"
                );
                $del->execute(['cutoff' => $connCutoffUtc]);
                $purgedCount = $del->rowCount();
            }

            $nowIso = gmdate('Y-m-d H:i:s');
            $this->writeRetentionStamp($stampPath, $nowIso);

            $result['executed'] = true;
            $result['anonymized_connections'] = $anonymizedCount;
            $result['cleared_user_ips'] = $clearedUserIps;
            $result['purged_connections'] = $purgedCount;
            $result['last_run_at'] = $nowIso;

            if ($force && $adminId !== null && $this->audit !== null) {
                // Solo conteos, sin IPs ni PII
                $this->audit->logAdmin(
                    $adminId,
                    'admin_telemetry_retention_run',
                    'telemetry',
                    'user_connections',
                    [
                        'ip_retention_days' => $ipDays,
                        'connection_retention_days' => $connDays,
                        'anonymized_connections' => $anonymizedCount,
                        'cleared_user_ips' => $clearedUserIps,
                        'purged_connections' => $purgedCount,
                    ],
                    $adminIp
                );
            }
        } catch (\Throwable $e) {
            $this->logger->error('Error al ejecutar retención de telemetría.', ['error' => $e->getMessage()]);
        }

        return $result;
    }

    /**
     * Devuelve el timestamp UTC de la última ejecución de retención (si existe archivo sello).
     */
    public function getLastRetentionRunAt(): ?string
    {
        $path = $this->retentionStampPath();
        if (!is_file($path)) {
            return null;
        }
        $content = @file_get_contents($path);
        if (is_string($content)) {
            $trimmed = trim($content);
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $trimmed) === 1) {
                return $trimmed;
            }
        }
        $mtime = @filemtime($path);
        return $mtime !== false ? gmdate('Y-m-d H:i:s', $mtime) : null;
    }

    public function resolveClientIp(Request $request): string
    {
        /** @var array<int, string> $trustedProxies */
        $trustedProxies = (array) $this->config->get('security.trusted_proxies', []);
        return $request->resolveClientIp($trustedProxies);
    }

    /**
     * @param array<string, mixed> $device
     */
    private function insertConnection(
        PDO $pdo,
        int $userId,
        ?string $refreshFamilyId,
        string $startReason,
        array $device,
        string $ip,
        ?string $ipAnon,
        ?string $nowStr = null
    ): string {
        $token = bin2hex(random_bytes(16));
        $now = $nowStr ?? $this->nowUtc()->format('Y-m-d H:i:s');

        $stmt = $pdo->prepare(
            "INSERT INTO user_connections (
                user_id, connection_token, refresh_family_id,
                started_at, last_activity_at, ended_at,
                active_seconds, heartbeat_count, last_heartbeat_at,
                is_active, start_reason, end_reason,
                device_type, device_brand, device_model,
                os_name, os_version, browser_name, browser_version,
                device_label, device_signature_hash,
                screen_width, screen_height, viewport_width, viewport_height,
                device_pixel_ratio, orientation, display_mode, resolution_bucket,
                ip_address, ip_anonymized, ip_anonymized_at, user_agent_hash,
                created_at, updated_at
            ) VALUES (
                :uid, :tok, :fid,
                :started_at, :last_act, NULL,
                0, 0, NULL,
                1, :start_reason, 'active',
                :device_type, :device_brand, :device_model,
                :os_name, :os_version, :browser_name, :browser_version,
                :device_label, :sig_hash,
                :sw, :sh, :vw, :vh,
                :dpr, :orientation, :display_mode, :res_bucket,
                :ip, :ip_anon, NULL, :ua_hash,
                :created_at, :updated_at
            )"
        );

        $stmt->execute([
            'uid' => $userId,
            'tok' => $token,
            'fid' => $this->sanitizeFamilyId($refreshFamilyId),
            'started_at' => $now,
            'last_act' => $now,
            'start_reason' => $startReason,
            'device_type' => (string) ($device['device_type'] ?? 'unknown'),
            'device_brand' => $device['device_brand'] ?? null,
            'device_model' => $device['device_model'] ?? null,
            'os_name' => (string) ($device['os_name'] ?? 'Desconocido'),
            'os_version' => $device['os_version'] ?? null,
            'browser_name' => (string) ($device['browser_name'] ?? 'Desconocido'),
            'browser_version' => $device['browser_version'] ?? null,
            'device_label' => (string) ($device['device_label'] ?? 'Dispositivo desconocido'),
            'sig_hash' => $device['device_signature_hash'] ?? null,
            'sw' => $device['screen_width'] ?? null,
            'sh' => $device['screen_height'] ?? null,
            'vw' => $device['viewport_width'] ?? null,
            'vh' => $device['viewport_height'] ?? null,
            'dpr' => $device['device_pixel_ratio'] ?? null,
            'orientation' => (string) ($device['orientation'] ?? 'unknown'),
            'display_mode' => (string) ($device['display_mode'] ?? 'unknown'),
            'res_bucket' => $device['resolution_bucket'] ?? null,
            'ip' => $ip !== '0.0.0.0' ? $ip : null,
            'ip_anon' => $ip !== '0.0.0.0' ? $ipAnon : null,
            'ua_hash' => $device['user_agent_hash'] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $token;
    }

    /**
     * Localiza y bloquea (`FOR UPDATE`) la conexión activa más pertinente para este usuario/sesión.
     *
     * @return array<string, mixed>|null
     */
    private function findActiveConnectionForUpdate(
        PDO $pdo,
        int $userId,
        ?string $sessionToken,
        ?string $refreshFamilyId,
        string $ip
    ): ?array {
        if ($sessionToken !== null) {
            $stmt = $pdo->prepare(
                'SELECT *
                 FROM user_connections
                 WHERE connection_token = :tok
                   AND user_id = :uid
                   AND is_active = 1
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmt->execute(['tok' => $sessionToken, 'uid' => $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            if (is_array($row)) {
                return $row;
            }
        }

        $cleanFamily = $this->sanitizeFamilyId($refreshFamilyId);
        if ($cleanFamily !== null) {
            $stmt = $pdo->prepare(
                'SELECT *
                 FROM user_connections
                 WHERE user_id = :uid
                   AND refresh_family_id = :fid
                   AND is_active = 1
                 ORDER BY last_activity_at DESC, id DESC
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmt->execute(['uid' => $userId, 'fid' => $cleanFamily]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            if (is_array($row)) {
                return $row;
            }
        }

        // Respaldo: última conexión activa del usuario (evita duplicar filas entre pestañas del mismo dispositivo)
        $stmt = $pdo->prepare(
            'SELECT *
             FROM user_connections
             WHERE user_id = :uid
               AND is_active = 1
             ORDER BY last_activity_at DESC, id DESC
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        if (!is_array($row)) {
            return null;
        }

        // Si el usuario tiene una conexión activa distinta de otro dispositivo/IP diferente y sin token de sesión,
        // devolvemos igualmente para que la lógica de ip_change/device_change decida si abrir una nueva.
        return $row;
    }

    private function closeConnectionRow(PDO $pdo, int $id, string $endReason, bool $useLastActivityAsEnd): void
    {
        $sql = $useLastActivityAsEnd
            ? 'UPDATE user_connections SET is_active = 0, ended_at = last_activity_at, end_reason = :reason WHERE id = :id'
            : 'UPDATE user_connections SET is_active = 0, ended_at = UTC_TIMESTAMP(), end_reason = :reason WHERE id = :id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'reason' => $endReason,
            'id' => $id,
        ]);
    }

    /**
     * Actualiza atómicamente los campos en caché de `users` (`total_app_seconds`, `last_seen_at`, `last_device_*`, `last_ip_address`).
     * Degrada con seguridad si las columnas nuevas aún no se han añadido.
     *
     * @param array<string, mixed> $device
     */
    private function updateUserDeviceSnapshotSafe(
        PDO $pdo,
        int $userId,
        int $addedSeconds,
        array $device,
        string $ip
    ): void {
        if (!$this->areUserColumnsReady()) {
            try {
                $stmt = $pdo->prepare('UPDATE users SET last_seen_at = UTC_TIMESTAMP() WHERE id = :uid');
                $stmt->execute(['uid' => $userId]);
            } catch (PDOException) {
            }
            return;
        }

        try {
            $stmt = $pdo->prepare(
                'UPDATE users
                 SET total_app_seconds = total_app_seconds + :add_sec,
                     last_seen_at = UTC_TIMESTAMP(),
                     last_device_type = :dtype,
                     last_device_label = :dlabel,
                     last_os_name = :os_name,
                     last_resolution = COALESCE(:res, last_resolution),
                     last_display_mode = CASE WHEN :dmode_check <> \'unknown\' THEN :dmode_val ELSE COALESCE(last_display_mode, \'unknown\') END,
                     last_ip_address = :ip
                 WHERE id = :uid'
            );
            $displayMode = (string) ($device['display_mode'] ?? 'unknown');
            $stmt->execute([
                'add_sec' => max(0, $addedSeconds),
                'dtype' => (string) ($device['device_type'] ?? 'unknown'),
                'dlabel' => mb_substr((string) ($device['device_label'] ?? 'Dispositivo desconocido'), 0, 140, 'UTF-8'),
                'os_name' => mb_substr((string) ($device['os_name'] ?? 'Desconocido'), 0, 64, 'UTF-8'),
                'res' => $device['resolution_bucket'] ?? null,
                'dmode_check' => $displayMode,
                'dmode_val' => $displayMode,
                'ip' => $ip !== '0.0.0.0' ? $ip : null,
                'uid' => $userId,
            ]);
        } catch (PDOException $e) {
            if ($this->isMissingSchemaException($e)) {
                $this->userColumnsReadyCache = false;
            }
        }
    }

    private function hasIpChanged(mixed $storedIp, string $currentIp): bool
    {
        $old = is_string($storedIp) ? Request::normalizeIp($storedIp) : null;
        $new = $currentIp !== '0.0.0.0' ? Request::normalizeIp($currentIp) : null;
        if ($old === null || $new === null) {
            return false;
        }
        return $old !== $new;
    }

    /**
     * Evalúa si hubo un cambio sustancial de dispositivo (`device_type`, `os_name`, `browser_name` o `display_mode`),
     * evitando falsas divisiones cuando el primer pulso JS enriquece una conexión recién nacida por HTTP
     * (p. ej. iPadOS pasando de Macintosh a iPadOS con `max_touch_points > 1`, o `display_mode` pasando de `unknown` a `pwa_standalone`).
     *
     * @param array<string, mixed> $active
     * @param array<string, mixed> $incoming
     */
    private function hasSubstantialDeviceChange(array $active, array $incoming, bool $fromJsTelemetry, int $nowTs): bool
    {
        $oldType = (string) ($active['device_type'] ?? 'unknown');
        $newType = (string) ($incoming['device_type'] ?? 'unknown');

        $oldOs = (string) ($active['os_name'] ?? 'Desconocido');
        $newOs = (string) ($incoming['os_name'] ?? 'Desconocido');

        $oldBrowser = (string) ($active['browser_name'] ?? 'Desconocido');
        $newBrowser = (string) ($incoming['browser_name'] ?? 'Desconocido');

        $oldMode = (string) ($active['display_mode'] ?? 'unknown');
        $newMode = (string) ($incoming['display_mode'] ?? 'unknown');

        // Permitir enriquecimiento inicial HTTP -> JS (p. ej. iPadOS tras recibir max_touch_points o display_mode inicial)
        $isFreshHttpEnrichment = $fromJsTelemetry
            && $active['screen_width'] === null
            && (int) ($active['heartbeat_count'] ?? 0) === 0
            && $this->elapsedSecondsSince((string) $active['started_at'], $nowTs) <= 180
            && ($active['user_agent_hash'] ?? null) === ($incoming['user_agent_hash'] ?? null);

        if ($isFreshHttpEnrichment) {
            return false;
        }

        // Caso especial iPadOS: una petición HTTP sin JS ve macOS/desktop y el JS ve iPadOS/tablet con el mismo UA
        $isSameIpadUa = ($active['user_agent_hash'] ?? null) !== null
            && ($active['user_agent_hash'] ?? null) === ($incoming['user_agent_hash'] ?? null)
            && (($oldOs === 'iPadOS' && $newOs === 'macOS') || ($oldOs === 'macOS' && $newOs === 'iPadOS'));
        if ($isSameIpadUa) {
            return false;
        }

        if ($oldType !== 'unknown' && $newType !== 'unknown' && $oldType !== $newType) {
            return true;
        }
        if ($oldOs !== 'Desconocido' && $newOs !== 'Desconocido' && strcasecmp($oldOs, $newOs) !== 0) {
            return true;
        }
        if ($oldBrowser !== 'Desconocido' && $newBrowser !== 'Desconocido' && strcasecmp($oldBrowser, $newBrowser) !== 0) {
            return true;
        }
        if ($fromJsTelemetry && $oldMode !== 'unknown' && $newMode !== 'unknown' && $oldMode !== $newMode) {
            return true;
        }

        return false;
    }

    /**
     * Combina los metadatos existentes de una conexión activa con los recién recibidos del cliente JS,
     * rellenando valores NULL y actualizando viewport/orientación en rotaciones o redimensionados.
     *
     * @param array<string, mixed> $active
     * @param array<string, mixed> $incoming
     * @return array<string, mixed>
     */
    private function mergeDeviceMetadata(array $active, array $incoming): array
    {
        // Si veníamos de una fila HTTP que detectó macOS y el JS confirma iPadOS, priorizar iPadOS
        $isIpadUpgrade = ((string) ($active['os_name'] ?? '') === 'macOS')
            && ((string) ($incoming['os_name'] ?? '') === 'iPadOS');

        $deviceType = $isIpadUpgrade || (string) ($active['device_type'] ?? 'unknown') === 'unknown'
            ? (string) ($incoming['device_type'] ?? 'unknown')
            : (string) $active['device_type'];

        $osName = $isIpadUpgrade || (string) ($active['os_name'] ?? 'Desconocido') === 'Desconocido'
            ? (string) ($incoming['os_name'] ?? 'Desconocido')
            : (string) $active['os_name'];

        $osVersion = $incoming['os_version'] ?? ($active['os_version'] ?? null);
        if (!$isIpadUpgrade && is_string($active['os_version'] ?? null) && $active['os_version'] !== '' && ($incoming['os_version'] ?? null) === null) {
            $osVersion = (string) $active['os_version'];
        }

        $deviceBrand = $isIpadUpgrade
            ? ($incoming['device_brand'] ?? null)
            : (($active['device_brand'] ?? null) ?: ($incoming['device_brand'] ?? null));
        $deviceModel = $isIpadUpgrade
            ? ($incoming['device_model'] ?? null)
            : (($active['device_model'] ?? null) ?: ($incoming['device_model'] ?? null));

        $browserName = (string) ($active['browser_name'] ?? 'Desconocido') !== 'Desconocido'
            ? (string) $active['browser_name']
            : (string) ($incoming['browser_name'] ?? 'Desconocido');
        $browserVersion = ($active['browser_version'] ?? null) ?: ($incoming['browser_version'] ?? null);

        $screenWidth = $active['screen_width'] !== null ? (int) $active['screen_width'] : ($incoming['screen_width'] ?? null);
        $screenHeight = $active['screen_height'] !== null ? (int) $active['screen_height'] : ($incoming['screen_height'] ?? null);
        $dpr = $active['device_pixel_ratio'] !== null ? (float) $active['device_pixel_ratio'] : ($incoming['device_pixel_ratio'] ?? null);

        // Viewport y orientación siempre reflejan el estado más reciente (rotación / redimensionado)
        $viewportWidth = $incoming['viewport_width'] ?? ($active['viewport_width'] !== null ? (int) $active['viewport_width'] : null);
        $viewportHeight = $incoming['viewport_height'] ?? ($active['viewport_height'] !== null ? (int) $active['viewport_height'] : null);
        $orientation = (string) ($incoming['orientation'] ?? 'unknown') !== 'unknown'
            ? (string) $incoming['orientation']
            : (string) ($active['orientation'] ?? 'unknown');

        $displayMode = (string) ($incoming['display_mode'] ?? 'unknown') !== 'unknown'
            ? (string) $incoming['display_mode']
            : (string) ($active['display_mode'] ?? 'unknown');

        $resolutionBucket = ($screenWidth !== null && $screenHeight !== null)
            ? ($screenWidth . 'x' . $screenHeight)
            : (is_string($active['resolution_bucket'] ?? null) ? (string) $active['resolution_bucket'] : null);

        $deviceLabel = DeviceDetector::buildDeviceLabel(
            $deviceType,
            $osName,
            is_string($osVersion) ? $osVersion : null,
            $browserName,
            $displayMode,
            is_string($deviceBrand) ? $deviceBrand : null,
            is_string($deviceModel) ? $deviceModel : null
        );

        $sigHash = DeviceDetector::buildSignatureHash(
            $deviceType,
            $osName,
            $browserName,
            $resolutionBucket,
            $displayMode
        );

        return [
            'device_type' => $deviceType,
            'device_brand' => is_string($deviceBrand) ? $deviceBrand : null,
            'device_model' => is_string($deviceModel) ? $deviceModel : null,
            'os_name' => $osName,
            'os_version' => is_string($osVersion) ? $osVersion : null,
            'browser_name' => $browserName,
            'browser_version' => is_string($browserVersion) ? $browserVersion : null,
            'device_label' => $deviceLabel,
            'device_signature_hash' => $sigHash,
            'screen_width' => $screenWidth,
            'screen_height' => $screenHeight,
            'viewport_width' => $viewportWidth,
            'viewport_height' => $viewportHeight,
            'device_pixel_ratio' => $dpr,
            'orientation' => $orientation,
            'display_mode' => $displayMode,
            'resolution_bucket' => $resolutionBucket,
        ];
    }

    private function nowUtc(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private function elapsedSecondsSince(string $utcDateTime, int $nowTs): int
    {
        try {
            $dt = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
            return max(0, $nowTs - $dt->getTimestamp());
        } catch (\Throwable) {
            return 0;
        }
    }

    private function sanitizeFamilyId(?string $familyId): ?string
    {
        if ($familyId === null) {
            return null;
        }
        $clean = trim($familyId);
        return preg_match('/^[a-f0-9]{32}$/', $clean) === 1 ? $clean : null;
    }

    private function getSessionConnectionToken(): ?string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $tok = $_SESSION[self::SESSION_CONN_TOKEN_KEY] ?? null;
        if (!is_string($tok) || preg_match('/^[a-f0-9]{32}$/', $tok) !== 1) {
            return null;
        }
        return $tok;
    }

    private function setSessionConnectionToken(string $token): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::SESSION_CONN_TOKEN_KEY] = $token;
        }
    }

    private function shouldTouchNow(int $userId, string $ip): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return true;
        }
        $meta = $_SESSION[self::SESSION_CONN_TOUCH_KEY][$userId] ?? null;
        if (!is_array($meta)) {
            return true;
        }
        $lastTs = (int) ($meta['ts'] ?? 0);
        $lastIp = (string) ($meta['ip'] ?? '');
        if ($lastIp !== $ip) {
            return true;
        }
        return (time() - $lastTs) >= 120;
    }

    private function markSessionTouch(int $userId, string $ip): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        if (!isset($_SESSION[self::SESSION_CONN_TOUCH_KEY]) || !is_array($_SESSION[self::SESSION_CONN_TOUCH_KEY])) {
            $_SESSION[self::SESSION_CONN_TOUCH_KEY] = [];
        }
        $_SESSION[self::SESSION_CONN_TOUCH_KEY][$userId] = [
            'ts' => time(),
            'ip' => $ip,
        ];
    }

    private function clearSessionConnectionState(?int $userId = null): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        unset($_SESSION[self::SESSION_CONN_TOKEN_KEY]);
        if ($userId !== null && isset($_SESSION[self::SESSION_CONN_TOUCH_KEY]) && is_array($_SESSION[self::SESSION_CONN_TOUCH_KEY])) {
            unset($_SESSION[self::SESSION_CONN_TOUCH_KEY][$userId]);
        }
    }

    private function retentionStampPath(): string
    {
        $tmpDir = rtrim((string) $this->config->get('paths.temporary', dirname(__DIR__, 2) . '/storage/temporary'), '/\\');
        return $tmpDir . DIRECTORY_SEPARATOR . self::RETENTION_STAMP_FILENAME;
    }

    private function writeRetentionStamp(string $path, string $content): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($path, $content . "\n", LOCK_EX);
    }

    private function isMissingSchemaException(PDOException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        return in_array($sqlState, ['42S02', '42S22'], true) || in_array($driverCode, [1146, 1054], true);
    }
}
