<?php
declare(strict_types=1);
/** @var array<int, array<string, mixed>> $invitations */
/** @var array<int, string> $errors */
/** @var string|null $successMessage */
/** @var string|null $createdCode */
/** @var array<string, mixed> $rules */
/** @var string $csrfField */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$invStatusLabels = [
    'active' => 'Activa',
    'exhausted' => 'Agotada',
    'expired' => 'Caducada',
    'revoked' => 'Revocada',
];
?>
<section class="smw-card">
    <div class="smw-page-nav-row">
        <h1 class="smw-title" style="margin:0;">Mis invitaciones</h1>
        <div class="smw-actions">
            <a href="/worlds/tenerife" class="smw-btn smw-btn-ghost smw-btn-sm">← Mapa de Tenerife</a>
            <a href="/profile" class="smw-btn smw-btn-ghost smw-btn-sm">Mi perfil</a>
        </div>
    </div>
    <p class="smw-subtitle">Genera códigos para invitar a nuevos jugadores. Aceptar una invitación no crea amistad automáticamente.</p>

    <?php if ($errors !== []): ?>
        <div class="smw-alert smw-alert-error">
            <ul><?php foreach ($errors as $err): ?><li><?= $e($err) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($successMessage !== null): ?>
        <div class="smw-alert smw-alert-success">
            <?= $e($successMessage) ?>
            <?php if (!empty($createdCode)): ?>
                <div class="smw-id-box smw-mt-sm">
                    <code id="created-invite-code"><?= $e($createdCode) ?></code>
                    <button type="button" class="smw-btn smw-btn-secondary smw-btn-sm" data-copy-target="created-invite-code">Copiar código</button>
                    <span class="smw-copy-feedback" aria-live="polite"></span>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="smw-panel">
        <h2>Generar nuevo código</h2>
        <form method="post" action="/invitations/create" class="smw-form smw-form-inline">
            <?= $csrfField ?>
            <div class="smw-field">
                <label for="max_uses">Usos máximos (1 - <?= (int) ($rules['maxUsesPerCode'] ?? 5) ?>)</label>
                <input id="max_uses" name="max_uses" type="number" min="1" max="<?= (int) ($rules['maxUsesPerCode'] ?? 5) ?>" value="1">
            </div>
            <div class="smw-field">
                <label for="ttl_days">Caducidad</label>
                <select id="ttl_days" name="ttl_days">
                    <option value="7">7 días</option>
                    <option value="14" selected>14 días</option>
                    <option value="30">30 días</option>
                    <?php if (!empty($rules['allowNoExpiration'])): ?>
                        <option value="never">Sin caducidad</option>
                    <?php endif; ?>
                </select>
            </div>
            <button type="submit" class="smw-btn smw-btn-primary">Generar invitación</button>
        </form>
    </div>

    <div class="smw-panel smw-mt-md">
        <h2>Códigos generados</h2>
        <?php if ($invitations === []): ?>
            <p class="smw-muted">Todavía no has generado ningún código de invitación.</p>
        <?php else: ?>
            <div class="smw-list">
                <?php foreach ($invitations as $inv): ?>
                    <?php
                    $invId = (int) $inv['id'];
                    $status = (string) $inv['status'];
                    $codeId = 'inv-code-' . $invId;
                    ?>
                    <article class="smw-list-item">
                        <div>
                            <code id="<?= $codeId ?>"><?= $e($inv['code_display']) ?></code>
                            <button type="button" class="smw-btn smw-btn-ghost smw-btn-sm" data-copy-target="<?= $codeId ?>">Copiar</button>
                            <span class="smw-copy-feedback" aria-live="polite"></span>
                            <div class="smw-muted">
                                Estado: <strong><?= $e($invStatusLabels[$status] ?? $status) ?></strong> ·
                                Usos: <?= (int) $inv['usage_count'] ?>/<?= (int) $inv['max_uses'] ?> ·
                                Caduca: <?= $inv['expires_at'] !== null ? $e((string) $inv['expires_at']) . ' UTC' : 'Sin caducidad' ?>
                            </div>
                            <?php if (!empty($inv['uses'])): ?>
                                <div class="smw-muted">
                                    Jugadores registrados:
                                    <?php foreach ($inv['uses'] as $u): ?>
                                        <a href="/players/<?= $e($u['player_id']) ?>"><?= $e($u['nickname']) ?> (<?= $e($u['player_id']) ?>)</a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if ($status === 'active' && !empty($rules['allowRevoke'])): ?>
                            <form method="post" action="/invitations/revoke" class="smw-inline-form">
                                <?= $csrfField ?>
                                <input type="hidden" name="invitation_id" value="<?= $invId ?>">
                                <button type="submit" class="smw-btn smw-btn-danger smw-btn-sm">Revocar</button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
