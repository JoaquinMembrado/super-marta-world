<?php
declare(strict_types=1);
/** @var string $pageTitle */
/** @var string $content */
/** @var array<string, mixed>|null $currentAdmin */
/** @var string $csrfField */
/** @var string $activeNav */
/** @var bool $loadGraphs */
/** @var array<string, mixed>|null $adminFlash */
/** @var int|null $pendingSuggestionsCount */
/** @var int|null $unreadAdminNotificationsCount */
/** @var string|null $csrfToken */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$isAuthenticated = is_array($currentAdmin ?? null);
$navActive = (string) ($activeNav ?? '');
$shouldLoadGraphs = !empty($loadGraphs);
$pendingIdeasCount = max(0, (int) ($pendingSuggestionsCount ?? 0));
$unreadAlertsCount = max(0, (int) ($unreadAdminNotificationsCount ?? 0));
$metaCsrfToken = is_string($csrfToken ?? null) ? (string) $csrfToken : '';
$flash = is_array($adminFlash ?? null) ? $adminFlash : null;
$flashType = $flash !== null ? (string) ($flash['type'] ?? 'info') : 'info';
if ($flashType === 'error') {
    $flashType = 'danger';
}
if (!in_array($flashType, ['success', 'danger', 'warning', 'info'], true)) {
    $flashType = 'info';
}
$flashRole = in_array($flashType, ['danger', 'warning'], true) ? 'alert' : 'status';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0f172a">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Merengue">
    <?php if ($isAuthenticated && $metaCsrfToken !== ''): ?>
        <meta name="smw-admin-csrf" content="<?= $e($metaCsrfToken) ?>">
    <?php endif; ?>
    <title><?= $e($pageTitle ?? 'Merengue — Administración · Super Marta World') ?></title>
    <link rel="manifest" href="/merengue/manifest.webmanifest">
    <link rel="icon" type="image/png" sizes="192x192" href="/assets/icons/admin/icon-192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/icons/admin/apple-touch-icon-180.png">
    <link rel="stylesheet" href="/assets/css/smw-admin.css">
</head>
<body class="adm-body<?= $isAuthenticated ? '' : ' adm-body--auth' ?>"
      data-admin-authenticated="<?= $isAuthenticated ? '1' : '0' ?>"
      data-admin-unread-url="/merengue/api/notifications/unread-count"
      data-admin-unread-initial="<?= $unreadAlertsCount ?>">
    <header class="adm-topbar">
        <div class="adm-container adm-topbar-inner">
            <a href="<?= $isAuthenticated ? '/merengue/users' : '/merengue/login' ?>" class="adm-brand">
                <img src="/assets/images/merengue-cap.svg" alt="" width="28" height="28" class="adm-brand-icon">
                <span class="adm-brand-text">
                    <strong>Merengue</strong>
                    <small>Panel de Administración · Super Marta World</small>
                </span>
            </a>

            <?php if ($isAuthenticated): ?>
                <nav class="adm-nav" aria-label="Navegación administrativa">
                    <a href="/merengue/users" class="adm-nav-link<?= $navActive === 'users' ? ' is-active' : '' ?>">
                        Usuarios y analítica
                    </a>
                    <a href="/merengue/connections" class="adm-nav-link<?= $navActive === 'connections' ? ' is-active' : '' ?>">
                        📱 Conexiones
                    </a>
                    <a href="/merengue/invitations" class="adm-nav-link<?= $navActive === 'invitations' ? ' is-active' : '' ?>">
                        🎟️ Invitaciones
                    </a>
                    <a href="/merengue/levels" class="adm-nav-link<?= $navActive === 'levels' ? ' is-active' : '' ?>">
                        🔓 Niveles
                    </a>
                    <a href="/merengue/suggestions" class="adm-nav-link<?= $navActive === 'suggestions' ? ' is-active' : '' ?>">
                        💡 Buzón de ideas<?php if ($pendingIdeasCount > 0): ?> <span class="adm-nav-badge" title="<?= $pendingIdeasCount ?> sin leer"><?= $pendingIdeasCount ?></span><?php endif; ?>
                    </a>
                    <a href="/merengue/notifications" class="adm-nav-link<?= $navActive === 'notifications' ? ' is-active' : '' ?>">
                        🔔 Alertas <span class="adm-nav-badge adm-nav-badge--alerts" data-admin-unread-badge<?= $unreadAlertsCount === 0 ? ' hidden' : '' ?> title="<?= $unreadAlertsCount ?> alertas sin leer"><?= $unreadAlertsCount ?></span>
                    </a>
                    <a href="/" class="adm-nav-link adm-nav-link--muted">
                        Ir a la web ↗
                    </a>
                </nav>

                <div class="adm-session-bar">
                    <div class="adm-session-meta">
                        <span class="adm-session-name"><?= $e($currentAdmin['display_name'] ?? 'Admin') ?></span>
                        <span class="adm-session-email"><?= $e($currentAdmin['email'] ?? '') ?></span>
                    </div>
                    <form method="post" action="/merengue/logout" class="adm-logout-form">
                        <?= $csrfField ?>
                        <button type="submit" class="adm-btn adm-btn-ghost adm-btn-sm">Cerrar sesión</button>
                    </form>
                </div>
            <?php else: ?>
                <div class="adm-session-bar">
                    <a href="/" class="adm-btn adm-btn-ghost adm-btn-sm">← Volver al juego</a>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <main class="adm-main adm-container">
        <?php if ($flash !== null): ?>
            <div class="adm-alert adm-alert-<?= $e($flashType) ?> adm-flash-banner" role="<?= $e($flashRole) ?>">
                <?php if (!empty($flash['title'])): ?>
                    <strong class="adm-flash-title"><?= $e($flash['title']) ?></strong>
                <?php endif; ?>
                <?php if (!empty($flash['message'])): ?>
                    <p><?= $e($flash['message']) ?></p>
                <?php endif; ?>
                <?php if (!empty($flash['detail'])): ?>
                    <p class="adm-flash-detail"><?= $e($flash['detail']) ?></p>
                <?php endif; ?>
                <?php if (!empty($flash['errors']) && is_array($flash['errors'])): ?>
                    <ul>
                        <?php foreach ($flash['errors'] as $flashErr): ?>
                            <li><?= $e($flashErr) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?= $content ?>
    </main>

    <footer class="adm-footer">
        <div class="adm-container adm-footer-inner">
            <span>Merengue · Super Marta World · Zona restringida (noindex)</span>
            <span>Datos de menores protegidos · Uso exclusivo de supervisión responsable</span>
        </div>
    </footer>

    <script src="/assets/js/smw-admin.js" defer></script>
    <script src="/assets/js/smw-admin-push.js" defer></script>
    <?php if ($shouldLoadGraphs): ?>
        <script src="/assets/js/smw-admin-graphs.js" defer></script>
    <?php endif; ?>
</body>
</html>
