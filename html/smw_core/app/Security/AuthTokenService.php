<?php
declare(strict_types=1);

namespace SMW\Security;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Core\Logger;
use SMW\Services\AuditLogger;

/**
 * Gestiona sesiones persistentes mediante:
 * - Access Token firmado (HMAC-SHA256) con duración de 1 día (86400 s por defecto) en cookie HttpOnly.
 * - Refresh Token opaco de 256 bits almacenado como hash SHA-256 en MySQL (`auth_refresh_tokens`),
 *   con rotación automática, ventana de gracia para peticiones concurrentes y detección de reutilización.
 */
final class AuthTokenService
{
    private const ACCESS_TOKEN_TYPE = 'SMW-AT';
    private const ACCESS_TOKEN_ALG = 'HS256';

    public function __construct(
        private readonly Database $database,
        private readonly Config $config,
        private readonly AuditLogger $audit,
        private readonly Logger $logger
    ) {
    }

    public function accessCookieName(): string
    {
        $name = trim((string) $this->config->get('security.access_token_cookie', 'SMW_ACCESS'));
        return $name !== '' ? $name : 'SMW_ACCESS';
    }

    public function refreshCookieName(): string
    {
        $name = trim((string) $this->config->get('security.refresh_token_cookie', 'SMW_REFRESH'));
        return $name !== '' ? $name : 'SMW_REFRESH';
    }

    public function accessTokenTtl(): int
    {
        return max(300, (int) $this->config->get('security.access_token_ttl', 86400));
    }

    public function refreshTokenTtl(): int
    {
        return max($this->accessTokenTtl() + 3600, (int) $this->config->get('security.refresh_token_ttl', 2592000));
    }

    public function refreshGraceSeconds(): int
    {
        return max(5, min(120, (int) $this->config->get('security.refresh_grace_seconds', 30)));
    }

