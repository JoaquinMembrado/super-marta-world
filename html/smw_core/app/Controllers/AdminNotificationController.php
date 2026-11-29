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
use SMW\Services\SuggestionService;

/**
 * Controlador de la bandeja de alertas administrativas (`/merengue/notifications`),
 * API Web Push (`/merengue/api/push/*`, `/merengue/api/notifications/unread-count`)
 * y activos PWA independientes (`/merengue/manifest.webmanifest` y `/merengue/sw.js`).
 */
final class AdminNotificationController
{
    private const ADMIN_HEADERS = [
        'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        'Pragma' => 'no-cache',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    private const ACTION_RATE_LIMIT = [
        'max_hits' => 60,
        'window_seconds' => 300,
        'block_seconds' => 300,
    ];

    private const SUBSCRIBE_RATE_LIMIT = [
        'max_hits' => 20,
        'window_seconds' => 600,
        'block_seconds' => 300,
    ];

    private const TEST_RATE_LIMIT = [
        'max_hits' => 5,
        'window_seconds' => 300,
        'block_seconds' => 300,
    ];

    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AdminAuthService $adminAuth,
        private readonly AdminNotificationService $adminNotifications,
        private readonly RateLimiter $rateLimiter,
        private readonly SessionManager $sessionManager,
        private readonly ?SuggestionService $suggestions = null
    ) {
    }

    /**
     * Manifest independiente de la PWA «Merengue Admin» (`GET /merengue/manifest.webmanifest`).
     * No exige sesión ni expone datos sensibles; servido vía front-controller sin crear carpeta `html/merengue/`.
     */
    public function manifest(): Response
    {
        $manifest = [
            'id' => '/merengue/',
            'name' => 'Merengue Admin · Super Marta World',
            'short_name' => 'Merengue',
            'description' => 'Panel de administración y alertas de Super Marta World.',
            'lang' => 'es',
            'dir' => 'ltr',
            'start_url' => '/merengue/users?source=pwa',
            'scope' => '/merengue/',
            'display' => 'standalone',
            'orientation' => 'any',
            'theme_color' => '#0f172a',
            'background_color' => '#0f172a',
            'icons' => [
                [
                    'src' => '/assets/icons/admin/icon-192.png',
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => '/assets/icons/admin/icon-512.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => '/assets/icons/admin/icon-maskable-192.png',
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'maskable',
                ],
                [
                    'src' => '/assets/icons/admin/icon-maskable-512.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'maskable',
                ],
            ],
        ];

        $json = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        return new Response(
            is_string($json) ? $json : '{}',
            200,
            [
                'Content-Type' => 'application/manifest+json; charset=UTF-8',
                'Cache-Control' => 'public, max-age=3600',
                'X-Robots-Tag' => 'noindex, nofollow',
            ]
        );
    }

    /**
     * Service Worker dedicado para `/merengue/` (`GET /merengue/sw.js`).
     * REGLA DE SEGURIDAD NO NEGOCIABLE: jamás cachea HTML, JSON ni rutas de `/merengue/*`.
     */
    public function serviceWorker(): Response
    {
        $js = <<<'JS'
/* Merengue Admin — Service Worker dedicado (/merengue/)
 * Seguridad estricta:
 * - NUNCA intercepta ni cachea respuestas HTML, JSON ni rutas de /merengue/*.
 * - Gestiona exclusivamente ciclo de vida PWA, recepción de Web Push y clic seguro en notificaciones.
 */
'use strict';

self.addEventListener('install', function () {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(self.clients.claim());
});

function sanitizeAdminUrl(rawUrl) {
    if (typeof rawUrl !== 'string') {
        return '/merengue/notifications';
    }
    var clean = rawUrl.trim();
    if (clean === '/merengue' || clean.indexOf('/merengue/') === 0) {
        if (clean.indexOf('//') === 0 || /[\r\n\0]/.test(clean)) {
            return '/merengue/notifications';
        }
        return clean;
    }
    return '/merengue/notifications';
}

self.addEventListener('push', function (event) {
    var data = {
        title: 'Merengue Admin',
        body: 'Tienes una nueva alerta en Super Marta World.',
        url: '/merengue/notifications',
        tag: 'merengue-alert',
        renotify: true,
        unread_count: null
    };

    if (event.data) {
        try {
            var parsed = event.data.json();
            if (parsed && typeof parsed === 'object') {
                if (typeof parsed.title === 'string' && parsed.title.trim() !== '') {
                    data.title = parsed.title.trim().slice(0, 120);
                }
                if (typeof parsed.body === 'string' && parsed.body.trim() !== '') {
                    data.body = parsed.body.trim().slice(0, 260);
                }
                if (typeof parsed.url === 'string') {
                    data.url = sanitizeAdminUrl(parsed.url);
                }
                if (typeof parsed.tag === 'string' && parsed.tag.trim() !== '') {
                    data.tag = parsed.tag.trim().slice(0, 80);
                }
                if (typeof parsed.renotify === 'boolean') {
                    data.renotify = parsed.renotify;
                }
                if (typeof parsed.unread_count === 'number' && isFinite(parsed.unread_count)) {
                    data.unread_count = Math.max(0, Math.floor(parsed.unread_count));
                }
            }
        } catch (e) {
            // Fallback seguro cuando el payload no es JSON válido
        }
    }

    var safeUrl = sanitizeAdminUrl(data.url);

    var tasks = [];

    tasks.push(
        self.registration.showNotification(data.title, {
            body: data.body,
            icon: '/assets/icons/admin/icon-192.png',
            badge: '/assets/icons/admin/badge-96.png',
            tag: data.tag,
            renotify: Boolean(data.renotify),
            data: { url: safeUrl }
        })
    );

    if (data.unread_count !== null && self.navigator) {
        if (data.unread_count > 0 && typeof self.navigator.setAppBadge === 'function') {
            tasks.push(Promise.resolve(self.navigator.setAppBadge(data.unread_count)).catch(function () {}));
        } else if (data.unread_count === 0 && typeof self.navigator.clearAppBadge === 'function') {
            tasks.push(Promise.resolve(self.navigator.clearAppBadge()).catch(function () {}));
        }
    }

    tasks.push(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clientList) {
            for (var i = 0; i < clientList.length; i++) {
                try {
                    var clientUrl = new URL(clientList[i].url);
                    if (
                        clientUrl.origin === self.location.origin &&
                        (clientUrl.pathname === '/merengue' || clientUrl.pathname.indexOf('/merengue/') === 0)
                    ) {
                        clientList[i].postMessage({
                            type: 'MERENGUE_PUSH_RECEIVED',
                            unread_count: data.unread_count
                        });
                    }
                } catch (err) {
                    // Ignorar cliente no válido
                }
            }
        }).catch(function () {})
    );

    event.waitUntil(Promise.all(tasks));
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();

    var rawTarget = event.notification && event.notification.data ? event.notification.data.url : '/merengue/notifications';
    var targetPath = sanitizeAdminUrl(rawTarget);
    var absoluteTarget = self.location.origin + targetPath;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clientList) {
            for (var i = 0; i < clientList.length; i++) {
                var client = clientList[i];
                try {
                    var clientUrl = new URL(client.url);
                    if (
                        clientUrl.origin === self.location.origin &&
                        (clientUrl.pathname === '/merengue' || clientUrl.pathname.indexOf('/merengue/') === 0)
                    ) {
                        if (typeof client.navigate === 'function') {
                            return client.navigate(absoluteTarget).then(function (navigatedClient) {
                                return navigatedClient && typeof navigatedClient.focus === 'function'
                                    ? navigatedClient.focus()
                                    : client.focus();
                            }).catch(function () {
                                return client.focus();
                            });
                        }
                        if (typeof client.focus === 'function') {
                            return client.focus();
                        }
                    }
                } catch (err) {
                    // Continuar con el siguiente cliente
                }
            }
            if (typeof self.clients.openWindow === 'function') {
                return self.clients.openWindow(absoluteTarget);
            }
            return undefined;
        })
    );
});
JS;

        return new Response(
            $js . "\n",
            200,
            [
                'Content-Type' => 'application/javascript; charset=UTF-8',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
                'Pragma' => 'no-cache',
                'Service-Worker-Allowed' => '/merengue/',
                'X-Robots-Tag' => 'noindex, nofollow',
            ]
        );
    }

    /**
     * Bandeja principal de alertas, gestión Push/PWA y preferencias (`GET /merengue/notifications`).
     */
    public function index(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $adminId = (int) $admin['id'];
        $adminFlash = $this->sessionManager->pullFlash('admin_flash');
        $schemaReady = $this->adminNotifications->isSchemaReady();

        $kpis = $this->adminNotifications->getKpis($adminId);
        $listing = $this->adminNotifications->listForAdmin($adminId, [
            'category' => $request->queryString('category', 'all'),
            'state' => $request->queryString('state', 'all'),
            'per_page' => $request->queryString('per_page', '25'),
            'page' => (int) $request->queryString('page', '1'),
        ]);
        $preferences = $this->adminNotifications->getPreferences($adminId);
        $devices = $this->adminNotifications->listSubscriptionsForAdmin($adminId);
        $pushDiagnostics = $this->adminNotifications->getPushDiagnostics();

        return $this->renderAdmin($admin, 'admin/notifications', 'Alertas y notificaciones Push', [
            'schemaReady' => $schemaReady,
            'kpis' => $kpis,
            'items' => $listing['items'],
            'filters' => $listing['filters'],
            'pagination' => $listing['pagination'],
            'categories' => AdminNotificationService::categories(),
            'preferences' => $preferences,
            'devices' => $devices,
            'pushDiagnostics' => $pushDiagnostics,
            'vapidPublicKey' => $this->adminNotifications->pushPublicKey(),
            'mailReady' => (bool) $this->config->get('mail.configured', false),
            'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
            'activeNav' => 'notifications',
            'unreadAdminNotificationsCount' => (int) ($kpis['unread_count'] ?? 0),
        ]);
    }

    /**
     * Marca una alerta concreta o todas como leídas (`POST /merengue/notifications/read`).
     */
    public function markRead(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $adminId = (int) $admin['id'];
        $redirectTo = $this->sanitizeReturnUrl($request->postString('redirect_to', '/merengue/notifications'));

        if (!$this->verifyCsrfFromRequest($request, [])) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Sesión del formulario caducada',
                'message' => 'El token CSRF no es válido o ha caducado. Recarga la página e inténtalo de nuevo.',
            ]);
            return $this->adminRedirect($redirectTo);
        }

        $rl = $this->rateLimiter->checkAndHit('admin_notification_action', 'admin:' . $adminId, self::ACTION_RATE_LIMIT);
        if (!$rl['allowed']) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Demasiadas operaciones seguidas',
                'message' => "Por seguridad espera {$rl['retry_after']} segundos antes de continuar.",
            ]);
            return $this->adminRedirect($redirectTo);
        }

        $markAll = $request->postString('mark_all', '') === '1';
        $notifIdRaw = trim($request->postString('notification_id', ''));
        $notifId = (!$markAll && ctype_digit($notifIdRaw) && (int) $notifIdRaw > 0) ? (int) $notifIdRaw : null;

        if ($markAll) {
            $updated = $this->adminNotifications->markRead($adminId, null);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'success',
                'title' => 'Bandeja actualizada',
                'message' => $updated > 0
                    ? "Se han marcado {$updated} alerta(s) como leídas."
                    : 'No había alertas pendientes de leer.',
            ]);
        } elseif ($notifId !== null) {
            $this->adminNotifications->markRead($adminId, $notifId);
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'success',
                'title' => 'Alerta marcada como leída',
                'message' => 'El estado de lectura se ha actualizado correctamente.',
            ]);
        }

        return $this->adminRedirect($redirectTo);
    }

    /**
     * Guarda las preferencias de privacidad Push, categorías y respaldo SMTP (`POST /merengue/notifications/preferences`).
     */
    public function savePreferences(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $adminId = (int) $admin['id'];
        $returnUrl = '/merengue/notifications#admin-preferences';

        if (!$this->verifyCsrfFromRequest($request, [])) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Sesión del formulario caducada',
                'message' => 'El token CSRF no es válido o ha caducado. Inténtalo de nuevo.',
            ]);
            return $this->adminRedirect($returnUrl);
        }

        $rl = $this->rateLimiter->checkAndHit('admin_notification_action', 'admin:' . $adminId, self::ACTION_RATE_LIMIT);
        if (!$rl['allowed']) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Demasiados cambios seguidos',
                'message' => "Por seguridad espera {$rl['retry_after']} segundos antes de guardar cambios.",
            ]);
            return $this->adminRedirect($returnUrl);
        }

        $outcome = $this->adminNotifications->savePreferences($adminId, [
            'push_privacy_mode' => $request->postString('push_privacy_mode', 'discreet'),
            'push_accounts' => $request->postString('push_accounts', '') === '1',
            'push_security' => $request->postString('push_security', '') === '1',
            'push_moderation' => $request->postString('push_moderation', '') === '1',
            'push_ideas' => $request->postString('push_ideas', '') === '1',
            'email_critical_enabled' => $request->postString('email_critical_enabled', '') === '1',
            'email_fallback_enabled' => $request->postString('email_fallback_enabled', '') === '1',
        ], $request->ip());

        if (!$outcome['ok']) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'No se pudieron guardar las preferencias',
                'message' => (string) ($outcome['error'] ?? 'Error al actualizar preferencias.'),
            ]);
            return $this->adminRedirect($returnUrl);
        }

        $mode = (string) ($outcome['preferences']['push_privacy_mode'] ?? 'discreet');
        $modeText = $mode === 'summary'
            ? 'Modo resumen (solo metadatos estructurados, nunca texto libre ni datos sensibles)'
            : 'Modo discreto (máxima privacidad en pantalla bloqueada)';

        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Preferencias guardadas correctamente',
            'message' => 'Tus preferencias de Web Push y respaldo por correo ya están activas.',
            'detail' => 'Privacidad Push actual: ' . $modeText . '.',
        ]);

        return $this->adminRedirect($returnUrl);
    }

    /**
     * Endpoint JSON: `GET /merengue/api/notifications/unread-count`
     */
    public function unreadCountApi(): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->jsonError(401, 'UNAUTHENTICATED', 'Acceso administrativo requerido.');
        }

        $kpis = $this->adminNotifications->getKpis((int) $admin['id']);

        return Response::json([
            'ok' => true,
            'unread_count' => (int) ($kpis['unread_count'] ?? 0),
            'critical_unread' => (int) ($kpis['critical_unread'] ?? 0),
            'ideas_unread' => (int) ($kpis['ideas_unread'] ?? 0),
        ], 200, self::ADMIN_HEADERS);
    }

    /**
     * Endpoint JSON: `POST /merengue/api/push/subscribe`
     */
    public function subscribePushApi(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->jsonError(401, 'UNAUTHENTICATED', 'Acceso administrativo requerido.');
        }

        $body = $request->json();
        if (!$this->verifyCsrfFromRequest($request, $body)) {
            return $this->jsonError(419, 'CSRF_INVALID', 'Token CSRF caducado o no válido. Recarga la página.');
        }

        $adminId = (int) $admin['id'];
        $rl = $this->rateLimiter->checkAndHit('admin_push_subscribe', 'admin:' . $adminId, self::SUBSCRIBE_RATE_LIMIT);
        if (!$rl['allowed']) {
            return $this->jsonError(429, 'RATE_LIMITED', "Demasiadas operaciones de suscripción Push. Espera {$rl['retry_after']} segundos.");
        }

        $endpoint = is_string($body['endpoint'] ?? null)
            ? (string) $body['endpoint']
            : $request->postString('endpoint', '');

        $keys = is_array($body['keys'] ?? null) ? $body['keys'] : [];
        $p256dh = is_string($keys['p256dh'] ?? null)
            ? (string) $keys['p256dh']
            : (is_string($body['p256dh'] ?? null) ? (string) $body['p256dh'] : $request->postString('p256dh', ''));
        $auth = is_string($keys['auth'] ?? null)
            ? (string) $keys['auth']
            : (is_string($body['auth'] ?? null) ? (string) $body['auth'] : $request->postString('auth', ''));

        $encoding = is_string($body['content_encoding'] ?? null)
            ? (string) $body['content_encoding']
            : $request->postString('content_encoding', 'aes128gcm');
        $deviceLabel = is_string($body['device_label'] ?? null)
            ? (string) $body['device_label']
            : $request->postString('device_label', '');

        $res = $this->adminNotifications->savePushSubscription(
            $adminId,
            $endpoint,
            $p256dh,
            $auth,
            $encoding,
            $deviceLabel,
            $request->header('User-Agent'),
            $request->ip()
        );

        if (!$res['ok']) {
            return $this->jsonError(422, 'INVALID_SUBSCRIPTION', (string) ($res['error'] ?? 'No se pudo guardar la suscripción Push.'));
        }

        return Response::json([
            'ok' => true,
            'subscription_id' => (int) ($res['subscription_id'] ?? 0),
            'device_label' => (string) ($res['device_label'] ?? 'Dispositivo'),
            'devices' => $this->adminNotifications->listSubscriptionsForAdmin($adminId),
        ], 200, self::ADMIN_HEADERS);
    }

    /**
     * Endpoint JSON o formulario POST: `POST /merengue/api/push/unsubscribe`
     */
    public function unsubscribePushApi(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        $wantsJson = $this->wantsJsonResponse($request);

        if ($admin === null) {
            return $wantsJson
                ? $this->jsonError(401, 'UNAUTHENTICATED', 'Acceso administrativo requerido.')
                : $this->adminRedirect('/merengue/login');
        }

        $body = $request->json();
        if (!$this->verifyCsrfFromRequest($request, $body)) {
            if ($wantsJson) {
                return $this->jsonError(419, 'CSRF_INVALID', 'Token CSRF caducado o no válido. Recarga la página.');
            }
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Sesión del formulario caducada',
                'message' => 'El token CSRF no es válido. Inténtalo de nuevo.',
            ]);
            return $this->adminRedirect('/merengue/notifications#merengue-devices');
        }

        $adminId = (int) $admin['id'];
        $rl = $this->rateLimiter->checkAndHit('admin_push_subscribe', 'admin:' . $adminId, self::SUBSCRIBE_RATE_LIMIT);
        if (!$rl['allowed']) {
            if ($wantsJson) {
                return $this->jsonError(429, 'RATE_LIMITED', "Demasiadas solicitudes. Espera {$rl['retry_after']} segundos.");
            }
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Demasiadas operaciones seguidas',
                'message' => "Espera {$rl['retry_after']} segundos antes de intentarlo de nuevo.",
            ]);
            return $this->adminRedirect('/merengue/notifications#merengue-devices');
        }

        $rawId = $body['subscription_id'] ?? ($body['id'] ?? $request->post('subscription_id', $request->post('id', null)));
        $subscriptionId = (is_int($rawId) || (is_string($rawId) && ctype_digit($rawId))) && (int) $rawId > 0
            ? (int) $rawId
            : null;
        $endpoint = is_string($body['endpoint'] ?? null)
            ? trim((string) $body['endpoint'])
            : trim($request->postString('endpoint', ''));

        $res = $this->adminNotifications->removePushSubscription(
            $adminId,
            $subscriptionId,
            $endpoint !== '' ? $endpoint : null,
            $request->ip()
        );

        if (!$wantsJson) {
            if ($res['ok']) {
                $this->sessionManager->setFlash('admin_flash', [
                    'type' => 'success',
                    'title' => 'Dispositivo revocado',
                    'message' => (int) ($res['removed'] ?? 0) > 0
                        ? 'La suscripción Push del dispositivo ha sido eliminada.'
                        : 'El dispositivo ya no estaba suscrito.',
                ]);
            } else {
                $this->sessionManager->setFlash('admin_flash', [
                    'type' => 'error',
                    'title' => 'No se pudo revocar el dispositivo',
                    'message' => (string) ($res['error'] ?? 'Error al revocar la suscripción Push.'),
                ]);
            }
            return $this->adminRedirect('/merengue/notifications#merengue-devices');
        }

        if (!$res['ok']) {
            return $this->jsonError(422, 'UNSUBSCRIBE_FAILED', (string) ($res['error'] ?? 'No se pudo revocar la suscripción Push.'));
        }

        return Response::json([
            'ok' => true,
            'removed' => (int) ($res['removed'] ?? 0),
            'devices' => $this->adminNotifications->listSubscriptionsForAdmin($adminId),
        ], 200, self::ADMIN_HEADERS);
    }

    /**
     * Endpoint JSON: `POST /merengue/api/push/test`
     */
    public function testPushApi(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->jsonError(401, 'UNAUTHENTICATED', 'Acceso administrativo requerido.');
        }

        $body = $request->json();
        if (!$this->verifyCsrfFromRequest($request, $body)) {
            return $this->jsonError(419, 'CSRF_INVALID', 'Token CSRF caducado o no válido. Recarga la página.');
        }

        $adminId = (int) $admin['id'];
        $rl = $this->rateLimiter->checkAndHit('admin_push_test', 'admin:' . $adminId, self::TEST_RATE_LIMIT);
        if (!$rl['allowed']) {
            return $this->jsonError(429, 'RATE_LIMITED', "Has enviado demasiadas pruebas Push seguidas. Espera {$rl['retry_after']} segundos.");
        }

        $preferredEndpoint = is_string($body['endpoint'] ?? null)
            ? trim((string) $body['endpoint'])
            : trim($request->postString('endpoint', ''));

        $result = $this->adminNotifications->sendTestPush(
            $adminId,
            $preferredEndpoint !== '' ? $preferredEndpoint : null,
            $request->ip()
        );

        return Response::json([
            'ok' => (bool) ($result['ok'] ?? false),
            'sent_count' => (int) ($result['sent_count'] ?? 0),
            'total_count' => (int) ($result['total_count'] ?? 0),
            'message' => (string) ($result['message'] ?? ''),
            'devices' => is_array($result['devices'] ?? null) ? $result['devices'] : [],
        ], !empty($result['ok']) ? 200 : 422, self::ADMIN_HEADERS);
    }

    /**
     * @param array<string, mixed> $jsonBody
     */
    private function verifyCsrfFromRequest(Request $request, array $jsonBody): bool
    {
        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');
        $headerToken = $request->header('X-CSRF-Token');
        $submitted = (is_string($headerToken) && trim($headerToken) !== '')
            ? trim($headerToken)
            : (is_string($jsonBody[$csrfKey] ?? null)
                ? trim((string) $jsonBody[$csrfKey])
                : (is_string($jsonBody['csrf_token'] ?? null)
                    ? trim((string) $jsonBody['csrf_token'])
                    : $request->postString($csrfKey, '')));

        return $this->csrf->validate($submitted);
    }

    private function wantsJsonResponse(Request $request): bool
    {
        $accept = strtolower((string) ($request->header('Accept') ?? ''));
        $contentType = strtolower((string) ($request->header('Content-Type') ?? ''));
        $xRequested = strtolower((string) ($request->header('X-Requested-With') ?? ''));

        return str_contains($accept, 'application/json')
            || str_contains($contentType, 'application/json')
            || $xRequested === 'xmlhttprequest'
            || $request->header('X-CSRF-Token') !== null;
    }

    private function sanitizeReturnUrl(string $raw): string
    {
        $clean = str_replace(["\r", "\n", "\0"], '', trim($raw));
        if ($clean === '' || ($clean !== '/merengue' && !str_starts_with($clean, '/merengue/')) || str_starts_with($clean, '//')) {
            return '/merengue/notifications';
        }
        return $clean;
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $data
     */
    private function renderAdmin(array $admin, string $template, string $title, array $data, int $status = 200): Response
    {
        $pendingSuggestionsCount = $this->suggestions !== null ? $this->suggestions->countNewSuggestions() : 0;
        $unreadAdminNotificationsCount = array_key_exists('unreadAdminNotificationsCount', $data)
            ? (int) $data['unreadAdminNotificationsCount']
            : $this->adminNotifications->unreadCount((int) ($admin['id'] ?? 0));

        $html = $this->view->render($template, array_merge($data, [
            'pageTitle' => $title . ' — Merengue Admin · ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentAdmin' => $admin,
            'csrfField' => $this->csrf->field(),
            'csrfToken' => $this->csrf->token(),
            'activeNav' => (string) ($data['activeNav'] ?? 'notifications'),
            'loadGraphs' => false,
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
            $clean = '/merengue/notifications';
        }
        return new Response('', 302, array_merge(self::ADMIN_HEADERS, ['Location' => $clean]));
    }

    private function jsonError(int $status, string $code, string $message): Response
    {
        return Response::json([
            'ok' => false,
            'success' => false,
            'data' => null,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status, self::ADMIN_HEADERS);
    }
}
