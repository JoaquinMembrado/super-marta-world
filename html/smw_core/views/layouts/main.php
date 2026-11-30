<?php
declare(strict_types=1);
/** @var string $pageTitle */
/** @var string $content */
/** @var string|null $bodyClass */
/** @var bool|null $hideHeader */
/** @var array<string, string>|null $ogMeta */
/** @var array<int, string>|null $extraStyles */
/** @var array<int, string>|null $extraScripts */
/** @var array<string, mixed>|null $currentUser */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$extraBodyClass = trim((string) ($bodyClass ?? ''));
$bodyClassAttr = 'smw-body' . ($extraBodyClass !== '' ? ' ' . $extraBodyClass : '');
$showHeader = empty($hideHeader);
$isUserLoggedIn = !empty($currentUser) && is_array($currentUser);
$telemetryEnabled = $isUserLoggedIn && (bool) $config->get('telemetry.enabled', true);
$telemetryInterval = max(15, min(300, (int) $config->get('telemetry.heartbeat_interval_seconds', 60)));
$telemetryCsrfToken = '';
if ($telemetryEnabled) {
    $telemetryCsrfToken = is_string($csrfToken ?? null) && $csrfToken !== ''
        ? $csrfToken
        : (new \SMW\Security\Csrf($config))->token();
}
$footerIdeasHref = '/ideas';
if ($isUserLoggedIn) {
    $safeFromPath = \SMW\Services\SuggestionService::sanitizeInternalFromPath((string) ($_SERVER['REQUEST_URI'] ?? ''));
    if ($safeFromPath !== '') {
        $footerIdeasHref = '/ideas?from=' . rawurlencode($safeFromPath);
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= $e($pageTitle ?? 'Super Marta World') ?></title>
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#152b59">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Super Marta">
    <?php if ($telemetryEnabled && $telemetryCsrfToken !== ''): ?>
        <meta name="smw-csrf" content="<?= $e($telemetryCsrfToken) ?>">
    <?php endif; ?>
    <link rel="icon" type="image/svg+xml" href="/assets/images/merengue-cap.svg">
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/icons/apple-touch-icon-180.png">
    <link rel="stylesheet" href="/assets/css/smw-base.css">
    <link rel="stylesheet" href="/assets/css/smw-phase2.css">
    <link rel="stylesheet" href="/assets/css/smw-world.css">
    <link rel="stylesheet" href="/assets/css/smw-pwa.css">
    <?php if (!empty($extraStyles) && is_array($extraStyles)): ?>
        <?php foreach ($extraStyles as $styleHref): ?>
            <?php if (is_string($styleHref) && str_starts_with($styleHref, '/assets/')): ?>
                <link rel="stylesheet" href="<?= $e($styleHref) ?>">
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
    <?php if (!empty($ogMeta) && is_array($ogMeta)): ?>
        <?php foreach ($ogMeta as $ogProp => $ogContent): ?>
            <?php if (is_string($ogProp) && $ogProp !== '' && is_scalar($ogContent) && (string) $ogContent !== ''): ?>
                <meta property="<?= $e($ogProp) ?>" content="<?= $e((string) $ogContent) ?>">
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</head>
<body class="<?= $e($bodyClassAttr) ?>"<?= $telemetryEnabled ? ' data-telemetry-interval="' . $telemetryInterval . '"' : '' ?>>
    <div class="smw-sky-layer" aria-hidden="true"></div>
    <?php if ($showHeader): ?>
        <?php require dirname(__DIR__) . '/components/header.php'; ?>
    <?php endif; ?>
    <main class="smw-main smw-container">
        <?= $content ?>
    </main>
    <footer class="smw-footer">
        <div class="smw-container smw-footer-inner">
            <span>Super Marta World · Universo de Aventuras</span>
            <?php if ($isUserLoggedIn): ?>
                <a href="<?= $e($footerIdeasHref) ?>" class="smw-footer-ideas-link">💡 ¿Tienes una idea para mejorar el juego?</a>
            <?php endif; ?>
            <span>Privacidad por defecto · Sin chat abierto</span>
        </div>
    </footer>
    <script src="/assets/js/smw-base.js" defer></script>
    <script src="/assets/js/smw-pwa.js" defer></script>
    <?php if ($telemetryEnabled): ?>
        <script src="/assets/js/smw-telemetry.js" defer></script>
    <?php endif; ?>
    <?php if (!empty($extraScripts) && is_array($extraScripts)): ?>
        <?php foreach ($extraScripts as $scriptSrc): ?>
            <?php if (is_string($scriptSrc) && str_starts_with($scriptSrc, '/assets/')): ?>
                <script src="<?= $e($scriptSrc) ?>" defer></script>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
