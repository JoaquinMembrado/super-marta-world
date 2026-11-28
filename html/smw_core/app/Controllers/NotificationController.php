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

final class NotificationController
{
    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AuthService $auth,
        private readonly NotificationService $notifications,
        private readonly SessionManager $session
    ) {
    }

    public function index(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $notice = $this->session->pullFlash('notifications_notice', null);
        $userId = (int) $user['id'];
        $html = $this->view->render('notifications/index', [
            'pageTitle' => 'Notificaciones — ' . (string) $this->config->get('app.name', 'Super Marta World'),
            'currentUser' => $user,
            'csrfField' => $this->csrf->field(),
            'notifications' => $this->notifications->listForUser($userId, 40),
            'unreadNotifications' => $this->notifications->unreadCount($userId),
            'notice' => is_string($notice) ? $notice : null,
        ]);

        return Response::html($html);
    }

    public function markRead(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $userId = (int) $user['id'];
        if (!$this->csrf->verify($request->postString((string) $this->config->get('security.csrf_token_key', '_smw_csrf_token')))) {
            $html = $this->view->render('notifications/index', [
                'pageTitle' => 'Notificaciones — ' . (string) $this->config->get('app.name', 'Super Marta World'),
                'currentUser' => $user,
                'csrfField' => $this->csrf->field(),
                'notifications' => $this->notifications->listForUser($userId, 40),
                'unreadNotifications' => $this->notifications->unreadCount($userId),
                'notice' => 'La sesión del formulario ha caducado. Vuelve a intentarlo.',
            ]);
            return Response::html($html, 419);
        }

        $rawId = trim($request->postString('notification_id'));
        $notifId = ($rawId !== '' && $rawId !== 'all') ? (int) $rawId : null;
        $this->notifications->markRead($userId, $notifId);
        $this->session->setFlash('notifications_notice', 'Notificaciones actualizadas.');

        return Response::redirect('/notifications');
    }
}
