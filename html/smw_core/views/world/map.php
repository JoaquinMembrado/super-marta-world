<?php
declare(strict_types=1);
/** @var array<string, mixed> $world */
/** @var array<int, array<string, mixed>> $missions */
/** @var array<int, array<string, mixed>> $edges */
/** @var array<int, array<string, mixed>> $rewards */
/** @var array<string, int> $stats */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$worldSlug = (string) ($world['slug'] ?? 'tenerife');
$worldName = (string) ($world['name'] ?? 'Isla de Tenerife');
$percent = (int) ($stats['progress_percent'] ?? 0);
$completedMissions = (int) ($stats['completed_missions'] ?? 0);
$totalMissions = (int) ($stats['total_missions'] ?? 0);
$rewardsEarned = (int) ($stats['rewards_earned'] ?? 0);
$rewardsTotal = (int) ($stats['rewards_total'] ?? 0);

$iconEmoji = static fn (string $iconKey): string => match ($iconKey) {
    'plane' => '🪂',
    'hotel' => '🎸',
    'wave' => '🌊',
    'parasail' => '⛱️',
    'dolphin' => '🐬',
    'forest' => '🌲',
    'pool' => '🏊',
    'buggy' => '🏎️',
    'volcano' => '🌋',
    default => '⭐',
};

$stateLabel = static fn (string $state): string => match ($state) {
    'completed' => 'Completada',
    'in_progress' => 'En curso',
    'available' => 'Disponible',
    default => 'Bloqueada',
};

