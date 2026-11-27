<?php
declare(strict_types=1);

use SMW\Core\Config;
use SMW\Security\Sanitizer;

/** @var Config $config */
/** @var string $content */
/** @var string|null $pageTitle */

$appName = (string) $config->get('app.name', 'Super Marta World');
$title = $pageTitle ?? $appName;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= Sanitizer::html($title) ?></title>
    <link rel="stylesheet" href="/assets/css/smw-base.css">
</head>
<body class="smw-body">
    <div class="smw-sky-layer" aria-hidden="true"></div>
    <div class="smw-shell">
        <?= $view->component('header', ['appName' => $appName]) ?>
        <main class="smw-main">
            <?= $content ?>
        </main>
        <footer class="smw-footer">
            <p class="smw-footer__text">
                <strong><?= Sanitizer::html($appName) ?></strong> — Entorno de infraestructura inicial (Fase 1).
                Diseño centrado en el bienestar, la privacidad y el juego libre sin presiones.
            </p>
        </footer>
    </div>
    <script src="/assets/js/smw-base.js" defer></script>
</body>
</html>
