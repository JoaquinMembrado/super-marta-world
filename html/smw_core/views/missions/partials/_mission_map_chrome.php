<?php
declare(strict_types=1);
/**
 * Parcial reutilizable de interfaz (chrome) para Mapas Inmersivos de Etapas Multi-Fase.
 * Invocado desde el parcial de cada etapa con $chromePart = 'hud' (antes del SVG)
 * y $chromePart = 'overlays' (después del SVG).
 *
 * @var string $chromePart 'hud'|'overlays'
 * @var array<string, mixed> $world
 * @var array<string, mixed> $mission
 * @var array<int, array<string, mixed>> $phases
 * @var array<int, array<string, mixed>> $rewards
 * @var array<string, array<string, mixed>> $mapNodesConfig
 * @var array<string, string> $missionMapMeta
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

$missionName = (string) ($mission['name'] ?? ($missionMapMeta['default_name'] ?? 'Misión'));
$missionIcon = (string) ($missionMapMeta['icon'] ?? '🗺️');
$missionCode = (string) ($mission['code'] ?? ($missionMapMeta['default_code'] ?? ''));
$missionZone = (string) ($mission['zone_label'] ?? ($missionMapMeta['default_zone'] ?? ''));
$missionCodeLabel = $missionCode . ($missionCode !== '' && $missionZone !== '' ? ' · ' : '') . $missionZone;

$defaultBackWorldLabel = preg_replace('/^Isla de\s+/iu', '', $worldName) ?: $worldName;
$backWorldLabel = (string) ($missionMapMeta['back_world_label'] ?? $defaultBackWorldLabel);
$defaultPoiIcon = (string) ($missionMapMeta['default_poi_icon'] ?? '🗺️');
$progressNoun = (string) ($missionMapMeta['progress_noun'] ?? 'retos de la etapa');

$primaryReward = $rewards[0] ?? null;
$allRewardsObtained = $rewards !== [];
foreach ($rewards as $rewItem) {
    if (empty($rewItem['obtained'])) {
        $allRewardsObtained = false;
        break;
    }
}
$stampTitle = is_array($primaryReward) ? (string) ($primaryReward['title'] ?? 'Sello de la etapa') : 'Ver retos y ficha';
$stampStatusText = $rewards === []
    ? ('Ver detalle de retos y ficha de ' . $missionName)
    : ($allRewardsObtained
        ? ('Sello conseguido: ' . $stampTitle . ' · Pulsar para ver retos y ficha')
        : ('Sello pendiente: ' . $stampTitle . ' · Pulsar para ver retos y ficha'));
$progressSummaryText = ($totalPhases > 0 && $completedPhases >= $totalPhases)
    ? ('¡' . $completedPhases . '/' . $totalPhases . ' retos superados!')
    : ($completedPhases . '/' . $totalPhases . ' ' . $progressNoun);
?>
<?php if ($chromePart === 'hud'): ?>
    <h1 class="smw-sr-only"><?= $e($missionName) ?> — Plano interactivo</h1>

    <!-- Recuadro clásico 16-bit de progreso y sello integrado sobre el océano (esquina inferior derecha) -->
    <div class="smw-mission-progress-hud" role="region" aria-label="Progreso de retos y sello de <?= $e($missionName) ?>">
        <!-- Micro-barra integrada: solo visible en pantalla completa o modo rotado 90° cuando se oculta el menú superior -->
        <div class="smw-hud-fullscreen-bar" role="navigation" aria-label="Controles de pantalla completa">
            <a href="<?= $e($worldUrl) ?>"
               class="smw-btn smw-btn-ghost smw-hud-btn smw-hud-back-fullscreen"
               aria-label="Volver al mapa de <?= $e($worldName) ?>"
               title="Volver al mapa de <?= $e($worldName) ?>">
                ← <?= $e($backWorldLabel) ?>
            </a>
            <button type="button"
                    id="smw-mission-exit-rotate-btn"
                    class="smw-btn smw-btn-secondary smw-hud-btn smw-hud-btn--exit-rotate"
                    hidden
                    aria-label="Desactivar vista rotada"
                    title="Salir de vista rotada">
                ↺ Normal
            </button>
        </div>

        <!-- Fila superior: contador real de retos, porcentaje dorado y botón de pantalla completa -->
        <div class="smw-mission-progress-top">
            <strong class="smw-mission-progress-label"><?= $e($progressSummaryText) ?></strong>
            <div class="smw-mission-progress-right">
                <span class="smw-mission-progress-pct"><?= $progressPercent ?>%</span>
                <button type="button"
                        id="smw-mission-fullscreen-btn"
                        class="smw-btn smw-btn-ghost smw-hud-btn smw-hud-btn--fullscreen"
                        aria-pressed="false"
                        aria-label="Activar pantalla completa"
                        title="Pantalla completa">
                    ⛶
                </button>
            </div>
        </div>

        <!-- Fila central: barra de progreso 16-bit -->
        <div class="smw-progress-track"
             role="progressbar"
             aria-label="Avance de retos en <?= $e($missionName) ?>"
             aria-valuenow="<?= $progressPercent ?>"
             aria-valuemin="0"
             aria-valuemax="100">
            <div class="smw-progress-fill" style="width: <?= $progressPercent ?>%;"></div>
        </div>

        <!-- Fila inferior: pill interactiva del sello que abre el modal accesible de Retos, Puntuaciones, Fragmentos y Ficha -->
        <div class="smw-mission-progress-stamp-row">
            <button type="button"
                    id="smw-mission-challenges-open-btn"
                    class="smw-pill <?= ($rewards !== [] && $allRewardsObtained) ? 'smw-pill-ok' : 'smw-pill-available' ?> smw-hud-stamp-btn"
                    aria-haspopup="dialog"
                    aria-controls="smw-mission-challenges-modal"
                    aria-label="<?= $e($stampStatusText) ?>"
                    title="<?= $e($stampStatusText) ?>">
                <span class="smw-hud-stamp-copy">
                    <span aria-hidden="true"><?= ($rewards !== [] && $allRewardsObtained) ? '🏅' : ($rewards !== [] ? '🔒' : '🏅') ?></span>
                    <span class="smw-hud-stamp-text"><?= $e($stampTitle) ?></span>
                </span>
                <span class="smw-hud-stamp-info" aria-hidden="true">ⓘ</span>
            </button>
        </div>
    </div>

<?php elseif ($chromePart === 'overlays'): ?>
    <!-- Cuadro de diálogo flotante retro 16-bit para POIs y easter eggs -->
    <div id="smw-mission-poi-panel" class="smw-mission-poi-panel" role="status" aria-live="polite" hidden>
        <div class="smw-mission-poi-content">
            <span id="smw-mission-poi-icon" class="smw-mission-poi-icon" aria-hidden="true"><?= $defaultPoiIcon ?></span>
            <div class="smw-mission-poi-copy">
                <strong id="smw-mission-poi-title" class="smw-mission-poi-title"></strong>
                <p id="smw-mission-poi-text" class="smw-mission-poi-text"></p>
            </div>
        </div>
        <button type="button"
                id="smw-mission-poi-close"
                class="smw-btn smw-btn-ghost smw-btn-sm smw-mission-poi-close"
                aria-label="Cerrar mensaje">
            ✕
        </button>
    </div>

    <!-- Modal accesible de Retos y Sello (detalle bajo demanda) -->
    <div id="smw-mission-challenges-modal"
         class="smw-modal-backdrop"
         role="dialog"
         aria-modal="true"
         aria-labelledby="smw-mission-modal-title"
         hidden>
        <div class="smw-modal-dialog" role="document">
            <div class="smw-modal-header">
                <div class="smw-modal-heading">
                    <h2 id="smw-mission-modal-title" class="smw-h2 smw-modal-title">
                        <span aria-hidden="true"><?= $missionIcon ?></span> <?= $e($missionName) ?>
                    </h2>
                    <?php if ($missionCodeLabel !== ''): ?>
                        <span class="smw-mission-code"><?= $e($missionCodeLabel) ?></span>
                    <?php endif; ?>
                    <span class="smw-pill <?= ($totalPhases > 0 && $completedPhases >= $totalPhases) ? 'smw-pill-ok' : 'smw-pill-available' ?>">
                        <?= $completedPhases ?> / <?= $totalPhases ?> retos completados
                    </span>
                </div>
                <div class="smw-modal-header-actions">
                    <a href="<?= $e($missionUrl) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">Ficha</a>
                    <button type="button"
                            id="smw-mission-challenges-close-btn"
                            class="smw-btn smw-btn-ghost smw-btn-sm smw-modal-close"
                            aria-label="Cerrar detalle de retos">
                        ✕
                    </button>
                </div>
            </div>

            <div class="smw-modal-body">
                <div class="smw-mission-modal-grid">
                    <?php foreach ($phases as $index => $ph): ?>
                        <?php
                        $pState = (string) ($ph['state'] ?? 'available');
                        $pCode = strtolower((string) ($ph['phase_code'] ?? ''));
                        $pOrder = (int) ($ph['display_order'] ?? ($index + 1));
                        $pScore = $ph['score'] ?? null;
                        $pFragment = $ph['fragment_obtained'] ?? null;
                        $phasePlayUrl = $playBaseUrl . '?phase=' . rawurlencode($pCode);
                        $canLaunch = $pState !== 'locked' && ($pState !== 'completed' || $isRepeatable);
                        $nodeCfg = $mapNodesConfig[$pCode] ?? [];
                        $shortGameName = (string) ($nodeCfg['cta_short'] ?? 'fase');
                        $zoneHint = (string) ($nodeCfg['zone_hint'] ?? ('Reto ' . $pOrder));
                        $ctaLabel = match ($pState) {
                            'completed' => '↻ Repetir ' . $shortGameName,
                            'in_progress' => '▶ Continuar ' . $shortGameName,
                            default => '▶ Jugar ' . $shortGameName,
                        };
                        ?>
                        <article class="smw-phase-card smw-phase-card--<?= $e($pState) ?> smw-mission-modal-card">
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

                            <h3 class="smw-phase-card-title"><?= $e($ph['name'] ?? '') ?></h3>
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

                <?php if ($rewards !== []): ?>
                    <div class="smw-mission-modal-rewards" aria-label="Recompensa de la etapa">
                        <?php foreach ($rewards as $rew): ?>
                            <?php $obtained = !empty($rew['obtained']); ?>
                            <div class="smw-stamp-card<?= $obtained ? ' smw-stamp-card--obtained' : '' ?> smw-mission-reward-card">
                                <div class="smw-row-between">
                                    <div class="smw-mission-reward-title-row">
                                        <span class="smw-stamp-emoji" aria-hidden="true"><?= $obtained ? '🏅' : '🔒' ?></span>
                                        <div>
                                            <span class="smw-stamp-title"><?= $e($rew['title'] ?? 'Sello de etapa') ?></span>
                                            <?php if (!empty($rew['reward_code'])): ?>
                                                <div class="smw-mission-reward-code"><?= $e($rew['reward_code']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <span class="smw-pill <?= $obtained ? 'smw-pill-ok' : 'smw-pill-locked' ?>">
                                        <?= $obtained ? '✓ Tuyo' : 'Pendiente' ?>
                                    </span>
                                </div>
                                <p class="smw-mission-reward-hint">
                                    <?php if ($obtained): ?>
                                        <?= $e(!empty($rew['description']) ? $rew['description'] : '¡Sello guardado en tu cuaderno de viaje!') ?>
                                    <?php else: ?>
                                        Completa los <?= $totalPhases ?> retos para desbloquearlo.
                                    <?php endif; ?>
                                </p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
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

            <p class="smw-kicker smw-orientation-kicker">Super Marta World · Modo Plano</p>
            <h2 id="smw-orientation-title" class="smw-h2 smw-orientation-title">Gira tu dispositivo en horizontal</h2>
            <p class="smw-text smw-orientation-desc">
                Coloca tu móvil o tablet en formato apaisado para explorar el plano de <?= $e($missionName) ?> en grande y elegir cada reto con comodidad.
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
<?php endif; ?>
