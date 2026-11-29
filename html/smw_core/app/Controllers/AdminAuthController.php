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
use SMW\Services\AdminNotificationService;
use SMW\Services\RateLimiter;

final class AdminAuthController
{
    private const ADMIN_HEADERS = [
        'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        'Pragma' => 'no-cache',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AdminAuthService $adminAuth,
        private readonly RateLimiter $rateLimiter,
        private readonly SessionManager $sessionManager,
        private readonly ?AdminNotificationService $adminNotifications = null
    ) {
    }

    public function showSetup(Request $request): Response
    {
        if ($this->adminAuth->currentAdmin() !== null) {
            return $this->adminRedirect('/merengue/users');
        }

        if (!$this->adminAuth->isBootstrapEnabled()) {
            return $this->renderAdmin(
                'admin/error',
                'Configuración inicial no disponible',
                [
                    'statusCode' => 404,
                    'title' => 'Configuración inicial cerrada',
                    'message' => 'El alta inicial del administrador no está disponible o ya se ha completado.',
                    'showLoginLink' => $this->adminAuth->hasAnyAdmin(),
                ],
                404
            );
        }

        return $this->renderAdmin('admin/setup', 'Activación inicial de Merengue', [
            'errors' => [],
            'old' => [
                'display_name' => '',
                'email' => $this->adminAuth->bootstrapEmailRestriction(),
            ],
            'restrictedEmail' => $this->adminAuth->bootstrapEmailRestriction(),
        ]);
    }

    public function setup(Request $request): Response
    {
        if ($this->adminAuth->currentAdmin() !== null) {
            return $this->adminRedirect('/merengue/users');
        }

        if (!$this->adminAuth->isBootstrapEnabled()) {
            return $this->renderAdmin(
                'admin/error',
                'Configuración inicial cerrada',
                [
                    'statusCode' => 403,
                    'title' => 'Configuración inicial cerrada',
                    'message' => 'El proceso inicial ya no está habilitado.',
                    'showLoginLink' => $this->adminAuth->hasAnyAdmin(),
                ],
                403
            );
        }

        $old = [
            'display_name' => $request->postString('display_name'),
            'email' => $request->postString('email'),
        ];
        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');

        if (!$this->csrf->verify($request->postString($csrfKey))) {
            return $this->renderAdmin('admin/setup', 'Activación inicial de Merengue', [
                'errors' => ['La sesión del formulario ha caducado. Recarga la página e inténtalo de nuevo.'],
                'old' => $old,
                'restrictedEmail' => $this->adminAuth->bootstrapEmailRestriction(),
            ], 419);
        }

        $ip = $request->ip();
        $rl = $this->rateLimiter->checkAndHit('admin_setup', $ip);
        if (!$rl['allowed']) {
            return $this->renderAdmin('admin/setup', 'Activación inicial de Merengue', [
                'errors' => ["Demasiados intentos de configuración inicial. Espera {$rl['retry_after']} segundos."],
                'old' => $old,
                'restrictedEmail' => $this->adminAuth->bootstrapEmailRestriction(),
            ], 429);
        }

        $res = $this->adminAuth->completeBootstrap(
            $request->postString('bootstrap_token'),
            $old['display_name'],
            $old['email'],
            $request->postString('password'),
            $request->postString('password_confirmation'),
            $ip
        );

        if (!$res['ok']) {
            return $this->renderAdmin('admin/setup', 'Activación inicial de Merengue', [
                'errors' => $res['errors'] ?? ['No se pudo completar la activación inicial.'],
                'old' => $old,
                'restrictedEmail' => $this->adminAuth->bootstrapEmailRestriction(),
            ], 422);
        }

        $this->sessionManager->setFlash(
            'admin_notice',
            'Administrador inicial creado correctamente. El proceso de setup queda cerrado; inicia sesión con tus credenciales y vacía admin.bootstrap_token en config.local.php.'
        );

        return $this->adminRedirect('/merengue/login');
    }

