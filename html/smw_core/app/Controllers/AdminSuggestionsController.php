<?php
declare(strict_types=1);

namespace SMW\Controllers;

use PDOException;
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

final class AdminSuggestionsController
{
    private const ADMIN_HEADERS = [
        'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        'Pragma' => 'no-cache',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    private const UPDATE_RATE_LIMIT = [
        'max_hits' => 60,
        'window_seconds' => 600,
        'block_seconds' => 300,
    ];

    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AdminAuthService $adminAuth,
        private readonly SuggestionService $suggestions,
        private readonly RateLimiter $rateLimiter,
        private readonly SessionManager $sessionManager,
        private readonly ?AdminNotificationService $adminNotifications = null
    ) {
    }

    public function index(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $adminFlash = $this->sessionManager->pullFlash('admin_flash');

        try {
            $kpis = $this->suggestions->getAdminKpis();
            $listing = $this->suggestions->listForAdmin([
                'status' => $request->queryString('status', 'all'),
                'category' => $request->queryString('category', 'all'),
                'area_code' => $request->queryString('area_code', 'all'),
                'feeling_code' => $request->queryString('feeling_code', 'all'),
                'q' => $request->queryString('q', ''),
                'per_page' => $request->queryString('per_page', '25'),
                'page' => (int) $request->queryString('page', '1'),
            ]);
        } catch (PDOException) {
            return $this->renderAdmin($admin, 'admin/error', 'Migración pendiente', [
                'statusCode' => 503,
                'title' => 'Tabla de sugerencias pendiente',
                'message' => 'Importa la migración 009_user_suggestions.sql en phpMyAdmin para habilitar el Buzón de Ideas en /merengue/suggestions.',
                'showLoginLink' => false,
                'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
                'activeNav' => 'suggestions',
                'pendingSuggestionsCount' => 0,
            ], 503);
        }

        return $this->renderAdmin($admin, 'admin/suggestions_index', 'Buzón de ideas', [
            'kpis' => $kpis,
            'items' => $listing['items'],
            'filters' => $listing['filters'],
            'pagination' => $listing['pagination'],
            'categories' => SuggestionService::categories(),
            'areas' => $this->suggestions->getAreas(null),
            'feelings' => SuggestionService::allFeelings(),
            'statuses' => SuggestionService::statuses(),
            'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
            'activeNav' => 'suggestions',
            'pendingSuggestionsCount' => (int) ($kpis['new_count'] ?? 0),
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $rawId = (string) ($params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            return $this->renderAdmin($admin, 'admin/error', 'Idea no encontrada', [
                'statusCode' => 404,
                'title' => 'Sugerencia no encontrada',
                'message' => 'El identificador de sugerencia indicado no es válido.',
                'showLoginLink' => false,
                'activeNav' => 'suggestions',
            ], 404);
        }

        $suggestionId = (int) $rawId;
        $adminFlash = $this->sessionManager->pullFlash('admin_flash');

        try {
            $suggestion = $this->suggestions->getDetailForAdmin($suggestionId);
        } catch (PDOException) {
            return $this->renderAdmin($admin, 'admin/error', 'Migración pendiente', [
                'statusCode' => 503,
                'title' => 'Tabla de sugerencias pendiente',
                'message' => 'Importa la migración 009_user_suggestions.sql en phpMyAdmin para consultar sugerencias.',
                'showLoginLink' => false,
                'activeNav' => 'suggestions',
                'pendingSuggestionsCount' => 0,
            ], 503);
        }

        if ($suggestion === null) {
            return $this->renderAdmin($admin, 'admin/error', 'Idea no encontrada', [
                'statusCode' => 404,
                'title' => 'Sugerencia no encontrada',
                'message' => 'No existe ninguna sugerencia con ese identificador.',
                'showLoginLink' => false,
                'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
                'activeNav' => 'suggestions',
            ], 404);
        }

        return $this->renderAdmin($admin, 'admin/suggestion_detail', 'Idea #' . $suggestionId, [
            'suggestion' => $suggestion,
            'statuses' => SuggestionService::statuses(),
            'replyTemplates' => SuggestionService::replyTemplates(),
            'adminFlash' => is_array($adminFlash) ? $adminFlash : null,
            'activeNav' => 'suggestions',
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        $rawId = (string) ($params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Identificador no válido',
                'message' => 'El identificador de sugerencia indicado no es válido.',
            ]);
            return $this->adminRedirect('/merengue/suggestions');
        }

        $suggestionId = (int) $rawId;
        $adminId = (int) $admin['id'];
        $detailUrl = '/merengue/suggestions/' . $suggestionId;

        $csrfKey = (string) $this->config->get('security.csrf_token_key', '_smw_csrf_token');
        if (!$this->csrf->validate($request->postString($csrfKey))) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Sesión del formulario caducada',
                'message' => 'El token de seguridad CSRF no es válido o ha caducado. Inténtalo de nuevo.',
            ]);
            return $this->adminRedirect($detailUrl);
        }

        $rl = $this->rateLimiter->checkAndHit('admin_suggestion_update', 'admin:' . $adminId, self::UPDATE_RATE_LIMIT);
        if (!$rl['allowed']) {
            $this->sessionManager->setFlash('admin_flash', [
                'type' => 'error',
                'title' => 'Demasiadas actualizaciones seguidas',
                'message' => "Por seguridad espera {$rl['retry_after']} segundos antes de guardar más cambios.",
            ]);
            return $this->adminRedirect($detailUrl);
        }

        $outcome = $this->suggestions->updateByAdmin($suggestionId, $adminId, [
            'status' => $request->postString('status', ''),
            'admin_public_reply' => $request->postString('admin_public_reply', ''),
            'admin_internal_note' => $request->postString('admin_internal_note', ''),
            'notify_user' => $request->postString('notify_user', '') === '1',
        ], $request->ip());

        if (!$outcome['ok']) {
            $errorCode = (string) ($outcome['error_code'] ?? '');
            $this->sessionManager->setFlash('admin_flash', [
                'type' => $errorCode === 'NOT_FOUND' ? 'warning' : 'error',
                'title' => 'No se pudieron guardar los cambios',
                'message' => (string) ($outcome['error'] ?? 'Error al actualizar la sugerencia.'),
            ]);
            return $this->adminRedirect($errorCode === 'NOT_FOUND' ? '/merengue/suggestions' : $detailUrl);
        }

        /** @var array<string, mixed> $res */
        $res = $outcome['result'];
        $statuses = SuggestionService::statuses();
        $newStatusLabel = $statuses[(string) ($res['new_status'] ?? 'new')]['admin_label'] ?? (string) ($res['new_status'] ?? '');
        $detailParts = ["Estado actual: {$newStatusLabel}"];
        if (!empty($res['has_public_reply'])) {
            $detailParts[] = 'Respuesta visible guardada para el jugador';
        }
        if (!empty($res['notified_user'])) {
            $detailParts[] = 'Aviso enviado a sus notificaciones (/notifications)';
        }

        $this->sessionManager->setFlash('admin_flash', [
            'type' => 'success',
            'title' => 'Sugerencia actualizada correctamente',
            'message' => "Los cambios de la idea #{$suggestionId} se han guardado.",
            'detail' => implode(' · ', $detailParts) . '.',
        ]);

        return $this->adminRedirect($detailUrl);
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $data
     */
    private function renderAdmin(array $admin, string $template, string $title, array $data, int $status = 200): Response
    {
        $pendingCount = array_key_exists('pendingSuggestionsCount', $data)
            ? (int) $data['pendingSuggestionsCount']
            : $this->suggestions->countNewSuggestions();
        $unreadAdminNotificationsCount = $this->adminNotifications !== null
            ? $this->adminNotifications->unreadCount((int) ($admin['id'] ?? 0))
            : 0;

        $html = $this->view->render($template, array_merge($data, [
            'pageTitle' => $title . ' — Merengue Admin · ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentAdmin' => $admin,
            'csrfField' => $this->csrf->field(),
            'csrfToken' => $this->csrf->token(),
            'activeNav' => (string) ($data['activeNav'] ?? 'suggestions'),
            'loadGraphs' => false,
            'adminFlash' => is_array($data['adminFlash'] ?? null) ? $data['adminFlash'] : null,
            'pendingSuggestionsCount' => $pendingCount,
            'unreadAdminNotificationsCount' => $unreadAdminNotificationsCount,
        ]), 'layouts/admin');

        return Response::html($html, $status, self::ADMIN_HEADERS);
    }

    private function adminRedirect(string $location): Response
    {
        $clean = str_replace(["\r", "\n", "\0"], '', trim($location));
        if ($clean === '' || !str_starts_with($clean, '/') || str_starts_with($clean, '//')) {
            $clean = '/merengue/suggestions';
        }
        return new Response('', 302, array_merge(self::ADMIN_HEADERS, ['Location' => $clean]));
    }
}
