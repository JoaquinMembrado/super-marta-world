<?php
declare(strict_types=1);

namespace SMW\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Core\Request;
use SMW\Security\AuthTokenService;
use SMW\Security\PasswordHasher;
use SMW\Security\SessionManager;
use SMW\Validators\NicknameValidator;

final class AuthService
{
    private bool $requestIsHttps = false;
    private ?string $requestIp = null;
    private ?string $requestUserAgent = null;
    private ?string $requestAuthorization = null;
    private ?Request $requestContext = null;
    private bool $userResolved = false;

    /** @var array<string, mixed>|null */
    private ?array $resolvedUser = null;

    public function __construct(
        private readonly Database $database,
        private readonly Config $config,
        private readonly PasswordHasher $hasher,
        private readonly PlayerIdGenerator $playerIdGen,
        private readonly InvitationService $invitations,
        private readonly Mailer $mailer,
        private readonly SessionManager $sessionManager,
        private readonly AuditLogger $audit,
        private readonly AuthTokenService $authTokens,
        private readonly ?AdminNotificationService $adminNotifications = null,
        private readonly ?ConnectionTelemetryService $telemetry = null
    ) {
    }

    public function setRequestContext(Request $request): void
    {
        $this->requestContext = $request;
        $this->requestIsHttps = $request->isHttps();
        $this->requestIp = $request->ip();
        $this->requestUserAgent = $request->header('User-Agent');
        $this->requestAuthorization = $request->header('Authorization');
    }

