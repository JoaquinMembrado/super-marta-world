<?php
declare(strict_types=1);
/** @var array<string, mixed> $dashboard */
/** @var array<string, mixed> $retention */
/** @var string $csrfField */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$migrationReady = !empty($dashboard['migration_ready']);
$kpis = is_array($dashboard['kpis'] ?? null) ? $dashboard['kpis'] : [];
$charts = is_array($dashboard['charts'] ?? null) ? $dashboard['charts'] : [];
$osOptions = is_array($dashboard['os_options'] ?? null) ? $dashboard['os_options'] : [];
$connections = is_array($dashboard['connections'] ?? null) ? $dashboard['connections'] : [];
$filters = is_array($dashboard['filters'] ?? null) ? $dashboard['filters'] : [];
$pagination = is_array($dashboard['pagination'] ?? null) ? $dashboard['pagination'] : ['page' => 1, 'per_page' => 25, 'total_items' => 0, 'total_pages' => 1];

$currentPeriod = (string) ($filters['period'] ?? '30d');
$currentPage = (int) ($pagination['page'] ?? 1);
$totalPages = (int) ($pagination['total_pages'] ?? 1);
$totalItems = (int) ($pagination['total_items'] ?? 0);

$hasActiveFilters = ($filters['q'] ?? '') !== ''
    || ($filters['ip'] ?? '') !== ''
    || ($filters['from'] ?? '') !== ''
    || ($filters['to'] ?? '') !== ''
    || ($filters['device_type'] ?? 'all') !== 'all'
    || ($filters['os_name'] ?? 'all') !== 'all'
    || ($filters['display_mode'] ?? 'all') !== 'all';

$buildUrl = static function (array $overrides = []) use ($filters, $pagination): string {
    $params = [
        'period' => $filters['period'] ?? '30d',
        'q' => $filters['q'] ?? '',
        'ip' => $filters['ip'] ?? '',
        'from' => $filters['from'] ?? '',
        'to' => $filters['to'] ?? '',
        'device_type' => $filters['device_type'] ?? 'all',
        'os_name' => $filters['os_name'] ?? 'all',
        'display_mode' => $filters['display_mode'] ?? 'all',
        'per_page' => $filters['per_page'] ?? '25',
        'page' => (string) ($pagination['page'] ?? 1),
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = (string) $v;
    }
    $clean = [];
    foreach ($params as $k => $v) {
        if ($v === '' || ($k === 'period' && $v === '30d') || ($k === 'device_type' && $v === 'all') || ($k === 'os_name' && $v === 'all') || ($k === 'display_mode' && $v === 'all') || ($k === 'per_page' && $v === '25') || ($k === 'page' && $v === '1')) {
            continue;
        }
        $clean[$k] = $v;
    }
    $qs = http_build_query($clean);
    return '/merengue/connections' . ($qs !== '' ? '?' . $qs : '');
};

$periods = [
    '7d' => 'Últimos 7 días',
    '30d' => 'Últimos 30 días',
    '90d' => 'Últimos 90 días',
    'all' => 'Todo el historial',
];

$byDevice = is_array($charts['by_device_type'] ?? null) ? $charts['by_device_type'] : [];
$byOs = is_array($charts['by_os'] ?? null) ? $charts['by_os'] : [];
$byResolution = is_array($charts['by_resolution'] ?? null) ? $charts['by_resolution'] : [];
$byDisplayMode = is_array($charts['by_display_mode'] ?? null) ? $charts['by_display_mode'] : [];
?>

<section class="adm-page-head">
    <div>
        <h1 class="adm-h1">📱 Conexiones, dispositivos y resoluciones</h1>
        <p class="adm-muted">
            Visibilidad técnica de los dispositivos reales de los jugadores, tiempo activo en app/PWA, sistemas operativos, pantallas e historial filtrable por IP.
        </p>
    </div>
    <div class="adm-quick-sorts" role="group" aria-label="Selector de periodo analítico">
        <?php foreach ($periods as $pKey => $pLabel): ?>
            <a href="<?= $e($buildUrl(['period' => $pKey, 'page' => '1'])) ?>"
               class="adm-pill-btn<?= $currentPeriod === $pKey ? ' is-active' : '' ?>">
                <?= $e($pLabel) ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<?php if (!$migrationReady): ?>
    <section class="adm-alert adm-alert-warning" role="alert">
        <strong>Migración pendiente (<code>014_user_connections_and_devices.sql</code>)</strong>
        <p>
            La tabla <code>user_connections</code> todavía no existe en MySQL. Importa
            <code>html/smw_core/database/migrations/014_user_connections_and_devices.sql</code> en phpMyAdmin para activar la telemetría ligera de dispositivos, resoluciones e historial de conexiones.
        </p>
    </section>
