<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Security\SessionManager;
use SMW\Services\AuditLogger;
use SMW\Services\AuthService;
use SMW\Services\InvitationService;
use SMW\Services\Mailer;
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
        private readonly SessionManager $session,
        private readonly Mailer $mailer,
        private readonly AuditLogger $audit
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
            'warningMessage' => is_string($flashArr['warningMessage'] ?? null) ? $flashArr['warningMessage'] : null,
            'createdInvitationId' => isset($flashArr['createdInvitationId']) ? (int) $flashArr['createdInvitationId'] : null,
            'createdCode' => is_string($flashArr['createdCode'] ?? null) ? $flashArr['createdCode'] : null,
            'createdInviteUrl' => is_string($flashArr['createdInviteUrl'] ?? null) ? $flashArr['createdInviteUrl'] : null,
            'openEmailPanel' => !empty($flashArr['openEmailPanel']),
            'old' => $this->defaultFormValues(),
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
                'warningMessage' => null,
                'createdInvitationId' => null,
                'createdCode' => null,
                'createdInviteUrl' => null,
                'openEmailPanel' => false,
                'old' => $this->defaultFormValues(),
            ], 419);
        }

        $rl = $this->rateLimiter->checkAndHit('invitation_create', 'user:' . $userId);
        if (!$rl['allowed']) {
            return $this->renderInvitations($user, [
                'errors' => ["Has generado demasiadas invitaciones recientemente. Espera {$rl['retry_after']} segundos."],
                'successMessage' => null,
                'warningMessage' => null,
                'createdInvitationId' => null,
                'createdCode' => null,
                'createdInviteUrl' => null,
                'openEmailPanel' => false,
                'old' => $this->defaultFormValues(),
            ], 429);
        }

        // Valores fijos en servidor para jugadores: 5 usos y 14 días de caducidad (sin exponer opciones en UI).
        $maxUses = InvitationService::USER_DEFAULT_MAX_USES;
        $ttlDays = InvitationService::USER_DEFAULT_TTL_DAYS;

        $res = $this->invitations->createInvitation($userId, $maxUses, $ttlDays, $request->ip());
        if (!$res['ok']) {
            return $this->renderInvitations($user, [
                'errors' => [(string) ($res['error'] ?? 'No se ha podido crear la invitación.')],
                'successMessage' => null,
                'warningMessage' => null,
                'createdInvitationId' => null,
                'createdCode' => null,
                'createdInviteUrl' => null,
                'openEmailPanel' => false,
                'old' => $this->defaultFormValues(),
            ], 422);
        }

        $invId = (int) ($res['invitation_id'] ?? 0);
        $codeDisplay = (string) ($res['code_display'] ?? '');
        $inviteUrl = (string) ($res['invite_url'] ?? $this->invitations->buildInviteUrl($codeDisplay));

        $this->session->setFlash('invitations_flash', [
            'errors' => [],
            'successMessage' => '¡Invitación creada! Elige cómo quieres compartirla.',
            'warningMessage' => null,
            'createdInvitationId' => $invId,
            'createdCode' => $codeDisplay,
            'createdInviteUrl' => $inviteUrl,
            'openEmailPanel' => false,
        ]);

        return Response::redirect('/invitations');
    }

    public function sendEmail(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $userId = (int) $user['id'];
        $invitationId = (int) $request->post('invitation_id', 0);
        $rawRecipientEmail = $request->postString('recipient_email');
        $recipientEmail = trim($rawRecipientEmail);
        $old = ['recipient_email' => $recipientEmail];

        $inv = $this->invitations->findActiveForCreator($userId, $invitationId);
        $inviteContext = $inv !== null ? [
            'createdInvitationId' => $inv['id'],
            'createdCode' => $inv['code_display'],
            'createdInviteUrl' => $inv['invite_url'],
        ] : [
            'createdInvitationId' => null,
            'createdCode' => null,
            'createdInviteUrl' => null,
        ];

        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderInvitations($user, array_merge($inviteContext, [
                'errors' => ['La sesión del formulario ha caducado. Vuelve a intentarlo.'],
                'successMessage' => null,
                'warningMessage' => null,
                'openEmailPanel' => $inv !== null,
                'old' => $old,
            ]), 419);
        }

        if ($inv === null) {
            return $this->renderInvitations($user, [
                'errors' => ['La invitación ya no está disponible para enviar. Genera una nueva invitación.'],
                'successMessage' => null,
                'warningMessage' => null,
                'createdInvitationId' => null,
                'createdCode' => null,
                'createdInviteUrl' => null,
                'openEmailPanel' => false,
                'old' => $this->defaultFormValues(),
            ], 422);
        }

        if (
            $recipientEmail === ''
            || preg_match('/[\r\n\0]/', $rawRecipientEmail) === 1
            || strlen($recipientEmail) > 190
            || filter_var($recipientEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            return $this->renderInvitations($user, array_merge($inviteContext, [
                'errors' => ['Introduce una dirección de correo electrónico válida para enviar la invitación.'],
                'successMessage' => null,
                'warningMessage' => null,
                'openEmailPanel' => true,
                'old' => $old,
            ]), 422);
        }

        if (!$this->mailer->isReady()) {
            return $this->renderInvitations($user, array_merge($inviteContext, [
                'errors' => ['El envío de correo electrónico (SMTP) no está configurado actualmente en el servidor. Puedes compartir el enlace, WhatsApp o la tarjeta QR directamente desde aquí.'],
                'successMessage' => null,
                'warningMessage' => null,
                'openEmailPanel' => true,
                'old' => $old,
            ]), 422);
        }

        $emailRateKey = 'user:' . $userId;
        $sendBlocked = $this->rateLimiter->checkBlocked('invitation_email_send', $emailRateKey);
        if ($sendBlocked['blocked']) {
            return $this->renderInvitations($user, array_merge($inviteContext, [
                'errors' => ["Has alcanzado el límite de invitaciones enviadas por correo. Espera {$sendBlocked['retry_after']} segundos o compártela por enlace, WhatsApp o QR."],
                'successMessage' => null,
                'warningMessage' => null,
                'openEmailPanel' => true,
                'old' => $old,
            ]), 429);
        }

        $rlCooldown = $this->rateLimiter->checkAndHit('invitation_email_cooldown', $emailRateKey, [
            'max_hits' => 1,
            'window_seconds' => 30,
            'block_seconds' => 30,
        ]);
        if (!$rlCooldown['allowed']) {
            return $this->renderInvitations($user, array_merge($inviteContext, [
                'errors' => ["Debes esperar {$rlCooldown['retry_after']} segundos antes de enviar otra invitación por correo electrónico."],
                'successMessage' => null,
                'warningMessage' => null,
                'openEmailPanel' => true,
                'old' => $old,
            ]), 429);
        }

        $rlEmailSend = $this->rateLimiter->checkAndHit('invitation_email_send', $emailRateKey, [
            'max_hits' => 5,
            'window_seconds' => 3600,
            'block_seconds' => 1800,
        ]);
        if (!$rlEmailSend['allowed']) {
            return $this->renderInvitations($user, array_merge($inviteContext, [
                'errors' => ["Has alcanzado el límite de invitaciones enviadas por correo. Espera {$rlEmailSend['retry_after']} segundos o compártela por enlace, WhatsApp o QR."],
                'successMessage' => null,
                'warningMessage' => null,
                'openEmailPanel' => true,
                'old' => $old,
            ]), 429);
        }

        $inviterNickname = (string) ($user['nickname'] ?? 'Un jugador');
        $mailSent = $this->mailer->sendInvitationEmail(
            $recipientEmail,
            $inviterNickname,
            $inv['code_display'],
            $inv['invite_url'],
            $inv['expires_at'],
            $inv['max_uses']
        );

        if ($mailSent) {
            $this->audit->log($userId, 'invitation_email_sent', 'invitation', (string) $inv['id'], [
                'channel' => 'email',
            ], $request->ip());

            $this->session->setFlash('invitations_flash', [
                'errors' => [],
                'successMessage' => 'Invitación enviada por correo electrónico correctamente.',
                'warningMessage' => null,
                'createdInvitationId' => $inv['id'],
                'createdCode' => $inv['code_display'],
                'createdInviteUrl' => $inv['invite_url'],
                'openEmailPanel' => false,
            ]);
        } else {
            $this->audit->log($userId, 'invitation_email_failed', 'invitation', (string) $inv['id'], [
                'channel' => 'email',
            ], $request->ip());

            $this->session->setFlash('invitations_flash', [
                'errors' => [],
                'successMessage' => null,
                'warningMessage' => 'No se ha podido enviar el correo electrónico en este momento. Puedes compartir el enlace, WhatsApp o la tarjeta QR directamente desde aquí.',
                'createdInvitationId' => $inv['id'],
                'createdCode' => $inv['code_display'],
                'createdInviteUrl' => $inv['invite_url'],
                'openEmailPanel' => true,
            ]);
        }

        return Response::redirect('/invitations');
    }

    /**
     * @return array{recipient_email: string}
     */
    private function defaultFormValues(): array
    {
        return [
            'recipient_email' => '',
        ];
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $extra
     */
    private function renderInvitations(array $user, array $extra, int $status = 200): Response
    {
        $userId = (int) $user['id'];
        $html = $this->view->render('invitations/index', array_merge([
            'errors' => [],
            'successMessage' => null,
            'warningMessage' => null,
            'createdInvitationId' => null,
            'createdCode' => null,
            'createdInviteUrl' => null,
            'openEmailPanel' => false,
            'old' => $this->defaultFormValues(),
        ], $extra, [
            'pageTitle' => 'Invitar amigos — ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentUser' => $user,
            'csrfField' => $this->csrf->field(),
            'unreadNotifications' => $this->notifications->unreadCount($userId),
            'mailConfigured' => $this->mailer->isReady(),
            'extraScripts' => [
                '/assets/js/smw-qr.js',
                '/assets/js/smw-invitations.js',
            ],
        ]));

        return Response::html($html, $status);
    }
}
