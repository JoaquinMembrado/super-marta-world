<?php
declare(strict_types=1);
/** @var array<string, mixed> $profile */
/** @var bool $savedNotice */
/** @var bool $passwordSavedNotice */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$playerId = (string) ($profile['player_id'] ?? '');
?>
<section class="smw-card">
    <?php if ($savedNotice): ?>
        <div class="smw-alert smw-alert-success">Perfil actualizado correctamente.</div>
    <?php endif; ?>
    <?php if (!empty($passwordSavedNotice)): ?>
        <div class="smw-alert smw-alert-success">Contraseña actualizada correctamente. Se han cerrado tus otras sesiones activas.</div>
    <?php endif; ?>

    <div class="smw-profile-hero">
        <img src="<?= $e($profile['avatar_url'] ?? '/assets/images/avatars/avatar-marta.svg') ?>"
             alt="Avatar de <?= $e($profile['nickname'] ?? 'Jugador') ?>" class="smw-avatar-lg">
        <div class="smw-profile-meta">
            <h1 class="smw-title"><?= $e($profile['nickname'] ?? '') ?></h1>
            <div class="smw-id-box">
                <span>ID de jugador:</span>
                <code id="my-player-id"><?= $e($playerId) ?></code>
                <button type="button" class="smw-btn smw-btn-secondary smw-btn-sm" data-copy-target="my-player-id">
                    Copiar ID
                </button>
                <span class="smw-copy-feedback" aria-live="polite"></span>
            </div>
            <p class="smw-muted smw-mt-sm">
                Cuenta verificada · Registro: <?= $e($profile['created_at'] ?? '') ?> UTC
                <?php if (!empty($profile['inviter_nickname'])): ?>
                    · Invitado por <strong><?= $e($profile['inviter_nickname']) ?></strong>
                <?php endif; ?>
            </p>
        </div>
    </div>

    <div class="smw-grid-2">
        <div class="smw-panel">
            <h2 class="smw-h2">Datos personales (privados)</h2>
            <ul class="smw-kv-list">
                <li><strong>Correo electrónico:</strong> <?= $e($profile['email'] ?? '') ?> <small class="smw-muted">(no modificable en esta fase)</small></li>
                <li>
                    <strong>Fecha de cumpleaños:</strong>
                    <?php if (!empty($profile['birth_date_formatted'])): ?>
                        <?= $e((string) $profile['birth_date_formatted']) ?>
                        <?php if ($profile['age'] !== null): ?>
                            (<?= (int) $profile['age'] ?> años · privada)
                        <?php else: ?>
                            (privada)
                        <?php endif; ?>
                    <?php else: ?>
                        No indicada
                    <?php endif; ?>
                </li>
                <li><strong>Amigos actuales:</strong> <?= (int) ($profile['friends_count'] ?? 0) ?></li>
                <li><strong>Invitaciones generadas:</strong> <?= (int) ($profile['invitations_count'] ?? 0) ?></li>
            </ul>
            <div class="smw-actions">
                <a href="/profile/edit" class="smw-btn smw-btn-primary">Editar perfil</a>
                <a href="/profile/password" class="smw-btn smw-btn-secondary">Cambiar contraseña</a>
                <a href="/players/<?= $e($playerId) ?>" class="smw-btn smw-btn-ghost">Ver mi ficha pública</a>
            </div>
        </div>

        <div class="smw-panel">
            <h2 class="smw-h2">Accesos del universo</h2>
            <div class="smw-quick-links">
                <a href="/worlds/tenerife" class="smw-btn smw-btn-primary">🗺️ Mapa de Tenerife</a>
                <a href="/friends" class="smw-btn smw-btn-secondary">🤝 Amigos</a>
                <a href="/invitations" class="smw-btn smw-btn-secondary">🎟️ Invitaciones</a>
                <a href="/blocks" class="smw-btn smw-btn-ghost">🚫 Bloqueos</a>
                <a href="/notifications" class="smw-btn smw-btn-ghost">🔔 Avisos</a>
            </div>
            <?php
            /** @var array<string, mixed> $adventureSummary */
            $adv = is_array($adventureSummary ?? null) ? $adventureSummary : ['ready' => false];
            ?>
            <div class="smw-future-box smw-mt-md">
                <strong class="smw-future-title">Progreso de aventuras</strong>
                <?php if (!empty($adv['ready'])): ?>
                    <p class="smw-muted" style="margin:0 0 0.5rem;">
                        Misiones completadas: <strong><?= (int) ($adv['completed_missions'] ?? 0) ?>/<?= (int) ($adv['total_missions'] ?? 0) ?></strong> ·
                        Fragmentos: <strong><?= (int) ($adv['fragments_count'] ?? 0) ?></strong> ·
                        Sellos: <strong><?= count((array) ($adv['rewards'] ?? [])) ?></strong>
                    </p>
                    <div class="smw-progress-track" aria-label="Progreso global: <?= (int) ($adv['progress_percent'] ?? 0) ?>%">
                        <div class="smw-progress-fill" style="width: <?= (int) ($adv['progress_percent'] ?? 0) ?>%;"></div>
                    </div>
                <?php else: ?>
                    <p class="smw-muted" style="margin:0;">
                        Importa <code>004_phase3_worlds_missions_games.sql</code> y <code>002_seed_world_tenerife.sql</code> para activar el seguimiento de mundos y misiones.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
