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
use SMW\Services\AdminAuthService;
use SMW\Services\AdminLevelUnlockService;
use SMW\Services\AdminNotificationService;
use SMW\Services\AuditLogger;
use SMW\Services\RateLimiter;
use SMW\Services\SuggestionService;

final class AdminLevelsController
{
    private const ADMIN_HEADERS = [
        'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        'Pragma' => 'no-cache',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    private const LEVEL_UNLOCK_RATE_LIMIT_FALLBACK = [
        'max_hits' => 60,
        'window_seconds' => 600,
        'block_seconds' => 300,
    ];

    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AdminAuthService $adminAuth,
        private readonly AdminLevelUnlockService $levelUnlocks,
        private readonly AuditLogger $audit,
        private readonly RateLimiter $rateLimiter,
        private readonly SessionManager $sessionManager,
        private readonly ?SuggestionService $suggestions = null,
        private readonly ?AdminNotificationService $adminNotifications = null
    ) {
    }

    /**
     * Vista dedicada de gestión de niveles y desbloqueo/reversión en bloque:
     * GET /merengue/levels
     */
    public function index(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $adminFlash = $this->sessionManager->pullFlash('admin_flash');
        $oldFlash = $this->sessionManager->pullFlash('admin_levels_old');

        try {
            $overview = $this->levelUnlocks->getLevelsOverview();
        } catch (PDOException) {
            return $this->renderAdmin($admin, 'admin/error', 'Esquema de mundos pendiente', [
                'statusCode' => 503,
                'title' => 'Esquema de mundos y misiones pendiente',
                'message' => 'Asegúrate de haber importado las migraciones 004_phase3_worlds_missions_games.sql y 011_admin_mission_unlocks.sql en phpMyAdmin.',
                'showLoginLink' => false,
                'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
                'activeNav' => 'levels',
            ], 503);
        }

        return $this->renderAdmin($admin, 'admin/levels_index', 'Desbloqueo de niveles', [
            'overview' => $overview,
            'reasonCodes' => AdminLevelUnlockService::reasonCodes(),
            'old' => is_array($oldFlash) ? $oldFlash : [],
            'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
            'activeNav' => 'levels',
        ]);
    }

    /**
     * Desbloqueo individual de una misión concreta:
     * POST /merengue/users/{id}/levels/unlock
     *
     * @param array<string, string> $params
     */
    public function unlockMission(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $userId = $this->parsePositiveInt((string) ($params['id'] ?? ''));
        if ($userId === null) {
            $this->flashInvalidUserId();
            return $this->adminRedirect('/merengue/users');
        }

        $adminId = (int) $admin['id'];
        $ip = $request->ip();
        $redirectUrl = '/merengue/users/' . $userId . '#tab-progress';

        if (!$this->validateCsrf($request)) {
            $this->logFailure($adminId, 'user', (string) $userId, 'unlock_mission', 'csrf_invalid', $ip);
            $this->flashCsrfError();
            return $this->adminRedirect($redirectUrl);
        }

        $rl = $this->checkRateLimit($adminId, $ip);
        if (!$rl['allowed']) {
            $this->logFailure($adminId, 'user', (string) $userId, 'unlock_mission', 'rate_limited', $ip);
            $this->flashRateLimitError((int) $rl['retry_after']);
            return $this->adminRedirect($redirectUrl);
        }

        $missionId = $this->parsePositiveInt($request->postString('mission_id', ''));
        $reasonCode = trim($request->postString('reason_code', ''));
        $reasonNote = AdminLevelUnlockService::sanitizeReasonNote($request->postString('reason_note', ''));
        $notifyPlayer = $request->postString('notify_player', '0') === '1';

        if ($missionId === null) {
            $this->logFailure($adminId, 'user', (string) $userId, 'unlock_mission', 'invalid_mission_id', $ip);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Misión no válida',
                'message' => 'El identificador de misión enviado no es válido.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        if (!AdminLevelUnlockService::isValidReasonCode($reasonCode)) {
            $this->logFailure($adminId, 'user', (string) $userId, 'unlock_mission', 'invalid_reason_code', $ip);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Motivo no válido',
                'message' => 'Selecciona un motivo válido de la lista antes de desbloquear el nivel.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        $outcome = $this->levelUnlocks->unlockMission(
            $userId,
            $missionId,
            $adminId,
            $reasonCode,
            $reasonNote,
            $notifyPlayer,
            $ip
        );

        if (!$outcome['ok']) {
            $code = (string) ($outcome['error_code'] ?? '');
            $msg = (string) ($outcome['error'] ?? 'No se pudo desbloquear el nivel.');
            $type = in_array($code, ['ALREADY_COMPLETED', 'ALREADY_NATURALLY_UNLOCKED', 'ALREADY_UNLOCKED', 'MIGRATION_PENDING'], true)
                ? 'warning'
                : 'danger';

            if ($code === 'USER_NOT_FOUND') {
                $this->logFailure($adminId, 'user', (string) $userId, 'unlock_mission', 'user_not_found', $ip);
                $this->sessionManager->setFlash('admin_flash', [
                    'type' => 'warning',
                    'title' => 'Participante no encontrado',
                    'message' => $msg,
                ]);
                return $this->adminRedirect('/merengue/users');
            }

            if (in_array($code, ['MISSION_NOT_FOUND', 'INVALID_REASON'], true)) {
                $this->logFailure($adminId, 'user', (string) $userId, 'unlock_mission', strtolower($code), $ip);
            }

            $this->sessionManager->setFlash('admin_flash', [
                'type' => $type,
                'title' => $type === 'warning' ? 'Sin cambios en el nivel' : 'No se pudo desbloquear el nivel',
                'message' => $msg,
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        /** @var array<string, mixed> $res */
        $res = $outcome['result'];
        $mCode = (string) ($res['mission_code'] ?? '');
        $mName = (string) ($res['mission_name'] ?? '');
        $nick = (string) ($res['nickname'] ?? '');

        $detailParts = ['Su progreso real y sellos permanecen intactos'];
        $detailParts[] = !empty($res['notify_player'])
            ? 'Aviso enviado a /notifications'
            : 'Sin aviso al participante';
        if (empty($res['playable'])) {
            $detailParts[] = 'Nota: esta etapa está marcada «En preparación» (sin minijuego activo todavía)';
        }
        if ((string) ($res['account_status'] ?? 'active') !== 'active') {
            $detailParts[] = 'Recuerda: la cuenta no está activa actualmente y podrá jugar cuando vuelva a estar activa';
        }

        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Nivel desbloqueado manualmente',
            'message' => "Se ha abierto «{$mName}» ({$mCode}) para {$nick}.",
            'detail' => implode(' · ', $detailParts) . '.',
        ]);

        return $this->adminRedirect($redirectUrl);
    }

    /**
     * Retirada de desbloqueo manual de una misión concreta:
     * POST /merengue/users/{id}/levels/revoke
     *
     * @param array<string, string> $params
     */
    public function revokeMission(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $userId = $this->parsePositiveInt((string) ($params['id'] ?? ''));
        if ($userId === null) {
            $this->flashInvalidUserId();
            return $this->adminRedirect('/merengue/users');
        }

        $adminId = (int) $admin['id'];
        $ip = $request->ip();
        $redirectUrl = '/merengue/users/' . $userId . '#tab-progress';

        if (!$this->validateCsrf($request)) {
            $this->logFailure($adminId, 'user', (string) $userId, 'revoke_mission', 'csrf_invalid', $ip);
            $this->flashCsrfError();
            return $this->adminRedirect($redirectUrl);
        }

        $rl = $this->checkRateLimit($adminId, $ip);
        if (!$rl['allowed']) {
            $this->logFailure($adminId, 'user', (string) $userId, 'revoke_mission', 'rate_limited', $ip);
            $this->flashRateLimitError((int) $rl['retry_after']);
            return $this->adminRedirect($redirectUrl);
        }

        $missionId = $this->parsePositiveInt($request->postString('mission_id', ''));
        $reasonNote = AdminLevelUnlockService::sanitizeReasonNote($request->postString('reason_note', ''));

        if ($missionId === null) {
            $this->logFailure($adminId, 'user', (string) $userId, 'revoke_mission', 'invalid_mission_id', $ip);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Misión no válida',
                'message' => 'El identificador de misión enviado no es válido.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        $outcome = $this->levelUnlocks->revokeMissionUnlock($userId, $missionId, $adminId, $reasonNote, $ip);

        if (!$outcome['ok']) {
            $code = (string) ($outcome['error_code'] ?? '');
            $msg = (string) ($outcome['error'] ?? 'No se pudo retirar el desbloqueo.');

            if ($code === 'USER_NOT_FOUND') {
                $this->logFailure($adminId, 'user', (string) $userId, 'revoke_mission', 'user_not_found', $ip);
                $this->sessionManager->setFlash('admin_flash', [
                    'type' => 'warning',
                    'title' => 'Participante no encontrado',
                    'message' => $msg,
                ]);
                return $this->adminRedirect('/merengue/users');
            }

            $type = in_array($code, ['NOT_MANUALLY_UNLOCKED', 'MIGRATION_PENDING'], true) ? 'warning' : 'danger';
            $this->sessionManager->setFlash('admin_flash', [
                'type' => $type,
                'title' => $type === 'warning' ? 'Sin desbloqueo manual que retirar' : 'No se pudo retirar el desbloqueo',
                'message' => $msg,
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        /** @var array<string, mixed> $res */
        $res = $outcome['result'];
        $mCode = (string) ($res['mission_code'] ?? '');
        $mName = (string) ($res['mission_name'] ?? '');
        $nick = (string) ($res['nickname'] ?? '');
        $nowLocked = !empty($res['now_locked']);
        $invSessions = (int) ($res['invalidated_sessions'] ?? 0);

        $detailParts = [
            $nowLocked
                ? 'La misión vuelve a su estado bloqueado natural'
                : 'El participante mantiene acceso porque ya la completó o cumple los requisitos naturales',
            'Progreso previo y sellos conservados intactos',
        ];
        if ($invSessions > 0) {
            $detailParts[] = $invSessions . ' ' . ($invSessions === 1 ? 'sesión activa invalidada' : 'sesiones activas invalidadas');
        }

        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Desbloqueo manual retirado',
            'message' => "Se ha retirado el desbloqueo manual de «{$mName}» ({$mCode}) para {$nick}.",
            'detail' => implode(' · ', $detailParts) . '.',
        ]);

        return $this->adminRedirect($redirectUrl);
    }

    /**
     * Desbloqueo de todas las misiones jugables o todas las publicadas de un mundo para un participante:
     * POST /merengue/users/{id}/levels/unlock-world
     *
     * @param array<string, string> $params
     */
    public function unlockWorld(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $userId = $this->parsePositiveInt((string) ($params['id'] ?? ''));
        if ($userId === null) {
            $this->flashInvalidUserId();
            return $this->adminRedirect('/merengue/users');
        }

        $adminId = (int) $admin['id'];
        $ip = $request->ip();
        $redirectUrl = '/merengue/users/' . $userId . '#tab-progress';

        if (!$this->validateCsrf($request)) {
            $this->logFailure($adminId, 'user', (string) $userId, 'unlock_world', 'csrf_invalid', $ip);
            $this->flashCsrfError();
            return $this->adminRedirect($redirectUrl);
        }

        $rl = $this->checkRateLimit($adminId, $ip);
        if (!$rl['allowed']) {
            $this->logFailure($adminId, 'user', (string) $userId, 'unlock_world', 'rate_limited', $ip);
            $this->flashRateLimitError((int) $rl['retry_after']);
            return $this->adminRedirect($redirectUrl);
        }

        $worldId = $this->parsePositiveInt($request->postString('world_id', ''));
        $scope = trim($request->postString('scope', ''));
        $reasonCode = trim($request->postString('reason_code', ''));
        $reasonNote = AdminLevelUnlockService::sanitizeReasonNote($request->postString('reason_note', ''));
        $notifyPlayer = $request->postString('notify_player', '0') === '1';

        if ($worldId === null) {
            $this->logFailure($adminId, 'user', (string) $userId, 'unlock_world', 'invalid_world_id', $ip);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Mundo no válido',
                'message' => 'El identificador de mundo enviado no es válido.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        if (!AdminLevelUnlockService::isValidScope($scope)) {
            $this->logFailure($adminId, 'user', (string) $userId, 'unlock_world', 'invalid_scope', $ip);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Alcance no válido',
                'message' => 'El alcance de desbloqueo solicitado no está permitido.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        if (!AdminLevelUnlockService::isValidReasonCode($reasonCode)) {
            $this->logFailure($adminId, 'user', (string) $userId, 'unlock_world', 'invalid_reason_code', $ip);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Motivo no válido',
                'message' => 'Selecciona un motivo válido de la lista antes de desbloquear el mundo.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        $outcome = $this->levelUnlocks->unlockWorldForUser(
            $userId,
            $worldId,
            $scope,
            $adminId,
            $reasonCode,
            $reasonNote,
            $notifyPlayer,
            $ip
        );

        if (!$outcome['ok']) {
            $code = (string) ($outcome['error_code'] ?? '');
            $msg = (string) ($outcome['error'] ?? 'No se pudieron desbloquear los niveles del mundo.');
            if ($code === 'USER_NOT_FOUND') {
                $this->logFailure($adminId, 'user', (string) $userId, 'unlock_world', 'user_not_found', $ip);
                $this->sessionManager->setFlash('admin_flash', [
                    'type' => 'warning',
                    'title' => 'Participante no encontrado',
                    'message' => $msg,
                ]);
                return $this->adminRedirect('/merengue/users');
            }
            $this->sessionManager->setFlash('admin_flash', [
                'type' => $code === 'MIGRATION_PENDING' ? 'warning' : 'danger',
                'title' => 'No se pudo aplicar el desbloqueo',
                'message' => $msg,
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        /** @var array<string, mixed> $res */
        $res = $outcome['result'];
        $unlockedCount = (int) ($res['unlocked_count'] ?? 0);
        $skippedCount = (int) ($res['skipped_count'] ?? 0);
        $worldName = (string) ($res['world_name'] ?? 'Mundo');
        $nick = (string) ($res['nickname'] ?? '');

        if ($unlockedCount === 0) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'info',
                'title' => 'Sin niveles bloqueados que abrir',
                'message' => "{$nick} no tenía niveles pendientes de desbloquear en «{$worldName}» para el alcance seleccionado.",
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        $codes = is_array($res['mission_codes'] ?? null) ? $res['mission_codes'] : [];
        $detailParts = [
            'Códigos abiertos: ' . implode(', ', array_map('strval', $codes)),
            $skippedCount . ' omitidos (ya abiertos, completados o fuera de alcance)',
            !empty($res['notify_player']) ? 'Avisos enviados a /notifications' : 'Sin avisos al participante',
        ];

        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Niveles del mundo desbloqueados',
            'message' => "Se han desbloqueado {$unlockedCount} " . ($unlockedCount === 1 ? 'nivel' : 'niveles') . " de «{$worldName}» para {$nick}.",
            'detail' => implode(' · ', $detailParts) . '.',
        ]);

        return $this->adminRedirect($redirectUrl);
    }

    /**
     * Restauración de la progresión natural de un mundo para un participante:
     * POST /merengue/users/{id}/levels/revoke-world
     *
     * @param array<string, string> $params
     */
    public function revokeWorld(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $userId = $this->parsePositiveInt((string) ($params['id'] ?? ''));
        if ($userId === null) {
            $this->flashInvalidUserId();
            return $this->adminRedirect('/merengue/users');
        }

        $adminId = (int) $admin['id'];
        $ip = $request->ip();
        $redirectUrl = '/merengue/users/' . $userId . '#tab-progress';

        if (!$this->validateCsrf($request)) {
            $this->logFailure($adminId, 'user', (string) $userId, 'revoke_world', 'csrf_invalid', $ip);
            $this->flashCsrfError();
            return $this->adminRedirect($redirectUrl);
        }

        $rl = $this->checkRateLimit($adminId, $ip);
        if (!$rl['allowed']) {
            $this->logFailure($adminId, 'user', (string) $userId, 'revoke_world', 'rate_limited', $ip);
            $this->flashRateLimitError((int) $rl['retry_after']);
            return $this->adminRedirect($redirectUrl);
        }

        $worldId = $this->parsePositiveInt($request->postString('world_id', ''));
        $reasonNote = AdminLevelUnlockService::sanitizeReasonNote($request->postString('reason_note', ''));

        if ($worldId === null) {
            $this->logFailure($adminId, 'user', (string) $userId, 'revoke_world', 'invalid_world_id', $ip);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Mundo no válido',
                'message' => 'El identificador de mundo enviado no es válido.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        $outcome = $this->levelUnlocks->revokeWorldUnlocksForUser($userId, $worldId, $adminId, $reasonNote, $ip);

        if (!$outcome['ok']) {
            $code = (string) ($outcome['error_code'] ?? '');
            $msg = (string) ($outcome['error'] ?? 'No se pudieron retirar los desbloqueos del mundo.');
            if ($code === 'USER_NOT_FOUND') {
                $this->logFailure($adminId, 'user', (string) $userId, 'revoke_world', 'user_not_found', $ip);
                $this->sessionManager->setFlash('admin_flash', [
                    'type' => 'warning',
                    'title' => 'Participante no encontrado',
                    'message' => $msg,
                ]);
                return $this->adminRedirect('/merengue/users');
            }
            $type = in_array($code, ['NO_MANUAL_UNLOCKS', 'MIGRATION_PENDING'], true) ? 'warning' : 'danger';
            $this->sessionManager->setFlash('admin_flash', [
                'type' => $type,
                'title' => $type === 'warning' ? 'Sin desbloqueos manuales en este mundo' : 'No se pudo restaurar el mundo',
                'message' => $msg,
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        /** @var array<string, mixed> $res */
        $res = $outcome['result'];
        $revokedCount = (int) ($res['revoked_count'] ?? 0);
        $invSessions = (int) ($res['invalidated_sessions'] ?? 0);
        $worldName = (string) ($res['world_name'] ?? 'Mundo');
        $nick = (string) ($res['nickname'] ?? '');

        $detailParts = ['Progreso completado, fases y sellos reales conservados intactos'];
        if ($invSessions > 0) {
            $detailParts[] = $invSessions . ' ' . ($invSessions === 1 ? 'sesión activa invalidada' : 'sesiones activas invalidadas');
        }

        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Progresión natural restaurada',
            'message' => "Se han retirado {$revokedCount} " . ($revokedCount === 1 ? 'desbloqueo manual' : 'desbloqueos manuales') . " de «{$worldName}» para {$nick}.",
            'detail' => implode(' · ', $detailParts) . '.',
        ]);

        return $this->adminRedirect($redirectUrl);
    }

    /**
     * Desbloqueo masivo de niveles:
     * POST /merengue/levels/bulk-unlock
     */
    public function bulkUnlock(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $adminId = (int) $admin['id'];
        $ip = $request->ip();
        $redirectUrl = '/merengue/levels';

        $parsedTarget = $this->parseBulkTarget($request, true);
        $segment = trim($request->postString('segment', AdminLevelUnlockService::SEGMENT_ALL_ACTIVE));
        $rawUserIds = $request->post('user_ids', []);
        $userIds = is_array($rawUserIds) ? $rawUserIds : [];
        $reasonCode = trim($request->postString('reason_code', ''));
        $reasonNote = AdminLevelUnlockService::sanitizeReasonNote($request->postString('reason_note', ''));
        $notifyPlayer = $request->postString('notify_player', '0') === '1';

        $old = [
            'form' => 'unlock',
            'target' => trim($request->postString('target', '')),
            'segment' => $segment,
            'user_ids' => array_values(array_map('strval', $userIds)),
            'reason_code' => $reasonCode,
            'reason_note' => $reasonNote,
            'notify_player' => $notifyPlayer,
        ];

        if (!$this->validateCsrf($request)) {
            $this->logFailure($adminId, 'levels', 'bulk', 'bulk_unlock', 'csrf_invalid', $ip);
            $this->sessionManager->setFlash('admin_levels_old', $old);
            $this->flashCsrfError();
            return $this->adminRedirect($redirectUrl);
        }

        $rl = $this->checkRateLimit($adminId, $ip);
        if (!$rl['allowed']) {
            $this->logFailure($adminId, 'levels', 'bulk', 'bulk_unlock', 'rate_limited', $ip);
            $this->sessionManager->setFlash('admin_levels_old', $old);
            $this->flashRateLimitError((int) $rl['retry_after']);
            return $this->adminRedirect($redirectUrl);
        }

        if (!$parsedTarget['ok']) {
            $this->logFailure($adminId, 'levels', 'bulk', 'bulk_unlock', (string) $parsedTarget['error_code'], $ip);
            $this->sessionManager->setFlash('admin_levels_old', $old);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Objetivo no válido',
                'message' => (string) $parsedTarget['error'],
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        if (!AdminLevelUnlockService::isValidSegment($segment)) {
            $this->logFailure($adminId, 'levels', 'bulk', 'bulk_unlock', 'invalid_segment', $ip);
            $this->sessionManager->setFlash('admin_levels_old', $old);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Destinatarios no válidos',
                'message' => 'Selecciona si deseas aplicar el desbloqueo a todos los participantes activos o a una selección manual.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        if (!AdminLevelUnlockService::isValidReasonCode($reasonCode)) {
            $this->logFailure($adminId, 'levels', 'bulk', 'bulk_unlock', 'invalid_reason_code', $ip);
            $this->sessionManager->setFlash('admin_levels_old', $old);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Motivo no válido',
                'message' => 'Selecciona un motivo válido de la lista antes de ejecutar el desbloqueo masivo.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        $outcome = $this->levelUnlocks->bulkUnlock([
            'target_type' => $parsedTarget['target_type'],
            'mission_id' => $parsedTarget['mission_id'],
            'world_id' => $parsedTarget['world_id'],
            'scope' => $parsedTarget['scope'],
            'segment' => $segment,
            'user_ids' => $userIds,
            'reason_code' => $reasonCode,
            'reason_note' => $reasonNote,
            'notify_player' => $notifyPlayer,
        ], $adminId, $ip);

        if (!$outcome['ok']) {
            $code = (string) ($outcome['error_code'] ?? 'BULK_ERROR');
            $msg = (string) ($outcome['error'] ?? 'No se pudo completar el desbloqueo masivo.');
            if (in_array($code, ['INVALID_TARGET', 'INVALID_SCOPE', 'INVALID_SEGMENT', 'INVALID_REASON', 'USERS_REQUIRED'], true)) {
                $this->logFailure($adminId, 'levels', 'bulk', 'bulk_unlock', strtolower($code), $ip);
            }
            $this->sessionManager->setFlash('admin_levels_old', $old);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => $code === 'MIGRATION_PENDING' ? 'warning' : 'danger',
                'title' => 'No se pudo ejecutar el desbloqueo en bloque',
                'message' => $msg,
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        /** @var array<string, mixed> $res */
        $res = $outcome['result'];
        $unlocked = (int) ($res['unlocked_count'] ?? 0);
        $affected = (int) ($res['affected_users'] ?? 0);
        $skipped = (int) ($res['skipped_count'] ?? 0);
        $label = (string) ($res['target_label'] ?? '');

        if ($unlocked === 0) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'info',
                'title' => 'Sin cambios necesarios',
                'message' => "Ninguno de los participantes del segmento seleccionado tenía bloqueado «{$label}».",
                'detail' => "Evaluados: {$skipped} combinaciones ya abiertas naturalmente, completadas o con desbloqueo previo.",
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Desbloqueo en bloque completado',
            'message' => "Se han creado {$unlocked} " . ($unlocked === 1 ? 'desbloqueo' : 'desbloqueos') . " para {$affected} " . ($affected === 1 ? 'participante' : 'participantes') . " en «{$label}».",
            'detail' => ($skipped > 0 ? "{$skipped} combinaciones omitidas por estar ya abiertas o completadas · " : '')
                . (!empty($res['notify_player']) ? 'Notificaciones internas enviadas' : 'Sin notificaciones a jugadores')
                . ' · Progreso real y sellos intactos.',
        ]);

        return $this->adminRedirect($redirectUrl);
    }

    /**
     * Retirada masiva de desbloqueos manuales:
     * POST /merengue/levels/bulk-revoke
     */
    public function bulkRevoke(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $adminId = (int) $admin['id'];
        $ip = $request->ip();
        $redirectUrl = '/merengue/levels';

        $parsedTarget = $this->parseBulkTarget($request, false);
        $segment = trim($request->postString('segment', AdminLevelUnlockService::SEGMENT_ALL_ACTIVE));
        $rawUserIds = $request->post('user_ids', []);
        $userIds = is_array($rawUserIds) ? $rawUserIds : [];
        $reasonNote = AdminLevelUnlockService::sanitizeReasonNote($request->postString('reason_note', ''));

        $old = [
            'form' => 'revoke',
            'target' => trim($request->postString('target', '')),
            'segment' => $segment,
            'user_ids' => array_values(array_map('strval', $userIds)),
            'reason_note' => $reasonNote,
        ];

        if (!$this->validateCsrf($request)) {
            $this->logFailure($adminId, 'levels', 'bulk', 'bulk_revoke', 'csrf_invalid', $ip);
            $this->sessionManager->setFlash('admin_levels_old', $old);
            $this->flashCsrfError();
            return $this->adminRedirect($redirectUrl);
        }

        $rl = $this->checkRateLimit($adminId, $ip);
        if (!$rl['allowed']) {
            $this->logFailure($adminId, 'levels', 'bulk', 'bulk_revoke', 'rate_limited', $ip);
            $this->sessionManager->setFlash('admin_levels_old', $old);
            $this->flashRateLimitError((int) $rl['retry_after']);
            return $this->adminRedirect($redirectUrl);
        }

        if (!$parsedTarget['ok']) {
            $this->logFailure($adminId, 'levels', 'bulk', 'bulk_revoke', (string) $parsedTarget['error_code'], $ip);
            $this->sessionManager->setFlash('admin_levels_old', $old);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Objetivo no válido',
                'message' => (string) $parsedTarget['error'],
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        if (!AdminLevelUnlockService::isValidSegment($segment)) {
            $this->logFailure($adminId, 'levels', 'bulk', 'bulk_revoke', 'invalid_segment', $ip);
            $this->sessionManager->setFlash('admin_levels_old', $old);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'danger',
                'title' => 'Destinatarios no válidos',
                'message' => 'Selecciona si deseas revertir los desbloqueos en todos los participantes activos o en una selección manual.',
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        $outcome = $this->levelUnlocks->bulkRevoke([
            'target_type' => $parsedTarget['target_type'],
            'mission_id' => $parsedTarget['mission_id'],
            'world_id' => $parsedTarget['world_id'],
            'segment' => $segment,
            'user_ids' => $userIds,
            'reason_note' => $reasonNote,
        ], $adminId, $ip);

        if (!$outcome['ok']) {
            $code = (string) ($outcome['error_code'] ?? 'BULK_REVOKE_ERROR');
            $msg = (string) ($outcome['error'] ?? 'No se pudo completar la retirada en bloque.');
            if (in_array($code, ['INVALID_TARGET', 'INVALID_SEGMENT', 'USERS_REQUIRED'], true)) {
                $this->logFailure($adminId, 'levels', 'bulk', 'bulk_revoke', strtolower($code), $ip);
            }
            $this->sessionManager->setFlash('admin_levels_old', $old);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => $code === 'MIGRATION_PENDING' ? 'warning' : 'danger',
                'title' => 'No se pudo retirar el desbloqueo en bloque',
                'message' => $msg,
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        /** @var array<string, mixed> $res */
        $res = $outcome['result'];
        $revoked = (int) ($res['revoked_count'] ?? 0);
        $affected = (int) ($res['affected_users'] ?? 0);
        $invSessions = (int) ($res['invalidated_sessions'] ?? 0);
        $label = (string) ($res['target_label'] ?? '');

        if ($revoked === 0) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'info',
                'title' => 'Sin desbloqueos manuales que retirar',
                'message' => "No se encontraron desbloqueos administrativos activos en «{$label}» para los participantes seleccionados.",
            ]);
            return $this->adminRedirect($redirectUrl);
        }

        $detailParts = ['El progreso real y los sellos de todos los participantes se mantienen intactos'];
        if ($invSessions > 0) {
            $detailParts[] = $invSessions . ' ' . ($invSessions === 1 ? 'sesión activa invalidada' : 'sesiones activas invalidadas');
        }

        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Desbloqueos manuales retirados',
            'message' => "Se han retirado {$revoked} " . ($revoked === 1 ? 'desbloqueo manual' : 'desbloqueos manuales') . " ({$affected} " . ($affected === 1 ? 'participante' : 'participantes') . ") en «{$label}».",
            'detail' => implode(' · ', $detailParts) . '.',
        ]);

        return $this->adminRedirect($redirectUrl);
    }

    /**
     * Interpreta el objetivo en operaciones masivas tanto en formato combinado (`target`: `mission:2`,
     * `world_playable:1`, `world_all:1`, `world:1`) como en campos explícitos (`target_type`, `mission_id`, `world_id`, `scope`).
     *
     * @return array{ok: bool, error?: string, error_code?: string, target_type?: string, mission_id?: int, world_id?: int, scope?: string}
     */
    private function parseBulkTarget(Request $request, bool $allowScope): array
    {
        $combined = trim($request->postString('target', ''));
        if ($combined !== '') {
            if (preg_match('/^mission:([1-9][0-9]*)$/', $combined, $m) === 1) {
                return [
                    'ok' => true,
                    'target_type' => 'mission',
                    'mission_id' => (int) $m[1],
                    'world_id' => 0,
                    'scope' => AdminLevelUnlockService::SCOPE_PLAYABLE_ONLY,
                ];
            }
            if ($allowScope && preg_match('/^world_playable:([1-9][0-9]*)$/', $combined, $m) === 1) {
                return [
                    'ok' => true,
                    'target_type' => 'world',
                    'mission_id' => 0,
                    'world_id' => (int) $m[1],
                    'scope' => AdminLevelUnlockService::SCOPE_PLAYABLE_ONLY,
                ];
            }
            if ($allowScope && preg_match('/^world_all:([1-9][0-9]*)$/', $combined, $m) === 1) {
                return [
                    'ok' => true,
                    'target_type' => 'world',
                    'mission_id' => 0,
                    'world_id' => (int) $m[1],
                    'scope' => AdminLevelUnlockService::SCOPE_ALL_PUBLISHED,
                ];
            }
            if (!$allowScope && preg_match('/^world:([1-9][0-9]*)$/', $combined, $m) === 1) {
                return [
                    'ok' => true,
                    'target_type' => 'world',
                    'mission_id' => 0,
                    'world_id' => (int) $m[1],
                    'scope' => AdminLevelUnlockService::SCOPE_ALL_PUBLISHED,
                ];
            }

            return [
                'ok' => false,
                'error_code' => 'invalid_target',
                'error' => 'El objetivo seleccionado no tiene un formato válido.',
            ];
        }

        $targetType = trim($request->postString('target_type', ''));
        if ($targetType === 'mission') {
            $mid = $this->parsePositiveInt($request->postString('mission_id', ''));
            if ($mid === null) {
                return ['ok' => false, 'error_code' => 'invalid_mission_id', 'error' => 'Selecciona una misión válida.'];
            }
            return [
                'ok' => true,
                'target_type' => 'mission',
                'mission_id' => $mid,
                'world_id' => 0,
                'scope' => AdminLevelUnlockService::SCOPE_PLAYABLE_ONLY,
            ];
        }

        if ($targetType === 'world') {
            $wid = $this->parsePositiveInt($request->postString('world_id', ''));
            if ($wid === null) {
                return ['ok' => false, 'error_code' => 'invalid_world_id', 'error' => 'Selecciona un mundo válido.'];
            }
            $scope = trim($request->postString('scope', AdminLevelUnlockService::SCOPE_PLAYABLE_ONLY));
            if ($allowScope && !AdminLevelUnlockService::isValidScope($scope)) {
                return ['ok' => false, 'error_code' => 'invalid_scope', 'error' => 'El alcance de desbloqueo seleccionado no es válido.'];
            }
            return [
                'ok' => true,
                'target_type' => 'world',
                'mission_id' => 0,
                'world_id' => $wid,
                'scope' => $allowScope ? $scope : AdminLevelUnlockService::SCOPE_ALL_PUBLISHED,
            ];
        }

        return ['ok' => false, 'error_code' => 'invalid_target', 'error' => 'Selecciona un nivel o mundo objetivo antes de continuar.'];
    }

    private function parsePositiveInt(string $raw): ?int
    {
        $clean = trim($raw);
        if ($clean === '' || !ctype_digit($clean)) {
            return null;
        }
        $val = (int) $clean;
        return $val > 0 ? $val : null;
    }

    private function validateCsrf(Request $request): bool
    {
        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');
        return $this->csrf->validate($request->postString($csrfKey));
    }

    /**
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    private function checkRateLimit(int $adminId, string $ip): array
    {
        $rateKey = $adminId . '|' . $ip;
        return $this->rateLimiter->checkAndHit(
            'admin_level_unlock',
            $rateKey,
            self::LEVEL_UNLOCK_RATE_LIMIT_FALLBACK
        );
    }

    private function logFailure(
        int $adminId,
        string $targetType,
        string $targetId,
        string $actionAttempted,
        string $reason,
        string $ip
    ): void {
        $this->audit->logAdmin(
            $adminId,
            'admin_level_unlock_failed',
            $targetType,
            $targetId,
            [
                'action_attempted' => $actionAttempted,
                'reason' => $reason,
            ],
            $ip
        );
    }

    private function flashInvalidUserId(): void
    {
        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'danger',
            'title' => 'Identificador no válido',
            'message' => 'El identificador de participante indicado no es válido.',
        ]);
    }

    private function flashCsrfError(): void
    {
        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'danger',
            'title' => 'Sesión del formulario caducada',
            'message' => 'El token de seguridad CSRF no es válido o ha caducado. Inténtalo de nuevo.',
        ]);
    }

    private function flashRateLimitError(int $retryAfter): void
    {
        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'danger',
            'title' => 'Demasiadas operaciones de desbloqueo',
            'message' => "Por seguridad se ha limitado temporalmente esta acción. Espera {$retryAfter} segundos antes de intentarlo de nuevo.",
        ]);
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
            'activeNav' => (string) ($data['activeNav'] ?? 'levels'),
            'loadGraphs' => (bool) ($data['loadGraphs'] ?? false),
            'adminFlash' => is_array($data['adminFlash'] ?? null) ? $data['adminFlash'] : null,
            'pendingSuggestionsCount' => $pendingSuggestionsCount,
            'unreadAdminNotificationsCount' => $unreadAdminNotificationsCount,
        ]), 'layouts/admin');

        return Response::html($html, $status, self::ADMIN_HEADERS);
    }

    private function adminRedirect(string $location): Response
    {
        $clean = str_replace(["\r", "\n", "\0"], '', trim($location));
        if ($clean === '' || !str_starts_with($clean, '/') || str_starts_with($clean, '//')) {
            $clean = '/merengue/login';
        }
        return new Response('', 302, array_merge(self::ADMIN_HEADERS, ['Location' => $clean]));
    }
}
