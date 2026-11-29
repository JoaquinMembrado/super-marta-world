<?php
declare(strict_types=1);
/** @var bool $schemaReady */
/** @var array<string, int> $kpis */
/** @var array<int, array<string, mixed>> $items */
/** @var array<string, string> $filters */
/** @var array<string, int> $pagination */
/** @var array<string, array<string, string>> $categories */
/** @var array<string, mixed> $preferences */
/** @var array<int, array<string, mixed>> $devices */
/** @var array<string, bool> $pushDiagnostics */
/** @var string $vapidPublicKey */
/** @var bool $mailReady */
/** @var string $csrfField */
/** @var string $csrfToken */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$buildUrl = static function (array $overrides = []) use ($filters, $pagination): string {
    $params = [
        'category' => $filters['category'] ?? 'all',
        'state' => $filters['state'] ?? 'all',
        'per_page' => $filters['per_page'] ?? '25',
        'page' => (string) ($pagination['page'] ?? 1),
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = (string) $v;
    }
    $clean = [];
    foreach ($params as $k => $v) {
        if (in_array($k, ['category', 'state'], true) && $v === 'all') {
            continue;
        }
        if ($k === 'page' && $v === '1') {
            continue;
        }
        if ($k === 'per_page' && $v === '25') {
            continue;
        }
        $clean[$k] = $v;
    }
    $qs = http_build_query($clean);
    return '/merengue/notifications' . ($qs !== '' ? '?' . $qs : '');
};

$currentUrl = $buildUrl();
$currentPage = (int) ($pagination['page'] ?? 1);
$totalPages = (int) ($pagination['total_pages'] ?? 1);
$totalItems = (int) ($pagination['total_items'] ?? 0);
$unreadCount = (int) ($kpis['unread_count'] ?? 0);
$pushServerReady = !empty($pushDiagnostics['ready']);
$privacyMode = (string) ($preferences['push_privacy_mode'] ?? 'discreet');
$hasActiveFilters = ($filters['category'] ?? 'all') !== 'all' || ($filters['state'] ?? 'all') !== 'all';
?>

<section class="adm-page-head">
    <div>
        <h1 class="adm-h1">🔔 Alertas y notificaciones Push</h1>
        <p class="adm-muted">
            Bandeja privada de cuentas, seguridad, moderación y «Taller de Ideas», con Web Push nativo (VAPID), PWA independiente «Merengue Admin» y respaldo SMTP.
        </p>
    </div>
    <div class="adm-quick-sorts" aria-label="Acciones rápidas de la bandeja">
        <a href="#merengue-push-panel" class="adm-pill-btn">📲 Push y PWA</a>
        <a href="#admin-preferences" class="adm-pill-btn">⚙️ Preferencias</a>
        <?php if ($schemaReady && $unreadCount > 0): ?>
            <form method="post" action="/merengue/notifications/read" class="adm-inline-form">
                <?= $csrfField ?>
                <input type="hidden" name="mark_all" value="1">
                <input type="hidden" name="redirect_to" value="<?= $e($currentUrl) ?>">
                <button type="submit" class="adm-btn adm-btn-primary adm-btn-sm">✓ Marcar todas como leídas (<?= $unreadCount ?>)</button>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if (!$schemaReady): ?>
    <div class="adm-alert adm-alert-warning" role="alert">
        <strong class="adm-flash-title">Migración SQL 010 pendiente de importar</strong>
        <p>
            Para activar la bandeja de alertas, las preferencias y las suscripciones Web Push, importa en phpMyAdmin el archivo
            <code>html/smw_core/database/migrations/010_admin_notifications_and_push.sql</code>.
        </p>
    </div>
<?php endif; ?>

