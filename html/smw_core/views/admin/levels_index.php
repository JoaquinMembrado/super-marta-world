<?php
declare(strict_types=1);
/** @var array<string, mixed> $overview */
/** @var array<string, string> $reasonCodes */
/** @var array<string, mixed> $old */
/** @var string $csrfField */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$migrationReady = !empty($overview['migration_ready']);
$worlds = is_array($overview['worlds'] ?? null) ? $overview['worlds'] : [];
$users = is_array($overview['users'] ?? null) ? $overview['users'] : [];
$summary = is_array($overview['summary'] ?? null) ? $overview['summary'] : [];
$reasons = is_array($reasonCodes ?? null) ? $reasonCodes : [];

$oldForm = (string) ($old['form'] ?? '');
$oldTargetUnlock = $oldForm === 'unlock' ? (string) ($old['target'] ?? '') : '';
$oldSegmentUnlock = $oldForm === 'unlock' ? (string) ($old['segment'] ?? 'all_active') : 'all_active';
$oldUserIdsUnlock = ($oldForm === 'unlock' && is_array($old['user_ids'] ?? null)) ? array_map('strval', $old['user_ids']) : [];
$oldReasonUnlock = $oldForm === 'unlock' && !empty($old['reason_code']) ? (string) $old['reason_code'] : 'free_exploration';
$oldNoteUnlock = $oldForm === 'unlock' ? (string) ($old['reason_note'] ?? '') : '';
$oldNotifyUnlock = $oldForm === 'unlock' ? !empty($old['notify_player']) : true;

$oldTargetRevoke = $oldForm === 'revoke' ? (string) ($old['target'] ?? '') : '';
$oldSegmentRevoke = $oldForm === 'revoke' ? (string) ($old['segment'] ?? 'all_active') : 'all_active';
$oldUserIdsRevoke = ($oldForm === 'revoke' && is_array($old['user_ids'] ?? null)) ? array_map('strval', $old['user_ids']) : [];
$oldNoteRevoke = $oldForm === 'revoke' ? (string) ($old['reason_note'] ?? '') : '';

$statusLabel = static fn (string $st): string => match ($st) {
    'active' => 'Activo',
    'pending_verification' => 'Pendiente',
    'suspended' => 'Suspendido',
    default => $st,
};

$activeUsersCount = (int) ($summary['active_users'] ?? 0);
$totalUsersCount = (int) ($summary['total_users'] ?? 0);
?>
<section class="adm-page-head">
    <div>
        <h1 class="adm-h1">🔓 Desbloqueo administrativo de niveles</h1>
        <p class="adm-muted">
            Abre misiones manualmente para todos los participantes activos o una selección puntual sin alterar su progreso real ni regalar sellos. Totalmente reversible.
        </p>
    </div>
    <div class="adm-quick-sorts">
        <a href="/merengue/users" class="adm-btn adm-btn-ghost adm-btn-sm">← Volver a Usuarios y analítica</a>
    </div>
</section>

<?php if (!$migrationReady): ?>
    <div class="adm-alert adm-alert-warning" role="alert">
        <strong>Migración SQL pendiente (`011_admin_mission_unlocks.sql`):</strong>
        <p>
            La tabla <code>user_mission_unlocks</code> todavía no existe en la base de datos. Importa
            <code>html/smw_core/database/migrations/011_admin_mission_unlocks.sql</code> en phpMyAdmin para activar
            los desbloqueos manuales. Mientras tanto, el mapa del jugador y el resto del panel siguen funcionando con normalidad.
        </p>
    </div>
<?php endif; ?>

