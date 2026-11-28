<?php
declare(strict_types=1);
/** @var array<int, string> $errors */
/** @var string $email */
/** @var string|null $notice */
/** @var bool $schemaReady */
/** @var bool $hasAdmin */
/** @var bool $bootstrapEnabled */
/** @var string $csrfField */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="adm-auth-shell" aria-labelledby="adm-login-title">
    <div class="adm-card adm-auth-card">
        <div class="adm-auth-head">
            <span class="adm-badge adm-badge-neutral">Acceso restringido</span>
            <h1 id="adm-login-title" class="adm-h1">Iniciar sesión en Merengue</h1>
            <p class="adm-muted">
                Sesión administrativa independiente de las cuentas de jugadores.
            </p>
        </div>

        <?php if (!empty($notice)): ?>
            <div class="adm-alert adm-alert-success" role="status">
                <?= $e($notice) ?>
            </div>
        <?php endif; ?>

        <?php if (!$schemaReady): ?>
            <div class="adm-alert adm-alert-warning" role="alert">
                <strong>Migración SQL pendiente:</strong> importa
                <code>html/smw_core/database/migrations/007_admin_panel_and_user_analytics.sql</code>
                en phpMyAdmin antes de activar el panel.
            </div>
        <?php elseif (!$hasAdmin && $bootstrapEnabled): ?>
            <div class="adm-alert adm-alert-info" role="status">
                Aún no existe ningún administrador registrado y el modo de instalación inicial está habilitado.
                <div class="adm-mt-xs">
                    <a href="/merengue/setup" class="adm-btn adm-btn-primary adm-btn-sm">Ir a la configuración inicial →</a>
                </div>
            </div>
        <?php elseif (!$hasAdmin): ?>
            <div class="adm-alert adm-alert-warning" role="alert">
                No existe ningún administrador configurado todavía. Define <code>admin.bootstrap_token</code> en
                <code>smw_core/config/config.local.php</code> y accede a <code>/merengue/setup</code>
                (consulta <code>smw_core/docs/ADMIN.md</code>).
            </div>
        <?php endif; ?>

        <?php if ($errors !== []): ?>
            <div class="adm-alert adm-alert-danger" role="alert">
                <?php foreach ($errors as $err): ?>
                    <p><?= $e($err) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="/merengue/login" class="adm-form">
            <?= $csrfField ?>

            <div class="adm-field">
                <label for="adm_email" class="adm-label">Correo de administrador</label>
                <input type="email"
                       id="adm_email"
                       name="email"
                       class="adm-input"
                       required
                       autocomplete="username"
                       value="<?= $e($email ?? '') ?>"
                       placeholder="admin@super-marta-world.com">
            </div>

            <div class="adm-field">
                <label for="adm_password" class="adm-label">Contraseña</label>
                <input type="password"
                       id="adm_password"
                       name="password"
                       class="adm-input"
                       required
                       autocomplete="current-password">
            </div>

            <div class="adm-form-actions">
                <button type="submit" class="adm-btn adm-btn-primary adm-btn-block">
                    Entrar al panel Merengue
                </button>
            </div>
        </form>
    </div>
</section>
