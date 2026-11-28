<?php
declare(strict_types=1);
/** @var array<string, mixed> $publicProfile */
/** @var array<string, mixed>|null $currentUser */
/** @var string $relationState */
/** @var string $csrfField */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$targetUserId = (int) ($publicProfile['id'] ?? 0);
?>
<section class="smw-card smw-card-narrow">
    <div class="smw-page-nav-row">
        <div class="smw-actions">
            <?php if ($currentUser !== null): ?>
                <a href="/friends" class="smw-btn smw-btn-ghost smw-btn-sm">← Amigos</a>
                <a href="/worlds/tenerife" class="smw-btn smw-btn-ghost smw-btn-sm">🗺️ Mapa de Tenerife</a>
            <?php else: ?>
                <a href="/" class="smw-btn smw-btn-ghost smw-btn-sm">← Inicio</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="smw-profile-hero">
        <img src="<?= $e($publicProfile['avatar_url'] ?? '') ?>" alt="Avatar" class="smw-avatar-lg">
        <div>
            <h1 class="smw-title"><?= $e($publicProfile['nickname'] ?? '') ?></h1>
            <p>ID de jugador: <strong><?= $e($publicProfile['player_id'] ?? '') ?></strong></p>
            <p class="smw-muted">Aventurero desde <?= $e($publicProfile['created_at'] ?? '') ?> UTC</p>
        </div>
    </div>

    <?php if ($currentUser !== null && $relationState !== 'self'): ?>
        <div class="smw-actions">
            <?php if ($relationState === 'none'): ?>
                <form method="post" action="/friends/request" class="smw-inline-form">
                    <?= $csrfField ?>
                    <input type="hidden" name="target_user_id" value="<?= $targetUserId ?>">
                    <button type="submit" class="smw-btn smw-btn-primary">Enviar solicitud de amistad</button>
                </form>
            <?php elseif ($relationState === 'request_sent'): ?>
                <span class="smw-pill">Solicitud enviada</span>
            <?php elseif ($relationState === 'request_received'): ?>
                <form method="post" action="/friends/request" class="smw-inline-form">
                    <?= $csrfField ?>
                    <input type="hidden" name="target_user_id" value="<?= $targetUserId ?>">
                    <button type="submit" class="smw-btn smw-btn-primary">Aceptar solicitud recibida</button>
                </form>
                <a href="/friends#incoming-requests" class="smw-btn smw-btn-ghost">Gestionar en solicitudes</a>
            <?php elseif ($relationState === 'friends'): ?>
                <span class="smw-pill smw-pill-ok">Amigos</span>
            <?php elseif ($relationState === 'blocked_by_me'): ?>
                <span class="smw-pill smw-pill-warn">Bloqueado por ti</span>
            <?php endif; ?>

            <?php if ($relationState !== 'blocked_by_me'): ?>
                <form method="post" action="/blocks/add" class="smw-inline-form">
                    <?= $csrfField ?>
                    <input type="hidden" name="target_user_id" value="<?= $targetUserId ?>">
                    <button type="submit" class="smw-btn smw-btn-danger smw-btn-sm">Bloquear jugador</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>
