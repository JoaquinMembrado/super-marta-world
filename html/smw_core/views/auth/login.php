<?php
declare(strict_types=1);
/** @var array<int, string> $errors */
/** @var string $email */
/** @var bool $requiresVerification */
/** @var string $csrfField */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="smw-card smw-card-narrow">
    <h1 class="smw-title">Iniciar sesión</h1>
    <p class="smw-subtitle">Accede a tu ficha de jugador en Super Marta World.</p>

    <?php if ($errors !== []): ?>
        <div class="smw-alert smw-alert-error" role="alert">
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= $e($err) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($requiresVerification): ?>
                <p><a href="/verify-email/resend">Reenviar correo de verificación</a></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/login" class="smw-form">
        <?= $csrfField ?>
        <div class="smw-field">
            <label for="email">Correo electrónico</label>
            <input id="email" name="email" type="email" required value="<?= $e($email) ?>">
        </div>
        <div class="smw-field">
            <label for="password">Contraseña</label>
            <input id="password" name="password" type="password" required>
        </div>
        <button type="submit" class="smw-btn smw-btn-primary smw-btn-block">Entrar al mundo</button>
        <p class="smw-muted">Tu sesión se mantendrá iniciada automáticamente en este dispositivo hasta que cierres sesión.</p>
    </form>

    <div class="smw-form-footer">
        <p><a href="/password/forgot">¿Has olvidado tu contraseña?</a></p>
        <p>¿Tienes un código de invitación? <a href="/register">Regístrate aquí</a>.</p>
    </div>
</section>
