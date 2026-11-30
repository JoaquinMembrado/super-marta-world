<?php
declare(strict_types=1);
/** @var array<string, mixed> $detail */
/** @var array<string, mixed>|null $connectionsReport */
/** @var array<string, mixed>|null $moderation */
/** @var array<string, mixed>|null $levelUnlocks */
/** @var array<string, string>|null $levelUnlockReasons */
/** @var array<string, string> $suspendReasons */
/** @var array<string, string> $unsuspendReasons */
/** @var array<string, mixed>|null $moderationOld */
/** @var int|null $userSuggestionsCount */
/** @var string $csrfField */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$u = $detail['user'];
$pt = $detail['playtime'];
$prog = $detail['progress'];
$soc = $detail['social'];
$breadcrumb = is_array($detail['invitation_breadcrumb'] ?? null) ? $detail['invitation_breadcrumb'] : [];
$uid = (int) $u['id'];

$mod = is_array($moderation ?? null) ? $moderation : [
    'user_id' => $uid,
    'player_id' => (string) $u['player_id'],
    'nickname' => (string) $u['nickname'],
    'account_status' => (string) $u['account_status'],
    'email_verified_at' => null,
    'is_suspended' => (string) $u['account_status'] === 'suspended',
    'restore_status' => 'active',
    'active_sessions_count' => 0,
    'active_invitations_count' => 0,
    'is_last_active_user' => false,
    'current_suspension' => null,
    'history' => [],
];
$modIsSuspended = !empty($mod['is_suspended']);
$modRestoreStatus = (string) ($mod['restore_status'] ?? 'active');
$modRestoreLabel = $modRestoreStatus === 'active' ? 'Activo' : 'Pendiente de verificación';
$modActiveSessions = (int) ($mod['active_sessions_count'] ?? 0);
$modActiveInvitations = (int) ($mod['active_invitations_count'] ?? 0);
$modIsLastActive = !empty($mod['is_last_active_user']);
$modCurrentSuspension = is_array($mod['current_suspension'] ?? null) ? $mod['current_suspension'] : null;
$modHistory = is_array($mod['history'] ?? null) ? $mod['history'] : [];
$modSuspendReasons = is_array($suspendReasons ?? null) ? $suspendReasons : [];
$modUnsuspendReasons = is_array($unsuspendReasons ?? null) ? $unsuspendReasons : [];
$modOld = is_array($moderationOld ?? null) ? $moderationOld : [];
$modOldAction = (string) ($modOld['action'] ?? '');
$modOldReasonCode = (string) ($modOld['reason_code'] ?? '');
$modOldReasonNote = (string) ($modOld['reason_note'] ?? '');

$lvlCtx = is_array($levelUnlocks ?? null) ? $levelUnlocks : [
    'migration_ready' => false,
    'unlocks_by_mission' => [],
    'history' => [],
];
$lvlMigrationReady = !empty($lvlCtx['migration_ready']);
$lvlUnlocksByMission = is_array($lvlCtx['unlocks_by_mission'] ?? null) ? $lvlCtx['unlocks_by_mission'] : [];
$lvlHistory = is_array($lvlCtx['history'] ?? null) ? $lvlCtx['history'] : [];
$lvlReasons = is_array($levelUnlockReasons ?? null) ? $levelUnlockReasons : [];
$userAccountStatus = (string) ($u['account_status'] ?? 'active');

$connReport = is_array($connectionsReport ?? null) ? $connectionsReport : [
    'migration_ready' => false,
    'summary' => [
        'total_connections' => 0,
        'total_app_seconds' => 0,
        'total_app_formatted' => '0 min',
        'avg_connection_seconds' => 0,
        'avg_connection_formatted' => '0 min',
        'distinct_devices' => 0,
        'distinct_ips_30d' => 0,
    ],
    'devices' => [],
    'connections' => [],
    'filters' => [
        'conn_from' => '',
        'conn_to' => '',
        'conn_device' => 'all',
        'conn_mode' => 'all',
        'conn_ip' => '',
        'conn_per_page' => '20',
    ],
    'pagination' => [
        'page' => 1,
        'per_page' => 20,
        'total_items' => 0,
        'total_pages' => 1,
    ],
];
$connMigrationReady = !empty($connReport['migration_ready']);
$connSummary = is_array($connReport['summary'] ?? null) ? $connReport['summary'] : [];
$connDevices = is_array($connReport['devices'] ?? null) ? $connReport['devices'] : [];
$connRows = is_array($connReport['connections'] ?? null) ? $connReport['connections'] : [];
$connFilters = is_array($connReport['filters'] ?? null) ? $connReport['filters'] : [];
$connPagination = is_array($connReport['pagination'] ?? null) ? $connReport['pagination'] : ['page' => 1, 'total_items' => 0, 'total_pages' => 1];
$connHasActiveFilters = ($connFilters['conn_from'] ?? '') !== ''
    || ($connFilters['conn_to'] ?? '') !== ''
    || ($connFilters['conn_device'] ?? 'all') !== 'all'
    || ($connFilters['conn_mode'] ?? 'all') !== 'all'
    || ($connFilters['conn_ip'] ?? '') !== '';

$buildConnUrl = static function (array $overrides = []) use ($uid, $connFilters, $connPagination): string {
    $params = [
        'conn_from' => $connFilters['conn_from'] ?? '',
        'conn_to' => $connFilters['conn_to'] ?? '',
        'conn_device' => $connFilters['conn_device'] ?? 'all',
        'conn_mode' => $connFilters['conn_mode'] ?? 'all',
        'conn_ip' => $connFilters['conn_ip'] ?? '',
        'conn_per_page' => $connFilters['conn_per_page'] ?? '20',
        'conn_page' => (string) ($connPagination['page'] ?? 1),
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = (string) $v;
    }
    $clean = [];
    foreach ($params as $k => $v) {
        if ($v === '' || ($k === 'conn_device' && $v === 'all') || ($k === 'conn_mode' && $v === 'all') || ($k === 'conn_page' && $v === '1') || ($k === 'conn_per_page' && $v === '20')) {
            continue;
        }
        $clean[$k] = $v;
    }
    $qs = http_build_query($clean);
    return '/merengue/users/' . $uid . ($qs !== '' ? '?' . $qs : '') . '#tab-connections';
};

$statusBadge = match ((string) $u['account_status']) {
    'active' => ['label' => 'Activo', 'class' => 'adm-badge-success'],
    'pending_verification' => ['label' => 'Pendiente verificación', 'class' => 'adm-badge-warning'],
    'suspended' => ['label' => 'Suspendido', 'class' => 'adm-badge-danger'],
    default => ['label' => (string) $u['account_status'], 'class' => 'adm-badge-neutral'],
};

$missionStateMeta = static fn (string $st): array => match ($st) {
    'completed' => ['label' => 'Completada', 'class' => 'adm-badge-success'],
    'in_progress' => ['label' => 'En curso', 'class' => 'adm-badge-info'],
    'available' => ['label' => 'Disponible', 'class' => 'adm-badge-warning'],
    default => ['label' => 'Bloqueada', 'class' => 'adm-badge-neutral'],
};
?>
<div class="adm-back-row">
    <a href="/merengue/users" class="adm-btn adm-btn-ghost adm-btn-sm">← Volver al listado de usuarios</a>
    <span class="adm-muted">ID interno #<?= $uid ?> · Zona horaria: Europe/Madrid</span>
</div>