<section class="adm-kpi-grid adm-kpi-grid--levels" aria-label="Resumen de niveles y desbloqueos">
    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Participantes activos</span>
        <strong class="adm-kpi-value"><?= $activeUsersCount ?></strong>
        <span class="adm-kpi-sub">de <?= $totalUsersCount ?> cuentas registradas</span>
    </article>

    <article class="adm-kpi-card">
        <span class="adm-kpi-label">Niveles jugables</span>
        <strong class="adm-kpi-value"><?= (int) ($summary['playable_missions'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">de <?= (int) ($summary['total_missions'] ?? 0) ?> misiones publicadas</span>
    </article>

    <article class="adm-kpi-card adm-kpi-card--accent">
        <span class="adm-kpi-label">Desbloqueos manuales activos</span>
        <strong class="adm-kpi-value"><?= (int) ($summary['total_manual_unlocks'] ?? 0) ?></strong>
        <span class="adm-kpi-sub">Reversibles en cualquier momento</span>
    </article>
</section>

<!-- ESTADO POR MUNDO Y MISIÓN -->
<?php foreach ($worlds as $w): ?>
    <section class="adm-card adm-mb-md" aria-labelledby="world-heading-<?= (int) $w['id'] ?>">
        <div class="adm-world-head">
            <div>
                <h2 id="world-heading-<?= (int) $w['id'] ?>" class="adm-h2"><?= $e($w['name']) ?></h2>
                <?php if (!empty($w['subtitle'])): ?>
                    <p class="adm-muted"><?= $e($w['subtitle']) ?></p>
                <?php endif; ?>
            </div>
            <div class="adm-world-summary">
                <strong><?= count($w['missions']) ?> misiones publicadas</strong>
                <span>· <?= (int) ($w['manual_unlocks_total'] ?? 0) ?> desbloqueos manuales vigentes</span>
            </div>
        </div>

        <div class="adm-table-wrap">
            <table class="adm-table adm-table--compact adm-levels-world-table">
                <thead>
                    <tr>
                        <th>Nivel / Misión</th>
                        <th>Disponibilidad</th>
                        <th>Requisitos naturales</th>
                        <th>Completadas</th>
                        <th>Desbloqueo admin</th>
                        <th>Activos bloqueados</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($w['missions'] as $m): ?>
                        <tr>
                            <td data-label="Nivel / Misión">
                                <span class="adm-mission-code"><?= $e($m['code']) ?></span>
                                <strong><?= $e($m['name']) ?></strong>
                                <?php if (!empty($m['zone_label'])): ?>
                                    <div class="adm-cell-sub"><?= $e($m['zone_label']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Disponibilidad">
                                <?php if (!empty($m['playable'])): ?>
                                    <span class="adm-badge adm-badge-info">Jugable</span>
                                <?php else: ?>
                                    <span class="adm-badge adm-badge-neutral">En preparación</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Requisitos">
                                <span class="adm-muted"><?= $e($m['requirements_summary'] ?? '—') ?></span>
                            </td>
                            <td data-label="Completadas">
                                <strong><?= (int) ($m['completed_count'] ?? 0) ?></strong>
                            </td>
                            <td data-label="Desbloqueo admin">
                                <?php if ((int) ($m['manual_unlocks_count'] ?? 0) > 0): ?>
                                    <span class="adm-badge adm-badge-gold">🔓 <?= (int) $m['manual_unlocks_count'] ?></span>
                                <?php else: ?>
                                    <span class="adm-muted">0</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Activos bloqueados">
                                <?php if ((int) ($m['locked_active_users_count'] ?? 0) > 0): ?>
                                    <span class="adm-badge adm-badge-warning">🔒 <?= (int) $m['locked_active_users_count'] ?></span>
                                <?php else: ?>
                                    <span class="adm-muted">0</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endforeach; ?>

<!-- FORMULARIOS EN BLOQUE: DESBLOQUEAR Y RETIRAR -->
<section class="adm-levels-bulk-grid" aria-label="Acciones masivas de desbloqueo de niveles">
    <!-- DESBLOQUEO MASIVO -->
    <article class="adm-card">
        <h2 class="adm-h2">🔓 Desbloqueo masivo de niveles</h2>
        <p class="adm-muted adm-mb-sm">
            Solo crea registros de acceso manual para los participantes que todavía tengan bloqueado el nivel. No modifica progreso completado ni concede sellos.
        </p>

        <form method="post"
              action="/merengue/levels/bulk-unlock"
              class="adm-form"
              data-level-unlock-form
              data-bulk-level-form="unlock">
            <?= $csrfField ?>

            <div class="adm-field">
                <label for="bulk_unlock_target" class="adm-label">Nivel o mundo a desbloquear <span aria-hidden="true">*</span></label>
                <select id="bulk_unlock_target" name="target" class="adm-select" required<?= !$migrationReady ? ' disabled' : '' ?>>
                    <option value="">— Selecciona un nivel o mundo —</option>
                    <?php foreach ($worlds as $w): ?>
                        <?php $wid = (int) $w['id']; ?>
                        <optgroup label="<?= $e($w['name']) ?> · Atajos del mundo">
                            <option value="world_playable:<?= $wid ?>"<?= $oldTargetUnlock === 'world_playable:' . $wid ? ' selected' : '' ?>>
                                ★ Todas las misiones jugables de <?= $e($w['name']) ?>
                            </option>
                            <option value="world_all:<?= $wid ?>"<?= $oldTargetUnlock === 'world_all:' . $wid ? ' selected' : '' ?>>
                                Todas las misiones publicadas de <?= $e($w['name']) ?> (incluye en preparación)
                            </option>
                        </optgroup>
                        <optgroup label="<?= $e($w['name']) ?> · Niveles individuales con requisitos">
                            <?php foreach ($w['missions'] as $m): ?>
                                <?php if (empty($m['has_requirements'])) { continue; } ?>
                                <?php
                                $val = 'mission:' . (int) $m['id'];
                                $playTag = !empty($m['playable']) ? 'Jugable' : 'En preparación';
                                $lockedN = (int) ($m['locked_active_users_count'] ?? 0);
                                ?>
                                <option value="<?= $e($val) ?>"<?= $oldTargetUnlock === $val ? ' selected' : '' ?>>
                                    <?= $e($m['code']) ?> · <?= $e($m['name']) ?> [<?= $playTag ?> · <?= $lockedN ?> activos bloq.]
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>

            <fieldset class="adm-fieldset">
                <legend class="adm-label">Destinatarios</legend>
                <label class="adm-radio-card<?= $oldSegmentUnlock === 'all_active' ? ' is-selected' : '' ?>" data-segment-card="all_active">
                    <input type="radio"
                           name="segment"
                           value="all_active"
                           <?= $oldSegmentUnlock === 'all_active' ? 'checked' : '' ?>
                           data-bulk-segment-radio
                           <?= !$migrationReady ? 'disabled' : '' ?>>
                    <span>
                        <strong>Todos los participantes activos (<?= $activeUsersCount ?>)</strong>
                        <small>Abre el nivel para todas las cuentas en estado activo que aún lo tengan bloqueado.</small>
                    </span>
                </label>
                <label class="adm-radio-card<?= $oldSegmentUnlock === 'selected_users' ? ' is-selected' : '' ?>" data-segment-card="selected_users">
                    <input type="radio"
                           name="segment"
                           value="selected_users"
                           <?= $oldSegmentUnlock === 'selected_users' ? 'checked' : '' ?>
                           data-bulk-segment-radio
                           <?= !$migrationReady ? 'disabled' : '' ?>>
                    <span>
                        <strong>Selección manual de participantes</strong>
                        <small>Elige exactamente a qué jugadores aplicar este desbloqueo.</small>
                    </span>
                </label>
            </fieldset>

            <div class="adm-bulk-users-panel" data-bulk-users-panel>
                <div class="adm-bulk-users-head">
                    <label for="bulk_unlock_user_filter" class="adm-label">Filtrar participantes</label>
                    <div class="adm-bulk-users-tools">
                        <button type="button" class="adm-btn adm-btn-ghost adm-btn-xs" data-bulk-users-select-visible>Marcar visibles</button>
                        <button type="button" class="adm-btn adm-btn-ghost adm-btn-xs" data-bulk-users-clear>Limpiar</button>
                    </div>
                </div>
                <input type="search"
                       id="bulk_unlock_user_filter"
                       class="adm-input adm-input-sm"
                       placeholder="Buscar por nickname, SMW-XXXXXX o estado…"
                       autocomplete="off"
                       data-bulk-users-filter>
                <span class="adm-help" data-bulk-users-count><?= count($users) ?> participante(s) disponible(s).</span>

                <div class="adm-bulk-users-list" data-bulk-users-list>
                    <?php foreach ($users as $usr): ?>
                        <?php
                        $usrIdStr = (string) $usr['id'];
                        $usrStatusLbl = $statusLabel((string) $usr['account_status']);
                        $isChecked = in_array($usrIdStr, $oldUserIdsUnlock, true);
                        $haystack = strtolower((string) $usr['nickname'] . ' ' . (string) $usr['player_id'] . ' ' . $usrStatusLbl);
                        ?>
                        <label class="adm-bulk-user-item" data-bulk-user-haystack="<?= $e($haystack) ?>">
                            <input type="checkbox"
                                   name="user_ids[]"
                                   value="<?= $e($usrIdStr) ?>"
                                   <?= $isChecked ? 'checked' : '' ?>
                                   <?= !$migrationReady ? 'disabled' : '' ?>>
                            <span class="adm-bulk-user-name"><?= $e($usr['nickname']) ?></span>
                            <code><?= $e($usr['player_id']) ?></code>
                            <span class="adm-mini-badge<?= (string) $usr['account_status'] === 'active' ? ' adm-mini-badge--ok' : ((string) $usr['account_status'] === 'suspended' ? ' adm-mini-badge--danger' : ' adm-mini-badge--warn') ?>">
                                <?= $e($usrStatusLbl) ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="adm-field">
                <label for="bulk_unlock_reason" class="adm-label">Motivo <span aria-hidden="true">*</span></label>
                <select id="bulk_unlock_reason" name="reason_code" class="adm-select" required<?= !$migrationReady ? ' disabled' : '' ?>>
                    <?php foreach ($reasons as $rCode => $rLabel): ?>
                        <option value="<?= $e($rCode) ?>"<?= $oldReasonUnlock === $rCode ? ' selected' : '' ?>>
                            <?= $e($rLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="adm-field">
                <label for="bulk_unlock_note" class="adm-label">Nota breve interna (opcional)</label>
                <input type="text"
                       id="bulk_unlock_note"
                       name="reason_note"
                       class="adm-input"
                       maxlength="240"
                       value="<?= $e($oldNoteUnlock) ?>"
                       placeholder="Ej.: Apertura especial para celebrar nueva etapa"
                       <?= !$migrationReady ? 'disabled' : '' ?>>
                <span class="adm-help">Máx. 240 caracteres. No introduzcas datos personales de menores ni correos electrónicos.</span>
            </div>

            <label class="adm-check-row">
                <input type="checkbox"
                       name="notify_player"
                       value="1"
                       <?= $oldNotifyUnlock ? 'checked' : '' ?>
                       <?= !$migrationReady ? 'disabled' : '' ?>>
                <span>Enviar aviso amigable en <code>/notifications</code> a los jugadores desbloqueados (nunca envía emails).</span>
            </label>

            <div class="adm-level-form-actions">
                <button type="submit"
                        class="adm-btn adm-btn-primary"
                        data-level-unlock-submit
                        data-submitting-label="Aplicando desbloqueo…"
                        <?= !$migrationReady ? 'disabled' : '' ?>>
                    🔓 Aplicar desbloqueo en bloque
                </button>
            </div>
        </form>
    </article>

    <!-- RETIRADA MASIVA -->
    <article class="adm-card">
        <h2 class="adm-h2">🔒 Retirada masiva de desbloqueos manuales</h2>
        <p class="adm-muted adm-mb-sm">
            Retira únicamente overrides administrativos previos. Quienes ya hayan completado el nivel o cumplan sus requisitos naturales mantendrán el acceso intacto.
        </p>

        <form method="post"
              action="/merengue/levels/bulk-revoke"
              class="adm-form"
              data-level-unlock-form
              data-bulk-level-form="revoke">
            <?= $csrfField ?>

            <div class="adm-field">
                <label for="bulk_revoke_target" class="adm-label">Nivel o mundo a restaurar <span aria-hidden="true">*</span></label>
                <select id="bulk_revoke_target" name="target" class="adm-select" required<?= !$migrationReady ? ' disabled' : '' ?>>
                    <option value="">— Selecciona un nivel o mundo —</option>
                    <?php foreach ($worlds as $w): ?>
                        <?php $wid = (int) $w['id']; ?>
                        <optgroup label="<?= $e($w['name']) ?> · Mundo completo">
                            <option value="world:<?= $wid ?>"<?= $oldTargetRevoke === 'world:' . $wid ? ' selected' : '' ?>>
                                Todo <?= $e($w['name']) ?> (restaurar progresión natural · <?= (int) ($w['manual_unlocks_total'] ?? 0) ?> overrides)
                            </option>
                        </optgroup>
                        <optgroup label="<?= $e($w['name']) ?> · Niveles individuales">
                            <?php foreach ($w['missions'] as $m): ?>
                                <?php if (empty($m['has_requirements'])) { continue; } ?>
                                <?php
                                $val = 'mission:' . (int) $m['id'];
                                $manualN = (int) ($m['manual_unlocks_count'] ?? 0);
                                ?>
                                <option value="<?= $e($val) ?>"<?= $oldTargetRevoke === $val ? ' selected' : '' ?>>
                                    <?= $e($m['code']) ?> · <?= $e($m['name']) ?> [<?= $manualN ?> desbloqueo(s) admin]
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>

            <fieldset class="adm-fieldset">
                <legend class="adm-label">Destinatarios</legend>
                <label class="adm-radio-card<?= $oldSegmentRevoke === 'all_active' ? ' is-selected' : '' ?>" data-segment-card="all_active">
                    <input type="radio"
                           name="segment"
                           value="all_active"
                           <?= $oldSegmentRevoke === 'all_active' ? 'checked' : '' ?>
                           data-bulk-segment-radio
                           <?= !$migrationReady ? 'disabled' : '' ?>>
                    <span>
                        <strong>Todos los participantes activos (<?= $activeUsersCount ?>)</strong>
                        <small>Retira el desbloqueo manual a todas las cuentas activas que lo tengan.</small>
                    </span>
                </label>
                <label class="adm-radio-card<?= $oldSegmentRevoke === 'selected_users' ? ' is-selected' : '' ?>" data-segment-card="selected_users">
                    <input type="radio"
                           name="segment"
                           value="selected_users"
                           <?= $oldSegmentRevoke === 'selected_users' ? 'checked' : '' ?>
                           data-bulk-segment-radio
                           <?= !$migrationReady ? 'disabled' : '' ?>>
                    <span>
                        <strong>Selección manual de participantes</strong>
                        <small>Elige exactamente a qué jugadores retirar el desbloqueo manual.</small>
                    </span>
                </label>
            </fieldset>

            <div class="adm-bulk-users-panel" data-bulk-users-panel>
                <div class="adm-bulk-users-head">
                    <label for="bulk_revoke_user_filter" class="adm-label">Filtrar participantes</label>
                    <div class="adm-bulk-users-tools">
                        <button type="button" class="adm-btn adm-btn-ghost adm-btn-xs" data-bulk-users-select-visible>Marcar visibles</button>
                        <button type="button" class="adm-btn adm-btn-ghost adm-btn-xs" data-bulk-users-clear>Limpiar</button>
                    </div>
                </div>
                <input type="search"
                       id="bulk_revoke_user_filter"
                       class="adm-input adm-input-sm"
                       placeholder="Buscar por nickname, SMW-XXXXXX o estado…"
                       autocomplete="off"
                       data-bulk-users-filter>
                <span class="adm-help" data-bulk-users-count><?= count($users) ?> participante(s) disponible(s).</span>

                <div class="adm-bulk-users-list" data-bulk-users-list>
                    <?php foreach ($users as $usr): ?>
                        <?php
                        $usrIdStr = (string) $usr['id'];
                        $usrStatusLbl = $statusLabel((string) $usr['account_status']);
                        $isChecked = in_array($usrIdStr, $oldUserIdsRevoke, true);
                        $haystack = strtolower((string) $usr['nickname'] . ' ' . (string) $usr['player_id'] . ' ' . $usrStatusLbl);
                        ?>
                        <label class="adm-bulk-user-item" data-bulk-user-haystack="<?= $e($haystack) ?>">
                            <input type="checkbox"
                                   name="user_ids[]"
                                   value="<?= $e($usrIdStr) ?>"
                                   <?= $isChecked ? 'checked' : '' ?>
                                   <?= !$migrationReady ? 'disabled' : '' ?>>
                            <span class="adm-bulk-user-name"><?= $e($usr['nickname']) ?></span>
                            <code><?= $e($usr['player_id']) ?></code>
                            <span class="adm-mini-badge<?= (string) $usr['account_status'] === 'active' ? ' adm-mini-badge--ok' : ((string) $usr['account_status'] === 'suspended' ? ' adm-mini-badge--danger' : ' adm-mini-badge--warn') ?>">
                                <?= $e($usrStatusLbl) ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="adm-field">
                <label for="bulk_revoke_note" class="adm-label">Nota breve interna (opcional)</label>
                <input type="text"
                       id="bulk_revoke_note"
                       name="reason_note"
                       class="adm-input"
                       maxlength="240"
                       value="<?= $e($oldNoteRevoke) ?>"
                       placeholder="Ej.: Fin de sesión de pruebas"
                       <?= !$migrationReady ? 'disabled' : '' ?>>
                <span class="adm-help">Máx. 240 caracteres. No introduzcas datos personales de menores ni correos electrónicos.</span>
            </div>

            <p class="adm-help">
                Al retirar un desbloqueo manual nunca se envían notificaciones ni correos; si el nivel vuelve a quedar bloqueado, se invalidarán sus sesiones de partida activas.
            </p>

            <div class="adm-level-form-actions">
                <button type="submit"
                        class="adm-btn adm-btn-warning"
                        data-level-unlock-submit
                        data-submitting-label="Retirando desbloqueos…"
                        <?= !$migrationReady ? 'disabled' : '' ?>>
                    🔒 Retirar desbloqueos manuales
                </button>
            </div>
        </form>
    </article>
</section>
