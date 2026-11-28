<?php
declare(strict_types=1);

use SMW\Security\Sanitizer;

/** @var string $appName */
/** @var string $phaseLabel */
/** @var array<string, mixed>|null $currentUser */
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

    <?php if (!empty($currentUser) && is_array($currentUser)): ?>
        <p class="smw-lead">
            ¡Hola, <strong><?= Sanitizer::html((string) ($currentUser['nickname'] ?? 'Aventurero')) ?></strong>!
            Tu ficha de jugador (<code><?= Sanitizer::html((string) ($currentUser['player_id'] ?? '')) ?></code>) ya está lista en Super Marta World.
        </p>
        <div class="smw-actions">
            <a href="/worlds/tenerife" class="smw-btn smw-btn-primary">Explorar Isla de Tenerife</a>
            <a href="/profile" class="smw-btn smw-btn-secondary">Ir a mi perfil</a>
            <a href="/friends" class="smw-btn smw-btn-ghost">Amigos y búsqueda</a>
            <a href="/invitations" class="smw-btn smw-btn-ghost">Mis invitaciones</a>
        </div>
        <div class="smw-notice smw-mt-md" role="status">
            <strong>¡Primer mundo abierto!</strong> Ya puedes explorar el mapa interactivo de la <strong>Isla de Tenerife</strong>,
            iniciar tu aventura en el Aeropuerto y desbloquear nuevas etapas hacia el Pico del Teide.
        </div>
    <?php else: ?>
        <p class="smw-lead">
            Bienvenido a <strong>Super Marta World</strong>, un universo de aventuras, acertijos y descubrimientos
            pensado para explorar con tranquilidad, privacidad y a tu propio ritmo.
        </p>
        <div class="smw-actions">
            <a href="/login" class="smw-btn smw-btn-primary">Iniciar sesión</a>
            <a href="/register" class="smw-btn smw-btn-secondary">Crear cuenta con invitación</a>
        </div>
        <div class="smw-notice smw-mt-md" role="status">
            <strong>Acceso por invitación:</strong> El registro requiere un código de invitación válido y verificación de correo electrónico.
            El mapa del mundo y los minijuegos llegarán en las siguientes fases.
        </div>
    <?php endif; ?>
</section>

<section class="smw-grid" aria-label="Principios de Super Marta World">
    <article class="smw-card">
        <h2 class="smw-h2">Juego a tu ritmo</h2>
        <p class="smw-text">
            Una aventura pensada para disfrutar sin prisas, sin penalizaciones por desconectarte,
            sin rankings de presión ni chats abiertos.
        </p>
    </article>

    <article class="smw-card">
        <h2 class="smw-h2">Privacidad por defecto</h2>
        <p class="smw-text">
            Búsqueda de jugadores únicamente por ID público, perfiles públicos mínimos, sin correo visible,
            sin mensajes privados y control total de bloqueos.
        </p>
    </article>

    <article class="smw-card">
        <h2 class="smw-h2">Amistades voluntarias</h2>
        <p class="smw-text">
            Las invitaciones permiten unirse al universo sin crear vínculos automáticos. Todas las solicitudes
            pueden aceptarse, rechazarse o ignorarse libremente.
        </p>
    </article>
</section>
