<?php
declare(strict_types=1);
/**
 * Plano interactivo 16-bit del Aeropuerto de Tenerife (TFN-01 · Sur) — Selector visual de fases.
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

// Indexar fases reales por phase_code para enlazarlas con sus nodos del plano SVG
$phasesByCode = [];
foreach ($phases as $idx => $ph) {
    $code = strtolower((string) ($ph['phase_code'] ?? ''));
    if ($code !== '') {
        $phasesByCode[$code] = array_merge($ph, ['_index' => $idx]);
    }
}

$flightPhase = $phasesByCode['vuelo-avioneta'] ?? ($phases[0] ?? null);
$parachutePhase = $phasesByCode['salto-paracaidas'] ?? ($phases[1] ?? null);

// Metadatos de escena para el chrome reutilizable de mapa inmersivo
$missionMapMeta = [
    'default_name' => 'Aeropuerto de Tenerife',
    'default_code' => 'TFN-01',
    'default_zone' => 'Sur · Llegada',
    'icon' => '✈️',
    'default_poi_icon' => '📡',
    'progress_noun' => 'retos del aeropuerto',
];

// Coordenadas centralizadas en viewBox 1000x620 para facilitar ajustes futuros
$mapNodesConfig = [
    'vuelo-avioneta' => [
        'phase' => $flightPhase,
        'cx' => 622,
        'cy' => 238,
        'icon' => '✈️',
        'short_title' => 'Vuelo · Avioneta',
        'hud_label' => 'Vuelo',
        'cta_short' => 'Vuelo',
        'zone_hint' => 'Pista de Tenerife Sur',
    ],
    'salto-paracaidas' => [
        'phase' => $parachutePhase,
        'cx' => 884,
        'cy' => 296,
        'icon' => '🪂',
        'short_title' => 'Salto · Paracaídas',
        'hud_label' => 'Salto',
        'cta_short' => 'Salto',
        'zone_hint' => 'Bahía y Diana de Salto',
    ],
];

$nodeFillColor = static fn (string $state): string => match ($state) {
    'completed' => '#22c55e',
    'in_progress' => '#38bdf8',
    'available' => '#f7c948',
    default => '#475569',
};

// 4 puntos de interés decorativos clicables (sin estorbar a los 2 nodos de juego ni al easter egg)
$airportPois = [
    [
        'id' => 'control-tower',
        'cx' => 412,
        'cy' => 126,
        'icon' => '📡',
        'title' => 'Torre de Control TFN',
        'message' => '¡Vientos favorables en Tenerife Sur y pista 08 libre para despegar! El radar marca cielo despejado sobre toda la costa.',
    ],
    [
        'id' => 'terminal',
        'cx' => 266,
        'cy' => 246,
        'icon' => '🧳',
        'title' => 'Terminal de Llegadas · Tenerife Sur',
        'message' => '¡Bienvenida a la Isla de Tenerife! Recoge tu cuaderno de sellos en la terminal y comienza tu aventura por el archipiélago.',
    ],
    [
        'id' => 'hangar',
        'cx' => 506,
        'cy' => 196,
        'icon' => '🛩️',
        'title' => 'Hangar Pilotwings',
        'message' => 'La avioneta amarilla de Marta está revisada y lista en pista. ¡Atraviesa los aros dorados sobre el cielo atlántico!',
    ],
    [
        'id' => 'lookout',
        'cx' => 518,
        'cy' => 494,
        'icon' => '🌋',
        'title' => 'Mirador de la Pista · Vistas al Teide',
        'message' => 'Con el Pico del Teide vigilando el horizonte, la ruta continúa hacia Costa Adeje: ¡al conseguir el sello del aeropuerto abrirás el Hotel Hard Rock!',
    ],
];

// Palmeras canarias pixel-art distribuidas alrededor de la terminal, el hangar y la cala
$palms = [
    [126, 300, 0.88],
    [150, 248, 0.90],
    [186, 218, 0.92],
    [324, 178, 0.88],
    [356, 184, 0.84],
    [594, 196, 0.90],
    [206, 394, 0.86],
    [236, 408, 0.88],
    [264, 420, 0.84],
    [736, 368, 0.92],
    [772, 358, 0.90],
];

// Luces laterales de pista (pares izquierdo y derecho siguiendo la diagonal isométrica de la pista 08)
$runwayLights = [
    [400, 412, 0], [454, 381, 1], [508, 350, 2], [562, 319, 3], [616, 288, 0], [670, 257, 1],
    [460, 449, 2], [514, 418, 3], [568, 387, 0], [622, 356, 1], [676, 325, 2], [730, 294, 3],
];
?>
<section id="smw-mission-stage"
         class="smw-mission-stage smw-ap-stage"
         data-smw-mission-map="1"
         data-mission-name="<?= $e($mission['name'] ?? 'Aeropuerto de Tenerife') ?>"
         aria-label="Mapa interactivo de <?= $e($mission['name'] ?? 'Aeropuerto de Tenerife') ?>">
    <?php
    $chromePart = 'hud';
    require __DIR__ . '/_mission_map_chrome.php';
    ?>

    <!-- Plano interactivo SVG 16-bit full-bleed del Aeropuerto de Tenerife (arte 100% original SMW) -->
    <div class="smw-mission-canvas">
        <svg id="smw-ap-svg"
             class="smw-mission-svg smw-ap-svg"
             viewBox="0 0 1000 620"
             preserveAspectRatio="xMidYMid meet"
             role="img"
             aria-labelledby="smw-ap-svg-title smw-ap-svg-desc">
            <title id="smw-ap-svg-title">Plano interactivo 16-bit del Aeropuerto de Tenerife</title>
            <desc id="smw-ap-svg-desc">Mapa isométrico estilo 16 bits del Aeropuerto de Tenerife Sur con el Pico del Teide al horizonte, terminal de llegadas, torre de control, hangar, pista 08, bahía atlántica con faro y diana de salto, dos retos jugables y cuatro puntos de interés.</desc>

            <defs>
                <!-- Cielo luminoso de Tenerife Sur (userSpaceOnUse para extensión full-bleed sin deformación) -->
                <linearGradient id="apSkyGrad" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="0" y2="148">
                    <stop offset="0%" stop-color="#1b8ef2"/>
                    <stop offset="52%" stop-color="#5cc2ff"/>
                    <stop offset="100%" stop-color="#bce7ff"/>
                </linearGradient>

                <!-- Tramado retro 16-bit del horizonte -->
                <pattern id="apSkyDither" width="8" height="8" patternUnits="userSpaceOnUse">
                    <rect x="0" y="0" width="4" height="4" fill="#ffffff" fill-opacity="0.24"/>
                    <rect x="4" y="4" width="4" height="4" fill="#ffffff" fill-opacity="0.24"/>
                </pattern>

                <!-- Océano Atlántico profundo (userSpaceOnUse para extensión full-bleed sin costuras) -->
                <linearGradient id="apOceanGrad" gradientUnits="userSpaceOnUse" x1="0" y1="148" x2="220" y2="620">
                    <stop offset="0%" stop-color="#0b6ad4"/>
                    <stop offset="56%" stop-color="#0a54b5"/>
                    <stop offset="100%" stop-color="#083d8a"/>
                </linearGradient>

                <!-- Olas pixeladas del Atlántico -->
                <pattern id="apOceanWaves" width="46" height="24" patternUnits="userSpaceOnUse">
                    <rect x="4" y="6" width="12" height="3" fill="#60b5ff" fill-opacity="0.26"/>
                    <rect x="26" y="16" width="14" height="3" fill="#93d5ff" fill-opacity="0.22"/>
                </pattern>

                <!-- Agua turquesa poco profunda de la cala -->
                <linearGradient id="apCoveGrad" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0%" stop-color="#38d9f5"/>
                    <stop offset="65%" stop-color="#1aa9de"/>
                    <stop offset="100%" stop-color="#0d7ec4"/>
                </linearGradient>

                <!-- Terreno esmeralda de la plataforma del aeródromo -->
                <linearGradient id="apGrassGrad" x1="0.1" y1="0" x2="0.85" y2="1">
                    <stop offset="0%" stop-color="#48cf55"/>
                    <stop offset="55%" stop-color="#31b043"/>
                    <stop offset="100%" stop-color="#248f36"/>
                </linearGradient>

                <!-- Techo metálico curvado del hangar -->
                <linearGradient id="apHangarRoofGrad" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0%" stop-color="#e2e8f0"/>
                    <stop offset="52%" stop-color="#b6c6d9"/>
                    <stop offset="100%" stop-color="#7f93ad"/>
                </linearGradient>

                <!-- Madera cálida del cartel de bienvenida -->
                <linearGradient id="apWoodGrad" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#d79658"/>
                    <stop offset="100%" stop-color="#ab6932"/>
                </linearGradient>

                <!-- Sombra retro para nodos y POIs -->
                <filter id="apNodeShadow" x="-30%" y="-30%" width="160%" height="160%">
                    <feDropShadow dx="0" dy="4" stdDeviation="2" flood-color="#091124" flood-opacity="0.72"/>
                </filter>

                <!-- Palmera canaria pixel-art 16-bit reutilizable -->
                <g id="apPalmTree">
                    <ellipse cx="0" cy="4" rx="11" ry="4" fill="#133d1f" opacity="0.45"/>
                    <path d="M -2,3 Q 0,-12 3,-24 L 6,-24 Q 4,-12 3,3 Z" fill="#8b5a2b" stroke="#241509" stroke-width="1.6"/>
                    <rect x="-1" y="-12" width="5" height="2" fill="#6b421f"/>
                    <rect x="0" y="-19" width="5" height="2" fill="#6b421f"/>
                    <path d="M 4,-24 Q -10,-32 -18,-22 Q -7,-22 4,-22 Z" fill="#1f8c3a" stroke="#0d2e17" stroke-width="1.4"/>
                    <path d="M 4,-24 Q -6,-38 3,-40 Q 6,-31 4,-24 Z" fill="#32b84c" stroke="#0d2e17" stroke-width="1.4"/>
                    <path d="M 4,-24 Q 18,-34 24,-22 Q 13,-22 4,-22 Z" fill="#29a643" stroke="#0d2e17" stroke-width="1.4"/>
                    <path d="M 4,-23 Q 16,-24 20,-13 Q 11,-17 4,-21 Z" fill="#187530" stroke="#0d2e17" stroke-width="1.4"/>
                    <path d="M 4,-23 Q -12,-23 -15,-12 Q -5,-17 4,-21 Z" fill="#187530" stroke="#0d2e17" stroke-width="1.4"/>
                    <circle cx="2" cy="-22" r="2.1" fill="#7c471f"/>
                    <circle cx="6" cy="-21" r="2.1" fill="#613514"/>
                </g>
            </defs>

            <!-- 1. CIELO, HORIZONTE TRAMADO Y PICO DEL TEIDE (EXTENDIDOS FULL-BLEED DE BORDE A BORDE) -->
            <rect x="-1600" y="-1000" width="4200" height="1148" fill="url(#apSkyGrad)"/>
            <rect x="-1600" y="68" width="4200" height="80" fill="url(#apSkyDither)"/>
            <rect x="-1600" y="144" width="4200" height="4" fill="#ddf4ff" opacity="0.9"/>

            <!-- Silueta del Pico del Teide con cumbre nevada y mar de nubes (horizonte superior izquierdo) -->
            <g aria-hidden="true">
                <!-- Ladera volcánica principal -->
                <polygon points="48,144 134,58 148,58 242,144" fill="#6c7da8" stroke="#36466d" stroke-width="2" stroke-linejoin="round"/>
                <!-- Cara iluminada izquierda -->
                <polygon points="48,144 134,58 141,58 122,144" fill="#8294bf" opacity="0.65"/>
                <!-- Sombra ladera derecha -->
                <polygon points="148,58 242,144 166,144" fill="#52628c" opacity="0.58"/>
                <!-- Cumbre nevada en estilo pixelado -->
                <polygon points="134,58 148,58 176,84 164,88 158,79 149,95 141,82 132,94 126,82 114,88 106,84"
                         fill="#f8fafc" stroke="#cbd5e1" stroke-width="1.2" stroke-linejoin="round"/>
                <!-- Surcos rocosos en la falda -->
                <line x1="142" y1="88" x2="152" y2="128" stroke="#47557a" stroke-width="2" opacity="0.65"/>
                <line x1="126" y1="90" x2="106" y2="128" stroke="#9eb0d6" stroke-width="2" opacity="0.55"/>
                <!-- Mar de nubes en la base del Teide (rematado suave a ambos lados para pantallas panorámicas) -->
                <path d="M -38,146 Q -22,134 0,128 Q 16,115 34,122 Q 48,108 68,120 Q 86,112 104,126 Q 120,122 136,134 Q 156,124 176,134 Q 198,120 220,128 Q 240,108 264,122 Q 282,118 296,132 Q 308,136 314,146 Z"
                      fill="#ffffff" stroke="#85bce3" stroke-width="2" stroke-linejoin="round"/>
                <path d="M -18,144 Q 40,132 82,142 Q 130,136 178,143 Q 232,130 296,144 Z"
                      fill="#dbeafe" opacity="0.7"/>
            </g>

            <!-- Nubes pixel-art esponjosas con deriva suave -->
            <g class="smw-ap-cloud" fill="#ffffff" stroke="#5aa5db" stroke-width="2">
                <path d="M 326,64 h 48 a 7,7 0 0 0 0,-12 h -4 a 11,11 0 0 0 -20,-8 a 9,9 0 0 0 -18,8 h -6 a 6,6 0 0 0 0,12 z"/>
            </g>
            <g class="smw-ap-cloud smw-ap-cloud--slow" fill="#ffffff" stroke="#5aa5db" stroke-width="2">
                <path d="M 554,60 h 44 a 7,7 0 0 0 0,-12 h -4 a 11,11 0 0 0 -20,-8 a 9,9 0 0 0 -17,8 h -3 a 6,6 0 0 0 0,12 z"/>
            </g>
            <g class="smw-ap-cloud" fill="#ffffff" stroke="#5aa5db" stroke-width="1.8" opacity="0.94">
                <path d="M 680,46 h 30 a 5,5 0 0 0 0,-9 h -3 a 8,8 0 0 0 -14,-5 a 7,7 0 0 0 -11,5 h -2 a 5,5 0 0 0 0,9 z"/>
            </g>
            <g class="smw-ap-cloud smw-ap-cloud--slow" fill="#ffffff" stroke="#5aa5db" stroke-width="1.6" opacity="0.9">
                <path d="M 810,114 h 28 a 5,5 0 0 0 0,-8 h -3 a 7,7 0 0 0 -13,-5 a 6,6 0 0 0 -10,5 h -2 a 4,4 0 0 0 0,8 z"/>
            </g>

            <!-- Sol pixel-art sonriente en zona superior derecha (bajo el HUD flotante para quedar siempre visible) -->
            <g class="smw-ap-sun" transform="translate(932, 74)" aria-hidden="true">
                <g fill="#fde047" stroke="#b45309" stroke-width="2">
                    <polygon points="0,-32 5,-22 -5,-22"/>
                    <polygon points="0,32 5,22 -5,22"/>
                    <polygon points="-32,0 -22,5 -22,-5"/>
                    <polygon points="32,0 22,5 22,-5"/>
                    <polygon points="-22,-22 -13,-19 -19,-13"/>
                    <polygon points="22,-22 19,-13 13,-19"/>
                    <polygon points="-22,22 -19,13 -13,19"/>
                    <polygon points="22,22 13,19 19,13"/>
                </g>
                <circle cx="0" cy="0" r="21" fill="#facc15" stroke="#b45309" stroke-width="2.4"/>
                <circle cx="-4" cy="-5" r="13" fill="#fef08a" opacity="0.55"/>
                <rect x="-8" y="-6" width="3.8" height="4.8" rx="1" fill="#451a03"/>
                <rect x="4.2" y="-6" width="3.8" height="4.8" rx="1" fill="#451a03"/>
                <rect x="-11.5" y="1" width="3.8" height="2.4" rx="1" fill="#f97316" opacity="0.72"/>
                <rect x="7.8" y="1" width="3.8" height="2.4" rx="1" fill="#f97316" opacity="0.72"/>
                <path d="M -7.5,4 Q 0,11.5 7.5,4" fill="none" stroke="#451a03" stroke-width="2.5" stroke-linecap="round"/>
            </g>
            <!-- Nubecita junto al sol -->
            <g class="smw-ap-cloud smw-ap-cloud--slow" fill="#ffffff" stroke="#5aa5db" stroke-width="2">
                <path d="M 930,104 h 48 a 7,7 0 0 0 0,-12 h -4 a 11,11 0 0 0 -20,-8 a 9,9 0 0 0 -18,8 h -6 a 6,6 0 0 0 0,12 z"/>
            </g>

            <!-- 2. OCÉANO ATLÁNTICO Y OLAS PIXELADAS (EXTENDIDOS FULL-BLEED DE BORDE A BORDE) -->
            <rect x="-1600" y="148" width="4200" height="1600" fill="url(#apOceanGrad)"/>
            <rect x="-1600" y="148" width="4200" height="1600" fill="url(#apOceanWaves)" class="smw-ap-wave"/>

            <!-- Destellos de oleaje 16-bit en el mar abierto -->
            <g fill="#60b5ff" opacity="0.46" class="smw-ap-wave" aria-hidden="true">
                <rect x="520" y="566" width="28" height="5" rx="2"/>
                <rect x="572" y="548" width="38" height="5" rx="2"/>
                <rect x="636" y="532" width="30" height="5" rx="2"/>
                <rect x="708" y="516" width="42" height="5" rx="2"/>
                <rect x="782" y="492" width="34" height="5" rx="2"/>
                <rect x="854" y="458" width="38" height="5" rx="2"/>
                <rect x="598" y="582" width="46" height="5" rx="2"/>
                <rect x="676" y="564" width="36" height="5" rx="2"/>
                <rect x="752" y="542" width="48" height="5" rx="2"/>
                <rect x="828" y="514" width="34" height="5" rx="2"/>
                <rect x="896" y="484" width="40" height="5" rx="2"/>
                <rect x="30" y="344" width="26" height="4" rx="2"/>
                <rect x="44" y="392" width="32" height="4" rx="2"/>
            </g>

            <!-- Espuma costera envolviendo toda la isla-aeródromo -->
            <path d="M 80,412
                     Q 78,342 126,262
                     Q 192,192 318,178
                     Q 480,164 624,186
                     Q 734,202 802,254
                     Q 916,256 952,312
                     Q 968,368 924,406
                     Q 876,422 830,418
                     Q 780,456 712,494
                     Q 668,546 574,562
                     Q 446,604 334,580
                     Q 202,526 112,448
                     Q 82,430 80,412 Z"
                  fill="#67d2ff" opacity="0.34"/>

            <!-- 3. BAHÍA TURQUESA Y CALA DE ARENA DORADA (ZONA DERECHA-INFERIOR) -->
            <!-- Agua turquesa de la bahía -->
            <path d="M 654,480
                     Q 694,412 778,402
                     Q 828,404 858,412
                     Q 818,468 748,504
                     Q 688,524 654,480 Z"
                  fill="url(#apCoveGrad)" opacity="0.88"/>
            <!-- Arena dorada en media luna -->
            <path d="M 616,464
                     Q 648,386 736,356
                     Q 792,350 854,398
                     Q 828,424 794,416
                     Q 754,396 710,420
                     Q 676,442 678,488
                     Q 642,498 616,464 Z"
                  fill="#f7d87c" stroke="#c89a3b" stroke-width="2.6" stroke-linejoin="round"/>
            <!-- Orilla blanca de espuma sobre la arena -->
            <path d="M 678,476 Q 684,432 722,414 Q 764,396 802,414 Q 828,420 848,404"
                  fill="none" stroke="#e0f7ff" stroke-width="4.5" stroke-linecap="round" opacity="0.9"/>

            <!-- 4. ACANTILADOS VOLCÁNICOS ISOMÉTRICOS DE LA ISLA -->
            <!-- Acantilado izquierdo y sur -->
            <path d="M 88,406
                     L 106,332
                     L 220,444
                     L 382,534
                     L 556,518
                     L 676,496
                     L 696,522
                     L 592,556
                     L 446,584
                     L 354,580
                     L 242,532
                     L 132,450
                     L 88,414 Z"
                  fill="#9b5c34" stroke="#181210" stroke-width="3" stroke-linejoin="round"/>
            <!-- Facetas de sombra volcánica en el acantilado sur -->
            <polygon points="104,424 140,452 138,396 106,368" fill="#7c4423" opacity="0.85"/>
            <polygon points="244,532 308,560 314,512 252,482" fill="#824926" opacity="0.85"/>
            <polygon points="444,584 522,566 520,524 446,540" fill="#764020" opacity="0.85"/>
            <polygon points="564,562 632,542 628,504 562,520" fill="#854a28" opacity="0.82"/>
            <!-- Peñascos volcánicos de relieve en el borde sur -->
            <polygon points="512,554 548,530 572,542 562,566 520,570" fill="#8f512c" stroke="#181210" stroke-width="2.4" stroke-linejoin="round"/>
            <!-- Acantilado este bajo la península de la diana -->
            <path d="M 730,364
                     Q 782,356 848,386
                     Q 914,382 940,322
                     L 948,360
                     Q 922,402 866,410
                     Q 808,392 752,374 Z"
                  fill="#834925" stroke="#181210" stroke-width="2.8" stroke-linejoin="round"/>
            <polygon points="894,394 926,374 934,390 904,406" fill="#a8683d" stroke="#181210" stroke-width="2" stroke-linejoin="round"/>

            <!-- 5. SILUETA PRINCIPAL VERDE ESMERALDA DEL AERÓDROMO -->
            <path d="M 104,334
                     Q 138,264 218,218
                     Q 318,180 462,184
                     Q 610,188 712,218
                     Q 766,238 800,266
                     Q 896,262 936,304
                     Q 948,342 908,370
                     Q 866,390 806,368
                     Q 752,346 710,372
                     Q 642,418 624,470
                     Q 648,494 676,496
                     Q 586,536 446,546
                     Q 324,540 218,452
                     Q 142,404 104,334 Z"
                  fill="url(#apGrassGrad)" stroke="#181210" stroke-width="3.8" stroke-linejoin="round"/>

            <!-- Sombras suaves sobre el césped para profundidad isométrica -->
            <path d="M 332,456 L 448,494 L 620,400 L 584,378 Z" fill="#1d7d30" opacity="0.34"/>
            <path d="M 186,362 L 266,404 L 318,374 L 246,336 Z" fill="#1e8032" opacity="0.32"/>

            <!-- 6. RED DE CAMINOS Y ACCESOS DE ARENA 16-BIT -->
            <g fill="none" stroke-linecap="round" stroke-linejoin="round">
                <!-- Borde arena oscura -->
                <path d="M 164,348 Q 160,378 214,404 L 304,454 Q 368,522 478,510 Q 596,500 608,434 Q 638,372 728,334 Q 768,318 812,320"
                      stroke="#b59452" stroke-width="22"/>
                <path d="M 294,400 L 386,348 Q 422,324 472,322 L 588,260"
                      stroke="#b59452" stroke-width="18"/>
                <path d="M 526,258 L 574,284"
                      stroke="#b59452" stroke-width="24"/>
                <!-- Relleno arena cálida -->
                <path d="M 164,348 Q 160,378 214,404 L 304,454 Q 368,522 478,510 Q 596,500 608,434 Q 638,372 728,334 Q 768,318 812,320"
                      stroke="#edd697" stroke-width="15"/>
                <path d="M 294,400 L 386,348 Q 422,324 472,322 L 588,260"
                      stroke="#edd697" stroke-width="12"/>
                <path d="M 526,258 L 574,284"
                      stroke="#edd697" stroke-width="18"/>
            </g>

            <!-- Marcadores de ruta 16-bit sobre los caminos -->
            <g aria-hidden="true">
                <circle cx="352" cy="494" r="6.5" fill="#facc15" stroke="#11162b" stroke-width="2.2"/>
                <circle cx="490" cy="500" r="6.5" fill="#ef4444" stroke="#11162b" stroke-width="2.2"/>
                <circle cx="598" cy="480" r="6.5" fill="#ef4444" stroke="#11162b" stroke-width="2.2"/>
                <circle cx="654" cy="390" r="6.5" fill="#facc15" stroke="#11162b" stroke-width="2.2"/>
                <circle cx="370" cy="370" r="6.5" fill="#ef4444" stroke="#11162b" stroke-width="2.2"/>
                <circle cx="484" cy="320" r="6.5" fill="#ef4444" stroke="#11162b" stroke-width="2.2"/>
                <circle cx="574" cy="274" r="6.5" fill="#facc15" stroke="#11162b" stroke-width="2.2"/>
            </g>

            <!-- 7. PISTA DE DESPEGUE 08 Y CALLE DE RODAJE -->
            <g id="ap-runway">
                <!-- Borde oscuro/pavimento de pista -->
                <polygon points="356,448 732,232 794,268 418,484"
                         fill="#2a3342" stroke="#111622" stroke-width="3" stroke-linejoin="round"/>
                <!-- Calle de rodaje hacia la plataforma del hangar -->
                <polygon points="564,328 594,311 634,334 604,351"
                         fill="#2a3342"/>
                <!-- Asfalto interior -->
                <polygon points="365,448 731,238 785,268 419,478"
                         fill="#374357"/>
                <!-- Líneas laterales blancas -->
                <line x1="368" y1="446" x2="730" y2="239" stroke="#e2e8f0" stroke-width="2" opacity="0.82"/>
                <line x1="418" y1="476" x2="782" y2="268" stroke="#e2e8f0" stroke-width="2" opacity="0.82"/>
                <!-- Marcas de umbral (piano keys) cabecera inferior 08 -->
                <g stroke="#f8fafc" stroke-width="3.2" stroke-linecap="butt">
                    <line x1="380" y1="446" x2="404" y2="432"/>
                    <line x1="388" y1="451" x2="412" y2="437"/>
                    <line x1="396" y1="456" x2="420" y2="442"/>
                    <line x1="404" y1="461" x2="428" y2="447"/>
                    <line x1="412" y1="466" x2="436" y2="452"/>
                    <line x1="420" y1="471" x2="444" y2="457"/>
                </g>
                <!-- Número de pista 08 en perspectiva -->
                <g transform="translate(442, 434) rotate(-30) skewX(30)" aria-hidden="true">
                    <text x="0" y="0" text-anchor="middle" fill="#f8fafc" font-family="Courier New, monospace" font-size="20" font-weight="800" letter-spacing="1">08</text>
                </g>
                <!-- Línea central discontinua -->
                <line x1="468" y1="418" x2="718" y2="275" stroke="#f8fafc" stroke-width="3" stroke-dasharray="14 14" stroke-linecap="round"/>
                <!-- Marcas de umbral cabecera superior 26 -->
                <g stroke="#f8fafc" stroke-width="3.2" stroke-linecap="butt">
                    <line x1="704" y1="260" x2="728" y2="246"/>
                    <line x1="712" y1="265" x2="736" y2="251"/>
                    <line x1="720" y1="270" x2="744" y2="256"/>
                    <line x1="728" y1="275" x2="752" y2="261"/>
                    <line x1="736" y1="280" x2="760" y2="266"/>
                    <line x1="744" y1="285" x2="768" y2="271"/>
                </g>
                <!-- Luces laterales de pista con suave parpadeo secuencial -->
                <g aria-hidden="true">
                    <?php foreach ($runwayLights as [$lx, $ly, $lPhase]): ?>
                        <circle cx="<?= $lx ?>" cy="<?= $ly ?>" r="3.4"
                                fill="#fde047" stroke="#713f12" stroke-width="1.2"
                                class="smw-ap-runway-light smw-ap-runway-light--<?= $lPhase ?>"/>
                    <?php endforeach; ?>
                </g>
            </g>

            <!-- Manga de viento (windsock) naranja y blanca junto a la pista -->
            <g transform="translate(524, 424)" aria-hidden="true">
                <ellipse cx="0" cy="44" rx="7" ry="3" fill="#186026" opacity="0.5"/>
                <line x1="0" y1="44" x2="0" y2="0" stroke="#1e293b" stroke-width="3"/>
                <line x1="0" y1="2" x2="5" y2="2" stroke="#64748b" stroke-width="2"/>
                <g class="smw-ap-windsock">
                    <polygon points="4,-3 34,11 32,20 4,11" fill="#f97316" stroke="#1c1917" stroke-width="1.8" stroke-linejoin="round"/>
                    <polygon points="12,1 20,4 19,15 11,13" fill="#ffffff"/>
                    <polygon points="26,7 31,9 30,19 25,17" fill="#ffffff"/>
                </g>
            </g>

            <!-- 8. AVIONETA 16-BIT ORIGINAL DE MARTA EN LA PISTA (AMARILLA Y ROJA) -->
            <g transform="translate(544, 362)" aria-hidden="true">
                <!-- Sombra sobre el asfalto -->
                <ellipse cx="0" cy="18" rx="32" ry="11" fill="#0f172a" opacity="0.45"/>
                <!-- Tren de aterrizaje -->
                <line x1="-10" y1="10" x2="-12" y2="18" stroke="#1e293b" stroke-width="2.2"/>
                <line x1="4" y1="12" x2="4" y2="20" stroke="#1e293b" stroke-width="2.2"/>
                <circle cx="-12" cy="19" r="3.2" fill="#0f172a" stroke="#94a3b8" stroke-width="1"/>
                <circle cx="4" cy="21" r="3.2" fill="#0f172a" stroke="#94a3b8" stroke-width="1"/>
                <!-- Cola y estabilizador -->
                <polygon points="16,-8 30,-20 34,-14 24,-2" fill="#ef4444" stroke="#181210" stroke-width="1.8" stroke-linejoin="round"/>
                <polygon points="20,-4 36,-4 34,2 18,0" fill="#facc15" stroke="#181210" stroke-width="1.6" stroke-linejoin="round"/>
                <!-- Fuselaje rojo y amarillo -->
                <polygon points="-28,6 16,-10 24,-4 -18,14" fill="#ef4444" stroke="#181210" stroke-width="2" stroke-linejoin="round"/>
                <polygon points="-24,4 14,-10 18,-6 -20,8" fill="#facc15" stroke="#181210" stroke-width="1.6" stroke-linejoin="round"/>
                <!-- Cabina acristalada -->
                <polygon points="-14,-1 2,-7 6,-2 -10,4" fill="#7dd3fc" stroke="#0f172a" stroke-width="1.5"/>
                <!-- Ala alta amarilla en perspectiva isométrica -->
                <polygon points="-40,-10 -28,-16 30,10 20,17" fill="#fde047" stroke="#181210" stroke-width="2.2" stroke-linejoin="round"/>
                <line x1="-30" y1="-10" x2="22" y2="12" stroke="#ef4444" stroke-width="2.4"/>
                <!-- Morrito y hélice brillante -->
                <circle cx="-25" cy="9" r="3.2" fill="#fef08a" stroke="#181210" stroke-width="1.5"/>
                <ellipse cx="-29" cy="11" rx="2.6" ry="9" transform="rotate(-24 -29 11)" fill="#ffffff" opacity="0.82" stroke="#38bdf8" stroke-width="1"/>
            </g>

            <!-- 9. HANGAR PILOTWINGS Y EDIFICIO DE SERVICIO -->
            <g id="ap-hangar">
                <!-- Sombra base -->
                <polygon points="444,244 516,282 584,242 584,232 444,228" fill="#133d1f" opacity="0.42"/>
                <!-- Lateral izquierdo del hangar con franja azul/dorada -->
                <polygon points="444,200 516,240 516,278 444,238"
                         fill="#4e6b9c" stroke="#141824" stroke-width="2.4" stroke-linejoin="round"/>
                <polygon points="444,218 516,258 516,267 444,227" fill="#facc15"/>
                <!-- Techo abovedado semicircular metálico -->
                <path d="M 444,200
                         C 448,162 496,144 532,164
                         L 580,192
                         C 554,180 518,200 516,240 Z"
                      fill="url(#apHangarRoofGrad)" stroke="#141824" stroke-width="2.6" stroke-linejoin="round"/>
                <!-- Costillas de chapa metálica sobre el arco -->
                <g fill="none" stroke="#475569" stroke-width="1.4" opacity="0.65">
                    <path d="M 458,208 C 464,174 504,158 538,176"/>
                    <path d="M 474,217 C 480,183 518,167 552,185"/>
                    <path d="M 490,226 C 496,192 532,176 566,194"/>
                    <path d="M 504,234 C 510,200 546,184 578,202"/>
                </g>
                <!-- Fachada frontal con puertas abiertas -->
                <path d="M 516,240 C 518,200 554,180 580,192 L 580,242 L 516,278 Z"
                      fill="#7f93ad" stroke="#141824" stroke-width="2.6" stroke-linejoin="round"/>
                <polygon points="516,258 580,222 580,230 516,266" fill="#facc15"/>
                <!-- Apertura interior del hangar -->
                <polygon points="528,270 528,232 570,208 570,246" fill="#1f2937" stroke="#0f172a" stroke-width="2"/>
                <polygon points="528,270 546,260 546,222 528,232" fill="#334155"/>
                <!-- Pequeña estrella dorada original SMW sobre el dintel -->
                <text x="550" y="216" text-anchor="middle" fill="#fde047" stroke="#713f12" stroke-width="0.6" font-size="12" font-weight="700">★</text>

                <!-- Caseta técnica anexa al hangar -->
                <polygon points="442,262 466,276 490,262 466,248" fill="#cbd5e1" stroke="#141824" stroke-width="2" stroke-linejoin="round"/>
                <polygon points="442,262 466,276 466,294 442,280" fill="#d6c5a3" stroke="#141824" stroke-width="2" stroke-linejoin="round"/>
                <polygon points="466,276 490,262 490,280 466,294" fill="#b8a582" stroke="#141824" stroke-width="2" stroke-linejoin="round"/>
                <rect x="449" y="271" width="6" height="8" fill="#38bdf8" stroke="#1e293b" stroke-width="1"/>
                <rect x="474" y="274" width="6" height="12" fill="#475569" stroke="#1e293b" stroke-width="1"/>
            </g>

            <!-- 10. TORRE DE CONTROL TFN -->
            <g id="ap-control-tower">
                <!-- Sombra base -->
                <ellipse cx="414" cy="278" rx="22" ry="9" fill="#133d1f" opacity="0.48"/>
                <!-- Fuste izquierdo soleado -->
                <polygon points="392,190 418,204 418,278 392,264"
                         fill="#e0bd8c" stroke="#1a1410" stroke-width="2.4" stroke-linejoin="round"/>
                <!-- Fuste derecho sombreado -->
                <polygon points="418,204 434,194 434,268 418,278"
                         fill="#ba9360" stroke="#1a1410" stroke-width="2.4" stroke-linejoin="round"/>
                <!-- Ventanas verticales del fuste -->
                <rect x="422" y="212" width="5" height="9" fill="#334155"/>
                <rect x="422" y="228" width="5" height="9" fill="#334155"/>
                <rect x="422" y="244" width="5" height="9" fill="#334155"/>
                <rect x="422" y="259" width="6" height="12" fill="#475569"/>
                <!-- Collarín base de cabina -->
                <polygon points="384,180 418,198 440,184 434,194 418,204 392,190"
                         fill="#c99e6b" stroke="#1a1410" stroke-width="2" stroke-linejoin="round"/>
                <!-- Cabina panorámica acristalada -->
                <polygon points="380,152 418,172 418,196 386,180"
                         fill="#4cd4ff" stroke="#1a1410" stroke-width="2.4" stroke-linejoin="round"/>
                <polygon points="418,172 442,158 438,184 418,196"
                         fill="#22a8e6" stroke="#1a1410" stroke-width="2.4" stroke-linejoin="round"/>
                <!-- Parteluces de la cabina -->
                <line x1="396" y1="160" x2="398" y2="186" stroke="#0c4a6e" stroke-width="1.8"/>
                <line x1="408" y1="166" x2="409" y2="191" stroke="#0c4a6e" stroke-width="1.8"/>
                <line x1="429" y1="165" x2="428" y2="190" stroke="#0c4a6e" stroke-width="1.8"/>
                <!-- Techo de la cabina -->
                <polygon points="380,152 406,138 442,158 418,172"
                         fill="#f3d4a4" stroke="#1a1410" stroke-width="2.4" stroke-linejoin="round"/>
                <polygon points="388,152 406,143 434,158 418,166"
                         fill="#d9ad74"/>
                <!-- Antena izquierda con luz baliza -->
                <line x1="390" y1="148" x2="390" y2="112" stroke="#1e293b" stroke-width="2.4"/>
                <circle cx="390" cy="111" r="2.8" fill="#ef4444" class="smw-ap-radar-beacon"/>
                <!-- Radar parabólico giratorio/destellante -->
                <g transform="translate(414, 148)" aria-hidden="true">
                    <rect x="-4" y="-12" width="8" height="12" fill="#94a3b8" stroke="#1e293b" stroke-width="1.8"/>
                    <g class="smw-ap-radar">
                        <ellipse cx="0" cy="-22" rx="13" ry="11" fill="#f8fafc" stroke="#1e293b" stroke-width="2.2"/>
                        <path d="M -8,-25 Q 0,-15 8,-25" fill="none" stroke="#dc2626" stroke-width="2"/>
                        <line x1="0" y1="-22" x2="8" y2="-30" stroke="#dc2626" stroke-width="2"/>
                        <circle cx="9" cy="-31" r="2.2" fill="#ef4444"/>
                    </g>
                </g>
            </g>

            <!-- 11. TERMINAL DE LLEGADAS · TENERIFE SUR -->
            <g id="ap-terminal">
                <!-- Sombra base -->
                <polygon points="154,328 248,392 414,304 406,292 156,312" fill="#133d1f" opacity="0.4"/>

                <!-- Ala trasera izquierda -->
                <polygon points="158,292 198,316 198,348 158,324"
                         fill="#d89460" stroke="#1e140e" stroke-width="2.4" stroke-linejoin="round"/>
                <polygon points="158,292 204,266 244,290 198,316"
                         fill="#e0894a" stroke="#1e140e" stroke-width="2.4" stroke-linejoin="round"/>
                <rect x="170" y="314" width="16" height="16" fill="#38bdf8" stroke="#1e3a5f" stroke-width="1.4"/>

                <!-- Cuerpo central y ala derecha de la terminal -->
                <polygon points="198,248 308,196 408,244 298,298"
                         fill="#e0894a" stroke="#1e140e" stroke-width="2.6" stroke-linejoin="round"/>
                <!-- Techo pabellón elevado central -->
                <polygon points="246,246 306,214 360,242 300,274"
                         fill="#ec9b5e" stroke="#1e140e" stroke-width="2.4" stroke-linejoin="round"/>
                <!-- Faldón frontal fachada derecha acristalada -->
                <polygon points="300,274 408,244 408,298 300,356"
                         fill="#38bdf8" stroke="#1e140e" stroke-width="2.6" stroke-linejoin="round"/>
                <!-- Reflejos diagonales y montantes en ventanales derechos -->
                <polygon points="308,278 398,252 398,294 308,342" fill="#7dd3fc" opacity="0.52"/>
                <g stroke="#1e3a5f" stroke-width="1.6">
                    <line x1="326" y1="268" x2="326" y2="342"/>
                    <line x1="348" y1="262" x2="348" y2="330"/>
                    <line x1="370" y1="255" x2="370" y2="318"/>
                    <line x1="390" y1="249" x2="390" y2="307"/>
                    <line x1="300" y1="312" x2="408" y2="269"/>
                </g>

                <!-- Pabellón delantero izquierdo acristalado -->
                <polygon points="196,304 252,272 304,302 248,334"
                         fill="#e79456" stroke="#1e140e" stroke-width="2.6" stroke-linejoin="round"/>
                <!-- Cara izquierda acristalada -->
                <polygon points="196,304 248,334 248,386 196,356"
                         fill="#2ca8e8" stroke="#1e140e" stroke-width="2.6" stroke-linejoin="round"/>
                <!-- Cara derecha acristalada del pabellón delantero -->
                <polygon points="248,334 304,302 304,354 248,386"
                         fill="#5cc8ff" stroke="#1e140e" stroke-width="2.6" stroke-linejoin="round"/>
                <!-- Montantes de ventanas delanteras -->
                <g stroke="#1e3a5f" stroke-width="1.6">
                    <line x1="214" y1="315" x2="214" y2="366"/>
                    <line x1="232" y1="325" x2="232" y2="376"/>
                    <line x1="196" y1="330" x2="248" y2="360"/>
                    <line x1="266" y1="324" x2="266" y2="375"/>
                    <line x1="284" y1="313" x2="284" y2="364"/>
                    <line x1="248" y1="360" x2="304" y2="328"/>
                </g>

                <!-- Marquesina de la Puerta de LLEGADAS -->
                <g id="ap-arrivals-portico">
                    <!-- Columnas de entrada -->
                    <rect x="336" y="346" width="5" height="28" fill="#cbd5e1" stroke="#1e140e" stroke-width="1.6"/>
                    <rect x="374" y="324" width="5" height="28" fill="#94a3b8" stroke="#1e140e" stroke-width="1.6"/>
                    <!-- Interior sombreado de la puerta automática -->
                    <polygon points="310,334 338,348 338,370 310,354" fill="#1e293b" stroke="#0f172a" stroke-width="1.6"/>
                    <polygon points="316,340 332,349 332,366 316,357" fill="#38bdf8" opacity="0.55"/>
                    <!-- Techo de la marquesina -->
                    <polygon points="306,332 346,308 382,326 340,350"
                             fill="#f3e5c8" stroke="#1e140e" stroke-width="2.2" stroke-linejoin="round"/>
                    <!-- Friso frontal izquierdo -->
                    <polygon points="306,332 340,350 340,360 306,342"
                             fill="#d9c6a3" stroke="#1e140e" stroke-width="2" stroke-linejoin="round"/>
                    <!-- Friso frontal derecho con rótulo LLEGADAS -->
                    <polygon points="340,350 382,326 382,338 340,362"
                             fill="#fef3c7" stroke="#1e140e" stroke-width="2" stroke-linejoin="round"/>
                    <g transform="translate(361, 347) rotate(-30) skewX(-28)">
                        <text x="0" y="0" text-anchor="middle" fill="#181210" font-family="Courier New, monospace" font-size="8.2" font-weight="800" letter-spacing="0.4">LLEGADAS</text>
                    </g>
                </g>

                <!-- Carritos de equipaje junto a la terminal -->
                <g transform="translate(390, 326)" aria-hidden="true">
                    <!-- Carrito 1 -->
                    <rect x="0" y="0" width="18" height="12" fill="#94a3b8" stroke="#1e293b" stroke-width="1.5"/>
                    <rect x="2" y="-7" width="8" height="8" fill="#38bdf8" stroke="#1e293b" stroke-width="1.2"/>
                    <rect x="10" y="-5" width="7" height="6" fill="#facc15" stroke="#1e293b" stroke-width="1.2"/>
                    <circle cx="4" cy="14" r="2.2" fill="#0f172a"/>
                    <circle cx="15" cy="14" r="2.2" fill="#0f172a"/>
                    <!-- Carrito 2 -->
                    <g transform="translate(22, -10)">
                        <rect x="0" y="0" width="18" height="12" fill="#94a3b8" stroke="#1e293b" stroke-width="1.5"/>
                        <rect x="2" y="-8" width="9" height="9" fill="#ef4444" stroke="#1e293b" stroke-width="1.2"/>
                        <rect x="11" y="-5" width="6" height="6" fill="#22c55e" stroke="#1e293b" stroke-width="1.2"/>
                        <circle cx="4" cy="14" r="2.2" fill="#0f172a"/>
                        <circle cx="15" cy="14" r="2.2" fill="#0f172a"/>
                    </g>
                </g>
            </g>

            <!-- 12. FARO COSTERO Y MUELLE DE MADERA EN LA BAHÍA -->
            <g aria-hidden="true">
                <!-- Muelle de madera en forma de T sobre el agua turquesa -->
                <g transform="translate(682, 468)">
                    <!-- Pilotes en el agua -->
                    <rect x="24" y="20" width="4" height="12" fill="#4a2810"/>
                    <rect x="52" y="6" width="4" height="12" fill="#4a2810"/>
                    <rect x="82" y="24" width="4" height="14" fill="#4a2810"/>
                    <rect x="106" y="14" width="4" height="14" fill="#4a2810"/>
                    <!-- Pasarela principal -->
                    <polygon points="0,16 54,-14 68,-6 14,24" fill="#b47138" stroke="#241509" stroke-width="2" stroke-linejoin="round"/>
                    <!-- Brazo en T -->
                    <polygon points="44,-4 58,-12 114,18 100,26" fill="#c47e42" stroke="#241509" stroke-width="2" stroke-linejoin="round"/>
                    <!-- Tablas de madera -->
                    <line x1="12" y1="10" x2="24" y2="17" stroke="#5c3314" stroke-width="1.5"/>
                    <line x1="24" y1="3" x2="36" y2="10" stroke="#5c3314" stroke-width="1.5"/>
                    <line x1="36" y1="-4" x2="48" y2="3" stroke="#5c3314" stroke-width="1.5"/>
                    <line x1="68" y1="1" x2="58" y2="8" stroke="#5c3314" stroke-width="1.5"/>
                    <line x1="82" y1="8" x2="72" y2="15" stroke="#5c3314" stroke-width="1.5"/>
                    <line x1="96" y1="15" x2="86" y2="22" stroke="#5c3314" stroke-width="1.5"/>
                </g>

                <!-- Faro costero en el cabo de la cala -->
                <g transform="translate(660, 464)">
                    <ellipse cx="0" cy="24" rx="14" ry="5" fill="#185926" opacity="0.42"/>
                    <polygon points="-10,22 -6,-12 6,-12 10,22" fill="#f8fafc" stroke="#1e140e" stroke-width="2.2" stroke-linejoin="round"/>
                    <polygon points="-9,12 9,12 8,3 -8,3" fill="#b08968"/>
                    <polygon points="-7,-4 7,-4 6,-11 -6,-11" fill="#b08968"/>
                    <rect x="-8" y="-16" width="16" height="4" fill="#cbd5e1" stroke="#1e140e" stroke-width="1.6"/>
                    <!-- Linterna del faro -->
                    <rect x="-6" y="-24" width="12" height="8" fill="#fef08a" stroke="#1e140e" stroke-width="1.8"/>
                    <polygon points="-8,-24 0,-32 8,-24" fill="#7c4a26" stroke="#1e140e" stroke-width="1.8" stroke-linejoin="round"/>
                </g>
            </g>

            <!-- 13. GRAN DIANA DE ATERRIZAJE PILOTWINGS (ZONA DERECHA) -->
            <g transform="translate(856, 314)" aria-hidden="true">
                <!-- Base / espesor dorado de la plataforma -->
                <ellipse cx="0" cy="6" rx="64" ry="37" fill="#9c701b" stroke="#1a120b" stroke-width="2.8"/>
                <!-- Borde exterior dorado -->
                <ellipse cx="0" cy="0" rx="64" ry="36" fill="#f2c44d" stroke="#1a120b" stroke-width="2.4"/>
                <!-- Anillos concéntricos rojo / blanco / rojo / blanco / centro dorado -->
                <ellipse cx="0" cy="0" rx="54" ry="30" fill="#dc2626"/>
                <ellipse cx="0" cy="0" rx="42" ry="23.5" fill="#ffffff"/>
                <ellipse cx="0" cy="0" rx="30" ry="16.8" fill="#dc2626"/>
                <ellipse cx="0" cy="0" rx="18" ry="10.2" fill="#ffffff"/>
                <ellipse cx="0" cy="0" rx="9" ry="5.2" fill="#facc15" stroke="#92400e" stroke-width="1.2"/>
                <text x="0" y="3" text-anchor="middle" fill="#92400e" font-size="9" font-weight="800">★</text>
            </g>

            <!-- 14. RUTA AÉREA SUGERIDA (VISUAL SIN BLOQUEO), AROS DORADOS Y PARACAIDISTA -->
            <g aria-hidden="true">
                <!-- Halo suave del arco aéreo -->
                <path d="M 626,238 Q 758,84 856,308"
                      fill="none" stroke="#fef08a" stroke-width="10" stroke-linecap="round" opacity="0.28"/>
                <!-- Ruta punteada amarilla/blanca 16-bit -->
                <path d="M 626,238 Q 758,84 856,308"
                      fill="none" stroke="#fde047" stroke-width="5.5" stroke-dasharray="11 9" stroke-linecap="round"/>
                <path d="M 626,238 Q 758,84 856,308"
                      fill="none" stroke="#ffffff" stroke-width="2.6" stroke-dasharray="5 15" stroke-linecap="round"/>

                <!-- 3 Aros dorados flotando en perspectiva sobre la bahía -->
                <g transform="translate(696, 148)">
                    <g class="smw-ap-ring smw-ap-ring--1">
                        <ellipse cx="0" cy="0" rx="11" ry="21" fill="none" stroke="#713f12" stroke-width="7.5"/>
                        <ellipse cx="0" cy="0" rx="11" ry="21" fill="none" stroke="#facc15" stroke-width="4.5"/>
                        <ellipse cx="-2" cy="-2" rx="9" ry="18" fill="none" stroke="#fef9c3" stroke-width="1.4" opacity="0.8"/>
                    </g>
                </g>
                <g transform="translate(752, 128)">
                    <g class="smw-ap-ring smw-ap-ring--2">
                        <ellipse cx="0" cy="0" rx="11" ry="21" fill="none" stroke="#713f12" stroke-width="7.5"/>
                        <ellipse cx="0" cy="0" rx="11" ry="21" fill="none" stroke="#facc15" stroke-width="4.5"/>
                        <ellipse cx="-2" cy="-2" rx="9" ry="18" fill="none" stroke="#fef9c3" stroke-width="1.4" opacity="0.8"/>
                    </g>
                </g>
                <g transform="translate(804, 156)">
                    <g class="smw-ap-ring smw-ap-ring--3">
                        <ellipse cx="0" cy="0" rx="11" ry="21" fill="none" stroke="#713f12" stroke-width="7.5"/>
                        <ellipse cx="0" cy="0" rx="11" ry="21" fill="none" stroke="#facc15" stroke-width="4.5"/>
                        <ellipse cx="-2" cy="-2" rx="9" ry="18" fill="none" stroke="#fef9c3" stroke-width="1.4" opacity="0.8"/>
                    </g>
                </g>

                <!-- Pequeño paracaídas pixel-art descendiendo suavemente sobre la bahía -->
                <g transform="translate(848, 204)">
                    <g class="smw-ap-chute">
                        <!-- Cuerdas del paracaídas -->
                        <line x1="-15" y1="2" x2="-3" y2="20" stroke="#f8fafc" stroke-width="1.2"/>
                        <line x1="-5" y1="2" x2="-1" y2="20" stroke="#f8fafc" stroke-width="1.2"/>
                        <line x1="5" y1="2" x2="1" y2="20" stroke="#f8fafc" stroke-width="1.2"/>
                        <line x1="15" y1="2" x2="3" y2="20" stroke="#f8fafc" stroke-width="1.2"/>
                        <!-- Vela multicolor 16-bit -->
                        <path d="M -18,2 A 18,16 0 0 1 18,2 Z" fill="#ef4444" stroke="#181210" stroke-width="1.8"/>
                        <path d="M -10,2 A 11,16 0 0 1 10,2 Z" fill="#facc15"/>
                        <path d="M 3,2 A 14,16 0 0 1 18,2 Z" fill="#22c55e" stroke="#181210" stroke-width="1.2"/>
                        <path d="M -18,2 A 18,16 0 0 1 18,2 Z" fill="none" stroke="#181210" stroke-width="1.8"/>
                        <!-- Pequeño paracaidista pixel-art -->
                        <circle cx="0" cy="21" r="3.2" fill="#f6cfa9" stroke="#181210" stroke-width="1.2"/>
                        <rect x="-3" y="24" width="6" height="7" rx="1" fill="#38bdf8" stroke="#181210" stroke-width="1.2"/>
                        <line x1="-2" y1="31" x2="-3" y2="36" stroke="#1e293b" stroke-width="1.8"/>
                        <line x1="2" y1="31" x2="3" y2="36" stroke="#1e293b" stroke-width="1.8"/>
                    </g>
                </g>
            </g>

            <!-- 15. PALMERAS CANARIAS -->
            <?php foreach ($palms as [$px, $py, $pscale]): ?>
                <use href="#apPalmTree" transform="translate(<?= $px ?>, <?= $py ?>) scale(<?= $pscale ?>)"/>
            <?php endforeach; ?>

            <!-- 16. EASTER EGG SECRETO CLICABLE — PADRE E HIJO EN LA PUERTA DE LLEGADAS (100% SVG 16-BIT) -->
            <!-- Integrado a escala arquitectónica sutil (24u padre / 19u hijo) sin icono ni cartel indicador -->
            <a href="#smw-mission-poi-panel"
               role="button"
               class="smw-map-easter-egg smw-ap-easter-egg"
               data-poi-id="arrivals-welcome"
               data-poi-icon="👋"
               data-poi-title="Llegadas · Comité de Bienvenida"
               data-poi-message="Bienvenid@, esperamos que te diviertas!"
               aria-label="Saludar a las dos personas en la puerta de llegadas">
                <g transform="translate(310, 382)">
                    <!-- Área táctil/clicable ampliada invisible (>= 36x36 unidades SVG) para pulsar cómodamente en móvil -->
                    <rect x="-9" y="-7" width="44" height="40" rx="6" fill="transparent"/>

                    <!-- Sombras sutiles en el suelo -->
                    <ellipse cx="5" cy="24.5" rx="6" ry="2.1" fill="#183d1f" opacity="0.4"/>
                    <ellipse cx="18.5" cy="24.5" rx="5" ry="1.9" fill="#183d1f" opacity="0.4"/>

                    <!-- PADRE (45 años, 24u de altura, a la izquierda) -->
                    <g>
                        <!-- Brazo izquierdo levantado saludando suavemente -->
                        <g transform="translate(0.5, 10.5)">
                            <g class="smw-ap-wave-arm">
                                <rect x="-3.4" y="-4.5" width="2.4" height="5.5" rx="1" fill="#f8fafc" stroke="#1c1917" stroke-width="0.6"/>
                                <rect x="-3.6" y="-6.2" width="2.6" height="2.4" rx="0.8" fill="#f5cba7" stroke="#1c1917" stroke-width="0.5"/>
                            </g>
                        </g>
                        <!-- Brazo derecho relajado -->
                        <rect x="8.8" y="10.2" width="2.1" height="5.6" rx="0.8" fill="#f5cba7" stroke="#1c1917" stroke-width="0.5"/>
                        <!-- Piernas y pantalón oscuro -->
                        <rect x="1.8" y="17.2" width="2.9" height="5.4" fill="#273244" stroke="#111827" stroke-width="0.5"/>
                        <rect x="5.2" y="17.2" width="2.9" height="5.4" fill="#273244" stroke="#111827" stroke-width="0.5"/>
                        <!-- Zapatos oscuros -->
                        <rect x="1.4" y="22.4" width="3.3" height="1.6" rx="0.5" fill="#18181b"/>
                        <rect x="5.2" y="22.4" width="3.3" height="1.6" rx="0.5" fill="#18181b"/>
                        <!-- Camiseta blanca con franja inferior de rayas horizontales azules -->
                        <rect x="1.2" y="9.4" width="7.6" height="8.0" rx="1" fill="#f8fafc" stroke="#1c1917" stroke-width="0.65"/>
                        <rect x="1.5" y="13.2" width="7.0" height="1.1" fill="#2563eb"/>
                        <rect x="1.5" y="14.9" width="7.0" height="1.1" fill="#1d4ed8"/>
                        <rect x="1.5" y="16.4" width="7.0" height="0.8" fill="#2563eb"/>
                        <!-- Cabeza con piel cálida clara -->
                        <rect x="1.6" y="1.6" width="6.8" height="7.4" rx="2.2" fill="#f5cba7" stroke="#1c1917" stroke-width="0.65"/>
                        <!-- Pelo corto castaño oscuro con entradas sutiles -->
                        <path d="M 1.6,4.2 L 1.6,2.8 Q 2.4,1.3 5.0,1.3 Q 7.6,1.3 8.4,2.8 L 8.4,4.2 L 7.4,3.3 L 6.6,2.7 L 5.0,2.5 L 3.4,2.7 L 2.6,3.3 Z"
                              fill="#3d2415"/>
                        <!-- Ojos pixel -->
                        <rect x="3.2" y="4.5" width="1.1" height="1.1" fill="#1c1917"/>
                        <rect x="5.7" y="4.5" width="1.1" height="1.1" fill="#1c1917"/>
                        <!-- Barba oscura recortada con un toque grisáceo sutil -->
                        <path d="M 1.8,6.6 L 2.8,6.8 L 3.8,7.4 L 6.2,7.4 L 7.2,6.8 L 8.2,6.6 L 8.0,8.2 Q 5.0,9.4 2.0,8.2 Z"
                              fill="#3a2316"/>
                        <rect x="3.0" y="7.6" width="0.9" height="0.7" fill="#9ca3af" opacity="0.85"/>
                        <rect x="6.1" y="7.8" width="0.8" height="0.6" fill="#9ca3af" opacity="0.8"/>
                        <!-- Sonrisa amable -->
                        <rect x="4.1" y="7.1" width="1.8" height="0.7" rx="0.3" fill="#fef3c7"/>
                    </g>

                    <!-- HIJO (13 años, 19u de altura, justo a su lado derecho) -->
                    <g transform="translate(13.5, 5)">
                        <!-- Brazos -->
                        <rect x="0.2" y="7.8" width="1.8" height="4.8" rx="0.7" fill="#f6cfa9" stroke="#1c1917" stroke-width="0.5"/>
                        <rect x="8.0" y="7.8" width="1.8" height="4.8" rx="0.7" fill="#f6cfa9" stroke="#1c1917" stroke-width="0.5"/>
                        <!-- Piernas y pantalón oscuro -->
                        <rect x="2.1" y="13.4" width="2.6" height="4.3" fill="#1f2937" stroke="#111827" stroke-width="0.5"/>
                        <rect x="5.2" y="13.4" width="2.6" height="4.3" fill="#1f2937" stroke="#111827" stroke-width="0.5"/>
                        <!-- Zapatillas -->
                        <rect x="1.8" y="17.6" width="3.0" height="1.4" rx="0.5" fill="#18181b"/>
                        <rect x="5.2" y="17.6" width="3.0" height="1.4" rx="0.5" fill="#18181b"/>
                        <!-- Camiseta azul marino con diminuto detalle blanco en el pecho -->
                        <rect x="1.6" y="7.2" width="6.8" height="6.4" rx="1" fill="#1e3a6e" stroke="#0f172a" stroke-width="0.65"/>
                        <rect x="5.6" y="9.1" width="1.5" height="1.5" rx="0.3" fill="#f8fafc"/>
                        <!-- Cabeza con piel cálida clara -->
                        <rect x="1.9" y="1.0" width="6.2" height="6.1" rx="2.0" fill="#f6cfa9" stroke="#1c1917" stroke-width="0.65"/>
                        <!-- Pelo castaño claro / rubio oscuro con flequillo despeinado hacia delante -->
                        <path d="M 1.6,3.4 Q 1.6,0.4 5.0,0.4 Q 8.4,0.4 8.4,3.4 L 7.5,2.6 L 6.7,3.5 L 5.6,2.4 L 4.5,3.6 L 3.4,2.5 L 2.4,3.4 Z"
                              fill="#a6743c" stroke="#5c3d1e" stroke-width="0.45" stroke-linejoin="round"/>
                        <!-- Ojos simpáticos -->
                        <rect x="3.3" y="4.1" width="1.0" height="1.0" fill="#1c1917"/>
                        <rect x="5.7" y="4.1" width="1.0" height="1.0" fill="#1c1917"/>
                        <!-- Sonrisa -->
                        <path d="M 3.9,5.6 Q 5.0,6.4 6.1,5.6" fill="none" stroke="#7c2d12" stroke-width="0.7" stroke-linecap="round"/>
                    </g>
                </g>
            </a>

            <!-- 17. CARTEL DE BIENVENIDA DE MADERA (ESQUINA INFERIOR IZQUIERDA) -->
            <g transform="translate(16, 464)" aria-hidden="true">
                <!-- Espuma sutil en la base de los postes (continuidad visual en pantallas 4:3) -->
                <ellipse cx="27" cy="148" rx="16" ry="4" fill="#67d2ff" opacity="0.45"/>
                <ellipse cx="191" cy="148" rx="16" ry="4" fill="#67d2ff" opacity="0.45"/>
                <!-- Postes de madera -->
                <rect x="20" y="-10" width="14" height="158" rx="3" fill="#8c5429" stroke="#241509" stroke-width="2.8"/>
                <rect x="184" y="-10" width="14" height="158" rx="3" fill="#8c5429" stroke="#241509" stroke-width="2.8"/>
                <!-- Tablón principal -->
                <rect x="0" y="0" width="218" height="132" rx="10" fill="url(#apWoodGrad)" stroke="#241509" stroke-width="3.5"/>
                <rect x="8" y="8" width="202" height="116" rx="6" fill="none" stroke="#6b3e1c" stroke-width="2.2"/>
                <!-- Remaches de latón -->
                <circle cx="16" cy="16" r="3" fill="#472811"/>
                <circle cx="202" cy="16" r="3" fill="#472811"/>
                <circle cx="16" cy="116" r="3" fill="#472811"/>
                <circle cx="202" cy="116" r="3" fill="#472811"/>
                <!-- Texto cálido 16-bit -->
                <text x="109" y="38" text-anchor="middle" fill="#1c0d04" font-family="Courier New, monospace" font-size="21" font-weight="800" letter-spacing="1.2">AEROPUERTO</text>
                <text x="109" y="66" text-anchor="middle" fill="#1c0d04" font-family="Courier New, monospace" font-size="21" font-weight="800" letter-spacing="1">DE TENERIFE</text>
                <line x1="34" y1="80" x2="184" y2="80" stroke="#6b3e1c" stroke-width="2.2"/>
                <text x="109" y="106" text-anchor="middle" fill="#3a1906" font-family="Courier New, monospace" font-size="16" font-weight="800" letter-spacing="1.6">TFN-01 · SUR</text>
            </g>

            <!-- 18. CUATRO PUNTOS DE INTERÉS DECORATIVOS CLICABLES -->
            <g aria-label="Puntos de interés del Aeropuerto de Tenerife">
                <?php foreach ($airportPois as $poi): ?>
                    <a href="#smw-mission-poi-panel"
                       role="button"
                       class="smw-map-poi smw-ap-poi"
                       data-poi-id="<?= $e($poi['id']) ?>"
                       data-poi-title="<?= $e($poi['title']) ?>"
                       data-poi-icon="<?= $e($poi['icon']) ?>"
                       data-poi-message="<?= $e($poi['message']) ?>"
                       aria-label="Descubrir punto de interés: <?= $e($poi['title']) ?>">
                        <circle cx="<?= (int) $poi['cx'] ?>" cy="<?= (int) $poi['cy'] ?>" r="14"
                                fill="#11162b" fill-opacity="0.9" stroke="#bae6fd" stroke-width="2.4" filter="url(#apNodeShadow)"/>
                        <text x="<?= (int) $poi['cx'] ?>" y="<?= (int) $poi['cy'] + 5 ?>" text-anchor="middle" font-size="13"><?= $poi['icon'] ?></text>
                    </a>
                <?php endforeach; ?>
            </g>

            <!-- 19. DOS NODOS PRINCIPALES DE JUEGO (VUELO EN AVIONETA Y SALTO EN PARACAÍDAS) -->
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
                $isCompleted = $pState === 'completed';
                $isActivePulse = in_array($pState, ['available', 'in_progress'], true);
                $ariaDesc = 'Jugar ' . $pName . ' — ' . $stateLabel($pState)
                    . ($pScore !== null ? ' · Mejor puntuación ' . (int) $pScore : '')
                    . ($pFragment !== '' ? ' · Fragmento ' . $pFragment : '');
                ?>
                <a href="<?= $e($phaseHref) ?>"
                   class="smw-mission-game-node smw-ap-game-node smw-mission-game-node--<?= $e($pState) ?>"
                   data-phase-code="<?= $e($pCode) ?>"
                   aria-label="<?= $e($ariaDesc) ?>">

                    <?php if ($isActivePulse): ?>
                        <circle class="smw-node-pulse" cx="<?= $cx ?>" cy="<?= $cy ?>" r="34"
                                fill="none" stroke="<?= $fill ?>" stroke-width="4.5"/>
                    <?php endif; ?>

                    <!-- Medallón principal 16-bit -->
                    <circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="25"
                            fill="<?= $fill ?>" stroke="#090d1a" stroke-width="4" filter="url(#apNodeShadow)"/>
                    <circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="20"
                            fill="none" stroke="#ffffff" stroke-width="1.8" opacity="0.5"/>

                    <text x="<?= $cx ?>" y="<?= $cy + 8 ?>" text-anchor="middle" font-size="22" aria-hidden="true">
                        <?= $cfg['icon'] ?>
                    </text>

                    <?php if ($isCompleted): ?>
                        <!-- Insignia check dorada completada -->
                        <circle cx="<?= $cx + 19 ?>" cy="<?= $cy - 18 ?>" r="11" fill="#16a34a" stroke="#fef08a" stroke-width="2.4"/>
                        <text x="<?= $cx + 19 ?>" y="<?= $cy - 14 ?>" text-anchor="middle" fill="#ffffff" font-size="13" font-weight="800">✓</text>
                    <?php else: ?>
                        <!-- Gorro con merengue flotante indicando reto pendiente -->
                        <image href="/assets/images/merengue-cap.svg" x="<?= $cx - 17 ?>" y="<?= $cy - 56 ?>" width="34" height="34" class="smw-map-cap-bob"/>
                    <?php endif; ?>

                    <!-- Placa de título y estado -->
                    <rect x="<?= $cx - 80 ?>" y="<?= $cy + 30 ?>" width="160" height="<?= $pFragment !== '' ? '38' : '26' ?>" rx="7"
                          fill="#0b0f1f" fill-opacity="0.94" stroke="<?= $fill ?>" stroke-width="2.2" filter="url(#apNodeShadow)"/>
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
    </div>

    <?php
    $chromePart = 'overlays';
    require __DIR__ . '/_mission_map_chrome.php';
    ?>
</section>
<script src="/assets/js/smw-mission-map.js" defer></script>
