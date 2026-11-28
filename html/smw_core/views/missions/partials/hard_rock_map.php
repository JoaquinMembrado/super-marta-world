<?php
declare(strict_types=1);
/**
 * Plano interactivo 16-bit del Hotel Hard Rock (Adeje) — Selector visual de fases.
 * Requerido desde views/missions/play.php cuando $selectedPhase === null.
 *
 * @var array<string, mixed> $world
 * @var array<string, mixed> $mission
 * @var array<int, array<string, mixed>> $phases
 * @var array<int, array<string, mixed>> $rewards
 * @var string $worldUrl
 * @var string $worldName
 * @var string $missionUrl
 * @var string $playBaseUrl
 * @var int $totalPhases
 * @var int $completedPhases
 * @var int $progressPercent
 * @var bool $isRepeatable
 * @var callable $e
 * @var callable $stateLabel
 * @var callable $statePillClass
 * @var callable $phaseBadgeIcon
 */

// Indexar fases por phase_code para enlazarlas con sus nodos del plano SVG
$phasesByCode = [];
foreach ($phases as $idx => $ph) {
    $code = strtolower((string) ($ph['phase_code'] ?? ''));
    if ($code !== '') {
        $phasesByCode[$code] = array_merge($ph, ['_index' => $idx]);
    }
}

$pingPongPhase = $phasesByCode['ping-pong'] ?? ($phases[0] ?? null);
$snorkelPhase = $phasesByCode['snorkel'] ?? ($phases[1] ?? null);

// Coordenadas separadas y limpias en viewBox 1000x620 para facilitar ajustes futuros
$mapNodesConfig = [
    'ping-pong' => [
        'phase' => $pingPongPhase,
        'cx' => 474,
        'cy' => 294,
        'icon' => '🏓',
        'short_title' => 'Pin-Pon · Terraza',
        'cta_short' => 'Pin-Pon',
        'zone_hint' => 'Terraza recreativa central',
    ],
    'snorkel' => [
        'phase' => $snorkelPhase,
        'cx' => 842,
        'cy' => 342,
        'icon' => '🤿',
        'short_title' => 'Snorkel · Laguna',
        'cta_short' => 'Snorkel',
        'zone_hint' => 'Calita Atlántica y muelle',
    ],
];

// Elegir en qué nodo mostrar el gorro con merengue flotante (en todos los pendientes, o ninguno si ambos completados)
$nodeFillColor = static fn (string $state): string => match ($state) {
    'completed' => '#22c55e',
    'in_progress' => '#38bdf8',
    'available' => '#f7c948',
    default => '#475569',
};

$nodeStrokeColor = static fn (string $state): string => match ($state) {
    'completed' => '#14532d',
    'in_progress' => '#0c4a6e',
    'available' => '#713f12',
    default => '#1e293b',
};

// Puntos de interés decorativos (micro-interacciones sin estorbar a los dos juegos)
$resortPois = [
    [
        'id' => 'stage',
        'cx' => 836,
        'cy' => 126,
        'icon' => '🎸',
        'title' => 'Escenario Rock del Lago',
        'message' => '¡Noches de música 16-bit bajo las estrellas! Aquí suena la banda sonora del resort junto a la gran piscina laguna.',
    ],
    [
        'id' => 'nirvana',
        'cx' => 360,
        'cy' => 246,
        'icon' => '🌴',
        'title' => 'Azotea Torre Nirvana',
        'message' => 'Desde la piscina panorámica de la azotea se ve toda Costa Adeje, el Atlántico y la silueta del Teide.',
    ],
    [
        'id' => 'oasis',
        'cx' => 718,
        'cy' => 210,
        'icon' => '⭐',
        'title' => 'Torre Oasis · Campamento Base',
        'message' => 'Tu cuartel general en Tenerife: al conseguir los fragmentos de Pin-Pon y Snorkel abrirás las 6 excursiones de la isla.',
    ],
    [
        'id' => 'bridge',
        'cx' => 606,
        'cy' => 446,
        'icon' => '🌉',
        'title' => 'Puente y Muelle de la Piscina',
        'message' => 'Un puente de madera sobre el agua turquesa que conecta los jardines centrales con el camino hacia la calita de snorkel.',
    ],
];

// Palabras auxiliares para renderizar palmeras pixel-art reutilizables en el SVG
$palms = [
    [76, 404, 0.92], [116, 368, 0.88], [154, 294, 0.90], [202, 260, 0.96],
    [232, 224, 0.94], [274, 206, 0.90], [344, 204, 0.92], [244, 344, 0.95],
    [274, 418, 0.92], [392, 434, 0.94], [464, 378, 0.86], [516, 362, 0.90],
    [540, 232, 0.88], [648, 354, 0.86], [708, 108, 0.90], [744, 102, 0.88],
    [884, 148, 0.92], [906, 166, 0.86], [798, 306, 0.88], [740, 392, 0.90],
];