    public function showLogin(Request $request): Response
    {
        if ($this->adminAuth->currentAdmin() !== null) {
            return $this->adminRedirect('/merengue/users');
        }

        $notice = $this->sessionManager->pullFlash('admin_notice');
        $schemaReady = $this->adminAuth->isSchemaReady();
        $hasAdmin = $schemaReady && $this->adminAuth->hasAnyAdmin();
        $bootstrapEnabled = $schemaReady && !$hasAdmin && $this->adminAuth->isBootstrapEnabled();

        return $this->renderAdmin('admin/login', 'Acceso a Merengue', [
            'errors' => [],
            'email' => '',
            'notice' => is_string($notice) ? $notice : null,
            'schemaReady' => $schemaReady,
            'hasAdmin' => $hasAdmin,
            'bootstrapEnabled' => $bootstrapEnabled,
        ]);
    }

    public function login(Request $request): Response
    {
        if ($this->adminAuth->currentAdmin() !== null) {
            return $this->adminRedirect('/merengue/users');
        }

        $email = $request->postString('email');
        $password = $request->postString('password');
        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');

        $schemaReady = $this->adminAuth->isSchemaReady();
        $hasAdmin = $schemaReady && $this->adminAuth->hasAnyAdmin();
        $bootstrapEnabled = $schemaReady && !$hasAdmin && $this->adminAuth->isBootstrapEnabled();

        if (!$this->csrf->verify($request->postString($csrfKey))) {
            return $this->renderAdmin('admin/login', 'Acceso a Merengue', [
                'errors' => ['La sesión del formulario ha caducado. Vuelve a intentarlo.'],
                'email' => $email,
                'notice' => null,
                'schemaReady' => $schemaReady,
                'hasAdmin' => $hasAdmin,
                'bootstrapEnabled' => $bootstrapEnabled,
            ], 419);
        }

        $ip = $request->ip();
        $rl = $this->rateLimiter->checkAndHit('admin_login', $ip . '|' . mb_strtolower(trim($email), 'UTF-8'));
        if (!$rl['allowed']) {
            $this->adminNotifications?->notifyAdminLoginBlocked(
                AdminAuthService::normalizeEmail($email),
                $ip,
                (int) ($rl['retry_after'] ?? 60)
            );
            return $this->renderAdmin('admin/login', 'Acceso a Merengue', [
                'errors' => ["Demasiados intentos fallidos. Espera {$rl['retry_after']} segundos antes de intentarlo de nuevo."],
                'email' => $email,
                'notice' => null,
                'schemaReady' => $schemaReady,
                'hasAdmin' => $hasAdmin,
                'bootstrapEnabled' => $bootstrapEnabled,
            ], 429);
        }

        $res = $this->adminAuth->login($email, $password, $ip);
        if (!$res['ok']) {
            return $this->renderAdmin('admin/login', 'Acceso a Merengue', [
                'errors' => [(string) ($res['error'] ?? 'No se ha podido iniciar sesión.')],
                'email' => $email,
                'notice' => null,
                'schemaReady' => $schemaReady,
                'hasAdmin' => $hasAdmin,
                'bootstrapEnabled' => $bootstrapEnabled,
            ], 401);
        }

        return $this->adminRedirect('/merengue/users');
    }

    public function logout(Request $request): Response
    {
        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');
        if ($this->csrf->verify($request->postString($csrfKey))) {
            $this->adminAuth->logout($request->ip());
            $this->sessionManager->setFlash('admin_notice', 'Sesión de administración cerrada correctamente.');
        }

        return $this->adminRedirect('/merengue/login');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderAdmin(string $template, string $title, array $data, int $status = 200): Response
    {
        $currentAdmin = $this->adminAuth->currentAdmin();
        $unreadAdminNotificationsCount = ($currentAdmin !== null && $this->adminNotifications !== null)
            ? $this->adminNotifications->unreadCount((int) $currentAdmin['id'])
            : 0;

        $html = $this->view->render($template, array_merge($data, [
            'pageTitle' => $title . ' — Merengue Admin · ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentAdmin' => $currentAdmin,
            'csrfField' => $this->csrf->field(),
            'csrfToken' => $this->csrf->token(),
            'activeNav' => '',
            'loadGraphs' => false,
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