// Localizar la primera misión jugable y desbloqueada para acceso directo + marcador de gorro en el mapa
$activePlayableMission = null;
foreach ($missions as $mCandidate) {
    if (!empty($mCandidate['playable']) && !empty($mCandidate['unlocked'])) {
        if ((string) ($mCandidate['state'] ?? '') !== 'completed') {
            $activePlayableMission = $mCandidate;
            break;
        }
        if ($activePlayableMission === null) {
            $activePlayableMission = $mCandidate;
        }
    }
}
?>
<section id="smw-world-stage" class="smw-world-stage" aria-label="Mapa interactivo de <?= $e($worldName) ?>">
    <div class="smw-world-hud" role="region" aria-label="Controles del mapa de <?= $e($worldName) ?>">
        <div class="smw-hud-progress">
            <div class="smw-hud-progress-meta">
                <span><?= $completedMissions ?>/<?= $totalMissions ?></span>
                <strong><?= $percent ?>%</strong>
            </div>
            <div class="smw-hud-progress-track"
                 role="progressbar"
                 aria-label="Progreso en <?= $e($worldName) ?>"
                 aria-valuenow="<?= $percent ?>"
                 aria-valuemin="0"
                 aria-valuemax="100">
                <div class="smw-hud-progress-fill" style="width: <?= $percent ?>%;"></div>
            </div>
        </div>

        <div class="smw-hud-actions">
            <?php if ($activePlayableMission !== null): ?>
                <?php
                $playNowUrl = '/worlds/' . rawurlencode($worldSlug) . '/missions/' . rawurlencode((string) $activePlayableMission['slug']) . '/play';
                $playMissionName = (string) ($activePlayableMission['name'] ?? '');
                ?>
                <a href="<?= $e($playNowUrl) ?>"
                   class="smw-btn smw-btn-primary smw-hud-btn smw-hud-btn--play"
                   aria-label="Jugar: <?= $e($playMissionName) ?>"
                   title="Jugar: <?= $e($playMissionName) ?>">
                    ▶ Jugar
                </a>
            <?php endif; ?>

            <button type="button"
                    id="smw-stamps-open-btn"
                    class="smw-btn smw-btn-ghost smw-hud-btn smw-hud-btn--stamps"
                    aria-haspopup="dialog"
                    aria-controls="smw-stamps-modal"
                    aria-label="Ver sellos de <?= $e($worldName) ?> (<?= $rewardsEarned ?> de <?= $rewardsTotal ?>)"
                    title="Sellos de <?= $e($worldName) ?>">
                <span aria-hidden="true">🏅</span>
                <span class="smw-hud-btn-label">Sellos</span>
                <span class="smw-hud-count"><?= $rewardsEarned ?>/<?= $rewardsTotal ?></span>
            </button>

            <button type="button"
                    id="smw-map-fullscreen-btn"
                    class="smw-btn smw-btn-ghost smw-hud-btn smw-hud-btn--fullscreen"
                    aria-pressed="false"
                    aria-label="Activar pantalla completa"
                    title="Pantalla completa">
                ⛶
            </button>

            <button type="button"
                    id="smw-map-exit-rotate-btn"
                    class="smw-btn smw-btn-secondary smw-hud-btn smw-hud-btn--exit-rotate"
                    hidden
                    aria-label="Desactivar vista rotada"
                    title="Salir de vista rotada">
                ↺ Normal
            </button>
        </div>
    </div>

    <div class="smw-map-canvas">
        <svg class="smw-map-svg" viewBox="0 0 1000 700" preserveAspectRatio="xMidYMid meet" role="img" aria-labelledby="tenerife-map-title">
            <title id="tenerife-map-title">Mapa 16-bit interactivo de la Isla de Tenerife con sus 9 misiones</title>
            <defs>
                <linearGradient id="islandBase" x1="0.2" y1="0" x2="0.7" y2="1">
                    <stop offset="0%" stop-color="#229947"/>
                    <stop offset="45%" stop-color="#4db848"/>
                    <stop offset="76%" stop-color="#d4a34c"/>
                    <stop offset="100%" stop-color="#e5bc67"/>
                </linearGradient>
                <linearGradient id="calderaGrad" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#a86743"/>
                    <stop offset="100%" stop-color="#764329"/>
                </linearGradient>
                <filter id="nodeShadow" x="-30%" y="-30%" width="160%" height="160%">
                    <feDropShadow dx="0" dy="4" stdDeviation="2.2" flood-color="#050814" flood-opacity="0.78"/>
                </filter>
            </defs>

            <!-- Cartela visual -->
            <g transform="translate(24,22)">
                <rect width="256" height="58" rx="10" fill="#11162b" fill-opacity="0.92" stroke="#f7c948" stroke-width="3"/>
                <text x="16" y="26" fill="#f7c948" font-family="Courier New, monospace" font-weight="700" font-size="16">ISLA DE TENERIFE</text>
                <text x="16" y="45" fill="#cbd5e1" font-family="Courier New, monospace" font-size="11">TOCA UN ICONO PARA JUGAR</text>
            </g>

            <!-- Brújula -->
            <g transform="translate(936,636)" opacity="0.92">
                <circle r="28" fill="#11162b" stroke="#f7c948" stroke-width="2.5"/>
                <polygon points="0,-19 6,-3 0,-7 -6,-3" fill="#ef4444"/>
                <polygon points="0,19 6,3 0,7 -6,3" fill="#cbd5e1"/>
                <text x="0" y="-22" text-anchor="middle" fill="#f7c948" font-family="Courier New, monospace" font-size="10" font-weight="700">N</text>
            </g>

            <!-- Halo costero turquesa -->
            <polygon
                points="115,345 190,300 315,275 465,245 595,205 705,150 830,105 910,132 885,182 810,255 765,355 725,465 660,575 565,630 435,642 300,595 210,515 150,430"
                fill="#38bdf8" opacity="0.28"/>

            <!-- Silueta 16-bit de Tenerife -->
            <polygon
                points="132,354 205,314 328,288 475,258 602,220 712,166 832,122 894,145 868,188 796,260 750,356 710,462 645,568 558,618 438,630 312,585 224,508 166,428"
                fill="#071a2d" transform="translate(0,11)" opacity="0.58"/>

            <polygon
                points="132,354 205,314 328,288 475,258 602,220 712,166 832,122 894,145 868,188 796,260 750,356 710,462 645,568 558,618 438,630 312,585 224,508 166,428"
                fill="url(#islandBase)" stroke="#0e2a23" stroke-width="5" stroke-linejoin="round"/>

            <!-- Bosques verdes del Norte y Anaga -->
            <polygon
                points="235,320 355,295 495,266 625,228 730,175 842,136 868,158 788,242 668,282 525,318 355,342"
                fill="#1d7c3d" opacity="0.76"/>
            <g fill="#14532d">
                <rect x="445" y="275" width="12" height="12"/><rect x="462" y="284" width="10" height="10"/>
                <rect x="575" y="242" width="12" height="12"/><rect x="615" y="232" width="12" height="12"/>
                <rect x="780" y="160" width="12" height="12"/><rect x="815" y="148" width="10" height="10"/>
            </g>

            <!-- Playas doradas del Sur y Costa Adeje -->
            <path d="M 245,522 Q 350,602 490,618 Q 575,612 632,566" fill="none" stroke="#fde047" stroke-width="15" stroke-linecap="round" opacity="0.82"/>
            <!-- Calita soleada en la costa este -->
            <path d="M 738,376 Q 724,414 704,448" fill="none" stroke="#fde047" stroke-width="10" stroke-linecap="round" opacity="0.72"/>

            <!-- Acantilados de Los Gigantes -->
            <polygon points="164,424 198,370 236,392 216,458 182,456" fill="#475569" stroke="#1e293b" stroke-width="2.5"/>

            <!-- Caldera de Las Cañadas -->
            <ellipse cx="485" cy="422" rx="135" ry="76" fill="url(#calderaGrad)" opacity="0.85" stroke="#532d1c" stroke-width="3"/>

            <!-- Volcán Pico del Teide -->
            <g transform="translate(465,395)">
                <polygon points="-72,44 0,-70 72,44" fill="#5b3a29" stroke="#2c1a12" stroke-width="3.5" stroke-linejoin="round"/>
                <polygon points="-46,44 0,-70 26,44" fill="#734a35" opacity="0.72"/>
                <polygon points="-25,-31 0,-70 25,-31 10,-22 0,-31 -10,-22" fill="#ffffff"/>
                <rect x="-4" y="-79" width="8" height="8" fill="#f7c948"/>
            </g>

            <!-- Delfines y velero decorativos -->
            <g transform="translate(120,475)" opacity="0.9">
                <path d="M 0,10 Q 12,-6 26,8 Q 16,6 0,10 Z" fill="#93c5fd"/>
                <path d="M 18,22 Q 28,10 40,20 Q 30,19 18,22 Z" fill="#bae6fd"/>
            </g>
            <g transform="translate(768,542)" opacity="0.9">
                <polygon points="0,16 32,16 26,24 6,24" fill="#92400e"/>
                <polygon points="14,14 14,-8 28,12" fill="#ffffff"/>
                <polygon points="12,14 12,-2 2,12" fill="#f7c948"/>
            </g>

            <!-- Nubes suaves -->
            <g class="smw-map-cloud" opacity="0.38" fill="#ffffff">
                <rect x="295" y="135" width="66" height="16" rx="5"/>
                <rect x="311" y="122" width="34" height="15" rx="5"/>
            </g>
            <g class="smw-map-cloud smw-map-cloud--slow" opacity="0.34" fill="#ffffff">
                <rect x="780" y="395" width="74" height="16" rx="5"/>
                <rect x="798" y="382" width="38" height="15" rx="5"/>
            </g>

            <!-- Rutas dinámicas desde BD -->
            <g aria-hidden="true">
                <?php foreach ($edges as $edge): ?>
                    <?php
                    $x1 = round(((float) $edge['x1']) * 10, 1);
                    $y1 = round(((float) $edge['y1']) * 7, 1);
                    $x2 = round(((float) $edge['x2']) * 10, 1);
                    $y2 = round(((float) $edge['y2']) * 7, 1);
                    $isCompleted = !empty($edge['completed']);
                    $isActive = !empty($edge['active']);
                    $stroke = $isCompleted ? '#4ade80' : ($isActive ? '#f7c948' : '#94a3b8');
                    $dash = $isCompleted ? 'none' : '9 7';
                    $opacity = $isCompleted ? '0.96' : ($isActive ? '0.92' : '0.45');
                    ?>
                    <line x1="<?= $x1 ?>" y1="<?= $y1 ?>" x2="<?= $x2 ?>" y2="<?= $y2 ?>"
                          stroke="#090d1a" stroke-width="7.5" stroke-linecap="round" opacity="0.48"/>
                    <line x1="<?= $x1 ?>" y1="<?= $y1 ?>" x2="<?= $x2 ?>" y2="<?= $y2 ?>"
                          stroke="<?= $stroke ?>" stroke-width="3.8" stroke-dasharray="<?= $dash ?>"
                          stroke-linecap="round" opacity="<?= $opacity ?>"/>
                <?php endforeach; ?>
            </g>

            <!-- Nodos visuales interactivos -->
            <?php foreach ($missions as $m): ?>
                <?php
                $cx = round(((float) $m['map_x']) * 10, 1);
                $cy = round(((float) $m['map_y']) * 7, 1);
                $state = (string) ($m['state'] ?? 'locked');
                $isFinal = !empty($m['is_final_stage']);
                $isPlayable = !empty($m['playable']);
                $isHeroActive = $activePlayableMission !== null && (int) $activePlayableMission['id'] === (int) $m['id'];
                $radius = $isFinal ? 27 : 22;

                $fillColor = match ($state) {
                    'completed' => '#22c55e',
                    'in_progress' => '#38bdf8',
                    'available' => '#f7c948',
                    default => '#334155',
                };
                $ringColor = $isFinal ? '#fde047' : '#090d1a';
                $missionBaseHref = '/worlds/' . rawurlencode($worldSlug) . '/missions/' . rawurlencode((string) $m['slug']);
                $missionHref = ($isPlayable && $state !== 'locked') ? ($missionBaseHref . '/play') : $missionBaseHref;
                $labelY = $isFinal ? ($cy - 38) : ($cy + 39);
                $shortTitle = (string) $m['name'];
                if (mb_strlen($shortTitle, 'UTF-8') > 22) {
                    $shortTitle = mb_substr($shortTitle, 0, 20, 'UTF-8') . '…';
                }
                ?>
                <a href="<?= $e($missionHref) ?>" class="smw-map-node" aria-label="<?= $e((string) $m['name'] . ' — ' . $stateLabel($state)) ?>">
                    <?php if (in_array($state, ['available', 'in_progress'], true)): ?>
                        <circle class="smw-node-pulse" cx="<?= $cx ?>" cy="<?= $cy ?>" r="<?= $radius + 10 ?>"
                                fill="none" stroke="<?= $fillColor ?>" stroke-width="4"/>
                    <?php endif; ?>

                    <circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="<?= $radius ?>"
                            fill="<?= $fillColor ?>" stroke="<?= $ringColor ?>" stroke-width="3.5"
                            filter="url(#nodeShadow)"/>

                    <text x="<?= $cx ?>" y="<?= $cy + 7 ?>" text-anchor="middle" font-size="<?= $isFinal ? '22' : '18' ?>">
                        <?= $state === 'locked' ? '🔒' : $e($iconEmoji((string) ($m['icon_key'] ?? 'star'))) ?>
                    </text>

                    <?php if ($state === 'completed'): ?>
                        <circle cx="<?= $cx + 16 ?>" cy="<?= $cy - 15 ?>" r="10" fill="#16a34a" stroke="#ffffff" stroke-width="2"/>
                        <text x="<?= $cx + 16 ?>" y="<?= $cy - 11 ?>" text-anchor="middle" fill="#ffffff" font-size="12" font-weight="800">✓</text>
                    <?php endif; ?>

                    <?php if ($isHeroActive): ?>
                        <!-- Gorro merengue flotante sobre la etapa activa -->
                        <image href="/assets/images/merengue-cap.svg" x="<?= $cx - 18 ?>" y="<?= $cy - 54 ?>" width="36" height="36" class="smw-map-cap-bob"/>
                    <?php endif; ?>

                    <rect x="<?= $cx - 78 ?>" y="<?= $labelY - 12 ?>" width="156" height="22" rx="6"
                          fill="#0b0f1f" fill-opacity="0.9" stroke="<?= $state === 'locked' ? '#475569' : $fillColor ?>" stroke-width="1.8"/>
                    <text x="<?= $cx ?>" y="<?= $labelY + 3 ?>" text-anchor="middle"
                          fill="#f8fafc" font-family="system-ui, sans-serif" font-size="11.5" font-weight="700">
                        <?= $e($shortTitle) ?>
                    </text>
                </a>
            <?php endforeach; ?>

            <?php if ($worldSlug === 'tenerife'): ?>
                <!-- Easter egg secreto clicable: Padre (45) y Hermano (13) en la costa soleada de Tenerife -->
                <?php
                $familyEasterEggConfig = [
                    'x' => 686,
                    'y' => 394,
                    'scale' => 0.96,
                    'variant' => 'classic',
                    'href' => '#smw-world-poi-panel',
                    'poi_id' => 'tenerife-coast-welcome',
                    'icon' => '👋',
                    'title' => 'Costa de Tenerife · Saludo Especial',
                    'aria_label' => 'Saludar a las dos personas en la costa de Tenerife',
                    'class_extra' => 'smw-world-easter-egg',
                    'shadow_color' => '#713f12',
                ];
                require dirname(__DIR__) . '/components/family_easter_egg.php';
                ?>
            <?php endif; ?>
        </svg>
    </div>

    <!-- Cuadro de diálogo flotante retro 16-bit para easter eggs del mapa del mundo -->
    <div id="smw-world-poi-panel" class="smw-world-poi-panel" role="status" aria-live="polite" hidden>
        <div class="smw-world-poi-content">
            <span id="smw-world-poi-icon" class="smw-world-poi-icon" aria-hidden="true">👋</span>
            <div class="smw-world-poi-copy">
                <strong id="smw-world-poi-title" class="smw-world-poi-title"></strong>
                <p id="smw-world-poi-text" class="smw-world-poi-text"></p>
            </div>
        </div>
        <button type="button"
                id="smw-world-poi-close"
                class="smw-btn smw-btn-ghost smw-btn-sm smw-world-poi-close"
                aria-label="Cerrar mensaje">
            ✕
        </button>
    </div>

    <!-- Modal accesible de Sellos -->
    <div id="smw-stamps-modal"
         class="smw-modal-backdrop"
         role="dialog"
         aria-modal="true"
         aria-labelledby="smw-stamps-modal-title"
         hidden>
        <div class="smw-modal-dialog" role="document">
            <div class="smw-modal-header">
                <div class="smw-modal-heading">
                    <h2 id="smw-stamps-modal-title" class="smw-h2 smw-modal-title">🏅 Sellos de <?= $e($worldName) ?></h2>
                    <span class="smw-pill smw-pill-ok"><?= $rewardsEarned ?> / <?= $rewardsTotal ?> conseguidos</span>
                </div>
                <button type="button"
                        id="smw-stamps-close-btn"
                        class="smw-btn smw-btn-ghost smw-btn-sm smw-modal-close"
                        aria-label="Cerrar sellos">
                    ✕
                </button>
            </div>
            <div class="smw-modal-body">
                <div class="smw-stamp-grid">
                    <?php foreach ($rewards as $rew): ?>
                        <?php $obtained = !empty($rew['obtained']); ?>
                        <div class="smw-stamp-card<?= $obtained ? ' smw-stamp-card--obtained' : '' ?>">
                            <div class="smw-row-between">
                                <span class="smw-stamp-emoji"><?= $e($iconEmoji((string) ($rew['icon_key'] ?? 'star'))) ?></span>
                                <span class="smw-pill <?= $obtained ? 'smw-pill-ok' : 'smw-pill-locked' ?>">
                                    <?= $obtained ? '✓ Tuyo' : 'Pendiente' ?>
                                </span>
                            </div>
                            <span class="smw-stamp-title"><?= $e($rew['title'] ?? '') ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Overlay bloqueante de orientación horizontal para móvil/tablet en vertical -->
    <div id="smw-orientation-overlay"
         class="smw-orientation-overlay"
         role="dialog"
         aria-modal="true"
         aria-labelledby="smw-orientation-title"
         hidden>
        <div class="smw-orientation-card">
            <div class="smw-rotate-device-anim" aria-hidden="true">
                <div class="smw-rotate-phone">
                    <span class="smw-rotate-phone-screen"></span>
                    <span class="smw-rotate-phone-dot"></span>
                </div>
                <span class="smw-rotate-arrow">↻</span>
            </div>

            <p class="smw-kicker smw-orientation-kicker">Super Marta World · Modo Mapa</p>
            <h2 id="smw-orientation-title" class="smw-h2 smw-orientation-title">Gira tu dispositivo en horizontal</h2>
            <p class="smw-text smw-orientation-desc">
                Coloca tu móvil o tablet en formato apaisado para explorar el mapa de <?= $e($worldName) ?> en grande y tocar cada misión con comodidad.
            </p>

            <div class="smw-orientation-actions">
                <button type="button"
                        id="smw-orientation-fullscreen-btn"
                        class="smw-btn smw-btn-primary smw-btn-block">
                    ⛶ Pantalla completa horizontal
                </button>
                <p id="smw-orientation-hint" class="smw-orientation-hint" hidden>
                    Tu navegador mantiene el giro vertical. Gira el dispositivo o usa la opción rotada de abajo.
                </p>
                <button type="button"
                        id="smw-orientation-rotate-btn"
                        class="smw-orientation-fallback-btn">
                    Tengo el giro bloqueado: ver mapa rotado
                </button>
            </div>
        </div>
    </div>
</section>
<script src="/assets/js/smw-world-map.js" defer></script>
