<?php
declare(strict_types=1);

namespace SMW\Services;

use PDO;
use PDOException;
use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Security\PasswordHasher;
use SMW\Security\SessionManager;

/**
 * Autenticación y ciclo de vida de administradores del panel `/merengue`.
 * Totalmente aislada de la sesión de jugadores (`$_SESSION['_smw_admin']` vs `$_SESSION['_smw_user']`).
 */
final class AdminAuthService
{
    public const SESSION_KEY = '_smw_admin';

    private bool $adminResolved = false;

    /** @var array<string, mixed>|null */
    private ?array $resolvedAdmin = null;

    public function __construct(
        private readonly Database $database,
        private readonly Config $config,
        private readonly PasswordHasher $hasher,
        private readonly SessionManager $sessionManager,
        private readonly AuditLogger $audit,
        private readonly ?AdminNotificationService $adminNotifications = null
    ) {
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }

    public function isSchemaReady(): bool
    {
        try {
            $pdo = $this->database->getConnection();
            $stmt = $pdo->query('SELECT 1 FROM admins LIMIT 1');
            if ($stmt !== false) {
                $stmt->closeCursor();
            }
            return true;
        } catch (PDOException) {
            return false;
        }
    }

    public function hasAnyAdmin(): bool
    {
        try {
            $pdo = $this->database->getConnection();
            $stmt = $pdo->query('SELECT 1 FROM admins LIMIT 1');
            if ($stmt === false) {
                return false;
            }
            $exists = $stmt->fetchColumn() !== false;
            $stmt->closeCursor();
            return $exists;
        } catch (PDOException) {
            return false;
        }
    }

    public function bootstrapToken(): string
    {
        return trim((string) $this->config->get('admin.bootstrap_token', ''));
    }

    public function bootstrapEmailRestriction(): string
    {
        $raw = trim((string) $this->config->get('admin.bootstrap_email', ''));
        return $raw !== '' ? self::normalizeEmail($raw) : '';
    }

    /**
     * El alta inicial `/merengue/setup` solo está disponible si:
     * 1) La tabla `admins` existe y está vacía, y
     * 2) Se ha definido un `admin.bootstrap_token` no vacío en `config.local.php`.
     */
    public function isBootstrapEnabled(): bool
    {
        if (!$this->isSchemaReady()) {
            return false;
        }
        if ($this->hasAnyAdmin()) {
            return false;
        }
        return $this->bootstrapToken() !== '';
    }

    public function idleTimeoutSeconds(): int
    {
        return max(300, (int) $this->config->get('admin.session_idle_timeout', 7200));
    }

    /**
     * Crea el primer administrador del sistema mediante token de bootstrap.
     * Una vez creado, el proceso queda cerrado automáticamente.
     *
     * @return array{ok: bool, errors?: array<int, string>, admin_id?: int}
     */
    public function completeBootstrap(
        string $providedToken,
        string $displayName,
        string $rawEmail,
        string $password,
        string $passwordConfirm,
        ?string $ipAddress = null
    ): array {
        if (!$this->isSchemaReady()) {
            return ['ok' => false, 'errors' => ['La tabla de administradores aún no existe. Importa primero la migración 007_admin_panel_and_user_analytics.sql.']];
        }

        $expectedToken = $this->bootstrapToken();
        if ($expectedToken === '') {
            return ['ok' => false, 'errors' => ['El alta inicial del administrador no está habilitada en la configuración del servidor.']];
        }

        $errors = [];
        $cleanToken = trim($providedToken);
        if ($cleanToken === '' || !hash_equals($expectedToken, $cleanToken)) {
            $errors[] = 'El token de instalación inicial no es válido.';
        }

        $cleanName = preg_replace('/\s+/u', ' ', trim($displayName)) ?? '';
        if (mb_strlen($cleanName, 'UTF-8') < 2 || mb_strlen($cleanName, 'UTF-8') > 80) {
            $errors[] = 'El nombre visible debe tener entre 2 y 80 caracteres.';
        }

        $emailNorm = self::normalizeEmail($rawEmail);
        if ($emailNorm === '' || filter_var($emailNorm, FILTER_VALIDATE_EMAIL) === false || mb_strlen($emailNorm, 'UTF-8') > 190) {
            $errors[] = 'Introduce un correo electrónico de administrador válido.';
        } else {
            $restrictedEmail = $this->bootstrapEmailRestriction();
            if ($restrictedEmail !== '' && !hash_equals($restrictedEmail, $emailNorm)) {
                $errors[] = 'El correo introducido no coincide con el correo preautorizado en la configuración del servidor.';
            }
        }

        foreach ($this->validateAdminPasswordStrength($password) as $pErr) {
            $errors[] = $pErr;
        }

        if ($password !== $passwordConfirm) {
            $errors[] = 'La confirmación de contraseña no coincide.';
        }

        if ($errors !== []) {
            $this->audit->logAdmin(null, 'admin_bootstrap_failed', 'admin', null, [
                'reason' => 'validation_failed',
            ], $ipAddress);
            return ['ok' => false, 'errors' => $errors];
        }

        $pdo = $this->database->getConnection();
        $pdo->beginTransaction();

        try {
            $lockStmt = $pdo->query('SELECT id FROM admins LIMIT 1 FOR UPDATE');
            if ($lockStmt !== false && $lockStmt->fetchColumn() !== false) {
                $lockStmt->closeCursor();
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['Ya existe un administrador configurado. El proceso inicial está cerrado.']];
            }
            if ($lockStmt !== false) {
                $lockStmt->closeCursor();
            }

            $passwordHash = $this->hasher->hash($password);
            $ins = $pdo->prepare(
                "INSERT INTO admins (
                    email, email_normalized, display_name, password_hash, status,
                    session_version, created_at, updated_at
                ) VALUES (
                    :email, :email_norm, :display_name, :hash, 'active',
                    1, UTC_TIMESTAMP(), UTC_TIMESTAMP()
                )"
            );
            $ins->execute([
                'email' => $emailNorm,
                'email_norm' => $emailNorm,
                'display_name' => $cleanName,
                'hash' => $passwordHash,
            ]);
            $adminId = (int) $pdo->lastInsertId();

