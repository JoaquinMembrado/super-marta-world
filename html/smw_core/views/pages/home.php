<?php
declare(strict_types=1);

use SMW\Security\Sanitizer;

/** @var string $appName */
/** @var array<string, mixed>|null $currentUser */
?>
<section class="smw-card smw-home-hero" aria-labelledby="hero-title">
    <div class="smw-home-stage" aria-hidden="true">
        <svg class="smw-home-panorama" viewBox="0 0 640 190" preserveAspectRatio="xMidYMax slice" shape-rendering="crispEdges">
            <!-- Cielo en bandas 16-bit -->
            <rect x="0" y="0" width="640" height="36" fill="#0d1b3e"/>
            <rect x="0" y="36" width="640" height="36" fill="#152b59"/>
            <rect x="0" y="72" width="640" height="34" fill="#1d3f78"/>
            <rect x="0" y="106" width="640" height="30" fill="#255592"/>
            <rect x="0" y="136" width="640" height="22" fill="#2b6b99"/>

            <!-- Estrellas pixeladas parpadeantes -->
            <g class="smw-home-star smw-home-star--1">
                <rect x="44" y="20" width="4" height="4" fill="#fef9c3"/>
                <rect x="40" y="24" width="12" height="4" fill="#f7c948"/>
                <rect x="44" y="28" width="4" height="4" fill="#fef9c3"/>
            </g>
            <g class="smw-home-star smw-home-star--2">
                <rect x="148" y="34" width="4" height="4" fill="#bae6fd"/>
                <rect x="152" y="30" width="4" height="4" fill="#ffffff"/>
                <rect x="156" y="34" width="4" height="4" fill="#bae6fd"/>
                <rect x="152" y="38" width="4" height="4" fill="#bae6fd"/>
            </g>
            <g class="smw-home-star smw-home-star--3">
                <rect x="278" y="16" width="4" height="4" fill="#fde68a"/>
                <rect x="412" y="28" width="4" height="4" fill="#ffffff"/>
                <rect x="594" y="22" width="4" height="4" fill="#fef9c3"/>
                <rect x="590" y="26" width="12" height="4" fill="#f7c948"/>
                <rect x="594" y="30" width="4" height="4" fill="#fef9c3"/>
            </g>
            <rect x="96" y="48" width="4" height="4" fill="#93c5fd" opacity="0.75"/>
            <rect x="220" y="54" width="4" height="4" fill="#fde68a" opacity="0.7"/>
            <rect x="356" y="40" width="4" height="4" fill="#bae6fd" opacity="0.8"/>
            <rect x="470" y="18" width="4" height="4" fill="#fde68a" opacity="0.85"/>

            <!-- Sol dorado 16-bit -->
            <g class="smw-home-sun">
                <rect x="504" y="38" width="44" height="44" fill="#f7c948" opacity="0.2"/>
                <rect x="512" y="42" width="28" height="36" fill="#f59e0b"/>
                <rect x="508" y="46" width="36" height="28" fill="#f59e0b"/>
                <rect x="512" y="46" width="28" height="28" fill="#f7c948"/>
                <rect x="516" y="50" width="20" height="16" fill="#fde68a"/>
                <rect x="520" y="50" width="8" height="8" fill="#fffbeb"/>
            </g>

            <!-- Nubes flotantes pixel-art -->
            <g class="smw-home-cloud">
                <rect x="76" y="64" width="40" height="8" fill="#cbd5e1" opacity="0.88"/>
                <rect x="68" y="72" width="56" height="10" fill="#f8fafc" opacity="0.92"/>
                <rect x="84" y="58" width="22" height="6" fill="#ffffff" opacity="0.95"/>
            </g>
            <g class="smw-home-cloud smw-home-cloud--slow">
                <rect x="424" y="56" width="48" height="8" fill="#cbd5e1" opacity="0.82"/>
                <rect x="414" y="64" width="68" height="10" fill="#f8fafc" opacity="0.88"/>
                <rect x="434" y="50" width="26" height="6" fill="#ffffff" opacity="0.92"/>
            </g>

            <!-- Silueta del Teide y cordillera al fondo -->
            <polygon points="48,154 148,74 172,74 268,154" fill="#1b3058"/>
            <polygon points="148,74 172,74 190,94 132,94" fill="#334d7d"/>
            <polygon points="150,74 170,74 178,84 144,84" fill="#e2e8f0"/>
            <rect x="154" y="74" width="12" height="4" fill="#fffbeb"/>

            <!-- Montañas secundarias -->
            <polygon points="0,154 58,108 118,154" fill="#173852"/>
            <polygon points="214,154 316,104 418,154" fill="#173852"/>
            <polygon points="364,154 454,116 544,154" fill="#1b435e"/>

            <!-- Colinas verdes 16-bit de Tenerife -->
            <rect x="0" y="142" width="124" height="16" fill="#166534"/>
            <rect x="16" y="136" width="88" height="8" fill="#229947"/>
            <rect x="28" y="132" width="52" height="6" fill="#2ea84f"/>

            <rect x="184" y="144" width="196" height="14" fill="#166534"/>
            <rect x="206" y="138" width="152" height="8" fill="#229947"/>
            <rect x="234" y="134" width="96" height="6" fill="#4ade80" opacity="0.7"/>

            <rect x="444" y="140" width="196" height="18" fill="#166534"/>
            <rect x="468" y="134" width="156" height="8" fill="#229947"/>
            <rect x="498" y="130" width="102" height="6" fill="#2ea84f"/>

            <!-- Palmeras pixeladas -->
            <!-- Palmera izquierda -->
            <rect x="64" y="114" width="6" height="20" fill="#92400e"/>
            <rect x="66" y="116" width="2" height="16" fill="#b45309"/>
            <rect x="52" y="108" width="14" height="4" fill="#2ea84f"/>
            <rect x="68" y="108" width="14" height="4" fill="#2ea84f"/>
            <rect x="56" y="104" width="22" height="4" fill="#4ade80"/>
            <rect x="48" y="112" width="8" height="4" fill="#166534"/>
            <rect x="78" y="112" width="8" height="4" fill="#166534"/>

            <!-- Palmera derecha -->
            <rect x="556" y="112" width="6" height="20" fill="#92400e"/>
            <rect x="558" y="114" width="2" height="16" fill="#b45309"/>
            <rect x="544" y="106" width="14" height="4" fill="#2ea84f"/>
            <rect x="560" y="106" width="14" height="4" fill="#2ea84f"/>
            <rect x="548" y="102" width="22" height="4" fill="#4ade80"/>
            <rect x="540" y="110" width="8" height="4" fill="#166534"/>
            <rect x="570" y="110" width="8" height="4" fill="#166534"/>

            <!-- Silueta de resort / torre costera con ventanas encendidas -->
            <rect x="490" y="116" width="28" height="20" fill="#1e293b"/>
            <rect x="492" y="114" width="24" height="4" fill="#3b4b80"/>
            <rect x="496" y="120" width="4" height="4" fill="#f7c948"/>
            <rect x="504" y="120" width="4" height="4" fill="#38bdf8"/>
            <rect x="512" y="120" width="4" height="4" fill="#f7c948"/>
            <rect x="496" y="128" width="4" height="4" fill="#fde68a"/>
            <rect x="512" y="128" width="4" height="4" fill="#38bdf8"/>

            <!-- Arena dorada de la costa -->
            <rect x="0" y="156" width="640" height="6" fill="#d4a34c"/>
            <rect x="36" y="156" width="84" height="4" fill="#f7c948"/>
            <rect x="456" y="156" width="120" height="4" fill="#f7c948"/>

            <!-- Océano Atlántico 16-bit con reflejos -->
            <rect x="0" y="162" width="640" height="28" fill="#0c4a6e"/>
            <rect x="0" y="162" width="640" height="6" fill="#0284c7"/>
            <rect x="24" y="166" width="32" height="3" fill="#38bdf8"/>
            <rect x="148" y="172" width="44" height="3" fill="#38bdf8" opacity="0.8"/>
            <rect x="288" y="166" width="38" height="3" fill="#7dd3fc" opacity="0.75"/>
            <rect x="412" y="176" width="52" height="3" fill="#38bdf8" opacity="0.7"/>
            <rect x="508" y="168" width="36" height="3" fill="#fde68a" opacity="0.9"/>
            <rect x="516" y="176" width="22" height="3" fill="#f7c948" opacity="0.75"/>
        </svg>

        <div class="smw-home-logo-wrap">
            <div class="smw-home-logo-crest">
                <span class="smw-crest-stud smw-crest-stud--tl"></span>
                <span class="smw-crest-stud smw-crest-stud--tr"></span>
                <span class="smw-crest-stud smw-crest-stud--bl"></span>
                <span class="smw-crest-stud smw-crest-stud--br"></span>
                <img src="/assets/images/merengue-cap.svg"
                     alt="Logo de Super Marta World"
                     class="smw-home-logo-img"
                     width="96"
                     height="96">
            </div>
        </div>
    </div>

    <div class="smw-home-hero-body">
        <h1 id="hero-title" class="smw-home-title"><?= Sanitizer::html($appName) ?></h1>

        <?php if (!empty($currentUser) && is_array($currentUser)): ?>
            <p class="smw-home-lead">
                ¡Hola, <strong><?= Sanitizer::html((string) ($currentUser['nickname'] ?? 'Aventurero')) ?></strong>!
                Tu ficha de jugador (<code><?= Sanitizer::html((string) ($currentUser['player_id'] ?? '')) ?></code>) ya está lista para seguir explorando.
            </p>
            <div class="smw-home-cta">
                <a href="/worlds/tenerife" class="smw-btn smw-btn-primary smw-home-btn-lg">▶ Explorar Isla de Tenerife</a>
                <a href="/profile" class="smw-btn smw-btn-secondary smw-home-btn-lg">👤 Ir a mi perfil</a>
                <a href="/friends" class="smw-btn smw-btn-ghost">🤝 Amigos</a>
                <a href="/invitations" class="smw-btn smw-btn-ghost">🎟️ Mis invitaciones</a>
            </div>
        <?php else: ?>
            <p class="smw-home-lead">
                Un universo de aventuras 16-bit, islas por descubrir y minijuegos diseñados para disfrutar
                con calma, privacidad y a tu propio ritmo.
            </p>
            <div class="smw-home-cta">
                <a href="/login" class="smw-btn smw-btn-primary smw-home-btn-lg">▶ Iniciar sesión</a>
                <a href="/register" class="smw-btn smw-btn-secondary smw-home-btn-lg">🎟️ Crear cuenta con invitación</a>
            </div>
            <div class="smw-home-invite-pill" role="status">
                <span class="smw-home-invite-icon" aria-hidden="true">🔑</span>
                <span>
                    <strong>Acceso privado por invitación:</strong> necesita un código de invitación válido y verificación de correo electrónico.
                </span>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="smw-home-showcase" aria-label="Qué te espera en la aventura">
    <article class="smw-home-feature smw-home-feature--map">
        <div class="smw-home-feature-art" aria-hidden="true">
            <svg viewBox="0 0 40 40" width="44" height="44" shape-rendering="crispEdges">
                <rect x="4" y="6" width="32" height="28" fill="#0c4a6e"/>
                <rect x="6" y="8" width="28" height="24" fill="#0284c7"/>
                <polygon points="10,26 18,14 24,14 32,26" fill="#2ea84f"/>
                <polygon points="18,14 24,14 26,18 16,18" fill="#e2e8f0"/>
                <rect x="12" y="26" width="18" height="4" fill="#f7c948"/>
                <rect x="26" y="10" width="4" height="4" fill="#ef4444"/>
                <rect x="26" y="14" width="2" height="6" fill="#f8fafc"/>
            </svg>
        </div>
        <div class="smw-home-feature-copy">
            <h2 class="smw-h2">Mapa de Tenerife</h2>
            <p class="smw-text">
                Recorre etapas 16-bit desde el aeropuerto y la costa hasta las cumbres del Teide.
            </p>
        </div>
    </article>

    <article class="smw-home-feature smw-home-feature--games">
        <div class="smw-home-feature-art" aria-hidden="true">
            <svg viewBox="0 0 40 40" width="44" height="44" shape-rendering="crispEdges">
                <rect x="4" y="12" width="32" height="18" fill="#1e293b"/>
                <rect x="6" y="10" width="28" height="22" fill="#334155"/>
                <rect x="10" y="18" width="8" height="4" fill="#f8fafc"/>
                <rect x="12" y="16" width="4" height="8" fill="#f8fafc"/>
                <rect x="24" y="16" width="4" height="4" fill="#f7c948"/>
                <rect x="28" y="20" width="4" height="4" fill="#ef4444"/>
                <rect x="18" y="24" width="4" height="2" fill="#38bdf8"/>
            </svg>
        </div>
        <div class="smw-home-feature-copy">
            <h2 class="smw-h2">Minijuegos arcade</h2>
            <p class="smw-text">
                Vuelo, pin-pon, snorkel y desafíos originales jugables en móvil, tablet u ordenador.
            </p>
        </div>
    </article>

    <article class="smw-home-feature smw-home-feature--stamps">
        <div class="smw-home-feature-art" aria-hidden="true">
            <svg viewBox="0 0 40 40" width="44" height="44" shape-rendering="crispEdges">
                <rect x="14" y="26" width="4" height="10" fill="#ef4444"/>
                <rect x="22" y="26" width="4" height="10" fill="#dc2626"/>
                <rect x="10" y="8" width="20" height="20" fill="#b48312"/>
                <rect x="12" y="10" width="16" height="16" fill="#f7c948"/>
                <rect x="18" y="12" width="4" height="12" fill="#fffbeb"/>
                <rect x="14" y="16" width="12" height="4" fill="#fffbeb"/>
            </svg>
        </div>
        <div class="smw-home-feature-copy">
            <h2 class="smw-h2">Sellos y progreso</h2>
            <p class="smw-text">
                Consigue insignias en cada parada y guarda tu avance para retomar cuando quieras.
            </p>
        </div>
    </article>
