<?php
declare(strict_types=1);
/** @var array<string, mixed> $registeredUser */
/** @var bool $mailSent */
/** @var bool $mailConfigured */
/** @var int $cooldownSeconds */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$cooldown = $mailSent ? max(0, (int) ($cooldownSeconds ?? 0)) : 0;
$formattedCooldown = sprintf('%02d:%02d', intdiv($cooldown, 60), $cooldown % 60);
?>
<section class="smw-card smw-card-narrow">
    <h1 class="smw-title">¡Cuenta registrada!</h1>
    <p>Tu ID público de jugador es <strong><?= $e($registeredUser['player_id'] ?? '') ?></strong>.</p>

    <?php if ($mailSent): ?>
        <div class="smw-alert smw-alert-success" role="status">
            Hemos enviado un correo de verificación a <strong><?= $e($registeredUser['email'] ?? '') ?></strong>.
            Abre el enlace del mensaje para activar tu cuenta antes de iniciar sesión.
        </div>
        <div class="smw-spam-notice" role="note">
            <span class="smw-spam-notice-icon" aria-hidden="true">&#9993;</span>
            <div class="smw-spam-notice-body">
                <strong>Revisa tu carpeta de Spam / Correo no deseado</strong>
                <p>El correo puede tardar unos instantes en llegar. Comprueba también <strong>Spam</strong> o <strong>Correo no deseado</strong> antes de solicitar otro enlace, ya que pedir uno nuevo invalidará el anterior.</p>
            </div>
        </div>
    <?php elseif (!$mailConfigured): ?>
        <div class="smw-alert smw-alert-warn">
            Tu cuenta ha quedado registrada como <strong>pendiente de verificación</strong>, pero el servidor SMTP todavía no está configurado en <code>config.local.php</code>.
            Una vez configurado SMTP, podrás solicitar un nuevo enlace desde <a href="/verify-email/resend">Reenviar verificación</a>.
        </div>
    <?php else: ?>
        <div class="smw-alert smw-alert-warn">
            La cuenta se ha creado, pero no se pudo enviar el correo en este momento. Puedes intentarlo de nuevo en <a href="/verify-email/resend">Reenviar verificación</a>.
        </div>
    <?php endif; ?>

    <div class="smw-actions">
        <a href="/login" class="smw-btn smw-btn-primary">Ir a iniciar sesión</a>
        <?php if ($cooldown > 0): ?>
            <a role="link"
               aria-disabled="true"
               tabindex="-1"
               class="smw-btn smw-btn-ghost is-disabled"
               data-cooldown-seconds="<?= $cooldown ?>"
               data-cooldown-label="Reenviar enlace"
               data-cooldown-href="/verify-email/resend">
                <?= $e("Volver a enviar en {$formattedCooldown}") ?>
            </a>
        <?php else: ?>
            <a href="/verify-email/resend" class="smw-btn smw-btn-ghost">Reenviar enlace</a>
        <?php endif; ?>
    </div>
</section>
