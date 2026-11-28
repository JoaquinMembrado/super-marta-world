<?php
declare(strict_types=1);

use SMW\Security\Sanitizer;

/** @var int|string $statusCode */
/** @var string $title */
/** @var string $publicMessage */
/** @var string|null $debugDetails */
/** @var array<string, mixed>|null $currentUser */
$isLoggedIn = !empty($currentUser) && is_array($currentUser);
?>
<section class="smw-card smw-error-box">
    <p class="smw-kicker">Código <?= Sanitizer::html((string) $statusCode) ?></p>
    <h1 class="smw-title smw-title--small"><?= Sanitizer::html($title) ?></h1>
    <p class="smw-lead"><?= Sanitizer::html($publicMessage) ?></p>
    <?php if (is_string($debugDetails) && $debugDetails !== ''): ?>
        <pre class="smw-debug"><?= Sanitizer::html($debugDetails) ?></pre>
    <?php endif; ?>
    <div class="smw-actions smw-mt-md">
        <?php if ($isLoggedIn): ?>
            <a href="/worlds/tenerife" class="smw-btn smw-btn-primary">← Volver al mapa de Tenerife</a>
            <a href="/profile" class="smw-btn smw-btn-ghost">Mi perfil</a>
        <?php else: ?>
            <a href="/" class="smw-btn smw-btn-primary">← Volver al inicio</a>
            <a href="/login" class="smw-btn smw-btn-ghost">Iniciar sesión</a>
        <?php endif; ?>
    </div>
</section>