<section class="adm-card adm-hero-card">
    <div class="adm-hero-main">
        <img src="<?= $e($u['avatar_url']) ?>" alt="" width="64" height="64" class="adm-avatar adm-avatar--lg">
        <div>
            <div class="adm-hero-title-row">
                <h1 class="adm-h1"><?= $e($u['nickname']) ?></h1>
                <span class="adm-badge <?= $e($statusBadge['class']) ?>"><?= $e($statusBadge['label']) ?></span>
                <?php if ($u['inviter'] === null): ?>
                    <span class="adm-badge adm-badge-gold">★ Cuenta fundadora / Raíz</span>
                <?php endif; ?>
            </div>
            <div class="adm-hero-meta">
                <code><?= $e($u['player_id']) ?></code>
                <span>·</span>
                <span><?= $e($u['email']) ?></span>
                <?php if (!empty($u['birth_date_formatted'])): ?>
                    <span>·</span>
                    <span>
                        Cumpleaños: <?= $e((string) $u['birth_date_formatted']) ?>
                        <?php if ($u['age'] !== null): ?>
                            · <?= (int) $u['age'] ?> años
                        <?php endif; ?>
                        (dato privado)
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="adm-hero-stats">
        <div class="adm-mini-stat">
            <span>Última conexión</span>
            <strong><?= $e($u['last_seen_relative']) ?></strong>
            <small><?= $e($u['last_seen_at_formatted']) ?></small>
        </div>
        <div class="adm-mini-stat">
            <span>Horas de juego</span>
            <strong><?= $e($pt['total_formatted']) ?></strong>
            <small>7 días: <?= $e($pt['last_7d_formatted']) ?></small>
        </div>
        <div class="adm-mini-stat">
            <span>Progreso global</span>
            <strong><?= number_format((float) $prog['percent'], 1, ',', '.') ?>%</strong>
            <small><?= (int) $prog['completed_missions'] ?>/<?= (int) $prog['total_missions'] ?> misiones · <?= (int) $prog['completed_phases'] ?>/<?= (int) $prog['total_phases'] ?> fases</small>
        </div>
        <div class="adm-mini-stat">
            <span>Red social</span>
            <strong><?= (int) $soc['friends_count'] ?> amigos</strong>
            <small>
                <?= (int) $soc['invited_count'] ?> invitados · <?= (int) $soc['blocks_count'] ?> bloqueos ·
                <a href="/merengue/invitations?creator_id=<?= $uid ?>" class="adm-inline-link">Ver códigos →</a>
            </small>
        </div>
        <div class="adm-mini-stat">
            <span>Taller de Ideas</span>
            <strong><?= (int) ($userSuggestionsCount ?? 0) ?> <?= ((int) ($userSuggestionsCount ?? 0)) === 1 ? 'idea' : 'ideas' ?></strong>
            <small>
                <a href="/merengue/suggestions?q=<?= rawurlencode((string) $u['player_id']) ?>" class="adm-inline-link">
                    Ver en Buzón de ideas →
                </a>
            </small>
        </div>
    </div>
</section>

<nav class="adm-tabs" role="tablist" aria-label="Secciones de la ficha del jugador" data-admin-tabs>
    <button type="button" class="adm-tab is-active" role="tab" aria-selected="true" aria-controls="tab-overview" data-tab-target="tab-overview">
        Resumen y actividad
    </button>
    <button type="button" class="adm-tab" role="tab" aria-selected="false" aria-controls="tab-connections" data-tab-target="tab-connections">
        📱 Conexiones y dispositivos (<?= (int) ($connSummary['total_connections'] ?? 0) ?>)
    </button>
    <button type="button" class="adm-tab" role="tab" aria-selected="false" aria-controls="tab-progress" data-tab-target="tab-progress">
        Nivel de avance (<?= (int) $prog['completed_phases'] ?>/<?= (int) $prog['total_phases'] ?>)
    </button>
    <button type="button" class="adm-tab" role="tab" aria-selected="false" aria-controls="tab-invitations" data-tab-target="tab-invitations">
        🌳 Grafo de invitaciones
    </button>
    <button type="button" class="adm-tab" role="tab" aria-selected="false" aria-controls="tab-friendships" data-tab-target="tab-friendships">
        🕸 Grafo de amistades (<?= (int) $soc['friends_count'] ?>)
    </button>
</nav>

