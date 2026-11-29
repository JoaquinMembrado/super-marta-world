<?php
declare(strict_types=1);
/** @var array<int, array<string, mixed>> $notifications */
/** @var int $unreadNotifications */
/** @var string|null $notice */
/** @var string $csrfField */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="smw-card">
    <div class="smw-row-between">
        <h1 class="smw-title">Notificaciones</h1>
        <div class="smw-actions">
            <a href="/worlds/tenerife" class="smw-btn smw-btn-ghost smw-btn-sm">← Mapa de Tenerife</a>
            <?php if ($unreadNotifications > 0): ?>
                <form method="post" action="/notifications/read" class="smw-inline-form">
                    <?= $csrfField ?>
                    <input type="hidden" name="notification_id" value="all">
                    <button type="submit" class="smw-btn smw-btn-secondary smw-btn-sm">Marcar todas como leídas</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($notice !== null): ?>
        <div class="smw-alert smw-alert-success"><?= $e($notice) ?></div>
    <?php endif; ?>

    <?php if ($notifications === []): ?>
        <p class="smw-muted">No tienes notificaciones por el momento.</p>
    <?php else: ?>
        <div class="smw-list">
            <?php foreach ($notifications as $n): ?>
                <?php $isRead = ((int) ($n['is_read'] ?? 0)) === 1; ?>
                <article class="smw-list-item <?= $isRead ? '' : 'smw-notif-unread' ?>">
                    <div>
                        <div><?= $e($n['message'] ?? '') ?></div>
                        <small class="smw-muted"><?= $e($n['created_at'] ?? '') ?> UTC</small>
                    </div>
                    <div class="smw-actions">
                        <?php if (($n['type'] ?? '') === 'suggestion_status_updated'): ?>
                            <a href="/ideas#my-ideas" class="smw-btn smw-btn-secondary smw-btn-sm">💡 Ver en Taller de Ideas</a>
                        <?php endif; ?>
                        <?php if (!$isRead): ?>
                            <form method="post" action="/notifications/read" class="smw-inline-form">
                                <?= $csrfField ?>
                                <input type="hidden" name="notification_id" value="<?= (int) $n['id'] ?>">
                                <button type="submit" class="smw-btn smw-btn-ghost smw-btn-sm">Marcar leída</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
