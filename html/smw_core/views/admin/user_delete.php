<?php
declare(strict_types=1);
/** @var array<string, mixed> $impact */
/** @var array<string, string> $reasonCodes */
/** @var array<string, mixed> $old */
/** @var string $csrfField */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$u = $impact['user'];
$own = $impact['own_data'];
$third = $impact['third_party_impact'];
$guards = $impact['guards'];
$targets = is_array($impact['transfer_targets'] ?? null) ? $impact['transfer_targets'] : [];

$uid = (int) $u['id'];
$playerId = (string) $u['player_id'];
$isRoot = !empty($u['is_root_account']);
$isLastUser = !empty($guards['is_last_user']);
$hasInvitationImpact = !empty($guards['has_invitation_impact']);
$recommendedMode = (string) ($guards['recommended_mode'] ?? 'clean');
$selectedMode = (string) ($old['mode'] ?? $recommendedMode);
$selectedTargetId = (string) ($old['target_user_id'] ?? '');
$transferFriendships = !empty($old['transfer_friendships']);
$selectedReason = (string) ($old['reason_code'] ?? '');
$reasonNote = (string) ($old['reason_note'] ?? '');

$statusMeta = static fn (string $st): array => match ($st) {
    'active' => ['label' => 'Activo', 'class' => 'adm-badge-success'],
    'pending_verification' => ['label' => 'Pendiente verificación', 'class' => 'adm-badge-warning'],
    'suspended' => ['label' => 'Suspendido', 'class' => 'adm-badge-danger'],
    default => ['label' => $st, 'class' => 'adm-badge-neutral'],
};

$userStatus = $statusMeta((string) $u['account_status']);
$inviteesSample = is_array($third['direct_invitees_sample'] ?? null) ? $third['direct_invitees_sample'] : [];
$directInviteesCount = (int) ($third['direct_invitees_count'] ?? 0);
$remainingInvitees = max(0, $directInviteesCount - count($inviteesSample));
?>
<div class="adm-back-row">
    <div class="adm-back-links">
        <a href="/merengue/users/<?= $uid ?>" class="adm-btn adm-btn-ghost adm-btn-sm">← Volver a la ficha del jugador</a>
        <a href="/merengue/users" class="adm-btn adm-btn-ghost adm-btn-sm">← Listado de usuarios</a>
    </div>
    <span class="adm-muted">Operación irreversible · Auditoría administrativa activa</span>
</div>

<!-- BLOQUE 1: CUENTA A ELIMINAR -->
<section class="adm-card adm-hero-card adm-danger-hero" aria-label="Cuenta seleccionada para eliminar">
    <div class="adm-hero-main">
        <img src="<?= $e($u['avatar_url']) ?>" alt="" width="64" height="64" class="adm-avatar adm-avatar--lg">
        <div>
            <div class="adm-hero-title-row">
                <h1 class="adm-h1">Eliminar cuenta: <?= $e($u['nickname']) ?></h1>
                <span class="adm-badge <?= $e($userStatus['class']) ?>"><?= $e($userStatus['label']) ?></span>
                <?php if ($isRoot): ?>
                    <span class="adm-badge adm-badge-gold">★ Cuenta fundadora / Raíz</span>
                <?php endif; ?>
            </div>
            <div class="adm-hero-meta">
                <code><?= $e($playerId) ?></code>
                <span>·</span>
                <span><?= $e($u['email']) ?></span>
                <span>·</span>
                <span>ID interno #<?= $uid ?></span>
            </div>
            <div class="adm-hero-meta">
                <span>Alta: <strong><?= $e($u['created_at_formatted']) ?></strong></span>
                <span>·</span>
                <span>Última conexión: <strong><?= $e($u['last_seen_relative']) ?></strong> (<?= $e($u['last_seen_at_formatted']) ?>)</span>
                <span>·</span>
                <span>Tiempo de juego: <strong><?= $e($u['playtime_formatted']) ?></strong></span>
            </div>
            <?php if (is_array($u['inviter'] ?? null)): ?>
                <div class="adm-hero-meta">
                    <span>Invitado por:</span>
                    <a href="/merengue/users/<?= (int) $u['inviter']['id'] ?>" class="adm-inline-link">
                        <?= $e($u['inviter']['nickname']) ?>
                    </a>
                    <code><?= $e($u['inviter']['player_id']) ?></code>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- BLOQUE 2: RESUMEN REAL DE IMPACTO -->
