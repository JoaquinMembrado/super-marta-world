<?php
declare(strict_types=1);
/** @var bool $verified */
/** @var string $message */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="smw-card smw-card-narrow">
    <h1 class="smw-title"><?= $verified ? 'Correo verificado' : 'No se pudo verificar el correo' ?></h1>
    <div class="smw-alert <?= $verified ? 'smw-alert-success' : 'smw-alert-error' ?>">
        <?= $e($message) ?>
    </div>
    <div class="smw-actions">
        <a href="/login" class="smw-btn smw-btn-primary">Iniciar sesión</a>
        <?php if (!$verified): ?>
            <a href="/verify-email/resend" class="smw-btn smw-btn-ghost">Solicitar nuevo enlace</a>
        <?php endif; ?>
    </div>
</section>