            $pdo->commit();

            $this->audit->logAdmin($adminId, 'admin_bootstrap_completed', 'admin', (string) $adminId, [
                'display_name' => $cleanName,
            ], $ipAddress);

            $this->adminNotifications?->notifyAdminBootstrapCompleted($adminId, $cleanName);

            return ['ok' => true, 'admin_id' => $adminId];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function login(string $rawEmail, string $password, ?string $ipAddress = null): array
    {
        $emailNorm = self::normalizeEmail($rawEmail);
        if ($emailNorm === '' || $password === '') {
            return ['ok' => false, 'error' => 'Introduce tu correo de administrador y contraseña.'];
        }

        if (!$this->isSchemaReady()) {
            return ['ok' => false, 'error' => 'El módulo de administración requiere importar la migración 007 en MySQL.'];
        }

        $pdo = $this->database->getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, email, email_normalized, display_name, password_hash, status, session_version
             FROM admins
             WHERE email_normalized = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => $emailNorm]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        if (!is_array($admin) || !$this->hasher->verify($password, (string) $admin['password_hash'])) {
            $this->audit->logAdmin(
                is_array($admin) ? (int) $admin['id'] : null,
                'admin_login_failed',
                'admin',
                is_array($admin) ? (string) $admin['id'] : null,
                ['email_attempted' => $emailNorm],
                $ipAddress
            );
            $this->adminNotifications?->notifyAdminLoginFailed($emailNorm, $ipAddress, 'invalid_credentials');
            return ['ok' => false, 'error' => 'Credenciales de administrador incorrectas.'];
        }

        $adminId = (int) $admin['id'];
        if ((string) $admin['status'] !== 'active') {
            $this->audit->logAdmin($adminId, 'admin_login_failed', 'admin', (string) $adminId, [
                'reason' => 'disabled',
            ], $ipAddress);
            $this->adminNotifications?->notifyAdminLoginFailed($emailNorm, $ipAddress, 'disabled');
            return ['ok' => false, 'error' => 'Esta cuenta de administración está deshabilitada.'];
        }

        $newHash = $this->hasher->needsRehash((string) $admin['password_hash'])
            ? $this->hasher->hash($password)
            : null;

        if ($newHash !== null) {
            $upd = $pdo->prepare(
                'UPDATE admins SET password_hash = :hash, last_login_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP() WHERE id = :id'
            );
            $upd->execute(['hash' => $newHash, 'id' => $adminId]);
        } else {
            $upd = $pdo->prepare('UPDATE admins SET last_login_at = UTC_TIMESTAMP() WHERE id = :id');
            $upd->execute(['id' => $adminId]);
        }

        $now = time();
        $this->sessionManager->regenerate(true);

        $_SESSION[self::SESSION_KEY] = [
            'id' => $adminId,
            'email' => (string) $admin['email'],
            'display_name' => (string) $admin['display_name'],
            'session_version' => (int) ($admin['session_version'] ?? 1),
            'logged_in_at' => $now,
            'last_active_at' => $now,
        ];

