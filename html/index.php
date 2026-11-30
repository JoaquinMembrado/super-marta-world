<?php
declare(strict_types=1);

use SMW\Controllers\AdminAuthController;
use SMW\Controllers\AdminConnectionsController;
use SMW\Controllers\AdminInvitationsController;
use SMW\Controllers\AdminLevelsController;
use SMW\Controllers\AdminNotificationController;
use SMW\Controllers\AdminSuggestionsController;
use SMW\Controllers\AdminUsersController;
use SMW\Controllers\AuthController;
use SMW\Controllers\FriendshipController;
use SMW\Controllers\GameApiController;
use SMW\Controllers\GameSandboxController;
use SMW\Controllers\HealthController;
use SMW\Controllers\HomeController;
use SMW\Controllers\InvitationController;
use SMW\Controllers\NotificationController;
use SMW\Controllers\ProfileController;
use SMW\Controllers\SuggestionController;
use SMW\Controllers\TelemetryApiController;
use SMW\Controllers\WorldController;
use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Core\ErrorHandler;
use SMW\Core\Logger;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\Router;
use SMW\Core\View;
use SMW\Security\AuthTokenService;
use SMW\Security\Csrf;
use SMW\Security\PasswordHasher;
use SMW\Security\SecurityHeaders;
use SMW\Security\SessionManager;
use SMW\Services\AdminAccountModerationService;
use SMW\Services\AdminAnalyticsService;
use SMW\Services\AdminAuthService;
use SMW\Services\AdminInvitationService;
use SMW\Services\AdminLevelUnlockService;
use SMW\Services\AdminNotificationService;
use SMW\Services\AdminUserManagementService;
use SMW\Services\AdminWebPushClient;
use SMW\Services\AuditLogger;
use SMW\Services\AuthService;
use SMW\Services\ConnectionTelemetryService;
use SMW\Services\DeviceDetector;
use SMW\Services\GameChallengeRegistry;
use SMW\Services\GameSessionService;
use SMW\Services\InvitationService;
use SMW\Services\Mailer;
use SMW\Services\NotificationService;
use SMW\Services\PlayerIdGenerator;
use SMW\Services\ProfileService;
use SMW\Services\RateLimiter;
use SMW\Services\SocialService;
use SMW\Services\SuggestionService;
use SMW\Services\WorldService;

$projectRoot = __DIR__ . '/smw_core';

if (!is_file($projectRoot . '/config/config.example.php') || !is_dir($projectRoot . '/app')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('No se ha localizado el núcleo de Super Marta World (smw_core).');
}

