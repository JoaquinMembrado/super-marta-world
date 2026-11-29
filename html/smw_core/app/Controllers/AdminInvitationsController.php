<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Security\SessionManager;
use SMW\Services\AdminAuthService;
use SMW\Services\AdminInvitationService;
use SMW\Services\AdminNotificationService;
use SMW\Services\RateLimiter;
use SMW\Services\SuggestionService;

final class AdminInvitationsController
{
    private const ADMIN_HEADERS = [
        'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        'Pragma' => 'no-cache',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    private const ACTION_RATE_LIMIT = [
        'max_hits' => 60,
        'window_seconds' => 600,
        'block_seconds' => 300,
    ];

    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AdminAuthService $adminAuth,
        private readonly AdminInvitationService $adminInvitations,
        private readonly RateLimiter $rateLimiter,
        private readonly SessionManager $sessionManager,
        private readonly ?SuggestionService $suggestions = null,
        private readonly ?AdminNotificationService $adminNotifications = null
    ) {
    }

    public function index(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $adminFlash = $this->sessionManager->pullFlash('admin_flash');

        $this->adminInvitations->syncStaleStatuses();
        $kpis = $this->adminInvitations->getKpis();
        $listing = $this->adminInvitations->listInvitations([
            'q' => $request->queryString('q', ''),
            'status' => $request->queryString('status', 'all'),
            'creator_id' => $request->queryString('creator_id', ''),
            'per_page' => $request->queryString('per_page', '25'),
            'page' => (int) $request->queryString('page', '1'),
        ]);

        return $this->renderAdmin($admin, 'admin/invitations_index', 'Gestión de invitaciones', [
            'kpis' => $kpis,
            'items' => $listing['items'],
            'filters' => $listing['filters'],
            'creatorFilter' => $listing['creator_filter'],
            'pagination' => $listing['pagination'],
            'statuses' => AdminInvitationService::statusMetaMap(),
            'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
            'activeNav' => 'invitations',
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    public function revoke(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $returnUrl = $this->sanitizeReturnUrl($request->postString('return_to', '/merengue/invitations'));

        $rawId = (string) ($params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Identificador no válido',
                'message' => 'El identificador de invitación indicado no es válido.',
            ]);
            return $this->adminRedirect($returnUrl);
        }

        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');
        if (!$this->csrf->validate($request->postString($csrfKey))) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Sesión del formulario caducada',
                'message' => 'El token de seguridad CSRF no es válido o ha caducado. Inténtalo de nuevo.',
            ]);
            return $this->adminRedirect($returnUrl);
        }

        $adminId = (int) $admin['id'];
        $rl = $this->rateLimiter->checkAndHit('admin_invitation_action', 'admin:' . $adminId, self::ACTION_RATE_LIMIT);
        if (!$rl['allowed']) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Demasiadas operaciones seguidas',
                'message' => "Por seguridad espera {$rl['retry_after']} segundos antes de realizar más cambios.",
            ]);
            return $this->adminRedirect($returnUrl);
        }

        $res = $this->adminInvitations->revokeByAdmin((int) $rawId, $adminId, $request->ip());
        if (!$res['ok']) {
            $errorCode = (string) ($res['error_code'] ?? '');
            $isNotice = in_array($errorCode, ['ALREADY_REVOKED', 'NOT_ACTIVE', 'NOT_FOUND'], true);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => $isNotice ? 'warning' : 'error',
                'title' => 'No se pudo revocar la invitación',
                'message' => (string) ($res['error'] ?? 'Error al revocar la invitación.'),
            ]);
            return $this->adminRedirect($returnUrl);
        }

        $codeDisplay = (string) ($res['code_display'] ?? '');
        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Invitación revocada correctamente',
            'message' => "El código {$codeDisplay} ya no puede utilizarse para nuevos registros.",
            'detail' => 'Los jugadores registrados previamente con este código conservan su cuenta y linaje intactos.',
        ]);

        return $this->adminRedirect($returnUrl);
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $data
     */
    private function renderAdmin(array $admin, string $template, string $title, array $data, int $status = 200): Response
    {
        $pendingCount = $this->suggestions !== null ? $this->suggestions->countNewSuggestions() : 0;
        $unreadAdminNotificationsCount = $this->adminNotifications !== null
            ? $this->adminNotifications->unreadCount((int) ($admin['id'] ?? 0))
            : 0;

        $html = $this->view->render($template, array_merge($data, [
            'pageTitle' => $title . ' — Merengue Admin · ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentAdmin' => $admin,
            'csrfField' => $this->csrf->field(),
            'csrfToken' => $this->csrf->token(),
            'activeNav' => (string) ($data['activeNav'] ?? 'invitations'),
            'loadGraphs' => false,
            'adminFlash' => is_array($data['adminFlash'] ?? null) ? $data['adminFlash'] : null,
            'pendingSuggestionsCount' => $pendingCount,
            'unreadAdminNotificationsCount' => $unreadAdminNotificationsCount,
        ]), 'layouts/admin');

        return Response::html($html, $status, self::ADMIN_HEADERS);
    }

    private function sanitizeReturnUrl(string $candidate): string
    {
        $clean = str_replace(["\r", "\n", "\0"], '', trim($candidate));
        if ($clean === '/merengue/invitations' || str_starts_with($clean, '/merengue/invitations?')) {
            return $clean;
        }
        return '/merengue/invitations';
    }

    private function adminRedirect(string $location): Response
    {
        $clean = str_replace(["\r", "\n", "\0"], '', trim($location));
        if ($clean === '' || !str_starts_with($clean, '/') || str_starts_with($clean, '//')) {
            $clean = '/merengue/invitations';
        }
        return new Response('', 302, array_merge(self::ADMIN_HEADERS, ['Location' => $clean]));
    }
}
