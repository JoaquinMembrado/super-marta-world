<?php
declare(strict_types=1);

namespace SMW\Controllers;

use PDOException;
use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Services\AdminAnalyticsService;
use SMW\Services\AdminAuthService;
use SMW\Services\AuditLogger;

final class AdminUsersController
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
        private readonly AdminAnalyticsService $analytics,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->adminRedirect('/merengue/login');
        }

        try {
            $kpis = $this->analytics->getGlobalKpis();
            $listing = $this->analytics->listUsers([
                'q' => $request->queryString('q', ''),
                'status' => $request->queryString('status', 'all'),
                'activity' => $request->queryString('activity', 'all'),
                'sort' => $request->queryString('sort', 'playtime'),
                'dir' => $request->queryString('dir', 'desc'),
                'per_page' => $request->queryString('per_page', '25'),
                'page' => (int) $request->queryString('page', '1'),
            ]);
        } catch (PDOException) {
            return $this->renderAdmin($admin, 'admin/error', 'Migración pendiente', [
                'statusCode' => 503,
                'title' => 'Esquema de analítica pendiente',
                'message' => 'Importa las migraciones 007_admin_panel_and_user_analytics.sql y 008_replace_age_with_birth_date.sql en phpMyAdmin para habilitar el esquema de analítica y cumpleaños.',
                'showLoginLink' => false,
            ], 503);
        }

        return $this->renderAdmin($admin, 'admin/users_index', 'Usuarios y analítica', [
            'kpis' => $kpis,
            'users' => $listing['users'],
            'filters' => $listing['filters'],
            'pagination' => $listing['pagination'],
            'contentTotals' => $listing['content_totals'],
            'activeNav' => 'users',
            'loadGraphs' => false,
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
            return $this->renderAdmin($admin, 'admin/error', 'Usuario no encontrado', [
                'statusCode' => 404,
                'title' => 'Jugador no encontrado',
                'message' => 'El identificador de usuario indicado no es válido.',
                'showLoginLink' => false,
            ], 404);
        }

        $userId = (int) $rawId;
        $detail = $this->analytics->getUserDetail($userId);
        if ($detail === null) {
            return $this->renderAdmin($admin, 'admin/error', 'Usuario no encontrado', [
                'statusCode' => 404,
                'title' => 'Jugador no encontrado',
                'message' => 'No existe ningún usuario con ese identificador en la base de datos.',
                'showLoginLink' => false,
            ], 404);
        }

        $this->audit->logAdmin(
            (int) $admin['id'],
            'admin_user_detail_viewed',
            'user',
            (string) $userId,
            ['player_id' => (string) $detail['user']['player_id']],
            $request->ip()
        );

        return $this->renderAdmin($admin, 'admin/user_detail', (string) $detail['user']['nickname'] . ' · Ficha', [
            'detail' => $detail,
            'activeNav' => 'users',
            'loadGraphs' => true,
        ]);
    }

    /**
     * Endpoint JSON: GET /merengue/api/users/{id}/invitation-graph?mode=lineage|global
     *
     * @param array<string, string> $params
     */
    public function invitationGraph(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->jsonError(401, 'UNAUTHENTICATED', 'Acceso administrativo requerido.');
        }

        $rawId = (string) ($params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            return $this->jsonError(400, 'INVALID_USER_ID', 'Identificador de usuario no válido.');
        }

        $userId = (int) $rawId;
        $mode = $request->queryString('mode', 'lineage');
        $graph = $this->analytics->getInvitationGraph($userId, $mode);
        if ($graph === null) {
            return $this->jsonError(404, 'USER_NOT_FOUND', 'Usuario no encontrado.');
        }

        $this->audit->logAdmin(
            (int) $admin['id'],
            'admin_invitation_graph_viewed',
            'user',
            (string) $userId,
            ['mode' => (string) $graph['mode']],
            $request->ip()
        );

        return Response::json([
            'success' => true,
            'data' => $graph,
            'error' => null,
        ], 200, self::ADMIN_HEADERS);
    }

    /**
     * Endpoint JSON: GET /merengue/api/users/{id}/friendship-graph?depth=1|2|all&include_pending=0|1&include_blocks=0|1
     *
     * @param array<string, string> $params
     */
    public function friendshipGraph(Request $request, array $params): Response
    {
        $admin = $this->adminAuth->currentAdmin();
        if ($admin === null) {
            return $this->jsonError(401, 'UNAUTHENTICATED', 'Acceso administrativo requerido.');
        }

        $rawId = (string) ($params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            return $this->jsonError(400, 'INVALID_USER_ID', 'Identificador de usuario no válido.');
        }

        $userId = (int) $rawId;
        $depth = $request->queryString('depth', '1');
        $includePending = in_array(strtolower($request->queryString('include_pending', '0')), ['1', 'true', 'yes'], true);
        $includeBlocks = in_array(strtolower($request->queryString('include_blocks', '0')), ['1', 'true', 'yes'], true);

        $graph = $this->analytics->getFriendshipGraph($userId, $depth, $includePending, $includeBlocks);
        if ($graph === null) {
            return $this->jsonError(404, 'USER_NOT_FOUND', 'Usuario no encontrado.');
        }

        $this->audit->logAdmin(
            (int) $admin['id'],
            'admin_friendship_graph_viewed',
            'user',
            (string) $userId,
            [
                'depth' => (string) $graph['depth'],
                'include_pending' => $includePending,
                'include_blocks' => $includeBlocks,
            ],
            $request->ip()
        );

        return Response::json([
            'success' => true,
            'data' => $graph,
            'error' => null,
        ], 200, self::ADMIN_HEADERS);
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $data
     */
    private function renderAdmin(array $admin, string $template, string $title, array $data, int $status = 200): Response
    {
        $html = $this->view->render($template, array_merge($data, [
            'pageTitle' => $title . ' — Merengue Admin · ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentAdmin' => $admin,
            'csrfField' => $this->csrf->field(),
            'activeNav' => (string) ($data['activeNav'] ?? 'users'),
            'loadGraphs' => (bool) ($data['loadGraphs'] ?? false),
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

    private function jsonError(int $status, string $code, string $message): Response
    {
        return Response::json([
            'success' => false,
            'data' => null,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status, self::ADMIN_HEADERS);
    }
}
