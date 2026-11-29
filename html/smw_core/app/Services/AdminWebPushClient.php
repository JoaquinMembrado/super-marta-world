<?php
declare(strict_types=1);

namespace SMW\Services;

use SMW\Core\Config;
use SMW\Core\Logger;
use SMW\Security\WebPushCrypto;
use Throwable;

/**
 * Cliente Web Push nativo en PHP 8.4/8.5 (sin Composer ni servicios externos):
 * - Firma VAPID ES256 (RFC 8292).
 * - Cifrado de payload `aes128gcm` (RFC 8291).
 * - Envío HTTP/2 o HTTP/1.1 vía `cURL` (`curl_multi` para múltiples dispositivos) con timeouts estrictos (<= 3 s).
 * - Protección anti-SSRF y tolerancia absoluta a fallos (nunca lanza excepciones no capturadas).
 */
final class AdminWebPushClient
{
    public function __construct(
        private readonly Config $config,
        private readonly Logger $logger
    ) {
    }

    public function isConfigured(): bool
    {
        if (!(bool) $this->config->get('admin_push.enabled', false)) {
            return false;
        }
        if (!extension_loaded('openssl') || !extension_loaded('curl')) {
            return false;
        }

        $subject = trim((string) $this->config->get('admin_push.vapid_subject', ''));
        $pub = trim((string) $this->config->get('admin_push.vapid_public_key', ''));
        $priv = trim((string) $this->config->get('admin_push.vapid_private_key', ''));

        if ($subject === '' || $pub === '' || $priv === '') {
            return false;
        }

        $pubRaw = WebPushCrypto::base64UrlDecode($pub);
        return $pubRaw !== null && strlen($pubRaw) === 65 && $pubRaw[0] === "\x04";
    }

    public function publicKey(): string
    {
        return trim((string) $this->config->get('admin_push.vapid_public_key', ''));
    }

    /**
     * Diagnóstico seguro de configuración (sin revelar jamás la clave privada).
     *
     * @return array{enabled: bool, ready: bool, has_openssl: bool, has_curl: bool, has_keys: bool, has_subject: bool}
     */
    public function getDiagnostics(): array
    {
        $enabled = (bool) $this->config->get('admin_push.enabled', false);
        $hasOpenSsl = extension_loaded('openssl');
        $hasCurl = extension_loaded('curl');
        $subject = trim((string) $this->config->get('admin_push.vapid_subject', ''));
        $pub = trim((string) $this->config->get('admin_push.vapid_public_key', ''));
        $priv = trim((string) $this->config->get('admin_push.vapid_private_key', ''));
        $pubRaw = WebPushCrypto::base64UrlDecode($pub);
        $hasKeys = $pubRaw !== null && strlen($pubRaw) === 65 && $pubRaw[0] === "\x04" && $priv !== '';
        $hasSubject = $subject !== '' && (str_starts_with($subject, 'mailto:') || str_starts_with($subject, 'https://'));

        return [
            'enabled' => $enabled,
            'ready' => $enabled && $hasOpenSsl && $hasCurl && $hasKeys && $hasSubject,
            'has_openssl' => $hasOpenSsl,
            'has_curl' => $hasCurl,
            'has_keys' => $hasKeys,
            'has_subject' => $hasSubject,
        ];
    }

