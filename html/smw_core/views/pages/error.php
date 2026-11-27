<?php
declare(strict_types=1);

use SMW\Security\Sanitizer;

/** @var int|string $statusCode */
/** @var string $title */
/** @var string $publicMessage */
/** @var string|null $debugDetails */
?>
<section class="smw-card smw-error-box">
    <p class="smw-kicker">Código <?= Sanitizer::html((string) $statusCode) ?></p>
    <h1 class="smw-title smw-title--small"><?= Sanitizer::html($title) ?></h1>
    <p class="smw-lead"><?= Sanitizer::html($publicMessage) ?></p>
    <?php if (is_string($debugDetails) && $debugDetails !== ''): ?>
        <pre class="smw-debug"><?= Sanitizer::html($debugDetails) ?></pre>
    <?php endif; ?>
    <p class="smw-text">
        <a href="/" class="smw-back-link">Volver al inicio</a>
    </p>
</section>
