<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Core\Request;
use SMW\Core\Response;

final class HealthController
{
    public function __construct(
        private readonly Config $config,
        private readonly Database $database
    ) {
    }

    public function check(Request $request): Response
    {
        $dbConnected = $this->database->ping();

        return Response::json([
            'success' => true,
            'data' => [
                'service' => (string) $this->config->get('app.name', 'Super Marta World'),
                'phase' => (string) $this->config->get('app.phase', 'Fase 2 — Usuarios y Social'),
                'php_version' => PHP_VERSION,
                'https' => $request->isHttps(),
                'database_connected' => $dbConnected,
            ],
            'error' => null,
        ], $dbConnected ? 200 : 503);
    }
}