    /**
     * Genera un Access Token compacto firmado con HMAC-SHA256 (duración 1 día por defecto).
     *
     * @return array{token: string, expires_at: int}
     */
    public function createAccessToken(int $userId, int $sessionVersion, string $familyId, ?int $now = null): array
    {
        $issuedAt = $now ?? time();
        $expiresAt = $issuedAt + $this->accessTokenTtl();

        $header = [
            'alg' => self::ACCESS_TOKEN_ALG,
            'typ' => self::ACCESS_TOKEN_TYPE,
        ];
        $payload = [
            'sub' => $userId,
            'ver' => $sessionVersion,
            'fid' => $familyId,
            'jti' => bin2hex(random_bytes(16)),
            'iat' => $issuedAt,
            'exp' => $expiresAt,
        ];

        $headerJson = json_encode($header, JSON_UNESCAPED_SLASHES);
        $payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $headerB64 = self::base64UrlEncode(is_string($headerJson) ? $headerJson : '{}');
        $payloadB64 = self::base64UrlEncode(is_string($payloadJson) ? $payloadJson : '{}');

        $signingInput = $headerB64 . '.' . $payloadB64;
        $signature = hash_hmac('sha256', $signingInput, $this->signingKey(), true);

        return [
            'token' => $signingInput . '.' . self::base64UrlEncode($signature),
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Verifica firma, formato y vigencia temporal del Access Token.
     *
     * @return array{sub: int, ver: int, fid: string, jti: string, iat: int, exp: int}|null
     */
    public function verifyAccessToken(string $token, ?int $now = null, bool $allowExpired = false): ?array
    {
        $trimmed = trim($token);
        if ($trimmed === '' || strlen($trimmed) > 2048) {
            return null;
        }

        $parts = explode('.', $trimmed);
        if (count($parts) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $sigB64] = $parts;
        if ($headerB64 === '' || $payloadB64 === '' || $sigB64 === '') {
            return null;
        }

        $providedSig = self::base64UrlDecode($sigB64);
        if ($providedSig === null) {
            return null;
        }

        $expectedSig = hash_hmac('sha256', $headerB64 . '.' . $payloadB64, $this->signingKey(), true);
        if (!hash_equals($expectedSig, $providedSig)) {
            return null;
        }

        $headerRaw = self::base64UrlDecode($headerB64);
        $payloadRaw = self::base64UrlDecode($payloadB64);
        if ($headerRaw === null || $payloadRaw === null) {
            return null;
        }

        $header = json_decode($headerRaw, true);
        $payload = json_decode($payloadRaw, true);
        if (!is_array($header) || !is_array($payload)) {
            return null;
        }

        if (($header['alg'] ?? null) !== self::ACCESS_TOKEN_ALG || ($header['typ'] ?? null) !== self::ACCESS_TOKEN_TYPE) {
            return null;
        }

        $sub = isset($payload['sub']) && is_int($payload['sub']) ? $payload['sub'] : 0;
        $ver = isset($payload['ver']) && is_int($payload['ver']) ? $payload['ver'] : 0;
        $fid = isset($payload['fid']) && is_string($payload['fid']) ? $payload['fid'] : '';
        $jti = isset($payload['jti']) && is_string($payload['jti']) ? $payload['jti'] : '';
        $iat = isset($payload['iat']) && is_int($payload['iat']) ? $payload['iat'] : 0;
        $exp = isset($payload['exp']) && is_int($payload['exp']) ? $payload['exp'] : 0;

        if ($sub <= 0 || $ver <= 0 || preg_match('/^[a-f0-9]{32}$/', $fid) !== 1 || $jti === '' || $iat <= 0 || $exp <= $iat) {
            return null;
        }

        $currentTime = $now ?? time();
        if ($iat > ($currentTime + 60)) {
            return null;
        }

        if (!$allowExpired && $exp <= $currentTime) {
            return null;
        }

        return [
            'sub' => $sub,
            'ver' => $ver,
            'fid' => $fid,
            'jti' => $jti,
            'iat' => $iat,
            'exp' => $exp,
        ];
    }

    /**
     * Emite un par completo Access Token (1 día) + Refresh Token rotativo (30 días)
     * y lo envía mediante cookies HttpOnly seguras.
     *
     * @return array{family_id: string, access_expires_at: int, refresh_expires_at: ?int, refresh_persisted: bool}
     */
    public function issueTokenPair(
        int $userId,
        int $sessionVersion,
        bool $isHttps,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?string $familyId = null
    ): array {
        $resolvedFamily = ($familyId !== null && preg_match('/^[a-f0-9]{32}$/', $familyId) === 1)
            ? $familyId
            : bin2hex(random_bytes(16));

        $now = time();
        $access = $this->createAccessToken($userId, $sessionVersion, $resolvedFamily, $now);

        $plainRefresh = bin2hex(random_bytes(32));
        $refreshHash = hash('sha256', $plainRefresh);
        $refreshExpiresAt = $now + $this->refreshTokenTtl();
        $refreshExpiresUtc = gmdate('Y-m-d H:i:s', $refreshExpiresAt);
        $uaHash = $this->hashUserAgent($userAgent);
        $cleanIp = $this->normalizeIp($ipAddress);

        $refreshPersisted = false;

        try {
            $pdo = $this->database->getConnection();
            $stmt = $pdo->prepare(
                'INSERT INTO auth_refresh_tokens (
                    user_id, family_id, token_hash, session_version, user_agent_hash,
                    ip_address, expires_at, created_at
                ) VALUES (
                    :uid, :fid, :hash, :ver, :ua_hash,
                    :ip, :exp, UTC_TIMESTAMP()
                )'
            );
            $stmt->execute([
                'uid' => $userId,
                'fid' => $resolvedFamily,
                'hash' => $refreshHash,
                'ver' => $sessionVersion,
                'ua_hash' => $uaHash,
                'ip' => $cleanIp,
                'exp' => $refreshExpiresUtc,
            ]);
            $refreshPersisted = true;

            if (random_int(1, 20) === 1) {
                $this->pruneExpiredTokens($pdo);
            }
        } catch (PDOException $e) {
            if ($this->isMissingTableException($e)) {
                $this->logger->error('La tabla auth_refresh_tokens no existe todavía. Importa la migración 005_persistent_auth_tokens.sql.');
            } else {
                throw $e;
            }
        }

        if ($refreshPersisted) {
            $this->setAuthCookies($access['token'], $access['expires_at'], $plainRefresh, $refreshExpiresAt, $isHttps);
        } else {
            $this->setAuthCookies($access['token'], $access['expires_at'], null, null, $isHttps);
        }

        return [
            'family_id' => $resolvedFamily,
            'access_expires_at' => $access['expires_at'],
            'refresh_expires_at' => $refreshPersisted ? $refreshExpiresAt : null,
            'refresh_persisted' => $refreshPersisted,
        ];
    }

    /**
     * Autentica la petición a partir de la cookie de Access Token (1 día) o, si falta/caducó,
     * rotando automáticamente el Refresh Token (30 días).
     *
     * @return array{user: array<string, mixed>, family_id: string, refreshed: bool, source: string}|null
     */
    public function authenticateRequest(
        bool $isHttps,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?string $authorizationHeader = null
    ): ?array {
        $rawAccess = $this->getAccessTokenFromRequest($authorizationHeader);
        if ($rawAccess !== null) {
            $claims = $this->verifyAccessToken($rawAccess);
            if ($claims !== null) {
                $user = $this->fetchActiveVerifiedUser($claims['sub']);
                if ($user === null || (int) ($user['session_version'] ?? 1) !== $claims['ver']) {
                    $this->revokeFamilyById($claims['fid'], 'session_invalidated');
                    $this->clearCookies($isHttps);
                    return null;
                }

                $familyActive = $this->isFamilyActive($claims['fid'], (int) $user['id'], (int) ($user['session_version'] ?? 1));
                if ($familyActive === false) {
                    $this->clearCookies($isHttps);
                    return null;
                }

                return [
                    'user' => $user,
                    'family_id' => $claims['fid'],
                    'refreshed' => false,
                    'source' => 'access_token',
                ];
            }
        }

        $plainRefresh = $this->getRefreshTokenFromCookie();
        if ($plainRefresh === null) {
            if ($rawAccess !== null) {
                $this->clearAccessCookie($isHttps);
            }
            return null;
        }

        return $this->rotateRefreshToken($plainRefresh, $isHttps, $ipAddress, $userAgent);
    }

    /**
     * Valida y rota un Refresh Token existente emitiendo un nuevo Access Token (1 día)
     * y un nuevo Refresh Token en la misma familia.
     *
     * @return array{user: array<string, mixed>, family_id: string, refreshed: bool, source: string}|null
     */
    public function rotateRefreshToken(
        string $plainRefreshToken,
        bool $isHttps,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): ?array {
        $token = trim($plainRefreshToken);
        if (strlen($token) !== 64 || !ctype_xdigit($token)) {
            $this->clearCookies($isHttps);
            return null;
        }

        $tokenHash = hash('sha256', $token);
        $utc = new DateTimeZone('UTC');
        $nowObj = new DateTimeImmutable('now', $utc);
        $nowTs = $nowObj->getTimestamp();
        $nowUtc = $nowObj->format('Y-m-d H:i:s');

        try {
            $pdo = $this->database->getConnection();
        } catch (\Throwable) {
            return null;
        }

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT rt.id, rt.user_id, rt.family_id, rt.session_version AS rt_session_version,
                        rt.expires_at, rt.rotated_at, rt.replaced_by_token_id, rt.revoked_at,
                        u.id AS u_id, u.player_id, u.nickname, u.email, u.birth_date, u.avatar_key,
                        u.account_status, u.email_verified_at, u.session_version AS u_session_version,
                        u.invited_by_user_id, u.created_at, u.last_login_at
                 FROM auth_refresh_tokens rt
                 INNER JOIN users u ON u.id = rt.user_id
                 WHERE rt.token_hash = :hash
                 FOR UPDATE'
            );
            $stmt->execute(['hash' => $tokenHash]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($row)) {
                $pdo->rollBack();
                $this->clearCookies($isHttps);
                return null;
            }

            $userId = (int) $row['user_id'];
            $familyId = (string) $row['family_id'];
            $userSessionVersion = (int) ($row['u_session_version'] ?? 1);
            $tokenSessionVersion = (int) ($row['rt_session_version'] ?? 1);

            $user = [
                'id' => (int) $row['u_id'],
                'player_id' => (string) $row['player_id'],
                'nickname' => (string) $row['nickname'],
                'email' => (string) $row['email'],
                'birth_date' => $row['birth_date'],
                'avatar_key' => (string) $row['avatar_key'],
                'account_status' => (string) $row['account_status'],
                'email_verified_at' => $row['email_verified_at'],
                'session_version' => $userSessionVersion,
                'invited_by_user_id' => $row['invited_by_user_id'],
                'created_at' => $row['created_at'],
                'last_login_at' => $row['last_login_at'],
            ];

            if ((string) $row['account_status'] !== 'active' || $row['email_verified_at'] === null) {
                $this->revokeFamilyStatement($pdo, $familyId, 'account_inactive');
                $pdo->commit();
                $this->clearCookies($isHttps);
                return null;
            }

            if ($tokenSessionVersion !== $userSessionVersion) {
                $this->revokeFamilyStatement($pdo, $familyId, 'session_version_mismatch');
                $pdo->commit();
                $this->clearCookies($isHttps);
                return null;
            }

            if ($row['revoked_at'] !== null) {
                $pdo->rollBack();
                $this->clearCookies($isHttps);
                return null;
            }

            // Si este token ya fue rotado, distinguir peticiones concurrentes (ventana de gracia)
            // frente a reutilización sospechosa (posible robo de token).
            if ($row['rotated_at'] !== null || $row['replaced_by_token_id'] !== null) {
                $rotatedAtStr = is_string($row['rotated_at']) ? $row['rotated_at'] : '';
                $secondsSinceRotation = PHP_INT_MAX;
                if ($rotatedAtStr !== '') {
                    $rotatedAtObj = new DateTimeImmutable($rotatedAtStr, $utc);
                    $secondsSinceRotation = max(0, $nowTs - $rotatedAtObj->getTimestamp());
                }

                if ($secondsSinceRotation <= $this->refreshGraceSeconds()) {
                    $activeSuccessor = $pdo->prepare(
                        'SELECT 1
                         FROM auth_refresh_tokens
                         WHERE family_id = :fid
                           AND user_id = :uid
                           AND revoked_at IS NULL
                           AND rotated_at IS NULL
                           AND expires_at > :now
                         LIMIT 1'
                    );
                    $activeSuccessor->execute([
                        'fid' => $familyId,
                        'uid' => $userId,
                        'now' => $nowUtc,
                    ]);

                    if ($activeSuccessor->fetchColumn() !== false) {
                        $pdo->commit();
                        // Emitir solo Access Token sin pisar la cookie SMW_REFRESH más reciente.
                        $access = $this->createAccessToken($userId, $userSessionVersion, $familyId, $nowTs);
                        $this->setAuthCookies($access['token'], $access['expires_at'], null, null, $isHttps);

                        return [
                            'user' => $user,
                            'family_id' => $familyId,
                            'refreshed' => false,
                            'source' => 'refresh_grace',
                        ];
                    }
                }

                // Reutilización fuera de la ventana de gracia: revocar toda la familia por seguridad.
                $this->revokeFamilyStatement($pdo, $familyId, 'reuse_detected');
                $pdo->commit();
                $this->clearCookies($isHttps);
                $this->audit->log($userId, 'refresh_token_reuse_detected', 'user', (string) $userId, [
                    'family_id' => $familyId,
                ], $ipAddress);
                return null;
            }

            if ((string) $row['expires_at'] <= $nowUtc) {
                $expStmt = $pdo->prepare(
                    "UPDATE auth_refresh_tokens
                     SET revoked_at = UTC_TIMESTAMP(), revoked_reason = 'expired'
                     WHERE id = :id AND revoked_at IS NULL"
                );
                $expStmt->execute(['id' => (int) $row['id']]);
                $pdo->commit();
                $this->clearCookies($isHttps);
                return null;
            }

            // Rotación válida: crear sucesor en la misma familia con nueva ventana de 30 días.
            $newPlainRefresh = bin2hex(random_bytes(32));
            $newRefreshHash = hash('sha256', $newPlainRefresh);
            $newRefreshExpiresTs = $nowTs + $this->refreshTokenTtl();
            $newRefreshExpiresUtc = gmdate('Y-m-d H:i:s', $newRefreshExpiresTs);

            $insNew = $pdo->prepare(
                'INSERT INTO auth_refresh_tokens (
                    user_id, family_id, token_hash, session_version, user_agent_hash,
                    ip_address, expires_at, created_at
                ) VALUES (
                    :uid, :fid, :hash, :ver, :ua_hash,
                    :ip, :exp, UTC_TIMESTAMP()
                )'
            );
            $insNew->execute([
                'uid' => $userId,
                'fid' => $familyId,
                'hash' => $newRefreshHash,
                'ver' => $userSessionVersion,
                'ua_hash' => $this->hashUserAgent($userAgent),
                'ip' => $this->normalizeIp($ipAddress),
                'exp' => $newRefreshExpiresUtc,
            ]);
            $newTokenId = (int) $pdo->lastInsertId();

