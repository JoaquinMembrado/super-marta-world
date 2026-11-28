<?php
declare(strict_types=1);
/** @var array<int, array<string, mixed>> $blockedUsers */
/** @var array<int, string> $errors */
/** @var array<int, string> $notices */
/** @var string $csrfField */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="smw-card">
    <div class="smw-row-between">
        <h1 class="smw-title">Jugadores bloqueados</h1>
        <a href="/friends" class="smw-btn smw-btn-ghost smw-btn-sm">Volver a amigos</a>
    </div>
    <p class="smw-subtitle">Los jugadores bloqueados no pueden enviarte solicitudes ni interactuar contigo. Desbloquear no restaura amistades previas.</p>

    <?php if ($errors !== []): ?>
        <div class="smw-alert smw-alert-error"><ul><?php foreach ($errors as $err): ?><li><?= $e($err) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <?php if ($notices !== []): ?>
        <div class="smw-alert smw-alert-success"><ul><?php foreach ($notices as $n): ?><li><?= $e($n) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <?php if ($blockedUsers === []): ?>
        <p class="smw-muted">No tienes ningún jugador bloqueado.</p>
    <?php else: ?>
        <div class="smw-list">
            <?php foreach ($blockedUsers as $blk): ?>
                <div class="smw-list-item">
                    <div class="smw-user-row">
                        <img src="<?= $e($blk['avatar_url']) ?>" alt="Avatar" class="smw-avatar-sm">
                        <div>
                            <strong><?= $e($blk['nickname']) ?></strong>
                            <div class="smw-muted"><?= $e($blk['player_id']) ?> · Bloqueado el <?= $e($blk['created_at']) ?> UTC</div>
                        </div>
                    </div>
                    <form method="post" action="/blocks/remove" class="smw-inline-form">
                        <?= $csrfField ?>
                        <input type="hidden" name="target_user_id" value="<?= (int) $blk['blocked_user_id'] ?>">
                        <button type="submit" class="smw-btn smw-btn-secondary smw-btn-sm">Desbloquear</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
