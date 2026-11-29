<?php
declare(strict_types=1);
/** @var array<string, int> $kpis */
/** @var array<int, array<string, mixed>> $items */
/** @var array<string, string> $filters */
/** @var array<string, int> $pagination */
/** @var array<string, array<string, string>> $categories */
/** @var array<string, array<string, mixed>> $areas */
/** @var array<string, array<string, mixed>> $feelings */
/** @var array<string, array<string, string>> $statuses */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$buildUrl = static function (array $overrides = []) use ($filters, $pagination): string {
    $params = [
        'q' => $filters['q'] ?? '',
        'status' => $filters['status'] ?? 'all',
        'category' => $filters['category'] ?? 'all',
        'area_code' => $filters['area_code'] ?? 'all',
        'feeling_code' => $filters['feeling_code'] ?? 'all',
        'per_page' => $filters['per_page'] ?? '25',
        'page' => (string) ($pagination['page'] ?? 1),
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = (string) $v;
    }
    $clean = [];
    foreach ($params as $k => $v) {
        if ($k === 'q' && $v === '') {
            continue;
        }
        if (in_array($k, ['status', 'category', 'area_code', 'feeling_code'], true) && $v === 'all') {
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
    return '/merengue/suggestions' . ($qs !== '' ? '?' . $qs : '');
};

$currentPage = (int) ($pagination['page'] ?? 1);
$totalPages = (int) ($pagination['total_pages'] ?? 1);
$totalItems = (int) ($pagination['total_items'] ?? 0);
$hasActiveFilters = ($filters['q'] ?? '') !== ''
    || ($filters['status'] ?? 'all') !== 'all'
    || ($filters['category'] ?? 'all') !== 'all'
    || ($filters['area_code'] ?? 'all') !== 'all'
    || ($filters['feeling_code'] ?? 'all') !== 'all';
?>

<section class="adm-page-head">
    <div>
        <h1 class="adm-h1">💡 Buzón de ideas</h1>
        <p class="adm-muted">
            Sugerencias, mejoras y avisos enviados por los jugadores desde el «Taller de Ideas». Gestión privada y respuesta unidireccional.
        </p>
    </div>
    <div class="adm-quick-sorts" aria-label="Accesos rápidos de filtrado">
        <a href="<?= $e($buildUrl(['status' => 'new', 'category' => 'all', 'feeling_code' => 'all', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($filters['status'] ?? 'all') === 'new' && ($filters['category'] ?? 'all') === 'all' ? ' is-active' : '' ?>">
            📮 Sin leer (<?= (int) ($kpis['new_count'] ?? 0) ?>)
        </a>
        <a href="<?= $e($buildUrl(['status' => 'all', 'category' => 'bug', 'feeling_code' => 'blocker', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($filters['category'] ?? 'all') === 'bug' && ($filters['feeling_code'] ?? 'all') === 'blocker' ? ' is-active' : '' ?>">
            🛑 Fallos urgentes (<?= (int) ($kpis['urgent_bugs'] ?? 0) ?>)
        </a>
        <a href="<?= $e($buildUrl(['status' => 'planned', 'category' => 'all', 'feeling_code' => 'all', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($filters['status'] ?? 'all') === 'planned' ? ' is-active' : '' ?>">
            🛠️ En marcha (<?= (int) ($kpis['planned_count'] ?? 0) ?>)
        </a>
        <a href="<?= $e($buildUrl(['status' => 'done', 'category' => 'all', 'feeling_code' => 'all', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($filters['status'] ?? 'all') === 'done' ? ' is-active' : '' ?>">
            🎉 Hechas realidad (<?= (int) ($kpis['done_count'] ?? 0) ?>)
        </a>
    </div>
</section>

<section class="adm-kpi-grid adm-kpi-grid--suggestions" aria-label="Indicadores del buzón de ideas">
    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Total de ideas</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['total'] ?? 0) ?></strong>
        <span class="adm-kpi-sub"><?= (int) ($kpis['reviewing_count'] ?? 0) ?> en revisión</span>
    </article>

    <article class="adm-kpi-card adm-kpi-card--accent">
        <span class="adm-kpi-label">Sin leer (nuevas)</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['new_count'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Pendientes de abrir</span>
    </article>

    <article class="adm-kpi-card<?= ((int) ($kpis['urgent_bugs'] ?? 0)) > 0 ? ' adm-kpi-card--urgent' : '' ?>">
        <span class="adm-kpi-label">Fallos urgentes</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['urgent_bugs'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Fallo + bloqueo abierto</span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">En marcha</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['planned_count'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Planificadas para construir</span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Hechas realidad</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['done_count'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Publicadas en el juego</span>
    </article>
</section>

<section class="adm-card adm-toolbar-card" aria-label="Filtros del buzón de ideas">
    <form method="get" action="/merengue/suggestions" class="adm-filter-form" data-admin-filter-form>
        <div class="adm-filter-group adm-filter-group--search">
            <label for="sf_q" class="adm-label">Buscar</label>
            <input type="search"
                   id="sf_q"
                   name="q"
                   class="adm-input"
                   value="<?= $e($filters['q'] ?? '') ?>"
                   placeholder="Nickname, SMW-XXXXXX o texto…">
        </div>

        <div class="adm-filter-group">
            <label for="sf_status" class="adm-label">Estado</label>
            <select id="sf_status" name="status" class="adm-select" data-auto-submit>
                <option value="all"<?= ($filters['status'] ?? 'all') === 'all' ? ' selected' : '' ?>>Todos los estados</option>
                <?php foreach ($statuses as $stCode => $stMeta): ?>
                    <option value="<?= $e($stCode) ?>"<?= ($filters['status'] ?? 'all') === $stCode ? ' selected' : '' ?>>
                        <?= $e($stMeta['icon'] . ' ' . $stMeta['admin_label']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="adm-filter-group">
            <label for="sf_category" class="adm-label">Categoría</label>
            <select id="sf_category" name="category" class="adm-select" data-auto-submit>
                <option value="all"<?= ($filters['category'] ?? 'all') === 'all' ? ' selected' : '' ?>>Todas las categorías</option>
                <?php foreach ($categories as $catCode => $catMeta): ?>
                    <option value="<?= $e($catCode) ?>"<?= ($filters['category'] ?? 'all') === $catCode ? ' selected' : '' ?>>
                        <?= $e($catMeta['icon'] . ' ' . $catMeta['label']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="adm-filter-group">
            <label for="sf_area" class="adm-label">Lugar</label>
            <select id="sf_area" name="area_code" class="adm-select" data-auto-submit>
                <option value="all"<?= ($filters['area_code'] ?? 'all') === 'all' ? ' selected' : '' ?>>Todos los lugares</option>
                <?php foreach ($areas as $areaCode => $areaMeta): ?>
                    <option value="<?= $e($areaCode) ?>"<?= ($filters['area_code'] ?? 'all') === $areaCode ? ' selected' : '' ?>>
                        <?= $e($areaMeta['icon'] . ' ' . $areaMeta['label']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="adm-filter-group">
            <label for="sf_feeling" class="adm-label">Emoción / Impacto</label>
            <select id="sf_feeling" name="feeling_code" class="adm-select" data-auto-submit>
                <option value="all"<?= ($filters['feeling_code'] ?? 'all') === 'all' ? ' selected' : '' ?>>Cualquier impacto</option>
                <?php foreach ($feelings as $fCode => $fMeta): ?>
                    <option value="<?= $e($fCode) ?>"<?= ($filters['feeling_code'] ?? 'all') === $fCode ? ' selected' : '' ?>>
                        <?= $e($fMeta['icon'] . ' ' . $fMeta['label']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="adm-filter-actions">
            <button type="submit" class="adm-btn adm-btn-primary">Aplicar</button>
            <?php if ($hasActiveFilters): ?>
                <a href="/merengue/suggestions" class="adm-btn adm-btn-ghost">Limpiar</a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section class="adm-card adm-table-card" aria-label="Listado de sugerencias de jugadores">
    <div class="adm-table-header">
        <span class="adm-muted">
            Mostrando <strong><?= count($items) ?></strong> de <strong><?= $totalItems ?></strong>
            <?= $totalItems === 1 ? 'idea' : 'ideas' ?>
            <?php if ($hasActiveFilters): ?>(filtradas)<?php endif; ?>
        </span>
        <span class="adm-muted adm-tz-hint">Zona horaria: Europe/Madrid</span>
    </div>

    <?php if ($items === []): ?>
        <div class="adm-empty-state">
            <h2>No hay sugerencias que coincidan con estos filtros</h2>
            <p class="adm-muted">
                <?php if ($hasActiveFilters): ?>
                    Prueba a limpiar los filtros para ver todo el buzón.
                <?php else: ?>
                    Todavía no se ha recibido ninguna idea desde el Taller de Ideas.
                <?php endif; ?>
            </p>
            <?php if ($hasActiveFilters): ?>
                <a href="/merengue/suggestions" class="adm-btn adm-btn-primary adm-mt-sm">Ver todas las ideas</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="adm-table-wrap">
            <table class="adm-table adm-suggestions-table">
                <thead>
                    <tr>
                        <th>ID y fecha</th>
                        <th>Jugador</th>
                        <th>Categoría y lugar</th>
                        <th>Emoción / Prioridad</th>
                        <th>Extracto</th>
                        <th>Estado</th>
                        <th class="adm-th-actions">Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <?php
                        $id = (int) $item['id'];
                        $cat = $item['category_meta'];
                        $area = $item['area_meta'];
                        $sub = $item['sub_area_meta'];
                        $feel = $item['feeling_meta'];
                        $st = $item['status_meta'];
                        $isUrgent = !empty($item['is_urgent_bug']) && !in_array($item['status'], ['done', 'archived'], true);
                        ?>
                        <tr class="<?= $isUrgent ? 'adm-row-urgent' : '' ?>">
                            <td data-label="ID y fecha">
                                <div class="adm-cell-main"><strong>#<?= $id ?></strong></div>
                                <div class="adm-cell-sub"><?= $e($item['created_at_formatted']) ?></div>
                            </td>

                            <td data-label="Jugador">
                                <a href="/merengue/users/<?= (int) $item['user_id'] ?>" class="adm-user-name">
                                    <?= $e($item['user_nickname']) ?>
                                </a>
                                <div class="adm-cell-sub"><code><?= $e($item['user_player_id']) ?></code></div>
                            </td>

                            <td data-label="Categoría y lugar">
                                <div class="adm-cell-main">
                                    <?= $e($cat['icon']) ?> <?= $e($cat['short_label']) ?>
                                </div>
                                <div class="adm-cell-sub">
                                    <?= $e($area['icon']) ?> <?= $e($area['label']) ?>
                                    <?php if (is_array($sub)): ?>
                                        · <?= $e($sub['icon']) ?> <?= $e($sub['label']) ?>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td data-label="Emoción / Prioridad">
                                <span class="adm-mini-badge<?= $isUrgent ? ' adm-mini-badge--danger' : '' ?>">
                                    <?= $e($feel['icon']) ?> <?= $e($feel['label']) ?>
                                </span>
                                <?php if ($isUrgent): ?>
                                    <div class="adm-cell-sub adm-text-danger">Prioridad alta</div>
                                <?php endif; ?>
                            </td>

                            <td data-label="Extracto">
                                <div class="adm-suggestion-excerpt"><?= $e($item['excerpt']) ?></div>
                                <div class="adm-cell-badges">
                                    <?php if (!empty($item['admin_public_reply'])): ?>
                                        <span class="adm-mini-badge adm-mini-badge--ok">💬 Respondida</span>
                                    <?php endif; ?>
                                    <?php if (!empty($item['admin_internal_note'])): ?>
                                        <span class="adm-mini-badge">📝 Nota interna</span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td data-label="Estado">
                                <span class="adm-badge <?= $e($st['admin_badge']) ?>">
                                    <?= $e($st['icon']) ?> <?= $e($st['admin_label']) ?>
                                </span>
                            </td>

                            <td data-label="Acción" class="adm-td-actions">
                                <a href="/merengue/suggestions/<?= $id ?>" class="adm-btn adm-btn-primary adm-btn-xs">
                                    Abrir
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="adm-pagination" aria-label="Paginación del buzón de ideas">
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