<?php else: ?>
    <!-- KPIs GLOBALES DEL PERIODO -->
    <section class="adm-kpi-grid adm-kpi-grid--connections" aria-label="Indicadores globales de conexiones">
        <article class="adm-kpi-card">
            <span class="adm-kpi-label">Conexiones del periodo</span>
            <strong class="adm-kpi-value"><?= (int) ($kpis['total_connections'] ?? 0) ?></strong>
            <span class="adm-kpi-sub">
                <?= (int) ($kpis['unique_users'] ?? 0) ?> <?= ((int) ($kpis['unique_users'] ?? 0)) === 1 ? 'usuario único conectado' : 'usuarios únicos conectados' ?>
            </span>
        </article>

        <article class="adm-kpi-card adm-kpi-card--accent">
            <span class="adm-kpi-label">Tiempo total en app/PWA</span>
            <strong class="adm-kpi-value"><?= $e($kpis['total_app_formatted'] ?? '0 min') ?></strong>
            <span class="adm-kpi-sub">
                Media por conexión: <?= $e($kpis['avg_connection_formatted'] ?? '0 min') ?>
            </span>
        </article>

        <article class="adm-kpi-card">
            <span class="adm-kpi-label">Acceso desde PWA instalada</span>
            <strong class="adm-kpi-value"><?= number_format((float) ($kpis['pwa_percent'] ?? 0), 1, ',', '.') ?>%</strong>
            <span class="adm-kpi-sub">
                <?= (int) ($kpis['pwa_connections'] ?? 0) ?> PWA · <?= (int) ($kpis['browser_connections'] ?? 0) ?> navegador web (<?= number_format((float) ($kpis['browser_percent'] ?? 0), 1, ',', '.') ?>%)
            </span>
        </article>

        <article class="adm-kpi-card">
            <span class="adm-kpi-label">Dispositivo y SO predominantes</span>
            <strong class="adm-kpi-value adm-kpi-value--sm"><?= $e($kpis['top_device_label'] ?? '—') ?> · <?= $e($kpis['top_os_name'] ?? '—') ?></strong>
            <span class="adm-kpi-sub">
                <?= (int) ($kpis['unique_ips'] ?? 0) ?> <?= ((int) ($kpis['unique_ips'] ?? 0)) === 1 ? 'IP única' : 'IPs únicas' ?> en el periodo
            </span>
        </article>
    </section>

    <!-- GRÁFICOS ANALÍTICOS EN SVG/HTML VANILLA PROPIO -->
    <section class="adm-conn-charts-grid" aria-label="Gráficos de distribución de dispositivos, SO y resoluciones">
        <!-- 1. Distribución por tipo de dispositivo -->
        <article class="adm-card">
            <h2 class="adm-h2">Distribución por tipo de dispositivo</h2>
            <?php if ($byDevice === [] || (int) ($kpis['total_connections'] ?? 0) === 0): ?>
                <p class="adm-muted">Sin conexiones en el periodo seleccionado.</p>
            <?php else: ?>
                <div class="adm-bar-list">
                    <?php foreach ($byDevice as $item): ?>
                        <?php $barW = max(2, min(100, (int) round((float) ($item['percent'] ?? 0)))); ?>
                        <div class="adm-bar-row">
                            <div class="adm-bar-row-head">
                                <span class="adm-bar-label">
                                    <span aria-hidden="true"><?= $e($item['icon'] ?? '') ?></span>
                                    <?= $e($item['label'] ?? '') ?>
                                </span>
                                <span class="adm-bar-metric">
                                    <strong><?= (int) ($item['count'] ?? 0) ?></strong>
                                    <span class="adm-muted">(<?= number_format((float) ($item['percent'] ?? 0), 1, ',', '.') ?>%)</span>
                                </span>
                            </div>
                            <svg class="adm-hbar-svg" viewBox="0 0 100 8" preserveAspectRatio="none" role="img" aria-label="<?= $e(($item['label'] ?? '') . ': ' . number_format((float) ($item['percent'] ?? 0), 1, ',', '.') . '%') ?>">
                                <rect x="0" y="0" width="100" height="8" rx="4" fill="#e2e8f0"></rect>
                                <rect x="0" y="0" width="<?= $barW ?>" height="8" rx="4" fill="<?= $e($item['color'] ?? '#4f46e5') ?>"></rect>
                            </svg>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>

        <!-- 2. Distribución por sistema operativo -->
        <article class="adm-card">
            <h2 class="adm-h2">Sistemas operativos (Top SO)</h2>
            <?php if ($byOs === []): ?>
                <p class="adm-muted">Sin datos de sistema operativo en este periodo.</p>
            <?php else: ?>
                <div class="adm-bar-list">
                    <?php foreach ($byOs as $item): ?>
                        <?php $barW = max(2, min(100, (int) round((float) ($item['percent'] ?? 0)))); ?>
                        <div class="adm-bar-row">
                            <div class="adm-bar-row-head">
                                <span class="adm-bar-label"><?= $e($item['label'] ?? 'Desconocido') ?></span>
                                <span class="adm-bar-metric">
                                    <strong><?= (int) ($item['count'] ?? 0) ?></strong>
                                    <span class="adm-muted">(<?= number_format((float) ($item['percent'] ?? 0), 1, ',', '.') ?>%)</span>
                                </span>
                            </div>
                            <svg class="adm-hbar-svg" viewBox="0 0 100 8" preserveAspectRatio="none" role="img" aria-label="<?= $e(($item['label'] ?? '') . ': ' . number_format((float) ($item['percent'] ?? 0), 1, ',', '.') . '%') ?>">
                                <rect x="0" y="0" width="100" height="8" rx="4" fill="#e2e8f0"></rect>
                                <rect x="0" y="0" width="<?= $barW ?>" height="8" rx="4" fill="<?= $e($item['color'] ?? '#0284c7') ?>"></rect>
                            </svg>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>

        <!-- 3. Top 10 resoluciones de pantalla -->
        <article class="adm-card">
            <h2 class="adm-h2">Top 10 resoluciones de pantalla</h2>
            <?php if ($byResolution === []): ?>
                <p class="adm-muted">Todavía no hay resoluciones capturadas por telemetría JS en este periodo.</p>
            <?php else: ?>
                <div class="adm-bar-list adm-bar-list--compact">
                    <?php foreach ($byResolution as $item): ?>
                        <?php $barW = max(2, min(100, (int) round((float) ($item['percent'] ?? 0)))); ?>
                        <div class="adm-bar-row">
                            <div class="adm-bar-row-head">
                                <span class="adm-bar-label">
                                    <code><?= $e($item['resolution'] ?? '') ?></code>
                                    <span class="adm-mini-badge"><?= $e(($item['device_icon'] ?? '') . ' ' . ($item['device_label'] ?? '')) ?></span>
                                </span>
                                <span class="adm-bar-metric">
                                    <strong><?= (int) ($item['count'] ?? 0) ?></strong>
                                    <span class="adm-muted">(<?= number_format((float) ($item['percent'] ?? 0), 1, ',', '.') ?>%)</span>
                                </span>
                            </div>
                            <svg class="adm-hbar-svg" viewBox="0 0 100 7" preserveAspectRatio="none" role="img" aria-label="<?= $e(($item['resolution'] ?? '') . ': ' . number_format((float) ($item['percent'] ?? 0), 1, ',', '.') . '%') ?>">
                                <rect x="0" y="0" width="100" height="7" rx="3.5" fill="#e2e8f0"></rect>
                                <rect x="0" y="0" width="<?= $barW ?>" height="7" rx="3.5" fill="#0d9488"></rect>
                            </svg>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>

        <!-- 4. Modo de acceso (PWA vs Navegador web) -->
        <article class="adm-card">
            <h2 class="adm-h2">Modo de acceso (PWA vs. Web)</h2>
            <?php if ($byDisplayMode === []): ?>
                <p class="adm-muted">Sin datos de modo de acceso en este periodo.</p>
            <?php else: ?>
                <div class="adm-stacked-svg-wrap">
                    <svg class="adm-stacked-svg" viewBox="0 0 100 12" preserveAspectRatio="none" role="img" aria-label="Proporción entre PWA instalada y navegador web">
                        <rect x="0" y="0" width="100" height="12" rx="6" fill="#e2e8f0"></rect>
                        <?php
                        $offsetX = 0.0;
                        foreach ($byDisplayMode as $seg):
                            $w = max(0.0, min(100.0 - $offsetX, (float) ($seg['percent'] ?? 0)));
                            if ($w <= 0) {
                                continue;
                            }
                        ?>
                            <rect x="<?= number_format($offsetX, 2, '.', '') ?>" y="0" width="<?= number_format($w, 2, '.', '') ?>" height="12" fill="<?= $e($seg['color'] ?? '#4f46e5') ?>">
                                <title><?= $e(($seg['label'] ?? '') . ': ' . (int) ($seg['count'] ?? 0) . ' (' . number_format((float) ($seg['percent'] ?? 0), 1, ',', '.') . '%)') ?></title>
                            </rect>
                        <?php
                            $offsetX += $w;
                        endforeach;
                        ?>
                    </svg>
                </div>
                <div class="adm-bar-list adm-mt-sm">
                    <?php foreach ($byDisplayMode as $item): ?>
                        <?php $barW = max(2, min(100, (int) round((float) ($item['percent'] ?? 0)))); ?>
                        <div class="adm-bar-row">
                            <div class="adm-bar-row-head">
                                <span class="adm-bar-label">
                                    <span class="adm-color-dot" style="background-color: <?= $e($item['color'] ?? '#4f46e5') ?>;"></span>
                                    <?= $e($item['label'] ?? 'Desconocido') ?>
                                </span>
                                <span class="adm-bar-metric">
                                    <strong><?= (int) ($item['count'] ?? 0) ?></strong>
                                    <span class="adm-muted">(<?= number_format((float) ($item['percent'] ?? 0), 1, ',', '.') ?>%)</span>
                                </span>
                            </div>
                            <svg class="adm-hbar-svg" viewBox="0 0 100 7" preserveAspectRatio="none" aria-hidden="true">
                                <rect x="0" y="0" width="100" height="7" rx="3.5" fill="#e2e8f0"></rect>
                                <rect x="0" y="0" width="<?= $barW ?>" height="7" rx="3.5" fill="<?= $e($item['color'] ?? '#4f46e5') ?>"></rect>
                            </svg>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>
    </section>

    <!-- FILTROS DEL HISTORIAL GLOBAL -->
    <section class="adm-card adm-toolbar-card adm-mt-md" aria-label="Filtros del historial global de conexiones">
        <?php if (($filters['ip'] ?? '') !== ''): ?>
            <div class="adm-creator-filter-banner">
                <span>
                    Filtrando conexiones por IP o prefijo: <code><?= $e($filters['ip']) ?></code>
                    <span class="adm-muted">(útil para verificar si varios usuarios comparten red o dispositivo)</span>
                </span>
                <a href="<?= $e($buildUrl(['ip' => '', 'page' => '1'])) ?>" class="adm-btn adm-btn-ghost adm-btn-xs">Quitar filtro IP</a>
            </div>
        <?php endif; ?>

        <form method="get" action="/merengue/connections" class="adm-filter-form" data-admin-filter-form>
            <input type="hidden" name="period" value="<?= $e($currentPeriod) ?>">

            <div class="adm-filter-group adm-filter-group--search">
                <label for="c_q" class="adm-label">Usuario</label>
                <input type="search" id="c_q" name="q" class="adm-input" value="<?= $e($filters['q'] ?? '') ?>" placeholder="Nickname, SMW-XXXXXX o email…">
            </div>

            <div class="adm-filter-group">
                <label for="c_ip" class="adm-label">Dirección IP</label>
                <input type="search" id="c_ip" name="ip" class="adm-input" value="<?= $e($filters['ip'] ?? '') ?>" placeholder="Exacta o prefijo (ej. 83.42.)">
            </div>

            <div class="adm-filter-group">
                <label for="c_from" class="adm-label">Desde</label>
                <input type="date" id="c_from" name="from" class="adm-input" value="<?= $e($filters['from'] ?? '') ?>">
            </div>

            <div class="adm-filter-group">
                <label for="c_to" class="adm-label">Hasta</label>
                <input type="date" id="c_to" name="to" class="adm-input" value="<?= $e($filters['to'] ?? '') ?>">
            </div>

            <div class="adm-filter-group">
                <label for="c_device" class="adm-label">Dispositivo</label>
                <select id="c_device" name="device_type" class="adm-select" data-auto-submit>
                    <option value="all"<?= ($filters['device_type'] ?? 'all') === 'all' ? ' selected' : '' ?>>Todos</option>
                    <option value="mobile"<?= ($filters['device_type'] ?? '') === 'mobile' ? ' selected' : '' ?>>📱 Móvil</option>
                    <option value="tablet"<?= ($filters['device_type'] ?? '') === 'tablet' ? ' selected' : '' ?>>📲 Tablet</option>
                    <option value="desktop"<?= ($filters['device_type'] ?? '') === 'desktop' ? ' selected' : '' ?>>💻 Escritorio</option>
                    <option value="bot"<?= ($filters['device_type'] ?? '') === 'bot' ? ' selected' : '' ?>>🤖 Bot</option>
                </select>
            </div>

            <div class="adm-filter-group">
                <label for="c_os" class="adm-label">Sistema operativo</label>
                <select id="c_os" name="os_name" class="adm-select" data-auto-submit>
                    <option value="all"<?= ($filters['os_name'] ?? 'all') === 'all' ? ' selected' : '' ?>>Todos los SO</option>
                    <?php foreach ($osOptions as $osOpt): ?>
                        <option value="<?= $e($osOpt) ?>"<?= ($filters['os_name'] ?? '') === (string) $osOpt ? ' selected' : '' ?>>
                            <?= $e($osOpt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="adm-filter-group">
                <label for="c_mode" class="adm-label">Modo</label>
                <select id="c_mode" name="display_mode" class="adm-select" data-auto-submit>
                    <option value="all"<?= ($filters['display_mode'] ?? 'all') === 'all' ? ' selected' : '' ?>>Todos</option>
                    <option value="pwa_standalone"<?= ($filters['display_mode'] ?? '') === 'pwa_standalone' ? ' selected' : '' ?>>PWA instalada</option>
                    <option value="browser"<?= ($filters['display_mode'] ?? '') === 'browser' ? ' selected' : '' ?>>Navegador web</option>
                    <option value="fullscreen"<?= ($filters['display_mode'] ?? '') === 'fullscreen' ? ' selected' : '' ?>>Pantalla completa</option>
                </select>
            </div>

            <div class="adm-filter-group adm-filter-group--small">
                <label for="c_per_page" class="adm-label">Mostrar</label>
                <select id="c_per_page" name="per_page" class="adm-select" data-auto-submit>
                    <option value="25"<?= ($filters['per_page'] ?? '25') === '25' ? ' selected' : '' ?>>25</option>
                    <option value="50"<?= ($filters['per_page'] ?? '') === '50' ? ' selected' : '' ?>>50</option>
                    <option value="100"<?= ($filters['per_page'] ?? '') === '100' ? ' selected' : '' ?>>100</option>
                </select>
            </div>

            <div class="adm-filter-actions">
                <button type="submit" class="adm-btn adm-btn-primary">Aplicar</button>
                <?php if ($hasActiveFilters): ?>
                    <a href="/merengue/connections<?= $currentPeriod !== '30d' ? '?period=' . rawurlencode($currentPeriod) : '' ?>" class="adm-btn adm-btn-ghost">Limpiar</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <!-- TABLA PAGINADA GLOBAL DE CONEXIONES -->
    <section class="adm-card adm-table-card" aria-label="Registro global de conexiones">
        <div class="adm-table-header">
            <span class="adm-muted">
                Mostrando <strong><?= count($connections) ?></strong> de <strong><?= $totalItems ?></strong>
                <?= $totalItems === 1 ? 'conexión' : 'conexiones' ?>
                <?php if ($hasActiveFilters): ?>(filtradas)<?php endif; ?>
            </span>
            <span class="adm-muted adm-tz-hint">Zona horaria: Europe/Madrid</span>
        </div>

        <?php if ($connections === []): ?>
            <div class="adm-empty-state">
                <h2>No hay conexiones para mostrar</h2>
                <p class="adm-muted">Prueba a ampliar el periodo o limpiar los filtros aplicados.</p>
                <a href="/merengue/connections?period=all" class="adm-btn adm-btn-primary adm-mt-sm">Ver todo el historial</a>
            </div>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table adm-table--compact">
                    <thead>
                        <tr>
                            <th>Jugador</th>
                            <th>Fecha y hora</th>
                            <th>Tiempo de uso</th>
                            <th>Dispositivo y SO</th>
                            <th>Resolución y modo</th>
                            <th>Dirección IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($connections as $c): ?>
                            <?php $u = is_array($c['user'] ?? null) ? $c['user'] : []; ?>
                            <tr>
                                <td data-label="Jugador">
                                    <div class="adm-user-cell">
                                        <img src="<?= $e($u['avatar_url'] ?? '') ?>" alt="" width="34" height="34" class="adm-avatar">
                                        <div class="adm-user-meta">
                                            <a href="/merengue/users/<?= (int) ($u['id'] ?? 0) ?>#tab-connections" class="adm-user-name">
                                                <?= $e($u['nickname'] ?? 'Jugador') ?>
                                            </a>
                                            <div class="adm-user-sub"><code><?= $e($u['player_id'] ?? '') ?></code></div>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Fecha y hora">
                                    <div class="adm-cell-main">
                                        <strong><?= $e($c['date_formatted']) ?></strong>
                                        <span>· <?= $e($c['start_time_formatted']) ?> → <?= !empty($c['is_live']) ? 'ahora' : $e($c['end_time_formatted']) ?></span>
                                    </div>
                                    <div class="adm-cell-sub">
                                        <?php if (!empty($c['is_live'])): ?>
                                            <span class="adm-badge adm-badge-success adm-badge--xs">🟢 Activa ahora</span>
                                        <?php endif; ?>
                                        <span class="adm-mini-badge"><?= $e($c['start_reason_label']) ?></span>
                                    </div>
                                </td>
                                <td data-label="Tiempo de uso">
                                    <div class="adm-cell-main adm-playtime-val"><?= $e($c['active_formatted']) ?></div>
                                    <div class="adm-cell-sub">Reloj: <?= $e($c['clock_duration_formatted']) ?></div>
                                </td>
                                <td data-label="Dispositivo y SO">
                                    <div class="adm-cell-main">
                                        <span aria-hidden="true"><?= $e($c['device_icon']) ?></span>
                                        <strong><?= $e($c['device_type_label']) ?></strong>
                                        <?php if (!empty($c['device_brand']) || !empty($c['device_model'])): ?>
                                            <span class="adm-muted">· <?= $e(trim(($c['device_brand'] ?? '') . ' ' . ($c['device_model'] ?? ''))) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="adm-cell-sub">
                                        <?= $e($c['os_name']) ?><?php if (!empty($c['os_version'])): ?> <?= $e($c['os_version']) ?><?php endif; ?>
                                        · <?= $e($c['browser_name']) ?><?php if (!empty($c['browser_version'])): ?> <?= $e($c['browser_version']) ?><?php endif; ?>
                                    </div>
                                </td>
                                <td data-label="Resolución y modo">
                                    <div class="adm-cell-main">
                                        <?php if ($c['screen_width'] !== null && $c['screen_height'] !== null): ?>
                                            <?= (int) $c['screen_width'] ?>×<?= (int) $c['screen_height'] ?>
                                            <?php if ($c['device_pixel_ratio'] !== null): ?>
                                                <span class="adm-muted">@<?= $e(rtrim(rtrim(number_format((float) $c['device_pixel_ratio'], 2, '.', ''), '0'), '.')) ?>x</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="adm-muted">—</span>
                                        <?php endif; ?>
                                        <?php if (!empty($c['display_mode_badge']) && $c['display_mode_badge'] !== '—'): ?>
                                            <span class="adm-mini-badge<?= ($c['display_mode'] ?? '') === 'pwa_standalone' ? ' adm-mini-badge--pwa' : '' ?>">
                                                <?= $e($c['display_mode_badge']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="adm-cell-sub">
                                        <?php if ($c['viewport_width'] !== null && $c['viewport_height'] !== null): ?>
                                            VP <?= (int) $c['viewport_width'] ?>×<?= (int) $c['viewport_height'] ?> ·
                                        <?php endif; ?>
                                        <?= $e($c['orientation_label']) ?>
                                    </div>
                                </td>
                                <td data-label="Dirección IP">
                                    <?php if (!empty($c['ip_address'])): ?>
                                        <a href="<?= $e($buildUrl(['ip' => (string) $c['ip_address'], 'page' => '1'])) ?>"
                                           class="adm-ip-link"
                                           title="Filtrar todas las conexiones de esta IP">
                                            <code><?= $e($c['ip_address']) ?></code>
                                        </a>
                                    <?php elseif (!empty($c['ip_anonymized'])): ?>
                                        <code><?= $e($c['ip_anonymized']) ?></code>
                                        <div class="adm-cell-sub"><span class="adm-mini-badge">Anonimizada</span></div>
                                    <?php else: ?>
                                        <span class="adm-muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="adm-pagination" aria-label="Paginación global de conexiones">
                    <span class="adm-muted">Página <?= $currentPage ?> de <?= $totalPages ?></span>
                    <div class="adm-pagination-links">
                        <?php if ($currentPage > 1): ?>
                            <a href="<?= $e($buildUrl(['page' => (string) ($currentPage - 1)])) ?>" class="adm-btn adm-btn-ghost adm-btn-sm">← Anterior</a>
                        <?php endif; ?>
                        <?php
                        $startP = max(1, $currentPage - 2);
                        $endP = min($totalPages, $currentPage + 2);
                        for ($p = $startP; $p <= $endP; $p++):
                        ?>
                            <a href="<?= $e($buildUrl(['page' => (string) $p])) ?>"
                               class="adm-btn adm-btn-sm <?= $p === $currentPage ? 'adm-btn-primary' : 'adm-btn-ghost' ?>"
                               <?= $p === $currentPage ? 'aria-current="page"' : '' ?>>
                                <?= $p ?>
                            </a>
                        <?php endfor; ?>
                        <?php if ($currentPage < $totalPages): ?>
                            <a href="<?= $e($buildUrl(['page' => (string) ($currentPage + 1)])) ?>" class="adm-btn adm-btn-ghost adm-btn-sm">Siguiente →</a>
                        <?php endif; ?>
                    </div>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <!-- BLOQUE DISCRETO DE PRIVACIDAD Y RETENCIÓN DE IPS -->
    <section class="adm-card adm-mt-md adm-retention-card" aria-label="Privacidad y política de retención de direcciones IP">
        <div class="adm-retention-inner">
            <div>
                <h2 class="adm-h3 adm-m-0">Privacidad y retención automática de IPs</h2>
                <p class="adm-muted adm-retention-meta">
                    <?php if ((int) ($retention['ip_retention_days'] ?? 0) > 0): ?>
                        Retención de IP completa: <strong><?= (int) $retention['ip_retention_days'] ?> días</strong> (después se enmascara a <code>/24</code> en IPv4 o <code>/48</code> en IPv6 conservando estadísticas).
                    <?php else: ?>
                        Anonimización automática desactivada (<code>ip_retention_days = 0</code>).
                    <?php endif; ?>
                    <?php if ((int) ($retention['connection_retention_days'] ?? 0) > 0): ?>
                        · Purga de historial antiguo: <strong><?= (int) $retention['connection_retention_days'] ?> días</strong>.
                    <?php else: ?>
                        · Historial técnico conservado sin IP completa tras la anonimización.
                    <?php endif; ?>
                    · Última ejecución: <strong><?= $e($retention['last_run_formatted'] ?? 'Todavía sin ejecutar') ?></strong>.
                </p>
            </div>
            <form method="post"
                  action="/merengue/connections/retention"
                  class="adm-inline-form"
                  data-admin-confirm-form
                  data-confirm-message="¿Ejecutar ahora un lote de anonimización/retención de IPs según la política configurada?">
                <?= $csrfField ?>
                <button type="submit" class="adm-btn adm-btn-ghost adm-btn-sm" data-submitting-label="Aplicando retención…">
                    Aplicar retención ahora
                </button>
            </form>
        </div>
    </section>
<?php endif; ?>
