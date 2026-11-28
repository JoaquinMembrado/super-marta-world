<?php
declare(strict_types=1);
/** @var string|null $message */
/** @var bool $sent */
/** @var int $cooldownSeconds */
/** @var string $email */
/** @var string $csrfField */
/** @var bool $mailConfigured */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$isSent = !empty($sent);
$cooldown = max(0, (int) ($cooldownSeconds ?? 0));
?>
<section class="smw-card smw-card-narrow">
    <h1 class="smw-title">Reenviar verificación de correo</h1>
    <?php if (!$mailConfigured): ?>
        <div class="smw-alert smw-alert-warn">
            Configuración SMTP pendiente en <code>config.local.php</code>.
        </div>
    <?php endif; ?>
    <?php if ($message !== null): ?>
        <div class="smw-alert <?= $isSent ? 'smw-alert-success' : 'smw-alert-warn' ?>" role="status">
            <?= $e($message) ?>
        </div>
    <?php endif; ?>
    <form method="post" action="/verify-email/resend" class="smw-form">
        <?= $csrfField ?>
        <div class="smw-field">
            <label for="email">Correo electrónico registrado</label>
            <input id="email" name="email" type="email" required value="<?= $e($email) ?>">
        </div>
        <button type="submit"
                class="smw-btn smw-btn-primary smw-btn-block"
                data-cooldown-seconds="<?= $cooldown ?>"
                data-cooldown-label="Enviar nuevo enlace"
                <?= $cooldown > 0 ? 'disabled' : '' ?>>
            <?= $cooldown > 0 ? "Espera {$cooldown}s antes de volver a enviar" : 'Enviar nuevo enlace' ?>
        </button>
    </form>
    <p class="smw-form-footer"><a href="/login">Volver a iniciar sesión</a></p>
</section>