</section>

<section class="smw-grid smw-home-principles" aria-label="Principios de Super Marta World">
    <article class="smw-card smw-home-principle smw-home-principle--pace">
        <div class="smw-home-principle-head">
            <span class="smw-home-icon-badge" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="24" height="24" shape-rendering="crispEdges">
                    <rect x="6" y="3" width="12" height="2" fill="#f7c948"/>
                    <rect x="6" y="19" width="12" height="2" fill="#f7c948"/>
                    <rect x="8" y="5" width="8" height="4" fill="#fde68a"/>
                    <rect x="10" y="9" width="4" height="6" fill="#38bdf8"/>
                    <rect x="8" y="15" width="8" height="4" fill="#f7c948"/>
                </svg>
            </span>
            <h2 class="smw-h2">Juego a tu ritmo</h2>
        </div>
        <p class="smw-text">
            Una aventura pensada para disfrutar sin prisas, sin penalizaciones por desconectarte,
            sin rankings de presión ni chats abiertos.
        </p>
    </article>

    <article class="smw-card smw-home-principle smw-home-principle--privacy">
        <div class="smw-home-principle-head">
            <span class="smw-home-icon-badge" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="24" height="24" shape-rendering="crispEdges">
                    <rect x="6" y="4" width="12" height="10" fill="#38bdf8"/>
                    <rect x="8" y="14" width="8" height="4" fill="#38bdf8"/>
                    <rect x="10" y="18" width="4" height="2" fill="#38bdf8"/>
                    <rect x="8" y="6" width="8" height="8" fill="#171e38"/>
                    <rect x="10" y="9" width="4" height="4" fill="#f7c948"/>
                </svg>
            </span>
            <h2 class="smw-h2">Privacidad por defecto</h2>
        </div>
        <p class="smw-text">
            Búsqueda de jugadores únicamente por ID público, perfiles públicos mínimos, sin correo visible,
            sin mensajes privados y control total de bloqueos.
        </p>
    </article>

    <article class="smw-card smw-home-principle smw-home-principle--friends">
        <div class="smw-home-principle-head">
            <span class="smw-home-icon-badge" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="24" height="24" shape-rendering="crispEdges">
                    <rect x="5" y="7" width="6" height="6" fill="#4ade80"/>
                    <rect x="13" y="7" width="6" height="6" fill="#f7c948"/>
                    <rect x="7" y="13" width="10" height="4" fill="#ef4444"/>
                    <rect x="9" y="17" width="6" height="2" fill="#ef4444"/>
                    <rect x="11" y="19" width="2" height="2" fill="#ef4444"/>
                </svg>
            </span>
            <h2 class="smw-h2">Amistades voluntarias</h2>
        </div>
        <p class="smw-text">
            Las invitaciones permiten unirse al universo sin crear vínculos automáticos. Todas las solicitudes
            pueden aceptarse, rechazarse o ignorarse libremente.
        </p>
    </article>
</section>
