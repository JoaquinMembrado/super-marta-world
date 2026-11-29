<?php
declare(strict_types=1);
/** @var string|null $message */
/** @var bool $sent */
/** @var int $cooldownSeconds */
/** @var string $email */
/** @var string $csrfField */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$isSent = !empty($sent);
$cooldown = max(0, (int) ($cooldownSeconds ?? 0));
$formattedCooldown = sprintf('%02d:%02d', intdiv($cooldown, 60), $cooldown % 60);
?>
<section class="smw-card smw-card-narrow">
    <h1 class="smw-title">Recuperar contraseña</h1>
    <p class="smw-subtitle">Introduce tu correo electrónico para recibir un enlace de restablecimiento.</p>

    <?php if ($message !== null): ?>
        <div class="smw-alert <?= $isSent ? 'smw-alert-success' : 'smw-alert-warn' ?>" role="status">
            <?= $e($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($isSent || $cooldown > 0): ?>
        <div class="smw-spam-notice" role="note">
            <span class="smw-spam-notice-icon" aria-hidden="true">&#9993;</span>
            <div class="smw-spam-notice-body">
                <strong>Revisa tu carpeta de Spam / Correo no deseado</strong>
                <p>El correo de recuperación puede tardar unos instantes en llegar. Comprueba también <strong>Spam</strong> o <strong>Correo no deseado</strong> antes de volver a solicitar otro correo.</p>
            </div>
        </div>
    <?php endif; ?>

    <form method="post" action="/password/forgot" class="smw-form" data-prevent-double-submit>
        <?= $csrfField ?>
        <div class="smw-field">
            <label for="email">Correo electrónico</label>
            <input id="email" name="email" type="email" required value="<?= $e($email) ?>">
        </div>
        <button type="submit"
                class="smw-btn smw-btn-primary smw-btn-block"
                data-cooldown-seconds="<?= $cooldown ?>"
                data-cooldown-label="Solicitar enlace"
                data-submitting-label="Enviando..."
                <?= $cooldown > 0 ? 'disabled aria-disabled="true"' : '' ?>>
            <?= $cooldown > 0 ? $e("Volver a enviar en {$formattedCooldown}") : 'Solicitar enlace' ?>
        </button>
    </form>

    <p class="smw-form-footer"><a href="/login">Volver a iniciar sesión</a></p>
</section>
