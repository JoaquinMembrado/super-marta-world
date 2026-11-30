<?php
declare(strict_types=1);

namespace SMW\Controllers;

use PDOException;
use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Security\SessionManager;
use SMW\Services\AdminAccountModerationService;
use SMW\Services\AdminAnalyticsService;
use SMW\Services\AdminAuthService;
use SMW\Services\AdminLevelUnlockService;
use SMW\Services\AdminNotificationService;
use SMW\Services\AdminUserManagementService;
use SMW\Services\AuditLogger;
use SMW\Services\RateLimiter;
use SMW\Services\SuggestionService;

final class AdminUsersController
{
    private const ADMIN_HEADERS = [
        'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        'Pragma' => 'no-cache',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    private const DELETE_RATE_LIMIT_FALLBACK = [
        'max_hits' => 10,
        'window_seconds' => 600,
        'block_seconds' => 900,
    ];

    private const DELETE_AUTH_RATE_LIMIT_FALLBACK = [
        'max_hits' => 5,
        'window_seconds' => 900,
        'block_seconds' => 900,
    ];

    private const MODERATION_RATE_LIMIT_FALLBACK = [
        'max_hits' => 30,
        'window_seconds' => 600,
        'block_seconds' => 300,
    ];

    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AdminAuthService $adminAuth,
        private readonly AdminAnalyticsService $analytics,
        private readonly AuditLogger $audit,
        private readonly AdminUserManagementService $userManagement,
        private readonly RateLimiter $rateLimiter,
        private readonly SessionManager $sessionManager,
        private readonly AdminAccountModerationService $moderation,
        private readonly ?SuggestionService $suggestions = null,
        private readonly ?AdminNotificationService $adminNotifications = null,
        private readonly ?AdminLevelUnlockService $levelUnlocks = null
    ) {
    }

    public function index(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $adminFlash = $this->sessionManager->pullFlash('admin_flash');

        try {
            $kpis = $this->analytics->getGlobalKpis();
            $listing = $this->analytics->listUsers([
                'q' => $request->queryString('q', ''),
                'status' => $request->queryString('status', 'all'),
                'activity' => $request->queryString('activity', 'all'),
                'device' => $request->queryString('device', 'all'),
                'sort' => $request->queryString('sort', 'playtime'),
                'dir' => $request->queryString('dir', 'desc'),
                'per_page' => $request->queryString('per_page', '25'),
                'page' => (int) $request->queryString('page', '1'),
            ]);
        } catch (PDOException) {
            return $this->renderAdmin($admin, 'admin/error', 'Migración pendiente', [
                'statusCode' => 503,
                'title' => 'Esquema de analítica pendiente',
                'message' => 'Importa las migraciones 007_admin_panel_and_user_analytics.sql y 008_replace_age_with_birth_date.sql en phpMyAdmin para habilitar el esquema de analítica y cumpleaños.',
                'showLoginLink' => false,
                'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
            ], 503);
        }

        return $this->renderAdmin($admin, 'admin/users_index', 'Usuarios y analítica', [
            'kpis' => $kpis,
            'users' => $listing['users'],
            'filters' => $listing['filters'],
            'pagination' => $listing['pagination'],
            'contentTotals' => $listing['content_totals'],
            'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
            'activeNav' => 'users',
            'loadGraphs' => false,
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $rawId = (string) ($params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            return $this->renderAdmin($admin, 'admin/error', 'Usuario no encontrado', [
                'statusCode' => 404,
                'title' => 'Jugador no encontrado',
                'message' => 'El identificador de usuario indicado no es válido.',
                'showLoginLink' => false,
            ], 404);
        }

        $userId = (int) $rawId;
        $adminFlash = $this->sessionManager->pullFlash('admin_flash');
        $moderationOld = $this->sessionManager->pullFlash('admin_moderation_old');

        $detail = $this->analytics->getUserDetail($userId);
        if ($detail === null) {
            return $this->renderAdmin($admin, 'admin/error', 'Usuario no encontrado', [
                'statusCode' => 404,
                'title' => 'Jugador no encontrado',
                'message' => 'No existe ningún usuario con ese identificador en la base de datos.',
                'showLoginLink' => false,
                'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
            ], 404);
        }

        $moderationContext = $this->moderation->getModerationContext($userId);
        $userSuggestionsCount = $this->suggestions !== null ? $this->suggestions->countForUser($userId) : 0;
        $levelUnlocksContext = $this->levelUnlocks !== null
            ? $this->levelUnlocks->getUserUnlockContext($userId)
            : ['migration_ready' => false, 'unlocks_by_mission' => [], 'history' => []];
        $connectionsReport = $this->analytics->getUserConnectionsReport($userId, [
            'conn_from' => $request->queryString('conn_from', ''),
            'conn_to' => $request->queryString('conn_to', ''),
            'conn_device' => $request->queryString('conn_device', 'all'),
            'conn_mode' => $request->queryString('conn_mode', 'all'),
            'conn_ip' => $request->queryString('conn_ip', ''),
            'conn_per_page' => $request->queryString('conn_per_page', '20'),
            'conn_page' => (int) $request->queryString('conn_page', '1'),
        ]);

        $this->audit->logAdmin(
            (int) $admin['id'],
            'admin_user_detail_viewed',
            'user',
            (string) $userId,
            ['player_id' => (string) $detail['user']['player_id']],
            $request->ip()
        );

        return $this->renderAdmin($admin, 'admin/user_detail', (string) $detail['user']['nickname'] . ' · Ficha', [
            'detail' => $detail,
            'connectionsReport' => $connectionsReport,
            'moderation' => $moderationContext,
            'levelUnlocks' => $levelUnlocksContext,
            'levelUnlockReasons' => AdminLevelUnlockService::reasonCodes(),
            'userSuggestionsCount' => $userSuggestionsCount,
            'suspendReasons' => AdminAccountModerationService::suspendReasonCodes(),
            'unsuspendReasons' => AdminAccountModerationService::unsuspendReasonCodes(),
            'moderationOld' => is_array($moderationOld) ? $moderationOld : null,
            'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
            'activeNav' => 'users',
            'loadGraphs' => true,
        ]);
    }

    /**
     * Bloqueo (suspensión reversible) de cuenta: POST /merengue/users/{id}/suspend
     * Aplica validación CSRF, lista blanca de motivos, rate limiting y patrón PRG.
     *
     * @param array<string, string> $params
     */
    public function suspend(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $rawId = (string) ($params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Identificador no válido',
                'message' => 'El identificador de usuario indicado no es válido.',
            ]);
            return $this->adminRedirect('/merengue/users');
        }

        $userId = (int) $rawId;
        $adminId = (int) $admin['id'];
        $ip = $request->ip();
        $redirectUrl = $this->resolveModerationReturnUrl($request->postString('return_to', ''), $userId);

        $reasonCode = trim($request->postString('reason_code', ''));
        $reasonNote = AdminAccountModerationService::sanitizeReasonNote($request->postString('reason_note', ''));

        $oldToPreserve = [
            'action' => 'suspend',
            'reason_code' => AdminAccountModerationService::isValidSuspendReason($reasonCode) ? $reasonCode : '',
            'reason_note' => $reasonNote,
        ];

        // Barrera 1 — Validación estricta de CSRF
        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');
        if (!$this->csrf->validate($request->postString($csrfKey))) {
            $this->audit->logAdmin($adminId, 'admin_user_moderation_failed', 'user', (string) $userId, [
                'action_attempted' => 'suspend',
                'reason' => 'csrf_invalid',
            ], $ip);
            $this->sessionManager->setFlash('admin_moderation_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Sesión del formulario caducada',
                'message' => 'El token de seguridad CSRF no es válido o ha caducado. Inténtalo de nuevo.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        // Rate limiting (`admin_user_moderation`)
        $rateKey = $adminId . '|' . $ip;
        $rl = $this->rateLimiter->checkAndHit('admin_user_moderation', $rateKey, self::MODERATION_RATE_LIMIT_FALLBACK);
        if (!$rl['allowed']) {
            $this->audit->logAdmin($adminId, 'admin_user_moderation_failed', 'user', (string) $userId, [
                'action_attempted' => 'suspend',
                'reason' => 'rate_limited',
            ], $ip);
            $this->sessionManager->setFlash('admin_moderation_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Demasiadas operaciones de moderación',
                'message' => "Por seguridad se ha limitado temporalmente esta acción. Espera {$rl['retry_after']} segundos antes de intentarlo de nuevo.",
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        // Barrera 2 — Motivo categorizado obligatorio dentro de la lista blanca
        if (!AdminAccountModerationService::isValidSuspendReason($reasonCode)) {
            $this->audit->logAdmin($adminId, 'admin_user_moderation_failed', 'user', (string) $userId, [
                'action_attempted' => 'suspend',
                'reason' => 'invalid_reason',
            ], $ip);
            $this->sessionManager->setFlash('admin_moderation_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Motivo obligatorio',
                'message' => 'Debes seleccionar un motivo válido de la lista antes de bloquear la cuenta.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        $outcome = $this->moderation->suspendUser($userId, $adminId, $reasonCode, $reasonNote, $ip);

        if (!$outcome['ok']) {
            $errorCode = (string) ($outcome['error_code'] ?? '');
            $errorMsg = (string) ($outcome['error'] ?? 'No se pudo bloquear la cuenta.');

            if ($errorCode === 'NOT_FOUND') {
                $this->audit->logAdmin($adminId, 'admin_user_moderation_failed', 'user', (string) $userId, [
                    'action_attempted' => 'suspend',
                    'reason' => 'user_not_found',
                ], $ip);
                $this->sessionManager->setFlash('admin_flash', [
                    'type' => 'warning',
                    'title' => 'Cuenta no encontrada',
                    'message' => $errorMsg,
                ]);
                return $this->adminRedirect('/merengue/users');
            }

            if ($errorCode === 'ALREADY_SUSPENDED') {
                $this->sessionManager->setFlash('admin_flash', [
                    'type' => 'warning',
                    'title' => 'Cuenta ya bloqueada',
                    'message' => $errorMsg,
                ]);
                return $this->adminRedirect($redirectUrl);
            }

            $this->sessionManager->setFlash('admin_moderation_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'No se pudo bloquear la cuenta',
                'message' => $errorMsg,
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        /** @var array<string, mixed> $res */
        $res = $outcome['result'];
        $nick = (string) ($res['nickname'] ?? '');
        $pid = (string) ($res['player_id'] ?? '');
        $revoked = (int) ($res['revoked_active_sessions'] ?? 0);
        $sessionsText = $revoked === 1
            ? '1 sesión persistente revocada'
            : "{$revoked} sesiones persistentes revocadas";

        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Cuenta bloqueada correctamente',
            'message' => "La cuenta «{$nick}» ({$pid}) ha quedado suspendida y ya no puede iniciar sesión ni operar en la plataforma.",
            'detail' => "Resumen: {$sessionsText} · Progreso, recompensas y amistades conservados intactos · Acción reversible desde esta ficha.",
        ]);

        return $this->adminRedirect($redirectUrl);
    }

    /**
     * Desbloqueo (reactivación controlada) de cuenta: POST /merengue/users/{id}/unsuspend
     * Aplica validación CSRF, lista blanca de motivos, rate limiting y patrón PRG.
     *
     * @param array<string, string> $params
     */
    public function unsuspend(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $rawId = (string) ($params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Identificador no válido',
                'message' => 'El identificador de usuario indicado no es válido.',
            ]);
            return $this->adminRedirect('/merengue/users');
        }

        $userId = (int) $rawId;
        $adminId = (int) $admin['id'];
        $ip = $request->ip();
        $redirectUrl = $this->resolveModerationReturnUrl($request->postString('return_to', ''), $userId);

        $reasonCode = trim($request->postString('reason_code', ''));
        $reasonNote = AdminAccountModerationService::sanitizeReasonNote($request->postString('reason_note', ''));

        $oldToPreserve = [
            'action' => 'unsuspend',
            'reason_code' => AdminAccountModerationService::isValidUnsuspendReason($reasonCode) ? $reasonCode : '',
            'reason_note' => $reasonNote,
        ];

        // Barrera 1 — Validación estricta de CSRF
        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');
        if (!$this->csrf->validate($request->postString($csrfKey))) {
            $this->audit->logAdmin($adminId, 'admin_user_moderation_failed', 'user', (string) $userId, [
                'action_attempted' => 'unsuspend',
                'reason' => 'csrf_invalid',
            ], $ip);
            $this->sessionManager->setFlash('admin_moderation_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Sesión del formulario caducada',
                'message' => 'El token de seguridad CSRF no es válido o ha caducado. Inténtalo de nuevo.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        // Rate limiting (`admin_user_moderation`)
        $rateKey = $adminId . '|' . $ip;
        $rl = $this->rateLimiter->checkAndHit('admin_user_moderation', $rateKey, self::MODERATION_RATE_LIMIT_FALLBACK);
        if (!$rl['allowed']) {
            $this->audit->logAdmin($adminId, 'admin_user_moderation_failed', 'user', (string) $userId, [
                'action_attempted' => 'unsuspend',
                'reason' => 'rate_limited',
            ], $ip);
            $this->sessionManager->setFlash('admin_moderation_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Demasiadas operaciones de moderación',
                'message' => "Por seguridad se ha limitado temporalmente esta acción. Espera {$rl['retry_after']} segundos antes de intentarlo de nuevo.",
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        // Barrera 2 — Motivo categorizado obligatorio dentro de la lista blanca
        if (!AdminAccountModerationService::isValidUnsuspendReason($reasonCode)) {
            $this->audit->logAdmin($adminId, 'admin_user_moderation_failed', 'user', (string) $userId, [
                'action_attempted' => 'unsuspend',
                'reason' => 'invalid_reason',
            ], $ip);
            $this->sessionManager->setFlash('admin_moderation_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Motivo obligatorio',
                'message' => 'Debes seleccionar un motivo válido de la lista antes de desbloquear la cuenta.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        $outcome = $this->moderation->unsuspendUser($userId, $adminId, $reasonCode, $reasonNote, $ip);

        if (!$outcome['ok']) {
            $errorCode = (string) ($outcome['error_code'] ?? '');
            $errorMsg = (string) ($outcome['error'] ?? 'No se pudo desbloquear la cuenta.');

            if ($errorCode === 'NOT_FOUND') {
                $this->audit->logAdmin($adminId, 'admin_user_moderation_failed', 'user', (string) $userId, [
                    'action_attempted' => 'unsuspend',
                    'reason' => 'user_not_found',
                ], $ip);
                $this->sessionManager->setFlash('admin_flash', [
                    'type' => 'warning',
                    'title' => 'Cuenta no encontrada',
                    'message' => $errorMsg,
                ]);
                return $this->adminRedirect('/merengue/users');
            }

            if ($errorCode === 'NOT_SUSPENDED') {
                $this->sessionManager->setFlash('admin_flash', [
                    'type' => 'warning',
                    'title' => 'Cuenta no bloqueada',
                    'message' => $errorMsg,
                ]);
                return $this->adminRedirect($redirectUrl);
            }

            $this->sessionManager->setFlash('admin_moderation_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'No se pudo desbloquear la cuenta',
                'message' => $errorMsg,
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        /** @var array<string, mixed> $res */
        $res = $outcome['result'];
        $nick = (string) ($res['nickname'] ?? '');
        $pid = (string) ($res['player_id'] ?? '');
        $restoredStatus = (string) ($res['new_status'] ?? 'active');
        $statusLabel = $restoredStatus === 'active' ? 'Activo' : 'Pendiente de verificación';
        $detailText = $restoredStatus === 'active'
            ? 'El jugador puede volver a iniciar sesión con su contraseña habitual; su progreso, amistades e invitaciones vigentes vuelven a estar disponibles.'
            : 'La cuenta aún no había verificado su correo electrónico, por lo que regresa a «Pendiente de verificación» hasta que complete la confirmación.';

        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Cuenta desbloqueada correctamente',
            'message' => "La cuenta «{$nick}» ({$pid}) ha sido restaurada al estado «{$statusLabel}».",
            'detail' => $detailText,
        ]);

        return $this->adminRedirect($redirectUrl);
    }

    /**
     * Pantalla de previsualización de impacto y triple confirmación: GET /merengue/users/{id}/delete
     * Nunca ejecuta borrados en GET.
     *
     * @param array<string, string> $params
     */
    public function showDelete(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $rawId = (string) ($params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            return $this->renderAdmin($admin, 'admin/error', 'Usuario no encontrado', [
                'statusCode' => 404,
                'title' => 'Jugador no encontrado',
                'message' => 'El identificador de usuario indicado no es válido.',
                'showLoginLink' => false,
            ], 404);
        }

        $userId = (int) $rawId;
        $adminFlash = $this->sessionManager->pullFlash('admin_flash');
        $oldFlash = $this->sessionManager->pullFlash('admin_delete_old');

        try {
            $impact = $this->userManagement->getDeletionImpact($userId);
        } catch (PDOException) {
            return $this->renderAdmin($admin, 'admin/error', 'Esquema pendiente', [
                'statusCode' => 503,
                'title' => 'No se pudo consultar el impacto de la cuenta',
                'message' => 'Comprueba que la migración 007_admin_panel_and_user_analytics.sql está aplicada en MySQL.',
                'showLoginLink' => false,
                'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
            ], 503);
        }

        if ($impact === null) {
            return $this->renderAdmin($admin, 'admin/error', 'Usuario no encontrado', [
                'statusCode' => 404,
                'title' => 'Jugador no encontrado',
                'message' => 'No existe ningún usuario con ese identificador en la base de datos.',
                'showLoginLink' => false,
            ], 404);
        }

        $recommendedMode = (string) ($impact['guards']['recommended_mode'] ?? AdminUserManagementService::MODE_CLEAN);
        $suggestedTargetId = is_array($impact['guards']['suggested_target_user'] ?? null)
            ? (string) ($impact['guards']['suggested_target_user']['id'] ?? '')
            : '';

        $old = [
            'mode' => $recommendedMode,
            'target_user_id' => $suggestedTargetId,
            'transfer_friendships' => false,
            'reason_code' => '',
            'reason_note' => '',
        ];

        if (is_array($oldFlash)) {
            $candidateMode = (string) ($oldFlash['mode'] ?? '');
            if (in_array($candidateMode, [AdminUserManagementService::MODE_CLEAN, AdminUserManagementService::MODE_TRANSFER], true)) {
                $old['mode'] = $candidateMode;
            }
            if (isset($oldFlash['target_user_id']) && is_string($oldFlash['target_user_id'])) {
                $old['target_user_id'] = $oldFlash['target_user_id'];
            }
            $old['transfer_friendships'] = !empty($oldFlash['transfer_friendships']);
            $candidateReason = (string) ($oldFlash['reason_code'] ?? '');
            if (AdminUserManagementService::isValidReasonCode($candidateReason)) {
                $old['reason_code'] = $candidateReason;
            }
            if (isset($oldFlash['reason_note']) && is_string($oldFlash['reason_note'])) {
                $old['reason_note'] = $oldFlash['reason_note'];
            }
        }

        return $this->renderAdmin(
            $admin,
            'admin/user_delete',
            'Eliminar cuenta · ' . (string) $impact['user']['nickname'],
            [
                'impact' => $impact,
                'reasonCodes' => AdminUserManagementService::reasonCodes(),
                'old' => $old,
                'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
                'activeNav' => 'users',
                'loadGraphs' => false,
            ]
        );
    }

    /**
     * Ejecución de baja definitiva controlada: POST /merengue/users/{id}/delete
     * Aplica triple barrera (CSRF + player_id exacto + contraseña actual de administrador),
     * rate limiting y patrón PRG (Post/Redirect/Get).
     *
     * @param array<string, string> $params
     */
    public function delete(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $rawId = (string) ($params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Identificador no válido',
                'message' => 'El identificador de usuario indicado no es válido.',
            ]);
            return $this->adminRedirect('/merengue/users');
        }

        $userId = (int) $rawId;
        $adminId = (int) $admin['id'];
        $ip = $request->ip();
        $deleteUrl = '/merengue/users/' . $userId . '/delete';

        $mode = trim($request->postString('mode', AdminUserManagementService::MODE_CLEAN));
        $targetUserIdRaw = trim($request->postString('target_user_id', ''));
        $targetUserId = ctype_digit($targetUserIdRaw) ? (int) $targetUserIdRaw : 0;
        $transferFriendships = $request->postString('transfer_friendships', '') === '1';
        $reasonCode = trim($request->postString('reason_code', ''));
        $reasonNote = AdminUserManagementService::sanitizeReasonNote($request->postString('reason_note', ''));
        $confirmPlayerId = strtoupper(trim($request->postString('confirm_player_id', '')));
        $adminPassword = $request->postString('admin_password', '');

        // Conservar solo campos no sensibles al redirigir en caso de error (nunca contraseña ni confirmación textual)
        $oldToPreserve = [
            'mode' => in_array($mode, [AdminUserManagementService::MODE_CLEAN, AdminUserManagementService::MODE_TRANSFER], true)
                ? $mode
                : AdminUserManagementService::MODE_CLEAN,
            'target_user_id' => $targetUserId > 0 ? (string) $targetUserId : '',
            'transfer_friendships' => $transferFriendships,
            'reason_code' => AdminUserManagementService::isValidReasonCode($reasonCode) ? $reasonCode : '',
            'reason_note' => $reasonNote,
        ];

        // Barrera 1 — Validación estricta de CSRF
        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');
        if (!$this->csrf->validate($request->postString($csrfKey))) {
            $this->audit->logAdmin($adminId, 'admin_user_delete_failed', 'user', (string) $userId, [
                'reason' => 'csrf_invalid',
            ], $ip);
            $this->sessionManager->setFlash('admin_delete_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Sesión del formulario caducada',
                'message' => 'El token de seguridad CSRF no es válido o ha caducado. Revisa el resumen e inténtalo de nuevo.',
            ]);
            return $this->adminRedirect($deleteUrl);
        }

        // Rate limiting general de eliminaciones (`admin_user_delete`)
        $rateKey = $adminId . '|' . $ip;
        $rl = $this->rateLimiter->checkAndHit('admin_user_delete', $rateKey, self::DELETE_RATE_LIMIT_FALLBACK);
        if (!$rl['allowed']) {
            $this->audit->logAdmin($adminId, 'admin_user_delete_failed', 'user', (string) $userId, [
                'reason' => 'rate_limited',
            ], $ip);
            $this->sessionManager->setFlash('admin_delete_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Demasiados intentos de eliminación',
                'message' => "Por seguridad se ha limitado temporalmente esta operación. Espera {$rl['retry_after']} segundos antes de intentarlo de nuevo.",
            ]);
            return $this->adminRedirect($deleteUrl);
        }

        // Comprobar si la reautenticación está bloqueada por intentos previos fallidos de contraseña
        $authBlock = $this->rateLimiter->checkBlocked('admin_user_delete_auth', $rateKey);
        if ($authBlock['blocked']) {
            $this->audit->logAdmin($adminId, 'admin_user_delete_failed', 'user', (string) $userId, [
                'reason' => 'admin_password_rate_limited',
            ], $ip);
            $this->sessionManager->setFlash('admin_delete_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Reautenticación bloqueada temporalmente',
                'message' => "Has superado el límite de fallos de contraseña de administrador. Espera {$authBlock['retry_after']} segundos.",
            ]);
            return $this->adminRedirect($deleteUrl);
        }

        // Verificar existencia y estado actual de la cuenta
        $impact = $this->userManagement->getDeletionImpact($userId);
        if ($impact === null) {
            $this->audit->logAdmin($adminId, 'admin_user_delete_failed', 'user', (string) $userId, [
                'reason' => 'user_not_found',
            ], $ip);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'warning',
                'title' => 'Cuenta no encontrada',
                'message' => 'La cuenta seleccionada ya no existe en la base de datos.',
            ]);
            return $this->adminRedirect('/merengue/users');
        }

        if (!empty($impact['guards']['is_last_user'])) {
            $this->audit->logAdmin($adminId, 'admin_user_delete_failed', 'user', (string) $userId, [
                'reason' => 'last_user_blocked',
            ], $ip);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Eliminación bloqueada',
                'message' => 'No se puede eliminar la única cuenta restante de la plataforma: debe existir al menos un jugador capaz de generar invitaciones.',
            ]);
            return $this->adminRedirect($deleteUrl);
        }

        $errors = [];
        $failureReasons = [];

        if (!in_array($mode, [AdminUserManagementService::MODE_CLEAN, AdminUserManagementService::MODE_TRANSFER], true)) {
            $errors[] = 'Selecciona un modo de eliminación válido (limpia o con transferencia de linaje).';
            $failureReasons[] = 'invalid_mode';
        }

        if ($mode === AdminUserManagementService::MODE_TRANSFER) {
            if ($targetUserId <= 0) {
                $errors[] = 'Debes seleccionar una cuenta receptora válida para transferir el linaje.';
                $failureReasons[] = 'target_required';
            } elseif ($targetUserId === $userId) {
                $errors[] = 'La cuenta receptora debe ser distinta de la cuenta que vas a eliminar.';
                $failureReasons[] = 'target_same_as_source';
            }
        }

        if (!AdminUserManagementService::isValidReasonCode($reasonCode)) {
            $errors[] = 'Selecciona un motivo válido para registrar la eliminación en la auditoría.';
            $failureReasons[] = 'invalid_reason';
        }

        // Barrera 2 — Confirmación textual exacta del `player_id`
        $expectedPlayerId = strtoupper(trim((string) ($impact['user']['player_id'] ?? '')));
        if ($confirmPlayerId === '' || $expectedPlayerId === '' || !hash_equals($expectedPlayerId, $confirmPlayerId)) {
            $errors[] = "Debes escribir exactamente «{$expectedPlayerId}» en el campo de confirmación.";
            $failureReasons[] = 'confirm_player_id_mismatch';
        }

        // Barrera 3 — Reautenticación obligatoria con la contraseña actual del administrador
        if ($adminPassword === '' || !$this->adminAuth->verifyCurrentAdminPassword($adminId, $adminPassword)) {
            $authFailRl = $this->rateLimiter->checkAndHit('admin_user_delete_auth', $rateKey, self::DELETE_AUTH_RATE_LIMIT_FALLBACK);
            if (!$authFailRl['allowed']) {
                $errors[] = "Contraseña de administrador incorrecta. Por seguridad la reautenticación queda bloqueada durante {$authFailRl['retry_after']} segundos.";
                $failureReasons[] = 'admin_password_rate_limited';
            } else {
                $errors[] = 'La contraseña actual de administrador no es correcta.';
                $failureReasons[] = 'admin_password_invalid';
            }
        }

        if ($errors !== []) {
            $this->audit->logAdmin($adminId, 'admin_user_delete_failed', 'user', (string) $userId, [
                'reason' => implode(',', array_unique($failureReasons)),
                'mode' => $oldToPreserve['mode'],
            ], $ip);
            $this->sessionManager->setFlash('admin_delete_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'No se pudo confirmar la eliminación',
                'errors' => $errors,
            ]);
            return $this->adminRedirect($deleteUrl);
        }

        $outcome = $this->userManagement->deleteUser($userId, $adminId, [
            'mode' => $mode,
            'target_user_id' => $mode === AdminUserManagementService::MODE_TRANSFER ? $targetUserId : null,
            'transfer_friendships' => $mode === AdminUserManagementService::MODE_TRANSFER && $transferFriendships,
            'reason_code' => $reasonCode,
            'reason_note' => $reasonNote,
        ], $ip);

        if (!$outcome['ok']) {
            $errorCode = (string) ($outcome['error_code'] ?? '');
            $errorMsg = (string) ($outcome['error'] ?? 'No se pudo completar la eliminación de la cuenta.');
            if ($errorCode === 'USER_NOT_FOUND') {
                $this->sessionManager->setFlash('admin_flash', [
                    'type' => 'warning',
                    'title' => 'Cuenta no encontrada',
                    'message' => $errorMsg,
                ]);
                return $this->adminRedirect('/merengue/users');
            }

            $this->sessionManager->setFlash('admin_delete_old', $oldToPreserve);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'No se pudo completar la eliminación',
                'message' => $errorMsg,
            ]);
            return $this->adminRedirect($deleteUrl);
        }

        /** @var array<string, mixed> $res */
        $res = $outcome['result'];
        $deletedNick = (string) ($res['deleted_nickname'] ?? '');
        $deletedPid = (string) ($res['deleted_player_id'] ?? '');

        $summaryParts = [];
        if ($mode === AdminUserManagementService::MODE_TRANSFER) {
            $targetNick = (string) ($res['target_nickname'] ?? '');
            $targetPid = (string) ($res['target_player_id'] ?? '');
            $mainMessage = "La cuenta «{$deletedNick}» ({$deletedPid}) se ha eliminado definitivamente tras transferir su linaje a «{$targetNick}» ({$targetPid}).";
            if ((int) ($res['moved_lineage_users'] ?? 0) > 0) {
                $summaryParts[] = (int) $res['moved_lineage_users'] . ' invitado(s) reasignado(s)';
            }
            if ((int) ($res['moved_invitations'] ?? 0) > 0) {
                $summaryParts[] = (int) $res['moved_invitations'] . ' código(s) de invitación transferido(s)';
            }
            if ((int) ($res['inserted_friendships'] ?? 0) > 0) {
                $summaryParts[] = (int) $res['inserted_friendships'] . ' amistad(es) fusionada(s)';
            }
            if ((int) ($res['moved_pending_requests'] ?? 0) > 0) {
                $summaryParts[] = (int) $res['moved_pending_requests'] . ' solicitud(es) pendiente(s) transferida(s)';
            }
            if ((int) ($res['cancelled_stale_requests'] ?? 0) > 0) {
                $summaryParts[] = (int) $res['cancelled_stale_requests'] . ' solicitud(es) obsoleta(s) cancelada(s)';
            }
        } else {
            $mainMessage = "La cuenta «{$deletedNick}» ({$deletedPid}) se ha eliminado definitivamente (eliminación limpia).";
        }

        if ((int) ($res['cleaned_notifications'] ?? 0) > 0) {
            $summaryParts[] = (int) $res['cleaned_notifications'] . ' notificación(es) pendiente(s) limpiada(s)';
        }

        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Cuenta eliminada correctamente',
            'message' => $mainMessage,
            'detail' => $summaryParts !== [] ? ('Resumen: ' . implode(' · ', $summaryParts) . '.') : null,
        ]);

        return $this->adminRedirect('/merengue/users');
    }

    /**
     * Endpoint JSON: GET /merengue/api/users/{id}/invitation-graph?mode=lineage|global
     *
     * @param array<string, string> $params
     */
    public function invitationGraph(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->jsonError(401, 'UNAUTHENTICATED', 'Acceso administrativo requerido.');
        }

        $rawId = (string) ($params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            return $this->jsonError(400, 'INVALID_USER_ID', 'Identificador de usuario no válido.');
        }

        $userId = (int) $rawId;
        $mode = $request->queryString('mode', 'lineage');
        $graph = $this->analytics->getInvitationGraph($userId, $mode);
        if ($graph === null) {
            return $this->jsonError(404, 'USER_NOT_FOUND', 'Usuario no encontrado.');
        }

        $this->audit->logAdmin(
            (int) $admin['id'],
            'admin_invitation_graph_viewed',
            'user',
            (string) $userId,
            ['mode' => (string) $graph['mode']],
            $request->ip()
        );

        return Response::json([
            'success' => true,
            'data' => $graph,
            'error' => null,
        ], 200, self::ADMIN_HEADERS);
    }

    /**
     * Endpoint JSON: GET /merengue/api/users/{id}/friendship-graph?depth=1|2|all&include_pending=0|1&include_blocks=0|1
     *
     * @param array<string, string> $params
     */
    public function friendshipGraph(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->jsonError(401, 'UNAUTHENTICATED', 'Acceso administrativo requerido.');
        }

        $rawId = (string) ($params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            return $this->jsonError(400, 'INVALID_USER_ID', 'Identificador de usuario no válido.');
        }

        $userId = (int) $rawId;
        $depth = $request->queryString('depth', '1');
        $includePending = in_array(strtolower($request->queryString('include_pending', '0')), ['1', 'true', 'yes'], true);
        $includeBlocks = in_array(strtolower($request->queryString('include_blocks', '0')), ['1', 'true', 'yes'], true);

        $graph = $this->analytics->getFriendshipGraph($userId, $depth, $includePending, $includeBlocks);
        if ($graph === null) {
            return $this->jsonError(404, 'USER_NOT_FOUND', 'Usuario no encontrado.');
        }

        $this->audit->logAdmin(
            (int) $admin['id'],
            'admin_friendship_graph_viewed',
            'user',
            (string) $userId,
            [
                'depth' => (string) $graph['depth'],
                'include_pending' => $includePending,
                'include_blocks' => $includeBlocks,
            ],
            $request->ip()
        );

        return Response::json([
            'success' => true,
            'data' => $graph,
            'error' => null,
        ], 200, self::ADMIN_HEADERS);
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $data
     */
    private function renderAdmin(array $admin, string $template, string $title, array $data, int $status = 200): Response
    {
        $pendingSuggestionsCount = $this->suggestions !== null ? $this->suggestions->countNewSuggestions() : 0;
        $unreadAdminNotificationsCount = $this->adminNotifications !== null
            ? $this->adminNotifications->unreadCount((int) ($admin['id'] ?? 0))
            : 0;

        $html = $this->view->render($template, array_merge($data, [
            'pageTitle' => $title . ' — Merengue Admin · ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentAdmin' => $admin,
            'csrfField' => $this->csrf->field(),
            'csrfToken' => $this->csrf->token(),
            'activeNav' => (string) ($data['activeNav'] ?? 'users'),
            'loadGraphs' => (bool) ($data['loadGraphs'] ?? false),
            'adminFlash' => is_array($data['adminFlash'] ?? null) ? $data['adminFlash'] : null,
            'pendingSuggestionsCount' => $pendingSuggestionsCount,
            'unreadAdminNotificationsCount' => $unreadAdminNotificationsCount,
        ]), 'layouts/admin');

        return Response::html($html, $status, self::ADMIN_HEADERS);
    }

    private function resolveModerationReturnUrl(string $rawReturnTo, int $userId): string
    {
        $default = '/merengue/users/' . $userId . '#account-moderation';
        $clean = str_replace(["\r", "\n", "\0"], '', trim($rawReturnTo));
        if ($clean === '' || !str_starts_with($clean, '/merengue/') || str_starts_with($clean, '//')) {
            return $default;
        }
        return $clean;
    }

    private function adminRedirect(string $location): Response
    {
        $clean = str_replace(["\r", "\n", "\0"], '', trim($location));
        if ($clean === '' || !str_starts_with($clean, '/') || str_starts_with($clean, '//')) {
            $clean = '/merengue/login';
        }
        return new Response('', 302, array_merge(self::ADMIN_HEADERS, ['Location' => $clean]));
    }

    private function jsonError(int $status, string $code, string $message): Response
    {
        return Response::json([
            'success' => false,
            'data' => null,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status, self::ADMIN_HEADERS);
    }
}
