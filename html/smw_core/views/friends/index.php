<?php
declare(strict_types=1);
/** @var string $searchQuery */
/** @var array<string, mixed>|null $searchResult */
/** @var array<int, array<string, mixed>> $friends */
/** @var array<int, array<string, mixed>> $incomingRequests */
/** @var array<int, array<string, mixed>> $sentRequests */
/** @var array<int, string> $errors */
/** @var array<int, string> $notices */
/** @var string $csrfField */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$statusLabels = [
    'pending' => 'Pendiente',
    'accepted' => 'Aceptada',
    'rejected' => 'Rechazada',
    'cancelled' => 'Cancelada',
];
?>
<section class="smw-card">
    <div class="smw-page-nav-row">
        <h1 class="smw-title" style="margin:0;">Amigos y solicitudes</h1>
        <div class="smw-actions">
            <a href="/worlds/tenerife" class="smw-btn smw-btn-ghost smw-btn-sm">← Mapa de Tenerife</a>
            <a href="/profile" class="smw-btn smw-btn-ghost smw-btn-sm">Mi perfil</a>
        </div>
    </div>
    <p class="smw-subtitle">Busca jugadores únicamente mediante su ID público (ejemplo: <code>SMW-7K4P9X</code>).</p>

    <?php if ($errors !== []): ?>
        <div class="smw-alert smw-alert-error"><ul><?php foreach ($errors as $err): ?><li><?= $e($err) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <?php if ($notices !== []): ?>
        <div class="smw-alert smw-alert-success"><ul><?php foreach ($notices as $n): ?><li><?= $e($n) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="smw-panel">
        <h2>Buscar jugador por ID</h2>
        <form method="post" action="/friends/search" class="smw-form smw-form-inline">
            <?= $csrfField ?>
            <div class="smw-field">
                <label for="search_player_id">ID de jugador</label>
                <input id="search_player_id" name="player_id" type="text" required maxlength="16"
                       placeholder="SMW-7K4P9X" value="<?= $e($searchQuery) ?>">
            </div>
            <button type="submit" class="smw-btn smw-btn-primary">Buscar</button>
        </form>

        <?php if (is_array($searchResult)): ?>
            <?php $rel = (string) ($searchResult['relation_state'] ?? 'none'); ?>
            <div class="smw-list-item smw-mt-sm">
                <div class="smw-user-row">
                    <img src="<?= $e($searchResult['avatar_url'] ?? '') ?>" alt="Avatar" class="smw-avatar-sm">
                    <div>
                        <a href="/players/<?= $e($searchResult['player_id']) ?>"><strong><?= $e($searchResult['nickname']) ?></strong></a>
                        <div class="smw-muted"><?= $e($searchResult['player_id']) ?></div>
                    </div>
                </div>
                <div class="smw-actions">
                    <?php if ($rel === 'none'): ?>
                        <form method="post" action="/friends/request" class="smw-inline-form">
                            <?= $csrfField ?>
                            <input type="hidden" name="target_user_id" value="<?= (int) $searchResult['user_id'] ?>">
                            <button type="submit" class="smw-btn smw-btn-primary smw-btn-sm">Enviar solicitud</button>
                        </form>
                    <?php elseif ($rel === 'friends'): ?>
                        <span class="smw-pill smw-pill-ok">Ya sois amigos</span>
                    <?php elseif ($rel === 'request_sent'): ?>
                        <span class="smw-pill">Solicitud enviada</span>
                    <?php elseif ($rel === 'request_received'): ?>
                        <form method="post" action="/friends/request" class="smw-inline-form">
                            <?= $csrfField ?>
                            <input type="hidden" name="target_user_id" value="<?= (int) $searchResult['user_id'] ?>">
                            <button type="submit" class="smw-btn smw-btn-primary smw-btn-sm">Aceptar solicitud</button>
                        </form>
                    <?php elseif ($rel === 'blocked_by_me'): ?>
                        <span class="smw-pill smw-pill-warn">Bloqueado</span>
                    <?php elseif ($rel === 'self'): ?>
                        <span class="smw-pill">Eres tú</span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="smw-grid-2 smw-mt-md">
        <div class="smw-panel" id="incoming-requests">
            <h2>Solicitudes recibidas (<?= count($incomingRequests) ?>)</h2>
            <?php if ($incomingRequests === []): ?>
                <p class="smw-muted">No tienes solicitudes pendientes.</p>
            <?php else: ?>
                <div class="smw-list">
                    <?php foreach ($incomingRequests as $req): ?>
                        <div class="smw-list-item">
                            <div class="smw-user-row">
                                <img src="<?= $e($req['avatar_url']) ?>" alt="Avatar" class="smw-avatar-sm">
                                <div>
                                    <a href="/players/<?= $e($req['player_id']) ?>"><strong><?= $e($req['nickname']) ?></strong></a>
                                    <div class="smw-muted"><?= $e($req['player_id']) ?></div>
                                </div>
                            </div>
                            <div class="smw-actions">
                                <form method="post" action="/friends/accept" class="smw-inline-form">
                                    <?= $csrfField ?>
                                    <input type="hidden" name="request_id" value="<?= (int) $req['id'] ?>">
                                    <button type="submit" class="smw-btn smw-btn-primary smw-btn-sm">Aceptar</button>
                                </form>
                                <form method="post" action="/friends/reject" class="smw-inline-form">
                                    <?= $csrfField ?>
                                    <input type="hidden" name="request_id" value="<?= (int) $req['id'] ?>">
                                    <button type="submit" class="smw-btn smw-btn-ghost smw-btn-sm">Rechazar</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="smw-panel">
            <h2>Solicitudes enviadas</h2>
            <?php if ($sentRequests === []): ?>
                <p class="smw-muted">No has enviado solicitudes todavía.</p>
            <?php else: ?>
                <div class="smw-list">
                    <?php foreach ($sentRequests as $sreq): ?>
                        <div class="smw-list-item">
                            <div>
                                <a href="/players/<?= $e($sreq['player_id']) ?>"><strong><?= $e($sreq['nickname']) ?></strong></a>
                                <?php $reqStatus = (string) $sreq['status']; ?>
                                <span class="smw-muted">(<?= $e($sreq['player_id']) ?>) · <?= $e($statusLabels[$reqStatus] ?? $reqStatus) ?></span>
                            </div>
                            <?php if ((string) $sreq['status'] === 'pending'): ?>
                                <form method="post" action="/friends/cancel" class="smw-inline-form">
                                    <?= $csrfField ?>
                                    <input type="hidden" name="request_id" value="<?= (int) $sreq['id'] ?>">
                                    <button type="submit" class="smw-btn smw-btn-ghost smw-btn-sm">Cancelar</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="smw-panel smw-mt-md">
        <div class="smw-row-between">
            <h2>Mis amigos (<?= count($friends) ?>)</h2>
            <a href="/blocks" class="smw-btn smw-btn-ghost smw-btn-sm">Gestionar bloqueos</a>
        </div>
        <?php if ($friends === []): ?>
            <p class="smw-muted">Aún no tienes amigos añadidos. Puedes disfrutar de todas las aventuras igualmente o añadir amigos con su ID.</p>
        <?php else: ?>
            <div class="smw-list">
                <?php foreach ($friends as $fr): ?>
                    <div class="smw-list-item">
                        <div class="smw-user-row">
                            <img src="<?= $e($fr['avatar_url']) ?>" alt="Avatar" class="smw-avatar-sm">
                            <div>
                                <a href="/players/<?= $e($fr['player_id']) ?>"><strong><?= $e($fr['nickname']) ?></strong></a>
                                <div class="smw-muted"><?= $e($fr['player_id']) ?></div>
                            </div>
                        </div>
                        <div class="smw-actions">
                            <form method="post" action="/friends/remove" class="smw-inline-form">
                                <?= $csrfField ?>
                                <input type="hidden" name="friend_user_id" value="<?= (int) $fr['id'] ?>">
                                <button type="submit" class="smw-btn smw-btn-ghost smw-btn-sm">Eliminar amigo</button>
                            </form>
                            <form method="post" action="/blocks/add" class="smw-inline-form">
                                <?= $csrfField ?>
                                <input type="hidden" name="target_user_id" value="<?= (int) $fr['id'] ?>">
                                <button type="submit" class="smw-btn smw-btn-danger smw-btn-sm">Bloquear</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
