<?php
declare(strict_types=1);
/** @var string $token */
/** @var array<int, string> $errors */
/** @var bool $completed */
/** @var string $csrfField */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="smw-card smw-card-narrow">
    <h1 class="smw-title">Restablecer contraseña</h1>

    <?php if ($completed): ?>
        <div class="smw-alert smw-alert-success">
            Tu contraseña se ha actualizado correctamente. Ya puedes iniciar sesión con tu nueva clave.
        </div>
        <a href="/login" class="smw-btn smw-btn-primary smw-btn-block">Iniciar sesión</a>
    <?php else: ?>
        <?php if ($errors !== []): ?>
            <div class="smw-alert smw-alert-error" role="alert">
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= $e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="/password/reset" class="smw-form">
            <?= $csrfField ?>
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <div class="smw-field">
                <label for="password">Nueva contraseña</label>
                <input id="password" name="password" type="password" required minlength="8" maxlength="128">
                <small>Mínimo 8 caracteres, incluyendo al menos una letra y un número.</small>
            </div>
            <div class="smw-field">
                <label for="password_confirmation">Confirmar nueva contraseña</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" maxlength="128">
            </div>
            <button type="submit" class="smw-btn smw-btn-primary smw-btn-block">Guardar nueva contraseña</button>
        </form>
        <p class="smw-form-footer"><a href="/login">Volver a iniciar sesión</a></p>
    <?php endif; ?>
</section>
