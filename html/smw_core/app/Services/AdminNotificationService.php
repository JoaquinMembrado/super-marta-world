<?php
declare(strict_types=1);

namespace SMW\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Core\Logger;
use SMW\Security\WebPushCrypto;
use Throwable;

/**
 * Servicio central de notificaciones al super-admin (`/merengue/notifications`),
 * Web Push nativo (RFC 8291/8292) y respaldo por correo SMTP.
 *
 * Garantías de seguridad y privacidad de menores:
 * - Tolerancia absoluta a fallos: ningún disparo puede lanzar excepciones ni romper flujos públicos.
 * - Modo Push `discreet` por defecto: sin nickname, player_id, email, IP ni texto libre.
 * - Prohibición estricta de almacenar o enviar `prompt_primary`/`prompt_secondary` (texto libre
 *   del Taller de Ideas), contraseñas, tokens, correos de jugadores o fechas de nacimiento.
 */
final class AdminNotificationService
{
    public const MAX_FAIL_COUNT = 5;
    public const EMAIL_COOLDOWN_SECONDS = 600;

    /** @var array<string, array{code: string, icon: string, label: string, pref_column: string}> */
    public const CATEGORIES = [
        'accounts' => [
            'code' => 'accounts',
            'icon' => '👤',
            'label' => 'Cuentas',
            'pref_column' => 'push_accounts',
        ],
        'security' => [
            'code' => 'security',
            'icon' => '🛡️',
            'label' => 'Seguridad',
            'pref_column' => 'push_security',
        ],
        'moderation' => [
            'code' => 'moderation',
            'icon' => '⚖️',
            'label' => 'Moderación',
            'pref_column' => 'push_moderation',
        ],
        'ideas' => [
            'code' => 'ideas',
            'icon' => '💡',
            'label' => 'Taller de Ideas',
            'pref_column' => 'push_ideas',
        ],
    ];

    /** @var array<string, array{code: string, label: string, badge_class: string}> */
    public const SEVERITIES = [
        'info' => [
            'code' => 'info',
            'label' => 'Info',
            'badge_class' => 'adm-badge-info',
        ],
        'warning' => [
            'code' => 'warning',
            'label' => 'Aviso',
            'badge_class' => 'adm-badge-warning',
        ],
        'critical' => [
            'code' => 'critical',
            'label' => 'Crítica',
            'badge_class' => 'adm-badge-danger',
        ],
    ];

    private const REPETITIVE_SECURITY_EVENTS = [
        'security_login_rate_limited',
        'security_admin_login_failed',
        'security_admin_login_blocked',
    ];

    private const FORBIDDEN_PAYLOAD_KEYS = [
        'password',
        'password_hash',
        'token',
        'token_hash',
        'secret',
        'auth_secret',
        'p256dh',
        'p256dh_key',
        'email',
        'email_normalized',
        'birth_date',
        'age',
        'ip',
        'ip_address',
        'prompt_primary',
        'prompt_secondary',
        'admin_internal_note',
        'admin_public_reply',
        'free_text',
        'message_text',
        'raw_text',
    ];

    private ?bool $schemaReadyCache = null;

    public function __construct(
        private readonly Database $database,
        private readonly Config $config,
        private readonly AdminWebPushClient $pushClient,
        private readonly Mailer $mailer,
        private readonly AuditLogger $audit,
        private readonly Logger $logger
    ) {
    }

    /**
     * @return array<string, array{code: string, icon: string, label: string, pref_column: string}>
     */
    public static function categories(): array
    {
        return self::CATEGORIES;
    }

    /**
     * @return array<string, array{code: string, label: string, badge_class: string}>
     */
    public static function severities(): array
    {
        return self::SEVERITIES;
    }

    public function isSchemaReady(): bool
    {
        if ($this->schemaReadyCache !== null) {
            return $this->schemaReadyCache;
        }

        try {
            $pdo = $this->database->getConnection();
            foreach (['admin_notifications', 'admin_push_subscriptions', 'admin_notification_preferences'] as $table) {
                $stmt = $pdo->query("SELECT 1 FROM {$table} LIMIT 1");
                if ($stmt !== false) {
                    $stmt->closeCursor();
                }
            }
            $this->schemaReadyCache = true;
            return true;
        } catch (Throwable) {
            $this->schemaReadyCache = false;
            return false;
        }
    }

    public function isPushConfigured(): bool
    {
        return $this->pushClient->isConfigured();
    }

    public function pushPublicKey(): string
    {
        return $this->pushClient->publicKey();
    }

    /**
     * @return array{enabled: bool, ready: bool, has_openssl: bool, has_curl: bool, has_keys: bool, has_subject: bool}
     */
    public function getPushDiagnostics(): array
    {
        return $this->pushClient->getDiagnostics();
    }

    /**
     * Sanitiza un array de metadatos eliminando estrictamente PII, credenciales y texto libre.
     *
     * @param array<string, mixed> $payload
     * @return array<string, scalar|null>
     */
    public static function sanitizeStructuredPayload(array $payload): array
    {
        $clean = [];
        foreach ($payload as $key => $value) {
            $strKey = trim((string) $key);
            if ($strKey === '') {
                continue;
            }
            $lowerKey = mb_strtolower($strKey, 'UTF-8');
            if (
                in_array($lowerKey, self::FORBIDDEN_PAYLOAD_KEYS, true)
                || str_contains($lowerKey, 'password')
                || str_contains($lowerKey, 'token')
                || str_contains($lowerKey, 'secret')
                || str_contains($lowerKey, 'prompt_')
                || str_contains($lowerKey, 'email')
                || str_contains($lowerKey, 'birth')
            ) {
                continue;
            }

            if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
                $clean[$strKey] = $value;
            } elseif (is_string($value)) {
                $cleanVal = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
                $cleanVal = trim(preg_replace('/\s+/u', ' ', $cleanVal) ?? '');
                $clean[$strKey] = mb_substr($cleanVal, 0, 120, 'UTF-8');
            }
        }

