<?php
declare(strict_types=1);
/** @var array<string, mixed> $world */
/** @var array<int, array<string, mixed>> $missions */
/** @var array<int, array<string, mixed>> $edges */
/** @var array<int, array<string, mixed>> $rewards */
/** @var array<string, int> $stats */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$worldSlug = (string) ($world['slug'] ?? 'tenerife');
$percent = (int) ($stats['progress_percent'] ?? 0);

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

$cardAccent = static fn (string $iconKey): string => match ($iconKey) {
    'plane' => 'linear-gradient(135deg, #0ea5e9 0%, #1d4ed8 100%)',
    'hotel' => 'linear-gradient(135deg, #9333ea 0%, #db2777 100%)',
    'wave' => 'linear-gradient(135deg, #06b6d4 0%, #0284c7 100%)',
    'parasail' => 'linear-gradient(135deg, #f59e0b 0%, #0ea5e9 100%)',
    'dolphin' => 'linear-gradient(135deg, #2563eb 0%, #0f766e 100%)',
    'forest' => 'linear-gradient(135deg, #16a34a 0%, #166534 100%)',
    'pool' => 'linear-gradient(135deg, #0891b2 0%, #334155 100%)',
    'buggy' => 'linear-gradient(135deg, #d97706 0%, #9a3412 100%)',
    'volcano' => 'linear-gradient(135deg, #dc2626 0%, #f59e0b 100%)',
    default => 'linear-gradient(135deg, #3b82f6 0%, #1e40af 100%)',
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
<section class="smw-card smw-world-hero-card">
    <div class="smw-world-header">
        <div class="smw-world-title-row">
            <img src="/assets/images/merengue-cap.svg" alt="" class="smw-world-cap-emblem" width="54" height="54">
            <div>
                <p class="smw-kicker">Mapa de Aventuras · <?= $e($world['subtitle'] ?? '16-bit') ?></p>
                <h1 class="smw-title" style="margin-bottom:0.2rem;"><?= $e($world['name'] ?? 'Isla de Tenerife') ?></h1>
            </div>
        </div>

        <div class="smw-world-cta-group">
            <?php if ($activePlayableMission !== null): ?>
                <?php
                $playNowUrl = '/worlds/' . rawurlencode($worldSlug) . '/missions/' . rawurlencode((string) $activePlayableMission['slug']) . '/play';
                ?>
                <a href="<?= $e($playNowUrl) ?>" class="smw-btn smw-btn-primary smw-btn-play-hero">
                    ▶ Jugar: <?= $e($activePlayableMission['name'] ?? '') ?>
                </a>
            <?php endif; ?>

            <div class="smw-progress-bar-wrap">
                <div class="smw-progress-meta">
                    <span>Progreso</span>
                    <strong><?= (int) ($stats['completed_missions'] ?? 0) ?>/<?= (int) ($stats['total_missions'] ?? 0) ?> · <?= $percent ?>%</strong>
                </div>
                <div class="smw-progress-track" role="progressbar" aria-valuenow="<?= $percent ?>" aria-valuemin="0" aria-valuemax="100">
                    <div class="smw-progress-fill" style="width: <?= $percent ?>%;"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="smw-map-frame" aria-label="Mapa interactivo de la Isla de Tenerife">
        <svg class="smw-map-svg" viewBox="0 0 1000 700" role="img" aria-labelledby="tenerife-map-title">
            <title id="tenerife-map-title">Mapa 16-bit interactivo de la Isla de Tenerife con sus 9 misiones</title>
            <defs>
                <linearGradient id="oceanGrad" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#0d4278"/>
                    <stop offset="50%" stop-color="#1562a0"/>
                    <stop offset="100%" stop-color="#0c345e"/>
                </linearGradient>
                <pattern id="oceanGrid" width="28" height="28" patternUnits="userSpaceOnUse">
                    <rect width="28" height="28" fill="none"/>
                    <rect x="3" y="10" width="10" height="2.5" fill="#7dd3fc" opacity="0.18"/>
                    <rect x="16" y="22" width="8" height="2.5" fill="#bae6fd" opacity="0.14"/>
                </pattern>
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

            <!-- Océano Atlántico 16-bit -->
            <rect width="1000" height="700" fill="url(#oceanGrad)"/>
            <rect width="1000" height="700" fill="url(#oceanGrid)"/>

            <!-- Cartela visual -->
            <g transform="translate(24,22)">
                <rect width="256" height="58" rx="10" fill="#11162b" fill-opacity="0.92" stroke="#f7c948" stroke-width="3"/>
                <text x="16" y="26" fill="#f7c948" font-family="Courier New, monospace" font-weight="700" font-size="16">ISLA DE TENERIFE</text>
                <text x="16" y="45" fill="#cbd5e1" font-family="Courier New, monospace" font-size="11">TOCA UN ICONO PARA JUGAR</text>
            </g>

            <!-- Brújula -->
            <g transform="translate(932,62)" opacity="0.92">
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
        </svg>

        <div class="smw-map-legend">
            <span class="smw-legend-item"><span class="smw-legend-dot smw-legend-dot--available"></span> Disponible</span>
            <span class="smw-legend-item"><span class="smw-legend-dot smw-legend-dot--progress"></span> En curso</span>
            <span class="smw-legend-item"><span class="smw-legend-dot smw-legend-dot--completed"></span> Completada</span>
            <span class="smw-legend-item"><span class="smw-legend-dot smw-legend-dot--locked"></span> Bloqueada</span>
        </div>
    </div>

    <h2 class="smw-h2">Misiones de Tenerife</h2>
    <div class="smw-mission-grid">
        <?php foreach ($missions as $m): ?>
            <?php
            $state = (string) ($m['state'] ?? 'locked');
            $isFinal = !empty($m['is_final_stage']);
            $isPlayable = !empty($m['playable']);
            $missionHref = '/worlds/' . rawurlencode($worldSlug) . '/missions/' . rawurlencode((string) $m['slug']);
            $playHref = $missionHref . '/play';
            $pillClass = match ($state) {
                'completed' => 'smw-pill-ok',
                'in_progress' => 'smw-pill-progress',
                'available' => 'smw-pill-available',
                default => 'smw-pill-locked',
            };
            $iconKey = (string) ($m['icon_key'] ?? 'star');
            ?>
            <article class="smw-mission-card smw-mission-card--visual smw-mission-card--<?= $e($state) ?><?= $isFinal ? ' smw-mission-card--final' : '' ?>">
                <div class="smw-mission-banner" style="background: <?= $e($cardAccent($iconKey)) ?>;">
                    <span class="smw-mission-banner-icon" aria-hidden="true"><?= $e($iconEmoji($iconKey)) ?></span>
                    <div class="smw-mission-banner-meta">
                        <span class="smw-mission-banner-zone"><?= $e($m['zone_label'] ?? '') ?></span>
                        <span class="smw-pill <?= $pillClass ?>"><?= $e($stateLabel($state)) ?></span>
                    </div>
                </div>

                <div class="smw-mission-card-body">
                    <h3 class="smw-mission-title"><?= $e($m['name'] ?? '') ?></h3>
                    <p class="smw-mission-desc"><?= $e($m['short_description'] ?? '') ?></p>

                    <div class="smw-actions smw-mt-sm">
                        <?php if ($isPlayable && $state !== 'locked'): ?>
                            <a href="<?= $e($playHref) ?>" class="smw-btn smw-btn-primary smw-btn-sm">
                                ▶ <?= $state === 'completed' ? 'Volver a jugar' : 'Jugar ahora' ?>
                            </a>
                            <a href="<?= $e($missionHref) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">Ficha</a>
                        <?php else: ?>
                            <a href="<?= $e($missionHref) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">
                                <?= $state === 'locked' ? '🔒 Ver requisitos' : '🛠️ Próximamente' ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="smw-card">
    <div class="smw-row-between" style="margin-bottom:0.85rem;">
        <h2 class="smw-h2" style="margin:0;">🏅 Sellos de Tenerife</h2>
        <span class="smw-pill smw-pill-ok"><?= (int) ($stats['rewards_earned'] ?? 0) ?> / <?= (int) ($stats['rewards_total'] ?? 0) ?> conseguidos</span>
    </div>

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
</section>
