<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Security\SessionManager;
use SMW\Services\AuthService;
use SMW\Services\NotificationService;
use SMW\Services\RateLimiter;
use SMW\Services\SocialService;

final class FriendshipController
{
    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AuthService $auth,
        private readonly SocialService $social,
        private readonly NotificationService $notifications,
        private readonly RateLimiter $rateLimiter,
        private readonly SessionManager $session
    ) {
    }

    public function index(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $flash = $this->session->pullFlash('friends_flash', []);
        $flashArr = is_array($flash) ? $flash : [];

        return $this->renderFriends($user, [
            'searchQuery' => '',
            'searchResult' => null,
            'errors' => is_array($flashArr['errors'] ?? null) ? $flashArr['errors'] : [],
            'notices' => is_array($flashArr['notices'] ?? null) ? $flashArr['notices'] : [],
        ]);
    }

    public function search(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $userId = (int) $user['id'];
        $query = $request->postString('player_id');

        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderFriends($user, [
                'searchQuery' => $query,
                'searchResult' => null,
                'errors' => ['La sesión del formulario ha caducado. Vuelve a intentarlo.'],
                'notices' => [],
            ], 419);
        }

        $rl = $this->rateLimiter->checkAndHit('player_search', 'user:' . $userId . '|' . $request->ip());
        if (!$rl['allowed']) {
            return $this->renderFriends($user, [
                'searchQuery' => $query,
                'searchResult' => null,
                'errors' => ["Has realizado demasiadas búsquedas. Espera {$rl['retry_after']} segundos."],
                'notices' => [],
            ], 429);
        }

        $res = $this->social->searchByPlayerId($userId, $query);
        if (!$res['ok']) {
            return $this->renderFriends($user, [
                'searchQuery' => $query,
                'searchResult' => null,
                'errors' => [(string) ($res['error'] ?? 'No se ha podido realizar la búsqueda.')],
                'notices' => [],
            ]);
        }

        return $this->renderFriends($user, [
            'searchQuery' => $query,
            'searchResult' => $res['result'] ?? null,
            'errors' => [],
            'notices' => [],
        ]);
    }

    public function sendRequest(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $userId = (int) $user['id'];
        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderFriends($user, ['searchQuery' => '', 'searchResult' => null, 'errors' => ['Sesión caducada.'], 'notices' => []], 419);
        }

        $rl = $this->rateLimiter->checkAndHit('friendship_request', 'user:' . $userId);
        if (!$rl['allowed']) {
            return $this->renderFriends($user, ['searchQuery' => '', 'searchResult' => null, 'errors' => ["Has enviado demasiadas solicitudes. Espera {$rl['retry_after']} segundos."], 'notices' => []], 429);
        }

        $targetId = (int) $request->post('target_user_id', 0);
        $res = $this->social->sendRequest($userId, $targetId, $request->ip());

        $this->session->setFlash('friends_flash', [
            'errors' => $res['ok'] ? [] : [(string) ($res['error'] ?? 'No se pudo enviar la solicitud.')],
            'notices' => $res['ok'] ? [(string) ($res['info'] ?? 'Solicitud de amistad enviada.')] : [],
        ]);

        return Response::redirect('/friends');
    }

    public function acceptRequest(Request $request): Response
    {
        return $this->handleRequestAction($request, 'accept');
    }

    public function rejectRequest(Request $request): Response
    {
        return $this->handleRequestAction($request, 'reject');
    }

    public function cancelRequest(Request $request): Response
    {
        return $this->handleRequestAction($request, 'cancel');
    }

    public function removeFriend(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderFriends($user, ['searchQuery' => '', 'searchResult' => null, 'errors' => ['Sesión caducada.'], 'notices' => []], 419);
        }

        $friendId = (int) $request->post('friend_user_id', 0);
        $res = $this->social->removeFriend((int) $user['id'], $friendId, $request->ip());

        $this->session->setFlash('friends_flash', [
            'errors' => $res['ok'] ? [] : [(string) ($res['error'] ?? 'No se pudo eliminar la amistad.')],
            'notices' => $res['ok'] ? ['Amistad eliminada.'] : [],
        ]);

        return Response::redirect('/friends');
    }

    public function showBlocks(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $flash = $this->session->pullFlash('blocks_flash', []);
        $flashArr = is_array($flash) ? $flash : [];

        return $this->renderBlocks(
            $user,
            is_array($flashArr['errors'] ?? null) ? $flashArr['errors'] : [],
            is_array($flashArr['notices'] ?? null) ? $flashArr['notices'] : []
        );
    }

    public function addBlock(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderBlocks($user, ['Sesión caducada.'], [], 419);
        }

        $targetId = (int) $request->post('target_user_id', 0);
        $res = $this->social->blockUser((int) $user['id'], $targetId, $request->ip());

        $this->session->setFlash('blocks_flash', [
            'errors' => $res['ok'] ? [] : [(string) ($res['error'] ?? 'No se pudo bloquear al jugador.')],
            'notices' => $res['ok'] ? ['Jugador bloqueado. Se han eliminado amistades o solicitudes pendientes entre ambos.'] : [],
        ]);

        return Response::redirect('/blocks');
    }

    public function removeBlock(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderBlocks($user, ['Sesión caducada.'], [], 419);
        }

        $targetId = (int) $request->post('target_user_id', 0);
        $res = $this->social->unblockUser((int) $user['id'], $targetId, $request->ip());

        $this->session->setFlash('blocks_flash', [
            'errors' => $res['ok'] ? [] : [(string) ($res['error'] ?? 'No se pudo desbloquear al jugador.')],
            'notices' => $res['ok'] ? ['Jugador desbloqueado.'] : [],
        ]);

        return Response::redirect('/blocks');
    }

    private function handleRequestAction(Request $request, string $action): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            return $this->renderFriends($user, ['searchQuery' => '', 'searchResult' => null, 'errors' => ['Sesión caducada.'], 'notices' => []], 419);
        }

        $requestId = (int) $request->post('request_id', 0);
        $userId = (int) $user['id'];

        $res = match ($action) {
            'accept' => $this->social->acceptRequest($userId, $requestId, $request->ip()),
            'reject' => $this->social->rejectRequest($userId, $requestId, $request->ip()),
            'cancel' => $this->social->cancelRequest($userId, $requestId, $request->ip()),
            default => ['ok' => false, 'error' => 'Acción no válida.'],
        };

        $noticeText = match ($action) {
            'accept' => 'Solicitud de amistad aceptada.',
            'reject' => 'Solicitud rechazada.',
            'cancel' => 'Solicitud cancelada.',
            default => 'Operación completada.',
        };

        $this->session->setFlash('friends_flash', [
            'errors' => $res['ok'] ? [] : [(string) ($res['error'] ?? 'No se ha podido completar la acción.')],
            'notices' => $res['ok'] ? [$noticeText] : [],
        ]);

        return Response::redirect('/friends');
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $extra
     */
    private function renderFriends(array $user, array $extra, int $status = 200): Response
    {
        $userId = (int) $user['id'];
        $html = $this->view->render('friends/index', array_merge($extra, [
            'pageTitle' => 'Amigos y solicitudes — ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentUser' => $user,
            'csrfField' => $this->csrf->field(),
            'friends' => $this->social->listFriends($userId),
            'incomingRequests' => $this->social->listIncomingRequests($userId),
            'sentRequests' => $this->social->listSentRequests($userId),
            'unreadNotifications' => $this->notifications->unreadCount($userId),
        ]));

        return Response::html($html, $status);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<int, string> $errors
     * @param array<int, string> $notices
     */
    private function renderBlocks(array $user, array $errors, array $notices, int $status = 200): Response
    {
        $userId = (int) $user['id'];
        $html = $this->view->render('friends/blocks', [
            'pageTitle' => 'Bloqueos — ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentUser' => $user,
            'csrfField' => $this->csrf->field(),
            'blockedUsers' => $this->social->listBlockedUsers($userId),
            'errors' => $errors,
            'notices' => $notices,
            'unreadNotifications' => $this->notifications->unreadCount($userId),
        ]);

        return Response::html($html, $status);
    }
}
