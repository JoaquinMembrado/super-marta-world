<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Security\Csrf;
use SMW\Services\AuthService;
use SMW\Services\ConnectionTelemetryService;
use SMW\Services\RateLimiter;

/**
 * Endpoint ligero de telemetría de conexiones y tiempo real de uso en la app/PWA:
 * POST /api/v1/telemetry/heartbeat
 *
 * Reglas de seguridad:
 * - Exige usuario autenticado (401 si no hay sesión).
 * - Exige token CSRF válido (cabecera X-CSRF-Token o campo _csrf_token / csrf_token_key en JSON).
 * - Aplica rate limiting (`telemetry_heartbeat`).
 * - Responde siempre con Cache-Control: no-store y jamás expone IPs ni historial de conexiones.
 */
final class TelemetryApiController
{
    private const NO_STORE_HEADERS = [
        'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        'Pragma' => 'no-cache',
    ];

    private const HEARTBEAT_RATE_LIMIT_FALLBACK = [
        'max_hits' => 120,
        'window_seconds' => 600,
        'block_seconds' => 120,
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Csrf $csrf,
        private readonly AuthService $auth,
        private readonly ConnectionTelemetryService $telemetry,
        private readonly RateLimiter $rateLimiter
    ) {
    }

    public function heartbeat(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return $this->jsonError(401, 'UNAUTHENTICATED', 'Debes iniciar sesión para enviar telemetría.');
        }

        $payload = $request->json();
        if (!$this->verifyCsrf($request, $payload)) {
            return $this->jsonError(419, 'CSRF_INVALID', 'Token de seguridad CSRF no válido o caducado.');
        }

        $userId = (int) $user['id'];
        $rl = $this->rateLimiter->checkAndHit(
            'telemetry_heartbeat',
            'user:' . $userId,
            self::HEARTBEAT_RATE_LIMIT_FALLBACK
        );
        if (!$rl['allowed']) {
            return $this->jsonError(429, 'RATE_LIMITED', 'Demasiados pulsos de telemetría seguidos.');
        }

        $refreshFamilyId = (session_status() === PHP_SESSION_ACTIVE && is_string($_SESSION['_smw_user']['token_family_id'] ?? null))
            ? (string) $_SESSION['_smw_user']['token_family_id']
            : null;

        $res = $this->telemetry->recordHeartbeat($userId, $request, $payload, $refreshFamilyId);
        if (empty($res['ok'])) {
            return $this->jsonError(
                (int) ($res['status'] ?? 500),
                (string) ($res['code'] ?? 'TELEMETRY_ERROR'),
                (string) ($res['message'] ?? 'No se pudo procesar la telemetría.')
            );
        }

        return Response::json([
            'success' => true,
            'data' => $res['data'] ?? [],
            'error' => null,
        ], 200, self::NO_STORE_HEADERS);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function verifyCsrf(Request $request, array $payload): bool
    {
        $headerToken = $request->header('X-CSRF-Token');
        if (is_string($headerToken) && $headerToken !== '') {
            return $this->csrf->verify($headerToken);
        }

        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');
        $bodyToken = is_string($payload[$csrfKey] ?? null)
            ? (string) $payload[$csrfKey]
            : (is_string($payload['_csrf_token'] ?? null) ? (string) $payload['_csrf_token'] : '');

        return $this->csrf->verify($bodyToken);
    }

    private function jsonError(int $status, string $code, string $message): Response
    {
        return Response::json([
            'success' => false,
            'data' => null,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status, self::NO_STORE_HEADERS);
    }
}
