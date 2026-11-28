<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Security\Csrf;
use SMW\Services\AuthService;
use SMW\Services\GameSessionService;
use SMW\Services\RateLimiter;
use SMW\Services\WorldService;

final class GameApiController
{
    public function __construct(
        private readonly Config $config,
        private readonly Csrf $csrf,
        private readonly AuthService $auth,
        private readonly WorldService $worldService,
        private readonly GameSessionService $gameSessions,
        private readonly RateLimiter $rateLimiter
    ) {
    }

    public function status(): Response
    {
        return Response::json([
            'success' => true,
            'data' => [
                'api_version' => '1.0',
                'phase' => (string) $this->config->get('app.phase', 'Fase 3 — Mundo Tenerife y Minijuegos'),
                'protocol' => 'SMW-GAME-PROTOCOL-1.0',
                'endpoints' => [
                    'GET /api/v1/estado',
                    'POST /api/v1/auth/refresh',
                    'GET /api/v1/worlds/{worldSlug}',
                    'POST /api/v1/game-sessions/start',
                    'POST /api/v1/game-sessions/heartbeat',
                    'POST /api/v1/game-sessions/submit',
                ],
            ],
            'error' => null,
        ], 200);
    }

    /**
     * @param array<string, string> $params
     */
    public function worldProgress(array $params): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return $this->jsonError(401, 'UNAUTHENTICATED', 'Debes iniciar sesión para consultar el progreso.');
        }

        $worldSlug = (string) ($params['worldSlug'] ?? '');
        $data = $this->worldService->getWorldMapData($worldSlug, (int) $user['id']);
        if ($data === null) {
            return $this->jsonError(404, 'WORLD_NOT_FOUND', 'Mundo no encontrado.');
        }

        return Response::json([
            'success' => true,
            'data' => $data,
            'error' => null,
        ], 200);
    }

    public function startSession(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return $this->jsonError(401, 'UNAUTHENTICATED', 'Tu sesión ha caducado. Inicia sesión de nuevo.');
        }

        $payload = $request->json();
        if (!$this->verifyCsrf($request, $payload)) {
            return $this->jsonError(419, 'CSRF_INVALID', 'Token de seguridad CSRF caducado. Recarga la página.');
        }

        $userId = (int) $user['id'];
        $rl = $this->rateLimiter->checkAndHit('game_session_start', 'user:' . $userId);
        if (!$rl['allowed']) {
            return $this->jsonError(429, 'RATE_LIMITED', "Has iniciado demasiadas sesiones seguidas. Espera {$rl['retry_after']} segundos.");
        }

        $worldSlug = is_string($payload['world_slug'] ?? null) ? trim((string) $payload['world_slug']) : '';
        $missionSlug = is_string($payload['mission_slug'] ?? null) ? trim((string) $payload['mission_slug']) : '';
        $phaseCode = is_string($payload['phase_code'] ?? null) ? trim((string) $payload['phase_code']) : '';

        if ($worldSlug === '' || $missionSlug === '' || $phaseCode === '') {
            return $this->jsonError(400, 'MISSING_PARAMS', 'Faltan parámetros obligatorios (world_slug, mission_slug, phase_code).');
        }

        $res = $this->gameSessions->startPhaseSession($userId, $worldSlug, $missionSlug, $phaseCode, $request->ip());
        if (!$res['ok']) {
            return $this->jsonError(
                (int) ($res['status'] ?? 400),
                (string) ($res['code'] ?? 'START_FAILED'),
                (string) ($res['message'] ?? 'No se ha podido iniciar la sesión de juego.')
            );
        }

        return Response::json([
            'success' => true,
            'data' => $res['data'],
            'error' => null,
        ], 200);
    }

    public function heartbeatSession(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return $this->jsonError(401, 'UNAUTHENTICATED', 'Tu sesión ha caducado. Inicia sesión de nuevo.');
        }

        $payload = $request->json();
        if (!$this->verifyCsrf($request, $payload)) {
            return $this->jsonError(419, 'CSRF_INVALID', 'Token de seguridad CSRF caducado. Recarga la página.');
        }

        $userId = (int) $user['id'];
        $rl = $this->rateLimiter->checkAndHit('game_session_heartbeat', 'user:' . $userId);
        if (!$rl['allowed']) {
            return $this->jsonError(429, 'RATE_LIMITED', "Demasiados latidos consecutivos. Espera {$rl['retry_after']} segundos.");
        }

        $sessionToken = is_string($payload['session_token'] ?? null) ? (string) $payload['session_token'] : '';
        $rawDelta = $payload['delta_seconds'] ?? 0;
        $deltaSeconds = is_numeric($rawDelta) ? (int) round((float) $rawDelta) : 0;

        $res = $this->gameSessions->recordHeartbeat($userId, $sessionToken, $deltaSeconds, $request->ip());
        if (!$res['ok']) {
            return $this->jsonError(
                (int) ($res['status'] ?? 400),
                (string) ($res['code'] ?? 'HEARTBEAT_FAILED'),
                (string) ($res['message'] ?? 'No se ha podido registrar la actividad de la sesión.')
            );
        }

        return Response::json([
            'success' => true,
            'data' => $res['data'],
            'error' => null,
        ], 200);
    }

    public function submitSession(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return $this->jsonError(401, 'UNAUTHENTICATED', 'Tu sesión ha caducado. Inicia sesión de nuevo.');
        }

        $payload = $request->json();
        if (!$this->verifyCsrf($request, $payload)) {
            return $this->jsonError(419, 'CSRF_INVALID', 'Token de seguridad CSRF caducado. Recarga la página.');
        }

        $userId = (int) $user['id'];
        $rl = $this->rateLimiter->checkAndHit('game_session_submit', 'user:' . $userId);
        if (!$rl['allowed']) {
            return $this->jsonError(429, 'RATE_LIMITED', "Demasiados envíos en pocos segundos. Espera {$rl['retry_after']} segundos.");
        }

        $sessionToken = is_string($payload['session_token'] ?? null) ? (string) $payload['session_token'] : '';
        $eventId = is_string($payload['event_id'] ?? null) ? (string) $payload['event_id'] : '';
        $submission = is_array($payload['submission'] ?? null) ? $payload['submission'] : [];

        $res = $this->gameSessions->submitPhaseResult($userId, $sessionToken, $eventId, $submission, $request->ip());
        if (!$res['ok']) {
            return $this->jsonError(
                (int) ($res['status'] ?? 400),
                (string) ($res['code'] ?? 'SUBMIT_FAILED'),
                (string) ($res['message'] ?? 'No se ha podido validar el resultado.')
            );
        }

        return Response::json([
            'success' => true,
            'data' => $res['data'],
            'error' => null,
        ], 200);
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
        $bodyToken = is_string($payload[$csrfKey] ?? null) ? (string) $payload[$csrfKey] : '';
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
        ], $status);
    }
}
