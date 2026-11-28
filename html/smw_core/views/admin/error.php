<?php
declare(strict_types=1);
/** @var int $statusCode */
/** @var string $title */
/** @var string $message */
/** @var bool $showLoginLink */
/** @var array<string, mixed>|null $currentAdmin */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="adm-auth-shell" aria-labelledby="adm-error-title">
    <div class="adm-card adm-auth-card">
        <span class="adm-badge adm-badge-danger">HTTP <?= (int) ($statusCode ?? 404) ?></span>
        <h1 id="adm-error-title" class="adm-h1"><?= $e($title ?? 'Error') ?></h1>
        <p class="adm-muted"><?= $e($message ?? 'No se ha podido procesar la solicitud.') ?></p>

        <div class="adm-actions adm-mt-md">
            <?php if (is_array($currentAdmin ?? null)): ?>
                <a href="/merengue/users" class="adm-btn adm-btn-primary">← Volver al listado de usuarios</a>
            <?php elseif (!empty($showLoginLink)): ?>
                <a href="/merengue/login" class="adm-btn adm-btn-primary">Ir al acceso de administrador</a>
            <?php else: ?>
                <a href="/" class="adm-btn adm-btn-ghost">← Volver a Super Marta World</a>
            <?php endif; ?>
        </div>
    </div>
</section>
