<?php
declare(strict_types=1);
/** @var array<string, mixed> $kpis */
/** @var array<int, array<string, mixed>> $users */
/** @var array<string, string> $filters */
/** @var array<string, mixed> $pagination */
/** @var array{missions: int, phases: int} $contentTotals */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$buildUrl = static function (array $overrides = []) use ($filters, $pagination): string {
    $params = [
        'q' => $filters['q'] ?? '',
        'status' => $filters['status'] ?? 'all',
        'activity' => $filters['activity'] ?? 'all',
        'device' => $filters['device'] ?? 'all',
        'sort' => $filters['sort'] ?? 'playtime',
        'dir' => $filters['dir'] ?? 'desc',
        'per_page' => $filters['per_page'] ?? '25',
        'page' => (string) ($pagination['page'] ?? 1),
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = (string) $v;
    }
    // Limpiar parámetros vacíos o por defecto para URLs limpias
    $clean = [];
    foreach ($params as $k => $v) {
        if ($k === 'q' && $v === '') {
            continue;
        }
        if ($k === 'status' && $v === 'all') {
            continue;
        }
        if ($k === 'activity' && $v === 'all') {
            continue;
        }
        if ($k === 'device' && $v === 'all') {
            continue;
        }
        if ($k === 'page' && $v === '1') {
            continue;
        }
        $clean[$k] = $v;
    }
    $qs = http_build_query($clean);
    return '/merengue/users' . ($qs !== '' ? '?' . $qs : '');
};

$sortLink = static function (string $column) use ($filters, $buildUrl): string {
    $isCurrent = ($filters['sort'] ?? 'playtime') === $column;
    $nextDir = ($isCurrent && ($filters['dir'] ?? 'desc') === 'desc') ? 'asc' : 'desc';
    return $buildUrl(['sort' => $column, 'dir' => $nextDir, 'page' => '1']);
};

$sortArrow = static function (string $column) use ($filters): string {
    if (($filters['sort'] ?? 'playtime') !== $column) {
        return '↕';
    }
    return ($filters['dir'] ?? 'desc') === 'asc' ? '↑' : '↓';
};

$statusBadge = static fn (string $st): array => match ($st) {
    'active' => ['label' => 'Activo', 'class' => 'adm-badge-success'],
    'pending_verification' => ['label' => 'Pendiente verificación', 'class' => 'adm-badge-warning'],
    'suspended' => ['label' => 'Suspendido', 'class' => 'adm-badge-danger'],
    default => ['label' => $st, 'class' => 'adm-badge-neutral'],
};

$currentSort = (string) ($filters['sort'] ?? 'playtime');
$currentDir = (string) ($filters['dir'] ?? 'desc');
$currentPage = (int) ($pagination['page'] ?? 1);
$totalPages = (int) ($pagination['total_pages'] ?? 1);
$totalItems = (int) ($pagination['total_items'] ?? 0);
$hasActiveFilters = ($filters['q'] ?? '') !== '' || ($filters['status'] ?? 'all') !== 'all' || ($filters['activity'] ?? 'all') !== 'all' || ($filters['device'] ?? 'all') !== 'all';
?>
<section class="adm-page-head">
    <div>
        <h1 class="adm-h1">Analítica de usuarios</h1>
        <p class="adm-muted">
            Visibilidad integral de jugadores, última conexión real, horas activas de juego, avance y relaciones.
        </p>
    </div>
    <div class="adm-quick-sorts" aria-label="Ordenación rápida destacada">
        <a href="<?= $e($buildUrl(['sort' => 'playtime', 'dir' => 'desc', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($currentSort === 'playtime' && $currentDir === 'desc') ? ' is-active' : '' ?>">
            ⏱ Más horas de juego
        </a>
        <a href="<?= $e($buildUrl(['sort' => 'playtime', 'dir' => 'asc', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($currentSort === 'playtime' && $currentDir === 'asc') ? ' is-active' : '' ?>">
            ⏱ Menos horas
        </a>
        <a href="<?= $e($buildUrl(['sort' => 'last_seen', 'dir' => 'desc', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($currentSort === 'last_seen' && $currentDir === 'desc') ? ' is-active' : '' ?>">
            🟢 Última conexión
        </a>
        <a href="<?= $e($buildUrl(['sort' => 'progress', 'dir' => 'desc', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($currentSort === 'progress' && $currentDir === 'desc') ? ' is-active' : '' ?>">
            ★ Mayor avance
        </a>
        <a href="/merengue/levels" class="adm-pill-btn">
            🔓 Gestionar niveles en bloque
        </a>
    </div>
