<?php
declare(strict_types=1);

/**
 * Batería de pruebas unitarias e integración de Fase 13 (CLI PHP 8.4/8.5):
 * - Firma y verificación VAPID ES256 (RFC 8292).
 * - Cifrado y descifrado `aes128gcm` (RFC 8291 / RFC 8188).
 * - Validación anti-SSRF estricta de endpoints Web Push.
 * - Reglas de privacidad (`discreet` vs `summary`) y prohibición de texto libre / PII.
 * - Eventos del Taller de Ideas (`suggestion_created` vs `suggestion_urgent_bug`, severidades,
 *   Urgency: high, acción `/merengue/suggestions/{id}` y ausencia total de texto libre).
 * - Rutas PWA `/merengue/manifest.webmanifest` y `/merengue/sw.js` (cabeceras, scope y cero caché).
 * - Verificación estática de ausencia de scripts inline en vistas admin y exclusión en `html/sw.js`.
 *
 * Uso: php html/smw_core/scripts/test_admin_notifications.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

$coreRoot = dirname(__DIR__);
$htmlRoot = dirname($coreRoot);

spl_autoload_register(static function (string $class) use ($coreRoot): void {
    $prefix = 'SMW\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relativeClass = substr($class, strlen($prefix));
    $file = $coreRoot . '/app/' . str_replace('\\', '/', $relativeClass) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

use SMW\Controllers\AdminNotificationController;
use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Core\Logger;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Security\PasswordHasher;
use SMW\Security\SessionManager;
use SMW\Security\WebPushCrypto;
use SMW\Services\AdminAuthService;
use SMW\Services\AdminNotificationService;
use SMW\Services\AdminWebPushClient;
use SMW\Services\AuditLogger;
use SMW\Services\Mailer;
use SMW\Services\RateLimiter;

$passed = 0;
$failed = 0;

$assert = static function (bool $condition, string $label) use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
};

// 1. Generación de par VAPID P-256 + firma y verificación ES256 (RFC 8292)
$vapid = WebPushCrypto::generateVapidKeyPair();
$assert(strlen($vapid['public_raw']) === 65 && $vapid['public_raw'][0] === "\x04", 'VAPID public_raw es P-256 descomprimida (65 bytes, prefijo 0x04)');
$assert(strlen($vapid['private_raw']) === 32, 'VAPID private_raw mide exactamente 32 bytes');
$assert(strlen($vapid['public_key']) === 87, 'VAPID public_key Base64URL mide 87 caracteres sin padding');

$vapidHeaders = WebPushCrypto::buildVapidHeaders(
    'https://fcm.googleapis.com',
    'mailto:admin@super-marta-world.com',
    $vapid['public_key'],
    $vapid['private_key']
);
$assert(str_starts_with($vapidHeaders['authorization'], 'vapid t=') && str_contains($vapidHeaders['authorization'], ', k=' . $vapid['public_key']), 'Cabecera Authorization VAPID cumple RFC 8292');
$assert(WebPushCrypto::verifyVapidJwt($vapidHeaders['jwt'], $vapid['public_key']), 'JWT VAPID ES256 verifica correctamente contra su clave pública');
$otherVapid = WebPushCrypto::generateVapidKeyPair();
$assert(!WebPushCrypto::verifyVapidJwt($vapidHeaders['jwt'], $otherVapid['public_key']), 'JWT VAPID ES256 falla verificación con otra clave pública');

// 2. Cifrado y descifrado end-to-end aes128gcm (RFC 8291 §3.3-3.4 + RFC 8188)
$uaKeys = WebPushCrypto::generateVapidKeyPair();
$authSecret = WebPushCrypto::base64UrlEncode(random_bytes(16));
$samplePayload = json_encode([
    'title' => 'Merengue Admin',
    'body' => 'Fallo bloqueante reportado en Super Marta World · Abre Merengue',
    'url' => '/merengue/suggestions/42',
    'unread_count' => 3,
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$encrypted = WebPushCrypto::encryptPayloadAes128Gcm($samplePayload, $uaKeys['public_key'], $authSecret);
$assert(strlen($encrypted['body']) > 86 + 16, 'Cuerpo cifrado aes128gcm contiene cabecera de 86 bytes + ciphertext + tag GCM');
$decrypted = WebPushCrypto::decryptPayloadAes128Gcm(
    $encrypted['body'],
    $uaKeys['public_key'],
    $uaKeys['private_key'],
    $authSecret
);
$assert($decrypted === $samplePayload, 'Descifrado aes128gcm RFC 8291 recupera exactamente el JSON original');

// 3. Validación anti-SSRF de endpoints Web Push
$assert(WebPushCrypto::validateEndpointSyntax('https://fcm.googleapis.com/fcm/send/abc123')['ok'] === true, 'Endpoint HTTPS público válido aceptado');
$assert(WebPushCrypto::validateEndpointSyntax('https://web.push.apple.com/QABCD1234')['ok'] === true, 'Endpoint Apple Push HTTPS válido aceptado');
$assert(WebPushCrypto::validateEndpointSyntax('http://fcm.googleapis.com/fcm/send/abc')['ok'] === false, 'Endpoint HTTP no cifrado rechazado');
$assert(WebPushCrypto::validateEndpointSyntax('https://127.0.0.1/push')['ok'] === false, 'IP loopback 127.0.0.1 rechazada (anti-SSRF)');
$assert(WebPushCrypto::validateEndpointSyntax('https://[::1]/push')['ok'] === false, 'IPv6 loopback ::1 rechazada (anti-SSRF)');
$assert(WebPushCrypto::validateEndpointSyntax('https://169.254.169.254/latest/meta-data')['ok'] === false, 'IP link-local metadata rechazada (anti-SSRF)');
$assert(WebPushCrypto::validateEndpointSyntax('https://localhost/push')['ok'] === false, 'Host localhost rechazado (anti-SSRF)');
$assert(WebPushCrypto::validateEndpointSyntax('https://service.internal/push')['ok'] === false, 'Dominio .internal rechazado (anti-SSRF)');
$assert(WebPushCrypto::validateEndpointSyntax('https://fcm.googleapis.com:8443/push')['ok'] === false, 'Puerto no estándar 8443 rechazado');
$assert(WebPushCrypto::validateEndpointSyntax('https://user:pass@fcm.googleapis.com/push')['ok'] === false, 'Credenciales en URL rechazadas');
$assert(WebPushCrypto::isPublicIp('10.0.0.1') === false, 'RFC1918 10.0.0.1 bloqueada por isPublicIp');
$assert(WebPushCrypto::isPublicIp('192.168.1.10') === false, 'RFC1918 192.168.1.10 bloqueada por isPublicIp');
$assert(WebPushCrypto::isPublicIp('100.64.0.1') === false, 'CGNAT 100.64.0.1 bloqueada por isPublicIp');
$assert(WebPushCrypto::isPublicIp('8.8.8.8') === true, 'IP pública 8.8.8.8 permitida por isPublicIp');

// 4. Taller de Ideas: suggestion_created vs suggestion_urgent_bug + cero texto libre
$secretFreeText = 'Hola me llamo Marta y vivo en Calle Falsa 123 telefono 600123456';
$urgentDesc = AdminNotificationService::buildSuggestionEventDescriptor([
    'suggestion_id' => 77,
    'category' => 'bug',
    'category_label' => 'Fallo',
    'area_code' => 'mission_hard_rock',
    'area_label' => 'Hotel Hard Rock',
    'sub_area_code' => 'ping_pong',
    'sub_area_label' => 'Ping-Pong',
    'feeling_code' => 'blocker',
    'feeling_label' => 'No pude seguir jugando',
    'nickname' => 'Marta',
    'player_id' => 'SMW-999999',
    'prompt_primary' => $secretFreeText,
    'prompt_secondary' => 'Texto secundario privado del menor',
    'email' => 'marta@example.com',
    'birth_date' => '2016-05-10',
]);

$assert($urgentDesc['event_type'] === 'suggestion_urgent_bug', 'bug + blocker dispara evento suggestion_urgent_bug');
$assert($urgentDesc['severity'] === 'critical', 'bug + blocker sube a severidad critical');
$assert($urgentDesc['urgency'] === 'high', 'bug + blocker establece Urgency: high');
$assert($urgentDesc['action_url'] === '/merengue/suggestions/77', 'suggestion_urgent_bug enlaza a /merengue/suggestions/77');

$urgentSerialized = json_encode($urgentDesc, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
$assert(!str_contains($urgentSerialized, 'Calle Falsa') && !str_contains($urgentSerialized, '600123456'), 'Texto libre prompt_primary JAMÁS aparece en el descriptor de notificación');
$assert(!str_contains($urgentSerialized, 'Texto secundario'), 'Texto libre prompt_secondary JAMÁS aparece en el descriptor');
$assert(!str_contains($urgentSerialized, 'marta@example.com') && !str_contains($urgentSerialized, '2016-05-10'), 'Email y birth_date JAMÁS aparecen en el descriptor');

$normalIdeaDesc = AdminNotificationService::buildSuggestionEventDescriptor([
    'suggestion_id' => 78,
    'category' => 'new_idea',
    'category_label' => 'Idea nueva',
    'area_code' => 'world_tenerife',
    'area_label' => 'Mapa de Tenerife',
    'feeling_code' => 'super_excited',
    'feeling_label' => '¡Sería súper épico!',
    'nickname' => 'Leo',
    'prompt_primary' => $secretFreeText,
]);
$assert($normalIdeaDesc['event_type'] === 'suggestion_created', 'new_idea dispara evento suggestion_created');
$assert($normalIdeaDesc['severity'] === 'info', 'new_idea tiene severidad info');
$assert($normalIdeaDesc['urgency'] === 'normal', 'new_idea tiene Urgency: normal');
$assert($normalIdeaDesc['action_url'] === '/merengue/suggestions/78', 'suggestion_created enlaza a /merengue/suggestions/78');

$confusionDesc = AdminNotificationService::buildSuggestionEventDescriptor([
    'suggestion_id' => 79,
    'category' => 'confusion',
    'category_label' => 'Confusión',
    'area_code' => 'world_tenerife',
    'area_label' => 'Mapa de Tenerife',
    'feeling_code' => 'annoying',
    'feeling_label' => 'Me molestó un poco',
    'nickname' => 'Sofía',
]);
$assert($confusionDesc['event_type'] === 'suggestion_created' && $confusionDesc['severity'] === 'warning', 'confusion tiene severidad warning');

// 5. Modos de privacidad Web Push: discreet vs summary
$discreetPush = AdminNotificationService::buildWebPushPayload('discreet', $urgentDesc, 4);
$assert($discreetPush['title'] === 'Merengue Admin', 'Modo discreet usa título genérico Merengue Admin');
$assert(!str_contains($discreetPush['body'], 'Marta') && !str_contains($discreetPush['body'], 'SMW-999999'), 'Modo discreet oculta nickname y player_id');
$assert(!str_contains($discreetPush['body'], 'Calle Falsa'), 'Modo discreet nunca incluye texto libre');
$assert($discreetPush['url'] === '/merengue/suggestions/77', 'Modo discreet preserva action_url segura /merengue/suggestions/77');

$summaryPush = AdminNotificationService::buildWebPushPayload('summary', $urgentDesc, 4);
$assert(str_contains($summaryPush['body'], 'Hotel Hard Rock (Ping-Pong)') && str_contains($summaryPush['body'], '@Marta'), 'Modo summary muestra metadatos estructurados (lugar + sublugar + @nickname)');
$assert(!str_contains($summaryPush['body'], 'Calle Falsa') && !str_contains($summaryPush['body'], 'marta@example.com'), 'Modo summary nunca incluye texto libre ni email');

$sanitizedPayload = AdminNotificationService::sanitizeStructuredPayload([
    'nickname' => 'Marta',
    'email' => 'marta@example.com',
    'birth_date' => '2016-05-10',
    'password_hash' => 'secret',
    'prompt_primary' => 'mi dirección privada',
    'prompt_secondary' => 'mi colegio',
    'token' => 'abc',
]);
$assert(array_keys($sanitizedPayload) === ['nickname'], 'sanitizeStructuredPayload purga email, birth_date, password, token y prompt_*');

// 6. Sanitización estricta de action_url
$assert(AdminNotificationService::sanitizeAdminActionUrl('/merengue/suggestions/5') === '/merengue/suggestions/5', 'Ruta interna /merengue/suggestions/5 permitida');
$assert(AdminNotificationService::sanitizeAdminActionUrl('/merengue-evil') === '/merengue/notifications', 'Ruta engañosa /merengue-evil rechazada');
$assert(AdminNotificationService::sanitizeAdminActionUrl('https://evil.example/merengue') === '/merengue/notifications', 'URL externa rechazada en action_url');

// 7. Manifest y Service Worker servidos por AdminNotificationController
$config = Config::load($coreRoot . '/config');
$logger = new Logger($config);
$db = new Database($config, $logger);
$view = new View($coreRoot . '/views', $config);
$csrf = new Csrf($config);
$session = new SessionManager($config);
$audit = new AuditLogger($db, $logger);
$mailer = new Mailer($config, $logger);
$pushClient = new AdminWebPushClient($config, $logger);
$adminNotifSvc = new AdminNotificationService($db, $config, $pushClient, $mailer, $audit, $logger);
$adminAuthSvc = new AdminAuthService($db, $config, new PasswordHasher(), $session, $audit, $adminNotifSvc);
$rateLimiter = new RateLimiter($db, $config);
$ctrl = new AdminNotificationController($config, $view, $csrf, $adminAuthSvc, $adminNotifSvc, $rateLimiter, $session, null);

$manifestResp = $ctrl->manifest();
$manifestJson = json_decode($manifestResp->body(), true);
$assert($manifestResp->statusCode() === 200, 'GET /merengue/manifest.webmanifest responde 200 OK');
$assert(str_contains((string) $manifestResp->header('Content-Type'), 'application/manifest+json'), 'Manifest usa Content-Type application/manifest+json');
$assert($manifestResp->header('X-Robots-Tag') === 'noindex, nofollow', 'Manifest incluye X-Robots-Tag: noindex, nofollow');
$assert(is_array($manifestJson) && ($manifestJson['scope'] ?? '') === '/merengue/' && ($manifestJson['id'] ?? '') === '/merengue/', 'Manifest define scope e id exclusivos /merengue/');
$assert(($manifestJson['start_url'] ?? '') === '/merengue/users?source=pwa' && ($manifestJson['display'] ?? '') === 'standalone', 'Manifest define start_url y display standalone');

$swResp = $ctrl->serviceWorker();
$swBody = $swResp->body();
$assert($swResp->statusCode() === 200, 'GET /merengue/sw.js responde 200 OK');
$assert(str_contains((string) $swResp->header('Content-Type'), 'application/javascript'), 'SW admin usa Content-Type application/javascript');
$assert($swResp->header('Service-Worker-Allowed') === '/merengue/', 'SW admin declara Service-Worker-Allowed: /merengue/');
$assert(str_contains((string) $swResp->header('Cache-Control'), 'no-store'), 'SW admin declara Cache-Control: no-store');
$assert(!str_contains($swBody, 'caches.open') && !str_contains($swBody, "addEventListener('fetch'"), 'SW admin NUNCA cachea ni intercepta fetch de /merengue/*');
$assert(str_contains($swBody, "addEventListener('push'") && str_contains($swBody, "addEventListener('notificationclick'"), 'SW admin gestiona push y notificationclick');

// 8. Comprobaciones de estructura, .htaccess, PWA jugadores e higiene CSP
$assert(!is_dir($htmlRoot . '/merengue'), 'NO existe carpeta física html/merengue/ (protección .htaccess)');
$playerSw = (string) file_get_contents($htmlRoot . '/sw.js');
$assert(str_contains($playerSw, "pathname.startsWith('/merengue/')"), 'html/sw.js excluye /merengue/* explícitamente');

foreach (['icon-192.png', 'icon-512.png', 'icon-maskable-192.png', 'icon-maskable-512.png', 'apple-touch-icon-180.png', 'badge-96.png'] as $iconFile) {
    $iconPath = $htmlRoot . '/assets/icons/admin/' . $iconFile;
    $assert(is_file($iconPath) && filesize($iconPath) > 100, "Icono estático admin/{$iconFile} existe");
}

$notifView = (string) file_get_contents($coreRoot . '/views/admin/notifications.php');
$adminLayout = (string) file_get_contents($coreRoot . '/views/layouts/admin.php');
$assert(preg_match('/<script\b(?![^>]*\bsrc=)/i', $notifView) !== 1, 'views/admin/notifications.php no contiene scripts inline');
$assert(preg_match('/\bon[a-z]+\s*=/i', $notifView) !== 1, 'views/admin/notifications.php no contiene handlers inline onclick/onchange');
$assert(preg_match('/<script\b(?![^>]*\bsrc=)/i', $adminLayout) !== 1, 'views/layouts/admin.php no contiene scripts inline');

$suggestionSvcSrc = (string) file_get_contents($coreRoot . '/app/Services/SuggestionService.php');
$updateMethodPos = strpos($suggestionSvcSrc, 'function updateByAdmin(');
$updateMethodSrc = $updateMethodPos !== false ? substr($suggestionSvcSrc, $updateMethodPos) : '';
$assert($updateMethodSrc !== '' && !str_contains($updateMethodSrc, 'adminNotifications'), 'SuggestionService::updateByAdmin NO notifica a administradores');

echo "\nResultado Fase 13: {$passed} PASS, {$failed} FAIL\n";
exit($failed > 0 ? 1 : 0);
