<?php
declare(strict_types=1);
/** @var array<int, array<string, mixed>> $invitations */
/** @var array<int, string> $errors */
/** @var string|null $successMessage */
/** @var string|null $warningMessage */
/** @var string|null $createdCode */
/** @var string|null $createdInviteUrl */
/** @var array<string, string> $old */
/** @var bool $mailConfigured */
/** @var array<string, mixed> $rules */
/** @var array<string, mixed> $currentUser */
/** @var string $csrfField */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$invStatusLabels = [
    'active' => 'Activa',
    'exhausted' => 'Agotada',
    'expired' => 'Caducada',
    'revoked' => 'Revocada',
];
$invStatusClasses = [
    'active' => 'smw-pill-ok',
    'exhausted' => '',
    'expired' => 'smw-pill-warn',
    'revoked' => 'smw-pill-warn',
];
$inviterName = (string) ($currentUser['nickname'] ?? 'Un jugador');
$sharePrefix = '¡Hola! Te invito a jugar conmigo en Super Marta World. Entra con este enlace y tu código ya estará completado: ';
$buildWhatsappUrl = static fn (string $inviteUrl): string => 'https://wa.me/?text=' . rawurlencode($sharePrefix . $inviteUrl);

$oldMaxUses = (string) ($old['max_uses'] ?? '1');
$oldTtlDays = (string) ($old['ttl_days'] ?? '14');
$oldRecipientEmail = (string) ($old['recipient_email'] ?? '');
$maxUsesLimit = (int) ($rules['maxUsesPerCode'] ?? 5);
?>
<section class="smw-card">
    <div class="smw-page-nav-row">
        <h1 class="smw-title" style="margin:0;">Mis invitaciones</h1>
        <div class="smw-actions">
            <a href="/worlds/tenerife" class="smw-btn smw-btn-ghost smw-btn-sm">← Mapa de Tenerife</a>
            <a href="/profile" class="smw-btn smw-btn-ghost smw-btn-sm">Mi perfil</a>
        </div>
    </div>
    <p class="smw-subtitle">Genera códigos y compártelos al instante por enlace directo, móvil, WhatsApp, tarjeta QR o correo electrónico.</p>

    <?php if ($errors !== []): ?>
        <div class="smw-alert smw-alert-error" role="alert">
            <ul><?php foreach ($errors as $err): ?><li><?= $e($err) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($successMessage !== null): ?>
        <div class="smw-alert smw-alert-success" role="status">
            <?= $e($successMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($warningMessage !== null): ?>
        <div class="smw-alert smw-alert-warn" role="status">
            <?= $e($warningMessage) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($createdCode)): ?>
        <?php $createdUrl = !empty($createdInviteUrl) ? (string) $createdInviteUrl : ''; ?>
        <div class="smw-panel smw-invite-created-box">
            <div class="smw-invite-created-header">
                <span class="smw-pill smw-pill-ok">¡Invitación lista para compartir!</span>
            </div>
            <div class="smw-invite-created-codes">
                <div class="smw-invite-code-row">
                    <span class="smw-muted">Código:</span>
                    <code id="created-invite-code" class="smw-code-lg"><?= $e($createdCode) ?></code>
                </div>
                <?php if ($createdUrl !== ''): ?>
                    <div class="smw-invite-code-row">
                        <span class="smw-muted">Enlace directo:</span>
                        <code id="created-invite-url" class="smw-invite-url-code"><?= $e($createdUrl) ?></code>
                    </div>
                <?php endif; ?>
            </div>
            <div class="smw-share-actions smw-mt-sm">
                <?php if ($createdUrl !== ''): ?>
                    <button type="button"
                            class="smw-btn smw-btn-primary smw-btn-sm smw-share-native-btn"
                            data-share-invite
                            data-invite-code="<?= $e($createdCode) ?>"
                            data-invite-url="<?= $e($createdUrl) ?>"
                            data-inviter-name="<?= $e($inviterName) ?>"
                            hidden>Compartir</button>
                    <a href="<?= $e($buildWhatsappUrl($createdUrl)) ?>"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="smw-btn smw-btn-whatsapp smw-btn-sm">WhatsApp</a>
                    <button type="button"
                            class="smw-btn smw-btn-secondary smw-btn-sm"
                            data-open-qr
                            data-invite-code="<?= $e($createdCode) ?>"
                            data-invite-url="<?= $e($createdUrl) ?>"
                            data-inviter-name="<?= $e($inviterName) ?>">Ver QR bonito</button>
                    <button type="button"
                            class="smw-btn smw-btn-ghost smw-btn-sm"
                            data-copy-target="created-invite-url">Copiar enlace</button>
                <?php endif; ?>
                <button type="button"
                        class="smw-btn smw-btn-ghost smw-btn-sm"
                        data-copy-target="created-invite-code">Copiar código</button>
                <span class="smw-copy-feedback" aria-live="polite"></span>
            </div>
        </div>
    <?php endif; ?>

    <div class="smw-panel smw-mt-sm">
        <h2>Generar nuevo código</h2>
        <form method="post" action="/invitations/create" class="smw-form smw-invite-create-form" data-prevent-double-submit>
            <?= $csrfField ?>
            <div class="smw-invite-form-row">
                <div class="smw-field">
                    <label for="max_uses">Usos máximos (1 - <?= $maxUsesLimit ?>)</label>
                    <input id="max_uses" name="max_uses" type="number" min="1" max="<?= $maxUsesLimit ?>" value="<?= $e($oldMaxUses) ?>">
                </div>
                <div class="smw-field">
                    <label for="ttl_days">Caducidad</label>
                    <select id="ttl_days" name="ttl_days">
                        <option value="7"<?= $oldTtlDays === '7' ? ' selected' : '' ?>>7 días</option>
                        <option value="14"<?= $oldTtlDays === '14' || $oldTtlDays === '' ? ' selected' : '' ?>>14 días</option>
                        <option value="30"<?= $oldTtlDays === '30' ? ' selected' : '' ?>>30 días</option>
                        <?php if (!empty($rules['allowNoExpiration'])): ?>
                            <option value="never"<?= $oldTtlDays === 'never' ? ' selected' : '' ?>>Sin caducidad</option>
                        <?php endif; ?>
                    </select>
                </div>
            </div>
            <div class="smw-field smw-field-full">
                <label for="recipient_email">Enviar por correo electrónico (opcional)</label>
                <input id="recipient_email" name="recipient_email" type="email" maxlength="190" autocomplete="off"
                       placeholder="amigo@ejemplo.com" value="<?= $e($oldRecipientEmail) ?>">
                <small>Si introduces un correo, le enviaremos automáticamente la invitación con enlace directo y código. Por privacidad, no guardamos esta dirección.</small>
                <?php if (empty($mailConfigured)): ?>
                    <small class="smw-field-warn">Aviso: el envío SMTP no está activo actualmente en el servidor. Deja este campo vacío para compartir por enlace, WhatsApp o QR.</small>
                <?php endif; ?>
            </div>
            <div>
                <button type="submit" class="smw-btn smw-btn-primary" data-submitting-label="Generando...">Generar invitación</button>
            </div>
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
                    $isActive = $status === 'active';
                    $codeDisplay = (string) $inv['code_display'];
                    $inviteUrl = (string) ($inv['invite_url'] ?? '');
                    $codeId = 'inv-code-' . $invId;
                    $urlId = 'inv-url-' . $invId;
                    $statusClass = $invStatusClasses[$status] ?? '';
                    ?>
                    <article class="smw-list-item smw-invite-item">
                        <div class="smw-invite-item-info">
                            <div class="smw-invite-item-head">
                                <code id="<?= $codeId ?>"><?= $e($codeDisplay) ?></code>
                                <span class="smw-pill <?= $e($statusClass) ?>"><?= $e($invStatusLabels[$status] ?? $status) ?></span>
                            </div>
                            <?php if ($isActive && $inviteUrl !== ''): ?>
                                <div class="smw-invite-item-url">
                                    <code id="<?= $urlId ?>" class="smw-invite-url-code"><?= $e($inviteUrl) ?></code>
                                </div>
                            <?php endif; ?>
                            <div class="smw-muted">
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

                        <?php if ($isActive): ?>
                            <div class="smw-share-actions smw-invite-item-actions">
                                <?php if ($inviteUrl !== ''): ?>
                                    <button type="button"
                                            class="smw-btn smw-btn-primary smw-btn-sm smw-share-native-btn"
                                            data-share-invite
                                            data-invite-code="<?= $e($codeDisplay) ?>"
                                            data-invite-url="<?= $e($inviteUrl) ?>"
                                            data-inviter-name="<?= $e($inviterName) ?>"
                                            hidden>Compartir</button>
                                    <a href="<?= $e($buildWhatsappUrl($inviteUrl)) ?>"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="smw-btn smw-btn-whatsapp smw-btn-sm">WhatsApp</a>
                                    <button type="button"
                                            class="smw-btn smw-btn-secondary smw-btn-sm"
                                            data-open-qr
                                            data-invite-code="<?= $e($codeDisplay) ?>"
                                            data-invite-url="<?= $e($inviteUrl) ?>"
                                            data-inviter-name="<?= $e($inviterName) ?>">QR</button>
                                    <button type="button"
                                            class="smw-btn smw-btn-ghost smw-btn-sm"
                                            data-copy-target="<?= $urlId ?>">Copiar enlace</button>
                                <?php endif; ?>
                                <button type="button"
                                        class="smw-btn smw-btn-ghost smw-btn-sm"
                                        data-copy-target="<?= $codeId ?>">Copiar código</button>
                                <span class="smw-copy-feedback" aria-live="polite"></span>
                                <?php if (!empty($rules['allowRevoke'])): ?>
                                    <form method="post" action="/invitations/revoke" class="smw-inline-form">
                                        <?= $csrfField ?>
                                        <input type="hidden" name="invitation_id" value="<?= $invId ?>">
                                        <button type="submit" class="smw-btn smw-btn-danger smw-btn-sm">Revocar</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<dialog id="smw-qr-modal" class="smw-qr-modal" aria-labelledby="smw-qr-modal-title">
    <div class="smw-qr-modal-card">
        <div class="smw-qr-modal-head">
            <h2 id="smw-qr-modal-title" class="smw-h2" style="margin:0;">Tarjeta QR de invitación</h2>
            <button type="button" class="smw-qr-close" data-qr-close aria-label="Cerrar tarjeta QR">&times;</button>
        </div>

        <div class="smw-qr-canvas-wrap">
            <canvas id="smw-qr-canvas" width="900" height="1140" class="smw-qr-canvas" role="img" aria-label="Tarjeta QR de invitación a Super Marta World"></canvas>
        </div>

        <p id="smw-qr-error" class="smw-alert smw-alert-error" role="alert" hidden></p>

        <div class="smw-qr-url-row">
            <code id="smw-qr-modal-url" class="smw-invite-url-code"></code>
        </div>

        <div class="smw-share-actions smw-qr-modal-actions">
            <button type="button" class="smw-btn smw-btn-primary smw-btn-sm" data-qr-download>Descargar QR (PNG)</button>
            <button type="button" class="smw-btn smw-btn-secondary smw-btn-sm" data-qr-share-image hidden>Compartir imagen QR</button>
            <a id="smw-qr-whatsapp-link" href="#" target="_blank" rel="noopener noreferrer" class="smw-btn smw-btn-whatsapp smw-btn-sm">Enviar por WhatsApp</a>
            <button type="button" class="smw-btn smw-btn-ghost smw-btn-sm" data-copy-target="smw-qr-modal-url">Copiar enlace</button>
            <span id="smw-qr-feedback" class="smw-copy-feedback" aria-live="polite"></span>
        </div>
    </div>
</dialog>