</section>

<section class="adm-kpi-grid" aria-label="Indicadores globales de la plataforma">
    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Usuarios totales</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['total_users'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">
            <?= (int) ($kpis['active_users'] ?? 0) ?> activos ·
            <?= (int) ($kpis['pending_users'] ?? 0) ?> pendientes ·
            <?= (int) ($kpis['suspended_users'] ?? 0) ?> suspendidos
        </span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Conexiones recientes</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['connected_24h'] ?? 0) ?> <small>en 24 h</small></strong>
        <span class="adm-kpi-sub">
            <?= (int) ($kpis['connected_7d'] ?? 0) ?> conectados en los últimos 7 días
        </span>
    </article>

    <article class="adm-kpi-card adm-kpi-card--accent">
        <span class="adm-kpi-label">Horas de juego acumuladas</span>
        <strong class="adm-kpi-value"><?= $e($kpis['total_play_formatted'] ?? '0 min') ?></strong>
        <span class="adm-kpi-sub">
            Últimos 7 días: <?= $e($kpis['play_7d_formatted'] ?? '0 min') ?>
        </span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Avance medio global</span>
        <strong class="adm-kpi-value"><?= number_format((float) ($kpis['avg_progress_percent'] ?? 0), 1, ',', '.') ?>%</strong>
        <span class="adm-kpi-sub">
            <?= (int) ($kpis['completed_missions_total'] ?? 0) ?> misiones · <?= (int) ($kpis['completed_phases_total'] ?? 0) ?> fases completadas
        </span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Invitaciones utilizadas</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['invitations_used'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">
            de <?= (int) ($kpis['invitations_created'] ?? 0) ?> códigos creados ·
            <a href="/merengue/invitations" class="adm-inline-link">Gestionar →</a>
        </span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Amistades activas</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['active_friendships'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">
            <?= (int) ($kpis['pending_friend_requests'] ?? 0) ?> pendientes · <?= (int) ($kpis['active_blocks'] ?? 0) ?> bloqueos
        </span>
    </article>
</section>

<section class="adm-card adm-toolbar-card" aria-label="Filtros y ordenación">
    <form method="get" action="/merengue/users" class="adm-filter-form" data-admin-filter-form>
        <div class="adm-filter-group adm-filter-group--search">
            <label for="f_q" class="adm-label">Buscar jugador o IP</label>
            <input type="search"
                   id="f_q"
                   name="q"
                   class="adm-input"
                   value="<?= $e($filters['q'] ?? '') ?>"
                   placeholder="Nickname, SMW-XXXXXX, correo o IP…">
        </div>

        <div class="adm-filter-group">
            <label for="f_status" class="adm-label">Estado</label>
            <select id="f_status" name="status" class="adm-select" data-auto-submit>
                <option value="all"<?= ($filters['status'] ?? 'all') === 'all' ? ' selected' : '' ?>>Todos los estados</option>
                <option value="active"<?= ($filters['status'] ?? '') === 'active' ? ' selected' : '' ?>>Activos</option>
                <option value="pending_verification"<?= ($filters['status'] ?? '') === 'pending_verification' ? ' selected' : '' ?>>Pendiente verificación</option>
                <option value="suspended"<?= ($filters['status'] ?? '') === 'suspended' ? ' selected' : '' ?>>Suspendidos</option>
            </select>
        </div>

        <div class="adm-filter-group">
            <label for="f_activity" class="adm-label">Actividad</label>
            <select id="f_activity" name="activity" class="adm-select" data-auto-submit>
                <option value="all"<?= ($filters['activity'] ?? 'all') === 'all' ? ' selected' : '' ?>>Cualquier actividad</option>
                <option value="active_7d"<?= ($filters['activity'] ?? '') === 'active_7d' ? ' selected' : '' ?>>Activos últimos 7 días</option>
                <option value="inactive_14d"<?= ($filters['activity'] ?? '') === 'inactive_14d' ? ' selected' : '' ?>>Inactivos &gt; 14 días</option>
                <option value="never_seen"<?= ($filters['activity'] ?? '') === 'never_seen' ? ' selected' : '' ?>>Sin conexión todavía</option>
            </select>
        </div>

        <div class="adm-filter-group">
            <label for="f_device" class="adm-label">Dispositivo</label>
            <select id="f_device" name="device" class="adm-select" data-auto-submit>
                <option value="all"<?= ($filters['device'] ?? 'all') === 'all' ? ' selected' : '' ?>>Todos</option>
                <option value="mobile"<?= ($filters['device'] ?? '') === 'mobile' ? ' selected' : '' ?>>📱 Móvil</option>
                <option value="tablet"<?= ($filters['device'] ?? '') === 'tablet' ? ' selected' : '' ?>>📲 Tablet</option>
                <option value="desktop"<?= ($filters['device'] ?? '') === 'desktop' ? ' selected' : '' ?>>💻 Escritorio</option>
            </select>
        </div>

        <div class="adm-filter-group">
            <label for="f_sort" class="adm-label">Ordenar por</label>
            <select id="f_sort" name="sort" class="adm-select" data-auto-submit>
                <option value="playtime"<?= $currentSort === 'playtime' ? ' selected' : '' ?>>Horas de juego</option>
                <option value="last_seen"<?= $currentSort === 'last_seen' ? ' selected' : '' ?>>Última conexión</option>
                <option value="progress"<?= $currentSort === 'progress' ? ' selected' : '' ?>>Nivel de avance</option>
                <option value="created_at"<?= $currentSort === 'created_at' ? ' selected' : '' ?>>Fecha de registro</option>
                <option value="nickname"<?= $currentSort === 'nickname' ? ' selected' : '' ?>>Nickname</option>
                <option value="friends"<?= $currentSort === 'friends' ? ' selected' : '' ?>>N.º de amigos</option>
                <option value="invited"<?= $currentSort === 'invited' ? ' selected' : '' ?>>N.º de invitados</option>
            </select>
        </div>

        <div class="adm-filter-group">
            <label for="f_dir" class="adm-label">Dirección</label>
            <select id="f_dir" name="dir" class="adm-select" data-auto-submit>
                <option value="desc"<?= $currentDir === 'desc' ? ' selected' : '' ?>>Mayor a menor / Reciente</option>
                <option value="asc"<?= $currentDir === 'asc' ? ' selected' : '' ?>>Menor a mayor / Antiguo</option>
            </select>
        </div>

        <div class="adm-filter-group adm-filter-group--small">
            <label for="f_per_page" class="adm-label">Mostrar</label>
            <select id="f_per_page" name="per_page" class="adm-select" data-auto-submit>
                <option value="25"<?= ($filters['per_page'] ?? '25') === '25' ? ' selected' : '' ?>>25</option>
                <option value="50"<?= ($filters['per_page'] ?? '') === '50' ? ' selected' : '' ?>>50</option>
                <option value="100"<?= ($filters['per_page'] ?? '') === '100' ? ' selected' : '' ?>>100</option>
                <option value="all"<?= ($filters['per_page'] ?? '') === 'all' ? ' selected' : '' ?>>Todos</option>
            </select>
        </div>

        <div class="adm-filter-actions">
            <button type="submit" class="adm-btn adm-btn-primary">Aplicar</button>
            <?php if ($hasActiveFilters): ?>
                <a href="/merengue/users" class="adm-btn adm-btn-ghost">Limpiar</a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section class="adm-card adm-table-card" aria-label="Listado maestro de usuarios">
    <div class="adm-table-header">
        <span class="adm-muted">
            Mostrando <strong><?= count($users) ?></strong> de <strong><?= $totalItems ?></strong>
            <?= $totalItems === 1 ? 'jugador' : 'jugadores' ?>
            <?php if ($hasActiveFilters): ?>(filtrados)<?php endif; ?>
            · Contenido publicado: <?= (int) ($contentTotals['missions'] ?? 0) ?> misiones / <?= (int) ($contentTotals['phases'] ?? 0) ?> fases
        </span>
        <span class="adm-muted adm-tz-hint">Zona horaria: Europe/Madrid</span>
    </div>

    <?php if ($users === []): ?>
        <div class="adm-empty-state">
            <h2>No hay jugadores que coincidan con los filtros</h2>
            <p class="adm-muted">Prueba a limpiar la búsqueda o cambiar el criterio de estado/actividad.</p>
            <a href="/merengue/users" class="adm-btn adm-btn-primary adm-mt-sm">Ver todos los usuarios</a>
        </div>
    <?php else: ?>
        <div class="adm-table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>
                            <a href="<?= $e($sortLink('nickname')) ?>" class="adm-th-sort<?= $currentSort === 'nickname' ? ' is-active' : '' ?>">
                                Jugador <span><?= $sortArrow('nickname') ?></span>
                            </a>
                        </th>
                        <th>Estado</th>
                        <th>
                            <a href="<?= $e($sortLink('last_seen')) ?>" class="adm-th-sort<?= $currentSort === 'last_seen' ? ' is-active' : '' ?>">
                                Última conexión <span><?= $sortArrow('last_seen') ?></span>
                            </a>
                        </th>
                        <th>Último dispositivo / IP</th>
                        <th>
                            <a href="<?= $e($sortLink('playtime')) ?>" class="adm-th-sort<?= $currentSort === 'playtime' ? ' is-active' : '' ?>">
                                Horas de juego <span><?= $sortArrow('playtime') ?></span>
                            </a>
                        </th>
                        <th>
                            <a href="<?= $e($sortLink('progress')) ?>" class="adm-th-sort<?= $currentSort === 'progress' ? ' is-active' : '' ?>">
                                Nivel de avance <span><?= $sortArrow('progress') ?></span>
                            </a>
                        </th>
                        <th>
                            <a href="<?= $e($sortLink('invited')) ?>" class="adm-th-sort<?= $currentSort === 'invited' ? ' is-active' : '' ?>">
                                Origen invitación <span><?= $sortArrow('invited') ?></span>
                            </a>
                        </th>
                        <th>
                            <a href="<?= $e($sortLink('friends')) ?>" class="adm-th-sort<?= $currentSort === 'friends' ? ' is-active' : '' ?>">
                                Amistades <span><?= $sortArrow('friends') ?></span>
                            </a>
                        </th>
                        <th class="adm-th-actions">Acciones rápidas</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <?php
                        $badge = $statusBadge((string) $u['account_status']);
                        $uid = (int) $u['id'];
                        $pct = (float) ($u['progress_percent'] ?? 0);
                        $pctInt = (int) round($pct);
                        $playTooltip = sprintf(
                            'Total: %s | Últimos 7 días: %s | Sesiones: %d (%d completadas) | Media: %s',
                            (string) $u['playtime_formatted'],
                            (string) $u['playtime_7d_formatted'],
                            (int) $u['sessions_count'],
                            (int) $u['completed_sessions'],
                            (string) $u['avg_session_formatted']
                        );
                        ?>
                        <tr>
                            <td data-label="Jugador">
                                <div class="adm-user-cell">
                                    <img src="<?= $e($u['avatar_url']) ?>" alt="" width="38" height="38" class="adm-avatar">
                                    <div class="adm-user-meta">
                                        <a href="/merengue/users/<?= $uid ?>" class="adm-user-name">
                                            <?= $e($u['nickname']) ?>
                                        </a>
                                        <div class="adm-user-sub">
                                            <code><?= $e($u['player_id']) ?></code>
                                            <?php if (!empty($u['birth_date_formatted']) && $u['age'] !== null): ?>
                                                <span title="Cumpleaños: <?= $e((string) $u['birth_date_formatted']) ?>">· <?= (int) $u['age'] ?> años (<?= $e((string) $u['birth_date_formatted']) ?>)</span>
                                            <?php elseif ($u['age'] !== null): ?>
                                                <span>· <?= (int) $u['age'] ?> años</span>
                                            <?php elseif (!empty($u['birth_date_formatted'])): ?>
                                                <span title="Cumpleaños: <?= $e((string) $u['birth_date_formatted']) ?>">· <?= $e((string) $u['birth_date_formatted']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="adm-user-email"><?= $e($u['email']) ?></div>
                                    </div>
                                </div>
                            </td>

                            <td data-label="Estado">
                                <span class="adm-badge <?= $e($badge['class']) ?>"><?= $e($badge['label']) ?></span>
                                <div class="adm-cell-sub">Alta: <?= $e($u['created_at_formatted']) ?></div>
                            </td>

                            <td data-label="Última conexión">
                                <div class="adm-cell-main"><?= $e($u['last_seen_relative']) ?></div>
                                <div class="adm-cell-sub"><?= $e($u['last_seen_formatted']) ?></div>
                            </td>

                            <td data-label="Dispositivo / IP">
                                <?php if (!empty($u['last_device_label']) || !empty($u['last_os_name'])): ?>
                                    <div class="adm-device-cell-main">
                                        <?php if (!empty($u['last_device_icon'])): ?>
                                            <span aria-hidden="true"><?= $e($u['last_device_icon']) ?></span>
                                        <?php endif; ?>
                                        <span><?= $e($u['last_device_label'] ?: ($u['last_os_name'] ?? 'Dispositivo')) ?></span>
                                        <?php if (!empty($u['last_display_mode_badge']) && $u['last_display_mode_badge'] !== '—'): ?>
                                            <span class="adm-mini-badge<?= ($u['last_display_mode'] ?? '') === 'pwa_standalone' ? ' adm-mini-badge--pwa' : '' ?>">
                                                <?= $e($u['last_display_mode_badge']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($u['last_resolution'])): ?>
                                        <div class="adm-cell-sub"><?= $e($u['last_resolution']) ?></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="adm-muted">Sin datos aún</span>
                                <?php endif; ?>
                                <?php if (!empty($u['last_ip_address'])): ?>
                                    <div class="adm-cell-sub adm-ip-sub">
                                        <a href="/merengue/connections?ip=<?= rawurlencode((string) $u['last_ip_address']) ?>"
                                           class="adm-ip-link"
                                           title="Ver todas las conexiones desde esta IP">
                                            <code><?= $e($u['last_ip_address']) ?></code>
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td data-label="Horas de juego" title="<?= $e($playTooltip) ?>">
                                <div class="adm-cell-main adm-playtime-val"><?= $e($u['playtime_formatted']) ?></div>
                                <div class="adm-cell-sub">
                                    <?= (int) $u['sessions_count'] ?> <?= ((int) $u['sessions_count']) === 1 ? 'sesión' : 'sesiones' ?>
                                    <?php if ((int) $u['playtime_7d_seconds'] > 0): ?>
                                        · 7d: <?= $e($u['playtime_7d_formatted']) ?>
                                    <?php endif; ?>
                                </div>
                                <?php if ((int) ($u['total_app_seconds'] ?? 0) > 0): ?>
                                    <div class="adm-cell-sub">App/PWA: <?= $e($u['app_time_formatted'] ?? '0 min') ?></div>
                                <?php endif; ?>
                            </td>

                            <td data-label="Nivel de avance">
                                <div class="adm-progress-cell">
                                    <div class="adm-progress-top">
                                        <strong><?= number_format($pct, 1, ',', '.') ?>%</strong>
                                        <span><?= (int) $u['completed_missions'] ?>/<?= (int) $u['total_missions'] ?> misiones · <?= (int) $u['completed_phases'] ?>/<?= (int) $u['total_phases'] ?> fases · <?= (int) $u['rewards_count'] ?> sellos</span>
                                    </div>
                                    <div class="adm-progress-track" aria-hidden="true">
                                        <div class="adm-progress-fill" style="width: <?= $pctInt ?>%;"></div>
                                    </div>
                                    <?php if (is_array($u['last_mission'] ?? null)): ?>
                                        <div class="adm-cell-sub">
                                            Última: <?= $e($u['last_mission']['name']) ?>
                                            (<?= $u['last_mission']['status'] === 'completed' ? 'completada' : 'en curso' ?>)
                                        </div>
                                    <?php else: ?>
                                        <div class="adm-cell-sub">Sin misiones iniciadas</div>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td data-label="Origen invitación">
                                <?php if (is_array($u['inviter'] ?? null)): ?>
                                    <a href="/merengue/users/<?= (int) $u['inviter']['id'] ?>" class="adm-inline-link">
                                        <?= $e($u['inviter']['nickname']) ?>
                                    </a>
                                    <div class="adm-cell-sub"><code><?= $e($u['inviter']['player_id']) ?></code></div>
                                <?php else: ?>
                                    <span class="adm-badge adm-badge-gold">★ Cuenta fundadora / Raíz</span>
                                <?php endif; ?>
                                <div class="adm-cell-sub">
                                    Invitados por él: <strong><?= (int) $u['invited_count'] ?></strong>
                                </div>
                            </td>

                            <td data-label="Amistades">
                                <div class="adm-cell-main">
                                    <?= (int) $u['friends_count'] ?> <?= ((int) $u['friends_count']) === 1 ? 'amigo' : 'amigos' ?>
                                </div>
                                <?php if ((int) $u['pending_requests_count'] > 0 || (int) $u['blocks_count'] > 0): ?>
                                    <div class="adm-cell-badges">
                                        <?php if ((int) $u['pending_requests_count'] > 0): ?>
                                            <span class="adm-mini-badge adm-mini-badge--warn">
                                                <?= (int) $u['pending_requests_count'] ?> pend.
                                            </span>
                                        <?php endif; ?>
                                        <?php if ((int) $u['blocks_count'] > 0): ?>
                                            <span class="adm-mini-badge adm-mini-badge--danger">
                                                <?= (int) $u['blocks_count'] ?> bloq.
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td data-label="Acciones" class="adm-td-actions">
                                <div class="adm-row-actions">
                                    <a href="/merengue/users/<?= $uid ?>" class="adm-btn adm-btn-primary adm-btn-xs">
                                        Ficha
                                    </a>
                                    <a href="/merengue/users/<?= $uid ?>#tab-connections" class="adm-btn adm-btn-ghost adm-btn-xs" title="Ver historial de conexiones, dispositivos e IPs">
                                        📱 Conexiones
                                    </a>
                                    <a href="/merengue/users/<?= $uid ?>#tab-progress" class="adm-btn adm-btn-ghost adm-btn-xs" title="Gestionar desbloqueos de niveles y progreso">
                                        🔓 Niveles
                                    </a>
                                    <a href="/merengue/users/<?= $uid ?>#tab-invitations" class="adm-btn adm-btn-ghost adm-btn-xs" title="Ver grafo de origen e invitaciones">
                                        🌳 Invitaciones
                                    </a>
                                    <a href="/merengue/users/<?= $uid ?>#tab-friendships" class="adm-btn adm-btn-ghost adm-btn-xs" title="Ver grafo de red de amistades">
                                        🕸 Amistades
                                    </a>
                                    <?php if ((string) $u['account_status'] !== 'suspended'): ?>
                                        <a href="/merengue/users/<?= $uid ?>#account-moderation" class="adm-btn adm-btn-warning-ghost adm-btn-xs" title="Bloquear (suspender) el acceso de esta cuenta">
                                            Bloquear
                                        </a>
                                    <?php else: ?>
                                        <a href="/merengue/users/<?= $uid ?>#account-moderation" class="adm-btn adm-btn-success-ghost adm-btn-xs" title="Desbloquear (reactivar) el acceso de esta cuenta">
                                            Desbloquear
                                        </a>
                                    <?php endif; ?>
                                    <a href="/merengue/users/<?= $uid ?>/delete" class="adm-btn adm-btn-danger-ghost adm-btn-xs" title="Revisar impacto y eliminar cuenta">
                                        Eliminar
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="adm-pagination" aria-label="Paginación de usuarios">
                <span class="adm-muted">Página <?= $currentPage ?> de <?= $totalPages ?></span>
                <div class="adm-pagination-links">
                    <?php if ($currentPage > 1): ?>
                        <a href="<?= $e($buildUrl(['page' => (string) ($currentPage - 1)])) ?>" class="adm-btn adm-btn-ghost adm-btn-sm">
                            ← Anterior
                        </a>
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
                        <a href="<?= $e($buildUrl(['page' => (string) ($currentPage + 1)])) ?>" class="adm-btn adm-btn-ghost adm-btn-sm">
                            Siguiente →
                        </a>
                    <?php endif; ?>
                </div>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
