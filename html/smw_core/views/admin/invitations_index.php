<?php
declare(strict_types=1);
/** @var array<string, int> $kpis */
/** @var array<int, array<string, mixed>> $items */
/** @var array<string, string> $filters */
/** @var array{id: int, nickname: string, player_id: string}|null $creatorFilter */
/** @var array<string, int> $pagination */
/** @var array<string, array{label: string, badge: string}> $statuses */
/** @var string $csrfField */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$buildUrl = static function (array $overrides = []) use ($filters, $pagination): string {
    $params = [
        'q' => $filters['q'] ?? '',
        'status' => $filters['status'] ?? 'all',
        'creator_id' => $filters['creator_id'] ?? '',
        'per_page' => $filters['per_page'] ?? '25',
        'page' => (string) ($pagination['page'] ?? 1),
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = (string) $v;
    }
    $clean = [];
    foreach ($params as $k => $v) {
        if (($k === 'q' || $k === 'creator_id') && $v === '') {
            continue;
        }
        if ($k === 'status' && $v === 'all') {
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
    return '/merengue/invitations' . ($qs !== '' ? '?' . $qs : '');
};

$currentUrl = $buildUrl();
$currentPage = (int) ($pagination['page'] ?? 1);
$totalPages = (int) ($pagination['total_pages'] ?? 1);
$totalItems = (int) ($pagination['total_items'] ?? 0);
$hasActiveFilters = ($filters['q'] ?? '') !== ''
    || ($filters['status'] ?? 'all') !== 'all'
    || ($filters['creator_id'] ?? '') !== '';
?>

<section class="adm-page-head">
    <div>
        <h1 class="adm-h1">🎟️ Gestión de invitaciones</h1>
        <p class="adm-muted">
            Control centralizado de todos los códigos generados por los jugadores (5 usos · 14 días). Los jugadores solo comparten al crear; aquí puedes consultar el historial completo, ver quién usó cada código y revocar invitaciones activas.
        </p>
    </div>
    <div class="adm-quick-sorts" aria-label="Filtros rápidos por estado">
        <a href="<?= $e($buildUrl(['status' => 'active', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($filters['status'] ?? 'all') === 'active' ? ' is-active' : '' ?>">
            ✅ Activas (<?= (int) ($kpis['active_count'] ?? 0) ?>)
        </a>
        <a href="<?= $e($buildUrl(['status' => 'exhausted', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($filters['status'] ?? 'all') === 'exhausted' ? ' is-active' : '' ?>">
            🎯 Agotadas (<?= (int) ($kpis['exhausted_count'] ?? 0) ?>)
        </a>
        <a href="<?= $e($buildUrl(['status' => 'expired', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($filters['status'] ?? 'all') === 'expired' ? ' is-active' : '' ?>">
            ⏳ Caducadas (<?= (int) ($kpis['expired_count'] ?? 0) ?>)
        </a>
        <a href="<?= $e($buildUrl(['status' => 'revoked', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($filters['status'] ?? 'all') === 'revoked' ? ' is-active' : '' ?>">
            🚫 Revocadas (<?= (int) ($kpis['revoked_count'] ?? 0) ?>)
        </a>
        <a href="<?= $e($buildUrl(['status' => 'all', 'page' => '1'])) ?>"
           class="adm-pill-btn<?= ($filters['status'] ?? 'all') === 'all' ? ' is-active' : '' ?>">
            Todas (<?= (int) ($kpis['total'] ?? 0) ?>)
        </a>
    </div>
</section>

<section class="adm-kpi-grid adm-kpi-grid--invitations" aria-label="Indicadores de invitaciones">
    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Total generadas</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['total'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Histórico completo</span>
    </article>

    <article class="adm-kpi-card adm-kpi-card--accent">
        <span class="adm-kpi-label">Activas</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['active_count'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Vigentes con usos libres</span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Agotadas</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['exhausted_count'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Usos completados</span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Caducadas</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['expired_count'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Plazo vencido</span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Revocadas</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['revoked_count'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Desactivadas manualmente</span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Registros realizados</span>
        <strong class="adm-kpi-value"><?= (int) ($kpis['total_uses'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Jugadores invitados</span>
    </article>
</section>

<section class="adm-card adm-toolbar-card" aria-label="Filtros de invitaciones">
    <?php if (is_array($creatorFilter ?? null)): ?>
        <div class="adm-creator-filter-banner">
            <span>
                Mostrando invitaciones creadas por
                <a href="/merengue/users/<?= (int) $creatorFilter['id'] ?>" class="adm-inline-link">
                    <strong><?= $e($creatorFilter['nickname']) ?></strong>
                </a>
                <code><?= $e($creatorFilter['player_id']) ?></code>
            </span>
            <a href="<?= $e($buildUrl(['creator_id' => '', 'page' => '1'])) ?>" class="adm-btn adm-btn-ghost adm-btn-xs">
                Quitar filtro de jugador ×
            </a>
        </div>
    <?php endif; ?>

    <form method="get" action="/merengue/invitations" class="adm-filter-form" data-admin-filter-form>
        <?php if (($filters['creator_id'] ?? '') !== ''): ?>
            <input type="hidden" name="creator_id" value="<?= $e($filters['creator_id']) ?>">
        <?php endif; ?>

        <div class="adm-filter-group adm-filter-group--search">
            <label for="inv_q" class="adm-label">Buscar</label>
            <input type="search"
                   id="inv_q"
                   name="q"
                   class="adm-input"
                   value="<?= $e($filters['q'] ?? '') ?>"
                   placeholder="Código SMW-XXXX-XXXX, nickname o SMW-XXXXXX…">
        </div>

        <div class="adm-filter-group">
            <label for="inv_status" class="adm-label">Estado</label>
            <select id="inv_status" name="status" class="adm-select" data-auto-submit>
                <option value="all"<?= ($filters['status'] ?? 'all') === 'all' ? ' selected' : '' ?>>Todos los estados</option>
                <?php foreach ($statuses as $stCode => $stMeta): ?>
                    <option value="<?= $e($stCode) ?>"<?= ($filters['status'] ?? 'all') === $stCode ? ' selected' : '' ?>>
                        <?= $e($stMeta['label']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="adm-filter-group">
            <label for="inv_per_page" class="adm-label">Por página</label>
            <select id="inv_per_page" name="per_page" class="adm-select" data-auto-submit>
                <?php foreach ([10, 25, 50, 100] as $pp): ?>
                    <option value="<?= $pp ?>"<?= (string) ($filters['per_page'] ?? '25') === (string) $pp ? ' selected' : '' ?>>
                        <?= $pp ?> resultados
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="adm-filter-actions">
            <button type="submit" class="adm-btn adm-btn-primary">Aplicar</button>
            <?php if ($hasActiveFilters): ?>
                <a href="/merengue/invitations" class="adm-btn adm-btn-ghost">Limpiar</a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section class="adm-card adm-table-card" aria-label="Listado global de invitaciones">
    <div class="adm-table-header">
        <span class="adm-muted">
            Mostrando <strong><?= count($items) ?></strong> de <strong><?= $totalItems ?></strong>
            <?= $totalItems === 1 ? 'invitación' : 'invitaciones' ?>
            <?php if ($hasActiveFilters): ?>(filtradas)<?php endif; ?>
        </span>
        <span class="adm-muted adm-tz-hint">Zona horaria: Europe/Madrid</span>
    </div>

    <?php if ($items === []): ?>
        <div class="adm-empty-state">
            <h2>No hay invitaciones que coincidan con estos filtros</h2>
            <p class="adm-muted">
                <?php if ($hasActiveFilters): ?>
                    Prueba a limpiar los filtros para ver todo el historial de invitaciones.
                <?php else: ?>
                    Todavía no se ha generado ningún código de invitación en la plataforma.
                <?php endif; ?>
            </p>
            <?php if ($hasActiveFilters): ?>
                <a href="/merengue/invitations" class="adm-btn adm-btn-primary adm-mt-sm">Ver todas las invitaciones</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="adm-table-wrap">
            <table class="adm-table adm-invitations-table">
                <thead>
                    <tr>
                        <th>Código y estado</th>
                        <th>Creador</th>
                        <th>Usos</th>
                        <th>Creación y caducidad</th>
                        <th>Usada por</th>
                        <th class="adm-th-actions">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <?php
                        $invId = (int) $item['id'];
                        $codeDisplay = (string) $item['code_display'];
                        $inviteUrl = (string) $item['invite_url'];
                        $stMeta = $item['status_meta'];
                        $isActive = !empty($item['is_active']);
                        $isCreatorSuspended = !empty($item['is_creator_suspended']);
                        $uses = is_array($item['uses'] ?? null) ? $item['uses'] : [];
                        ?>
                        <tr class="<?= $isActive ? '' : 'adm-row-muted' ?>">
                            <td data-label="Código y estado">
                                <div class="adm-cell-main adm-invite-code-cell">
                                    <code class="adm-code-strong"><?= $e($codeDisplay) ?></code>
                                    <span class="adm-badge <?= $e($stMeta['badge']) ?>"><?= $e($stMeta['label']) ?></span>
                                </div>
                                <?php if ($isActive && $isCreatorSuspended): ?>
                                    <div class="adm-cell-sub adm-text-danger">Pausada mientras el creador esté suspendido</div>
                                <?php elseif (!empty($item['revoked_at_formatted'])): ?>
                                    <div class="adm-cell-sub">Revocada: <?= $e((string) $item['revoked_at_formatted']) ?></div>
                                <?php endif; ?>
                            </td>

                            <td data-label="Creador">
                                <a href="/merengue/users/<?= (int) $item['creator_id'] ?>" class="adm-user-name">
                                    <?= $e($item['creator_nickname']) ?>
                                </a>
                                <div class="adm-cell-sub">
                                    <code><?= $e($item['creator_player_id']) ?></code>
                                    <?php if ($isCreatorSuspended): ?>
                                        <span class="adm-badge adm-badge-danger">Suspendido</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (($filters['creator_id'] ?? '') !== (string) $item['creator_id']): ?>
                                    <div class="adm-cell-sub">
                                        <a href="<?= $e($buildUrl(['creator_id' => (string) $item['creator_id'], 'page' => '1'])) ?>" class="adm-inline-link">
                                            Ver todas sus invitaciones
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td data-label="Usos">
                                <div class="adm-cell-main">
                                    <strong><?= (int) $item['usage_count'] ?> / <?= (int) $item['max_uses'] ?></strong>
                                </div>
                                <div class="adm-cell-sub">
                                    <?php if ($isActive): ?>
                                        <?= (int) $item['remaining_uses'] ?> <?= ((int) $item['remaining_uses']) === 1 ? 'uso libre' : 'usos libres' ?>
                                    <?php else: ?>
                                        <?= (int) $item['usage_count'] === 0 ? 'Sin utilizar' : 'Cerrada' ?>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td data-label="Creación y caducidad">
                                <div class="adm-cell-main">Creada: <?= $e($item['created_at_formatted']) ?></div>
                                <div class="adm-cell-sub">Caduca: <?= $e($item['expires_at_formatted']) ?></div>
                            </td>

                            <td data-label="Usada por">
                                <?php if ($uses === []): ?>
                                    <span class="adm-muted">Sin registros todavía</span>
                                <?php else: ?>
                                    <ul class="adm-invite-uses-list">
                                        <?php foreach ($uses as $u): ?>
                                            <li>
                                                <a href="/merengue/users/<?= (int) $u['user_id'] ?>" class="adm-inline-link">
                                                    <strong><?= $e($u['nickname']) ?></strong>
                                                </a>
                                                <code><?= $e($u['player_id']) ?></code>
                                                <span class="adm-muted">· <?= $e($u['used_at_formatted']) ?></span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </td>

                            <td data-label="Acciones" class="adm-td-actions">
                                <?php if ($isActive): ?>
                                    <div class="adm-row-actions adm-invite-row-actions">
                                        <button type="button"
                                                class="adm-btn adm-btn-ghost adm-btn-xs"
                                                data-admin-copy-text="<?= $e($inviteUrl) ?>">
                                            Copiar enlace
                                        </button>
                                        <form method="post"
                                              action="/merengue/invitations/<?= $invId ?>/revoke"
                                              class="adm-inline-form"
                                              data-admin-confirm-form
                                              data-confirm-message="¿Revocar la invitación <?= $e($codeDisplay) ?>? Dejará de aceptar nuevos registros, pero los jugadores ya registrados conservarán su cuenta y linaje.">
                                            <?= $csrfField ?>
                                            <input type="hidden" name="return_to" value="<?= $e($currentUrl) ?>">
                                            <button type="submit"
                                                    class="adm-btn adm-btn-danger-ghost adm-btn-xs"
                                                    data-submitting-label="Revocando…">
                                                Revocar
                                            </button>
                                        </form>
                                        <span class="adm-copy-feedback" aria-live="polite"></span>
                                    </div>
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
            <nav class="adm-pagination" aria-label="Paginación de invitaciones">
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