<section class="adm-kpi-grid adm-kpi-grid--notifications" aria-label="Resumen de alertas administrativas">
    <article class="adm-kpi-card adm-kpi-card--accent">
        <span class="adm-kpi-label">Alertas sin leer</span>
        <strong class="adm-kpi-value" data-admin-kpi-unread><?= $unreadCount ?></strong>
        <span class="adm-kpi-sub">Total histórico: <?= (int) ($kpis['total_count'] ?? 0) ?></span>
    </article>

    <article class="adm-kpi-card<?= ((int) ($kpis['critical_unread'] ?? 0)) > 0 ? ' adm-kpi-card--urgent' : '' ?>">
        <span class="adm-kpi-label">Críticas sin leer</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['critical_unread'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Seguridad y fallos bloqueantes</span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Taller de Ideas sin leer</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['ideas_unread'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Solo metadatos; texto en /suggestions</span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Dispositivos Push activos</span>
        <strong class="adm-kpi-value" data-admin-kpi-devices><?= (int) ($kpis['active_devices'] ?? 0) ?></strong>
        <span class="adm-kpi-sub"><?= $pushServerReady ? 'VAPID ES256 activo' : 'Pendiente configurar VAPID' ?></span>
    </article>
</section>

<div class="adm-notif-layout">
    <!-- COLUMNA PRINCIPAL: BANDEJA DE ALERTAS -->
    <div class="adm-notif-main">
        <section class="adm-card adm-toolbar-card" aria-label="Filtros de la bandeja de alertas">
            <div class="adm-notif-filter-bar">
                <div class="adm-notif-cat-pills" role="navigation" aria-label="Filtrar por categoría">
                    <a href="<?= $e($buildUrl(['category' => 'all', 'page' => '1'])) ?>"
                       class="adm-pill-btn<?= ($filters['category'] ?? 'all') === 'all' ? ' is-active' : '' ?>">
                        Todas
                    </a>
                    <?php foreach ($categories as $catCode => $catMeta): ?>
                        <a href="<?= $e($buildUrl(['category' => $catCode, 'page' => '1'])) ?>"
                           class="adm-pill-btn<?= ($filters['category'] ?? 'all') === $catCode ? ' is-active' : '' ?>">
                            <?= $e($catMeta['icon'] . ' ' . $catMeta['label']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <div class="adm-notif-state-pills" role="navigation" aria-label="Filtrar por estado de lectura">
                    <a href="<?= $e($buildUrl(['state' => 'unread', 'page' => '1'])) ?>"
                       class="adm-pill-btn<?= ($filters['state'] ?? 'all') === 'unread' ? ' is-active' : '' ?>">
                        No leídas
                    </a>
                    <a href="<?= $e($buildUrl(['state' => 'all', 'page' => '1'])) ?>"
                       class="adm-pill-btn<?= ($filters['state'] ?? 'all') === 'all' ? ' is-active' : '' ?>">
                        Todas
                    </a>
                </div>
            </div>
        </section>

        <section class="adm-card adm-table-card" aria-label="Listado de alertas administrativas">
            <div class="adm-table-header">
                <span class="adm-muted">
                    Mostrando <strong><?= count($items) ?></strong> de <strong><?= $totalItems ?></strong>
                    <?= $totalItems === 1 ? 'alerta' : 'alertas' ?>
                    <?php if ($hasActiveFilters): ?>(filtradas)<?php endif; ?>
                </span>
                <span class="adm-muted adm-tz-hint">Privacidad: sin texto libre de menores ni credenciales</span>
            </div>

            <?php if ($items === []): ?>
                <div class="adm-empty-state">
                    <h2>No hay alertas que coincidan con estos filtros</h2>
                    <p class="adm-muted">
                        <?php if ($hasActiveFilters): ?>
                            Prueba a mostrar todas las categorías o incluir las ya leídas.
                        <?php else: ?>
                            Cuando se registren cuentas, eventos de seguridad, moderación o nuevas ideas del Taller de Ideas, aparecerán aquí.
                        <?php endif; ?>
                    </p>
                    <?php if ($hasActiveFilters): ?>
                        <a href="/merengue/notifications" class="adm-btn adm-btn-primary adm-mt-sm">Ver todas las alertas</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <ul class="adm-notif-list">
                    <?php foreach ($items as $item): ?>
                        <?php
                        $notifId = (int) $item['id'];
                        $isRead = !empty($item['is_read']);
                        $catMeta = $item['category_meta'];
                        $sevMeta = $item['severity_meta'];
                        $sevCode = (string) ($item['severity'] ?? 'info');
                        $pushStatus = (string) ($item['push_status'] ?? 'skipped');
                        $emailStatus = (string) ($item['email_status'] ?? 'skipped');
                        $actionUrl = (string) ($item['action_url'] ?? '/merengue/notifications');
                        ?>
                        <li class="adm-notif-item<?= $isRead ? ' is-read' : ' is-unread' ?><?= $sevCode === 'critical' && !$isRead ? ' is-critical' : '' ?>">
                            <div class="adm-notif-item-head">
                                <div class="adm-notif-badges">
                                    <?php if (!$isRead): ?>
                                        <span class="adm-notif-dot" title="Sin leer" aria-label="Sin leer"></span>
                                    <?php endif; ?>
                                    <span class="adm-badge <?= $e($sevMeta['badge_class']) ?>"><?= $e($sevMeta['label']) ?></span>
                                    <span class="adm-badge adm-badge-neutral"><?= $e($catMeta['icon'] . ' ' . $catMeta['label']) ?></span>
                                    <?php if ($pushStatus === 'sent'): ?>
                                        <span class="adm-channel-chip adm-channel-chip--ok" title="Entregada por Web Push">Push ✓</span>
                                    <?php elseif ($pushStatus === 'failed'): ?>
                                        <span class="adm-channel-chip adm-channel-chip--err" title="Error en entrega Web Push">Push ✕</span>
                                    <?php endif; ?>
                                    <?php if ($emailStatus === 'sent'): ?>
                                        <span class="adm-channel-chip adm-channel-chip--ok" title="Enviada por correo SMTP">Email ✓</span>
                                    <?php elseif ($emailStatus === 'failed'): ?>
                                        <span class="adm-channel-chip adm-channel-chip--err" title="Error enviando correo SMTP">Email ✕</span>
                                    <?php endif; ?>
                                </div>
                                <time class="adm-notif-time" datetime="<?= $e($item['created_at']) ?>">
                                    <?= $e($item['created_at_formatted']) ?>
                                </time>
                            </div>

                            <h3 class="adm-notif-title"><?= $e($item['title']) ?></h3>
                            <p class="adm-notif-body"><?= $e($item['body']) ?></p>

                            <div class="adm-notif-actions">
                                <?php if ($actionUrl !== '/merengue/notifications'): ?>
                                    <a href="<?= $e($actionUrl) ?>" class="adm-btn adm-btn-secondary adm-btn-sm">
                                        Abrir detalle →
                                    </a>
                                <?php endif; ?>

                                <?php if (!$isRead): ?>
                                    <form method="post" action="/merengue/notifications/read" class="adm-inline-form">
                                        <?= $csrfField ?>
                                        <input type="hidden" name="notification_id" value="<?= $notifId ?>">
                                        <input type="hidden" name="redirect_to" value="<?= $e($currentUrl) ?>">
                                        <button type="submit" class="adm-btn adm-btn-ghost adm-btn-sm">Marcar leída</button>
                                    </form>
                                <?php else: ?>
                                    <span class="adm-notif-read-tag">Leída</span>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php if ($totalPages > 1): ?>
                    <nav class="adm-pagination" aria-label="Paginación de alertas">
                        <?php if ($currentPage > 1): ?>
                            <a href="<?= $e($buildUrl(['page' => (string) ($currentPage - 1)])) ?>" class="adm-btn adm-btn-ghost adm-btn-sm">← Anterior</a>
                        <?php endif; ?>
                        <span class="adm-muted">Página <?= $currentPage ?> de <?= $totalPages ?></span>
                        <?php if ($currentPage < $totalPages): ?>
                            <a href="<?= $e($buildUrl(['page' => (string) ($currentPage + 1)])) ?>" class="adm-btn adm-btn-ghost adm-btn-sm">Siguiente →</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>

    <!-- COLUMNA LATERAL: PWA/PUSH DE ESTE DISPOSITIVO, DISPOSITIVOS Y PREFERENCIAS -->
    <aside class="adm-notif-side">
        <!-- 1. Panel Push y PWA -->
        <section class="adm-card adm-push-card"
                 id="merengue-push-panel"
                 data-push-panel
                 data-schema-ready="<?= $schemaReady ? '1' : '0' ?>"
                 data-push-ready="<?= $pushServerReady ? '1' : '0' ?>"
                 data-vapid-public-key="<?= $e($vapidPublicKey) ?>"
                 data-subscribe-url="/merengue/api/push/subscribe"
                 data-unsubscribe-url="/merengue/api/push/unsubscribe"
                 data-test-url="/merengue/api/push/test"
                 data-csrf-token="<?= $e($csrfToken) ?>">
            <h2 class="adm-h2">📲 Web Push y PWA «Merengue Admin»</h2>
            <p class="adm-muted adm-text-sm">
                Recibe avisos instantáneos en tu móvil u ordenador sin servicios externos, usando VAPID ES256 y cifrado <code>aes128gcm</code> nativo.
            </p>

            <?php if (!$pushServerReady): ?>
                <div class="adm-alert adm-alert-warning adm-mt-sm" role="status">
                    <strong>Configuración VAPID pendiente en el servidor</strong>
                    <p>
                        Ejecuta <code>php html/smw_core/scripts/generate_vapid_keys.php</code> y pega el bloque <code>admin_push</code> en
                        <code>html/smw_core/config/config.local.php</code>.
                    </p>
                    <div class="adm-diag-pills">
                        <span class="adm-badge <?= !empty($pushDiagnostics['enabled']) ? 'adm-badge-success' : 'adm-badge-neutral' ?>">
                            enabled: <?= !empty($pushDiagnostics['enabled']) ? 'Sí' : 'No' ?>
                        </span>
                        <span class="adm-badge <?= !empty($pushDiagnostics['has_openssl']) ? 'adm-badge-success' : 'adm-badge-danger' ?>">
                            OpenSSL: <?= !empty($pushDiagnostics['has_openssl']) ? 'OK' : 'Falta' ?>
                        </span>
                        <span class="adm-badge <?= !empty($pushDiagnostics['has_curl']) ? 'adm-badge-success' : 'adm-badge-danger' ?>">
                            cURL: <?= !empty($pushDiagnostics['has_curl']) ? 'OK' : 'Falta' ?>
                        </span>
                        <span class="adm-badge <?= !empty($pushDiagnostics['has_keys']) ? 'adm-badge-success' : 'adm-badge-warning' ?>">
                            Claves VAPID: <?= !empty($pushDiagnostics['has_keys']) ? 'OK' : 'Pendientes' ?>
                        </span>
                    </div>
                </div>
            <?php endif; ?>

            <dl class="adm-push-status-list">
                <div class="adm-push-status-row">
                    <dt>Modo de apertura</dt>
                    <dd><span class="adm-badge adm-badge-neutral" data-push-display-mode>Comprobando…</span></dd>
                </div>
                <div class="adm-push-status-row">
                    <dt>Permiso de notificaciones</dt>
                    <dd><span class="adm-badge adm-badge-neutral" data-push-permission-status>Comprobando…</span></dd>
                </div>
                <div class="adm-push-status-row">
                    <dt>Suscripción en este dispositivo</dt>
                    <dd><span class="adm-badge adm-badge-neutral" data-push-sub-status>Comprobando…</span></dd>
                </div>
            </dl>

            <!-- Guía específica para iOS/iPadOS cuando no está en modo standalone -->
            <div class="adm-ios-guide" data-ios-pwa-guide hidden>
                <strong>📱 Activación en iPhone / iPad (iOS 16.4+)</strong>
                <p>
                    En iPhone/iPad, pulsa <strong>Compartir</strong> → <strong>Añadir a pantalla de inicio</strong> y abre <strong>Merengue</strong> desde el icono para activar las notificaciones Push.
                </p>
            </div>

            <!-- Botón de instalación PWA (Chromium/Edge/Android cuando beforeinstallprompt está disponible) -->
            <div class="adm-push-install-wrap" data-pwa-install-wrap hidden>
                <button type="button" class="adm-btn adm-btn-secondary adm-btn-full" data-pwa-install-btn>
                    ⬇️ Instalar app Merengue en este dispositivo
                </button>
            </div>

            <div class="adm-form-group adm-mt-sm">
                <label for="push_device_label" class="adm-label">Nombre de este dispositivo (opcional)</label>
                <input type="text"
                       id="push_device_label"
                       class="adm-input"
                       maxlength="120"
                       placeholder="Ej. iPhone personal, Portátil casa…"
                       data-push-device-label>
            </div>

            <div class="adm-push-btn-group">
                <button type="button"
                        class="adm-btn adm-btn-primary adm-btn-full"
                        data-push-toggle-btn
                        <?= (!$schemaReady || !$pushServerReady) ? 'disabled' : '' ?>>
                    🔔 Activar Push en este dispositivo
                </button>

                <button type="button"
                        class="adm-btn adm-btn-ghost adm-btn-full"
                        data-push-test-btn
                        <?= (!$schemaReady || !$pushServerReady) ? 'disabled' : '' ?>>
                    🧪 Enviar notificación de prueba
                </button>
            </div>

            <div class="adm-push-feedback" data-push-feedback role="status" aria-live="polite" hidden></div>
        </section>

        <!-- 2. Dispositivos suscritos -->
        <section class="adm-card" id="merengue-devices">
            <h2 class="adm-h2">💻 Dispositivos suscritos</h2>
            <div data-devices-list>
                <?php if ($devices === []): ?>
                    <p class="adm-muted adm-text-sm">
                        Aún no hay dispositivos Push registrados en tu cuenta de administrador.
                    </p>
                <?php else: ?>
                    <ul class="adm-device-list">
                        <?php foreach ($devices as $dev): ?>
                            <?php
                            $devId = (int) $dev['id'];
                            $devActive = !empty($dev['is_active']);
                            ?>
                            <li class="adm-device-item<?= $devActive ? '' : ' is-inactive' ?>">
                                <div class="adm-device-meta">
                                    <strong><?= $e($dev['device_label']) ?></strong>
                                    <span class="adm-badge <?= $devActive ? 'adm-badge-success' : 'adm-badge-neutral' ?>">
                                        <?= $devActive ? 'Activo' : 'Inactivo' ?>
                                    </span>
                                    <div class="adm-device-sub">
                                        Servidor: <code><?= $e($dev['endpoint_host']) ?></code>
                                    </div>
                                    <div class="adm-device-sub">
                                        Último envío OK: <?= $e($dev['last_success_at_formatted']) ?>
                                        <?php if (!empty($dev['last_error_code'])): ?>
                                            · Último error HTTP <?= (int) $dev['last_error_code'] ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <form method="post" action="/merengue/api/push/unsubscribe" class="adm-inline-form" data-device-revoke-form>
                                    <?= $csrfField ?>
                                    <input type="hidden" name="subscription_id" value="<?= $devId ?>">
                                    <button type="submit"
                                            class="adm-btn adm-btn-ghost adm-btn-sm"
                                            data-revoke-device-id="<?= $devId ?>">
                                        Revocar
                                    </button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>

        <!-- 3. Preferencias de privacidad y canales -->
        <section class="adm-card" id="admin-preferences">
            <h2 class="adm-h2">⚙️ Privacidad y preferencias</h2>
            <form method="post" action="/merengue/notifications/preferences" class="adm-prefs-form">
                <?= $csrfField ?>

                <fieldset class="adm-fieldset">
                    <legend class="adm-label">Privacidad en pantalla bloqueada (Web Push)</legend>

                    <label class="adm-radio-card<?= $privacyMode === 'discreet' ? ' is-selected' : '' ?>">
                        <input type="radio"
                               name="push_privacy_mode"
                               value="discreet"
                               <?= $privacyMode === 'discreet' ? 'checked' : '' ?>>
                        <span>
                            <strong>Modo discreto (Recomendado)</strong>
                            <small>Muestra avisos genéricos sin nickname, ID de jugador ni detalles en la pantalla bloqueada.</small>
                        </span>
                    </label>

                    <label class="adm-radio-card<?= $privacyMode === 'summary' ? ' is-selected' : '' ?>">
                        <input type="radio"
                               name="push_privacy_mode"
                               value="summary"
                               <?= $privacyMode === 'summary' ? 'checked' : '' ?>>
                        <span>
                            <strong>Modo resumen (solo metadatos estructurados)</strong>
                            <small>Incluye categoría, lugar, impacto y @nickname. <strong>Nunca</strong> incluye texto libre escrito por un menor, email ni fecha de nacimiento.</small>
                        </span>
                    </label>
                </fieldset>

                <fieldset class="adm-fieldset">
                    <legend class="adm-label">Categorías activas para Web Push</legend>

                    <label class="adm-check-row">
                        <input type="checkbox" name="push_accounts" value="1"<?= !empty($preferences['push_accounts']) ? ' checked' : '' ?>>
                        <span>👤 <strong>Cuentas</strong> (nuevos registros y correos verificados)</span>
                    </label>

                    <label class="adm-check-row">
                        <input type="checkbox" name="push_security" value="1"<?= !empty($preferences['push_security']) ? ' checked' : '' ?>>
                        <span>🛡️ <strong>Seguridad</strong> (bloqueos RateLimiter, fallos de login y accesos a Merengue)</span>
                    </label>

                    <label class="adm-check-row">
                        <input type="checkbox" name="push_moderation" value="1"<?= !empty($preferences['push_moderation']) ? ' checked' : '' ?>>
                        <span>⚖️ <strong>Moderación</strong> (bloqueos entre jugadores, suspensiones y bajas)</span>
                    </label>

                    <label class="adm-check-row">
                        <input type="checkbox" name="push_ideas" value="1"<?= !empty($preferences['push_ideas']) ? ' checked' : '' ?>>
                        <span>💡 <strong>Taller de Ideas</strong> (nuevas sugerencias y fallos bloqueantes)</span>
                    </label>
                </fieldset>

                <fieldset class="adm-fieldset">
                    <legend class="adm-label">Respaldo por correo electrónico (SMTP)</legend>

                    <label class="adm-check-row">
                        <input type="checkbox" name="email_critical_enabled" value="1"<?= !empty($preferences['email_critical_enabled']) ? ' checked' : '' ?>>
                        <span>Enviar correo en <strong>alertas críticas</strong> (seguridad y fallos bloqueantes del Taller de Ideas)</span>
                    </label>

                    <label class="adm-check-row">
                        <input type="checkbox" name="email_fallback_enabled" value="1"<?= !empty($preferences['email_fallback_enabled']) ? ' checked' : '' ?>>
                        <span>Usar correo como <strong>respaldo</strong> en avisos/críticas si no hay Push activo o falla la entrega</span>
                    </label>

                    <?php if (!$mailReady): ?>
                        <p class="adm-help-inline">
                            Nota: el envío SMTP está actualmente desactivado en <code>config.local.php</code> (<code>mail.configured = false</code>).
                        </p>
                    <?php endif; ?>
                </fieldset>

                <button type="submit" class="adm-btn adm-btn-primary adm-btn-full"<?= !$schemaReady ? ' disabled' : '' ?>>
                    Guardar preferencias
                </button>
            </form>
        </section>
    </aside>
</div>