    public static function normalizeNickname(string $nickname): string
    {
        return NicknameValidator::normalize($nickname);
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<int, string>, user?: array<string, mixed>, mail_sent?: bool}
     */
    public function register(array $input, ?string $ipAddress = null): array
    {
        $rawNick = is_string($input['nickname'] ?? null) ? (string) $input['nickname'] : '';
        $nickCheck = NicknameValidator::validate($rawNick);
        $cleanNick = $nickCheck['clean'];
        $nickNorm = $nickCheck['normalized'];

        $rawEmail = is_string($input['email'] ?? null) ? (string) $input['email'] : '';
        $emailNorm = self::normalizeEmail($rawEmail);

        $password = is_string($input['password'] ?? null) ? (string) $input['password'] : '';
        $passwordConfirm = is_string($input['password_confirmation'] ?? null) ? (string) $input['password_confirmation'] : '';
        $inviteCode = is_string($input['invitation_code'] ?? null) ? (string) $input['invitation_code'] : '';

        $errors = $nickCheck['errors'];

        if ($emailNorm === '' || filter_var($emailNorm, FILTER_VALIDATE_EMAIL) === false || mb_strlen($emailNorm) > 190) {
            $errors[] = 'Introduce una dirección de correo electrónico válida.';
        }

        $passwordErrors = $this->validatePasswordStrength($password);
        foreach ($passwordErrors as $pErr) {
            $errors[] = $pErr;
        }

        if ($password !== $passwordConfirm) {
            $errors[] = 'La confirmación de contraseña no coincide.';
        }

        $normalizedInvite = InvitationService::normalizeCode($inviteCode);
        if ($normalizedInvite === '') {
            $errors[] = 'Es obligatorio introducir un código de invitación válido.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $invCheck = $this->invitations->lockAndValidateForRegistration($pdo, $normalizedInvite);
            if (!$invCheck['ok'] || !is_array($invCheck['invitation'] ?? null)) {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => [(string) ($invCheck['error'] ?? 'Código de invitación no válido.')]];
            }
            $invitation = $invCheck['invitation'];

            $dupStmt = $pdo->prepare(
                'SELECT id FROM users WHERE email_normalized = :email OR nickname_normalized = :nick LIMIT 1'
            );
            $dupStmt->execute(['email' => $emailNorm, 'nick' => $nickNorm]);
            if ($dupStmt->fetchColumn() !== false) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'errors' => ['No se ha podido completar el registro con los datos proporcionados. Comprueba que el nickname y el correo no estén ya en uso y que el código sea válido.'],
                ];
            }

            $playerId = $this->playerIdGen->generateUnique($pdo);
            $passwordHash = $this->hasher->hash($password);
            $defaultAvatar = (string) $this->config->get('profile.default_avatar', 'marta_explorer');
            $inviterId = (int) $invitation['inviter_user_id'];

            $insUser = $pdo->prepare(
                "INSERT INTO users (
                    player_id, nickname, nickname_normalized, email, email_normalized,
                    password_hash, birth_date, avatar_key, account_status, email_verified_at,
                    invited_by_user_id, created_at, updated_at
                ) VALUES (
                    :player_id, :nickname, :nick_norm, :email, :email_norm,
                    :password_hash, NULL, :avatar_key, 'pending_verification', NULL,
                    :invited_by, UTC_TIMESTAMP(), UTC_TIMESTAMP()
                )"
            );
            $insUser->execute([
                'player_id' => $playerId,
                'nickname' => $cleanNick,
                'nick_norm' => $nickNorm,
                'email' => $emailNorm,
                'email_norm' => $emailNorm,
                'password_hash' => $passwordHash,
                'avatar_key' => $defaultAvatar,
                'invited_by' => $inviterId,
            ]);

            $newUserId = (int) $pdo->lastInsertId();

            $this->invitations->consumeInvitation($pdo, (int) $invitation['id'], $inviterId, $newUserId, $cleanNick);

            [$plainToken, $ttlHours] = $this->createVerificationTokenRecord($pdo, $newUserId);

            $pdo->commit();

            $verifyUrl = $this->buildAbsoluteUrl('/verify-email?token=' . urlencode($plainToken));
            $mailSent = $this->mailer->sendVerificationEmail($emailNorm, $cleanNick, $verifyUrl, $ttlHours);

            $this->audit->log($newUserId, 'user_registered', 'user', (string) $newUserId, [
                'player_id' => $playerId,
                'invitation_id' => (int) $invitation['id'],
            ], $ipAddress);

            $this->adminNotifications?->notifyUserRegistered($newUserId, $cleanNick, $playerId);

            return [
                'ok' => true,
                'user' => [
                    'id' => $newUserId,
                    'player_id' => $playerId,
                    'nickname' => $cleanNick,
                    'email' => $emailNorm,
                ],
                'mail_sent' => $mailSent,
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function verifyEmailToken(string $rawToken, ?string $ipAddress = null): array
    {
        $token = trim($rawToken);
        if ($token === '' || strlen($token) < 32 || ctype_xdigit($token) === false) {
            return ['ok' => false, 'message' => 'El enlace de verificación no es válido.'];
        }

        $tokenHash = hash('sha256', $token);
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT evt.id, evt.user_id, evt.expires_at, evt.used_at, u.account_status, u.email_verified_at, u.nickname, u.player_id
                 FROM email_verification_tokens evt
                 INNER JOIN users u ON u.id = evt.user_id
                 WHERE evt.token_hash = :hash
                 FOR UPDATE'
            );
            $stmt->execute(['hash' => $tokenHash]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($row)) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'El enlace de verificación no es válido o ya ha sido utilizado.'];
            }

            if ($row['used_at'] !== null) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Este enlace de verificación ya fue utilizado anteriormente.'];
            }

            $nowUtc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
            if ((string) $row['expires_at'] <= $nowUtc) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'El enlace de verificación ha caducado. Puedes solicitar uno nuevo.'];
            }

            $markUsed = $pdo->prepare(
                'UPDATE email_verification_tokens SET used_at = UTC_TIMESTAMP() WHERE id = :id'
            );
            $markUsed->execute(['id' => (int) $row['id']]);

            $userId = (int) $row['user_id'];
            $newStatus = (string) $row['account_status'] === 'suspended' ? 'suspended' : 'active';

            $updUser = $pdo->prepare(
                'UPDATE users
                 SET email_verified_at = COALESCE(email_verified_at, UTC_TIMESTAMP()),
                     account_status = :status,
                     updated_at = UTC_TIMESTAMP()
                 WHERE id = :uid'
            );
            $updUser->execute(['status' => $newStatus, 'uid' => $userId]);

            $pdo->commit();

            $this->audit->log($userId, 'email_verified', 'user', (string) $userId, [], $ipAddress);

            $this->adminNotifications?->notifyUserEmailVerified(
                $userId,
                (string) ($row['nickname'] ?? 'Jugador'),
                (string) ($row['player_id'] ?? '')
            );

            if ($newStatus === 'suspended') {
                return ['ok' => false, 'message' => 'Tu correo se ha verificado, pero esta cuenta no se encuentra disponible en este momento.'];
            }

            return ['ok' => true, 'message' => '¡Correo verificado! Tu cuenta ya está activa y puedes iniciar sesión.'];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function resendVerification(string $rawEmail, ?string $ipAddress = null): array
    {
        $emailNorm = self::normalizeEmail($rawEmail);
        $genericMsg = 'Si existe una cuenta pendiente de verificación asociada a ese correo, se ha procesado el envío de un nuevo enlace.';

        if ($emailNorm === '' || filter_var($emailNorm, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => true, 'message' => $genericMsg];
        }

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                "SELECT id, nickname, email_normalized, account_status, email_verified_at
                 FROM users
                 WHERE email_normalized = :email
                 LIMIT 1"
            );
            $stmt->execute(['email' => $emailNorm]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($user) || $user['email_verified_at'] !== null || (string) $user['account_status'] === 'suspended') {
                $pdo->rollBack();
                return ['ok' => true, 'message' => $genericMsg];
            }

            $userId = (int) $user['id'];

            $invalidate = $pdo->prepare(
                'UPDATE email_verification_tokens SET used_at = UTC_TIMESTAMP() WHERE user_id = :uid AND used_at IS NULL'
            );
            $invalidate->execute(['uid' => $userId]);

            [$plainToken, $ttlHours] = $this->createVerificationTokenRecord($pdo, $userId);
            $pdo->commit();

            $verifyUrl = $this->buildAbsoluteUrl('/verify-email?token=' . urlencode($plainToken));
            $this->mailer->sendVerificationEmail((string) $user['email_normalized'], (string) $user['nickname'], $verifyUrl, $ttlHours);
            $this->audit->log($userId, 'verification_resent', 'user', (string) $userId, [], $ipAddress);

            return ['ok' => true, 'message' => $genericMsg];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, error?: string, requires_verification?: bool}
     */
    public function login(string $rawEmail, string $password, ?string $ipAddress = null): array
    {
        $emailNorm = self::normalizeEmail($rawEmail);
        if ($emailNorm === '' || $password === '') {
            return ['ok' => false, 'error' => 'Introduce tu correo electrónico y contraseña.'];
        }

        $pdo = $this->database->getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, player_id, nickname, email_normalized, password_hash, session_version, avatar_key, account_status, email_verified_at
             FROM users
             WHERE email_normalized = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => $emailNorm]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($user) || !$this->hasher->verify($password, (string) $user['password_hash'])) {
            $this->audit->log(null, 'login_failed', 'user', null, [], $ipAddress);
            return ['ok' => false, 'error' => 'Correo electrónico o contraseña incorrectos.'];
        }

        $userId = (int) $user['id'];
        $status = (string) $user['account_status'];

        if ($status === 'suspended') {
            $this->audit->log($userId, 'login_blocked_suspended', 'user', (string) $userId, [], $ipAddress);
            return ['ok' => false, 'error' => 'Esta cuenta no se encuentra disponible.'];
        }

        if ($status === 'pending_verification' || $user['email_verified_at'] === null) {
            return [
                'ok' => false,
                'requires_verification' => true,
                'error' => 'Debes verificar tu correo electrónico antes de iniciar sesión.',
            ];
        }

        $newHash = $this->hasher->needsRehash((string) $user['password_hash'])
            ? $this->hasher->hash($password)
            : null;

        if ($newHash !== null) {
            $upd = $pdo->prepare(
                'UPDATE users SET password_hash = :hash, last_login_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP() WHERE id = :id'
            );
            $upd->execute(['hash' => $newHash, 'id' => $userId]);
        } else {
            $upd = $pdo->prepare('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = :id');
            $upd->execute(['id' => $userId]);
        }

        $sessionVersion = (int) ($user['session_version'] ?? 1);
        $effectiveIp = $ipAddress ?? $this->requestIp;

        $this->sessionManager->regenerate(true);
        $tokenMeta = $this->authTokens->issueTokenPair(
            $userId,
            $sessionVersion,
            $this->requestIsHttps,
            $effectiveIp,
            $this->requestUserAgent
        );

        $_SESSION['_smw_user'] = [
            'id' => $userId,
            'player_id' => (string) $user['player_id'],
            'nickname' => (string) $user['nickname'],
            'avatar_key' => (string) $user['avatar_key'],
            'session_version' => $sessionVersion,
            'token_family_id' => $tokenMeta['family_id'],
            'verified' => true,
            'logged_in_at' => time(),
        ];

        $this->touchLastSeen($userId, true);
        if ($this->telemetry !== null && $this->requestContext !== null) {
            try {
                $this->telemetry->recordLogin($userId, $this->requestContext, $tokenMeta['family_id'], 'login');
            } catch (\Throwable) {
                // Nunca bloquear el inicio de sesión del jugador por telemetría o migración pendiente.
            }
        }

        $this->userResolved = false;
        $this->resolvedUser = null;

        $this->audit->log($userId, 'login_success', 'user', (string) $userId, [
            'persistent_tokens' => $tokenMeta['refresh_persisted'],
        ], $effectiveIp);
        return ['ok' => true];
    }

    public function logout(?string $ipAddress = null): void
    {
        $sessionUserId = $this->currentUserId();
        $knownFamilyId = (session_status() === PHP_SESSION_ACTIVE && is_string($_SESSION['_smw_user']['token_family_id'] ?? null))
            ? (string) $_SESSION['_smw_user']['token_family_id']
            : null;

        $tokenOwnerId = $this->authTokens->revokeCurrentTokens($this->requestIsHttps, 'logout', $knownFamilyId);
        $userId = $sessionUserId ?? $tokenOwnerId;

        if ($this->telemetry !== null) {
            try {
                $this->telemetry->closeCurrentSessionConnection($userId, $knownFamilyId, 'logout');
            } catch (\Throwable) {
            }
        }

        $this->sessionManager->resetSession();
        $this->resolvedUser = null;
        $this->userResolved = true;

        if ($userId !== null) {
            $this->audit->log($userId, 'logout', 'user', (string) $userId, [], $ipAddress ?? $this->requestIp);
        }
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function requestPasswordReset(string $rawEmail, ?string $ipAddress = null): array
    {
        $emailNorm = self::normalizeEmail($rawEmail);
        $genericMsg = 'Si el correo está asociado a una cuenta registrada, te hemos enviado instrucciones para restablecer la contraseña.';

        if ($emailNorm === '' || filter_var($emailNorm, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => true, 'message' => $genericMsg];
        }

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id, nickname, email_normalized, account_status FROM users WHERE email_normalized = :email LIMIT 1'
            );
            $stmt->execute(['email' => $emailNorm]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($user) || (string) $user['account_status'] === 'suspended') {
                $pdo->rollBack();
                return ['ok' => true, 'message' => $genericMsg];
            }

            $userId = (int) $user['id'];

            $invOld = $pdo->prepare(
                'UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE user_id = :uid AND used_at IS NULL'
            );
            $invOld->execute(['uid' => $userId]);

            $ttlMinutes = max(10, (int) $this->config->get('mail.password_reset_ttl_minutes', 60));
            $plainToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $plainToken);
            $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
                ->modify("+{$ttlMinutes} minutes")
                ->format('Y-m-d H:i:s');

            $ins = $pdo->prepare(
                'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at, created_at)
                 VALUES (:uid, :hash, :exp, UTC_TIMESTAMP())'
            );
            $ins->execute([
                'uid' => $userId,
                'hash' => $tokenHash,
                'exp' => $expiresAt,
            ]);

            $pdo->commit();

            $resetUrl = $this->buildAbsoluteUrl('/password/reset?token=' . urlencode($plainToken));
            $this->mailer->sendPasswordResetEmail((string) $user['email_normalized'], (string) $user['nickname'], $resetUrl, $ttlMinutes);
            $this->audit->log($userId, 'password_reset_requested', 'user', (string) $userId, [], $ipAddress);

            return ['ok' => true, 'message' => $genericMsg];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, errors?: array<int, string>}
     */
    public function resetPassword(string $rawToken, string $newPassword, string $confirmPassword, ?string $ipAddress = null): array
    {
        $token = trim($rawToken);
        $errors = [];

        if ($token === '' || strlen($token) < 32 || ctype_xdigit($token) === false) {
            $errors[] = 'El enlace de restablecimiento no es válido.';
        }

        foreach ($this->validatePasswordStrength($newPassword) as $err) {
            $errors[] = $err;
        }

        if ($newPassword !== $confirmPassword) {
            $errors[] = 'La confirmación de contraseña no coincide.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $tokenHash = hash('sha256', $token);
        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT prt.id, prt.user_id, prt.expires_at, prt.used_at, u.account_status
                 FROM password_reset_tokens prt
                 INNER JOIN users u ON u.id = prt.user_id
                 WHERE prt.token_hash = :hash
                 FOR UPDATE'
            );
            $stmt->execute(['hash' => $tokenHash]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($row) || $row['used_at'] !== null) {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['Este enlace de restablecimiento no es válido o ya ha sido utilizado.']];
            }

            $nowUtc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
            if ((string) $row['expires_at'] <= $nowUtc) {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['Este enlace de restablecimiento ha caducado. Solicita uno nuevo.']];
            }

            if ((string) $row['account_status'] === 'suspended') {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['No es posible restablecer la contraseña de esta cuenta.']];
            }

            $userId = (int) $row['user_id'];
            $newHash = $this->hasher->hash($newPassword);

            $updUser = $pdo->prepare(
                'UPDATE users
                 SET password_hash = :hash,
                     session_version = session_version + 1,
                     updated_at = UTC_TIMESTAMP()
                 WHERE id = :uid'
            );
            $updUser->execute(['hash' => $newHash, 'uid' => $userId]);

            $markAllUsed = $pdo->prepare(
                'UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE user_id = :uid AND used_at IS NULL'
            );
            $markAllUsed->execute(['uid' => $userId]);

            $this->authTokens->revokeAllUserTokens($userId, 'password_reset', $pdo);
            if ($this->telemetry !== null) {
                try {
                    $this->telemetry->closeAllUserConnections($userId, 'revoked', $pdo);
                } catch (\Throwable) {
                }
            }

            $pdo->commit();

            if ($this->currentUserId() === $userId) {
                $this->authTokens->clearCookies($this->requestIsHttps);
                $this->sessionManager->resetSession();
            } else {
                $rawAccess = $this->authTokens->getAccessTokenFromRequest($this->requestAuthorization);
                $claims = $rawAccess !== null ? $this->authTokens->verifyAccessToken($rawAccess, allowExpired: true) : null;
                if ($claims !== null && $claims['sub'] === $userId) {
                    $this->authTokens->clearCookies($this->requestIsHttps);
                }
            }

            $this->userResolved = false;
            $this->resolvedUser = null;

            $this->audit->log($userId, 'password_reset_completed', 'user', (string) $userId, [], $ipAddress);
            return ['ok' => true];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, errors?: array<int, string>}
     */
    public function changePassword(
        int $userId,
        string $currentPassword,
        string $newPassword,
        string $confirmPassword,
        ?string $ipAddress = null
    ): array {
        $errors = [];
        if ($currentPassword === '') {
            $errors[] = 'Debes introducir tu contraseña actual.';
        }

        foreach ($this->validatePasswordStrength($newPassword) as $err) {
            $errors[] = $err;
        }

        if ($newPassword !== $confirmPassword) {
            $errors[] = 'La confirmación de la nueva contraseña no coincide.';
        }

        if ($currentPassword !== '' && $newPassword === $currentPassword) {
            $errors[] = 'La nueva contraseña debe ser diferente de la contraseña actual.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id, password_hash, session_version, account_status FROM users WHERE id = :uid FOR UPDATE'
            );
            $stmt->execute(['uid' => $userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($user) || (string) $user['account_status'] !== 'active') {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['No es posible cambiar la contraseña de esta cuenta.']];
            }

            if (!$this->hasher->verify($currentPassword, (string) $user['password_hash'])) {
                $pdo->rollBack();
                $this->audit->log($userId, 'password_change_failed', 'user', (string) $userId, [], $ipAddress);
                return ['ok' => false, 'errors' => ['La contraseña actual no es correcta.']];
            }

            $newHash = $this->hasher->hash($newPassword);
            $newVersion = (int) ($user['session_version'] ?? 1) + 1;

            $upd = $pdo->prepare(
                'UPDATE users
                 SET password_hash = :hash,
                     session_version = :ver,
                     updated_at = UTC_TIMESTAMP()
                 WHERE id = :uid'
            );
            $upd->execute(['hash' => $newHash, 'ver' => $newVersion, 'uid' => $userId]);

            $this->authTokens->revokeAllUserTokens($userId, 'password_changed', $pdo);
            if ($this->telemetry !== null) {
                try {
                    $this->telemetry->closeAllUserConnections($userId, 'revoked', $pdo);
                } catch (\Throwable) {
                }
            }

            $pdo->commit();

            $this->sessionManager->regenerate(true);
            $tokenMeta = $this->authTokens->issueTokenPair(
                $userId,
                $newVersion,
                $this->requestIsHttps,
                $ipAddress ?? $this->requestIp,
                $this->requestUserAgent
            );

            if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['_smw_user'])) {
                $_SESSION['_smw_user']['session_version'] = $newVersion;
                $_SESSION['_smw_user']['token_family_id'] = $tokenMeta['family_id'];
            }

            if ($this->telemetry !== null && $this->requestContext !== null) {
                try {
                    $this->telemetry->recordLogin($userId, $this->requestContext, $tokenMeta['family_id'], 'login');
                } catch (\Throwable) {
                }
            }

            $this->userResolved = false;
            $this->resolvedUser = null;

            $this->audit->log($userId, 'password_changed', 'user', (string) $userId, [], $ipAddress);
            return ['ok' => true];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function currentUserId(): ?int
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $sessionUser = $_SESSION['_smw_user'] ?? null;
        if (!is_array($sessionUser) || !isset($sessionUser['id'])) {
            return null;
        }
        $id = (int) $sessionUser['id'];
        return $id > 0 ? $id : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function currentUser(): ?array
    {
        if ($this->userResolved) {
            return $this->resolvedUser;
        }

        $userId = $this->currentUserId();
        if ($userId !== null) {
            $user = $this->fetchActiveVerifiedUser($userId);
            $sessionVer = (int) ($_SESSION['_smw_user']['session_version'] ?? 0);

            if ($user === null || (int) ($user['session_version'] ?? 1) !== $sessionVer) {
                $knownFamilyId = is_string($_SESSION['_smw_user']['token_family_id'] ?? null)
                    ? (string) $_SESSION['_smw_user']['token_family_id']
                    : null;
                $this->authTokens->revokeCurrentTokens($this->requestIsHttps, 'session_invalidated', $knownFamilyId);
                $this->clearPlayerSessionSafely($userId);
                $this->resolvedUser = null;
                $this->userResolved = true;
                return null;
            }

            if (!$this->syncTokensForActiveSession($user)) {
                $this->clearPlayerSessionSafely($userId);
                $this->resolvedUser = null;
                $this->userResolved = true;
                return null;
            }

            $_SESSION['_smw_user']['nickname'] = (string) $user['nickname'];
            $_SESSION['_smw_user']['avatar_key'] = (string) $user['avatar_key'];
            $this->touchLastSeen((int) $user['id']);
            $this->touchTelemetrySafely((int) $user['id'], is_string($_SESSION['_smw_user']['token_family_id'] ?? null) ? (string) $_SESSION['_smw_user']['token_family_id'] : null);
            $this->resolvedUser = $user;
            $this->userResolved = true;
            return $user;
        }

        // Sin sesión PHP activa: restaurar automáticamente con Access Token (1 día) o Refresh Token rotativo.
        $authResult = $this->authTokens->authenticateRequest(
            $this->requestIsHttps,
            $this->requestIp,
            $this->requestUserAgent,
            $this->requestAuthorization
        );

        if ($authResult === null) {
            $this->resolvedUser = null;
            $this->userResolved = true;
            return null;
        }

        $user = $authResult['user'];
        $familyId = (string) $authResult['family_id'];
        $this->hydratePhpSession($user, $familyId);
        $this->touchLastSeen((int) $user['id']);
        $this->touchTelemetrySafely((int) $user['id'], $familyId);

        $this->resolvedUser = $user;
        $this->userResolved = true;
        return $user;
    }

    private function touchTelemetrySafely(int $userId, ?string $familyId): void
    {
        if ($this->telemetry === null || $this->requestContext === null) {
            return;
        }
        // El propio endpoint de heartbeat gestiona directamente la conexión en su transacción
        if ($this->requestContext->path() === '/api/v1/telemetry/heartbeat') {
            return;
        }
        try {
            $this->telemetry->touchSessionActivity($userId, $this->requestContext, $familyId);
        } catch (\Throwable) {
            // Degradación silenciosa si la migración 014 aún no existe
        }
    }

    /**
     * Actualiza `users.last_seen_at` en UTC con throttling en sesión (máx. 1 escritura cada 120 s por usuario).
     * Degradación controlada si la migración 007 aún no se ha aplicado en BD.
     */
    public function touchLastSeen(int $userId, bool $force = false): void
    {
        if ($userId <= 0) {
            return;
        }

        $now = time();
        $throttleSeconds = 120;

        if (!$force && session_status() === PHP_SESSION_ACTIVE) {
            $lastTouch = (int) ($_SESSION['_smw_last_seen_touch'][$userId] ?? 0);
            if ($lastTouch > 0 && ($now - $lastTouch) < $throttleSeconds) {
                return;
            }
        }

        try {
            $stmt = $this->database->getConnection()->prepare(
                'UPDATE users SET last_seen_at = UTC_TIMESTAMP() WHERE id = :id'
            );
            $stmt->execute(['id' => $userId]);

            if (session_status() === PHP_SESSION_ACTIVE) {
                if (!isset($_SESSION['_smw_last_seen_touch']) || !is_array($_SESSION['_smw_last_seen_touch'])) {
                    $_SESSION['_smw_last_seen_touch'] = [];
                }
                $_SESSION['_smw_last_seen_touch'][$userId] = $now;
            }
        } catch (\PDOException) {
            // Si aún no se ha ejecutado la migración 007, no interrumpir la sesión del jugador.
        }
    }

    /**
     * Rota explícitamente el Refresh Token actual para renovar el Access Token de 1 día.
     *
     * @return array{ok: bool, access_token_ttl?: int, refresh_token_ttl?: int, user?: array<string, mixed>}
     */
    public function refreshSessionTokens(?string $ipAddress = null): array
    {
        $plainRefresh = $this->authTokens->getRefreshTokenFromCookie();
        if ($plainRefresh === null) {
            return ['ok' => false];
        }

        $result = $this->authTokens->rotateRefreshToken(
            $plainRefresh,
            $this->requestIsHttps,
            $ipAddress ?? $this->requestIp,
            $this->requestUserAgent
        );

        if ($result === null) {
            $this->clearPlayerSessionSafely($this->currentUserId());
            $this->resolvedUser = null;
            $this->userResolved = true;
            return ['ok' => false];
        }

        $user = $result['user'];
        $familyId = (string) $result['family_id'];
        $this->hydratePhpSession($user, $familyId);
        $this->touchLastSeen((int) $user['id'], true);
        $this->touchTelemetrySafely((int) $user['id'], $familyId);
        $this->resolvedUser = $user;
        $this->userResolved = true;

        return [
            'ok' => true,
            'access_token_ttl' => $this->authTokens->accessTokenTtl(),
            'refresh_token_ttl' => $this->authTokens->refreshTokenTtl(),
            'user' => $user,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchActiveVerifiedUser(int $userId): ?array
    {
        $stmt = $this->database->getConnection()->prepare(
            'SELECT id, player_id, nickname, email, birth_date, avatar_key, account_status, email_verified_at, session_version, invited_by_user_id, created_at, last_login_at
             FROM users WHERE id = :id LIMIT 1'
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

    /**
     * Mantiene sincronizados el Access Token (1 día) y el Refresh Token cuando la sesión PHP sigue viva.
     *
     * @param array<string, mixed> $user
     */
    private function syncTokensForActiveSession(array $user): bool
    {
        $userId = (int) $user['id'];
        $sessionVer = (int) ($user['session_version'] ?? 1);

        $rawAccess = $this->authTokens->getAccessTokenFromRequest($this->requestAuthorization);
        if ($rawAccess !== null) {
            $claims = $this->authTokens->verifyAccessToken($rawAccess);
            if ($claims !== null && $claims['sub'] === $userId && $claims['ver'] === $sessionVer) {
                $familyActive = $this->authTokens->isFamilyActive($claims['fid'], $userId, $sessionVer);
                if ($familyActive === false) {
                    $this->authTokens->clearCookies($this->requestIsHttps);
                    return false;
                }
                $_SESSION['_smw_user']['token_family_id'] = $claims['fid'];
                return true;
            }
        }

        // El Access Token falta o ha caducado tras 1 día: intentar rotar el Refresh Token.
        $plainRefresh = $this->authTokens->getRefreshTokenFromCookie();
        if ($plainRefresh !== null) {
            $rotated = $this->authTokens->rotateRefreshToken(
                $plainRefresh,
                $this->requestIsHttps,
                $this->requestIp,
                $this->requestUserAgent
            );
            if ($rotated === null || (int) $rotated['user']['id'] !== $userId) {
                return false;
            }
            $_SESSION['_smw_user']['token_family_id'] = (string) $rotated['family_id'];
            return true;
        }

        // Si esta sesión ya pertenecía a una familia revocada, cerrar también la sesión PHP.
        $knownFamilyId = is_string($_SESSION['_smw_user']['token_family_id'] ?? null)
            ? (string) $_SESSION['_smw_user']['token_family_id']
            : null;
        if ($knownFamilyId !== null) {
            $familyActive = $this->authTokens->isFamilyActive($knownFamilyId, $userId, $sessionVer);
            if ($familyActive === false) {
                $this->authTokens->clearCookies($this->requestIsHttps);
                return false;
            }
        }

        // Transición transparente para sesiones activas previas al despliegue de tokens persistentes.
        $tokenMeta = $this->authTokens->issueTokenPair(
            $userId,
            $sessionVer,
            $this->requestIsHttps,
            $this->requestIp,
            $this->requestUserAgent
        );
        $_SESSION['_smw_user']['token_family_id'] = $tokenMeta['family_id'];
        return true;
    }

    /**
     * Invalida la sesión del jugador preservando `$_SESSION['_smw_admin']` si el
     * administrador tiene una sesión activa en el mismo navegador.
     */
    private function clearPlayerSessionSafely(?int $userId = null): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION[AdminAuthService::SESSION_KEY])) {
            unset($_SESSION['_smw_user']);
            if ($userId !== null && isset($_SESSION['_smw_last_seen_touch']) && is_array($_SESSION['_smw_last_seen_touch'])) {
                unset($_SESSION['_smw_last_seen_touch'][$userId]);
            } else {
                unset($_SESSION['_smw_last_seen_touch']);
            }
            return;
        }

        $this->sessionManager->resetSession();
    }

    /**
     * @param array<string, mixed> $user
     */
    private function hydratePhpSession(array $user, string $familyId): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        // Regenera sin destruir el archivo anterior para no interferir con peticiones paralelas recién llegadas.
        $this->sessionManager->regenerate(false);
        $_SESSION['_smw_user'] = [
            'id' => (int) $user['id'],
            'player_id' => (string) $user['player_id'],
            'nickname' => (string) $user['nickname'],
            'avatar_key' => (string) $user['avatar_key'],
            'session_version' => (int) ($user['session_version'] ?? 1),
            'token_family_id' => $familyId,
            'verified' => true,
            'logged_in_at' => time(),
        ];
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function createVerificationTokenRecord(PDO $pdo, int $userId): array
    {
        $ttlHours = max(1, (int) $this->config->get('mail.verification_ttl_hours', 24));
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify("+{$ttlHours} hours")
            ->format('Y-m-d H:i:s');

        $ins = $pdo->prepare(
            'INSERT INTO email_verification_tokens (user_id, token_hash, expires_at, created_at)
             VALUES (:uid, :hash, :exp, UTC_TIMESTAMP())'
        );
        $ins->execute([
            'uid' => $userId,
            'hash' => $tokenHash,
            'exp' => $expiresAt,
        ]);

        return [$plainToken, $ttlHours];
    }

    /**
     * @return array<int, string>
     */
    private function validatePasswordStrength(string $password): array
    {
        $errors = [];
        if (strlen($password) < 8) {
            $errors[] = 'La contraseña debe tener al menos 8 caracteres.';
        }
        if (strlen($password) > 128) {
            $errors[] = 'La contraseña no puede superar los 128 caracteres.';
        }
        if (preg_match('/[A-Za-z]/', $password) !== 1 || preg_match('/[0-9]/', $password) !== 1) {
            $errors[] = 'La contraseña debe incluir al menos una letra y un número.';
        }
        return $errors;
    }

    private function buildAbsoluteUrl(string $pathWithQuery): string
    {
        $baseUrl = rtrim((string) $this->config->get('app.url', 'https://www.super-marta-world.com'), '/');
        return $baseUrl . '/' . ltrim($pathWithQuery, '/');
    }
}