    /**
     * Envía una notificación Web Push cifrada (`aes128gcm`) a una lista de suscripciones
     * usando `curl_multi` cuando hay más de un dispositivo.
     *
     * @param array<int, array{id: int, endpoint: string, p256dh_key: string, auth_secret: string}> $subscriptions
     * @param array<string, mixed> $payload
     * @return array<int, array{
     *   subscription_id: int,
     *   ok: bool,
     *   http_code: int,
     *   expired: bool,
     *   error: ?string
     * }>
     */
    public function sendBatch(array $subscriptions, array $payload, string $urgency = 'normal'): array
    {
        if ($subscriptions === []) {
            return [];
        }

        if (!$this->isConfigured()) {
            $results = [];
            foreach ($subscriptions as $sub) {
                $results[] = [
                    'subscription_id' => (int) ($sub['id'] ?? 0),
                    'ok' => false,
                    'http_code' => 0,
                    'expired' => false,
                    'error' => 'Web Push no está habilitado o faltan claves VAPID válidas.',
                ];
            }
            return $results;
        }

        $safeUrgency = in_array($urgency, ['very-low', 'low', 'normal', 'high'], true) ? $urgency : 'normal';
        $ttl = max(60, min(2419200, (int) $this->config->get('admin_push.ttl_seconds', 86400)));
        $timeout = max(1, min(3, (int) $this->config->get('admin_push.timeout_seconds', 3)));
        $connectTimeout = max(1, min($timeout, (int) $this->config->get('admin_push.connect_timeout_seconds', 2)));

        $subject = trim((string) $this->config->get('admin_push.vapid_subject', ''));
        $vapidPub = trim((string) $this->config->get('admin_push.vapid_public_key', ''));
        $vapidPriv = trim((string) $this->config->get('admin_push.vapid_private_key', ''));

        try {
            $payloadJson = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable) {
            $payloadJson = '{"title":"Merengue Admin","body":"Nueva alerta en Super Marta World.","url":"/merengue/notifications"}';
        }

        $results = [];
        $preparedHandles = [];

        foreach ($subscriptions as $sub) {
            $subId = (int) ($sub['id'] ?? 0);
            $endpoint = (string) ($sub['endpoint'] ?? '');
            $p256dh = (string) ($sub['p256dh_key'] ?? '');
            $auth = (string) ($sub['auth_secret'] ?? '');

            try {
                $validation = WebPushCrypto::validateEndpointForDelivery($endpoint);
                if (!$validation['ok']) {
                    $results[$subId] = [
                        'subscription_id' => $subId,
                        'ok' => false,
                        'http_code' => 0,
                        'expired' => false,
                        'error' => (string) ($validation['error'] ?? 'Endpoint rechazado por seguridad.'),
                    ];
                    continue;
                }

                $audience = (string) $validation['audience'];
                $vapid = WebPushCrypto::buildVapidHeaders($audience, $subject, $vapidPub, $vapidPriv);
                $encrypted = WebPushCrypto::encryptPayloadAes128Gcm($payloadJson, $p256dh, $auth);
                $body = $encrypted['body'];

                $headers = [
                    'Authorization: ' . $vapid['authorization'],
                    'TTL: ' . $ttl,
                    'Urgency: ' . $safeUrgency,
                    'Content-Encoding: aes128gcm',
                    'Content-Type: application/octet-stream',
                    'Content-Length: ' . strlen($body),
                ];

                $ch = curl_init($endpoint);
                if ($ch === false) {
                    $results[$subId] = [
                        'subscription_id' => $subId,
                        'ok' => false,
                        'http_code' => 0,
                        'expired' => false,
                        'error' => 'No se pudo inicializar cURL.',
                    ];
                    continue;
                }

                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $body,
                    CURLOPT_HTTPHEADER => $headers,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HEADER => false,
                    CURLOPT_TIMEOUT => $timeout,
                    CURLOPT_CONNECTTIMEOUT => $connectTimeout,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_MAXREDIRS => 0,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                    CURLOPT_USERAGENT => 'SuperMartaWorld-MerenguePush/1.0',
                ]);

                $preparedHandles[$subId] = $ch;
            } catch (Throwable $e) {
                $this->logger->error('Error preparando envío Web Push administrativo.', [
                    'subscription_id' => $subId,
                    'code' => $e->getCode(),
                ]);
                $results[$subId] = [
                    'subscription_id' => $subId,
                    'ok' => false,
                    'http_code' => 0,
                    'expired' => false,
                    'error' => 'No se pudo cifrar o preparar la notificación Push.',
                ];
            }
        }

        if ($preparedHandles === []) {
            return array_values($results);
        }

        if (count($preparedHandles) === 1) {
            foreach ($preparedHandles as $subId => $ch) {
                $rawResponse = curl_exec($ch);
                $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curlErrNo = curl_errno($ch);
                $curlErr = $curlErrNo !== 0 ? curl_error($ch) : '';
                curl_close($ch);

                $results[$subId] = $this->interpretCurlResult($subId, $rawResponse !== false, $httpCode, $curlErrNo, $curlErr);
            }
            return array_values($results);
        }

        $mh = curl_multi_init();
        foreach ($preparedHandles as $ch) {
            curl_multi_add_handle($mh, $ch);
        }

        $running = null;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running > 0 && $status === CURLM_OK) {
                $selected = curl_multi_select($mh, 0.25);
                if ($selected === -1) {
                    usleep(10000);
                }
            }
        } while ($running > 0 && $status === CURLM_OK);

        foreach ($preparedHandles as $subId => $ch) {
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErrNo = curl_errno($ch);
            $curlErr = $curlErrNo !== 0 ? curl_error($ch) : '';
            $execOk = $curlErrNo === 0;

            $results[$subId] = $this->interpretCurlResult($subId, $execOk, $httpCode, $curlErrNo, $curlErr);

            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }

        curl_multi_close($mh);

        return array_values($results);
    }

    /**
     * @return array{subscription_id: int, ok: bool, http_code: int, expired: bool, error: ?string}
     */
    private function interpretCurlResult(
        int $subscriptionId,
        bool $execOk,
        int $httpCode,
        int $curlErrNo,
        string $curlErr
    ): array {
        if ($execOk && in_array($httpCode, [200, 201, 202], true)) {
            return [
                'subscription_id' => $subscriptionId,
                'ok' => true,
                'http_code' => $httpCode,
                'expired' => false,
                'error' => null,
            ];
        }

        if (in_array($httpCode, [404, 410], true)) {
            return [
                'subscription_id' => $subscriptionId,
                'ok' => false,
                'http_code' => $httpCode,
                'expired' => true,
                'error' => "Suscripción caducada o revocada por el navegador (HTTP {$httpCode}).",
            ];
        }

        $this->logger->error('Fallo en entrega Web Push administrativo.', [
            'subscription_id' => $subscriptionId,
            'http_code' => $httpCode,
            'curl_errno' => $curlErrNo,
        ]);

        $errMsg = $httpCode > 0
            ? "El servicio Push respondió HTTP {$httpCode}."
            : ($curlErrNo !== 0 ? "Error de red cURL ({$curlErrNo}): " . mb_substr($curlErr, 0, 120, 'UTF-8') : 'Error de red enviando Push.');

        return [
            'subscription_id' => $subscriptionId,
            'ok' => false,
            'http_code' => $httpCode,
            'expired' => false,
            'error' => $errMsg,
        ];
    }
}
