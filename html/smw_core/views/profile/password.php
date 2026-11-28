<?php
declare(strict_types=1);
/** @var array<int, string> $errors */
/** @var string $csrfField */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="smw-card smw-card-narrow">
    <h1 class="smw-title">Cambiar contraseña</h1>
    <p class="smw-subtitle">Por seguridad, al actualizar tu contraseña se cerrarán tus sesiones abiertas en otros dispositivos.</p>

    <?php if ($errors !== []): ?>
        <div class="smw-alert smw-alert-error" role="alert">
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= $e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="/profile/password" class="smw-form">
        <?= $csrfField ?>

        <div class="smw-field">
            <label for="current_password">Contraseña actual *</label>
            <input id="current_password" name="current_password" type="password" required autocomplete="current-password">
        </div>

        <div class="smw-field">
            <label for="new_password">Nueva contraseña *</label>
            <input id="new_password" name="new_password" type="password" required minlength="8" maxlength="128" autocomplete="new-password">
            <small>Mínimo 8 caracteres, incluyendo al menos una letra y un número.</small>
        </div>

        <div class="smw-field">
            <label for="new_password_confirmation">Confirmar nueva contraseña *</label>
            <input id="new_password_confirmation" name="new_password_confirmation" type="password" required minlength="8" maxlength="128" autocomplete="new-password">
        </div>

        <div class="smw-actions">
            <button type="submit" class="smw-btn smw-btn-primary">Actualizar contraseña</button>
            <a href="/profile" class="smw-btn smw-btn-ghost">Cancelar</a>
        </div>
    </form>
</section>
