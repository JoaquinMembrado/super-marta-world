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
            'createdCode' => is_string($flashArr['createdCode'] ?? null) ? $flashArr['createdCode'] : null,
            'createdInviteUrl' => is_string($flashArr['createdInviteUrl'] ?? null) ? $flashArr['createdInviteUrl'] : null,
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
        $rawRecipientEmail = $request->postString('recipient_email');
        $recipientEmail = trim($rawRecipientEmail);
        $hasRecipientEmail = $recipientEmail !== '';

        $old = [
            'recipient_email' => $recipientEmail,
        ];

        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderInvitations($user, [
                'errors' => ['La sesión del formulario ha caducado. Vuelve a intentarlo.'],
                'successMessage' => null,
                'warningMessage' => null,
                'createdCode' => null,
                'createdInviteUrl' => null,
                'old' => $old,
            ], 419);
        }

        // Validaciones y límites previos al envío por correo (sin crear la invitación si fallan)
        if ($hasRecipientEmail) {
            if (
                preg_match('/[\r\n\0]/', $rawRecipientEmail) === 1
                || strlen($recipientEmail) > 190
                || filter_var($recipientEmail, FILTER_VALIDATE_EMAIL) === false
            ) {
                return $this->renderInvitations($user, [
                    'errors' => ['Introduce una dirección de correo electrónico válida o deja el campo vacío para compartir el enlace o QR.'],
                    'successMessage' => null,
                    'warningMessage' => null,
                    'createdCode' => null,
                    'createdInviteUrl' => null,
                    'old' => $old,
                ], 422);
            }

            if (!$this->mailer->isReady()) {
                return $this->renderInvitations($user, [
                    'errors' => ['El envío de correo electrónico (SMTP) no está configurado actualmente en el servidor. Deja el campo de correo vacío para generar el código y compartirlo por enlace, WhatsApp o QR.'],
                    'successMessage' => null,
                    'warningMessage' => null,
                    'createdCode' => null,
                    'createdInviteUrl' => null,
                    'old' => $old,
                ], 422);
            }

            $emailRateKey = 'user:' . $userId;
            $sendBlocked = $this->rateLimiter->checkBlocked('invitation_email_send', $emailRateKey);
            if ($sendBlocked['blocked']) {
                return $this->renderInvitations($user, [
                    'errors' => ["Has alcanzado el límite de invitaciones enviadas por correo. Espera {$sendBlocked['retry_after']} segundos o deja el campo vacío para compartir por enlace o QR."],
                    'successMessage' => null,
                    'warningMessage' => null,
                    'createdCode' => null,
                    'createdInviteUrl' => null,
                    'old' => $old,
                ], 429);
            }

            $rlCooldown = $this->rateLimiter->checkAndHit('invitation_email_cooldown', $emailRateKey, [
                'max_hits' => 1,
                'window_seconds' => 30,
                'block_seconds' => 30,
            ]);
            if (!$rlCooldown['allowed']) {
                return $this->renderInvitations($user, [
                    'errors' => ["Debes esperar {$rlCooldown['retry_after']} segundos antes de enviar otra invitación por correo electrónico."],
                    'successMessage' => null,
                    'warningMessage' => null,
                    'createdCode' => null,
                    'createdInviteUrl' => null,
                    'old' => $old,
                ], 429);
            }

            $rlEmailSend = $this->rateLimiter->checkAndHit('invitation_email_send', $emailRateKey, [
                'max_hits' => 5,
                'window_seconds' => 3600,
                'block_seconds' => 1800,
            ]);
            if (!$rlEmailSend['allowed']) {
                return $this->renderInvitations($user, [
                    'errors' => ["Has alcanzado el límite de invitaciones enviadas por correo. Espera {$rlEmailSend['retry_after']} segundos o deja el campo vacío para compartir por enlace o QR."],
                    'successMessage' => null,
                    'warningMessage' => null,
                    'createdCode' => null,
                    'createdInviteUrl' => null,
                    'old' => $old,
                ], 429);
            }
        }

        $rl = $this->rateLimiter->checkAndHit('invitation_create', 'user:' . $userId);
        if (!$rl['allowed']) {
            return $this->renderInvitations($user, [
                'errors' => ["Has generado demasiadas invitaciones recientemente. Espera {$rl['retry_after']} segundos."],
                'successMessage' => null,
                'warningMessage' => null,
                'createdCode' => null,
                'createdInviteUrl' => null,
                'old' => $old,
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
                'createdCode' => null,
                'createdInviteUrl' => null,
                'old' => $old,
            ], 422);
        }

        $invId = (int) ($res['invitation_id'] ?? 0);
        $codeDisplay = (string) ($res['code_display'] ?? '');
        $inviteUrl = (string) ($res['invite_url'] ?? $this->invitations->buildInviteUrl($codeDisplay));
        $expiresAtUtc = isset($res['expires_at']) && is_string($res['expires_at']) ? $res['expires_at'] : null;

        if ($hasRecipientEmail) {
            $inviterNickname = (string) ($user['nickname'] ?? 'Un jugador');
            $mailSent = $this->mailer->sendInvitationEmail(
                $recipientEmail,
                $inviterNickname,
                $codeDisplay,
                $inviteUrl,
                $expiresAtUtc,
                $maxUses
            );

            if ($mailSent) {
                $this->audit->log($userId, 'invitation_email_sent', 'invitation', (string) $invId, [
                    'channel' => 'email',
                ], $request->ip());

                $this->session->setFlash('invitations_flash', [
                    'errors' => [],
                    'successMessage' => 'Código de invitación generado y enviado por correo electrónico correctamente.',
                    'warningMessage' => null,
                    'createdCode' => $codeDisplay,
                    'createdInviteUrl' => $inviteUrl,
                ]);
            } else {
                $this->audit->log($userId, 'invitation_email_failed', 'invitation', (string) $invId, [
                    'channel' => 'email',
                ], $request->ip());

                $this->session->setFlash('invitations_flash', [
                    'errors' => [],
                    'successMessage' => null,
                    'warningMessage' => 'Código generado correctamente, pero no se ha podido enviar el correo electrónico en este momento. Puedes compartir el enlace o el QR directamente desde aquí.',
                    'createdCode' => $codeDisplay,
                    'createdInviteUrl' => $inviteUrl,
                ]);
            }

            return Response::redirect('/invitations');
        }

        $this->session->setFlash('invitations_flash', [
            'errors' => [],
            'successMessage' => 'Código de invitación generado correctamente.',
            'warningMessage' => null,
            'createdCode' => $codeDisplay,
            'createdInviteUrl' => $inviteUrl,
        ]);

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
            'createdCode' => null,
            'createdInviteUrl' => null,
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
