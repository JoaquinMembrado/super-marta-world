<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Config;
use SMW\Core\Response;
use SMW\Services\AuthService;

/**
 * Sirve el HTML aislado de cada minijuego dentro de un iframe sandbox sin allow-same-origin.
 * Inyecta únicamente el SDK estándar de comunicación postMessage (sin cookies ni secretos).
 */
final class GameSandboxController
{
    public function __construct(
        private readonly Config $config,
        private readonly AuthService $auth
    ) {
    }

    /**
     * @param array<string, string> $params
     */
    public function serveModule(array $params): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::html('<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Acceso restringido</title></head><body><p>Debes iniciar sesión para jugar.</p></body></html>', 401);
        }

        $module = strtolower(trim((string) ($params['moduleSlug'] ?? '')));
        if ($module === '' || preg_match('/^[a-z0-9-]+$/', $module) !== 1) {
            return Response::html('<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Módulo no válido</title></head><body><p>Módulo de minijuego no válido.</p></body></html>', 400);
        }

        $phaseCode = '';
        if (array_key_exists('phaseCode', $params)) {
            $phaseCode = strtolower(trim((string) $params['phaseCode']));
            if ($phaseCode === '' || preg_match('/^[a-z0-9-]+$/', $phaseCode) !== 1) {
                return Response::html('<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Fase no válida</title></head><body><p>Fase de minijuego no válida.</p></body></html>', 400);
            }
        }

        $gamesRoot = rtrim((string) $this->config->get('paths.games', ''), '/');
        $moduleDir = $gamesRoot . '/missions/' . $module;
        $moduleFile = null;

        if ($phaseCode !== '') {
            $phaseFile = $moduleDir . '/' . $phaseCode . '.html';
            if (is_file($phaseFile)) {
                $moduleFile = $phaseFile;
            }
        }

        if ($moduleFile === null) {
            $fallbackFile = $moduleDir . '/index.html';
            if (is_file($fallbackFile)) {
                $moduleFile = $fallbackFile;
            }
        }

        if ($moduleFile === null) {
            return Response::html('<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Minijuego no encontrado</title></head><body><p>Este minijuego aún no está disponible.</p></body></html>', 404);
        }

        $html = (string) file_get_contents($moduleFile);
        $sdkPath = $gamesRoot . '/sdk/smw-game-sdk.js';
        if (is_file($sdkPath)) {
            $sdkCode = (string) file_get_contents($sdkPath);
            $sdkTag = "<script>\n" . $sdkCode . "\n</script>\n";
            if (stripos($html, '</head>') !== false) {
                $html = preg_replace('/<\/head>/i', $sdkTag . '</head>', $html, 1) ?? ($sdkTag . $html);
            } else {
                $html = $sdkTag . $html;
            }
        }

        // Política estricta para el iframe sandbox: sin red (connect-src 'none'), sin formularios, solo incrustable en el mismo origen.
        $sandboxCsp = implode('; ', [
            "default-src 'none'",
            "script-src 'unsafe-inline'",
            "style-src 'unsafe-inline'",
            "img-src data:",
            "font-src 'none'",
            "connect-src 'none'",
            "frame-ancestors 'self'",
            "base-uri 'none'",
            "form-action 'none'",
        ]);

        return Response::html($html, 200, [
            'X-Frame-Options' => 'SAMEORIGIN',
            'Content-Security-Policy' => $sandboxCsp,
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
