<?php
declare(strict_types=1);

use SMW\Security\Sanitizer;

/** @var string $appName */
/** @var string $phaseLabel */
?>
<section class="smw-card smw-hero" aria-labelledby="hero-title">
    <div class="smw-pixel-horizon" aria-hidden="true">
        <span class="smw-pixel-block smw-pixel-block--sun"></span>
        <span class="smw-pixel-block smw-pixel-block--hill"></span>
        <span class="smw-pixel-block smw-pixel-block--star"></span>
        <span class="smw-pixel-block smw-pixel-block--castle"></span>
    </div>

    <p class="smw-kicker"><?= Sanitizer::html($phaseLabel) ?></p>
    <h1 id="hero-title" class="smw-title"><?= Sanitizer::html($appName) ?></h1>
    <p class="smw-lead">
        Bienvenido a la base técnica inicial de <strong>Super Marta World</strong>.
        Estamos preparando el terreno —caminos, colinas, rutas seguras y conexión a base de datos—
        antes de abrir las puertas a las cuentas, el mapa y las misiones.
    </p>

    <div class="smw-notice" role="status">
        <strong>Estado del proyecto:</strong> Esta pantalla corresponde exclusivamente a la
        <strong>Fase 1 (Infraestructura)</strong>. El registro, inicio de sesión, perfil, amistades,
        mapa y minijuegos aún no están implementados y se incorporarán en fases posteriores.
    </div>
</section>

<section class="smw-grid" aria-label="Principios y estado técnico inicial">
    <article class="smw-card">
        <h2 class="smw-h2">Juego a tu ritmo</h2>
        <p class="smw-text">
            Un espacio pensado para explorar y disfrutar sin prisas, sin penalizaciones por desconectarte
            y sin presiones sociales ni chats abiertos.
        </p>
    </article>

    <article class="smw-card">
        <h2 class="smw-h2">Privacidad y seguridad</h2>
        <p class="smw-text">
            Núcleo PHP y configuración aislados del acceso web directo, sesiones protegidas, cabeceras HTTP
            de seguridad y registro controlado de errores.
        </p>
    </article>

    <article class="smw-card">
        <h2 class="smw-h2">Arquitectura por fases</h2>
        <p class="smw-text">
            Cada etapa se construye sobre cimientos estables: infraestructura, usuarios, perfil,
            invitaciones, amistades, mundo y minijuegos independientes.
        </p>
    </article>
</section>
