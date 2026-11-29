<?php
declare(strict_types=1);
/** @var array<int, string> $errors */
/** @var array<string, string> $old */
/** @var string $csrfField */
/** @var bool $mailConfigured */
/** @var array{state?: string, code_display?: string, inviter_nickname?: ?string, inviter_avatar_url?: ?string}|null $invitePreview */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$previewState = is_array($invitePreview ?? null) ? (string) ($invitePreview['state'] ?? '') : '';
$previewMessages = [
    'expired' => 'Este enlace de invitación ha caducado. Puedes introducir otro código de invitación válido en el campo inferior.',
    'exhausted' => 'Este enlace de invitación ya ha agotado todos sus usos disponibles. Puedes introducir otro código válido en el campo inferior.',
    'revoked' => 'Este enlace de invitación ha sido revocado por su creador. Puedes introducir otro código válido en el campo inferior.',
    'invalid' => 'El código de invitación del enlace no es válido o no existe. Comprueba el código o introduce otro válido en el campo inferior.',
];
?>
<section class="smw-card smw-card-narrow">
    <h1 class="smw-title">Crear cuenta de jugador</h1>
    <p class="smw-subtitle">El acceso a Super Marta World requiere un código de invitación válido.</p>

    <?php if ($previewState === 'valid' && !empty($invitePreview['inviter_nickname'])): ?>
        <div class="smw-invite-banner smw-invite-banner-valid" role="status">
            <?php if (!empty($invitePreview['inviter_avatar_url'])): ?>
                <img src="<?= $e($invitePreview['inviter_avatar_url']) ?>"
                     alt="Avatar de <?= $e($invitePreview['inviter_nickname']) ?>"
                     class="smw-avatar-sm smw-invite-banner-avatar">
            <?php endif; ?>
            <div class="smw-invite-banner-body">
                <p class="smw-invite-banner-title">¡<strong><?= $e($invitePreview['inviter_nickname']) ?></strong> te ha invitado a Super Marta World!</p>
                <p class="smw-invite-banner-text">Tu código de invitación ya está completado. Solo crea tu personaje para comenzar la aventura.</p>
            </div>
        </div>
    <?php elseif ($previewState !== '' && isset($previewMessages[$previewState])): ?>
        <div class="smw-alert smw-alert-warn" role="status">
            <?= $e($previewMessages[$previewState]) ?>
        </div>
    <?php endif; ?>

    <?php if (!$mailConfigured): ?>
        <div class="smw-alert smw-alert-warn">
            Aviso técnico: el envío SMTP aún está pendiente de configuración en <code>config.local.php</code>.
        </div>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="smw-alert smw-alert-error" role="alert">
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= $e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="/register" class="smw-form" novalidate>
        <?= $csrfField ?>

        <div class="smw-field">
            <label for="invitation_code">Código de invitación *</label>
            <input id="invitation_code" name="invitation_code" type="text" required maxlength="32"
                   placeholder="SMW-XXXX-XXXX" value="<?= $e($old['invitation_code'] ?? '') ?>">
        </div>

        <div class="smw-field">
            <label for="nickname">Nickname de jugador *</label>
            <input id="nickname" name="nickname" type="text" required minlength="3" maxlength="20"
                   placeholder="Ej. MartaEstelar" value="<?= $e($old['nickname'] ?? '') ?>">
            <small>Entre 3 y 20 caracteres (letras, números, espacios simples, guiones y guiones bajos).</small>
        </div>

        <div class="smw-field">
            <label for="email">Correo electrónico *</label>
            <input id="email" name="email" type="email" required maxlength="190"
                   value="<?= $e($old['email'] ?? '') ?>">
        </div>

        <div class="smw-field">
            <label for="password">Contraseña *</label>
            <input id="password" name="password" type="password" required minlength="8" maxlength="128">
            <small>Mínimo 8 caracteres, incluyendo al menos una letra y un número.</small>
        </div>

        <div class="smw-field">
            <label for="password_confirmation">Confirmar contraseña *</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" maxlength="128">
        </div>

        <button type="submit" class="smw-btn smw-btn-primary smw-btn-block">Crear mi personaje</button>
    </form>

    <p class="smw-form-footer">¿Ya tienes cuenta? <a href="/login">Inicia sesión aquí</a>.</p>
</section>