        $this->adminResolved = false;
        $this->resolvedAdmin = null;

        $this->audit->logAdmin($adminId, 'admin_login_success', 'admin', (string) $adminId, [], $ipAddress);
        $this->adminNotifications?->notifyAdminLoginSuccess($adminId, (string) $admin['display_name'], $ipAddress);

        return ['ok' => true];
    }

    public function logout(?string $ipAddress = null): void
    {
        $admin = $this->currentAdmin();
        $adminId = $admin !== null ? (int) $admin['id'] : null;

        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[self::SESSION_KEY]);
            $this->sessionManager->regenerate(true);
        }

        $this->resolvedAdmin = null;
        $this->adminResolved = true;

        if ($adminId !== null) {
            $this->audit->logAdmin($adminId, 'admin_logout', 'admin', (string) $adminId, [], $ipAddress);
        }
    }

    /**
     * Valida y devuelve el administrador activo autenticado en `$_SESSION['_smw_admin']`.
     * Nunca acepta ni consulta la sesión de jugadores (`$_SESSION['_smw_user']` ni tokens `SMW_ACCESS`/`SMW_REFRESH`).
     *
     * @return array<string, mixed>|null
     */
    public function currentAdmin(): ?array
    {
        if ($this->adminResolved) {
            return $this->resolvedAdmin;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            $this->adminResolved = true;
            $this->resolvedAdmin = null;
            return null;
        }

        $sess = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($sess) || !isset($sess['id'])) {
            $this->adminResolved = true;
            $this->resolvedAdmin = null;
            return null;
        }

        $adminId = (int) $sess['id'];
        $sessionVer = (int) ($sess['session_version'] ?? 0);
        $lastActive = (int) ($sess['last_active_at'] ?? 0);
        $now = time();

        if ($adminId <= 0 || $sessionVer <= 0 || ($now - $lastActive) > $this->idleTimeoutSeconds()) {
            unset($_SESSION[self::SESSION_KEY]);
            $this->adminResolved = true;
            $this->resolvedAdmin = null;
            return null;
        }

        try {
            $stmt = $this->database->getConnection()->prepare(
                'SELECT id, email, display_name, status, session_version, created_at, last_login_at
                 FROM admins
                 WHERE id = :id
                 LIMIT 1'
            );
            $stmt->execute(['id' => $adminId]);
            $admin = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
        } catch (PDOException) {
            $this->adminResolved = true;
            $this->resolvedAdmin = null;
            return null;
        }

        if (
            !is_array($admin)
            || (string) $admin['status'] !== 'active'
            || (int) ($admin['session_version'] ?? 0) !== $sessionVer
        ) {
            unset($_SESSION[self::SESSION_KEY]);
            $this->adminResolved = true;
            $this->resolvedAdmin = null;
            return null;
        }

        $_SESSION[self::SESSION_KEY]['last_active_at'] = $now;
        $_SESSION[self::SESSION_KEY]['display_name'] = (string) $admin['display_name'];

        $this->resolvedAdmin = $admin;
        $this->adminResolved = true;
        return $admin;
    }

    /**
     * Reautentica al administrador actualmente en sesión validando su contraseña
     * frente a `admins.password_hash` para operaciones críticas (ej. eliminación de cuentas).
     */
    public function verifyCurrentAdminPassword(int $adminId, string $password): bool
    {
        if ($adminId <= 0 || $password === '') {
            return false;
        }

        try {
            $stmt = $this->database->getConnection()->prepare(
                'SELECT id, password_hash, status
                 FROM admins
                 WHERE id = :id
                 LIMIT 1'
            );
            $stmt->execute(['id' => $adminId]);
            $admin = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
        } catch (PDOException) {
            return false;
        }

        if (!is_array($admin) || (string) ($admin['status'] ?? '') !== 'active') {
            return false;
        }

        return $this->hasher->verify($password, (string) ($admin['password_hash'] ?? ''));
    }

    /**
     * @return array<int, string>
     */
    private function validateAdminPasswordStrength(string $password): array
    {
        $errors = [];
        if (strlen($password) < 10) {
            $errors[] = 'La contraseña de administrador debe tener al menos 10 caracteres.';
        }
        if (strlen($password) > 128) {
            $errors[] = 'La contraseña no puede superar los 128 caracteres.';
        }
        if (preg_match('/[A-Za-z]/', $password) !== 1 || preg_match('/[0-9]/', $password) !== 1) {
            $errors[] = 'La contraseña debe incluir al menos una letra y un número.';
        }
        return $errors;
    }
}