            $updOld = $pdo->prepare(
                'UPDATE auth_refresh_tokens
                 SET rotated_at = :now,
                     last_used_at = :now2,
                     replaced_by_token_id = :new_id
                 WHERE id = :id'
            );
            $updOld->execute([
                'now' => $nowUtc,
                'now2' => $nowUtc,
                'new_id' => $newTokenId,
                'id' => (int) $row['id'],
            ]);

            if (random_int(1, 20) === 1) {
                $this->pruneExpiredTokens($pdo);
            }

            $pdo->commit();

            $access = $this->createAccessToken($userId, $userSessionVersion, $familyId, $nowTs);
            $this->setAuthCookies($access['token'], $access['expires_at'], $newPlainRefresh, $newRefreshExpiresTs, $isHttps);

            $this->audit->log($userId, 'session_token_refreshed', 'user', (string) $userId, [
                'family_id' => $familyId,
            ], $ipAddress);

            return [
                'user' => $user,
                'family_id' => $familyId,
                'refreshed' => true,
                'source' => 'refresh_token',
            ];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($this->isMissingTableException($e)) {
                $this->logger->error('La tabla auth_refresh_tokens no existe todavía. Importa la migración 005_persistent_auth_tokens.sql.');
                return null;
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
     * Comprueba si la familia de tokens sigue activa en BD.
     * Devuelve null si la tabla aún no ha sido migrada (degradación controlada).
     */
    public function isFamilyActive(string $familyId, int $userId, int $sessionVersion): ?bool
    {
        if (preg_match('/^[a-f0-9]{32}$/', $familyId) !== 1) {
            return false;
        }

        try {
            $pdo = $this->database->getConnection();
            $stmt = $pdo->prepare(
                'SELECT 1
                 FROM auth_refresh_tokens
                 WHERE family_id = :fid
                   AND user_id = :uid
                   AND session_version = :ver
                   AND revoked_at IS NULL
                   AND rotated_at IS NULL
                   AND expires_at > UTC_TIMESTAMP()
                 LIMIT 1'
            );
            $stmt->execute([
                'fid' => $familyId,
                'uid' => $userId,
                'ver' => $sessionVersion,
            ]);
            return $stmt->fetchColumn() !== false;
        } catch (PDOException $e) {
            if ($this->isMissingTableException($e)) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * Revoca la familia de tokens asociada al dispositivo/petición actual y borra sus cookies.
     * Devuelve el user_id propietario si pudo identificarse.
     */
    public function revokeCurrentTokens(bool $isHttps, string $reason = 'logout', ?string $knownFamilyId = null): ?int
    {
        $familyId = ($knownFamilyId !== null && preg_match('/^[a-f0-9]{32}$/', $knownFamilyId) === 1)
            ? $knownFamilyId
            : null;
        $ownerUserId = null;

        $rawAccess = $this->getAccessTokenFromRequest();
        if ($rawAccess !== null) {
            $claims = $this->verifyAccessToken($rawAccess, allowExpired: true);
            if ($claims !== null) {
                $familyId ??= $claims['fid'];
                $ownerUserId = $claims['sub'];
            }
        }

        $plainRefresh = $this->getRefreshTokenFromCookie();
        if (($familyId === null || $ownerUserId === null) && $plainRefresh !== null && strlen($plainRefresh) === 64 && ctype_xdigit($plainRefresh)) {
            try {
                $pdo = $this->database->getConnection();
                $stmt = $pdo->prepare(
                    'SELECT user_id, family_id FROM auth_refresh_tokens WHERE token_hash = :hash LIMIT 1'
                );
                $stmt->execute(['hash' => hash('sha256', $plainRefresh)]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    $familyId ??= (string) $row['family_id'];
                    $ownerUserId ??= (int) $row['user_id'];
                }
            } catch (PDOException $e) {
                if (!$this->isMissingTableException($e)) {
                    $this->logger->error('Error al localizar el refresh token durante revocación.', ['code' => $e->getCode()]);
                }
            }
        }

        if ($familyId !== null) {
            $this->revokeFamilyById($familyId, $reason);
        }

        $this->clearCookies($isHttps);
        return $ownerUserId;
    }

    /**
     * Revoca todos los refresh tokens activos de un usuario (ej. cambio o restablecimiento de contraseña).
     */
    public function revokeAllUserTokens(int $userId, string $reason = 'password_changed', ?PDO $existingPdo = null): void
    {
        try {
            $pdo = $existingPdo ?? $this->database->getConnection();
            $stmt = $pdo->prepare(
                'UPDATE auth_refresh_tokens
                 SET revoked_at = UTC_TIMESTAMP(),
                     revoked_reason = :reason
                 WHERE user_id = :uid
                   AND revoked_at IS NULL'
            );
            $stmt->execute([
                'reason' => substr($reason, 0, 48),
                'uid' => $userId,
            ]);
        } catch (PDOException $e) {
            if ($this->isMissingTableException($e)) {
                return;
            }
            throw $e;
        }
    }

    public function getAccessTokenFromRequest(?string $authorizationHeader = null): ?string
    {
        $cookieName = $this->accessCookieName();
        $cookieVal = $_COOKIE[$cookieName] ?? null;
        if (is_string($cookieVal) && trim($cookieVal) !== '') {
            return trim($cookieVal);
        }

        if (is_string($authorizationHeader) && stripos($authorizationHeader, 'Bearer ') === 0) {
            $bearer = trim(substr($authorizationHeader, 7));
            if ($bearer !== '') {
                return $bearer;
            }
        }

        return null;
    }

    public function getRefreshTokenFromCookie(): ?string
    {
        $cookieName = $this->refreshCookieName();
        $cookieVal = $_COOKIE[$cookieName] ?? null;
        if (is_string($cookieVal) && trim($cookieVal) !== '') {
            return trim($cookieVal);
        }
        return null;
    }

    public function clearCookies(bool $isHttps): void
    {
        $this->deleteCookie($this->accessCookieName(), $isHttps);
        $this->deleteCookie($this->refreshCookieName(), $isHttps);
    }

    public function clearAccessCookie(bool $isHttps): void
    {
        $this->deleteCookie($this->accessCookieName(), $isHttps);
    }

    private function revokeFamilyById(string $familyId, string $reason): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $familyId) !== 1) {
            return;
        }

        try {
            $pdo = $this->database->getConnection();
            $this->revokeFamilyStatement($pdo, $familyId, $reason);
        } catch (PDOException $e) {
            if (!$this->isMissingTableException($e)) {
                $this->logger->error('Error al revocar familia de tokens.', ['code' => $e->getCode()]);
            }
        }
    }

