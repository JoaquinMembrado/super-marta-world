<?php
declare(strict_types=1);

namespace SMW\Controllers;

use PDOException;
use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Services\AuthService;
use SMW\Services\NotificationService;
use SMW\Services\WorldService;

final class WorldController
{
    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AuthService $auth,
        private readonly WorldService $worldService,
        private readonly NotificationService $notifications
    ) {
    }

    public function index(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        try {
            $worlds = $this->worldService->listActiveWorlds((int) $user['id']);
            return $this->renderPage($user, 'world/index', 'Mundos de aventura', [
                'worlds' => $worlds,
                'migrationMissing' => false,
            ]);
        } catch (PDOException) {
            return $this->renderPage($user, 'world/index', 'Mundos de aventura', [
                'worlds' => [],
                'migrationMissing' => true,
            ]);
        }
    }

    /**
     * @param array<string, string> $params
     */
    public function showWorld(array $params): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $worldSlug = (string) ($params['worldSlug'] ?? '');

        try {
            $mapData = $this->worldService->getWorldMapData($worldSlug, (int) $user['id']);
        } catch (PDOException) {
            return $this->renderPage($user, 'world/index', 'Mundos de aventura', [
                'worlds' => [],
                'migrationMissing' => true,
            ]);
        }

        if ($mapData === null) {
            return $this->notFoundResponse($user, 'Mundo no encontrado', 'El mundo solicitado no existe o todavía no está disponible.');
        }

        return $this->renderPage($user, 'world/map', (string) $mapData['world']['name'], [
            'bodyClass' => 'smw-page-world-map',
            'world' => $mapData['world'],
            'missions' => $mapData['missions'],
            'edges' => $mapData['edges'],
            'rewards' => $mapData['rewards'],
            'stats' => $mapData['stats'],
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    public function showMission(array $params): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $worldSlug = (string) ($params['worldSlug'] ?? '');
        $missionSlug = (string) ($params['missionSlug'] ?? '');

        try {
            $detail = $this->worldService->getMissionDetail($worldSlug, $missionSlug, (int) $user['id']);
        } catch (PDOException) {
            return $this->renderPage($user, 'world/index', 'Mundos de aventura', [
                'worlds' => [],
                'migrationMissing' => true,
            ]);
        }

        if ($detail === null) {
            return $this->notFoundResponse($user, 'Misión no encontrada', 'La misión solicitada no existe en este mundo.');
        }

        return $this->renderPage($user, 'missions/detail', (string) $detail['mission']['name'], [
            'world' => $detail['world'],
            'mission' => $detail['mission'],
            'worldStats' => $detail['world_stats'],
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    public function playMission(Request $request, array $params): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $worldSlug = (string) ($params['worldSlug'] ?? '');
        $missionSlug = (string) ($params['missionSlug'] ?? '');
        $requestedPhase = trim($request->queryString('phase', ''));

        $detail = $this->worldService->getMissionDetail($worldSlug, $missionSlug, (int) $user['id']);
        if ($detail === null) {
            return $this->notFoundResponse($user, 'Misión no encontrada', 'La misión solicitada no existe en este mundo.');
        }

        $mission = $detail['mission'];
        if (!$mission['unlocked'] || !$mission['playable']) {
            return Response::redirect('/worlds/' . $worldSlug . '/missions/' . $missionSlug);
        }

        // Elegir fase activa solicitada o la primera fase disponible/en curso (o fase 1 si repite)
        $selectedPhase = null;
        if ($requestedPhase !== '') {
            foreach ($mission['phases'] as $ph) {
                if ((string) $ph['phase_code'] === $requestedPhase && (string) $ph['state'] !== 'locked') {
                    $selectedPhase = $ph;
                    break;
                }
            }
        }

        if ($selectedPhase === null) {
            foreach ($mission['phases'] as $ph) {
                if (in_array((string) $ph['state'], ['available', 'in_progress'], true)) {
                    $selectedPhase = $ph;
                    break;
                }
            }
        }

        if ($selectedPhase === null && $mission['phases'] !== []) {
            $selectedPhase = $mission['phases'][0];
        }

        if ($selectedPhase === null) {
            return Response::redirect('/worlds/' . $worldSlug . '/missions/' . $missionSlug);
        }

        return $this->renderPage($user, 'missions/play', 'Jugar: ' . (string) $mission['name'], [
            'world' => $detail['world'],
            'mission' => $mission,
            'selectedPhase' => $selectedPhase,
            'csrfToken' => $this->csrf->token(),
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $data
     */
    private function renderPage(array $user, string $template, string $title, array $data, int $status = 200): Response
    {
        $unread = $this->notifications->unreadCount((int) $user['id']);
        $html = $this->view->render($template, array_merge($data, [
            'pageTitle' => $title . ' — ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentUser' => $user,
            'csrfField' => $this->csrf->field(),
            'unreadNotifications' => $unread,
        ]));

        return Response::html($html, $status);
    }

    /**
     * @param array<string, mixed> $user
     */
    private function notFoundResponse(array $user, string $title, string $message): Response
    {
        return $this->renderPage($user, 'pages/error', $title, [
            'statusCode' => 404,
            'title' => $title,
            'publicMessage' => $message,
            'debugDetails' => null,
        ], 404);
    }
}
