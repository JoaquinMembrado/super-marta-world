<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Security\SessionManager;
use SMW\Services\AuthService;
use SMW\Services\InvitationService;
use SMW\Services\NotificationService;
use SMW\Services\RateLimiter;

final class InvitationController
{
    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AuthService $auth,
        private readonly InvitationService $invitations,
        private readonly NotificationService $notifications,
        private readonly RateLimiter $rateLimiter,
        private readonly SessionManager $session
    ) {
    }

    public function index(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $flash = $this->session->pullFlash('invitations_flash', []);
        $flashArr = is_array($flash) ? $flash : [];

        return $this->renderInvitations($user, [
            'errors' => is_array($flashArr['errors'] ?? null) ? $flashArr['errors'] : [],
            'successMessage' => is_string($flashArr['successMessage'] ?? null) ? $flashArr['successMessage'] : null,
            'createdCode' => is_string($flashArr['createdCode'] ?? null) ? $flashArr['createdCode'] : null,
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $userId = (int) $user['id'];

        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderInvitations($user, [
                'errors' => ['La sesión del formulario ha caducado. Vuelve a intentarlo.'],
                'successMessage' => null,
                'createdCode' => null,
            ], 419);
        }

        $rl = $this->rateLimiter->checkAndHit('invitation_create', 'user:' . $userId);
        if (!$rl['allowed']) {
            return $this->renderInvitations($user, [
                'errors' => ["Has generado demasiadas invitaciones recientemente. Espera {$rl['retry_after']} segundos."],
                'successMessage' => null,
                'createdCode' => null,
            ], 429);
        }

        $maxUses = max(1, (int) ($request->post('max_uses') ?: $this->config->get('invitations.default_max_uses', 1)));
        $rawTtl = trim($request->postString('ttl_days'));
        $ttlDays = null;
        if ($rawTtl !== '' && $rawTtl !== 'never') {
            $ttlDays = (int) $rawTtl;
        } elseif ($rawTtl === '') {
            $ttlDays = (int) $this->config->get('invitations.default_ttl_days', 14);
        }

        $res = $this->invitations->createInvitation($userId, $maxUses, $ttlDays, $request->ip());
        if (!$res['ok']) {
            return $this->renderInvitations($user, [
                'errors' => [(string) ($res['error'] ?? 'No se ha podido crear la invitación.')],
                'successMessage' => null,
                'createdCode' => null,
            ], 422);
        }

        $this->session->setFlash('invitations_flash', [
            'errors' => [],
            'successMessage' => 'Código de invitación generado correctamente.',
            'createdCode' => (string) ($res['code_display'] ?? ''),
        ]);

        return Response::redirect('/invitations');
    }

    public function revoke(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $userId = (int) $user['id'];
        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderInvitations($user, [
                'errors' => ['La sesión del formulario ha caducado. Vuelve a intentarlo.'],
                'successMessage' => null,
                'createdCode' => null,
            ], 419);
        }

        $invitationId = (int) $request->post('invitation_id', 0);
        $res = $this->invitations->revokeInvitation($userId, $invitationId, $request->ip());

        if (!$res['ok']) {
            return $this->renderInvitations($user, [
                'errors' => [(string) ($res['error'] ?? 'No se ha podido revocar la invitación.')],
                'successMessage' => null,
                'createdCode' => null,
            ], 422);
        }

        $this->session->setFlash('invitations_flash', [
            'errors' => [],
            'successMessage' => 'Invitación revocada. Ya no podrá utilizarse para nuevos registros.',
            'createdCode' => null,
        ]);

        return Response::redirect('/invitations');
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $extra
     */
    private function renderInvitations(array $user, array $extra, int $status = 200): Response
    {
        $userId = (int) $user['id'];
        $html = $this->view->render('invitations/index', array_merge($extra, [
            'pageTitle' => 'Mis invitaciones — ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentUser' => $user,
            'csrfField' => $this->csrf->field(),
            'invitations' => $this->invitations->listByCreator($userId),
            'unreadNotifications' => $this->notifications->unreadCount($userId),
            'rules' => [
                'maxActive' => (int) $this->config->get('invitations.max_active_per_user', 10),
                'maxUsesPerCode' => (int) $this->config->get('invitations.max_uses_per_code', 5),
                'maxTtlDays' => (int) $this->config->get('invitations.max_ttl_days', 90),
                'allowNoExpiration' => (bool) $this->config->get('invitations.allow_no_expiration', true),
                'allowRevoke' => (bool) $this->config->get('invitations.allow_creator_revoke', true),
            ],
        ]));

        return Response::html($html, $status);
    }
}