<!-- TAB 1: RESUMEN Y ACTIVIDAD -->
<section id="tab-overview" class="adm-tab-panel is-active" role="tabpanel" data-tab-panel="tab-overview">
    <div class="adm-detail-grid">
        <article class="adm-card">
            <h2 class="adm-h2">Datos de la cuenta y acceso</h2>
            <dl class="adm-dl">
                <dt>Fecha de cumpleaños</dt>
                <dd>
                    <?php if (!empty($u['birth_date_formatted'])): ?>
                        <?= $e((string) $u['birth_date_formatted']) ?>
                        <?php if ($u['age'] !== null): ?>
                            <span class="adm-muted">(<?= (int) $u['age'] ?> años · dato privado)</span>
                        <?php else: ?>
                            <span class="adm-muted">(dato privado)</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="adm-muted">No indicada</span>
                    <?php endif; ?>
                </dd>

                <dt>Fecha de registro</dt>
                <dd><?= $e($u['created_at_formatted']) ?></dd>

                <dt>Verificación de correo</dt>
                <dd><?= $e($u['email_verified_at_formatted']) ?></dd>

                <dt>Última conexión real (<code>last_seen_at</code>)</dt>
                <dd>
                    <strong><?= $e($u['last_seen_at_formatted']) ?></strong>
                    <span class="adm-muted"> (<?= $e($u['last_seen_relative']) ?>)</span>
                </dd>

                <dt>Último login con contraseña (<code>last_login_at</code>)</dt>
                <dd>
                    <?= $e($u['last_login_at_formatted']) ?>
                    <?php if ($u['last_login_at_formatted'] !== '—'): ?>
                        <span class="adm-muted"> (<?= $e($u['last_login_relative']) ?>)</span>
                    <?php endif; ?>
                </dd>

                <dt>Último dispositivo</dt>
                <dd>
                    <?php if (!empty($u['last_device_label'])): ?>
                        <?php if (!empty($u['last_device_icon'])): ?>
                            <span aria-hidden="true"><?= $e($u['last_device_icon']) ?></span>
                        <?php endif; ?>
                        <strong><?= $e($u['last_device_label']) ?></strong>
                        <?php if (!empty($u['last_resolution'])): ?>
                            <span class="adm-muted">· <?= $e($u['last_resolution']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($u['last_display_mode_badge']) && $u['last_display_mode_badge'] !== '—'): ?>
                            <span class="adm-mini-badge<?= ($u['last_display_mode'] ?? '') === 'pwa_standalone' ? ' adm-mini-badge--pwa' : '' ?>">
                                <?= $e($u['last_display_mode_badge']) ?>
                            </span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="adm-muted">Sin datos registrados todavía</span>
                    <?php endif; ?>
                </dd>

                <dt>Última IP registrada</dt>
                <dd>
                    <?php if (!empty($u['last_ip_address'])): ?>
                        <a href="/merengue/connections?ip=<?= rawurlencode((string) $u['last_ip_address']) ?>"
                           class="adm-ip-link"
                           title="Ver conexiones registradas desde esta IP">
                            <code><?= $e($u['last_ip_address']) ?></code>
                        </a>
                        <a href="/merengue/connections?ip=<?= rawurlencode((string) $u['last_ip_address']) ?>" class="adm-inline-link adm-ml-xs">
                            Ver en Conexiones →
                        </a>
                    <?php else: ?>
                        <span class="adm-muted">Anonimizada / Sin registros</span>
                    <?php endif; ?>
                </dd>

                <dt>Tiempo total en app/PWA</dt>
                <dd>
                    <strong><?= $e($u['total_app_formatted'] ?? '0 min') ?></strong>
                    <span class="adm-muted"> · Tiempo en minijuegos: <strong><?= $e($pt['total_formatted']) ?></strong></span>
                </dd>

                <dt>Invitador directo</dt>
                <dd>
                    <?php if (is_array($u['inviter'] ?? null)): ?>
                        <a href="/merengue/users/<?= (int) $u['inviter']['id'] ?>" class="adm-inline-link">
                            <?= $e($u['inviter']['nickname']) ?>
                        </a>
                        <code><?= $e($u['inviter']['player_id']) ?></code>
                    <?php else: ?>
                        <span class="adm-badge adm-badge-gold">★ Cuenta fundadora / Raíz</span>
                    <?php endif; ?>
                </dd>

                <dt>Código de invitación utilizado</dt>
                <dd>
                    <?php if (is_array($u['invitation_used'] ?? null)): ?>
                        <code><?= $e($u['invitation_used']['code_display']) ?></code>
                        <span class="adm-muted">· usado el <?= $e($u['invitation_used']['used_at_formatted']) ?></span>
                    <?php else: ?>
                        <span class="adm-muted">Sin código (alta fundadora)</span>
                    <?php endif; ?>
                </dd>
            </dl>
        </article>

        <article class="adm-card">
            <h2 class="adm-h2">Resumen de tiempo de juego</h2>
            <div class="adm-playtime-kpis">
                <div class="adm-play-box">
                    <span>Total histórico</span>
                    <strong><?= $e($pt['total_formatted']) ?></strong>
                </div>
                <div class="adm-play-box">
                    <span>Últimos 7 días</span>
                    <strong><?= $e($pt['last_7d_formatted']) ?></strong>
                </div>
                <div class="adm-play-box">
                    <span>Últimos 30 días</span>
                    <strong><?= $e($pt['last_30d_formatted']) ?></strong>
                </div>
                <div class="adm-play-box">
                    <span>Partidas</span>
                    <strong><?= (int) $pt['sessions_completed'] ?> / <?= (int) $pt['sessions_total'] ?></strong>
                    <small>Media: <?= $e($pt['avg_session_formatted']) ?></small>
                </div>
            </div>

            <h3 class="adm-h3 adm-mt-md">Actividad diaria (últimos 14 días)</h3>
            <?php
            $daily = is_array($pt['daily_14d'] ?? null) ? $pt['daily_14d'] : [];
            $maxSec = max(60, (int) ($pt['daily_14d_max_seconds'] ?? 0));
            $svgW = 560;
            $svgH = 156;
            $chartTop = 16;
            $chartBottom = 118;
            $chartHeight = $chartBottom - $chartTop;
            $barGap = 6;
            $colCount = max(1, count($daily));
            $barW = (int) floor(($svgW - 24 - ($barGap * ($colCount - 1))) / $colCount);
            ?>
            <div class="adm-chart-wrap">
                <svg class="adm-daily-svg" viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" role="img" aria-label="Gráfico de actividad diaria de los últimos 14 días">
                    <line x1="12" y1="<?= $chartBottom ?>" x2="<?= $svgW - 12 ?>" y2="<?= $chartBottom ?>" stroke="#cbd5e1" stroke-width="1"></line>
                    <line x1="12" y1="<?= $chartTop + (int) ($chartHeight / 2) ?>" x2="<?= $svgW - 12 ?>" y2="<?= $chartTop + (int) ($chartHeight / 2) ?>" stroke="#e2e8f0" stroke-width="1" stroke-dasharray="3 3"></line>
                    <?php foreach ($daily as $idx => $day): ?>
                        <?php
                        $sec = (int) $day['active_seconds'];
                        $h = $sec > 0 ? max(4, (int) round(($sec / $maxSec) * $chartHeight)) : 2;
                        $x = 12 + ($idx * ($barW + $barGap));
                        $y = $chartBottom - $h;
                        $fill = $sec > 0 ? '#4f46e5' : '#e2e8f0';
                        ?>
                        <g>
                            <rect x="<?= $x ?>" y="<?= $y ?>" width="<?= $barW ?>" height="<?= $h ?>" rx="4" fill="<?= $fill ?>">
                                <title><?= $e($day['weekday'] . ' ' . $day['label'] . ': ' . $day['formatted'] . ' (' . $day['sessions_count'] . ' sesiones)') ?></title>
                            </rect>
                            <text x="<?= $x + (int) ($barW / 2) ?>" y="<?= $chartBottom + 15 ?>" text-anchor="middle" class="adm-svg-axis-label">
                                <?= $e($day['label']) ?>
                            </text>
                            <text x="<?= $x + (int) ($barW / 2) ?>" y="<?= $chartBottom + 29 ?>" text-anchor="middle" class="adm-svg-axis-sub">
                                <?= $e($day['weekday']) ?>
                            </text>
                        </g>
                    <?php endforeach; ?>
                </svg>
            </div>
        </article>
    </div>

    <article class="adm-card adm-mt-md">
        <h2 class="adm-h2">Desglose de tiempo por misión y minijuego</h2>
        <?php if (empty($pt['by_mission_phase'])): ?>
            <p class="adm-muted">Este jugador todavía no ha iniciado sesiones de minijuego.</p>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table adm-table--compact">
                    <thead>
                        <tr>
                            <th>Misión</th>
                            <th>Fase / Minijuego</th>
                            <th>Tiempo activo</th>
                            <th>Sesiones iniciadas</th>
                            <th>Completadas</th>
                            <th>Última partida</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pt['by_mission_phase'] as $row): ?>
                            <tr>
                                <td data-label="Misión">
                                    <strong><?= $e($row['mission_name']) ?></strong>
                                    <span class="adm-muted"> (<?= $e($row['mission_code']) ?>)</span>
                                </td>
                                <td data-label="Fase">
                                    <?= $e($row['phase_name']) ?>
                                    <code><?= $e($row['phase_code']) ?></code>
                                </td>
                                <td data-label="Tiempo activo"><strong><?= $e($row['formatted']) ?></strong></td>
                                <td data-label="Iniciadas"><?= (int) $row['sessions_count'] ?></td>
                                <td data-label="Completadas"><?= (int) $row['completed_count'] ?></td>
                                <td data-label="Última partida"><?= $e($row['last_played_formatted']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>

    <article id="account-moderation"
             class="adm-card adm-mt-md adm-moderation-card<?= $modIsSuspended ? ' adm-moderation-card--suspended' : '' ?>"
             aria-labelledby="account-moderation-title">
        <div class="adm-moderation-head">
            <div>
                <h2 id="account-moderation-title" class="adm-h2">Moderación y estado de acceso</h2>
                <p class="adm-muted">
                    Control reversible del acceso del jugador a la plataforma. No envía correos electrónicos y preserva íntegros su progreso y relaciones.
                </p>
            </div>
            <span class="adm-badge <?= $e($statusBadge['class']) ?>">
                Estado actual: <?= $e($statusBadge['label']) ?>
            </span>
        </div>

        <?php if (!$modIsSuspended): ?>
            <p class="adm-moderation-summary">
                Se cerrarán de inmediato sus sesiones activas
                (<strong><?= $modActiveSessions ?> <?= $modActiveSessions === 1 ? 'dispositivo' : 'dispositivos' ?></strong>)
                y se pausarán sus invitaciones vigentes
                (<strong><?= $modActiveInvitations ?> <?= $modActiveInvitations === 1 ? 'código' : 'códigos' ?></strong>).
                Su progreso, recompensas y amistades se conservarán intactos y podrás desbloquearla en cualquier momento.
            </p>

            <?php if ($modIsLastActive): ?>
                <div class="adm-alert adm-alert-warning" role="alert">
                    <strong>Aviso contextual:</strong> esta es actualmente la <strong>única cuenta activa</strong> en la plataforma.
                    Puedes bloquearla si es necesario por seguridad y volver a desbloquearla desde <code>/merengue</code> cuando proceda.
                </div>
            <?php endif; ?>

            <details class="adm-moderation-disclosure" data-moderation-disclosure<?= $modOldAction === 'suspend' ? ' open' : '' ?>>
                <summary class="adm-btn adm-btn-warning">Bloquear cuenta…</summary>
                <form method="post"
                      action="/merengue/users/<?= $uid ?>/suspend"
                      class="adm-form adm-moderation-form"
                      data-moderation-form>
                    <?= $csrfField ?>

                    <div class="adm-moderation-form-grid">
                        <div class="adm-field">
                            <label for="mod_suspend_reason" class="adm-label">Motivo del bloqueo <span aria-hidden="true">*</span></label>
                            <select id="mod_suspend_reason" name="reason_code" class="adm-select" required>
                                <option value="">Selecciona un motivo…</option>
                                <?php foreach ($modSuspendReasons as $rCode => $rLabel): ?>
                                    <option value="<?= $e($rCode) ?>"<?= ($modOldAction === 'suspend' && $modOldReasonCode === $rCode) ? ' selected' : '' ?>>
                                        <?= $e($rLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="adm-field">
                            <label for="mod_suspend_note" class="adm-label">Nota breve interna (opcional)</label>
                            <input type="text"
                                   id="mod_suspend_note"
                                   name="reason_note"
                                   class="adm-input"
                                   maxlength="240"
                                   value="<?= $e($modOldAction === 'suspend' ? $modOldReasonNote : '') ?>"
                                   placeholder="Contexto breve para el registro de auditoría…">
                            <span class="adm-help">Máx. 240 caracteres. No introduzcas datos personales de menores ni correos electrónicos.</span>
                        </div>
                    </div>

                    <div class="adm-moderation-actions">
                        <button type="submit"
                                class="adm-btn adm-btn-warning"
                                data-moderation-submit
                                data-submitting-label="Bloqueando cuenta…">
                            Confirmar bloqueo de cuenta
                        </button>
                    </div>
                </form>
            </details>
        <?php else: ?>
            <div class="adm-alert adm-alert-danger adm-moderation-banner" role="status">
                <strong>Cuenta bloqueada (acceso suspendido)</strong>
                <p>
                    El jugador no puede iniciar sesión, usar invitaciones ni aparecer en perfiles públicos o listas sociales mientras dure el bloqueo.
                    Al desbloquearla, volverá al estado <strong>«<?= $e($modRestoreLabel) ?>»</strong><?= $modRestoreStatus === 'active' ? ' (correo ya verificado)' : ' (aún pendiente de verificar su correo)' ?>.
                </p>
                <?php if ($modCurrentSuspension !== null): ?>
                    <div class="adm-moderation-current-meta">
                        <span><strong>Bloqueada el:</strong> <?= $e($modCurrentSuspension['created_at_formatted'] ?? '—') ?></span>
                        <span>· <strong>Por:</strong> <?= $e($modCurrentSuspension['admin_display_name'] ?? 'Administrador') ?></span>
                        <span>· <strong>Motivo:</strong> <?= $e($modCurrentSuspension['reason_label'] ?? '—') ?></span>
                        <?php if (!empty($modCurrentSuspension['reason_note'])): ?>
                            <div class="adm-moderation-note">Nota: <?= $e($modCurrentSuspension['reason_note']) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <details class="adm-moderation-disclosure" data-moderation-disclosure open>
                <summary class="adm-btn adm-btn-success">Desbloquear cuenta…</summary>
                <form method="post"
                      action="/merengue/users/<?= $uid ?>/unsuspend"
                      class="adm-form adm-moderation-form"
                      data-moderation-form>
                    <?= $csrfField ?>

                    <div class="adm-moderation-form-grid">
                        <div class="adm-field">
                            <label for="mod_unsuspend_reason" class="adm-label">Motivo del desbloqueo <span aria-hidden="true">*</span></label>
                            <select id="mod_unsuspend_reason" name="reason_code" class="adm-select" required>
                                <option value="">Selecciona un motivo…</option>
                                <?php foreach ($modUnsuspendReasons as $rCode => $rLabel): ?>
                                    <option value="<?= $e($rCode) ?>"<?= ($modOldAction === 'unsuspend' && $modOldReasonCode === $rCode) ? ' selected' : '' ?>>
                                        <?= $e($rLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="adm-field">
                            <label for="mod_unsuspend_note" class="adm-label">Nota breve interna (opcional)</label>
                            <input type="text"
                                   id="mod_unsuspend_note"
                                   name="reason_note"
                                   class="adm-input"
                                   maxlength="240"
                                   value="<?= $e($modOldAction === 'unsuspend' ? $modOldReasonNote : '') ?>"
                                   placeholder="Contexto breve para el registro de auditoría…">
                            <span class="adm-help">Máx. 240 caracteres. No introduzcas datos personales de menores ni correos electrónicos.</span>
                        </div>
                    </div>

                    <div class="adm-moderation-actions">
                        <button type="submit"
                                class="adm-btn adm-btn-success"
                                data-moderation-submit
                                data-submitting-label="Desbloqueando cuenta…">
                            Desbloquear cuenta
                        </button>
                    </div>
                </form>
            </details>
        <?php endif; ?>

        <div class="adm-moderation-history">
            <h3 class="adm-h3">Historial reciente de moderación</h3>
            <?php if ($modHistory === []): ?>
                <p class="adm-muted">Sin bloqueos ni desbloqueos registrados.</p>
            <?php else: ?>
                <div class="adm-table-wrap">
                    <table class="adm-table adm-table--compact adm-moderation-history-table">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Acción</th>
                                <th>Motivo y nota</th>
                                <th>Administrador</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($modHistory as $ev): ?>
                                <tr>
                                    <td data-label="Fecha"><?= $e($ev['created_at_formatted'] ?? '—') ?></td>
                                    <td data-label="Acción">
                                        <span class="adm-badge <?= !empty($ev['is_suspend']) ? 'adm-badge-danger' : 'adm-badge-success' ?>">
                                            <?= $e($ev['action_label'] ?? '—') ?>
                                        </span>
                                    </td>
                                    <td data-label="Motivo y nota">
                                        <strong><?= $e($ev['reason_label'] ?? '—') ?></strong>
                                        <?php if (!empty($ev['reason_note'])): ?>
                                            <div class="adm-cell-sub"><?= $e($ev['reason_note']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Administrador"><?= $e($ev['admin_display_name'] ?? 'Administrador') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <article class="adm-card adm-danger-card adm-mt-md" aria-labelledby="danger-zone-title">
        <div class="adm-danger-card-inner">
            <div>
                <h2 id="danger-zone-title" class="adm-h2 adm-danger-title">Zona de peligro · Eliminar cuenta</h2>
                <p class="adm-muted">
                    La eliminación de una cuenta de jugador es permanente e irreversible. Antes de confirmar podrás
                    revisar el impacto exacto en sesiones, progreso, invitaciones y amistades, y elegir si transferir
                    su linaje a otra cuenta receptora.
                </p>
            </div>
            <div class="adm-danger-card-actions">
                <a href="/merengue/users/<?= $uid ?>/delete" class="adm-btn adm-btn-danger-ghost">
                    Revisar impacto y eliminar cuenta…
                </a>
            </div>
        </div>
    </article>
</section>

<!-- TAB 1B: CONEXIONES Y DISPOSITIVOS -->
<section id="tab-connections" class="adm-tab-panel" role="tabpanel" hidden data-tab-panel="tab-connections">
    <?php if (!$connMigrationReady): ?>
        <div class="adm-alert adm-alert-warning" role="alert">
            <strong>Historial de conexiones pendiente de migración:</strong>
            <p>
                Importa <code>html/smw_core/database/migrations/014_user_connections_and_devices.sql</code> en phpMyAdmin para activar el registro de dispositivos, resoluciones, tiempo en app/PWA e historial de conexiones.
            </p>
        </div>
    <?php else: ?>
        <div class="adm-kpi-grid adm-kpi-grid--conn-user">
            <article class="adm-kpi-card">
                <span class="adm-kpi-label">Conexiones totales</span>
                <strong class="adm-kpi-value"><?= (int) ($connSummary['total_connections'] ?? 0) ?></strong>
                <span class="adm-kpi-sub">Sesiones de visita registradas</span>
            </article>
            <article class="adm-kpi-card adm-kpi-card--accent">
                <span class="adm-kpi-label">Tiempo total en app/PWA</span>
                <strong class="adm-kpi-value"><?= $e($connSummary['total_app_formatted'] ?? '0 min') ?></strong>
                <span class="adm-kpi-sub">Minijuegos: <?= $e($pt['total_formatted']) ?></span>
            </article>
            <article class="adm-kpi-card">
                <span class="adm-kpi-label">Duración media</span>
                <strong class="adm-kpi-value"><?= $e($connSummary['avg_connection_formatted'] ?? '0 min') ?></strong>
                <span class="adm-kpi-sub">Tiempo activo por conexión</span>
            </article>
            <article class="adm-kpi-card">
                <span class="adm-kpi-label">Dispositivos distintos</span>
                <strong class="adm-kpi-value"><?= (int) ($connSummary['distinct_devices'] ?? 0) ?></strong>
                <span class="adm-kpi-sub">Combinaciones dispositivo/SO/modo</span>
            </article>
            <article class="adm-kpi-card">
                <span class="adm-kpi-label">IPs distintas (30 días)</span>
                <strong class="adm-kpi-value"><?= (int) ($connSummary['distinct_ips_30d'] ?? 0) ?></strong>
                <span class="adm-kpi-sub">Redes detectadas en el último mes</span>
            </article>
        </div>

        <article class="adm-card adm-mt-md">
            <h2 class="adm-h2">Dispositivos detectados del jugador</h2>
            <?php if ($connDevices === []): ?>
                <p class="adm-muted">Todavía no se ha detectado ningún dispositivo para este jugador.</p>
            <?php else: ?>
                <div class="adm-device-cards-grid">
                    <?php foreach ($connDevices as $dev): ?>
                        <div class="adm-device-card">
                            <div class="adm-device-card-head">
                                <span class="adm-device-card-icon" aria-hidden="true"><?= $e($dev['device_icon'] ?? '🖥') ?></span>
                                <div class="adm-device-card-title">
                                    <strong><?= $e($dev['device_label'] ?? 'Dispositivo') ?></strong>
                                    <div class="adm-cell-sub">
                                        <?= $e($dev['os_name'] ?? 'Desconocido') ?><?php if (!empty($dev['os_version'])): ?> <?= $e($dev['os_version']) ?><?php endif; ?>
                                        · <?= $e($dev['browser_name'] ?? 'Desconocido') ?>
                                        <?php if (!empty($dev['resolution_bucket'])): ?>
                                            · <?= $e($dev['resolution_bucket']) ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if (!empty($dev['display_mode_badge']) && $dev['display_mode_badge'] !== '—'): ?>
                                    <span class="adm-mini-badge<?= ($dev['display_mode'] ?? '') === 'pwa_standalone' ? ' adm-mini-badge--pwa' : '' ?>">
                                        <?= $e($dev['display_mode_badge']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="adm-device-card-meta">
                                <span><strong><?= (int) ($dev['connections_count'] ?? 0) ?></strong> <?= ((int) ($dev['connections_count'] ?? 0)) === 1 ? 'conexión' : 'conexiones' ?></span>
                                <span>· <strong><?= $e($dev['total_formatted'] ?? '0 min') ?></strong> en app</span>
                                <span>· Último uso: <?= $e($dev['last_used_formatted'] ?? '—') ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>

        <article class="adm-card adm-mt-md">
            <div class="adm-table-header">
                <h2 class="adm-h2 adm-m-0">Historial de conexiones</h2>
                <span class="adm-muted">
                    <?= (int) ($connPagination['total_items'] ?? 0) ?> <?= ((int) ($connPagination['total_items'] ?? 0)) === 1 ? 'registro' : 'registros' ?>
                    <?php if ($connHasActiveFilters): ?>(filtrados)<?php endif; ?>
                </span>
            </div>

            <form method="get" action="/merengue/users/<?= $uid ?>#tab-connections" class="adm-filter-form adm-conn-filter-form">
                <div class="adm-filter-group">
                    <label for="conn_from" class="adm-label">Desde</label>
                    <input type="date" id="conn_from" name="conn_from" class="adm-input" value="<?= $e($connFilters['conn_from'] ?? '') ?>">
                </div>
                <div class="adm-filter-group">
                    <label for="conn_to" class="adm-label">Hasta</label>
                    <input type="date" id="conn_to" name="conn_to" class="adm-input" value="<?= $e($connFilters['conn_to'] ?? '') ?>">
                </div>
                <div class="adm-filter-group">
                    <label for="conn_device" class="adm-label">Dispositivo</label>
                    <select id="conn_device" name="conn_device" class="adm-select">
                        <option value="all"<?= ($connFilters['conn_device'] ?? 'all') === 'all' ? ' selected' : '' ?>>Todos</option>
                        <option value="mobile"<?= ($connFilters['conn_device'] ?? '') === 'mobile' ? ' selected' : '' ?>>📱 Móvil</option>
                        <option value="tablet"<?= ($connFilters['conn_device'] ?? '') === 'tablet' ? ' selected' : '' ?>>📲 Tablet</option>
                        <option value="desktop"<?= ($connFilters['conn_device'] ?? '') === 'desktop' ? ' selected' : '' ?>>💻 Escritorio</option>
                    </select>
                </div>
                <div class="adm-filter-group">
                    <label for="conn_mode" class="adm-label">Modo</label>
                    <select id="conn_mode" name="conn_mode" class="adm-select">
                        <option value="all"<?= ($connFilters['conn_mode'] ?? 'all') === 'all' ? ' selected' : '' ?>>Todos</option>
                        <option value="pwa_standalone"<?= ($connFilters['conn_mode'] ?? '') === 'pwa_standalone' ? ' selected' : '' ?>>PWA instalada</option>
                        <option value="browser"<?= ($connFilters['conn_mode'] ?? '') === 'browser' ? ' selected' : '' ?>>Navegador web</option>
                    </select>
                </div>
                <div class="adm-filter-group">
                    <label for="conn_ip" class="adm-label">IP (exacta o prefijo)</label>
                    <input type="search" id="conn_ip" name="conn_ip" class="adm-input" value="<?= $e($connFilters['conn_ip'] ?? '') ?>" placeholder="Ej. 83.42.">
                </div>
                <div class="adm-filter-actions">
                    <button type="submit" class="adm-btn adm-btn-primary">Filtrar</button>
                    <?php if ($connHasActiveFilters): ?>
                        <a href="/merengue/users/<?= $uid ?>#tab-connections" class="adm-btn adm-btn-ghost">Limpiar</a>
                    <?php endif; ?>
                </div>
            </form>

            <?php if ($connRows === []): ?>
                <p class="adm-muted adm-mt-sm">No hay conexiones registradas que coincidan con los filtros seleccionados.</p>
            <?php else: ?>
                <div class="adm-table-wrap adm-mt-sm">
                    <table class="adm-table adm-table--compact">
                        <thead>
                            <tr>
                                <th>Fecha y hora</th>
                                <th>Tiempo de uso</th>
                                <th>Dispositivo y SO</th>
                                <th>Resolución</th>
                                <th>IP</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($connRows as $c): ?>
                                <tr>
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
                                            <?php if (empty($c['is_live']) && ($c['end_reason'] ?? '') !== 'active'): ?>
                                                <span class="adm-muted">· <?= $e($c['end_reason_label']) ?></span>
                                            <?php endif; ?>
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
                                            <?php if (!empty($c['display_mode_badge']) && $c['display_mode_badge'] !== '—'): ?>
                                                <span class="adm-mini-badge<?= ($c['display_mode'] ?? '') === 'pwa_standalone' ? ' adm-mini-badge--pwa' : '' ?>">
                                                    <?= $e($c['display_mode_badge']) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="adm-cell-sub">
                                            <?= $e($c['os_name']) ?><?php if (!empty($c['os_version'])): ?> <?= $e($c['os_version']) ?><?php endif; ?>
                                            · <?= $e($c['browser_name']) ?><?php if (!empty($c['browser_version'])): ?> <?= $e($c['browser_version']) ?><?php endif; ?>
                                        </div>
                                    </td>
                                    <td data-label="Resolución">
                                        <?php if ($c['screen_width'] !== null && $c['screen_height'] !== null): ?>
                                            <div class="adm-cell-main">
                                                <?= (int) $c['screen_width'] ?>×<?= (int) $c['screen_height'] ?>
                                                <?php if ($c['device_pixel_ratio'] !== null): ?>
                                                    <span class="adm-muted">@<?= $e(rtrim(rtrim(number_format((float) $c['device_pixel_ratio'], 2, '.', ''), '0'), '.')) ?>x</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="adm-cell-sub">
                                                <?php if ($c['viewport_width'] !== null && $c['viewport_height'] !== null): ?>
                                                    Viewport <?= (int) $c['viewport_width'] ?>×<?= (int) $c['viewport_height'] ?> ·
                                                <?php endif; ?>
                                                <?= $e($c['orientation_label']) ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="adm-muted">Sin telemetría JS</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="IP">
                                        <?php if (!empty($c['ip_address'])): ?>
                                            <a href="/merengue/connections?ip=<?= rawurlencode((string) $c['ip_address']) ?>"
                                               class="adm-ip-link"
                                               title="Ver todas las conexiones de esta IP">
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

                <?php
                $cPage = (int) ($connPagination['page'] ?? 1);
                $cTotalPages = (int) ($connPagination['total_pages'] ?? 1);
                if ($cTotalPages > 1):
                ?>
                    <nav class="adm-pagination" aria-label="Paginación de conexiones del usuario">
                        <span class="adm-muted">Página <?= $cPage ?> de <?= $cTotalPages ?></span>
                        <div class="adm-pagination-links">
                            <?php if ($cPage > 1): ?>
                                <a href="<?= $e($buildConnUrl(['conn_page' => (string) ($cPage - 1)])) ?>" class="adm-btn adm-btn-ghost adm-btn-sm">← Anterior</a>
                            <?php endif; ?>
                            <?php
                            $cStart = max(1, $cPage - 2);
                            $cEnd = min($cTotalPages, $cPage + 2);
                            for ($cp = $cStart; $cp <= $cEnd; $cp++):
                            ?>
                                <a href="<?= $e($buildConnUrl(['conn_page' => (string) $cp])) ?>"
                                   class="adm-btn adm-btn-sm <?= $cp === $cPage ? 'adm-btn-primary' : 'adm-btn-ghost' ?>"
                                   <?= $cp === $cPage ? 'aria-current="page"' : '' ?>>
                                    <?= $cp ?>
                                </a>
                            <?php endfor; ?>
                            <?php if ($cPage < $cTotalPages): ?>
                                <a href="<?= $e($buildConnUrl(['conn_page' => (string) ($cPage + 1)])) ?>" class="adm-btn adm-btn-ghost adm-btn-sm">Siguiente →</a>
                            <?php endif; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </article>
    <?php endif; ?>
</section>

<!-- TAB 2: NIVEL DE AVANCE DETALLADO -->
<section id="tab-progress" class="adm-tab-panel" role="tabpanel" hidden data-tab-panel="tab-progress">
    <?php if (!$lvlMigrationReady): ?>
        <div class="adm-alert adm-alert-warning" role="alert">
            <strong>Desbloqueo de niveles pendiente de migración:</strong>
            <p>
                Importa <code>html/smw_core/database/migrations/011_admin_mission_unlocks.sql</code> en phpMyAdmin para habilitar el desbloqueo manual y reversible de misiones desde esta pestaña.
            </p>
        </div>
    <?php endif; ?>

    <?php if ($userAccountStatus === 'suspended' || $userAccountStatus === 'pending_verification'): ?>
        <div class="adm-alert adm-alert-info" role="status">
            <strong>Aviso sobre el estado de la cuenta:</strong>
            <p>
                Esta cuenta está actualmente en estado <strong><?= $e($statusBadge['label']) ?></strong>.
                Puedes registrar o retirar desbloqueos de niveles igualmente (se guardarán en la base de datos), pero el participante solo podrá acceder a jugarlos cuando su cuenta vuelva a estar activa.
            </p>
        </div>
    <?php endif; ?>

    <?php foreach ($prog['worlds'] as $wData): ?>
        <?php
        $world = $wData['world'];
        $worldId = (int) ($world['id'] ?? 0);
        $wStats = $wData['stats'];
        $wPct = (int) ($wStats['progress_percent'] ?? 0);

        $wLockedAllCount = 0;
        $wLockedPlayableCount = 0;
        $wManualUnlocksCount = 0;
        foreach ($wData['missions'] as $wm) {
            if ((string) ($wm['state'] ?? '') === 'locked') {
                $wLockedAllCount++;
                if (!empty($wm['playable'])) {
                    $wLockedPlayableCount++;
                }
            }
            if (!empty($wm['manually_unlocked'])) {
                $wManualUnlocksCount++;
            }
        }
        ?>
        <article class="adm-card adm-mb-md">
            <div class="adm-world-head">
                <div>
                    <h2 class="adm-h2"><?= $e($world['name']) ?></h2>
                    <p class="adm-muted"><?= $e($world['subtitle'] ?? $world['description'] ?? '') ?></p>
                </div>
                <div class="adm-world-summary">
                    <strong><?= (int) $wStats['completed_missions'] ?>/<?= (int) $wStats['total_missions'] ?> misiones</strong>
                    <span>· <?= (int) $wStats['completed_phases'] ?>/<?= (int) $wStats['total_phases'] ?> fases</span>
                    <span>· <?= (int) $wStats['rewards_earned'] ?>/<?= (int) $wStats['rewards_total'] ?> sellos</span>
                    <?php if ($wManualUnlocksCount > 0): ?>
                        <span>· <strong><?= $wManualUnlocksCount ?></strong> <?= $wManualUnlocksCount === 1 ? 'desbloqueo admin' : 'desbloqueos admin' ?></span>
                    <?php endif; ?>
                    <div class="adm-progress-track adm-mt-xs">
                        <div class="adm-progress-fill" style="width: <?= $wPct ?>%;"></div>
                    </div>
                </div>
            </div>

            <?php if ($lvlMigrationReady && ($wLockedAllCount > 0 || $wManualUnlocksCount > 0)): ?>
                <details class="adm-level-bulk-disclosure">
                    <summary class="adm-btn adm-btn-ghost adm-btn-sm">
                        🔓 Acciones de desbloqueo del mundo…
                    </summary>
                    <div class="adm-level-world-panel">
                        <?php if ($wLockedAllCount > 0): ?>
                            <form method="post"
                                  action="/merengue/users/<?= $uid ?>/levels/unlock-world"
                                  class="adm-form adm-level-world-form"
                                  data-level-unlock-form>
                                <?= $csrfField ?>
                                <input type="hidden" name="world_id" value="<?= $worldId ?>">

                                <div class="adm-moderation-form-grid">
                                    <div class="adm-field">
                                        <label for="world_reason_<?= $worldId ?>" class="adm-label">Motivo</label>
                                        <select id="world_reason_<?= $worldId ?>" name="reason_code" class="adm-select" required>
                                            <?php foreach ($lvlReasons as $rCode => $rLabel): ?>
                                                <option value="<?= $e($rCode) ?>"<?= $rCode === 'free_exploration' ? ' selected' : '' ?>>
                                                    <?= $e($rLabel) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="adm-field">
                                        <label for="world_note_<?= $worldId ?>" class="adm-label">Nota breve opcional</label>
                                        <input type="text"
                                               id="world_note_<?= $worldId ?>"
                                               name="reason_note"
                                               class="adm-input"
                                               maxlength="240"
                                               placeholder="Contexto breve para auditoría…">
                                        <span class="adm-help">Máx. 240 caracteres. No introduzcas datos personales de menores.</span>
                                    </div>
                                </div>

                                <label class="adm-check-row">
                                    <input type="checkbox" name="notify_player" value="1" checked>
                                    <span>Avisar al participante en <code>/notifications</code> (no envía correos).</span>
                                </label>

                                <div class="adm-level-world-actions">
                                    <?php if ($wLockedPlayableCount > 0): ?>
                                        <button type="submit"
                                                name="scope"
                                                value="playable_only"
                                                class="adm-btn adm-btn-primary adm-btn-sm"
                                                data-level-unlock-submit
                                                data-submitting-label="Desbloqueando jugables…">
                                            🔓 Desbloquear jugables (<?= $wLockedPlayableCount ?>)
                                        </button>
                                    <?php endif; ?>
                                    <button type="submit"
                                            name="scope"
                                            value="all_published"
                                            class="adm-btn adm-btn-ghost adm-btn-sm"
                                            data-level-unlock-submit
                                            data-submitting-label="Desbloqueando mundo…">
                                        🔓 Desbloquear todo el mundo (<?= $wLockedAllCount ?>)
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>

                        <?php if ($wManualUnlocksCount > 0): ?>
                            <form method="post"
                                  action="/merengue/users/<?= $uid ?>/levels/revoke-world"
                                  class="adm-level-world-revoke"
                                  data-level-unlock-form>
                                <?= $csrfField ?>
                                <input type="hidden" name="world_id" value="<?= $worldId ?>">
                                <button type="submit"
                                        class="adm-btn adm-btn-warning-ghost adm-btn-sm"
                                        data-level-unlock-submit
                                        data-submitting-label="Restaurando progresión…">
                                    🔒 Restaurar progresión natural (<?= $wManualUnlocksCount ?>)
                                </button>
                                <span class="adm-help">Retira todos los desbloqueos manuales de este mundo sin borrar fases completadas ni sellos.</span>
                            </form>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endif; ?>

            <div class="adm-missions-list">
                <?php foreach ($wData['missions'] as $m): ?>
                    <?php
                    $mid = (int) $m['id'];
                    $mStateKey = (string) ($m['state'] ?? 'locked');
                    $mState = $missionStateMeta($mStateKey);
                    $isPlayable = !empty($m['playable']);
                    $isNaturallyUnlocked = !empty($m['naturally_unlocked']);
                    $isManuallyUnlocked = !empty($m['manually_unlocked']);
                    $hasReqs = !empty($m['has_requirements']);
                    $unlockInfo = is_array($lvlUnlocksByMission[$mid] ?? null) ? $lvlUnlocksByMission[$mid] : null;
                    $unlockTooltip = '';
                    if ($unlockInfo !== null) {
                        $unlockTooltip = sprintf(
                            'Desbloqueada el %s por %s · Motivo: %s%s',
                            (string) ($unlockInfo['created_at_formatted'] ?? '—'),
                            (string) ($unlockInfo['admin_display_name'] ?? 'Administrador'),
                            (string) ($unlockInfo['reason_label'] ?? '—'),
                            !empty($unlockInfo['reason_note']) ? (' · Nota: ' . (string) $unlockInfo['reason_note']) : ''
                        );
                    }
                    ?>
                    <div class="adm-mission-item<?= $isManuallyUnlocked ? ' adm-mission-item--manual' : '' ?>">
                        <div class="adm-mission-top">
                            <div>
                                <span class="adm-mission-code"><?= $e($m['code']) ?></span>
                                <strong><?= $e($m['name']) ?></strong>
                                <?php if (!empty($m['zone_label'])): ?>
                                    <span class="adm-muted">· <?= $e($m['zone_label']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="adm-mission-badges">
                                <span class="adm-badge <?= $e($mState['class']) ?>"><?= $e($mState['label']) ?></span>
                                <?php if ($isPlayable): ?>
                                    <span class="adm-badge adm-badge-info">Jugable</span>
                                <?php else: ?>
                                    <span class="adm-mini-badge">En preparación</span>
                                <?php endif; ?>
                                <?php if ($isManuallyUnlocked): ?>
                                    <span class="adm-badge adm-badge-gold"<?= $unlockTooltip !== '' ? ' title="' . $e($unlockTooltip) . '"' : '' ?>>
                                        🔓 Desbloqueo admin
                                    </span>
                                <?php endif; ?>
                                <span class="adm-mini-badge"><?= (int) $m['completed_phases'] ?>/<?= (int) $m['total_phases'] ?> fases</span>
                                <span class="adm-mini-badge"><?= (int) ($m['attempts_count'] ?? 0) ?> intentos</span>
                                <?php if ($m['best_score'] !== null): ?>
                                    <span class="adm-mini-badge adm-mini-badge--ok">Mejor: <?= (int) $m['best_score'] ?> pts</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="adm-mission-unlock-bar">
                            <?php if ($isManuallyUnlocked): ?>
                                <div class="adm-mission-unlock-meta">
                                    <?php if ($unlockInfo !== null): ?>
                                        <span>
                                            Abierta manualmente el <strong><?= $e($unlockInfo['created_at_formatted']) ?></strong>
                                            por <strong><?= $e($unlockInfo['admin_display_name']) ?></strong>
                                            · <?= $e($unlockInfo['reason_label']) ?>
                                        </span>
                                        <?php if (!empty($unlockInfo['reason_note'])): ?>
                                            <span class="adm-muted">· Nota: «<?= $e($unlockInfo['reason_note']) ?>»</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span>Desbloqueo manual administrativo vigente.</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($lvlMigrationReady): ?>
                                    <form method="post"
                                          action="/merengue/users/<?= $uid ?>/levels/revoke"
                                          class="adm-inline-form"
                                          data-level-unlock-form>
                                        <?= $csrfField ?>
                                        <input type="hidden" name="mission_id" value="<?= $mid ?>">
                                        <button type="submit"
                                                class="adm-btn adm-btn-warning-ghost adm-btn-xs"
                                                data-level-unlock-submit
                                                data-submitting-label="Retirando…">
                                            Retirar desbloqueo
                                        </button>
                                    </form>
                                <?php endif; ?>
                            <?php elseif ($mStateKey === 'locked'): ?>
                                <?php if ($lvlMigrationReady): ?>
                                    <div class="adm-mission-unlock-controls">
                                        <form method="post"
                                              action="/merengue/users/<?= $uid ?>/levels/unlock"
                                              class="adm-inline-form"
                                              data-level-unlock-form>
                                            <?= $csrfField ?>
                                            <input type="hidden" name="mission_id" value="<?= $mid ?>">
                                            <input type="hidden" name="reason_code" value="free_exploration">
                                            <input type="hidden" name="notify_player" value="1">
                                            <button type="submit"
                                                    class="adm-btn adm-btn-primary adm-btn-xs"
                                                    data-level-unlock-submit
                                                    data-submitting-label="Desbloqueando…">
                                                🔓 Desbloquear
                                            </button>
                                        </form>

                                        <details class="adm-mission-unlock-more">
                                            <summary class="adm-mission-unlock-more-toggle">Opciones / motivo…</summary>
                                            <form method="post"
                                                  action="/merengue/users/<?= $uid ?>/levels/unlock"
                                                  class="adm-form adm-mission-unlock-more-form"
                                                  data-level-unlock-form>
                                                <?= $csrfField ?>
                                                <input type="hidden" name="mission_id" value="<?= $mid ?>">

                                                <div class="adm-mission-unlock-more-grid">
                                                    <div class="adm-field">
                                                        <label for="m_reason_<?= $mid ?>" class="adm-label">Motivo</label>
                                                        <select id="m_reason_<?= $mid ?>" name="reason_code" class="adm-select adm-select-sm" required>
                                                            <?php foreach ($lvlReasons as $rCode => $rLabel): ?>
                                                                <option value="<?= $e($rCode) ?>"<?= $rCode === 'free_exploration' ? ' selected' : '' ?>>
                                                                    <?= $e($rLabel) ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                    <div class="adm-field">
                                                        <label for="m_note_<?= $mid ?>" class="adm-label">Nota opcional (sin datos personales)</label>
                                                        <input type="text"
                                                               id="m_note_<?= $mid ?>"
                                                               name="reason_note"
                                                               class="adm-input adm-input-sm"
                                                               maxlength="240"
                                                               placeholder="Motivo breve…">
                                                    </div>
                                                </div>

                                                <label class="adm-check-row">
                                                    <input type="checkbox" name="notify_player" value="1" checked>
                                                    <span>Avisar en <code>/notifications</code></span>
                                                </label>

                                                <div class="adm-mt-xs">
                                                    <button type="submit"
                                                            class="adm-btn adm-btn-primary adm-btn-xs"
                                                            data-level-unlock-submit
                                                            data-submitting-label="Desbloqueando…">
                                                        Confirmar desbloqueo
                                                    </button>
                                                </div>
                                            </form>
                                        </details>

                                        <?php if (!$isPlayable): ?>
                                            <span class="adm-muted adm-level-soon-note">Minijuego todavía en preparación</span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="adm-muted">Bloqueada (importa migración 011 para desbloquear manualmente)</span>
                                <?php endif; ?>
                            <?php elseif ($isNaturallyUnlocked): ?>
                                <span class="adm-muted">
                                    <?= $hasReqs ? 'Abierta por progresión' : 'Nivel inicial' ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($m['phases'])): ?>
                            <div class="adm-phases-grid">
                                <?php foreach ($m['phases'] as $ph): ?>
                                    <?php $pState = $missionStateMeta((string) $ph['state']); ?>
                                    <div class="adm-phase-chip">
                                        <div class="adm-phase-chip-top">
                                            <span><?= $e($ph['name']) ?></span>
                                            <span class="adm-badge <?= $e($pState['class']) ?>"><?= $e($pState['label']) ?></span>
                                        </div>
                                        <div class="adm-phase-chip-meta">
                                            <?php if ($ph['score'] !== null): ?>
                                                <span>Puntos: <strong><?= (int) $ph['score'] ?></strong></span>
                                            <?php endif; ?>
                                            <?php if (!empty($ph['fragment_obtained'])): ?>
                                                <span>Fragmento: <code><?= $e($ph['fragment_obtained']) ?></code></span>
                                            <?php endif; ?>
                                            <?php if (($ph['completed_at_formatted'] ?? '—') !== '—'): ?>
                                                <span>Superada: <?= $e($ph['completed_at_formatted']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </article>
    <?php endforeach; ?>

    <article class="adm-card adm-mb-md">
        <h2 class="adm-h2">Sellos y recompensas obtenidas (<?= count($prog['earned_rewards']) ?>)</h2>
        <?php if (empty($prog['earned_rewards'])): ?>
            <p class="adm-muted">Todavía no ha obtenido ningún sello o recompensa.</p>
        <?php else: ?>
            <div class="adm-rewards-grid">
                <?php foreach ($prog['earned_rewards'] as $rw): ?>
                    <div class="adm-reward-item">
                        <span class="adm-badge adm-badge-gold">🏅 <?= $e($rw['reward_type']) ?></span>
                        <strong><?= $e($rw['title']) ?></strong>
                        <p class="adm-muted"><?= $e($rw['mission_name']) ?></p>
                        <small class="adm-muted">Obtenido: <?= $e($rw['obtained_at_formatted']) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </article>

    <article id="level-unlocks" class="adm-card" aria-labelledby="level-unlocks-history-title">
        <h2 id="level-unlocks-history-title" class="adm-h2">Historial reciente de desbloqueos de niveles</h2>
        <?php if ($lvlHistory === []): ?>
            <p class="adm-muted">Sin desbloqueos manuales ni retiradas registradas para este participante.</p>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table adm-table--compact">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Acción</th>
                            <th>Nivel(es)</th>
                            <th>Motivo y nota</th>
                            <th>Administrador</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lvlHistory as $ev): ?>
                            <tr>
                                <td data-label="Fecha"><?= $e($ev['created_at_formatted'] ?? '—') ?></td>
                                <td data-label="Acción">
                                    <span class="adm-badge <?= !empty($ev['is_unlock']) ? 'adm-badge-gold' : 'adm-badge-neutral' ?>">
                                        <?= $e($ev['action_label'] ?? '—') ?>
                                    </span>
                                </td>
                                <td data-label="Nivel(es)">
                                    <strong><?= $e($ev['target_summary'] ?? '—') ?></strong>
                                    <?php if (!empty($ev['invalidated_sessions'])): ?>
                                        <div class="adm-cell-sub">
                                            <?= (int) $ev['invalidated_sessions'] ?> <?= ((int) $ev['invalidated_sessions']) === 1 ? 'sesión invalidada' : 'sesiones invalidadas' ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Motivo y nota">
                                    <strong><?= $e($ev['reason_label'] ?? '—') ?></strong>
                                    <?php if (!empty($ev['reason_note'])): ?>
                                        <div class="adm-cell-sub"><?= $e($ev['reason_note']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Administrador"><?= $e($ev['admin_display_name'] ?? 'Administrador') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>
</section>

<!-- TAB 3: GRAFO 1 — ORIGEN Y LINAJE DE INVITACIÓN -->
<section id="tab-invitations" class="adm-tab-panel" role="tabpanel" hidden data-tab-panel="tab-invitations">
    <article class="adm-card adm-graph-card"
             data-graph-widget="invitations"
             data-user-id="<?= $uid ?>"
             data-endpoint="/merengue/api/users/<?= $uid ?>/invitation-graph">
        <div class="adm-graph-head">
            <div>
                <h2 class="adm-h2">Grafo de origen y linaje de invitaciones</h2>
                <p class="adm-muted">Traza la cadena exacta de invitación hasta la cuenta raíz fundadora y los jugadores invitados.</p>
            </div>
            <div class="adm-graph-controls">
                <div class="adm-segmented" role="group" aria-label="Modo del árbol de invitaciones">
                    <button type="button" class="adm-seg-btn is-active" data-graph-mode="lineage">Linaje del usuario</button>
                    <button type="button" class="adm-seg-btn" data-graph-mode="global">Árbol global</button>
                </div>
                <div class="adm-zoom-group" role="group" aria-label="Controles de visualización">
                    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-graph-action="zoom-in" title="Acercar">+</button>
                    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-graph-action="zoom-out" title="Alejar">−</button>
                    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-graph-action="fit" title="Ajustar a pantalla">Ajustar</button>
                    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-graph-action="fullscreen" title="Ampliar a pantalla completa">⛶ Ampliar</button>
                </div>
            </div>
        </div>

        <div class="adm-breadcrumb-bar" aria-label="Cadena textual de origen de invitación" data-graph-breadcrumb>
            <span class="adm-breadcrumb-label">Origen:</span>
            <?php if ($breadcrumb === []): ?>
                <span class="adm-muted">Sin datos de origen</span>
            <?php else: ?>
                <?php foreach ($breadcrumb as $idx => $step): ?>
                    <?php if ($idx > 0): ?>
                        <span class="adm-breadcrumb-sep" aria-hidden="true">→</span>
                    <?php endif; ?>
                    <a href="<?= $e($step['detail_url']) ?>"
                       class="adm-breadcrumb-item<?= !empty($step['is_focus']) ? ' is-focus' : '' ?><?= !empty($step['is_root']) ? ' is-root' : '' ?>">
                        <?php if (!empty($step['is_root'])): ?>★ <?php endif; ?>
                        <strong><?= $e($step['nickname']) ?></strong>
                        <?php if (!empty($step['is_root'])): ?>
                            <span>(Raíz)</span>
                        <?php elseif (!empty($step['code_display'])): ?>
                            <code><?= $e($step['code_display']) ?></code>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="adm-graph-workspace">
            <div class="adm-graph-stage" data-graph-stage>
                <div class="adm-graph-status" data-graph-status>Cargando grafo de invitaciones…</div>
                <div class="adm-graph-tooltip" data-graph-tooltip hidden></div>
            </div>
            <aside class="adm-graph-inspector" data-graph-inspector aria-label="Inspector del nodo seleccionado">
                <h3>Inspector de nodo</h3>
                <p class="adm-muted">Pulsa sobre cualquier jugador del árbol para inspeccionar su actividad o centrar el grafo.</p>
            </aside>
        </div>

        <div class="adm-graph-legend" aria-label="Leyenda del grafo de invitaciones">
            <span><i class="adm-dot adm-dot--focus"></i> Usuario seleccionado</span>
            <span><i class="adm-dot adm-dot--origin"></i> Camino de origen (ancestros)</span>
            <span><i class="adm-dot adm-dot--root"></i> ★ Cuenta raíz fundadora</span>
            <span><i class="adm-dot adm-dot--descendant"></i> Descendientes invitados</span>
            <span><i class="adm-dot adm-dot--status-active"></i> Activo</span>
            <span><i class="adm-dot adm-dot--status-pending"></i> Pendiente</span>
            <span><i class="adm-dot adm-dot--status-suspended"></i> Suspendido</span>
        </div>
    </article>
</section>

<!-- TAB 4: GRAFO 2 — RELACIONES DE AMISTAD -->
<section id="tab-friendships" class="adm-tab-panel" role="tabpanel" hidden data-tab-panel="tab-friendships">
    <article class="adm-card adm-graph-card"
             data-graph-widget="friendships"
             data-user-id="<?= $uid ?>"
             data-endpoint="/merengue/api/users/<?= $uid ?>/friendship-graph">
        <div class="adm-graph-head">
            <div>
                <h2 class="adm-h2">Grafo de relaciones de amistad</h2>
                <p class="adm-muted">Red social del jugador, conexiones entre amigos, solicitudes pendientes y supervisión de bloqueos.</p>
            </div>
            <div class="adm-graph-controls">
                <div class="adm-segmented" role="group" aria-label="Profundidad de red social">
                    <button type="button" class="adm-seg-btn is-active" data-graph-depth="1">1 salto</button>
                    <button type="button" class="adm-seg-btn" data-graph-depth="2">2 saltos</button>
                    <button type="button" class="adm-seg-btn" data-graph-depth="all">Red completa</button>
                </div>
                <div class="adm-zoom-group" role="group" aria-label="Controles de visualización">
                    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-graph-action="zoom-in" title="Acercar">+</button>
                    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-graph-action="zoom-out" title="Alejar">−</button>
                    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-graph-action="fit" title="Ajustar a pantalla">Ajustar</button>
                    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-graph-action="fullscreen" title="Ampliar a pantalla completa">⛶ Ampliar</button>
                </div>
            </div>
        </div>

        <div class="adm-graph-filters">
            <label class="adm-check">
                <input type="checkbox" data-graph-filter="include_pending">
                <span>Mostrar solicitudes pendientes</span>
            </label>
            <label class="adm-check">
                <input type="checkbox" data-graph-filter="include_blocks">
                <span>Mostrar bloqueos activos</span>
            </label>
            <span class="adm-graph-stats-pill" data-graph-stats></span>
        </div>

        <div class="adm-graph-workspace">
            <div class="adm-graph-stage" data-graph-stage>
                <div class="adm-graph-status" data-graph-status>Cargando red de amistades…</div>
                <div class="adm-graph-tooltip" data-graph-tooltip hidden></div>
            </div>
            <aside class="adm-graph-inspector" data-graph-inspector aria-label="Inspector del nodo seleccionado">
                <h3>Inspector de nodo</h3>
                <p class="adm-muted">Pulsa o arrastra cualquier nodo para explorar la red de amistades.</p>
            </aside>
        </div>

        <div class="adm-graph-legend" aria-label="Leyenda del grafo de amistades">
            <span><i class="adm-dot adm-dot--focus"></i> Usuario foco (centro)</span>
            <span><i class="adm-dot adm-dot--hop1"></i> Amigo directo (1 salto)</span>
            <span><i class="adm-dot adm-dot--hop2"></i> 2.º salto / red</span>
            <span><i class="adm-line adm-line--friend"></i> Amistad activa</span>
            <span><i class="adm-line adm-line--invite"></i> También vinculados por invitación</span>
            <span><i class="adm-line adm-line--pending"></i> Solicitud pendiente</span>
            <span><i class="adm-line adm-line--block"></i> Bloqueo activo</span>
        </div>
    </article>
</section>