        return $clean;
    }

    /**
     * Construye el payload Web Push aplicando estrictamente las reglas de privacidad
     * (`discreet` por defecto vs `summary` con solo metadatos estructurados).
     *
     * @param array{
     *   event_type: string,
     *   category: string,
     *   severity: string,
     *   title: string,
     *   body: string,
     *   action_url: string
     * } $event
     * @return array<string, mixed>
     */
    public static function buildWebPushPayload(string $privacyMode, array $event, int $unreadCount = 0): array
    {
        $mode = $privacyMode === 'summary' ? 'summary' : 'discreet';
        $eventType = (string) ($event['event_type'] ?? 'generic');
        $category = (string) ($event['category'] ?? 'security');
        $severity = (string) ($event['severity'] ?? 'info');
        $actionUrl = self::sanitizeAdminActionUrl((string) ($event['action_url'] ?? '/merengue/notifications'));

        if ($mode === 'discreet') {
            $body = match (true) {
                $eventType === 'user_registered' => 'Nuevo registro de cuenta · Abre Merengue para revisar',
                $eventType === 'user_email_verified' => 'Cuenta verificada · Abre Merengue',
                $eventType === 'suggestion_urgent_bug' => 'Fallo bloqueante reportado en Super Marta World · Abre Merengue',
                $eventType === 'suggestion_created' => 'Nueva idea en el Taller de Ideas · Abre Merengue para leerla',
                $eventType === 'push_test' => 'Notificación Push de prueba recibida correctamente.',
                $category === 'accounts' => 'Novedad en cuentas de jugadores · Abre Merengue',
                $category === 'moderation' => 'Nuevo aviso de moderación · Abre Merengue',
                $category === 'ideas' => 'Nueva actividad en el Taller de Ideas · Abre Merengue',
                default => 'Alerta de seguridad en Super Marta World · Abre Merengue',
            };

            return [
                'title' => 'Merengue Admin',
                'body' => $body,
                'url' => $actionUrl,
                'tag' => 'merengue-' . $category,
                'renotify' => true,
                'unread_count' => max(0, $unreadCount),
                'category' => $category,
                'severity' => $severity,
                'privacy_mode' => 'discreet',
            ];
        }

        // Modo `summary`: solo metadatos estructurados ya validados (nunca texto libre ni datos sensibles)
        $summaryTitle = mb_substr(trim((string) ($event['title'] ?? 'Merengue Admin')), 0, 110, 'UTF-8');
        $summaryBody = mb_substr(trim((string) ($event['body'] ?? 'Abre Merengue para consultar el detalle.')), 0, 220, 'UTF-8');

        return [
            'title' => $summaryTitle !== '' ? $summaryTitle : 'Merengue Admin',
            'body' => $summaryBody !== '' ? $summaryBody : 'Abre Merengue para revisar esta alerta.',
            'url' => $actionUrl,
            'tag' => 'merengue-' . $category . '-' . $eventType,
            'renotify' => true,
            'unread_count' => max(0, $unreadCount),
            'category' => $category,
            'severity' => $severity,
            'privacy_mode' => 'summary',
        ];
    }

    /**
     * Punto de entrada genérico y tolerante a fallos para notificar a todos los administradores activos.
     *
     * @param array<string, mixed> $payload Metadatos estructurados (se sanitizan estrictamente)
     * @param array<string, string> $emailMeta Filas estructuradas opcionales para el correo SMTP
     */
    public function notifyAdmins(
        string $eventType,
        string $category,
        string $severity,
        string $title,
        string $body,
        string $actionUrl = '/merengue/notifications',
        array $payload = [],
        ?string $dedupeKey = null,
        int $dedupeWindowSeconds = 60,
        array $emailMeta = []
    ): void {
        try {
            if (!$this->isSchemaReady()) {
                return;
            }

            $cleanCategory = array_key_exists($category, self::CATEGORIES) ? $category : 'security';
            $cleanSeverity = array_key_exists($severity, self::SEVERITIES) ? $severity : 'info';
            $cleanEventType = mb_substr(preg_replace('/[^a-z0-9_]/i', '_', trim($eventType)) ?? 'event', 0, 64, 'UTF-8');
            $cleanTitle = self::cleanSingleLine($title, 160);
            $cleanBody = self::cleanSingleLine($body, 500);
            $cleanActionUrl = self::sanitizeAdminActionUrl($actionUrl);
            $cleanDedupe = $dedupeKey !== null && trim($dedupeKey) !== ''
                ? mb_substr(trim($dedupeKey), 0, 120, 'UTF-8')
                : null;
            $safeWindow = max(0, min(86400, $dedupeWindowSeconds));

            $sanitizedPayload = self::sanitizeStructuredPayload($payload);
            $payloadJson = $sanitizedPayload !== []
                ? json_encode($sanitizedPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;
            if (!is_string($payloadJson)) {
                $payloadJson = null;
            }

            $pdo = $this->database->getConnection();
            $adminsStmt = $pdo->query(
                "SELECT id, email, display_name
                 FROM admins
                 WHERE status = 'active'
                 ORDER BY id ASC"
            );
            $admins = $adminsStmt !== false ? $adminsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
            if ($adminsStmt !== false) {
                $adminsStmt->closeCursor();
            }

            if ($admins === []) {
                return;
            }

            $prefCol = self::CATEGORIES[$cleanCategory]['pref_column'];
            $categoryLabel = self::CATEGORIES[$cleanCategory]['label'];

            foreach ($admins as $adminRow) {
                $adminId = (int) ($adminRow['id'] ?? 0);
                if ($adminId <= 0) {
                    continue;
                }

                // 1. Deduplicación anti-spam por (admin_id, dedupe_key, ventana)
                if ($cleanDedupe !== null && $safeWindow > 0 && $this->isDuplicateInWindow($pdo, $adminId, $cleanDedupe, $safeWindow)) {
                    continue;
                }

                // 2. Insertar alerta en bandeja persistente
                $insStmt = $pdo->prepare(
                    "INSERT INTO admin_notifications (
                        admin_id, event_type, category, severity, title, body,
                        action_url, payload_json, dedupe_key, is_read,
                        push_status, email_status, created_at
                     ) VALUES (
                        :admin_id, :event_type, :category, :severity, :title, :body,
                        :action_url, :payload_json, :dedupe_key, 0,
                        'skipped', 'skipped', UTC_TIMESTAMP()
                     )"
                );
                $insStmt->execute([
                    'admin_id' => $adminId,
                    'event_type' => $cleanEventType,
                    'category' => $cleanCategory,
                    'severity' => $cleanSeverity,
                    'title' => $cleanTitle,
                    'body' => $cleanBody,
                    'action_url' => $cleanActionUrl,
                    'payload_json' => $payloadJson,
                    'dedupe_key' => $cleanDedupe,
                ]);
                $notificationId = (int) $pdo->lastInsertId();

                // 3. Cargar preferencias del administrador
                $prefs = $this->getPreferences($adminId);
                $pushAllowedForCat = !empty($prefs[$prefCol]);
                $pushStatus = 'skipped';
                $hadActiveSubs = false;

                // 4. Envío Web Push si corresponde
                if ($pushAllowedForCat && $this->pushClient->isConfigured()) {
                    $activeSubs = $this->fetchActiveSubscriptions($pdo, $adminId);
                    $hadActiveSubs = $activeSubs !== [];

                    if ($hadActiveSubs) {
                        $unreadNow = $this->unreadCount($adminId);
                        $pushPayload = self::buildWebPushPayload(
                            (string) ($prefs['push_privacy_mode'] ?? 'discreet'),
                            [
                                'event_type' => $cleanEventType,
                                'category' => $cleanCategory,
                                'severity' => $cleanSeverity,
                                'title' => $cleanTitle,
                                'body' => $cleanBody,
                                'action_url' => $cleanActionUrl,
                            ],
                            $unreadNow
                        );
                        $urgency = $cleanSeverity === 'critical' ? 'high' : 'normal';
                        $batchResults = $this->pushClient->sendBatch($activeSubs, $pushPayload, $urgency);
                        $anyOk = false;

                        foreach ($batchResults as $res) {
                            $this->applyDeliveryOutcome($pdo, $res);
                            if (!empty($res['ok'])) {
                                $anyOk = true;
                            }
                        }

                        $pushStatus = $anyOk ? 'sent' : 'failed';
                    }
                }

                // 5. Respaldo / alerta crítica por Email SMTP
                $emailStatus = 'skipped';
                $shouldSendCriticalEmail = $cleanSeverity === 'critical' && !empty($prefs['email_critical_enabled']);
                $shouldSendFallbackEmail = in_array($cleanSeverity, ['warning', 'critical'], true)
                    && !empty($prefs['email_fallback_enabled'])
                    && (!$hadActiveSubs || $pushStatus !== 'sent');

                if (($shouldSendCriticalEmail || $shouldSendFallbackEmail) && $this->mailer->isReady()) {
                    $blockedByCooldown = in_array($cleanEventType, self::REPETITIVE_SECURITY_EVENTS, true)
                        && $this->isEmailInCooldown($pdo, $adminId, $cleanEventType);

                    if (!$blockedByCooldown) {
                        $sentMail = $this->mailer->sendAdminAlertEmail(
                            (string) ($adminRow['email'] ?? ''),
                            (string) ($adminRow['display_name'] ?? 'Administrador'),
                            $cleanSeverity,
                            $categoryLabel,
                            $cleanTitle,
                            $cleanBody,
                            $cleanActionUrl,
                            $emailMeta
                        );
                        $emailStatus = $sentMail ? 'sent' : 'failed';
                    }
                }

                // 6. Actualizar estado de canales en la notificación registrada
                if ($pushStatus !== 'skipped' || $emailStatus !== 'skipped') {
                    $updStmt = $pdo->prepare(
                        'UPDATE admin_notifications
                         SET push_status = :ps, email_status = :es
                         WHERE id = :id'
                    );
                    $updStmt->execute([
                        'ps' => $pushStatus,
                        'es' => $emailStatus,
                        'id' => $notificationId,
                    ]);
                }
            }
        } catch (Throwable $e) {
            $this->logger->error('Error controlado en AdminNotificationService::notifyAdmins.', [
                'event_type' => $eventType,
                'code' => $e->getCode(),
            ]);
        }
    }

    // =========================================================================
    // MÉTODOS DE EVENTO DE ALTO NIVEL (CUENTAS, SEGURIDAD, MODERACIÓN E IDEAS)
    // =========================================================================

    public function notifyUserRegistered(int $userId, string $nickname, string $playerId): void
    {
        $safeNick = self::cleanSingleLine($nickname, 40);
        $safePid = self::cleanSingleLine($playerId, 20);
        $this->notifyAdmins(
            eventType: 'user_registered',
            category: 'accounts',
            severity: 'info',
            title: "Nuevo registro: @{$safeNick}",
            body: "Se ha registrado @{$safeNick} ({$safePid}). Pendiente de verificación de correo.",
            actionUrl: '/merengue/users/' . max(1, $userId),
            payload: [
                'user_id' => $userId,
                'nickname' => $safeNick,
                'player_id' => $safePid,
            ],
            dedupeKey: 'user_registered:' . $userId,
            dedupeWindowSeconds: 60
        );
    }

    public function notifyUserEmailVerified(int $userId, string $nickname, string $playerId): void
    {
        $safeNick = self::cleanSingleLine($nickname, 40);
        $safePid = self::cleanSingleLine($playerId, 20);
        $this->notifyAdmins(
            eventType: 'user_email_verified',
            category: 'accounts',
            severity: 'info',
            title: "Cuenta verificada: @{$safeNick}",
            body: "El jugador @{$safeNick} ({$safePid}) ha verificado su correo y su cuenta ya está activa.",
            actionUrl: '/merengue/users/' . max(1, $userId),
            payload: [
                'user_id' => $userId,
                'nickname' => $safeNick,
                'player_id' => $safePid,
            ],
            dedupeKey: 'user_email_verified:' . $userId,
            dedupeWindowSeconds: 60
        );
    }

    public function notifyLoginOrRegisterRateLimited(string $action, ?string $ipAddress, int $retryAfter): void
    {
        $cleanAction = $action === 'register' ? 'register' : 'login';
        $actionLabel = $cleanAction === 'register' ? 'registro de jugadores' : 'inicio de sesión de jugadores';
        $ipHash = substr(hash('sha256', trim((string) $ipAddress)), 0, 12);

        $this->notifyAdmins(
            eventType: 'security_login_rate_limited',
            category: 'security',
            severity: 'warning',
            title: 'Límite de intentos activado (' . ($cleanAction === 'register' ? 'Registro' : 'Login') . ')',
            body: "Se ha bloqueado temporalmente un origen (#{$ipHash}) por exceso de intentos en {$actionLabel} ({$retryAfter} s).",
            actionUrl: '/merengue/notifications?category=security',
            payload: [
                'action' => $cleanAction,
                'ip_hash' => $ipHash,
                'retry_after' => max(1, $retryAfter),
            ],
            dedupeKey: 'security_login_rate_limited:' . $cleanAction . ':' . $ipHash,
            dedupeWindowSeconds: 600,
            emailMeta: [
                'Origen (hash)' => '#' . $ipHash,
                'Flujo' => ucfirst($actionLabel),
                'Bloqueo' => max(1, $retryAfter) . ' segundos',
            ]
        );
    }

    public function notifyAdminLoginFailed(string $emailNormalized, ?string $ipAddress, string $reason = 'invalid_credentials'): void
    {
        $ipHash = substr(hash('sha256', trim((string) $ipAddress)), 0, 12);
        $targetHash = substr(hash('sha256', mb_strtolower(trim($emailNormalized), 'UTF-8')), 0, 10);
        $recentFailures = $this->countRecentAdminLoginFailures($ipAddress);
        $isEscalated = $recentFailures >= 3;
        $severity = $isEscalated ? 'critical' : 'warning';
        $dedupeSuffix = $isEscalated ? ':crit' : ':warn';

        $this->notifyAdmins(
            eventType: 'security_admin_login_failed',
            category: 'security',
            severity: $severity,
            title: $isEscalated
                ? 'Múltiples intentos fallidos en /merengue/login'
                : 'Intento fallido en /merengue/login',
            body: $isEscalated
                ? "Se han detectado {$recentFailures} intentos fallidos recientes en /merengue/login desde origen #{$ipHash}."
                : "Se ha registrado un intento fallido de acceso administrativo en /merengue/login desde origen #{$ipHash}.",
            actionUrl: '/merengue/notifications?category=security',
            payload: [
                'ip_hash' => $ipHash,
                'target_hash' => $targetHash,
                'recent_failures' => $recentFailures,
                'reason' => self::cleanSingleLine($reason, 40),
            ],
            dedupeKey: 'security_admin_login_failed:' . $ipHash . ':' . $targetHash . $dedupeSuffix,
            dedupeWindowSeconds: 300,
            emailMeta: [
                'Panel' => '/merengue/login',
                'Origen (hash)' => '#' . $ipHash,
                'Fallos recientes (15 min)' => (string) max(1, $recentFailures),
            ]
        );
    }

    public function notifyAdminLoginBlocked(string $emailNormalized, ?string $ipAddress, int $retryAfter): void
    {
        $ipHash = substr(hash('sha256', trim((string) $ipAddress)), 0, 12);
        $targetHash = substr(hash('sha256', mb_strtolower(trim($emailNormalized), 'UTF-8')), 0, 10);

        $this->notifyAdmins(
            eventType: 'security_admin_login_blocked',
            category: 'security',
            severity: 'critical',
            title: 'Acceso a /merengue/login bloqueado por fuerza bruta',
            body: "El RateLimiter ha bloqueado temporalmente al origen #{$ipHash} en /merengue/login durante {$retryAfter} segundos.",
            actionUrl: '/merengue/notifications?category=security',
            payload: [
                'ip_hash' => $ipHash,
                'target_hash' => $targetHash,
                'retry_after' => max(1, $retryAfter),
            ],
            dedupeKey: 'security_admin_login_blocked:' . $ipHash . ':' . $targetHash,
            dedupeWindowSeconds: 600,
            emailMeta: [
                'Panel' => '/merengue/login',
                'Origen (hash)' => '#' . $ipHash,
                'Bloqueo' => max(1, $retryAfter) . ' segundos',
            ]
        );
    }

    public function notifyAdminLoginSuccess(int $adminId, string $displayName, ?string $ipAddress): void
    {
        $safeName = self::cleanSingleLine($displayName, 80);
        $ipHash = substr(hash('sha256', trim((string) $ipAddress)), 0, 12);

        $this->notifyAdmins(
            eventType: 'admin_login_success',
            category: 'security',
            severity: 'info',
            title: "Inicio de sesión en Merengue: {$safeName}",
            body: "El administrador {$safeName} ha iniciado sesión correctamente en /merengue (origen #{$ipHash}).",
            actionUrl: '/merengue/notifications?category=security',
            payload: [
                'actor_admin_id' => $adminId,
                'display_name' => $safeName,
                'ip_hash' => $ipHash,
            ],
            dedupeKey: 'admin_login_success:' . $adminId . ':' . $ipHash,
            dedupeWindowSeconds: 60
        );
    }

    public function notifyAdminBootstrapCompleted(int $adminId, string $displayName): void
    {
        $safeName = self::cleanSingleLine($displayName, 80);

        $this->notifyAdmins(
            eventType: 'admin_bootstrap_completed',
            category: 'security',
            severity: 'critical',
            title: 'Activación inicial de Merengue completada',
            body: "Se ha completado /merengue/setup creando el administrador inicial «{$safeName}». Recuerda vaciar admin.bootstrap_token.",
            actionUrl: '/merengue/notifications?category=security',
            payload: [
                'actor_admin_id' => $adminId,
                'display_name' => $safeName,
            ],
            dedupeKey: 'admin_bootstrap_completed:' . $adminId,
            dedupeWindowSeconds: 600,
            emailMeta: [
                'Administrador creado' => $safeName,
                'Acción recomendada' => 'Vaciar admin.bootstrap_token en config.local.php',
            ]
        );
    }

    public function notifySocialUserBlocked(
        int $blockerId,
        string $blockerNickname,
        int $blockedUserId,
        string $blockedNickname,
        string $blockedPlayerId
    ): void {
        $safeBlocker = self::cleanSingleLine($blockerNickname, 40);
        $safeBlocked = self::cleanSingleLine($blockedNickname, 40);
        $safePid = self::cleanSingleLine($blockedPlayerId, 20);

        $this->notifyAdmins(
            eventType: 'social_user_blocked',
            category: 'moderation',
            severity: 'warning',
            title: "Bloqueo entre jugadores: @{$safeBlocked}",
            body: "El jugador @{$safeBlocker} ha bloqueado a @{$safeBlocked} ({$safePid}). Revisa la ficha si es necesario.",
            actionUrl: '/merengue/users/' . max(1, $blockedUserId),
            payload: [
                'blocker_user_id' => $blockerId,
                'blocker_nickname' => $safeBlocker,
                'blocked_user_id' => $blockedUserId,
                'blocked_nickname' => $safeBlocked,
                'blocked_player_id' => $safePid,
            ],
            dedupeKey: 'social_user_blocked:' . $blockerId . ':' . $blockedUserId,
            dedupeWindowSeconds: 300,
            emailMeta: [
                'Jugador que bloquea' => '@' . $safeBlocker,
                'Jugador bloqueado' => "@{$safeBlocked} ({$safePid})",
            ]
        );
    }

    public function notifyAdminAccountSuspended(
        int $userId,
        string $nickname,
        string $playerId,
        string $reasonLabel
    ): void {
        $safeNick = self::cleanSingleLine($nickname, 40);
        $safePid = self::cleanSingleLine($playerId, 20);
        $safeReason = self::cleanSingleLine($reasonLabel, 100);

        $this->notifyAdmins(
            eventType: 'admin_account_suspended',
            category: 'moderation',
            severity: 'warning',
            title: "Cuenta suspendida: @{$safeNick}",
            body: "Se ha suspendido la cuenta de @{$safeNick} ({$safePid}). Motivo: {$safeReason}.",
            actionUrl: '/merengue/users/' . max(1, $userId),
            payload: [
                'user_id' => $userId,
                'nickname' => $safeNick,
                'player_id' => $safePid,
                'reason_label' => $safeReason,
            ],
            dedupeKey: 'admin_account_suspended:' . $userId,
            dedupeWindowSeconds: 60,
            emailMeta: [
                'Jugador' => "@{$safeNick} ({$safePid})",
                'Motivo' => $safeReason,
            ]
        );
    }

    public function notifyAdminAccountUnsuspended(
        int $userId,
        string $nickname,
        string $playerId,
        string $restoredStatus
    ): void {
        $safeNick = self::cleanSingleLine($nickname, 40);
        $safePid = self::cleanSingleLine($playerId, 20);
        $statusLabel = $restoredStatus === 'active' ? 'Activo' : 'Pendiente de verificación';

        $this->notifyAdmins(
            eventType: 'admin_account_unsuspended',
            category: 'moderation',
            severity: 'info',
            title: "Cuenta desbloqueada: @{$safeNick}",
            body: "La cuenta de @{$safeNick} ({$safePid}) ha vuelto al estado «{$statusLabel}».",
            actionUrl: '/merengue/users/' . max(1, $userId),
            payload: [
                'user_id' => $userId,
                'nickname' => $safeNick,
                'player_id' => $safePid,
                'restored_status' => $restoredStatus,
            ],
            dedupeKey: 'admin_account_unsuspended:' . $userId,
            dedupeWindowSeconds: 60
        );
    }

    public function notifyAdminAccountDeleted(
        int $deletedUserId,
        string $deletedNickname,
        string $deletedPlayerId,
        string $mode,
        string $reasonCode
    ): void {
        $safeNick = self::cleanSingleLine($deletedNickname, 40);
        $safePid = self::cleanSingleLine($deletedPlayerId, 20);
        $modeLabel = $mode === 'transfer' ? 'con transferencia de linaje' : 'eliminación limpia';

        $this->notifyAdmins(
            eventType: 'admin_account_deleted',
            category: 'moderation',
            severity: 'critical',
            title: "Cuenta eliminada: @{$safeNick}",
            body: "Se ha eliminado definitivamente la cuenta @{$safeNick} ({$safePid}) mediante {$modeLabel}.",
            actionUrl: '/merengue/users',
            payload: [
                'deleted_user_id' => $deletedUserId,
                'deleted_nickname' => $safeNick,
                'deleted_player_id' => $safePid,
                'mode' => $mode === 'transfer' ? 'transfer' : 'clean',
                'reason_code' => self::cleanSingleLine($reasonCode, 40),
            ],
            dedupeKey: 'admin_account_deleted:' . $deletedUserId,
            dedupeWindowSeconds: 60,
            emailMeta: [
                'Cuenta eliminada' => "@{$safeNick} ({$safePid})",
                'Modo' => ucfirst($modeLabel),
                'Código de motivo' => self::cleanSingleLine($reasonCode, 40),
            ]
        );
    }

    /**
     * Notificación del Taller de Ideas (`suggestion_created` y `suggestion_urgent_bug`).
     * REGLA ESTRICTA: recibe y procesa ÚNICAMENTE metadatos estructurados — JAMÁS texto libre.
     *
     * @param array{
     *   suggestion_id: int,
     *   category: string,
     *   category_label: string,
     *   area_code: string,
     *   area_label: string,
     *   sub_area_code?: ?string,
     *   sub_area_label?: ?string,
     *   feeling_code: string,
     *   feeling_label: string,
     *   nickname: string,
     *   player_id?: string
     * } $meta
     */
    public function notifySuggestionCreated(array $meta): void
    {
        $suggestionId = (int) ($meta['suggestion_id'] ?? 0);
        if ($suggestionId <= 0) {
            return;
        }

        $resolved = self::buildSuggestionEventDescriptor($meta);

        $this->notifyAdmins(
            eventType: $resolved['event_type'],
            category: 'ideas',
            severity: $resolved['severity'],
            title: $resolved['title'],
            body: $resolved['body'],
            actionUrl: $resolved['action_url'],
            payload: $resolved['payload'],
            dedupeKey: 'suggestion:' . $suggestionId,
            dedupeWindowSeconds: 86400,
            emailMeta: $resolved['email_meta']
        );
    }

    /**
     * Calcula de forma determinista el descriptor estructurado de un evento del Taller de Ideas
     * (separado como método puro para poder verificarse también en pruebas unitarias sin BD).
     *
     * @param array<string, mixed> $meta
     * @return array{
     *   event_type: string,
     *   category: string,
     *   severity: string,
     *   urgency: string,
     *   title: string,
     *   body: string,
     *   action_url: string,
     *   payload: array<string, scalar|null>,
     *   email_meta: array<string, string>
     * }
     */
    public static function buildSuggestionEventDescriptor(array $meta): array
    {
        $suggestionId = max(1, (int) ($meta['suggestion_id'] ?? 0));
        $cat = trim((string) ($meta['category'] ?? 'new_idea'));
        $catLabel = self::cleanSingleLine((string) ($meta['category_label'] ?? $cat), 48);
        $areaCode = self::cleanSingleLine((string) ($meta['area_code'] ?? 'general'), 64);
        $areaLabel = self::cleanSingleLine((string) ($meta['area_label'] ?? $areaCode), 64);
        $subAreaCode = isset($meta['sub_area_code']) && is_string($meta['sub_area_code']) && trim($meta['sub_area_code']) !== ''
            ? self::cleanSingleLine($meta['sub_area_code'], 64)
            : null;
        $subAreaLabel = isset($meta['sub_area_label']) && is_string($meta['sub_area_label']) && trim($meta['sub_area_label']) !== ''
            ? self::cleanSingleLine($meta['sub_area_label'], 64)
            : null;
        $feelingCode = self::cleanSingleLine((string) ($meta['feeling_code'] ?? ''), 32);
        $feelingLabel = self::cleanSingleLine((string) ($meta['feeling_label'] ?? $feelingCode), 64);
        $nickname = self::cleanSingleLine((string) ($meta['nickname'] ?? 'Jugador'), 40);
        $playerId = self::cleanSingleLine((string) ($meta['player_id'] ?? ''), 20);

        $isUrgentBug = $cat === 'bug' && $feelingCode === 'blocker';
        $eventType = $isUrgentBug ? 'suggestion_urgent_bug' : 'suggestion_created';
        $severity = match (true) {
            $isUrgentBug => 'critical',
            in_array($cat, ['bug', 'confusion'], true) => 'warning',
            default => 'info',
        };

        $placeText = $subAreaLabel !== null ? "{$areaLabel} ({$subAreaLabel})" : $areaLabel;

        if ($isUrgentBug) {
            $title = "Fallo bloqueante en {$placeText}";
            $body = "Fallo bloqueante en {$placeText} · Impacto: {$feelingLabel} · por @{$nickname}. Abre la ficha para leer el detalle.";
        } else {
            $title = "{$catLabel} en {$placeText}";
            $body = "{$catLabel} para {$placeText} ({$feelingLabel}) · por @{$nickname}. Abre Merengue para leerla.";
        }

        $payload = self::sanitizeStructuredPayload([
            'suggestion_id' => $suggestionId,
            'category' => $cat,
            'category_label' => $catLabel,
            'area_code' => $areaCode,
            'area_label' => $areaLabel,
            'sub_area_code' => $subAreaCode,
            'sub_area_label' => $subAreaLabel,
            'feeling_code' => $feelingCode,
            'feeling_label' => $feelingLabel,
            'nickname' => $nickname,
            'player_id' => $playerId !== '' ? $playerId : null,
            'is_urgent_bug' => $isUrgentBug,
        ]);

        $emailMeta = [
            'Tipo' => $isUrgentBug ? 'Fallo bloqueante (Urgente)' : $catLabel,
            'Lugar' => $placeText,
            'Emoción / Impacto' => $feelingLabel,
            'Jugador' => $playerId !== '' ? "@{$nickname} ({$playerId})" : "@{$nickname}",
        ];

        return [
            'event_type' => $eventType,
            'category' => 'ideas',
            'severity' => $severity,
            'urgency' => $severity === 'critical' ? 'high' : 'normal',
            'title' => self::cleanSingleLine($title, 160),
            'body' => self::cleanSingleLine($body, 500),
            'action_url' => '/merengue/suggestions/' . $suggestionId,
            'payload' => $payload,
            'email_meta' => $emailMeta,
        ];
    }

    // =========================================================================
    // CONSULTA DE BANDEJA, PREFERENCIAS Y SUSCRIPCIONES PUSH
    // =========================================================================

    public function unreadCount(int $adminId): int
    {
        if ($adminId <= 0 || !$this->isSchemaReady()) {
            return 0;
        }

        try {
            $stmt = $this->database->getConnection()->prepare(
                'SELECT COUNT(*) FROM admin_notifications WHERE admin_id = :aid AND is_read = 0'
            );
            $stmt->execute(['aid' => $adminId]);
            $count = (int) $stmt->fetchColumn();
            $stmt->closeCursor();
            return max(0, $count);
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @return array{unread_count: int, total_count: int, critical_unread: int, ideas_unread: int, active_devices: int}
     */
    public function getKpis(int $adminId): array
    {
        $empty = [
            'unread_count' => 0,
            'total_count' => 0,
            'critical_unread' => 0,
            'ideas_unread' => 0,
            'active_devices' => 0,
        ];
        if ($adminId <= 0 || !$this->isSchemaReady()) {
            return $empty;
        }

        try {
            $pdo = $this->database->getConnection();
            $stmt = $pdo->prepare(
                "SELECT
                    COUNT(*) AS total_count,
                    SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END) AS unread_count,
                    SUM(CASE WHEN is_read = 0 AND severity = 'critical' THEN 1 ELSE 0 END) AS critical_unread,
                    SUM(CASE WHEN is_read = 0 AND category = 'ideas' THEN 1 ELSE 0 END) AS ideas_unread
                 FROM admin_notifications
                 WHERE admin_id = :aid"
            );
            $stmt->execute(['aid' => $adminId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $stmt->closeCursor();

            $devStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM admin_push_subscriptions WHERE admin_id = :aid AND is_active = 1'
            );
            $devStmt->execute(['aid' => $adminId]);
            $activeDevices = (int) $devStmt->fetchColumn();
            $devStmt->closeCursor();

            return [
                'unread_count' => (int) ($row['unread_count'] ?? 0),
                'total_count' => (int) ($row['total_count'] ?? 0),
                'critical_unread' => (int) ($row['critical_unread'] ?? 0),
                'ideas_unread' => (int) ($row['ideas_unread'] ?? 0),
                'active_devices' => max(0, $activeDevices),
            ];
        } catch (Throwable) {
            return $empty;
        }
    }

    /**
     * @param array<string, mixed> $rawFilters
     * @return array{
     *   items: array<int, array<string, mixed>>,
     *   filters: array{category: string, state: string, per_page: string},
     *   pagination: array{page: int, per_page: int, total_items: int, total_pages: int}
     * }
     */
    public function listForAdmin(int $adminId, array $rawFilters = []): array
    {
        $category = trim((string) ($rawFilters['category'] ?? 'all'));
        if ($category !== 'all' && !array_key_exists($category, self::CATEGORIES)) {
            $category = 'all';
        }

        $state = trim((string) ($rawFilters['state'] ?? 'all'));
        if (!in_array($state, ['all', 'unread'], true)) {
            $state = 'all';
        }

        $perPageRaw = (int) ($rawFilters['per_page'] ?? 25);
        $perPage = in_array($perPageRaw, [15, 25, 50], true) ? $perPageRaw : 25;
        $page = max(1, (int) ($rawFilters['page'] ?? 1));

        $emptyResult = [
            'items' => [],
            'filters' => [
                'category' => $category,
                'state' => $state,
                'per_page' => (string) $perPage,
            ],
            'pagination' => [
                'page' => 1,
                'per_page' => $perPage,
                'total_items' => 0,
                'total_pages' => 1,
            ],
        ];

        if ($adminId <= 0 || !$this->isSchemaReady()) {
            return $emptyResult;
        }

        try {
            $where = ['admin_id = :aid'];
            $params = ['aid' => $adminId];

            if ($category !== 'all') {
                $where[] = 'category = :cat';
                $params['cat'] = $category;
            }
            if ($state === 'unread') {
                $where[] = 'is_read = 0';
            }

            $whereSql = implode(' AND ', $where);
            $pdo = $this->database->getConnection();

            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM admin_notifications WHERE {$whereSql}");
            $countStmt->execute($params);
            $totalItems = (int) $countStmt->fetchColumn();
            $countStmt->closeCursor();

            $totalPages = max(1, (int) ceil($totalItems / $perPage));
            if ($page > $totalPages) {
                $page = $totalPages;
            }
            $offset = ($page - 1) * $perPage;

            $stmt = $pdo->prepare(
                "SELECT id, event_type, category, severity, title, body, action_url,
                        is_read, read_at, push_status, email_status, created_at
                 FROM admin_notifications
                 WHERE {$whereSql}
                 ORDER BY is_read ASC, created_at DESC, id DESC
                 LIMIT :lim OFFSET :off"
            );
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v, $k === 'aid' ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $stmt->bindValue('lim', $perPage, PDO::PARAM_INT);
            $stmt->bindValue('off', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            $items = [];
            foreach ($rows as $row) {
                $catCode = (string) ($row['category'] ?? 'security');
                $sevCode = (string) ($row['severity'] ?? 'info');
                $items[] = [
                    'id' => (int) $row['id'],
                    'event_type' => (string) $row['event_type'],
                    'category' => $catCode,
                    'category_meta' => self::CATEGORIES[$catCode] ?? self::CATEGORIES['security'],
                    'severity' => $sevCode,
                    'severity_meta' => self::SEVERITIES[$sevCode] ?? self::SEVERITIES['info'],
                    'title' => (string) $row['title'],
                    'body' => (string) $row['body'],
                    'action_url' => self::sanitizeAdminActionUrl((string) ($row['action_url'] ?? '/merengue/notifications')),
                    'is_read' => (int) ($row['is_read'] ?? 0) === 1,
                    'read_at' => $row['read_at'] ?? null,
                    'push_status' => (string) ($row['push_status'] ?? 'skipped'),
                    'email_status' => (string) ($row['email_status'] ?? 'skipped'),
                    'created_at' => (string) ($row['created_at'] ?? ''),
                    'created_at_formatted' => $this->formatDateTime((string) ($row['created_at'] ?? '')),
                ];
            }

            return [
                'items' => $items,
                'filters' => [
                    'category' => $category,
                    'state' => $state,
                    'per_page' => (string) $perPage,
                ],
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total_items' => $totalItems,
                    'total_pages' => $totalPages,
                ],
            ];
        } catch (Throwable) {
            return $emptyResult;
        }
    }

    public function markRead(int $adminId, ?int $notificationId = null): int
    {
        if ($adminId <= 0 || !$this->isSchemaReady()) {
            return 0;
        }

        try {
            $pdo = $this->database->getConnection();
            if ($notificationId !== null && $notificationId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE admin_notifications
                     SET is_read = 1, read_at = COALESCE(read_at, UTC_TIMESTAMP())
                     WHERE id = :id AND admin_id = :aid AND is_read = 0'
                );
                $stmt->execute(['id' => $notificationId, 'aid' => $adminId]);
                return $stmt->rowCount();
            }

            $stmt = $pdo->prepare(
                'UPDATE admin_notifications
                 SET is_read = 1, read_at = COALESCE(read_at, UTC_TIMESTAMP())
                 WHERE admin_id = :aid AND is_read = 0'
            );
            $stmt->execute(['aid' => $adminId]);
            return $stmt->rowCount();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @return array{
     *   push_privacy_mode: string,
     *   push_accounts: bool,
     *   push_security: bool,
     *   push_moderation: bool,
     *   push_ideas: bool,
     *   email_critical_enabled: bool,
     *   email_fallback_enabled: bool
     * }
     */
    public function getPreferences(int $adminId): array
    {
        $defaults = [
            'push_privacy_mode' => 'discreet',
            'push_accounts' => true,
            'push_security' => true,
            'push_moderation' => true,
            'push_ideas' => true,
            'email_critical_enabled' => true,
            'email_fallback_enabled' => true,
        ];

        if ($adminId <= 0 || !$this->isSchemaReady()) {
            return $defaults;
        }

        try {
            $stmt = $this->database->getConnection()->prepare(
                'SELECT push_privacy_mode, push_accounts, push_security, push_moderation,
                        push_ideas, email_critical_enabled, email_fallback_enabled
                 FROM admin_notification_preferences
                 WHERE admin_id = :aid
                 LIMIT 1'
            );
            $stmt->execute(['aid' => $adminId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if (!is_array($row)) {
                return $defaults;
            }

            $mode = (string) ($row['push_privacy_mode'] ?? 'discreet');
            return [
                'push_privacy_mode' => in_array($mode, ['discreet', 'summary'], true) ? $mode : 'discreet',
                'push_accounts' => (int) ($row['push_accounts'] ?? 1) === 1,
                'push_security' => (int) ($row['push_security'] ?? 1) === 1,
                'push_moderation' => (int) ($row['push_moderation'] ?? 1) === 1,
                'push_ideas' => (int) ($row['push_ideas'] ?? 1) === 1,
                'email_critical_enabled' => (int) ($row['email_critical_enabled'] ?? 1) === 1,
                'email_fallback_enabled' => (int) ($row['email_fallback_enabled'] ?? 1) === 1,
            ];
        } catch (Throwable) {
            return $defaults;
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, preferences?: array<string, mixed>}
     */
    public function savePreferences(int $adminId, array $input, ?string $ipAddress = null): array
    {
        if ($adminId <= 0 || !$this->isSchemaReady()) {
            return ['ok' => false, 'error' => 'El esquema de notificaciones administrativas aún no está disponible.'];
        }

        $privacyMode = (string) ($input['push_privacy_mode'] ?? 'discreet');
        if (!in_array($privacyMode, ['discreet', 'summary'], true)) {
            $privacyMode = 'discreet';
        }

        $prefs = [
            'push_privacy_mode' => $privacyMode,
            'push_accounts' => !empty($input['push_accounts']) ? 1 : 0,
            'push_security' => !empty($input['push_security']) ? 1 : 0,
            'push_moderation' => !empty($input['push_moderation']) ? 1 : 0,
            'push_ideas' => !empty($input['push_ideas']) ? 1 : 0,
            'email_critical_enabled' => !empty($input['email_critical_enabled']) ? 1 : 0,
            'email_fallback_enabled' => !empty($input['email_fallback_enabled']) ? 1 : 0,
        ];

        try {
            $stmt = $this->database->getConnection()->prepare(
                'INSERT INTO admin_notification_preferences (
                    admin_id, push_privacy_mode, push_accounts, push_security, push_moderation,
                    push_ideas, email_critical_enabled, email_fallback_enabled, updated_at
                 ) VALUES (
                    :aid, :mode, :p_acc, :p_sec, :p_mod, :p_ideas, :e_crit, :e_fall, UTC_TIMESTAMP()
                 )
                 ON DUPLICATE KEY UPDATE
                    push_privacy_mode = VALUES(push_privacy_mode),
                    push_accounts = VALUES(push_accounts),
                    push_security = VALUES(push_security),
                    push_moderation = VALUES(push_moderation),
                    push_ideas = VALUES(push_ideas),
                    email_critical_enabled = VALUES(email_critical_enabled),
                    email_fallback_enabled = VALUES(email_fallback_enabled),
                    updated_at = UTC_TIMESTAMP()'
            );
            $stmt->execute([
                'aid' => $adminId,
                'mode' => $prefs['push_privacy_mode'],
                'p_acc' => $prefs['push_accounts'],
                'p_sec' => $prefs['push_security'],
                'p_mod' => $prefs['push_moderation'],
                'p_ideas' => $prefs['push_ideas'],
                'e_crit' => $prefs['email_critical_enabled'],
                'e_fall' => $prefs['email_fallback_enabled'],
            ]);

            $this->audit->logAdmin(
                $adminId,
                'admin_notification_preferences_updated',
                'admin',
                (string) $adminId,
                $prefs,
                $ipAddress
            );

            return ['ok' => true, 'preferences' => $this->getPreferences($adminId)];
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'No se pudieron guardar las preferencias en este momento.'];
        }
    }

    /**
     * Registra o actualiza una suscripción Web Push del navegador actual para el administrador autenticado.
     *
     * @return array{ok: bool, subscription_id?: int, device_label?: string, error?: string}
     */
    public function savePushSubscription(
        int $adminId,
        string $endpoint,
        string $p256dhKey,
        string $authSecret,
        string $contentEncoding = 'aes128gcm',
        string $deviceLabel = '',
        ?string $userAgent = null,
        ?string $ipAddress = null
    ): array {
        if ($adminId <= 0 || !$this->isSchemaReady()) {
            return ['ok' => false, 'error' => 'Importa primero la migración 010_admin_notifications_and_push.sql.'];
        }

        $cleanEndpoint = trim($endpoint);
        $syntax = WebPushCrypto::validateEndpointSyntax($cleanEndpoint);
        if (!$syntax['ok']) {
            return ['ok' => false, 'error' => (string) ($syntax['error'] ?? 'Endpoint Push no válido.')];
        }

        $keyCheck = WebPushCrypto::validateSubscriptionKeys($p256dhKey, $authSecret);
        if (!$keyCheck['ok']) {
            return ['ok' => false, 'error' => (string) ($keyCheck['error'] ?? 'Claves de suscripción Push no válidas.')];
        }

        $cleanEncoding = strtolower(trim($contentEncoding));
        if ($cleanEncoding !== 'aes128gcm') {
            $cleanEncoding = 'aes128gcm';
        }

        $cleanUa = $userAgent !== null ? self::cleanSingleLine($userAgent, 255) : null;
        $cleanLabel = self::cleanSingleLine($deviceLabel, 120);
        if ($cleanLabel === '') {
            $cleanLabel = self::deriveDeviceLabel($cleanUa);
        }

        $endpointHash = hash('sha256', $cleanEndpoint);
        $cleanP256dh = WebPushCrypto::base64UrlEncode((string) $keyCheck['p256dh_raw']);
        $cleanAuth = WebPushCrypto::base64UrlEncode((string) $keyCheck['auth_raw']);

        try {
            $pdo = $this->database->getConnection();
            $stmt = $pdo->prepare(
                'INSERT INTO admin_push_subscriptions (
                    admin_id, endpoint, endpoint_hash, p256dh_key, auth_secret,
                    content_encoding, device_label, user_agent, is_active, fail_count,
                    last_error_at, last_error_code, created_at, updated_at
                 ) VALUES (
                    :aid, :ep, :eph, :p256, :auth,
                    :enc, :label, :ua, 1, 0,
                    NULL, NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP()
                 )
                 ON DUPLICATE KEY UPDATE
                    endpoint = VALUES(endpoint),
                    p256dh_key = VALUES(p256dh_key),
                    auth_secret = VALUES(auth_secret),
                    content_encoding = VALUES(content_encoding),
                    device_label = VALUES(device_label),
                    user_agent = VALUES(user_agent),
                    is_active = 1,
                    fail_count = 0,
                    last_error_at = NULL,
                    last_error_code = NULL,
                    updated_at = UTC_TIMESTAMP()'
            );
            $stmt->execute([
                'aid' => $adminId,
                'ep' => $cleanEndpoint,
                'eph' => $endpointHash,
                'p256' => $cleanP256dh,
                'auth' => $cleanAuth,
                'enc' => $cleanEncoding,
                'label' => $cleanLabel,
                'ua' => $cleanUa !== '' ? $cleanUa : null,
            ]);

            $idStmt = $pdo->prepare(
                'SELECT id FROM admin_push_subscriptions WHERE admin_id = :aid AND endpoint_hash = :eph LIMIT 1'
            );
            $idStmt->execute(['aid' => $adminId, 'eph' => $endpointHash]);
            $subId = (int) $idStmt->fetchColumn();
            $idStmt->closeCursor();

            $this->audit->logAdmin(
                $adminId,
                'admin_push_subscribed',
                'admin_push_subscription',
                (string) $subId,
                [
                    'device_label' => $cleanLabel,
                    'endpoint_host' => (string) ($syntax['host'] ?? ''),
                ],
                $ipAddress
            );

            return [
                'ok' => true,
                'subscription_id' => $subId,
                'device_label' => $cleanLabel,
            ];
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'No se pudo guardar la suscripción Push en la base de datos.'];
        }
    }

    /**
     * Revoca/elimina una suscripción Push propiedad del administrador autenticado (por ID o por endpoint).
     *
     * @return array{ok: bool, removed: int, error?: string}
     */
    public function removePushSubscription(
        int $adminId,
        ?int $subscriptionId = null,
        ?string $endpoint = null,
        ?string $ipAddress = null
    ): array {
        if ($adminId <= 0 || !$this->isSchemaReady()) {
            return ['ok' => false, 'removed' => 0, 'error' => 'Esquema de notificaciones no disponible.'];
        }

        try {
            $pdo = $this->database->getConnection();
            $removed = 0;
            $targetRef = null;

            if ($subscriptionId !== null && $subscriptionId > 0) {
                $stmt = $pdo->prepare(
                    'DELETE FROM admin_push_subscriptions WHERE id = :id AND admin_id = :aid'
                );
                $stmt->execute(['id' => $subscriptionId, 'aid' => $adminId]);
                $removed = $stmt->rowCount();
                $targetRef = (string) $subscriptionId;
            } elseif ($endpoint !== null && trim($endpoint) !== '') {
                $hash = hash('sha256', trim($endpoint));
                $stmt = $pdo->prepare(
                    'DELETE FROM admin_push_subscriptions WHERE admin_id = :aid AND endpoint_hash = :eph'
                );
                $stmt->execute(['aid' => $adminId, 'eph' => $hash]);
                $removed = $stmt->rowCount();
                $targetRef = substr($hash, 0, 16);
            } else {
                return ['ok' => false, 'removed' => 0, 'error' => 'Indica el dispositivo o endpoint a revocar.'];
            }

            if ($removed > 0) {
                $this->audit->logAdmin(
                    $adminId,
                    'admin_push_unsubscribed',
                    'admin_push_subscription',
                    $targetRef,
                    ['removed' => $removed],
                    $ipAddress
                );
            }

            return ['ok' => true, 'removed' => $removed];
        } catch (Throwable) {
            return ['ok' => false, 'removed' => 0, 'error' => 'No se pudo revocar la suscripción Push.'];
        }
    }

    /**
     * Lista los dispositivos Push registrados por el administrador (sin exponer claves ni secretos).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listSubscriptionsForAdmin(int $adminId): array
    {
        if ($adminId <= 0 || !$this->isSchemaReady()) {
            return [];
        }

        try {
            $stmt = $this->database->getConnection()->prepare(
                'SELECT id, endpoint, device_label, content_encoding, is_active, fail_count,
                        last_success_at, last_error_at, last_error_code, created_at
                 FROM admin_push_subscriptions
                 WHERE admin_id = :aid
                 ORDER BY is_active DESC, COALESCE(last_success_at, created_at) DESC, id DESC'
            );
            $stmt->execute(['aid' => $adminId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            $devices = [];
            foreach ($rows as $row) {
                $parsedHost = (string) (parse_url((string) ($row['endpoint'] ?? ''), PHP_URL_HOST) ?? 'push');
                $devices[] = [
                    'id' => (int) $row['id'],
                    'device_label' => (string) ($row['device_label'] ?? 'Dispositivo'),
                    'endpoint_host' => $parsedHost,
                    'content_encoding' => (string) ($row['content_encoding'] ?? 'aes128gcm'),
                    'is_active' => (int) ($row['is_active'] ?? 0) === 1,
                    'fail_count' => (int) ($row['fail_count'] ?? 0),
                    'last_success_at_formatted' => $this->formatDateTime(is_string($row['last_success_at'] ?? null) ? $row['last_success_at'] : null),
                    'last_error_at_formatted' => $this->formatDateTime(is_string($row['last_error_at'] ?? null) ? $row['last_error_at'] : null),
                    'last_error_code' => isset($row['last_error_code']) && $row['last_error_code'] !== null ? (int) $row['last_error_code'] : null,
                    'created_at_formatted' => $this->formatDateTime(is_string($row['created_at'] ?? null) ? $row['created_at'] : null),
                ];
            }

            return $devices;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Envía una notificación Web Push de prueba end-to-end (VAPID + aes128gcm + cURL)
     * y devuelve diagnóstico detallado por dispositivo.
     *
     * @return array{
     *   ok: bool,
     *   sent_count: int,
     *   total_count: int,
     *   message: string,
     *   devices: array<int, array{id: int, device_label: string, ok: bool, http_code: int, expired: bool, error: ?string}>
     * }
     */
    public function sendTestPush(int $adminId, ?string $preferredEndpoint = null, ?string $ipAddress = null): array
    {
        if (!$this->isSchemaReady()) {
            return [
                'ok' => false,
                'sent_count' => 0,
                'total_count' => 0,
                'message' => 'Importa primero la migración 010_admin_notifications_and_push.sql.',
                'devices' => [],
            ];
        }

        if (!$this->pushClient->isConfigured()) {
            return [
                'ok' => false,
                'sent_count' => 0,
                'total_count' => 0,
                'message' => 'Web Push no está configurado en el servidor (revisa admin_push en config.local.php y las extensiones openssl/curl).',
                'devices' => [],
            ];
        }

        $pdo = $this->database->getConnection();
        $subs = $this->fetchActiveSubscriptions($pdo, $adminId);
        if ($subs === []) {
            return [
                'ok' => false,
                'sent_count' => 0,
                'total_count' => 0,
                'message' => 'No hay ningún dispositivo Push activo en esta cuenta. Activa las notificaciones en este dispositivo primero.',
                'devices' => [],
            ];
        }

        // Si el cliente indicó su endpoint actual y está entre los activos, priorizamos probar ese dispositivo
        if ($preferredEndpoint !== null && trim($preferredEndpoint) !== '') {
            $prefHash = hash('sha256', trim($preferredEndpoint));
            foreach ($subs as $s) {
                if ((string) ($s['endpoint_hash'] ?? '') === $prefHash) {
                    $subs = [$s];
                    break;
                }
            }
        }

        $prefs = $this->getPreferences($adminId);
        $unread = $this->unreadCount($adminId);
        $payload = self::buildWebPushPayload(
            (string) ($prefs['push_privacy_mode'] ?? 'discreet'),
            [
                'event_type' => 'push_test',
                'category' => 'security',
                'severity' => 'info',
                'title' => 'Merengue Admin · Prueba Push',
                'body' => 'Prueba completada: VAPID ES256, cifrado aes128gcm y Service Worker funcionan correctamente.',
                'action_url' => '/merengue/notifications',
            ],
            $unread
        );

        $results = $this->pushClient->sendBatch($subs, $payload, 'high');
        $labelsById = [];
        foreach ($subs as $s) {
            $labelsById[(int) $s['id']] = (string) ($s['device_label'] ?? 'Dispositivo');
        }

        $sentCount = 0;
        $deviceReports = [];
        foreach ($results as $res) {
            $this->applyDeliveryOutcome($pdo, $res);
            $sid = (int) ($res['subscription_id'] ?? 0);
            if (!empty($res['ok'])) {
                $sentCount++;
            }
            $deviceReports[] = [
                'id' => $sid,
                'device_label' => $labelsById[$sid] ?? ('Dispositivo #' . $sid),
                'ok' => !empty($res['ok']),
                'http_code' => (int) ($res['http_code'] ?? 0),
                'expired' => !empty($res['expired']),
                'error' => is_string($res['error'] ?? null) ? $res['error'] : null,
            ];
        }

        $this->audit->logAdmin(
            $adminId,
            'admin_push_test_sent',
            'admin',
            (string) $adminId,
            [
                'sent_count' => $sentCount,
                'total_count' => count($subs),
            ],
            $ipAddress
        );

        $ok = $sentCount > 0;
        $message = $ok
            ? "Notificación de prueba enviada correctamente ({$sentCount}/" . count($subs) . ' dispositivo/s).'
            : 'No se pudo entregar la notificación de prueba. Revisa el código HTTP de diagnóstico.';

        return [
            'ok' => $ok,
            'sent_count' => $sentCount,
            'total_count' => count($subs),
            'message' => $message,
            'devices' => $deviceReports,
        ];
    }

    // =========================================================================
    // HELPERS INTERNOS
    // =========================================================================

    private function isDuplicateInWindow(PDO $pdo, int $adminId, string $dedupeKey, int $windowSeconds): bool
    {
        $cutoff = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify("-{$windowSeconds} seconds")
            ->format('Y-m-d H:i:s');

        $stmt = $pdo->prepare(
            'SELECT 1
             FROM admin_notifications
             WHERE admin_id = :aid
               AND dedupe_key = :dk
               AND created_at >= :cutoff
             LIMIT 1'
        );
        $stmt->execute([
            'aid' => $adminId,
            'dk' => $dedupeKey,
            'cutoff' => $cutoff,
        ]);
        $exists = $stmt->fetchColumn() !== false;
        $stmt->closeCursor();
        return $exists;
    }

    private function isEmailInCooldown(PDO $pdo, int $adminId, string $eventType): bool
    {
        $cutoff = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('-' . self::EMAIL_COOLDOWN_SECONDS . ' seconds')
            ->format('Y-m-d H:i:s');

        $stmt = $pdo->prepare(
            "SELECT 1
             FROM admin_notifications
             WHERE admin_id = :aid
               AND event_type = :ev
               AND email_status = 'sent'
               AND created_at >= :cutoff
             LIMIT 1"
        );
        $stmt->execute([
            'aid' => $adminId,
            'ev' => $eventType,
            'cutoff' => $cutoff,
        ]);
        $exists = $stmt->fetchColumn() !== false;
        $stmt->closeCursor();
        return $exists;
    }

    private function countRecentAdminLoginFailures(?string $ipAddress): int
    {
        try {
            $cutoff = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
                ->modify('-900 seconds')
                ->format('Y-m-d H:i:s');
            $pdo = $this->database->getConnection();
            if ($ipAddress !== null && trim($ipAddress) !== '') {
                $stmt = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM audit_logs
                     WHERE action = 'admin_login_failed'
                       AND ip_address = :ip
                       AND created_at >= :cutoff"
                );
                $stmt->execute(['ip' => mb_substr(trim($ipAddress), 0, 45), 'cutoff' => $cutoff]);
            } else {
                $stmt = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM audit_logs
                     WHERE action = 'admin_login_failed'
                       AND created_at >= :cutoff"
                );
                $stmt->execute(['cutoff' => $cutoff]);
            }
            $count = (int) $stmt->fetchColumn();
            $stmt->closeCursor();
            return max(1, $count);
        } catch (Throwable) {
            return 1;
        }
    }

    /**
     * @return array<int, array{id: int, endpoint: string, endpoint_hash: string, p256dh_key: string, auth_secret: string, device_label: string}>
     */
    private function fetchActiveSubscriptions(PDO $pdo, int $adminId): array
    {
        $stmt = $pdo->prepare(
            'SELECT id, endpoint, endpoint_hash, p256dh_key, auth_secret, device_label
             FROM admin_push_subscriptions
             WHERE admin_id = :aid AND is_active = 1
             ORDER BY id ASC'
        );
        $stmt->execute(['aid' => $adminId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'endpoint' => (string) $row['endpoint'],
                'endpoint_hash' => (string) $row['endpoint_hash'],
                'p256dh_key' => (string) $row['p256dh_key'],
                'auth_secret' => (string) $row['auth_secret'],
                'device_label' => (string) ($row['device_label'] ?? 'Dispositivo'),
            ];
        }
        return $out;
    }

    /**
     * @param array{subscription_id: int, ok: bool, http_code: int, expired: bool, error: ?string} $result
     */
    private function applyDeliveryOutcome(PDO $pdo, array $result): void
    {
        $subId = (int) ($result['subscription_id'] ?? 0);
        if ($subId <= 0) {
            return;
        }

        $httpCode = (int) ($result['http_code'] ?? 0);
        $safeCode = ($httpCode > 0 && $httpCode <= 65535) ? $httpCode : null;

        if (!empty($result['ok'])) {
            $stmt = $pdo->prepare(
                'UPDATE admin_push_subscriptions
                 SET fail_count = 0,
                     last_success_at = UTC_TIMESTAMP(),
                     last_error_code = NULL,
                     updated_at = UTC_TIMESTAMP()
                 WHERE id = :id'
            );
            $stmt->execute(['id' => $subId]);
            return;
        }

        if (!empty($result['expired'])) {
            $stmt = $pdo->prepare(
                'UPDATE admin_push_subscriptions
                 SET is_active = 0,
                     last_error_at = UTC_TIMESTAMP(),
                     last_error_code = :code,
                     updated_at = UTC_TIMESTAMP()
                 WHERE id = :id'
            );
            $stmt->execute(['code' => $safeCode, 'id' => $subId]);
            return;
        }

        $stmt = $pdo->prepare(
            'UPDATE admin_push_subscriptions
             SET is_active = CASE WHEN (fail_count + 1) >= :max_fail THEN 0 ELSE is_active END,
                 fail_count = LEAST(255, fail_count + 1),
                 last_error_at = UTC_TIMESTAMP(),
                 last_error_code = :code,
                 updated_at = UTC_TIMESTAMP()
             WHERE id = :id'
        );
        $stmt->execute([
            'max_fail' => self::MAX_FAIL_COUNT,
            'code' => $safeCode,
            'id' => $subId,
        ]);
    }

    public static function sanitizeAdminActionUrl(string $rawUrl): string
    {
        $clean = str_replace(["\r", "\n", "\0"], '', trim($rawUrl));
        if ($clean === '' || ($clean !== '/merengue' && !str_starts_with($clean, '/merengue/')) || str_starts_with($clean, '//')) {
            return '/merengue/notifications';
        }
        return mb_substr($clean, 0, 255, 'UTF-8');
    }

    private static function cleanSingleLine(string $text, int $maxLength): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? '';
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');
        return mb_substr($clean, 0, $maxLength, 'UTF-8');
    }

    public static function deriveDeviceLabel(?string $userAgent): string
    {
        $ua = strtolower(trim((string) $userAgent));
        if ($ua === '') {
            return 'Dispositivo';
        }

        $os = match (true) {
            str_contains($ua, 'iphone') => 'iPhone',
            str_contains($ua, 'ipad') => 'iPad',
            str_contains($ua, 'android') => 'Android',
            str_contains($ua, 'windows') => 'Windows',
            str_contains($ua, 'mac os x') || str_contains($ua, 'macintosh') => 'macOS',
            str_contains($ua, 'linux') => 'Linux',
            default => 'Dispositivo',
        };

        $browser = match (true) {
            str_contains($ua, 'edg/') || str_contains($ua, 'edga/') || str_contains($ua, 'edgios/') => 'Edge',
            str_contains($ua, 'firefox/') || str_contains($ua, 'fxios/') => 'Firefox',
            str_contains($ua, 'chrome/') || str_contains($ua, 'crios/') => 'Chrome',
            str_contains($ua, 'safari/') => 'Safari',
            default => '',
        };

        return $browser !== '' ? "{$browser} en {$os}" : $os;
    }

    private function formatDateTime(?string $utcDateTime): string
    {
        if ($utcDateTime === null || trim($utcDateTime) === '') {
            return '—';
        }
        try {
            $tzName = trim((string) $this->config->get('app.timezone', 'Europe/Madrid'));
            $dt = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
            return $dt->setTimezone(new DateTimeZone($tzName !== '' ? $tzName : 'Europe/Madrid'))->format('d/m/Y H:i');
        } catch (Throwable) {
            return $utcDateTime;
        }
    }
}
