<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Services\AdminNotificationService;
use SMW\Services\AuthService;
use SMW\Services\InvitationService;
use SMW\Services\RateLimiter;
use Throwable;

final class AuthController
{
    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AuthService $auth,
        private readonly RateLimiter $rateLimiter,
        private readonly InvitationService $invitations,
        private readonly ?AdminNotificationService $adminNotifications = null
    ) {
    }

    public function showRegister(Request $request): Response
    {
        return $this->renderRegisterFromRawCode($request, $request->queryString('invite', ''), false);
    }

    /**
     * @param array<string, string> $params
     */
    public function showRegisterFromInvite(Request $request, array $params): Response
    {
        $rawCode = (string) ($params['code'] ?? '');
        return $this->renderRegisterFromRawCode($request, $rawCode, true);
    }

    private function renderRegisterFromRawCode(Request $request, string $rawCode, bool $isInviteRoute): Response
    {
        if ($this->auth->currentUser() !== null) {
            return Response::redirect('/worlds/tenerife');
        }

        $normalizedCode = InvitationService::normalizeCode($rawCode);
        $invitePreview = null;

        if ($normalizedCode !== '') {
            $previewAllowed = true;
            try {
                $rl = $this->rateLimiter->checkAndHit('invitation_preview', $request->ip(), [
                    'max_hits' => 30,
                    'window_seconds' => 600,
                    'block_seconds' => 600,
                ]);
                $previewAllowed = (bool) ($rl['allowed'] ?? false);
            } catch (Throwable) {
                $previewAllowed = false;
            }

            if ($previewAllowed) {
                $invitePreview = $this->invitations->previewForRegistration($normalizedCode);
            }
        }

        $hasInviteContext = $isInviteRoute || $normalizedCode !== '';
        $headers = [];
        $ogMeta = [];

        if ($hasInviteContext) {
            $headers = [
                'X-Robots-Tag' => 'noindex, nofollow',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                'Referrer-Policy' => 'no-referrer',
            ];

            $baseUrl = rtrim((string) $this->config->get('app.url', 'https://www.super-marta-world.com'), '/');
            if ($baseUrl === '') {
                $baseUrl = 'https://www.super-marta-world.com';
            }
            $appName = (string) $this->config->get('app.name', 'Super Marta World');
            $isValidPreview = is_array($invitePreview)
                && ($invitePreview['state'] ?? '') === 'valid'
                && is_string($invitePreview['inviter_nickname'] ?? null)
                && $invitePreview['inviter_nickname'] !== '';

            $ogTitle = $isValidPreview
                ? '¡' . $invitePreview['inviter_nickname'] . ' te invita a ' . $appName . '!'
                : 'Invitación a ' . $appName;
            $ogUrl = $normalizedCode !== ''
                ? $this->invitations->buildInviteUrl($normalizedCode)
                : $baseUrl . '/register';

            $ogMeta = [
                'og:type' => 'website',
                'og:site_name' => $appName,
                'og:title' => $ogTitle,
                'og:description' => 'Únete a la aventura en Super Marta World. Entra con tu invitación y crea tu personaje en segundos.',
                'og:image' => $baseUrl . '/assets/icons/icon-512.png',
                'og:url' => $ogUrl,
            ];
        }

        $prefillCode = is_array($invitePreview) && !empty($invitePreview['code_display'])
            ? (string) $invitePreview['code_display']
            : $normalizedCode;

        return $this->renderAuth('auth/register', 'Registro de jugador', [
            'errors' => [],
            'old' => ['nickname' => '', 'email' => '', 'invitation_code' => $prefillCode],
            'mailConfigured' => (bool) $this->config->get('mail.configured', false),
            'invitePreview' => $invitePreview,
            'ogMeta' => $ogMeta,
        ], 200, $headers);
    }

    public function register(Request $request): Response
    {
        if ($this->auth->currentUser() !== null) {
            return Response::redirect('/worlds/tenerife');
        }

        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderAuth('auth/register', 'Registro de jugador', [
                'errors' => ['La sesión del formulario ha caducado. Vuelve a intentarlo.'],
                'old' => [
                    'nickname' => $request->postString('nickname'),
                    'email' => $request->postString('email'),
                    'invitation_code' => $request->postString('invitation_code'),
                ],
                'mailConfigured' => (bool) $this->config->get('mail.configured', false),
            ], 419);
        }

        $ip = $request->ip();
        $rl = $this->rateLimiter->checkAndHit('register', $ip);
        if (!$rl['allowed']) {
            $this->adminNotifications?->notifyLoginOrRegisterRateLimited('register', $ip, (int) ($rl['retry_after'] ?? 60));
            return $this->renderAuth('auth/register', 'Registro de jugador', [
                'errors' => ["Has realizado demasiados intentos de registro. Espera {$rl['retry_after']} segundos."],
                'old' => [
                    'nickname' => $request->postString('nickname'),
                    'email' => $request->postString('email'),
                    'invitation_code' => $request->postString('invitation_code'),
                ],
                'mailConfigured' => (bool) $this->config->get('mail.configured', false),
            ], 429);
        }

        $old = [
            'nickname' => $request->postString('nickname'),
            'email' => $request->postString('email'),
            'invitation_code' => $request->postString('invitation_code'),
        ];

        $result = $this->auth->register([
            'nickname' => $old['nickname'],
            'email' => $old['email'],
            'password' => $request->postString('password'),
            'password_confirmation' => $request->postString('password_confirmation'),
            'invitation_code' => $old['invitation_code'],
        ], $ip);

        if (!$result['ok']) {
            return $this->renderAuth('auth/register', 'Registro de jugador', [
                'errors' => $result['errors'] ?? ['No se pudo completar el registro.'],
                'old' => $old,
                'mailConfigured' => (bool) $this->config->get('mail.configured', false),
            ], 422);
        }

        $mailSent = (bool) ($result['mail_sent'] ?? false);
        $cooldownSeconds = 0;
        if ($mailSent) {
            $cooldownSeconds = $this->mailCooldownDuration('verify_resend');
            $this->setMailCooldown('verify_resend', $cooldownSeconds);
        }

        return $this->renderAuth('auth/verification_sent', 'Verifica tu correo electrónico', [
            'registeredUser' => $result['user'] ?? [],
            'mailSent' => $mailSent,
            'mailConfigured' => (bool) $this->config->get('mail.configured', false),
            'resendMessage' => null,
            'cooldownSeconds' => $cooldownSeconds,
        ]);
    }

    public function verifyEmail(Request $request): Response
    {
        $token = $request->queryString('token');
        $result = $this->auth->verifyEmailToken($token, $request->ip());

        return $this->renderAuth('auth/verify_result', 'Verificación de correo', [
            'verified' => $result['ok'],
            'message' => $result['message'],
        ], $result['ok'] ? 200 : 400);
    }

    public function showResendVerification(): Response
    {
        $flash = $this->pullMailFlash('verify_resend');
        $cooldown = $this->remainingMailCooldown('verify_resend');
        $message = is_string($flash['message'] ?? null) ? $flash['message'] : null;
        $sent = !empty($flash['sent']);
        $email = is_string($flash['email'] ?? null) ? $flash['email'] : '';

        if ($message === null && $cooldown > 0) {
            $formatted = $this->formatCooldownDuration($cooldown);
            $message = "Ya hemos procesado un envío reciente. Espera {$formatted} antes de volver a intentarlo.";
        }

        return $this->renderAuth('auth/resend_verification', 'Reenviar enlace de verificación', [
            'message' => $message,
            'sent' => $sent,
            'cooldownSeconds' => $cooldown,
            'email' => $email,
            'mailConfigured' => (bool) $this->config->get('mail.configured', false),
        ]);
    }

    public function resendVerification(Request $request): Response
    {
        $email = $request->postString('email');
        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderAuth('auth/resend_verification', 'Reenviar enlace de verificación', [
                'message' => 'La sesión del formulario ha caducado. Vuelve a intentarlo.',
                'sent' => false,
                'cooldownSeconds' => $this->remainingMailCooldown('verify_resend'),
                'email' => $email,
                'mailConfigured' => (bool) $this->config->get('mail.configured', false),
            ], 419);
        }

        $sessionCooldown = $this->remainingMailCooldown('verify_resend');
        if ($sessionCooldown > 0) {
            $formatted = $this->formatCooldownDuration($sessionCooldown);
            $this->setMailFlash('verify_resend', [
                'message' => "Ya se ha enviado un correo recientemente. Espera {$formatted} antes de solicitar otro.",
                'sent' => false,
                'email' => $email,
            ]);
            return Response::redirect('/verify-email/resend');
        }

        $ip = $request->ip();
        $rlCooldown = $this->rateLimiter->checkAndHit('verify_resend_cooldown', $ip . '|' . mb_strtolower(trim($email)));
        if (!$rlCooldown['allowed']) {
            $retryAfter = max(1, (int) $rlCooldown['retry_after']);
            $this->setMailCooldown('verify_resend', $retryAfter);
            $formatted = $this->formatCooldownDuration($retryAfter);
            $this->setMailFlash('verify_resend', [
                'message' => "Ya se ha enviado un correo recientemente. Espera {$formatted} antes de solicitar otro.",
                'sent' => false,
                'email' => $email,
            ]);
            return Response::redirect('/verify-email/resend');
        }

        $rl = $this->rateLimiter->checkAndHit('verify_resend', $ip . '|' . mb_strtolower(trim($email)));
        if (!$rl['allowed']) {
            $retryAfter = max(1, (int) $rl['retry_after']);
            $this->setMailCooldown('verify_resend', $retryAfter);
            $formatted = $this->formatCooldownDuration($retryAfter);
            $this->setMailFlash('verify_resend', [
                'message' => "Has solicitado demasiados reenvíos. Inténtalo de nuevo en {$formatted}.",
                'sent' => false,
                'email' => $email,
            ]);
            return Response::redirect('/verify-email/resend');
        }

        $this->auth->resendVerification($email, $ip);
        $cooldownDuration = $this->mailCooldownDuration('verify_resend');
        $this->setMailCooldown('verify_resend', $cooldownDuration);
        $formatted = $this->formatCooldownDuration($cooldownDuration);

        $this->setMailFlash('verify_resend', [
            'message' => "¡Correo enviado! Si existe una cuenta pendiente de verificación asociada a esa dirección, revisa tu bandeja de entrada y correo no deseado. Podrás solicitar otro envío en {$formatted}.",
            'sent' => true,
            'email' => $email,
        ]);

        return Response::redirect('/verify-email/resend');
    }

    public function showLogin(Request $request): Response
    {
        if ($this->auth->currentUser() !== null) {
            return Response::redirect('/worlds/tenerife');
        }

        return $this->renderAuth('auth/login', 'Iniciar sesión', [
            'errors' => [],
            'email' => '',
            'requiresVerification' => false,
            'registeredNotice' => $request->query('registered') === '1',
        ]);
    }

    public function login(Request $request): Response
    {
        if ($this->auth->currentUser() !== null) {
            return Response::redirect('/worlds/tenerife');
        }

        $email = $request->postString('email');
        $password = $request->postString('password');

        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderAuth('auth/login', 'Iniciar sesión', [
                'errors' => ['La sesión del formulario ha caducado. Vuelve a intentarlo.'],
                'email' => $email,
                'requiresVerification' => false,
                'registeredNotice' => false,
            ], 419);
        }

        $ip = $request->ip();
        $rl = $this->rateLimiter->checkAndHit('login', $ip . '|' . mb_strtolower(trim($email)));
        if (!$rl['allowed']) {
            $this->adminNotifications?->notifyLoginOrRegisterRateLimited('login', $ip, (int) ($rl['retry_after'] ?? 60));
            return $this->renderAuth('auth/login', 'Iniciar sesión', [
                'errors' => ["Demasiados intentos fallidos. Espera {$rl['retry_after']} segundos antes de intentarlo de nuevo."],
                'email' => $email,
                'requiresVerification' => false,
                'registeredNotice' => false,
            ], 429);
        }

        $result = $this->auth->login($email, $password, $ip);
        if (!$result['ok']) {
            return $this->renderAuth('auth/login', 'Iniciar sesión', [
                'errors' => [(string) ($result['error'] ?? 'No se ha podido iniciar sesión.')],
                'email' => $email,
                'requiresVerification' => (bool) ($result['requires_verification'] ?? false),
                'registeredNotice' => false,
            ], 401);
        }

        return Response::redirect('/worlds/tenerife');
    }

    public function logout(Request $request): Response
    {
        if ($this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            $this->auth->logout($request->ip());
        }
        return Response::redirect('/login');
    }

    public function refreshToken(Request $request): Response
    {
        $payload = $request->json();
        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');
        $headerToken = $request->header('X-CSRF-Token');
        $submittedToken = (is_string($headerToken) && $headerToken !== '')
            ? $headerToken
            : (is_string($payload[$csrfKey] ?? null) ? (string) $payload[$csrfKey] : $request->postString($csrfKey));

        if (!$this->csrf->verify($submittedToken)) {
            return Response::json([
                'success' => false,
                'data' => null,
                'error' => [
                    'code' => 'CSRF_INVALID',
                    'message' => 'Token de seguridad CSRF caducado. Recarga la página.',
                ],
            ], 419);
        }

        $ip = $request->ip();
        $rl = $this->rateLimiter->checkAndHit('auth_refresh', $ip);
        if (!$rl['allowed']) {
            return Response::json([
                'success' => false,
                'data' => null,
                'error' => [
                    'code' => 'RATE_LIMITED',
                    'message' => "Demasiadas solicitudes de renovación. Espera {$rl['retry_after']} segundos.",
                ],
            ], 429);
        }

        $res = $this->auth->refreshSessionTokens($ip);
        if (!$res['ok']) {
            return Response::json([
                'success' => false,
                'data' => null,
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Tu sesión persistente ha caducado o no es válida. Inicia sesión de nuevo.',
                ],
            ], 401);
        }

        return Response::json([
            'success' => true,
            'data' => [
                'authenticated' => true,
                'access_token_ttl' => $res['access_token_ttl'],
                'refresh_token_ttl' => $res['refresh_token_ttl'],
                'csrf_token' => $this->csrf->token(),
            ],
            'error' => null,
        ], 200);
    }

    public function showForgotPassword(): Response
    {
        $flash = $this->pullMailFlash('password_forgot');
        $cooldown = $this->remainingMailCooldown('password_forgot');
        $message = is_string($flash['message'] ?? null) ? $flash['message'] : null;
        $sent = !empty($flash['sent']);
        $email = is_string($flash['email'] ?? null) ? $flash['email'] : '';

        if ($message === null && $cooldown > 0) {
            $formatted = $this->formatCooldownDuration($cooldown);
            $message = "Ya hemos procesado una solicitud reciente. Espera {$formatted} antes de volver a intentarlo.";
        }

        return $this->renderAuth('auth/forgot_password', 'Recuperar contraseña', [
            'message' => $message,
            'sent' => $sent,
            'cooldownSeconds' => $cooldown,
            'email' => $email,
        ]);
    }

    public function forgotPassword(Request $request): Response
    {
        $email = $request->postString('email');
        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderAuth('auth/forgot_password', 'Recuperar contraseña', [
                'message' => 'La sesión del formulario ha caducado. Vuelve a intentarlo.',
                'sent' => false,
                'cooldownSeconds' => $this->remainingMailCooldown('password_forgot'),
                'email' => $email,
            ], 419);
        }

        $sessionCooldown = $this->remainingMailCooldown('password_forgot');
        if ($sessionCooldown > 0) {
            $formatted = $this->formatCooldownDuration($sessionCooldown);
            $this->setMailFlash('password_forgot', [
                'message' => "Ya se ha enviado un correo de recuperación recientemente. Espera {$formatted} antes de solicitar otro.",
                'sent' => false,
                'email' => $email,
            ]);
            return Response::redirect('/password/forgot');
        }

        $ip = $request->ip();
        $rlCooldown = $this->rateLimiter->checkAndHit('password_forgot_cooldown', $ip . '|' . mb_strtolower(trim($email)));
        if (!$rlCooldown['allowed']) {
            $retryAfter = max(1, (int) $rlCooldown['retry_after']);
            $this->setMailCooldown('password_forgot', $retryAfter);
            $formatted = $this->formatCooldownDuration($retryAfter);
            $this->setMailFlash('password_forgot', [
                'message' => "Ya se ha enviado un correo de recuperación recientemente. Espera {$formatted} antes de solicitar otro.",
                'sent' => false,
                'email' => $email,
            ]);
            return Response::redirect('/password/forgot');
        }

        $rl = $this->rateLimiter->checkAndHit('password_forgot', $ip . '|' . mb_strtolower(trim($email)));
        if (!$rl['allowed']) {
            $retryAfter = max(1, (int) $rl['retry_after']);
            $this->setMailCooldown('password_forgot', $retryAfter);
            $formatted = $this->formatCooldownDuration($retryAfter);
            $this->setMailFlash('password_forgot', [
                'message' => "Has realizado demasiadas solicitudes. Espera {$formatted}.",
                'sent' => false,
                'email' => $email,
            ]);
            return Response::redirect('/password/forgot');
        }

        $this->auth->requestPasswordReset($email, $ip);
        $cooldownDuration = $this->mailCooldownDuration('password_forgot');
        $this->setMailCooldown('password_forgot', $cooldownDuration);
        $formatted = $this->formatCooldownDuration($cooldownDuration);

        $this->setMailFlash('password_forgot', [
            'message' => "¡Correo enviado! Si esa dirección está asociada a una cuenta registrada, recibirás un enlace de recuperación en unos instantes. Podrás solicitar otro envío en {$formatted}.",
            'sent' => true,
            'email' => $email,
        ]);

        return Response::redirect('/password/forgot');
    }

    public function showResetPassword(Request $request): Response
    {
        $token = $request->queryString('token');
        return $this->renderAuth('auth/reset_password', 'Restablecer contraseña', [
            'token' => $token,
            'errors' => [],
            'completed' => false,
        ]);
    }

    public function resetPassword(Request $request): Response
    {
        $token = $request->postString('token');
        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderAuth('auth/reset_password', 'Restablecer contraseña', [
                'token' => $token,
                'errors' => ['La sesión del formulario ha caducado. Vuelve a intentarlo.'],
                'completed' => false,
            ], 419);
        }

        $res = $this->auth->resetPassword(
            $token,
            $request->postString('password'),
            $request->postString('password_confirmation'),
            $request->ip()
        );

        if (!$res['ok']) {
            return $this->renderAuth('auth/reset_password', 'Restablecer contraseña', [
                'token' => $token,
                'errors' => $res['errors'] ?? ['No se ha podido restablecer la contraseña.'],
                'completed' => false,
            ], 422);
        }

        return $this->renderAuth('auth/reset_password', 'Restablecer contraseña', [
            'token' => '',
            'errors' => [],
            'completed' => true,
        ]);
    }

    private function mailCooldownDuration(string $key): int
    {
        $configured = (int) $this->config->get("rate_limits.{$key}_cooldown.block_seconds", 120);
        return max(10, $configured > 0 ? $configured : 120);
    }

    private function formatCooldownDuration(int $seconds): string
    {
        $safe = max(0, $seconds);
        return sprintf('%02d:%02d', intdiv($safe, 60), $safe % 60);
    }

    private function setMailCooldown(string $key, int $seconds): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        if (!isset($_SESSION['_smw_mail_cooldown']) || !is_array($_SESSION['_smw_mail_cooldown'])) {
            $_SESSION['_smw_mail_cooldown'] = [];
        }
        $_SESSION['_smw_mail_cooldown'][$key] = time() + max(1, $seconds);
    }

    private function remainingMailCooldown(string $key): int
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return 0;
        }
        $until = (int) ($_SESSION['_smw_mail_cooldown'][$key] ?? 0);
        return max(0, $until - time());
    }

    /**
     * @param array{message: string, sent: bool, email: string} $payload
     */
    private function setMailFlash(string $key, array $payload): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        if (!isset($_SESSION['_smw_flash']) || !is_array($_SESSION['_smw_flash'])) {
            $_SESSION['_smw_flash'] = [];
        }
        $_SESSION['_smw_flash']['auth_mail_' . $key] = $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function pullMailFlash(string $key): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return [];
        }
        if (!isset($_SESSION['_smw_flash']) || !is_array($_SESSION['_smw_flash'])) {
            return [];
        }
        $flashKey = 'auth_mail_' . $key;
        if (!array_key_exists($flashKey, $_SESSION['_smw_flash'])) {
            return [];
        }
        $value = $_SESSION['_smw_flash'][$flashKey];
        unset($_SESSION['_smw_flash'][$flashKey]);
        return is_array($value) ? $value : [];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    private function renderAuth(string $template, string $title, array $data, int $status = 200, array $headers = []): Response
    {
        $html = $this->view->render($template, array_merge($data, [
            'pageTitle' => $title . ' — ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'csrfField' => $this->csrf->field(),
            'currentUser' => $this->auth->currentUser(),
            'unreadNotifications' => 0,
        ]));

        return Response::html($html, $status, $headers);
    }
}
