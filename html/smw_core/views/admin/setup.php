<?php
declare(strict_types=1);
/** @var array<int, string> $errors */
/** @var array{display_name: string, email: string} $old */
/** @var string $restrictedEmail */
/** @var string $csrfField */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="adm-auth-shell" aria-labelledby="adm-setup-title">
    <div class="adm-card adm-auth-card">
        <div class="adm-auth-head">
            <span class="adm-badge adm-badge-warning">Activación única</span>
            <h1 id="adm-setup-title" class="adm-h1">Crear primer administrador</h1>
            <p class="adm-muted">
                Esta pantalla solo está activa mientras la tabla <code>admins</code> está vacía y existe un
                <code>admin.bootstrap_token</code> válido en <code>smw_core/config/config.local.php</code>.
                Al completarla, quedará bloqueada automáticamente.
            </p>
        </div>

        <?php if ($errors !== []): ?>
            <div class="adm-alert adm-alert-danger" role="alert">
                <strong>No se ha podido crear el administrador:</strong>
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= $e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="/merengue/setup" class="adm-form" autocomplete="off">
            <?= $csrfField ?>

            <div class="adm-field">
                <label for="bootstrap_token" class="adm-label">Token de instalación inicial</label>
                <input type="password"
                       id="bootstrap_token"
                       name="bootstrap_token"
                       class="adm-input"
                       required
                       autocomplete="off"
                       placeholder="Valor definido en admin.bootstrap_token">
                <span class="adm-help">Copia exactamente el valor configurado en <code>config.local.php</code>.</span>
            </div>

            <div class="adm-field">
                <label for="display_name" class="adm-label">Nombre visible</label>
                <input type="text"
                       id="display_name"
                       name="display_name"
                       class="adm-input"
                       required
                       minlength="2"
                       maxlength="80"
                       value="<?= $e($old['display_name'] ?? '') ?>"
                       placeholder="Ej. Administración Super Marta">
            </div>

            <div class="adm-field">
                <label for="email" class="adm-label">Correo electrónico del administrador</label>
                <input type="email"
                       id="email"
                       name="email"
                       class="adm-input"
                       required
                       maxlength="190"
                       value="<?= $e($old['email'] ?? '') ?>"
                       <?= $restrictedEmail !== '' ? 'readonly' : '' ?>
                       placeholder="admin@super-marta-world.com">
                <?php if ($restrictedEmail !== ''): ?>
                    <span class="adm-help">Correo preautorizado por <code>admin.bootstrap_email</code> en el servidor.</span>
                <?php endif; ?>
            </div>

            <div class="adm-field">
                <label for="password" class="adm-label">Contraseña de administrador</label>
                <input type="password"
                       id="password"
                       name="password"
                       class="adm-input"
                       required
                       minlength="10"
                       maxlength="128"
                       autocomplete="new-password"
                       placeholder="Mínimo 10 caracteres (letras y números)">
            </div>

            <div class="adm-field">
                <label for="password_confirmation" class="adm-label">Confirmar contraseña</label>
                <input type="password"
                       id="password_confirmation"
                       name="password_confirmation"
                       class="adm-input"
                       required
                       minlength="10"
                       maxlength="128"
                       autocomplete="new-password">
            </div>

            <div class="adm-form-actions">
                <button type="submit" class="adm-btn adm-btn-primary adm-btn-block">
                    Completar activación y cerrar setup
                </button>
            </div>
        </form>
    </div>
</section>