spl_autoload_register(static function (string $class) use ($projectRoot): void {
    $prefix = 'SMW\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relativeClass = substr($class, strlen($prefix));
    $file = $projectRoot . '/app/' . str_replace('\\', '/', $relativeClass) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$config = Config::load($projectRoot . '/config');

$timezone = (string) $config->get('app.timezone', 'Europe/Madrid');
if ($timezone !== '') {
    @date_default_timezone_set($timezone);
}

$logger = new Logger($config);
$errorHandler = new ErrorHandler($config, $logger);
$errorHandler->register();

/** @var array<int, string> $trustedProxies */
$trustedProxies = (array) $config->get('security.trusted_proxies', []);
$request = Request::fromGlobals($trustedProxies);
$isHttps = $request->isHttps();

if ((bool) $config->get('security.force_https', true) && !$isHttps && $config->isProduction()) {
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'www.super-marta-world.com');
    $cleanHost = preg_replace('/[^a-zA-Z0-9.-]/', '', $host) ?: 'www.super-marta-world.com';
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    header('Location: https://' . $cleanHost . $uri, true, 301);
    exit;
}

$securityHeaders = new SecurityHeaders($config);
$securityHeaders->apply($isHttps);

$sessionManager = new SessionManager($config);
$sessionManager->start($isHttps);

$csrf = new Csrf($config);
$database = new Database($config, $logger);
$view = new View((string) $config->get('paths.views', $projectRoot . '/views'), $config);

$healthController = new HealthController($config, $database);

$passwordHasher = new PasswordHasher();
$playerIdGenerator = new PlayerIdGenerator();
$rateLimiter = new RateLimiter($database, $config);
$auditLogger = new AuditLogger($database, $logger);
$mailer = new Mailer($config, $logger);
$adminWebPushClient = new AdminWebPushClient($config, $logger);
$adminNotificationService = new AdminNotificationService($database, $config, $adminWebPushClient, $mailer, $auditLogger, $logger);
$notificationService = new NotificationService($database);
$invitationService = new InvitationService($database, $config, $notificationService, $auditLogger);
$deviceDetector = new DeviceDetector();
$connectionTelemetryService = new ConnectionTelemetryService($database, $config, $deviceDetector, $logger, $auditLogger);
$authTokenService = new AuthTokenService($database, $config, $auditLogger, $logger);
$authService = new AuthService($database, $config, $passwordHasher, $playerIdGenerator, $invitationService, $mailer, $sessionManager, $auditLogger, $authTokenService, $adminNotificationService, $connectionTelemetryService);
$authService->setRequestContext($request);
$profileService = new ProfileService($database, $config, $auditLogger);
$socialService = new SocialService($database, $profileService, $notificationService, $auditLogger, $adminNotificationService);
$worldService = new WorldService($database, $config);
$challengeRegistry = new GameChallengeRegistry();
$gameSessionService = new GameSessionService($database, $worldService, $challengeRegistry, $notificationService, $auditLogger);
$adminAuthService = new AdminAuthService($database, $config, $passwordHasher, $sessionManager, $auditLogger, $adminNotificationService);
$adminAnalyticsService = new AdminAnalyticsService($database, $config, $profileService, $worldService);
$adminUserManagementService = new AdminUserManagementService($database, $profileService, $adminAnalyticsService, $auditLogger, $adminNotificationService);
$adminAccountModerationService = new AdminAccountModerationService($database, $authTokenService, $auditLogger, $config, $adminNotificationService, $connectionTelemetryService);
$adminInvitationService = new AdminInvitationService($database, $config, $invitationService, $auditLogger);
$adminLevelUnlockService = new AdminLevelUnlockService($database, $worldService, $notificationService, $auditLogger, $config);
$suggestionService = new SuggestionService($database, $config, $worldService, $notificationService, $auditLogger, $adminNotificationService);

$homeController = new HomeController($config, $view, $csrf, $authService, $notificationService);
$authController = new AuthController($config, $view, $csrf, $authService, $rateLimiter, $invitationService, $adminNotificationService);
$profileController = new ProfileController($config, $view, $csrf, $authService, $profileService, $socialService, $notificationService, $sessionManager, $worldService);
$invitationController = new InvitationController($config, $view, $csrf, $authService, $invitationService, $notificationService, $rateLimiter, $sessionManager, $mailer, $auditLogger);
$friendshipController = new FriendshipController($config, $view, $csrf, $authService, $socialService, $notificationService, $rateLimiter, $sessionManager);
$notificationController = new NotificationController($config, $view, $csrf, $authService, $notificationService, $sessionManager);
$suggestionController = new SuggestionController($config, $view, $csrf, $authService, $suggestionService, $notificationService, $rateLimiter, $sessionManager);
$worldController = new WorldController($config, $view, $csrf, $authService, $worldService, $notificationService);
$gameSandboxController = new GameSandboxController($config, $authService);
$gameApiController = new GameApiController($config, $csrf, $authService, $worldService, $gameSessionService, $rateLimiter);
$telemetryApiController = new TelemetryApiController($config, $csrf, $authService, $connectionTelemetryService, $rateLimiter);
$adminAuthController = new AdminAuthController($config, $view, $csrf, $adminAuthService, $rateLimiter, $sessionManager, $adminNotificationService);
$adminUsersController = new AdminUsersController($config, $view, $csrf, $adminAuthService, $adminAnalyticsService, $auditLogger, $adminUserManagementService, $rateLimiter, $sessionManager, $adminAccountModerationService, $suggestionService, $adminNotificationService, $adminLevelUnlockService);
$adminConnectionsController = new AdminConnectionsController($config, $view, $csrf, $adminAuthService, $adminAnalyticsService, $connectionTelemetryService, $auditLogger, $rateLimiter, $sessionManager, $suggestionService, $adminNotificationService);
$adminInvitationsController = new AdminInvitationsController($config, $view, $csrf, $adminAuthService, $adminInvitationService, $rateLimiter, $sessionManager, $suggestionService, $adminNotificationService);
$adminLevelsController = new AdminLevelsController($config, $view, $csrf, $adminAuthService, $adminLevelUnlockService, $auditLogger, $rateLimiter, $sessionManager, $suggestionService, $adminNotificationService);
$adminSuggestionsController = new AdminSuggestionsController($config, $view, $csrf, $adminAuthService, $suggestionService, $rateLimiter, $sessionManager, $adminNotificationService);
$adminNotificationController = new AdminNotificationController($config, $view, $csrf, $adminAuthService, $adminNotificationService, $rateLimiter, $sessionManager, $suggestionService);

$router = new Router();

// Rutas de Fase 1
$router->get('/', static fn (Request $req): Response => $homeController->index($req));
$router->get('/infra/salud', static fn (Request $req): Response => $healthController->check($req));

// Rutas de Fase 2: Autenticación, verificación y recuperación
$router->get('/invite/{code}', static fn (Request $req, array $params): Response => $authController->showRegisterFromInvite($req, $params));
$router->get('/register', static fn (Request $req): Response => $authController->showRegister($req));
$router->post('/register', static fn (Request $req): Response => $authController->register($req));
$router->get('/verify-email', static fn (Request $req): Response => $authController->verifyEmail($req));
$router->get('/verify-email/resend', static fn (): Response => $authController->showResendVerification());
$router->post('/verify-email/resend', static fn (Request $req): Response => $authController->resendVerification($req));
$router->get('/login', static fn (Request $req): Response => $authController->showLogin($req));
$router->post('/login', static fn (Request $req): Response => $authController->login($req));
$router->post('/logout', static fn (Request $req): Response => $authController->logout($req));
$router->get('/password/forgot', static fn (): Response => $authController->showForgotPassword());
$router->post('/password/forgot', static fn (Request $req): Response => $authController->forgotPassword($req));
$router->get('/password/reset', static fn (Request $req): Response => $authController->showResetPassword($req));
$router->post('/password/reset', static fn (Request $req): Response => $authController->resetPassword($req));

// Rutas de Fase 2: Perfil propio, cambio de contraseña y perfil público
$router->get('/profile', static fn (): Response => $profileController->showOwnProfile());
$router->get('/profile/edit', static fn (): Response => $profileController->showEdit());
$router->post('/profile/edit', static fn (Request $req): Response => $profileController->update($req));
$router->get('/profile/password', static fn (): Response => $profileController->showChangePassword());
$router->post('/profile/password', static fn (Request $req): Response => $profileController->changePassword($req));
$router->get('/players/{playerId}', static fn (Request $req, array $params): Response => $profileController->showPublic($params));

// Rutas de Fase 2: Invitaciones (simplificado: generar y compartir; la gestión/revocación vive en /merengue/invitations)
$router->get('/invitations', static fn (): Response => $invitationController->index());
$router->post('/invitations/create', static fn (Request $req): Response => $invitationController->create($req));
$router->post('/invitations/send-email', static fn (Request $req): Response => $invitationController->sendEmail($req));

// Rutas de Fase 2: Amistades y bloqueos
$router->get('/friends', static fn (): Response => $friendshipController->index());
$router->post('/friends/search', static fn (Request $req): Response => $friendshipController->search($req));
$router->post('/friends/request', static fn (Request $req): Response => $friendshipController->sendRequest($req));
$router->post('/friends/accept', static fn (Request $req): Response => $friendshipController->acceptRequest($req));
$router->post('/friends/reject', static fn (Request $req): Response => $friendshipController->rejectRequest($req));
$router->post('/friends/cancel', static fn (Request $req): Response => $friendshipController->cancelRequest($req));
$router->post('/friends/remove', static fn (Request $req): Response => $friendshipController->removeFriend($req));
$router->get('/blocks', static fn (): Response => $friendshipController->showBlocks());
$router->post('/blocks/add', static fn (Request $req): Response => $friendshipController->addBlock($req));
$router->post('/blocks/remove', static fn (Request $req): Response => $friendshipController->removeBlock($req));

// Rutas de Fase 2: Notificaciones internas
$router->get('/notifications', static fn (): Response => $notificationController->index());
$router->post('/notifications/read', static fn (Request $req): Response => $notificationController->markRead($req));

// Taller de Ideas (Buzón visual y guiado de sugerencias infantil)
$router->get('/ideas', static fn (Request $req): Response => $suggestionController->index($req));
$router->post('/ideas', static fn (Request $req): Response => $suggestionController->create($req));

// Rutas de Fase 3: Mundos, Mapa de Tenerife, Misiones y Minijuegos aislados
$router->get('/worlds', static fn (): Response => $worldController->index());
$router->get('/worlds/{worldSlug}', static fn (Request $req, array $params): Response => $worldController->showWorld($params));
$router->get('/worlds/{worldSlug}/missions/{missionSlug}', static fn (Request $req, array $params): Response => $worldController->showMission($params));
$router->get('/worlds/{worldSlug}/missions/{missionSlug}/play', static fn (Request $req, array $params): Response => $worldController->playMission($req, $params));
$router->get('/games/sandbox/{moduleSlug}/{phaseCode}', static fn (Request $req, array $params): Response => $gameSandboxController->serveModule($params));
$router->get('/games/sandbox/{moduleSlug}', static fn (Request $req, array $params): Response => $gameSandboxController->serveModule($params));

// API interna v1 (Sesión, Mundos y Sesiones de Minijuego)
$router->get('/api/v1/estado', static fn (): Response => $gameApiController->status());
$router->post('/api/v1/auth/refresh', static fn (Request $req): Response => $authController->refreshToken($req));
$router->get('/api/v1/worlds/{worldSlug}', static fn (Request $req, array $params): Response => $gameApiController->worldProgress($params));
$router->post('/api/v1/game-sessions/start', static fn (Request $req): Response => $gameApiController->startSession($req));
$router->post('/api/v1/game-sessions/heartbeat', static fn (Request $req): Response => $gameApiController->heartbeatSession($req));
$router->post('/api/v1/game-sessions/submit', static fn (Request $req): Response => $gameApiController->submitSession($req));
$router->post('/api/v1/telemetry/heartbeat', static fn (Request $req): Response => $telemetryApiController->heartbeat($req));

// Panel de Administración (/merengue): PWA independiente, autenticación aislada, analítica, ideas y alertas Push
$router->get('/merengue/manifest.webmanifest', static fn (): Response => $adminNotificationController->manifest());
$router->get('/merengue/sw.js', static fn (): Response => $adminNotificationController->serviceWorker());
$router->get('/merengue', static fn (Request $req): Response => $adminUsersController->index($req));
$router->get('/merengue/setup', static fn (Request $req): Response => $adminAuthController->showSetup($req));
$router->post('/merengue/setup', static fn (Request $req): Response => $adminAuthController->setup($req));
$router->get('/merengue/login', static fn (Request $req): Response => $adminAuthController->showLogin($req));
$router->post('/merengue/login', static fn (Request $req): Response => $adminAuthController->login($req));
$router->post('/merengue/logout', static fn (Request $req): Response => $adminAuthController->logout($req));
$router->get('/merengue/users', static fn (Request $req): Response => $adminUsersController->index($req));
$router->get('/merengue/users/{id}', static fn (Request $req, array $params): Response => $adminUsersController->show($req, $params));
$router->post('/merengue/users/{id}/suspend', static fn (Request $req, array $params): Response => $adminUsersController->suspend($req, $params));
$router->post('/merengue/users/{id}/unsuspend', static fn (Request $req, array $params): Response => $adminUsersController->unsuspend($req, $params));
$router->get('/merengue/users/{id}/delete', static fn (Request $req, array $params): Response => $adminUsersController->showDelete($req, $params));
$router->post('/merengue/users/{id}/delete', static fn (Request $req, array $params): Response => $adminUsersController->delete($req, $params));
$router->post('/merengue/users/{id}/levels/unlock', static fn (Request $req, array $params): Response => $adminLevelsController->unlockMission($req, $params));
$router->post('/merengue/users/{id}/levels/revoke', static fn (Request $req, array $params): Response => $adminLevelsController->revokeMission($req, $params));
$router->post('/merengue/users/{id}/levels/unlock-world', static fn (Request $req, array $params): Response => $adminLevelsController->unlockWorld($req, $params));
$router->post('/merengue/users/{id}/levels/revoke-world', static fn (Request $req, array $params): Response => $adminLevelsController->revokeWorld($req, $params));
$router->get('/merengue/levels', static fn (Request $req): Response => $adminLevelsController->index($req));
$router->post('/merengue/levels/bulk-unlock', static fn (Request $req): Response => $adminLevelsController->bulkUnlock($req));
$router->post('/merengue/levels/bulk-revoke', static fn (Request $req): Response => $adminLevelsController->bulkRevoke($req));
$router->get('/merengue/invitations', static fn (Request $req): Response => $adminInvitationsController->index($req));
$router->post('/merengue/invitations/{id}/revoke', static fn (Request $req, array $params): Response => $adminInvitationsController->revoke($req, $params));
$router->get('/merengue/connections', static fn (Request $req): Response => $adminConnectionsController->index($req));
$router->post('/merengue/connections/retention', static fn (Request $req): Response => $adminConnectionsController->runRetention($req));
$router->get('/merengue/api/users/{id}/invitation-graph', static fn (Request $req, array $params): Response => $adminUsersController->invitationGraph($req, $params));
$router->get('/merengue/api/users/{id}/friendship-graph', static fn (Request $req, array $params): Response => $adminUsersController->friendshipGraph($req, $params));
$router->get('/merengue/suggestions', static fn (Request $req): Response => $adminSuggestionsController->index($req));
$router->get('/merengue/suggestions/{id}', static fn (Request $req, array $params): Response => $adminSuggestionsController->show($req, $params));
$router->post('/merengue/suggestions/{id}/update', static fn (Request $req, array $params): Response => $adminSuggestionsController->update($req, $params));
$router->get('/merengue/notifications', static fn (Request $req): Response => $adminNotificationController->index($req));
$router->post('/merengue/notifications/read', static fn (Request $req): Response => $adminNotificationController->markRead($req));
$router->post('/merengue/notifications/preferences', static fn (Request $req): Response => $adminNotificationController->savePreferences($req));
$router->get('/merengue/api/notifications/unread-count', static fn (): Response => $adminNotificationController->unreadCountApi());
$router->post('/merengue/api/push/subscribe', static fn (Request $req): Response => $adminNotificationController->subscribePushApi($req));
$router->post('/merengue/api/push/unsubscribe', static fn (Request $req): Response => $adminNotificationController->unsubscribePushApi($req));
$router->post('/merengue/api/push/test', static fn (Request $req): Response => $adminNotificationController->testPushApi($req));

$response = $router->dispatch($request, static function (int $statusCode, string $path, array $params, array $allowedMethods) use ($view, $config, $authService, $adminAuthService, $csrf, $notificationService, $suggestionService, $adminNotificationService): Response {
    $headers = $statusCode === 405 && $allowedMethods !== []
        ? ['Allow' => implode(', ', $allowedMethods)]
        : [];

    if ($path === '/merengue' || str_starts_with($path, '/merengue/')) {
        $adminHeaders = array_merge($headers, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);

        if (str_starts_with($path, '/merengue/api/')) {
            if ($adminAuthService->currentAdmin() === null) {
                return Response::json([
                    'success' => false,
                    'data' => null,
                    'error' => [
                        'code' => 'UNAUTHENTICATED',
                        'message' => 'Acceso administrativo requerido.',
                    ],
                ], 401, $adminHeaders);
            }
            return Response::json([
                'success' => false,
                'data' => null,
                'error' => [
                    'code' => $statusCode === 405 ? 'METHOD_NOT_ALLOWED' : 'NOT_FOUND',
                    'message' => $statusCode === 405 ? 'Método HTTP no permitido.' : 'Endpoint administrativo no encontrado.',
                ],
            ], $statusCode, $adminHeaders);
        }

        $adminCurrent = $adminAuthService->currentAdmin();
        $adminTitle = $statusCode === 405 ? 'Método no permitido' : 'Página no encontrada (404)';
        $adminHtml = $view->render('admin/error', [
            'pageTitle' => $adminTitle . ' — Merengue Admin',
            'statusCode' => $statusCode,
            'title' => $adminTitle,
            'message' => $statusCode === 405
                ? 'Este método HTTP no está habilitado para la ruta solicitada.'
                : 'La ruta administrativa solicitada no existe.',
            'showLoginLink' => $adminCurrent === null,
            'currentAdmin' => $adminCurrent,
            'csrfField' => $csrf->field(),
            'csrfToken' => $csrf->token(),
            'activeNav' => '',
            'loadGraphs' => false,
            'pendingSuggestionsCount' => $adminCurrent !== null ? $suggestionService->countNewSuggestions() : 0,
            'unreadAdminNotificationsCount' => $adminCurrent !== null ? $adminNotificationService->unreadCount((int) ($adminCurrent['id'] ?? 0)) : 0,
        ], 'layouts/admin');

        return Response::html($adminHtml, $statusCode, $adminHeaders);
    }

    $title = $statusCode === 405 ? 'Método no permitido' : 'Mapa sin explorar (404)';
    $message = $statusCode === 405
        ? 'Este método HTTP no está habilitado para la ruta solicitada.'
        : 'La ruta que buscas no existe en este tramo del mapa.';

    $currentUser = $authService->currentUser();
    $unread = $currentUser !== null ? $notificationService->unreadCount((int) $currentUser['id']) : 0;

    $html = $view->render('pages/error', [
        'pageTitle' => $title . ' — ' . (string) $config->get('app.name', 'Super Marta World'),
        'statusCode' => $statusCode,
        'title' => $title,
        'publicMessage' => $message,
        'debugDetails' => $config->isDebug() ? "Ruta solicitada: {$path}" : null,
        'currentUser' => $currentUser,
        'csrfField' => $csrf->field(),
        'unreadNotifications' => $unread,
    ]);

    return Response::html($html, $statusCode, $headers);
});

$response->send();
