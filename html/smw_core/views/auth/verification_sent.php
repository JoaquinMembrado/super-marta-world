<?php
declare(strict_types=1);
/** @var array<string, mixed> $registeredUser */
/** @var bool $mailSent */
/** @var bool $mailConfigured */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="smw-card smw-card-narrow">
    <h1 class="smw-title">¡Cuenta registrada!</h1>
    <p>Tu ID público de jugador es <strong><?= $e($registeredUser['player_id'] ?? '') ?></strong>.</p>

    <?php if ($mailSent): ?>
        <div class="smw-alert smw-alert-success">
            Hemos enviado un correo de verificación a <strong><?= $e($registeredUser['email'] ?? '') ?></strong>.
            Abre el enlace del mensaje para activar tu cuenta antes de iniciar sesión.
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
        <a href="/verify-email/resend" class="smw-btn smw-btn-ghost">Reenviar enlace</a>
    </div>
</section>