// Sombrillas de colores (x, y, colorPrincipal)
$umbrellas = [
    [252, 240, '#ef4444'], [288, 222, '#a855f7'], [316, 224, '#facc15'],
    [682, 134, '#ef4444'], [704, 126, '#facc15'], [664, 168, '#38bdf8'],
    [880, 180, '#ef4444'], [898, 212, '#facc15'], [914, 268, '#38bdf8'],
    [930, 294, '#ec4899'], [918, 324, '#38bdf8'], [782, 396, '#ef4444'],
    [806, 388, '#38bdf8'], [828, 396, '#facc15'], [554, 376, '#ef4444'],
    [458, 444, '#ef4444'], [514, 474, '#f97316'],
];
?>
<section id="smw-hardrock-stage" class="smw-card smw-hr-stage" aria-labelledby="smw-hr-title">
    <div class="smw-row-between smw-hr-topbar">
        <div class="smw-actions">
            <a href="<?= $e($worldUrl) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">← Mapa de <?= $e($worldName) ?></a>
            <a href="<?= $e($missionUrl) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">Ficha</a>
        </div>
        <div class="smw-hr-topbar-right">
            <?php if (!empty($mission['code']) || !empty($mission['zone_label'])): ?>
                <span class="smw-mission-code">
                    <?= $e($mission['code'] ?? '') ?><?= (!empty($mission['code']) && !empty($mission['zone_label'])) ? ' · ' : '' ?><?= $e($mission['zone_label'] ?? '') ?>
                </span>
            <?php endif; ?>
            <button type="button"
                    id="smw-hr-fullscreen-btn"
                    class="smw-btn smw-btn-ghost smw-btn-sm smw-hr-fullscreen-btn"
                    aria-pressed="false"
                    aria-label="Activar pantalla completa del plano"
                    title="Pantalla completa">
                ⛶ Pantalla completa
            </button>
        </div>
    </div>

    <header class="smw-hr-header">
        <div class="smw-hr-header-copy">
            <p class="smw-kicker">Plano interactivo 16-bit · Elige tu reto en cualquier orden</p>
            <h1 id="smw-hr-title" class="smw-title smw-title--small"><?= $e($mission['name'] ?? 'Hotel Hard Rock (Adeje)') ?></h1>
            <?php if (!empty($mission['short_description'])): ?>
                <p class="smw-text"><?= $e($mission['short_description']) ?></p>
            <?php endif; ?>
        </div>

        <div class="smw-hr-progress-box" role="region" aria-label="Progreso de la misión Hotel Hard Rock">
            <div class="smw-phase-selector-progress-top">
                <strong class="smw-phase-selector-progress-label">
                    <?php if ($totalPhases > 0 && $completedPhases >= $totalPhases): ?>
                        ¡<?= $completedPhases ?>/<?= $totalPhases ?> retos superados!
                    <?php else: ?>
                        <?= $completedPhases ?>/<?= $totalPhases ?> retos del resort
                    <?php endif; ?>
                </strong>
                <span class="smw-phase-selector-progress-pct"><?= $progressPercent ?>%</span>
            </div>
            <div class="smw-progress-track"
                 role="progressbar"
                 aria-label="Fases completadas de <?= $e($mission['name'] ?? '') ?>"
                 aria-valuenow="<?= $progressPercent ?>"
                 aria-valuemin="0"
                 aria-valuemax="100">
                <div class="smw-progress-fill" style="width: <?= $progressPercent ?>%;"></div>
            </div>
            <?php if ($rewards !== []): ?>
                <div class="smw-phase-selector-rewards">
                    <?php foreach ($rewards as $rew): ?>
                        <?php $obtained = !empty($rew['obtained']); ?>
                        <span class="smw-pill <?= $obtained ? 'smw-pill-ok' : 'smw-pill-available' ?>">
                            <?= $obtained ? '🏅 ' : '🔒 ' ?><?= $e($rew['title'] ?? '') ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <!-- Plano interactivo SVG 16-bit inspirado en referencias/hotel-hard-rock-plano.jpg (arte 100% original SMW) -->
    <div id="smw-hr-map-frame" class="smw-hr-map-frame">
        <button type="button"
                id="smw-hr-fullscreen-exit-btn"
                class="smw-btn smw-btn-secondary smw-btn-sm smw-hr-fullscreen-exit-btn"
                hidden
                aria-label="Salir de pantalla completa del plano">
            ✕ Salir pantalla completa
        </button>
        <svg id="smw-hr-svg"
             class="smw-hr-svg"
             viewBox="0 0 1000 620"
             preserveAspectRatio="xMidYMid meet"
             role="img"
             aria-labelledby="smw-hr-svg-title smw-hr-svg-desc">
            <title id="smw-hr-svg-title">Plano interactivo 16-bit del Hotel Hard Rock (Adeje)</title>
            <desc id="smw-hr-svg-desc">Mapa isométrico estilo 16 bits del resort con dos retos jugables: Pin-Pon en la terraza central y Snorkel en la calita atlántica, además de 4 puntos de interés interactivos.</desc>

            <defs>
                <!-- Cielo soleado de Costa Adeje -->
                <linearGradient id="hrSkyGrad" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#38a6f7"/>
                    <stop offset="56%" stop-color="#6cc7ff"/>
                    <stop offset="100%" stop-color="#b9e6ff"/>
                </linearGradient>

                <!-- Tramado retro (dithering) en la banda del horizonte -->
                <pattern id="hrSkyDither" width="8" height="8" patternUnits="userSpaceOnUse">
                    <rect x="0" y="0" width="4" height="4" fill="#ffffff" fill-opacity="0.22"/>
                    <rect x="4" y="4" width="4" height="4" fill="#ffffff" fill-opacity="0.22"/>
                </pattern>

                <!-- Océano Atlántico profundo -->
                <linearGradient id="hrOceanGrad" x1="0" y1="0" x2="0.4" y2="1">
                    <stop offset="0%" stop-color="#1769cc"/>
                    <stop offset="55%" stop-color="#1155b3"/>
                    <stop offset="100%" stop-color="#0b3e8a"/>
                </linearGradient>

                <!-- Destellos de agua pixelada -->
                <pattern id="hrOceanWaves" width="44" height="24" patternUnits="userSpaceOnUse">
                    <rect x="4" y="6" width="12" height="3" fill="#60b5ff" fill-opacity="0.25"/>
                    <rect x="24" y="16" width="14" height="3" fill="#93d5ff" fill-opacity="0.22"/>
                </pattern>

                <!-- Terreno esmeralda de la isla-resort -->
                <linearGradient id="hrGrassGrad" x1="0.1" y1="0" x2="0.85" y2="1">
                    <stop offset="0%" stop-color="#48c754"/>
                    <stop offset="55%" stop-color="#32a844"/>
                    <stop offset="100%" stop-color="#278c38"/>
                </linearGradient>

                <!-- Agua turquesa de piscinas -->
                <linearGradient id="hrPoolGrad" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0%" stop-color="#38e2ff"/>
                    <stop offset="55%" stop-color="#18bee8"/>
                    <stop offset="100%" stop-color="#0d97c4"/>
                </linearGradient>

                <!-- Madera cálida del cartel de bienvenida -->
                <linearGradient id="hrWoodGrad" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#d49557"/>
                    <stop offset="100%" stop-color="#ad6b33"/>
                </linearGradient>

                <!-- Sombra retro para nodos -->
                <filter id="hrNodeShadow" x="-30%" y="-30%" width="160%" height="160%">
                    <feDropShadow dx="0" dy="4" stdDeviation="2" flood-color="#091124" flood-opacity="0.72"/>
                </filter>

                <!-- Símbolo reutilizable: palmera pixel-art 16-bit -->
                <g id="hrPalmTree">
                    <ellipse cx="0" cy="4" rx="11" ry="4" fill="#133d1f" opacity="0.45"/>
                    <path d="M -2,3 Q 0,-12 3,-24 L 6,-24 Q 4,-12 3,3 Z" fill="#8b5a2b" stroke="#241509" stroke-width="1.6"/>
                    <rect x="-1" y="-12" width="5" height="2" fill="#6b421f"/>
                    <rect x="0" y="-19" width="5" height="2" fill="#6b421f"/>
                    <!-- Copa frondosa -->
                    <path d="M 4,-24 Q -10,-32 -18,-22 Q -7,-22 4,-22 Z" fill="#1f8c3a" stroke="#0d2e17" stroke-width="1.4"/>
                    <path d="M 4,-24 Q -6,-38 3,-40 Q 6,-31 4,-24 Z" fill="#32b84c" stroke="#0d2e17" stroke-width="1.4"/>
                    <path d="M 4,-24 Q 18,-34 24,-22 Q 13,-22 4,-22 Z" fill="#29a643" stroke="#0d2e17" stroke-width="1.4"/>
                    <path d="M 4,-23 Q 16,-24 20,-13 Q 11,-17 4,-21 Z" fill="#187530" stroke="#0d2e17" stroke-width="1.4"/>
                    <path d="M 4,-23 Q -12,-23 -15,-12 Q -5,-17 4,-21 Z" fill="#187530" stroke="#0d2e17" stroke-width="1.4"/>
                    <circle cx="2" cy="-22" r="2.2" fill="#7c471f"/>
                    <circle cx="6" cy="-21" r="2.2" fill="#613514"/>
                </g>

                <!-- Símbolo reutilizable: cabaña tiki de madera -->
                <g id="hrTikiHut">
                    <polygon points="-20,6 0,15 20,6 20,-8 0,1 -20,-8" fill="#8c5429" stroke="#241509" stroke-width="2"/>
                    <polygon points="0,15 20,6 20,-8 0,1" fill="#6b3e1c" stroke="#241509" stroke-width="1.6"/>
                    <!-- Puerta/barra -->
                    <rect x="-10" y="-1" width="8" height="9" fill="#2d190b"/>
                    <!-- Techo de paja isométrico -->
                    <polygon points="-24,-7 0,-23 24,-7 0,5" fill="#d9923b" stroke="#241509" stroke-width="2" stroke-linejoin="round"/>
                    <polygon points="0,-23 24,-7 0,5" fill="#b87324" stroke="#241509" stroke-width="1.6" stroke-linejoin="round"/>
                    <line x1="-12" y1="-11" x2="0" y2="-4" stroke="#f6c76d" stroke-width="1.5"/>
                    <line x1="-5" y1="-16" x2="6" y2="-9" stroke="#f6c76d" stroke-width="1.5"/>
                </g>
            </defs>

            <!-- 1. CIELO Y HORIZONTE TRAMADO -->
            <rect x="0" y="0" width="1000" height="146" fill="url(#hrSkyGrad)"/>
            <rect x="0" y="72" width="1000" height="74" fill="url(#hrSkyDither)"/>
            <rect x="0" y="142" width="1000" height="4" fill="#d8f2ff" opacity="0.85"/>

            <!-- Nubes pixel-art esponjosas -->
            <g class="smw-hr-cloud" fill="#ffffff" stroke="#5aa5db" stroke-width="2">
                <path d="M 326,56 h 52 a 8,8 0 0 0 0,-14 h -6 a 12,12 0 0 0 -22,-8 a 11,11 0 0 0 -20,8 h -4 a 7,7 0 0 0 0,14 z"/>
            </g>
            <g class="smw-hr-cloud smw-hr-cloud--slow" fill="#ffffff" stroke="#5aa5db" stroke-width="2">
                <path d="M 552,58 h 44 a 7,7 0 0 0 0,-12 h -4 a 11,11 0 0 0 -20,-8 a 9,9 0 0 0 -17,8 h -3 a 6,6 0 0 0 0,12 z"/>
            </g>
            <g class="smw-hr-cloud" fill="#ffffff" stroke="#5aa5db" stroke-width="1.8" opacity="0.92">
                <path d="M 678,38 h 30 a 5,5 0 0 0 0,-9 h -3 a 8,8 0 0 0 -14,-5 a 7,7 0 0 0 -11,5 h -2 a 5,5 0 0 0 0,9 z"/>
            </g>

            <!-- Sol pixel-art sonriente en esquina superior derecha -->
            <g class="smw-hr-sun" transform="translate(924, 48)">
                <g fill="#fde047" stroke="#b45309" stroke-width="2">
                    <polygon points="0,-34 5,-24 -5,-24"/>
                    <polygon points="0,34 5,24 -5,24"/>
                    <polygon points="-34,0 -24,5 -24,-5"/>
                    <polygon points="34,0 24,5 24,-5"/>
                    <polygon points="-24,-24 -14,-20 -20,-14"/>
                    <polygon points="24,-24 20,-14 14,-20"/>
                    <polygon points="-24,24 -20,14 -14,20"/>
                    <polygon points="24,24 14,20 20,14"/>
                </g>
                <circle cx="0" cy="0" r="22" fill="#facc15" stroke="#b45309" stroke-width="2.5"/>
                <circle cx="-4" cy="-5" r="14" fill="#fef08a" opacity="0.55"/>
                <!-- Carita sonriente 16-bit -->
                <rect x="-8" y="-6" width="4" height="5" rx="1" fill="#451a03"/>
                <rect x="4" y="-6" width="4" height="5" rx="1" fill="#451a03"/>
                <rect x="-12" y="1" width="4" height="2.5" rx="1" fill="#f97316" opacity="0.7"/>
                <rect x="8" y="1" width="4" height="2.5" rx="1" fill="#f97316" opacity="0.7"/>
                <path d="M -8,4 Q 0,12 8,4" fill="none" stroke="#451a03" stroke-width="2.6" stroke-linecap="round"/>
            </g>
            <!-- Nubecita acariciando el sol -->
            <g class="smw-hr-cloud smw-hr-cloud--slow" fill="#ffffff" stroke="#5aa5db" stroke-width="2">
                <path d="M 928,78 h 48 a 7,7 0 0 0 0,-12 h -4 a 11,11 0 0 0 -20,-8 a 9,9 0 0 0 -18,8 h -6 a 6,6 0 0 0 0,12 z"/>
            </g>

            <!-- Placa superior izquierda 100% original Super Marta World -->
            <g transform="translate(20, 16)">
                <rect x="0" y="0" width="248" height="54" rx="10" fill="#11162b" fill-opacity="0.92" stroke="#f7c948" stroke-width="3"/>
                <image href="/assets/images/merengue-cap.svg" x="10" y="9" width="36" height="36"/>
                <text x="54" y="25" fill="#f7c948" font-family="Courier New, monospace" font-size="13.5" font-weight="700">SUPER MARTA WORLD</text>
                <text x="54" y="43" fill="#bae6fd" font-family="Courier New, monospace" font-size="10.5" font-weight="700">COSTA ADEJE · RESORT MAP</text>
            </g>

            <!-- 2. OCÉANO ATLÁNTICO Y OLAS PIXELADAS -->
            <rect x="0" y="146" width="1000" height="474" fill="url(#hrOceanGrad)"/>
            <rect x="0" y="146" width="1000" height="474" fill="url(#hrOceanWaves)" class="smw-hr-wave"/>

            <!-- Destellos decorativos en el mar (estilo 16-bit) -->
            <g fill="#7dd3fc" opacity="0.45" class="smw-hr-wave">
                <rect x="520" y="546" width="24" height="5" rx="2"/>
                <rect x="560" y="534" width="34" height="5" rx="2"/>
                <rect x="615" y="520" width="28" height="5" rx="2"/>
                <rect x="670" y="502" width="38" height="5" rx="2"/>
                <rect x="742" y="482" width="32" height="5" rx="2"/>
                <rect x="815" y="460" width="40" height="5" rx="2"/>
                <rect x="880" y="438" width="26" height="5" rx="2"/>
                <rect x="588" y="566" width="44" height="5" rx="2"/>
                <rect x="662" y="550" width="32" height="5" rx="2"/>
                <rect x="735" y="532" width="46" height="5" rx="2"/>
                <rect x="812" y="512" width="30" height="5" rx="2"/>
                <rect x="875" y="492" width="36" height="5" rx="2"/>
            </g>

            <!-- Espuma costera alrededor de la isla -->
            <path d="M 16,466 L 352,600 L 892,422 Q 964,385 972,300 Q 968,200 916,138 L 760,78 L 604,132 L 580,192 L 424,252 L 326,184 L 222,202 L 128,312 L 30,418 Z"
                  fill="#56ccf2" opacity="0.34"/>

            <!-- 3. CALITA DE ARENA / PLAYA ATLÁNTICA (EXTREMO DERECHO) -->
            <path d="M 902,216 Q 974,244 978,302 Q 976,348 920,378 L 882,354 L 892,232 Z"
                  fill="#f7d57c" stroke="#c99b3c" stroke-width="3"/>
            <path d="M 946,238 Q 972,272 968,314 Q 962,340 932,360" fill="none" stroke="#fff3c4" stroke-width="5" stroke-linecap="round" opacity="0.8"/>

            <!-- 4. BASE DE ACANTILADO ISOMÉTRICO DE LA ISLA -->
            <!-- Acantilado izquierdo (soleado) -->
            <polygon points="18,454 352,588 352,562 20,432"
                     fill="#9a5b32" stroke="#132230" stroke-width="3" stroke-linejoin="round"/>
            <!-- Acantilado derecho (sombra) -->
            <polygon points="352,588 892,412 940,362 940,338 890,388 352,562"
                     fill="#734020" stroke="#132230" stroke-width="3" stroke-linejoin="round"/>
            <!-- Acantilado superior de la terraza del lago -->
            <polygon points="602,134 646,162 646,204 602,188"
                     fill="#8c502b" stroke="#132230" stroke-width="2.5" stroke-linejoin="round"/>

            <!-- 5. SILUETA PRINCIPAL VERDE ESMERALDA DEL RESORT -->
            <path d="M 20,432
                     L 124,316
                     Q 176,256 232,210
                     Q 290,182 352,202
                     L 442,250
                     Q 488,266 534,234
                     L 602,188
                     L 602,134
                     Q 684,96 774,88
                     Q 874,98 928,154
                     Q 956,220 946,326
                     L 890,388
                     L 352,562 Z"
                  fill="url(#hrGrassGrad)" stroke="#132230" stroke-width="4" stroke-linejoin="round"/>

            <!-- Sombras/terrazas suaves sobre el césped para relieve isométrico -->
            <path d="M 380,458 Q 492,416 588,342 L 606,356 Q 504,436 396,478 Z" fill="#1e7531" opacity="0.55"/>
            <path d="M 218,354 Q 268,312 318,320 L 298,350 Q 256,348 228,376 Z" fill="#218035" opacity="0.48"/>

            <!-- 6. ZONAS DE ARENA / TERRAZAS SOLEADAS DE PISCINAS -->
            <!-- Terraza piscina superior izquierda -->
            <ellipse cx="294" cy="258" rx="72" ry="40" transform="rotate(-18 294 258)" fill="#f0d999" stroke="#bfa058" stroke-width="2"/>
            <!-- Terraza laguna superior derecha -->
            <ellipse cx="786" cy="176" rx="132" ry="68" transform="rotate(8 786 176)" fill="#f0d999" stroke="#bfa058" stroke-width="2.2"/>
            <!-- Terraza piscina central-superior -->
            <ellipse cx="602" cy="224" rx="56" ry="30" transform="rotate(-16 602 224)" fill="#ebd391" stroke="#bfa058" stroke-width="2"/>
            <!-- Terraza piscina inferior con puente -->
            <polygon points="502,438 616,378 686,420 572,486" fill="#f0d999" stroke="#bfa058" stroke-width="2"/>
            <!-- Terraza playa derecha -->
            <path d="M 748,386 Q 828,360 886,282 Q 922,258 938,310 Q 924,368 852,396 Q 790,418 748,386 Z"
                  fill="#f3dc9e" stroke="#c7a55b" stroke-width="2"/>

            <!-- 7. RED DE CAMINOS SINUOSOS DE ARENA 16-BIT -->
            <g fill="none" stroke-linecap="round" stroke-linejoin="round">
                <!-- Borde oscuro de los caminos -->
                <path d="M 184,412 Q 170,322 252,304 L 448,284 Q 536,246 594,274 Q 644,306 606,376 L 468,468 Q 378,512 288,480 L 184,412"
                      stroke="#b59452" stroke-width="22"/>
                <path d="M 606,376 Q 684,418 756,374 Q 824,334 834,264 Q 844,228 806,204"
                      stroke="#b59452" stroke-width="20"/>
                <path d="M 594,274 Q 644,254 686,216"
                      stroke="#b59452" stroke-width="18"/>
                <!-- Relleno arena cálida -->
                <path d="M 184,412 Q 170,322 252,304 L 448,284 Q 536,246 594,274 Q 644,306 606,376 L 468,468 Q 378,512 288,480 L 184,412"
                      stroke="#e8cf91" stroke-width="16"/>
                <path d="M 606,376 Q 684,418 756,374 Q 824,334 834,264 Q 844,228 806,204"
                      stroke="#e8cf91" stroke-width="14"/>
                <path d="M 594,274 Q 644,254 686,216"
                      stroke="#e8cf91" stroke-width="12"/>
            </g>

            <!-- 8. PISCINAS TURQUESAS DEL RESORT -->
            <!-- 8a. Piscina superior izquierda (forma riñón) -->
            <path d="M 244,272 Q 242,248 272,244 Q 294,242 308,232 Q 332,218 346,232 Q 354,248 332,264 Q 302,282 268,288 Q 246,288 244,272 Z"
                  fill="url(#hrPoolGrad)" stroke="#164e63" stroke-width="2.6"/>
            <path d="M 258,266 Q 282,254 328,238" fill="none" stroke="#a5f3fc" stroke-width="3" stroke-linecap="round" opacity="0.75"/>

            <!-- Piscinita izquierda y estanque de jardín -->
            <ellipse cx="168" cy="322" rx="18" ry="12" transform="rotate(-24 168 322)" fill="url(#hrPoolGrad)" stroke="#164e63" stroke-width="2"/>
            <ellipse cx="220" cy="410" rx="22" ry="16" fill="url(#hrPoolGrad)" stroke="#164e63" stroke-width="2"/>

            <!-- 8b. Piscina central-superior -->
            <path d="M 556,230 Q 574,212 612,204 Q 638,194 648,208 Q 646,222 630,234 Q 624,248 606,240 Q 584,234 568,242 Q 550,242 556,230 Z"
                  fill="url(#hrPoolGrad)" stroke="#164e63" stroke-width="2.4"/>

            <!-- 8c. Gran Piscina Lago (zona superior derecha) con islote y pasarela -->
            <path d="M 684,162
                     Q 680,126 736,126
                     Q 784,126 832,148
                     Q 888,166 884,198
                     Q 878,224 834,216
                     Q 792,208 754,198
                     Q 690,192 684,162 Z"
                  fill="url(#hrPoolGrad)" stroke="#164e63" stroke-width="3"/>
            <!-- Brillos de agua de la laguna -->
            <path d="M 706,154 Q 760,144 848,176" fill="none" stroke="#a5f3fc" stroke-width="3.5" stroke-linecap="round" opacity="0.7"/>
            <!-- Islote verde en la laguna -->
            <ellipse cx="742" cy="158" rx="18" ry="10" fill="#38b849" stroke="#14532d" stroke-width="2"/>
            <!-- Pasarela de agua -->
            <polygon points="794,186 806,174 816,180 804,194" fill="#e2e8f0" stroke="#334155" stroke-width="1.6"/>

            <!-- 8d. Piscina circular costera derecha -->
            <ellipse cx="872" cy="306" rx="26" ry="20" fill="url(#hrPoolGrad)" stroke="#164e63" stroke-width="2.4"/>
            <ellipse cx="874" cy="308" rx="9" ry="6" fill="#38b849" stroke="#14532d" stroke-width="1.6"/>

            <!-- 8e. Piscina inferior con muelle de madera y puente arqueado -->
            <polygon points="518,438 614,388 662,418 566,470"
                     fill="url(#hrPoolGrad)" stroke="#164e63" stroke-width="2.8" stroke-linejoin="round"/>
            <line x1="544" y1="438" x2="622" y2="402" stroke="#a5f3fc" stroke-width="3" stroke-linecap="round" opacity="0.75"/>
            <!-- Muelle / embarcadero de madera -->
            <polygon points="528,402 538,396 588,426 578,434" fill="#a86832" stroke="#241509" stroke-width="2" stroke-linejoin="round"/>
            <line x1="544" y1="408" x2="536" y2="413" stroke="#593315" stroke-width="1.6"/>
            <line x1="556" y1="415" x2="548" y2="420" stroke="#593315" stroke-width="1.6"/>
            <line x1="568" y1="422" x2="560" y2="427" stroke="#593315" stroke-width="1.6"/>
            <!-- Pilotes del muelle -->
            <rect x="576" y="432" width="4" height="8" fill="#472811"/>
            <rect x="585" y="426" width="4" height="8" fill="#472811"/>
            <!-- Puente peatonal arqueado de madera -->
            <path d="M 578,468 Q 608,426 644,442 L 636,454 Q 608,442 586,476 Z"
                  fill="#b87338" stroke="#241509" stroke-width="2.2" stroke-linejoin="round"/>
            <path d="M 580,464 Q 608,423 642,439" fill="none" stroke="#f0be7a" stroke-width="2" stroke-linecap="round"/>

            <!-- 9. ESCENARIO DE CONCIERTOS ROCK (ZONA SUPERIOR DERECHA) -->
            <g transform="translate(796, 80)">
                <!-- Plataforma escenario -->
                <polygon points="0,48 16,38 76,62 60,74" fill="#334155" stroke="#0f172a" stroke-width="2.4"/>
                <polygon points="0,48 60,74 60,86 0,60" fill="#1e293b" stroke="#0f172a" stroke-width="2.2"/>
                <polygon points="60,74 76,62 76,74 60,86" fill="#0f172a" stroke="#020617" stroke-width="2"/>
                <!-- Torres de altavoces -->
                <rect x="-4" y="34" width="12" height="24" fill="#1e293b" stroke="#090d1a" stroke-width="2"/>
                <circle cx="2" cy="42" r="3" fill="#475569"/>
                <circle cx="2" cy="51" r="3.2" fill="#475569"/>
                <rect x="64" y="54" width="12" height="24" fill="#1e293b" stroke="#090d1a" stroke-width="2"/>
                <circle cx="70" cy="62" r="3" fill="#475569"/>
                <circle cx="70" cy="71" r="3.2" fill="#475569"/>
                <!-- Estructura truss metálica -->
                <polygon points="8,44 8,6 70,30 70,66 64,64 64,34 14,14 14,46"
                         fill="#94a3b8" stroke="#1e293b" stroke-width="2"/>
                <!-- Techo del escenario -->
                <polygon points="6,6 22,-2 82,22 68,30" fill="#cbd5e1" stroke="#1e293b" stroke-width="2"/>
                <!-- Focos de colores -->
                <circle cx="24" cy="20" r="2.8" fill="#facc15"/>
                <circle cx="38" cy="25" r="2.8" fill="#38bdf8"/>
                <circle cx="52" cy="31" r="2.8" fill="#f472b6"/>
                <!-- Emblema musical original SMW -->
                <text x="37" y="52" text-anchor="middle" fill="#f7c948" font-size="14" font-weight="700">♫</text>
            </g>

            <!-- Cabañas tiki de madera alrededor de la laguna -->
            <use href="#hrTikiHut" x="646" y="128"/>
            <use href="#hrTikiHut" x="762" y="102"/>
            <use href="#hrTikiHut" x="908" y="182"/>

            <!-- 10. TORRE IZQUIERDA: TORRE NIRVANA (TERRACOTA / NARANJA) -->
            <g id="hr-tower-nirvana">
                <!-- Sombra base -->
                <polygon points="288,452 356,486 446,440 434,426 288,438" fill="#133d1f" opacity="0.45"/>
                <!-- Cara izquierda (soleada terracota) -->
                <polygon points="292,292 354,322 354,478 292,448"
                         fill="#d96c2c" stroke="#1f120b" stroke-width="2.8" stroke-linejoin="round"/>
                <!-- Cara derecha (sombra óxido) -->
                <polygon points="354,322 436,274 436,430 354,478"
                         fill="#a8491d" stroke="#1f120b" stroke-width="2.8" stroke-linejoin="round"/>
                <!-- Azotea con jardín y piscina -->
                <polygon points="292,292 374,244 436,274 354,322"
                         fill="#f0c784" stroke="#1f120b" stroke-width="2.6" stroke-linejoin="round"/>
                <!-- Piscina en la azotea -->
                <polygon points="348,274 374,259 390,267 364,282"
                         fill="#22d3ee" stroke="#0e7490" stroke-width="1.8"/>
                <!-- Jardineras en la azotea -->
                <polygon points="312,286 330,275 344,282 326,293" fill="#2ea84f" stroke="#14532d" stroke-width="1.5"/>
                <polygon points="342,302 356,294 368,300 354,308" fill="#4ade80" stroke="#14532d" stroke-width="1.5"/>
                <!-- Ventanas cara izquierda (3 columnas x 9 pisos) -->
                <g fill="#7dd3fc" stroke="#3b1b0c" stroke-width="1.2">
                    <?php for ($row = 0; $row < 8; $row++): ?>
                        <?php $wy = 308 + ($row * 17); ?>
                        <polygon points="301,<?= $wy ?> 311,<?= $wy + 5 ?> 311,<?= $wy + 14 ?> 301,<?= $wy + 9 ?>"/>
                        <polygon points="318,<?= $wy + 8 ?> 328,<?= $wy + 13 ?> 328,<?= $wy + 22 ?> 318,<?= $wy + 17 ?>"/>
                        <polygon points="335,<?= $wy + 16 ?> 345,<?= $wy + 21 ?> 345,<?= $wy + 30 ?> 335,<?= $wy + 25 ?>" fill="<?= ($row % 3 === 1) ? '#fde68a' : '#7dd3fc' ?>"/>
                    <?php endfor; ?>
                </g>
                <!-- Ventanas cara derecha (4 columnas x 8 pisos) -->
                <g fill="#38bdf8" stroke="#3b1b0c" stroke-width="1.2" opacity="0.9">
                    <?php for ($row = 0; $row < 8; $row++): ?>
                        <?php $wy = 326 + ($row * 17); ?>
                        <polygon points="363,<?= $wy ?> 373,<?= $wy - 6 ?> 373,<?= $wy + 3 ?> 363,<?= $wy + 9 ?>"/>
                        <polygon points="381,<?= $wy - 10 ?> 391,<?= $wy - 16 ?> 391,<?= $wy - 7 ?> 381,<?= $wy - 1 ?>" fill="<?= ($row % 4 === 2) ? '#fde68a' : '#38bdf8' ?>"/>
                        <polygon points="399,<?= $wy - 20 ?> 409,<?= $wy - 26 ?> 409,<?= $wy - 17 ?> 399,<?= $wy - 11 ?>"/>
                        <polygon points="417,<?= $wy - 30 ?> 427,<?= $wy - 36 ?> 427,<?= $wy - 27 ?> 417,<?= $wy - 21 ?>"/>
                    <?php endfor; ?>
                </g>
                <!-- Entrada lobby -->
                <polygon points="304,454 330,467 330,448 304,435" fill="#e2e8f0" stroke="#1f120b" stroke-width="2"/>
                <polygon points="312,458 322,463 322,451 312,446" fill="#0f172a"/>
            </g>

            <!-- 11. TORRE DERECHA: TORRE OASIS (MORADO OSCURO / ÍNDIGO) -->
            <g id="hr-tower-oasis">
                <!-- Sombra base -->
                <polygon points="646,368 712,402 802,354 790,342 648,354" fill="#133d1f" opacity="0.45"/>
                <!-- Cara izquierda (índigo) -->
                <polygon points="650,242 712,272 712,396 650,366"
                         fill="#5a5b91" stroke="#15152b" stroke-width="2.8" stroke-linejoin="round"/>
                <!-- Cara derecha (morado profundo) -->
                <polygon points="712,272 792,226 792,350 712,396"
                         fill="#3d3d6b" stroke="#15152b" stroke-width="2.8" stroke-linejoin="round"/>
                <!-- Azotea salón superior -->
                <polygon points="650,242 730,196 792,226 712,272"
                         fill="#7c7ea8" stroke="#15152b" stroke-width="2.6" stroke-linejoin="round"/>
                <!-- Pabellón acristalado en la azotea -->
                <polygon points="682,232 728,206 756,220 710,246"
                         fill="#312e59" stroke="#15152b" stroke-width="2"/>
                <polygon points="682,232 710,246 710,256 682,242"
                         fill="#a78bfa" stroke="#15152b" stroke-width="1.6"/>
                <polygon points="710,246 756,220 756,230 710,256"
                         fill="#f7c948" stroke="#15152b" stroke-width="1.6" opacity="0.88"/>
                <!-- Ventanas cara izquierda (3 columnas x 6 pisos) -->
                <g fill="#bae6fd" stroke="#1e1b4b" stroke-width="1.2">
                    <?php for ($row = 0; $row < 6; $row++): ?>
                        <?php $wy = 258 + ($row * 17); ?>
                        <polygon points="659,<?= $wy ?> 669,<?= $wy + 5 ?> 669,<?= $wy + 13 ?> 659,<?= $wy + 8 ?>"/>
                        <polygon points="676,<?= $wy + 8 ?> 686,<?= $wy + 13 ?> 686,<?= $wy + 21 ?> 676,<?= $wy + 16 ?>" fill="<?= ($row % 3 === 0) ? '#fde68a' : '#bae6fd' ?>"/>
                        <polygon points="693,<?= $wy + 16 ?> 703,<?= $wy + 21 ?> 703,<?= $wy + 29 ?> 693,<?= $wy + 24 ?>"/>
                    <?php endfor; ?>
                </g>
                <!-- Ventanas cara derecha (4 columnas x 6 pisos) -->
                <g fill="#7dd3fc" stroke="#1e1b4b" stroke-width="1.2" opacity="0.88">
                    <?php for ($row = 0; $row < 6; $row++): ?>
                        <?php $wy = 276 + ($row * 17); ?>
                        <polygon points="721,<?= $wy ?> 731,<?= $wy - 6 ?> 731,<?= $wy + 2 ?> 721,<?= $wy + 8 ?>"/>
                        <polygon points="739,<?= $wy - 10 ?> 749,<?= $wy - 16 ?> 749,<?= $wy - 8 ?> 739,<?= $wy - 2 ?>"/>
                        <polygon points="757,<?= $wy - 20 ?> 767,<?= $wy - 26 ?> 767,<?= $wy - 18 ?> 757,<?= $wy - 12 ?>" fill="<?= ($row % 2 === 1) ? '#fde68a' : '#7dd3fc' ?>"/>
                        <polygon points="775,<?= $wy - 30 ?> 785,<?= $wy - 36 ?> 785,<?= $wy - 28 ?> 775,<?= $wy - 22 ?>"/>
                    <?php endfor; ?>
                </g>
                <!-- Entrada lobby -->
                <polygon points="664,372 690,385 690,367 664,354" fill="#cbd5e1" stroke="#15152b" stroke-width="2"/>
                <polygon points="672,376 682,381 682,370 672,365" fill="#0f172a"/>
            </g>

            <!-- 12. ELEMENTOS ORIGINALES SUPER MARTA WORLD (SIN ELEMENTOS PROTEGIDOS DE NINTENDO) -->
            <!-- Tótem musical dorado en el jardín central (en lugar de tubería) -->
            <g transform="translate(488, 224)">
                <ellipse cx="0" cy="18" rx="14" ry="6" fill="#14532d" opacity="0.5"/>
                <rect x="-10" y="-12" width="20" height="28" rx="4" fill="#1e293b" stroke="#090d1a" stroke-width="2"/>
                <rect x="-12" y="-16" width="24" height="8" rx="3" fill="#f7c948" stroke="#713f12" stroke-width="2"/>
                <text x="0" y="9" text-anchor="middle" fill="#f7c948" font-size="15" font-weight="700">★</text>
            </g>

            <!-- Soporte de tablas de surf tropicales en el jardín inferior izquierdo -->
            <g transform="translate(102, 428)">
                <ellipse cx="0" cy="16" rx="15" ry="6" fill="#14532d" opacity="0.45"/>
                <ellipse cx="-6" cy="-2" rx="5" ry="18" transform="rotate(-12 -6 -2)" fill="#f43f5e" stroke="#1e293b" stroke-width="1.8"/>
                <line x1="-8" y1="-16" x2="-4" y2="12" stroke="#fef08a" stroke-width="2"/>
                <ellipse cx="6" cy="-1" rx="5" ry="17" transform="rotate(10 6 -1)" fill="#38bdf8" stroke="#1e293b" stroke-width="1.8"/>
                <line x1="8" y1="-14" x2="4" y2="12" stroke="#ffffff" stroke-width="2"/>
            </g>

            <!-- Estrellas doradas y notas musicales flotantes en la brisa (100% originales SMW) -->
            <g class="smw-hr-sparkle" fill="#fde047" stroke="#92400e" stroke-width="1.4" font-family="Courier New, monospace" font-weight="700">
                <text x="314" y="176" font-size="18">★</text>
                <text x="424" y="170" font-size="16" fill="#fef08a">♪</text>
                <text x="492" y="196" font-size="15">★</text>
                <text x="556" y="182" font-size="18" fill="#fef08a">♫</text>
            </g>

            <!-- Mini mesa de Pin-Pon pixel-art junto al nodo central -->
            <g transform="translate(474, 336)" aria-hidden="true">
                <polygon points="-24,6 0,-6 24,6 0,18" fill="#0e7490" stroke="#090d1a" stroke-width="2"/>
                <polygon points="-21,6 0,-4 21,6 0,16" fill="#22d3ee" stroke="#ffffff" stroke-width="1.2"/>
                <line x1="-11" y1="1" x2="11" y2="11" stroke="#ffffff" stroke-width="1.4" stroke-dasharray="2 2"/>
                <line x1="-12" y1="12" x2="12" y2="0" stroke="#f8fafc" stroke-width="2.2"/>
                <!-- Patas -->
                <line x1="-16" y1="11" x2="-16" y2="19" stroke="#1e293b" stroke-width="2"/>
                <line x1="16" y1="11" x2="16" y2="19" stroke="#1e293b" stroke-width="2"/>
                <line x1="0" y1="18" x2="0" y2="25" stroke="#1e293b" stroke-width="2"/>
                <!-- Pelotita -->
                <circle cx="5" cy="1" r="2.4" fill="#fef08a" stroke="#713f12" stroke-width="0.9"/>
            </g>

            <!-- Muelle y boya de Snorkel junto a la calita derecha -->
            <g transform="translate(918, 344)" aria-hidden="true">
                <!-- Pequeño muelle hacia el mar -->
                <polygon points="-14,-2 14,10 8,18 -20,6" fill="#a86832" stroke="#241509" stroke-width="1.8"/>
                <!-- Boya de buceo roja y blanca flotando -->
                <g class="smw-hr-buoy" transform="translate(30, 12)">
                    <ellipse cx="0" cy="7" rx="10" ry="4" fill="#7dd3fc" opacity="0.65"/>
                    <circle cx="0" cy="0" r="8" fill="#ef4444" stroke="#7f1d1d" stroke-width="1.8"/>
                    <rect x="-7" y="-2" width="14" height="4" fill="#ffffff"/>
                    <line x1="0" y1="-8" x2="0" y2="-16" stroke="#1e293b" stroke-width="1.8"/>
                    <polygon points="0,-16 10,-13 0,-10" fill="#ef4444"/>
                </g>
            </g>

            <!-- 13. PALMERAS Y SOMBRILLAS DEL RESORT -->
            <?php foreach ($umbrellas as [$ux, $uy, $uCol]): ?>
                <g transform="translate(<?= $ux ?>, <?= $uy ?>)" aria-hidden="true">
                    <ellipse cx="0" cy="6" rx="9" ry="4" fill="#8a7442" opacity="0.45"/>
                    <line x1="0" y1="5" x2="0" y2="-4" stroke="#475569" stroke-width="2"/>
                    <circle cx="0" cy="-6" r="9.5" fill="<?= $uCol ?>" stroke="#1e293b" stroke-width="1.6"/>
                    <path d="M 0,-15.5 A 9.5,9.5 0 0 1 9.5,-6 L 0,-6 Z" fill="#ffffff"/>
                    <path d="M 0,3.5 A 9.5,9.5 0 0 1 -9.5,-6 L 0,-6 Z" fill="#ffffff"/>
                    <circle cx="0" cy="-6" r="1.8" fill="#fef08a"/>
                </g>
            <?php endforeach; ?>

            <?php foreach ($palms as [$px, $py, $pscale]): ?>
                <use href="#hrPalmTree" transform="translate(<?= $px ?>, <?= $py ?>) scale(<?= $pscale ?>)"/>
            <?php endforeach; ?>

            <!-- 14. NODOS DECORATIVOS DE CAMINO 16-BIT -->
            <g aria-hidden="true">
                <?php
                $pathDots = [
                    [184, 412, '#ef4444'],
                    [292, 480, '#facc15'],
                    [364, 504, '#ef4444'],
                    [456, 474, '#facc15'],
                    [500, 444, '#ef4444'],
                    [602, 378, '#ef4444'],
                    [668, 396, '#facc15'],
                    [596, 274, '#facc15'],
                    [808, 224, '#ef4444'],
                ];
                foreach ($pathDots as [$dx, $dy, $dColor]):
                ?>
                    <circle cx="<?= $dx ?>" cy="<?= $dy ?>" r="6.5" fill="<?= $dColor ?>" stroke="#11162b" stroke-width="2.2"/>
                    <circle cx="<?= $dx - 1.5 ?>" cy="<?= $dy - 1.5 ?>" r="1.8" fill="#ffffff" opacity="0.65"/>
                <?php endforeach; ?>
            </g>

            <!-- 15. CARTEL DE BIENVENIDA DE MADERA (ESQUINA INFERIOR IZQUIERDA) -->
            <g transform="translate(18, 462)" aria-hidden="true">
                <!-- Postes de madera -->
                <rect x="20" y="-10" width="14" height="162" fill="#8c5429" stroke="#241509" stroke-width="2.8"/>
                <rect x="184" y="-10" width="14" height="162" fill="#8c5429" stroke="#241509" stroke-width="2.8"/>
                <!-- Tablón principal -->
                <rect x="0" y="0" width="218" height="132" rx="10" fill="url(#hrWoodGrad)" stroke="#241509" stroke-width="3.5"/>
                <rect x="8" y="8" width="202" height="116" rx="6" fill="none" stroke="#6b3e1c" stroke-width="2.2"/>
                <!-- Remaches de latón -->
                <circle cx="16" cy="16" r="3" fill="#472811"/>
                <circle cx="202" cy="16" r="3" fill="#472811"/>
                <circle cx="16" cy="116" r="3" fill="#472811"/>
                <circle cx="202" cy="116" r="3" fill="#472811"/>
                <!-- Texto cálido 16-bit -->
                <text x="109" y="34" text-anchor="middle" fill="#451a03" font-family="Courier New, monospace" font-size="12" font-weight="700" letter-spacing="1.5">★ RESORT BASE ★</text>
                <text x="109" y="68" text-anchor="middle" fill="#1c0d04" font-family="Georgia, serif" font-size="25" font-weight="700">Hotel Hard Rock</text>
                <line x1="38" y1="81" x2="180" y2="81" stroke="#6b3e1c" stroke-width="2"/>
                <text x="109" y="106" text-anchor="middle" fill="#1c0d04" font-family="Courier New, monospace" font-size="15.5" font-weight="700" letter-spacing="1.8">ADEJE · TENERIFE</text>
            </g>

            <!-- 16. PUNTOS DE INTERÉS DECORATIVOS CLICABLES (4 POIs) -->
            <g aria-label="Puntos de interés del resort">
                <?php foreach ($resortPois as $poi): ?>
                    <a href="#smw-hr-poi-panel"
                       role="button"
                       class="smw-hr-poi"
                       data-poi-id="<?= $e($poi['id']) ?>"
                       data-poi-title="<?= $e($poi['title']) ?>"
                       data-poi-icon="<?= $e($poi['icon']) ?>"
                       data-poi-message="<?= $e($poi['message']) ?>"
                       aria-label="Descubrir punto de interés: <?= $e($poi['title']) ?>">
                        <circle cx="<?= (int) $poi['cx'] ?>" cy="<?= (int) $poi['cy'] ?>" r="14"
                                fill="#11162b" fill-opacity="0.9" stroke="#bae6fd" stroke-width="2.4" filter="url(#hrNodeShadow)"/>
                        <text x="<?= (int) $poi['cx'] ?>" y="<?= (int) $poi['cy'] + 5 ?>" text-anchor="middle" font-size="13"><?= $poi['icon'] ?></text>
                    </a>
                <?php endforeach; ?>
            </g>

            <!-- 17. DOS NODOS PRINCIPALES DE JUEGO (PIN-PON Y SNORKEL) -->
            <?php foreach ($mapNodesConfig as $codeKey => $cfg): ?>
                <?php
                $ph = $cfg['phase'];
                if (!is_array($ph)) {
                    continue;
                }
                $pCode = (string) ($ph['phase_code'] ?? $codeKey);
                $pName = (string) ($ph['name'] ?? $cfg['short_title']);
                $pState = (string) ($ph['state'] ?? 'available');
                $pFragment = (string) ($ph['fragment_obtained'] ?? '');
                $pScore = $ph['score'] ?? null;
                $phaseHref = $playBaseUrl . '?phase=' . rawurlencode($pCode);
                $cx = (int) $cfg['cx'];
                $cy = (int) $cfg['cy'];
                $fill = $nodeFillColor($pState);
                $stroke = $nodeStrokeColor($pState);
                $isCompleted = $pState === 'completed';
                $isActivePulse = in_array($pState, ['available', 'in_progress'], true);
                $ariaDesc = 'Jugar ' . $pName . ' — ' . $stateLabel($pState)
                    . ($pScore !== null ? ' · Mejor puntuación ' . (int) $pScore : '')
                    . ($pFragment !== '' ? ' · Fragmento ' . $pFragment : '');
                ?>
                <a href="<?= $e($phaseHref) ?>"
                   class="smw-hr-game-node smw-hr-game-node--<?= $e($pState) ?>"
                   data-phase-code="<?= $e($pCode) ?>"
                   aria-label="<?= $e($ariaDesc) ?>">

                    <?php if ($isActivePulse): ?>
                        <circle class="smw-node-pulse" cx="<?= $cx ?>" cy="<?= $cy ?>" r="34"
                                fill="none" stroke="<?= $fill ?>" stroke-width="4.5"/>
                    <?php endif; ?>

                    <!-- Medallón principal 16-bit -->
                    <circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="25"
                            fill="<?= $fill ?>" stroke="#090d1a" stroke-width="4" filter="url(#hrNodeShadow)"/>
                    <circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="20"
                            fill="none" stroke="#ffffff" stroke-width="1.8" opacity="0.5"/>

                    <text x="<?= $cx ?>" y="<?= $cy + 8 ?>" text-anchor="middle" font-size="22" aria-hidden="true">
                        <?= $cfg['icon'] ?>
                    </text>

                    <?php if ($isCompleted): ?>
                        <!-- Estrella / check dorado completado -->
                        <circle cx="<?= $cx + 19 ?>" cy="<?= $cy - 18 ?>" r="11" fill="#16a34a" stroke="#fef08a" stroke-width="2.4"/>
                        <text x="<?= $cx + 19 ?>" y="<?= $cy - 14 ?>" text-anchor="middle" fill="#ffffff" font-size="13" font-weight="800">✓</text>
                    <?php else: ?>
                        <!-- Gorro con merengue flotante indicando reto pendiente -->
                        <image href="/assets/images/merengue-cap.svg" x="<?= $cx - 17 ?>" y="<?= $cy - 56 ?>" width="34" height="34" class="smw-map-cap-bob"/>
                    <?php endif; ?>

                    <!-- Placa de título y estado -->
                    <rect x="<?= $cx - 76 ?>" y="<?= $cy + 30 ?>" width="152" height="<?= $pFragment !== '' ? '38' : '26' ?>" rx="7"
                          fill="#0b0f1f" fill-opacity="0.94" stroke="<?= $fill ?>" stroke-width="2.2" filter="url(#hrNodeShadow)"/>
                    <text x="<?= $cx ?>" y="<?= $cy + 47 ?>" text-anchor="middle"
                          fill="#f8fafc" font-family="Courier New, monospace" font-size="11.5" font-weight="700">
                        <?= $e($cfg['short_title']) ?>
                    </text>
                    <?php if ($pFragment !== ''): ?>
                        <text x="<?= $cx ?>" y="<?= $cy + 62 ?>" text-anchor="middle"
                              fill="#fde047" font-family="Courier New, monospace" font-size="10" font-weight="700">
                            ★ <?= $e($pFragment) ?><?= $pScore !== null ? ' · ' . (int) $pScore . ' pts' : '' ?>
                        </text>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </svg>

        <!-- Cuadro de diálogo discreto para los puntos de interés (sin estorbar a los dos juegos) -->
        <div id="smw-hr-poi-panel" class="smw-hr-poi-panel" role="status" aria-live="polite" hidden>
            <div class="smw-hr-poi-panel-content">
                <span id="smw-hr-poi-icon" class="smw-hr-poi-icon" aria-hidden="true">🌴</span>
                <div class="smw-hr-poi-copy">
                    <strong id="smw-hr-poi-title" class="smw-hr-poi-title"></strong>
                    <p id="smw-hr-poi-text" class="smw-hr-poi-text"></p>
                </div>
            </div>
            <button type="button" id="smw-hr-poi-close" class="smw-btn smw-btn-ghost smw-btn-sm" aria-label="Cerrar mensaje del resort">✕</button>
        </div>

        <div class="smw-map-legend smw-hr-legend">
            <span class="smw-legend-item"><span class="smw-legend-dot smw-legend-dot--available"></span> Disponible</span>
            <span class="smw-legend-item"><span class="smw-legend-dot smw-legend-dot--progress"></span> En curso</span>
            <span class="smw-legend-item"><span class="smw-legend-dot smw-legend-dot--completed"></span> Completada</span>
            <span class="smw-legend-item smw-hr-legend-hint">💡 Toca 🏓 o 🤿 para jugar, o explora los iconos del resort</span>
        </div>
    </div>

    <!-- Respaldo accesible y táctil (siempre visible, ideal para móviles de 360 px) -->
    <div class="smw-hr-quick-grid" aria-label="Acceso rápido a los juegos del Hotel Hard Rock">
        <?php foreach ($phases as $index => $ph): ?>
            <?php
            $pState = (string) ($ph['state'] ?? 'available');
            $pCode = strtolower((string) ($ph['phase_code'] ?? ''));
            $pOrder = (int) ($ph['display_order'] ?? ($index + 1));
            $pScore = $ph['score'] ?? null;
            $pFragment = $ph['fragment_obtained'] ?? null;
            $phasePlayUrl = $playBaseUrl . '?phase=' . rawurlencode($pCode);
            $canLaunch = $pState !== 'locked' && ($pState !== 'completed' || $isRepeatable);

            $shortGameName = $pCode === 'ping-pong' ? 'Pin-Pon' : ($pCode === 'snorkel' ? 'Snorkel' : 'fase');
            $ctaLabel = match ($pState) {
                'completed' => '↻ Repetir ' . $shortGameName,
                'in_progress' => '▶ Continuar ' . $shortGameName,
                default => '▶ Jugar ' . $shortGameName,
            };
            $zoneHint = $mapNodesConfig[$pCode]['zone_hint'] ?? ('Reto ' . $pOrder);
            ?>
            <article class="smw-phase-card smw-phase-card--<?= $e($pState) ?> smw-hr-phase-card"
                     data-phase-code="<?= $e($pCode) ?>">
                <div class="smw-phase-card-top">
                    <div class="smw-phase-card-badge">
                        <span class="smw-phase-card-icon" aria-hidden="true"><?= $phaseBadgeIcon($ph) ?></span>
                        <div>
                            <span class="smw-phase-card-order">Reto <?= $pOrder ?></span>
                            <div class="smw-hr-card-zone"><?= $e($zoneHint) ?></div>
                        </div>
                    </div>
                    <span class="smw-pill <?= $e($statePillClass($pState)) ?>">
                        <?= $e($stateLabel($pState)) ?>
                    </span>
                </div>

                <h2 class="smw-phase-card-title"><?= $e($ph['name'] ?? '') ?></h2>
                <p class="smw-phase-card-desc"><?= $e($ph['description'] ?? '') ?></p>

                <div class="smw-phase-card-meta">
                    <?php if ($pScore !== null): ?>
                        <span class="smw-phase-card-score">🏆 Mejor: <strong><?= (int) $pScore ?>/100</strong></span>
                    <?php endif; ?>
                    <?php if (!empty($pFragment)): ?>
                        <span class="smw-fragment-tag">★ Fragmento: <?= $e($pFragment) ?></span>
                    <?php else: ?>
                        <span class="smw-phase-card-frag-pending">Fragmento: <?= $e($ph['fragment_code'] ?? 'Pendiente') ?> (pendiente)</span>
                    <?php endif; ?>
                </div>

                <div class="smw-phase-card-footer">
                    <?php if ($canLaunch): ?>
                        <a href="<?= $e($phasePlayUrl) ?>"
                           class="smw-btn <?= $pState === 'completed' ? 'smw-btn-secondary' : 'smw-btn-primary' ?> smw-btn-block">
                            <?= $e($ctaLabel) ?>
                        </a>
                    <?php elseif ($pState === 'completed'): ?>
                        <span class="smw-pill smw-pill-ok">✓ Reto completado</span>
                    <?php else: ?>
                        <span class="smw-pill smw-pill-locked">🔒 Bloqueado</span>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<script src="/assets/js/smw-hard-rock-map.js" defer></script>