    private function revokeFamilyStatement(PDO $pdo, string $familyId, string $reason): void
    {
        $stmt = $pdo->prepare(
            'UPDATE auth_refresh_tokens
             SET revoked_at = UTC_TIMESTAMP(),
                 revoked_reason = :reason
             WHERE family_id = :fid
               AND revoked_at IS NULL'
        );
        $stmt->execute([
            'reason' => substr($reason, 0, 48),
            'fid' => $familyId,
        ]);
    }

    private function pruneExpiredTokens(PDO $pdo): void
    {
        $pdo->exec(
            'DELETE FROM auth_refresh_tokens
             WHERE expires_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)
                OR (revoked_at IS NOT NULL AND revoked_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY))
                OR (rotated_at IS NOT NULL AND rotated_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY))
             LIMIT 50'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchActiveVerifiedUser(int $userId): ?array
    {
        $stmt = $this->database->getConnection()->prepare(
            'SELECT id, player_id, nickname, email, birth_date, avatar_key, account_status,
                    email_verified_at, session_version, invited_by_user_id, created_at, last_login_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !is_array($user)
            || (string) $user['account_status'] !== 'active'
            || $user['email_verified_at'] === null
        ) {
            return null;
        }

        return $user;
    }

    private function setAuthCookies(
        string $accessToken,
        int $accessExpiresAt,
        ?string $refreshToken,
        ?int $refreshExpiresAt,
        bool $isHttps
    ): void {
        $this->setCookie($this->accessCookieName(), $accessToken, $accessExpiresAt, $isHttps);
        if ($refreshToken !== null && $refreshExpiresAt !== null) {
            $this->setCookie($this->refreshCookieName(), $refreshToken, $refreshExpiresAt, $isHttps);
        }
    }

    private function setCookie(string $name, string $value, int $expiresAt, bool $isHttps): void
    {
        $_COOKIE[$name] = $value;
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        setcookie($name, $value, [
            'expires' => $expiresAt,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps || $this->config->isProduction(),
            'httponly' => (bool) $this->config->get('security.session_cookie_httponly', true),
            'samesite' => $this->cookieSameSite(),
        ]);
    }

    private function deleteCookie(string $name, bool $isHttps): void
    {
        unset($_COOKIE[$name]);
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        setcookie($name, '', [
            'expires' => time() - 42000,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps || $this->config->isProduction(),
            'httponly' => (bool) $this->config->get('security.session_cookie_httponly', true),
            'samesite' => $this->cookieSameSite(),
        ]);
    }

    private function cookieSameSite(): string
    {
        $samesite = (string) $this->config->get('security.session_cookie_samesite', 'Lax');
        return in_array($samesite, ['Lax', 'Strict', 'None'], true) ? $samesite : 'Lax';
    }

    private function signingKey(): string
    {
        $configured = trim((string) $this->config->get('security.token_secret', ''));
        if (strlen($configured) >= 32) {
            return hash('sha256', 'smw-access-token-v1|' . $configured, true);
        }

        $material = implode('|', [
            'smw-access-token-v1',
            (string) $this->config->get('app.url', 'https://www.super-marta-world.com'),
            (string) $this->config->get('db.host', 'localhost'),
            (string) $this->config->get('db.name', ''),
            (string) $this->config->get('db.user', ''),
            (string) $this->config->get('db.password', ''),
        ]);

        return hash('sha256', $material, true);
    }

    private function hashUserAgent(?string $userAgent): ?string
    {
        if (!is_string($userAgent)) {
            return null;
        }
        $clean = trim($userAgent);
        if ($clean === '') {
            return null;
        }
        return hash('sha256', substr($clean, 0, 512));
    }

    private function normalizeIp(?string $ipAddress): ?string
    {
        if (!is_string($ipAddress)) {
            return null;
        }
        $clean = trim($ipAddress);
        if ($clean === '' || filter_var($clean, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        return $clean;
    }

    private function isMissingTableException(PDOException $e): bool
    {
        $sqlState = (string) $e->getCode();
        return $sqlState === '42S02' || str_contains($e->getMessage(), '1146');
    }

    private static function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $encoded): ?string
    {
        $remainder = strlen($encoded) % 4;
        if ($remainder > 0) {
            $encoded .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);
        return is_string($decoded) ? $decoded : null;
    }
}
