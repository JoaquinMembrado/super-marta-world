<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Services\AuthService;
use SMW\Services\NotificationService;

final class HomeController
{
    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly AuthService $auth,
        private readonly NotificationService $notifications
    ) {
    }

    public function index(Request $request): Response
    {
        $currentUser = $this->auth->currentUser();
        if ($currentUser !== null) {
            return Response::redirect('/worlds/tenerife');
        }

        $html = $this->view->render('pages/home', [
            'pageTitle' => (string) $this->config->get('app.name', 'Super Marta World') . ' — Universo de Aventuras',
            'appName' => (string) $this->config->get('app.name', 'Super Marta World'),
            'phaseLabel' => (string) $this->config->get('app.phase', 'Fase 3 — Mundo Tenerife y Minijuegos'),
            'csrfToken' => $this->csrf->token(),
            'csrfField' => $this->csrf->field(),
            'currentUser' => null,
            'unreadNotifications' => 0,
        ]);

        return Response::html($html, 200);
    }
}
