<?php
declare(strict_types=1);

use SMW\Controllers\HealthController;
use SMW\Controllers\HomeController;
use SMW\Controllers\PlaceholderController;
use SMW\Core\Config;
use SMW\Core\Database;
use SMW\Core\ErrorHandler;
use SMW\Core\Logger;
use SMW\Core\Request;
use SMW\Core\Response;
use SMW\Core\Router;
use SMW\Core\View;
use SMW\Security\Csrf;
use SMW\Security\SecurityHeaders;
use SMW\Security\SessionManager;

/**
 * Punto de entrada público de Super Marta World (html/index.php).
 * Todo el núcleo privado reside dentro de html/smw_core/, blindado frente a acceso HTTP directo
 * mediante html/.htaccess, html/smw_core/.htaccess e index.php (403) en cada carpeta interna.
 */

$projectRoot = __DIR__ . '/smw_core';

if (!is_file($projectRoot . '/config/config.example.php') || !is_dir($projectRoot . '/app')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('No se ha localizado el núcleo de Super Marta World (smw_core).');
}

spl_autoload_register(static function (string $class) use ($projectRoot): void {
    $prefix = 'SMW\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relativeClass = substr($class, strlen($prefix));
    $file = $projectRoot . '/app/' . str_replace('\\', '/', $relativeClass) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$config = Config::load($projectRoot . '/config');

$timezone = (string) $config->get('app.timezone', 'Europe/Madrid');
if ($timezone !== '') {
    @date_default_timezone_set($timezone);
}

$logger = new Logger($config);
$errorHandler = new ErrorHandler($config, $logger);
$errorHandler->register();

$request = Request::fromGlobals();
$isHttps = $request->isHttps();

if ((bool) $config->get('security.force_https', true) && !$isHttps && $config->isProduction()) {
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'www.super-marta-world.com');
    $cleanHost = preg_replace('/[^a-zA-Z0-9.-]/', '', $host) ?: 'www.super-marta-world.com';
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    header('Location: https://' . $cleanHost . $uri, true, 301);
    exit;
}

$securityHeaders = new SecurityHeaders($config);
$securityHeaders->apply($isHttps);

$sessionManager = new SessionManager($config);
$sessionManager->start($isHttps);

$csrf = new Csrf($config);
$database = new Database($config, $logger);
$view = new View((string) $config->get('paths.views', $projectRoot . '/views'), $config);

$homeController = new HomeController($config, $view, $csrf);
$healthController = new HealthController($config, $database);
$placeholderController = new PlaceholderController();

$router = new Router();

// Rutas de Fase 1
$router->get('/', static fn (Request $req): Response => $homeController->index($req));
$router->get('/infra/salud', static fn (Request $req): Response => $healthController->check($req));

// Rutas reservadas para fases posteriores (estructura lista, sin lógica de negocio)
$router->get('/api/v1/estado', static fn (Request $req, array $params): Response => $placeholderController->apiNotReady($req, $params));
$router->get('/merengue', static fn (Request $req, array $params): Response => $placeholderController->adminNotReady($req, $params));

$response = $router->dispatch($request, static function (int $statusCode, string $path, array $params, array $allowedMethods) use ($view, $config): Response {
    $headers = $statusCode === 405 && $allowedMethods !== []
        ? ['Allow' => implode(', ', $allowedMethods)]
        : [];

    $title = $statusCode === 405 ? 'Método no permitido' : 'Mapa sin explorar (404)';
    $message = $statusCode === 405
        ? 'Este método HTTP no está habilitado para la ruta solicitada.'
        : 'La ruta que buscas no existe en este tramo del mapa.';

    $html = $view->render('pages/error', [
        'pageTitle' => $title . ' — ' . (string) $config->get('app.name', 'Super Marta World'),
        'statusCode' => $statusCode,
        'title' => $title,
        'publicMessage' => $message,
        'debugDetails' => $config->isDebug() ? "Ruta solicitada: {$path}" : null,
    ]);

    return Response::html($html, $statusCode, $headers);
});

$response->send();
