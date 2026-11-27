<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Config;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\View;
use SMW\Security\Csrf;

final class HomeController
{
    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly Csrf $csrf
    ) {
    }

    public function index(Request $request): Response
    {
        $html = $this->view->render('pages/home', [
            'pageTitle' => (string) $this->config->get('app.name', 'Super Marta World') . ' — Base de Infraestructura',
            'appName' => (string) $this->config->get('app.name', 'Super Marta World'),
            'phaseLabel' => (string) $this->config->get('app.phase', 'Fase 1 — Infraestructura'),
            'csrfToken' => $this->csrf->token(),
        ]);

        return Response::html($html, 200);
    }
}
