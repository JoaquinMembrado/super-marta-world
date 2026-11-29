<?php
declare(strict_types=1);

use SMW\Security\Sanitizer;

/** @var string $appName */
/** @var array<string, mixed>|null $currentUser */
?>
<section class="smw-card smw-home-hero" aria-labelledby="hero-title">
    <div class="smw-home-stage" aria-hidden="true">
        <svg class="smw-home-panorama" viewBox="0 0 800 180" preserveAspectRatio="xMidYMax slice" shape-rendering="crispEdges">
            <!-- Cielo en bandas 16-bit -->
            <rect x="0" y="0" width="800" height="32" fill="#0d1b3e"/>
            <rect x="0" y="32" width="800" height="34" fill="#152b59"/>
            <rect x="0" y="66" width="800" height="34" fill="#1d3f78"/>
            <rect x="0" y="100" width="800" height="30" fill="#255592"/>
            <rect x="0" y="130" width="800" height="20" fill="#2b6b99"/>

            <!-- Estrellas pixeladas parpadeantes (visibles en escritorio y móvil) -->
            <g class="smw-home-star smw-home-star--1">
                <rect x="64" y="16" width="4" height="4" fill="#fef9c3"/>
                <rect x="60" y="20" width="12" height="4" fill="#f7c948"/>
                <rect x="64" y="24" width="4" height="4" fill="#fef9c3"/>
                <rect x="252" y="14" width="4" height="4" fill="#fef9c3"/>
                <rect x="248" y="18" width="12" height="4" fill="#f7c948"/>
                <rect x="252" y="22" width="4" height="4" fill="#fef9c3"/>
            </g>
            <g class="smw-home-star smw-home-star--2">
                <rect x="394" y="20" width="4" height="4" fill="#bae6fd"/>
                <rect x="398" y="16" width="4" height="4" fill="#ffffff"/>
                <rect x="402" y="20" width="4" height="4" fill="#bae6fd"/>
                <rect x="398" y="24" width="4" height="4" fill="#bae6fd"/>
                <rect x="648" y="24" width="4" height="4" fill="#bae6fd"/>
                <rect x="652" y="20" width="4" height="4" fill="#ffffff"/>
                <rect x="656" y="24" width="4" height="4" fill="#bae6fd"/>
            </g>
            <g class="smw-home-star smw-home-star--3">
                <rect x="172" y="34" width="4" height="4" fill="#fde68a"/>
                <rect x="332" y="36" width="4" height="4" fill="#ffffff"/>
                <rect x="458" y="14" width="4" height="4" fill="#fde68a"/>
                <rect x="738" y="18" width="4" height="4" fill="#fef9c3"/>
                <rect x="734" y="22" width="12" height="4" fill="#f7c948"/>
                <rect x="738" y="26" width="4" height="4" fill="#fef9c3"/>
            </g>
            <rect x="120" y="42" width="4" height="4" fill="#93c5fd" opacity="0.78"/>
            <rect x="292" y="44" width="4" height="4" fill="#fde68a" opacity="0.72"/>
            <rect x="486" y="34" width="4" height="4" fill="#bae6fd" opacity="0.8"/>
            <rect x="598" y="18" width="4" height="4" fill="#fde68a" opacity="0.85"/>
            <rect x="698" y="40" width="4" height="4" fill="#93c5fd" opacity="0.75"/>

            <!-- Sol dorado 16-bit -->
            <g class="smw-home-sun">
                <rect x="514" y="24" width="44" height="44" fill="#f7c948" opacity="0.22"/>
                <rect x="522" y="28" width="28" height="36" fill="#f59e0b"/>
                <rect x="518" y="32" width="36" height="28" fill="#f59e0b"/>
                <rect x="522" y="32" width="28" height="28" fill="#f7c948"/>
                <rect x="526" y="36" width="20" height="16" fill="#fde68a"/>
                <rect x="530" y="36" width="8" height="8" fill="#fffbeb"/>
            </g>

            <!-- Nubes flotantes pixel-art -->
            <g class="smw-home-cloud">
                <rect x="96" y="54" width="44" height="8" fill="#cbd5e1" opacity="0.86"/>
                <rect x="86" y="62" width="64" height="10" fill="#f8fafc" opacity="0.9"/>
                <rect x="106" y="48" width="24" height="6" fill="#ffffff" opacity="0.94"/>
            </g>
            <g class="smw-home-cloud smw-home-cloud--slow">
                <rect x="358" y="46" width="48" height="8" fill="#cbd5e1" opacity="0.8"/>
                <rect x="348" y="54" width="68" height="10" fill="#f8fafc" opacity="0.86"/>
                <rect x="368" y="40" width="26" height="6" fill="#ffffff" opacity="0.9"/>
            </g>
            <g class="smw-home-cloud">
                <rect x="618" y="52" width="44" height="8" fill="#cbd5e1" opacity="0.82"/>
                <rect x="608" y="60" width="64" height="10" fill="#f8fafc" opacity="0.88"/>
                <rect x="628" y="46" width="24" height="6" fill="#ffffff" opacity="0.92"/>
            </g>

            <!-- Silueta del Teide y cordillera al fondo -->
            <polygon points="184,146 286,62 312,62 414,146" fill="#1b3058"/>
            <polygon points="286,62 312,62 332,82 268,82" fill="#334d7d"/>
            <polygon points="288,62 310,62 320,73 280,73" fill="#e2e8f0"/>
            <rect x="293" y="62" width="12" height="4" fill="#fffbeb"/>

            <!-- Montañas secundarias -->
            <polygon points="0,146 88,96 184,146" fill="#173852"/>
            <polygon points="364,146 468,94 574,146" fill="#173852"/>
            <polygon points="520,146 626,102 742,146" fill="#1b435e"/>
            <polygon points="690,146 764,112 800,136 800,146" fill="#173852"/>

            <!-- Colinas verdes 16-bit de Tenerife -->
            <rect x="0" y="134" width="186" height="16" fill="#166534"/>
            <rect x="18" y="128" width="142" height="8" fill="#229947"/>
            <rect x="40" y="124" width="88" height="6" fill="#2ea84f"/>

            <rect x="218" y="136" width="224" height="14" fill="#166534"/>
            <rect x="244" y="130" width="172" height="8" fill="#229947"/>
            <rect x="278" y="126" width="104" height="6" fill="#4ade80" opacity="0.72"/>

            <rect x="492" y="132" width="308" height="18" fill="#166534"/>
            <rect x="520" y="126" width="256" height="8" fill="#229947"/>
            <rect x="556" y="122" width="174" height="6" fill="#2ea84f"/>

            <!-- Faro / mirador pixelado a la izquierda (escritorio) -->
            <rect x="128" y="106" width="12" height="22" fill="#e2e8f0"/>
            <rect x="128" y="112" width="12" height="4" fill="#ef4444"/>
            <rect x="128" y="120" width="12" height="4" fill="#ef4444"/>
            <rect x="126" y="102" width="16" height="4" fill="#3b4b80"/>
            <rect x="130" y="96" width="8" height="6" fill="#f7c948"/>

            <!-- Palmera exterior izquierda (escritorio) -->
            <rect x="64" y="104" width="6" height="22" fill="#92400e"/>
            <rect x="66" y="106" width="2" height="18" fill="#b45309"/>
            <rect x="52" y="98" width="14" height="4" fill="#2ea84f"/>
            <rect x="68" y="98" width="14" height="4" fill="#2ea84f"/>
            <rect x="56" y="94" width="22" height="4" fill="#4ade80"/>
            <rect x="48" y="102" width="8" height="4" fill="#166534"/>
            <rect x="78" y="102" width="8" height="4" fill="#166534"/>

            <!-- Palmera interior izquierda (escritorio y móvil) -->
            <rect x="242" y="110" width="6" height="20" fill="#92400e"/>
            <rect x="244" y="112" width="2" height="16" fill="#b45309"/>
            <rect x="230" y="104" width="14" height="4" fill="#2ea84f"/>
            <rect x="246" y="104" width="14" height="4" fill="#2ea84f"/>
            <rect x="234" y="100" width="22" height="4" fill="#4ade80"/>
            <rect x="226" y="108" width="8" height="4" fill="#166534"/>
            <rect x="256" y="108" width="8" height="4" fill="#166534"/>

            <!-- Palmera interior derecha (escritorio y móvil) -->
            <rect x="548" y="106" width="6" height="20" fill="#92400e"/>
            <rect x="550" y="108" width="2" height="16" fill="#b45309"/>
            <rect x="536" y="100" width="14" height="4" fill="#2ea84f"/>
            <rect x="552" y="100" width="14" height="4" fill="#2ea84f"/>
            <rect x="540" y="96" width="22" height="4" fill="#4ade80"/>
            <rect x="532" y="104" width="8" height="4" fill="#166534"/>
            <rect x="562" y="104" width="8" height="4" fill="#166534"/>

            <!-- Silueta de resort costero con ventanas iluminadas -->
            <rect x="634" y="104" width="32" height="22" fill="#1e293b"/>
            <rect x="636" y="100" width="28" height="4" fill="#3b4b80"/>
            <rect x="640" y="108" width="4" height="4" fill="#f7c948"/>
            <rect x="648" y="108" width="4" height="4" fill="#38bdf8"/>
            <rect x="656" y="108" width="4" height="4" fill="#f7c948"/>
            <rect x="640" y="116" width="4" height="4" fill="#fde68a"/>
            <rect x="648" y="116" width="4" height="4" fill="#f7c948"/>
            <rect x="656" y="116" width="4" height="4" fill="#38bdf8"/>

            <!-- Palmera exterior derecha (escritorio) -->
            <rect x="720" y="104" width="6" height="22" fill="#92400e"/>
            <rect x="722" y="106" width="2" height="18" fill="#b45309"/>
            <rect x="708" y="98" width="14" height="4" fill="#2ea84f"/>
            <rect x="724" y="98" width="14" height="4" fill="#2ea84f"/>
            <rect x="712" y="94" width="22" height="4" fill="#4ade80"/>
            <rect x="704" y="102" width="8" height="4" fill="#166534"/>
            <rect x="734" y="102" width="8" height="4" fill="#166534"/>

            <!-- Arena dorada de la costa -->
            <rect x="0" y="148" width="800" height="6" fill="#d4a34c"/>
            <rect x="44" y="148" width="110" height="4" fill="#f7c948"/>
            <rect x="520" y="148" width="150" height="4" fill="#f7c948"/>

            <!-- Océano Atlántico 16-bit con reflejos -->
            <rect x="0" y="154" width="800" height="26" fill="#0c4a6e"/>
            <rect x="0" y="154" width="800" height="6" fill="#0284c7"/>
            <rect x="34" y="158" width="38" height="3" fill="#38bdf8"/>
            <rect x="184" y="164" width="48" height="3" fill="#38bdf8" opacity="0.8"/>
            <rect x="312" y="158" width="44" height="3" fill="#7dd3fc" opacity="0.75"/>
            <rect x="518" y="160" width="36" height="3" fill="#fde68a" opacity="0.92"/>
            <rect x="526" y="168" width="22" height="3" fill="#f7c948" opacity="0.78"/>
            <rect x="652" y="164" width="52" height="3" fill="#38bdf8" opacity="0.75"/>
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
            </div>
            <a href="/register" class="smw-home-register-card">
                <span class="smw-home-register-icon" aria-hidden="true">
                    <svg viewBox="0 0 28 28" width="28" height="28" shape-rendering="crispEdges">
                        <rect x="2" y="7" width="24" height="14" fill="#0284c7"/>
                        <rect x="4" y="9" width="20" height="10" fill="#38bdf8"/>
                        <rect x="2" y="12" width="3" height="4" fill="#0b0f1f"/>
                        <rect x="23" y="12" width="3" height="4" fill="#0b0f1f"/>
                        <rect x="10" y="9" width="2" height="2" fill="#0b0f1f"/>
                        <rect x="10" y="13" width="2" height="2" fill="#0b0f1f"/>
                        <rect x="10" y="17" width="2" height="2" fill="#0b0f1f"/>
                        <rect x="15" y="12" width="6" height="4" fill="#f7c948"/>
                        <rect x="17" y="11" width="2" height="6" fill="#fffbeb"/>
                    </svg>
                </span>
                <span class="smw-home-register-copy">
                    <strong>Tengo un código de invitación y quiero registrarme</strong>
                    <small>Acceso privado con código válido y verificación por correo electrónico</small>
                </span>
                <span class="smw-home-register-arrow" aria-hidden="true">→</span>
            </a>
            <button type="button"
                    id="smw-pwa-install-btn"
                    class="smw-nav-link smw-install-btn smw-home-install-btn"
                    aria-controls="smw-ios-install-panel"
                    aria-expanded="false"
                    data-pwa-install-btn
                    hidden>
                📲 Instalar app
            </button>
            <div id="smw-ios-install-panel" class="smw-ios-install-panel smw-home-ios-panel" role="region" aria-label="Cómo instalar en iPhone o iPad" hidden>
                <div class="smw-ios-install-copy">
                    <strong>📲 Instalar Super Marta World en tu pantalla de inicio</strong>
                    <p>1. Pulsa el botón <strong>Compartir</strong> en Safari · 2. Toca <strong>«Añadir a pantalla de inicio»</strong>.</p>
                </div>
                <div class="smw-ios-install-actions">
                    <button type="button" id="smw-ios-install-close" class="smw-btn smw-btn-secondary smw-btn-sm">Entendido</button>
                    <button type="button" id="smw-ios-install-dismiss" class="smw-btn smw-btn-ghost smw-btn-sm">Ahora no</button>
                </div>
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
