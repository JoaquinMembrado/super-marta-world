<?php
declare(strict_types=1);
/** @var array<int, string> $errors */
/** @var string|null $successMessage */
/** @var string|null $warningMessage */
/** @var string|null $createdCode */
/** @var string|null $createdInviteUrl */
/** @var array<string, string> $old */
/** @var bool $mailConfigured */
/** @var array<string, mixed> $currentUser */
/** @var string $csrfField */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$inviterName = (string) ($currentUser['nickname'] ?? 'Un jugador');
$sharePrefix = '¡Hola! Te invito a jugar conmigo en Super Marta World. Entra con este enlace y tu código ya estará completado: ';
$buildWhatsappUrl = static fn (string $inviteUrl): string => 'https://wa.me/?text=' . rawurlencode($sharePrefix . $inviteUrl);

$oldRecipientEmail = (string) ($old['recipient_email'] ?? '');
?>
<section class="smw-card">
    <div class="smw-page-nav-row">
        <h1 class="smw-title" style="margin:0;">Invitar amigos</h1>
        <div class="smw-actions">
            <a href="/worlds/tenerife" class="smw-btn smw-btn-ghost smw-btn-sm">← Mapa de Tenerife</a>
            <a href="/profile" class="smw-btn smw-btn-ghost smw-btn-sm">Mi perfil</a>
        </div>
    </div>
    <p class="smw-subtitle">Genera una invitación y compártela al instante por enlace directo, móvil, WhatsApp, tarjeta QR o correo electrónico.</p>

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
            <p class="smw-muted smw-mt-sm" style="margin-bottom:0;">
                Compártela ahora y listo: cuando tu amigo se registre te avisaremos en <a href="/notifications">Avisos</a> y aparecerá automáticamente en tu lista de <a href="/friends">Amigos</a>.
            </p>
        </div>
    <?php endif; ?>

    <div class="smw-panel smw-mt-sm">
        <h2>Generar nueva invitación</h2>
        <form method="post" action="/invitations/create" class="smw-form smw-invite-create-form" data-prevent-double-submit>
            <?= $csrfField ?>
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
