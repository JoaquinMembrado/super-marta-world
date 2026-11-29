<?php
declare(strict_types=1);
/** @var array<string, mixed>|null $currentUser */
/** @var string|null $csrfField */
/** @var int|null $unreadNotifications */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$unread = (int) ($unreadNotifications ?? 0);
$isLoggedIn = !empty($currentUser) && is_array($currentUser);
// Mantener la ruta /worlds disponible para futuros mundos; ocultar la pestaña mientras solo exista Tenerife.
$showWorldsTab = false;
$headerIdeasHref = '/ideas';
if ($isLoggedIn) {
    $safeHeaderFrom = \SMW\Services\SuggestionService::sanitizeInternalFromPath((string) ($_SERVER['REQUEST_URI'] ?? ''));
    if ($safeHeaderFrom !== '') {
        $headerIdeasHref = '/ideas?from=' . rawurlencode($safeHeaderFrom);
    }
}
?>
<header class="smw-header">
    <div class="smw-container smw-header-inner">
        <a href="<?= $isLoggedIn ? '/worlds/tenerife' : '/' ?>" class="smw-brand">
            <img src="/assets/images/merengue-cap.svg" alt="" class="smw-brand-icon" width="34" height="34">
            <span>Super Marta World</span>
        </a>
        <button type="button"
                class="smw-btn smw-btn-ghost smw-btn-sm smw-nav-toggle"
                aria-expanded="false"
                aria-controls="smw-main-nav"
                data-nav-toggle="smw-main-nav">
            Menú
        </button>
        <nav id="smw-main-nav" class="smw-nav" aria-label="Navegación principal">
            <?php if ($isLoggedIn): ?>
                <a href="/worlds/tenerife" class="smw-nav-link smw-nav-link--highlight">🗺️ Tenerife</a>
                <?php if ($showWorldsTab): ?>
                    <a href="/worlds" class="smw-nav-link">Mundos</a>
                <?php endif; ?>
                <a href="/notifications" class="smw-nav-link">
                    🔔 Avisos<?php if ($unread > 0): ?> <span class="smw-badge"><?= $unread ?></span><?php endif; ?>
                </a>
                <div class="smw-dropdown">
                    <button type="button"
                            class="smw-nav-link smw-dropdown-trigger"
                            aria-expanded="false"
                            aria-controls="smw-profile-menu"
                            data-dropdown-toggle="smw-profile-menu">
                        <img src="/assets/images/merengue-cap.svg" alt="" class="smw-nav-mini-icon" width="20" height="20">
                        <span>Perfil</span>
                        <span aria-hidden="true">▾</span>
                    </button>
                    <div id="smw-profile-menu" class="smw-dropdown-menu" hidden>
                        <div class="smw-dropdown-header">
                            <strong><?= $e($currentUser['nickname'] ?? 'Jugador') ?></strong>
                            <small><?= $e($currentUser['player_id'] ?? '') ?></small>
                        </div>
                        <a href="/profile" class="smw-dropdown-item">👤 Mi perfil</a>
                        <a href="/friends" class="smw-dropdown-item">🤝 Amigos</a>
                        <a href="/invitations" class="smw-dropdown-item">🎟️ Invitaciones</a>
                        <a href="<?= $e($headerIdeasHref) ?>" class="smw-dropdown-item">💡 Ideas</a>
                        <a href="/blocks" class="smw-dropdown-item">🚫 Bloqueos</a>
                        <div class="smw-dropdown-divider"></div>
                        <form method="post" action="/logout" class="smw-dropdown-form">
                            <?= $csrfField ?? '' ?>
                            <button type="submit" class="smw-dropdown-item smw-dropdown-item--danger">🚪 Cerrar sesión</button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <a href="/login" class="smw-nav-link">Iniciar sesión</a>
                <a href="/register" class="smw-btn smw-btn-primary smw-btn-sm">Registro con invitación</a>
            <?php endif; ?>
            <button type="button"
                    id="smw-pwa-install-btn"
                    class="smw-nav-link smw-install-btn"
                    aria-controls="smw-ios-install-panel"
                    aria-expanded="false"
                    data-pwa-install-btn
                    hidden>
                📲 Instalar app
            </button>
        </nav>
    </div>
    <div class="smw-container">
        <div id="smw-ios-install-panel" class="smw-ios-install-panel" role="region" aria-label="Cómo instalar en iPhone o iPad" hidden>
            <div class="smw-ios-install-copy">
                <strong>📲 Instalar Super Marta World en tu pantalla de inicio</strong>
                <p>1. Pulsa el botón <strong>Compartir</strong> en Safari · 2. Toca <strong>«Añadir a pantalla de inicio»</strong>.</p>
            </div>
            <div class="smw-ios-install-actions">
                <button type="button" id="smw-ios-install-close" class="smw-btn smw-btn-secondary smw-btn-sm">Entendido</button>
                <button type="button" id="smw-ios-install-dismiss" class="smw-btn smw-btn-ghost smw-btn-sm">Ahora no</button>
            </div>
        </div>
    </div>
</header>