<section class="adm-impact-section" aria-label="Resumen real de impacto">
    <?php if ($isLastUser): ?>
        <div class="adm-alert adm-alert-danger" role="alert">
            <strong>Eliminación bloqueada: única cuenta restante en la plataforma</strong>
            <p>
                Actualmente solo existe <strong>1 cuenta</strong> registrada en <code>users</code>.
                No se permite eliminar la última cuenta porque la plataforma quedaría sin ningún jugador capaz
                de generar invitaciones para nuevos participantes.
            </p>
        </div>
    <?php elseif ($isRoot || $hasInvitationImpact): ?>
        <div class="adm-alert adm-alert-warning" role="status">
            <strong>Recomendación: conserva la continuidad del grafo de invitaciones (Modo B)</strong>
            <p>
                <?php if ($isRoot && $directInviteesCount > 0): ?>
                    Esta cuenta es una <strong>cuenta raíz fundadora</strong> con <strong><?= $directInviteesCount ?></strong>
                    <?= $directInviteesCount === 1 ? 'invitado directo' : 'invitados directos' ?>.
                <?php elseif ($isRoot): ?>
                    Esta cuenta es una <strong>cuenta raíz fundadora</strong>.
                <?php else: ?>
                    Esta cuenta tiene <strong><?= $directInviteesCount ?></strong>
                    <?= $directInviteesCount === 1 ? 'invitado directo' : 'invitados directos' ?>
                    y <strong><?= (int) ($third['third_party_invitation_uses_count'] ?? 0) ?></strong>
                    uso(s) histórico(s) de códigos por parte de terceros.
                <?php endif; ?>
                Se recomienda usar <strong>Transferir linaje a otra cuenta y eliminar</strong> para mantener unido el árbol de invitaciones y evitar nodos desconectados.
            </p>
        </div>
    <?php endif; ?>

    <div class="adm-impact-grid">
        <article class="adm-card">
            <h2 class="adm-h2">Datos propios que se borrarán para siempre</h2>
            <p class="adm-muted adm-mb-sm">
                Se eliminarán irreversiblemente en cascada junto con la cuenta y sus sesiones activas en cualquier dispositivo.
            </p>
            <dl class="adm-impact-list">
                <dt>Sesiones de juego (<code>game_sessions</code>)</dt>
                <dd><?= (int) ($own['game_sessions'] ?? 0) ?></dd>

                <dt>Misiones con progreso (<code>user_mission_progress</code>)</dt>
                <dd><?= (int) ($own['mission_progress'] ?? 0) ?></dd>

                <dt>Fases completadas (<code>user_phase_progress</code>)</dt>
                <dd><?= (int) ($own['completed_phases'] ?? 0) ?></dd>

                <dt>Sellos y recompensas (<code>user_rewards</code>)</dt>
                <dd><?= (int) ($own['rewards'] ?? 0) ?></dd>

                <dt>Días con actividad registrada (<code>user_playtime_daily</code>)</dt>
                <dd><?= (int) ($own['playtime_days'] ?? 0) ?></dd>

                <dt>Sesiones persistentes vigentes (<code>auth_refresh_tokens</code>)</dt>
                <dd><?= (int) ($own['active_refresh_tokens'] ?? 0) ?></dd>

                <dt>Notificaciones propias (<code>notifications</code>)</dt>
                <dd><?= (int) ($own['own_notifications'] ?? 0) ?></dd>

                <dt>Desbloqueos manuales de niveles (<code>user_mission_unlocks</code>)</dt>
                <dd><?= (int) ($own['manual_level_unlocks'] ?? 0) ?></dd>
            </dl>
        </article>

        <article class="adm-card">
            <h2 class="adm-h2">Impacto en otros jugadores</h2>
            <p class="adm-muted adm-mb-sm">
                Relaciones activas con terceros que se desvincularán (Modo A) o reasignarán de forma atómica (Modo B).
            </p>
            <dl class="adm-impact-list">
                <dt>Invitados directos</dt>
                <dd><?= $directInviteesCount ?></dd>

                <dt>Códigos de invitación creados</dt>
                <dd>
                    <?= (int) ($third['invitations_created_count'] ?? 0) ?>
                    <span class="adm-muted">(<?= (int) ($third['third_party_invitation_uses_count'] ?? 0) ?> uso(s) de terceros)</span>
                </dd>

                <dt>Amistades activas</dt>
                <dd><?= (int) ($third['active_friendships_count'] ?? 0) ?></dd>

                <dt>Solicitudes de amistad pendientes</dt>
                <dd><?= (int) ($third['pending_requests_count'] ?? 0) ?></dd>

                <dt>Bloqueos activos</dt>
                <dd><?= (int) ($third['blocks_count'] ?? 0) ?></dd>
            </dl>

            <?php if ($inviteesSample !== []): ?>
                <div class="adm-invitees-mini adm-mt-sm">
                    <h3 class="adm-h3">Muestra de invitados directos</h3>
                    <ul>
                        <?php foreach ($inviteesSample as $inv): ?>
                            <?php $invBadge = $statusMeta((string) $inv['account_status']); ?>
                            <li>
                                <a href="/merengue/users/<?= (int) $inv['id'] ?>" class="adm-inline-link">
                                    <?= $e($inv['nickname']) ?>
                                </a>
                                <code><?= $e($inv['player_id']) ?></code>
                                <span class="adm-badge <?= $e($invBadge['class']) ?>"><?= $e($invBadge['label']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($remainingInvitees > 0): ?>
                        <p class="adm-help adm-mt-xs">… y <?= $remainingInvitees ?> invitado(s) directo(s) más.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </article>
    </div>
</section>

<!-- BLOQUE 3: FORMULARIO DE DECISIÓN Y TRIPLE CONFIRMACIÓN -->
<?php if (!$isLastUser): ?>
    <section class="adm-card adm-danger-card adm-mt-md" aria-labelledby="delete-form-heading">
        <h2 id="delete-form-heading" class="adm-h2 adm-danger-title">Decisión y triple confirmación de baja</h2>
        <p class="adm-muted adm-mb-md">
            Esta acción se ejecuta dentro de una transacción atómica en MySQL 8 y queda registrada en <code>audit_logs</code>
            sin almacenar correo electrónico, fecha de cumpleaños ni credenciales del usuario eliminado.
        </p>

        <form method="post"
              action="/merengue/users/<?= $uid ?>/delete"
              class="adm-form"
              data-delete-user-form
              data-expected-player-id="<?= $e($playerId) ?>">
            <?= $csrfField ?>

            <fieldset class="adm-fieldset">
                <legend class="adm-label">1. Selecciona el modo de eliminación</legend>
                <div class="adm-mode-grid">
                    <label class="adm-mode-option<?= $selectedMode === 'clean' ? ' is-selected' : '' ?>" data-mode-card="clean">
                        <input type="radio"
                               name="mode"
                               value="clean"
                               <?= $selectedMode === 'clean' ? 'checked' : '' ?>
                               data-mode-radio>
                        <span class="adm-mode-body">
                            <strong>
                                Eliminación limpia
                                <?php if ($recommendedMode === 'clean'): ?>
                                    <span class="adm-mini-badge adm-mini-badge--ok">Recomendado</span>
                                <?php endif; ?>
                            </strong>
                            <span class="adm-help">
                                Borra la cuenta y sus datos de forma definitiva. Los invitados directos (si existieran) pasarán a cuentas
                                independientes y se limpiarán sus códigos de invitación y amistades. Ideal para cuentas de prueba,
                                registros sin verificar o peticiones de supresión completa (RGPD).
                            </span>
                        </span>
                    </label>

                    <label class="adm-mode-option<?= $selectedMode === 'transfer' ? ' is-selected' : '' ?>" data-mode-card="transfer">
                        <input type="radio"
                               name="mode"
                               value="transfer"
                               <?= $selectedMode === 'transfer' ? 'checked' : '' ?>
                               data-mode-radio>
                        <span class="adm-mode-body">
                            <strong>
                                Transferir linaje a otra cuenta y eliminar
                                <?php if ($recommendedMode === 'transfer'): ?>
                                    <span class="adm-mini-badge adm-mini-badge--warn">Recomendado</span>
                                <?php endif; ?>
                            </strong>
                            <span class="adm-help">
                                Reasigna los invitados directos, códigos de invitación y usos históricos a una cuenta receptora
                                (con protección automática anti-ciclos en el árbol) antes de borrar esta cuenta.
                            </span>
                        </span>
                    </label>
                </div>

                <div class="adm-transfer-panel" data-transfer-panel>
                    <div class="adm-field">
                        <label for="target_filter" class="adm-label">Filtrar cuentas receptoras</label>
                        <input type="search"
                               id="target_filter"
                               class="adm-input"
                               placeholder="Buscar por nickname, SMW-XXXXXX o estado…"
                               autocomplete="off"
                               data-target-filter>
                        <span class="adm-help" data-target-filter-count>
                            <?= count($targets) ?> cuenta(s) elegible(s) disponible(s).
                        </span>
                    </div>

                    <div class="adm-field adm-mt-sm">
                        <label for="target_user_id" class="adm-label">Cuenta receptora del linaje</label>
                        <select id="target_user_id"
                                name="target_user_id"
                                class="adm-select"
                                data-target-select
                                <?= $selectedMode === 'transfer' ? 'required' : '' ?>>
                            <option value="">— Selecciona una cuenta receptora —</option>
                            <?php foreach ($targets as $t): ?>
                                <?php
                                $tid = (string) $t['id'];
                                $tStatus = $statusMeta((string) $t['account_status']);
                                $tInvCount = (int) $t['invited_count'];
                                $tLabel = sprintf(
                                    '%s (%s) · %s · %d %s',
                                    (string) $t['nickname'],
                                    (string) $t['player_id'],
                                    $tStatus['label'],
                                    $tInvCount,
                                    $tInvCount === 1 ? 'invitado' : 'invitados'
                                );
                                ?>
                                <option value="<?= $e($tid) ?>"<?= $selectedTargetId === $tid ? ' selected' : '' ?>>
                                    <?= $e($tLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (is_array($guards['suggested_target_user'] ?? null)): ?>
                            <span class="adm-help">
                                Sugerencia automática:
                                <strong><?= $e($guards['suggested_target_user']['nickname']) ?></strong>
                                (<code><?= $e($guards['suggested_target_user']['player_id']) ?></code>).
                            </span>
                        <?php endif; ?>
                    </div>

                    <label class="adm-check adm-transfer-check adm-mt-sm">
                        <input type="checkbox"
                               name="transfer_friendships"
                               value="1"
                               <?= $transferFriendships ? 'checked' : '' ?>>
                        <span>
                            Transferir también amistades activas y solicitudes pendientes
                            <em>(recomendado solo al fusionar cuentas duplicadas de la misma persona; siempre respeta bloqueos activos)</em>.
                        </span>
                    </label>
                </div>
            </fieldset>

            <div class="adm-delete-meta-grid">
                <div class="adm-field">
                    <label for="reason_code" class="adm-label">2. Motivo de la eliminación (obligatorio)</label>
                    <select id="reason_code" name="reason_code" class="adm-select" required>
                        <option value="">— Selecciona un motivo —</option>
                        <?php foreach ($reasonCodes as $code => $label): ?>
                            <option value="<?= $e($code) ?>"<?= $selectedReason === $code ? ' selected' : '' ?>>
                                <?= $e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="adm-field">
                    <label for="reason_note" class="adm-label">Nota administrativa opcional (máx. 240 caracteres)</label>
                    <input type="text"
                           id="reason_note"
                           name="reason_note"
                           class="adm-input"
                           maxlength="240"
                           value="<?= $e($reasonNote) ?>"
                           placeholder="Ej.: Cuenta duplicada durante alta inicial">
                    <span class="adm-help">
                        Privacidad de menores: no incluyas correos, nombres reales, teléfonos ni datos personales de menores en esta nota.
                    </span>
                </div>
            </div>

            <div class="adm-confirm-box">
                <h3 class="adm-h3 adm-danger-title">3. Triple confirmación de seguridad</h3>
                <div class="adm-delete-confirm-grid">
                    <div class="adm-field">
                        <label for="confirm_player_id" class="adm-label">
                            Escribe exactamente <code><?= $e($playerId) ?></code> para confirmar
                        </label>
                        <input type="text"
                               id="confirm_player_id"
                               name="confirm_player_id"
                               class="adm-input adm-input-mono"
                               autocomplete="off"
                               spellcheck="false"
                               required
                               placeholder="<?= $e($playerId) ?>"
                               data-confirm-player-id>
                        <span class="adm-match-indicator" data-confirm-match-status aria-live="polite">
                            Introduce el código exacto del jugador para habilitar la confirmación.
                        </span>
                    </div>

                    <div class="adm-field">
                        <label for="admin_password" class="adm-label">Tu contraseña actual de administrador</label>
                        <input type="password"
                               id="admin_password"
                               name="admin_password"
                               class="adm-input"
                               autocomplete="current-password"
                               required
                               data-admin-password>
                        <span class="adm-help">
                            Reautenticación obligatoria para proteger frente a sesiones administrativas desatendidas.
                        </span>
                    </div>
                </div>
            </div>

            <div class="adm-delete-actions">
                <a href="/merengue/users/<?= $uid ?>" class="adm-btn adm-btn-ghost">Cancelar</a>
                <button type="submit" class="adm-btn adm-btn-danger" data-delete-submit>
                    Eliminar cuenta definitivamente
                </button>
            </div>
        </form>
    </section>
<?php endif; ?>
