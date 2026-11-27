<?php
declare(strict_types=1);

use SMW\Security\Sanitizer;

/** @var string $appName */
?>
<header class="smw-header">
    <div class="smw-brand">
        <span class="smw-pixel-badge" aria-hidden="true">16-BIT</span>
        <a href="/" class="smw-brand__link"><?= Sanitizer::html($appName) ?></a>
    </div>
    <nav class="smw-nav" aria-label="Navegación inicial">
        <span class="smw-status-pill">Fase 1: Base Activa</span>
    </nav>
</header>
