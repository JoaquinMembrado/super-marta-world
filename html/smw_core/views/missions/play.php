<?php
declare(strict_types=1);
/** @var array<string, mixed> $world */
/** @var array<string, mixed> $mission */
/** @var array<string, mixed>|null $selectedPhase */
/** @var string $csrfToken */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$worldSlug = (string) ($world['slug'] ?? 'tenerife');
$worldName = (string) ($world['name'] ?? 'Isla de Tenerife');
$missionSlug = (string) ($mission['slug'] ?? '');
$moduleSlug = (string) ($mission['game_module'] ?? '');
$phases = is_array($mission['phases'] ?? null) ? $mission['phases'] : [];
$rewards = is_array($mission['rewards'] ?? null) ? $mission['rewards'] : [];
$totalPhases = count($phases);
$completedPhases = (int) ($mission['completed_phases'] ?? 0);
$hasMultiplePhases = $totalPhases > 1;
$isRepeatable = !empty($mission['is_repeatable']);
$progressPercent = $totalPhases > 0 ? (int) round(($completedPhases / $totalPhases) * 100) : 0;

$worldUrl = '/worlds/' . rawurlencode($worldSlug);
$missionUrl = $worldUrl . '/missions/' . rawurlencode($missionSlug);
$playBaseUrl = $missionUrl . '/play';

$stateLabel = static fn (string $st): string => match ($st) {
    'completed' => 'Completada',
    'in_progress' => 'En curso',
    'available' => 'Disponible',
    default => 'Bloqueada',
};

$statePillClass = static fn (string $st): string => match ($st) {
    'completed' => 'smw-pill-ok',
    'in_progress' => 'smw-pill-progress',
    'available' => 'smw-pill-available',
    default => 'smw-pill-locked',
};

$phaseBadgeIcon = static function (array $phase): string {
    $code = strtolower((string) ($phase['phase_code'] ?? ''));
    $type = strtolower((string) ($phase['phase_type'] ?? ''));

    if (str_contains($code, 'ping-pong') || str_contains($code, 'pin-pon') || str_contains($code, 'pong')) {
        return '🏓';
    }
    if (str_contains($code, 'snorkel') || str_contains($code, 'snorkle') || str_contains($code, 'buceo')) {
        return '🤿';
    }
    if (str_contains($code, 'avion') || str_contains($code, 'vuelo') || str_contains($code, 'plane')) {
        return '✈️';
    }
    if (str_contains($code, 'paracaid') || str_contains($code, 'salto') || str_contains($code, 'jump')) {
        return '🪂';
    }
    if (str_contains($code, 'ola') || str_contains($code, 'rio') || str_contains($code, 'marea')) {
        return '🌊';
    }
    if (str_contains($code, 'delfin') || str_contains($code, 'kayak') || str_contains($code, 'remada')) {
        return '🐬';
    }
    if (str_contains($code, 'buggy') || str_contains($code, 'rally')) {
        return '🏎️';
    }
    if (str_contains($code, 'volcan') || str_contains($code, 'cumbre') || str_contains($code, 'teide')) {
        return '🌋';
    }

    return match ($type) {
        'skill' => '🎯',
        'puzzle' => '🧩',
        'sequence' => '🎵',
        'memory' => '🃏',
        'exploration' => '🧭',
        'quiz' => '❓',
        'sorting' => '📦',
        default => '🎮',
    };
};

// Registro compartido de selectores/mapas visuales de etapas multi-fase (única fuente de verdad con WorldController)
$missionMapConfig = is_array($missionMapConfig ?? null) ? $missionMapConfig : null;
if ($missionMapConfig === null) {
    $mapRegistryFile = __DIR__ . '/partials/mission_map_registry.php';
    $mapRegistry = is_file($mapRegistryFile) ? (require $mapRegistryFile) : [];
    if (is_array($mapRegistry)) {
        $missionMapConfig = $mapRegistry[$missionSlug] ?? $mapRegistry[$moduleSlug] ?? null;
    }
}
$customSelectorPartial = is_array($missionMapConfig) && is_string($missionMapConfig['partial'] ?? null)
    ? (string) $missionMapConfig['partial']
    : null;
$backToSelectorLabel = is_array($missionMapConfig) && !empty($missionMapConfig['back_label'])
    ? (string) $missionMapConfig['back_label']
    : '← Elegir fase';
$celebrationSelectorLabel = is_array($missionMapConfig) && !empty($missionMapConfig['celebration_label'])
    ? (string) $missionMapConfig['celebration_label']
    : '← Elegir fase';
?>
<?php if ($selectedPhase === null): ?>
<?php if ($customSelectorPartial !== null && is_file($customSelectorPartial)): ?>
    <?php require $customSelectorPartial; ?>
<?php else: ?>
<section class="smw-card smw-phase-selector" aria-labelledby="smw-phase-selector-title">
    <div class="smw-row-between smw-phase-selector-nav">
        <div class="smw-actions">
            <a href="<?= $e($worldUrl) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">← Mapa de <?= $e($worldName) ?></a>
            <a href="<?= $e($missionUrl) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">Ficha</a>
        </div>
        <?php if (!empty($mission['code']) || !empty($mission['zone_label'])): ?>
            <span class="smw-mission-code">
                <?= $e($mission['code'] ?? '') ?><?= (!empty($mission['code']) && !empty($mission['zone_label'])) ? ' · ' : '' ?><?= $e($mission['zone_label'] ?? '') ?>
            </span>
        <?php endif; ?>
    </div>

    <header class="smw-phase-selector-header">
        <p class="smw-kicker">Selector de fases · Elige por dónde empezar</p>
        <h1 id="smw-phase-selector-title" class="smw-title smw-title--small"><?= $e($mission['name'] ?? '') ?></h1>
        <?php if (!empty($mission['short_description'])): ?>
            <p class="smw-text"><?= $e($mission['short_description']) ?></p>
        <?php endif; ?>
    </header>

    <div class="smw-phase-selector-progress" role="region" aria-label="Progreso global de la misión">
        <div class="smw-phase-selector-progress-top">
            <strong class="smw-phase-selector-progress-label">
                <?php if ($totalPhases > 0 && $completedPhases >= $totalPhases): ?>
                    ¡<?= $completedPhases ?> / <?= $totalPhases ?> fases completadas! Misión superada
                <?php else: ?>
                    <?= $completedPhases ?> / <?= $totalPhases ?> fases completadas para obtener el sello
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
                        <?= $obtained ? '🏅 Sello conseguido: ' : '🏅 Recompensa: ' ?><?= $e($rew['title'] ?? '') ?>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="smw-phase-selector-grid">
        <?php foreach ($phases as $index => $ph): ?>
            <?php
            $pState = (string) ($ph['state'] ?? 'available');
            $pCode = (string) ($ph['phase_code'] ?? '');
            $pOrder = (int) ($ph['display_order'] ?? ($index + 1));
            $pScore = $ph['score'] ?? null;
            $pFragment = $ph['fragment_obtained'] ?? null;
            $phasePlayUrl = $playBaseUrl . '?phase=' . rawurlencode($pCode);
            $canLaunch = $pState !== 'locked' && ($pState !== 'completed' || $isRepeatable);
            $ctaLabel = match ($pState) {
                'completed' => '↻ Repetir fase',
                'in_progress' => '▶ Continuar fase',
                default => '▶ Jugar fase',
            };
            ?>
            <article class="smw-phase-card smw-phase-card--<?= $e($pState) ?>">
                <div class="smw-phase-card-top">
                    <div class="smw-phase-card-badge">
                        <span class="smw-phase-card-icon" aria-hidden="true"><?= $phaseBadgeIcon($ph) ?></span>
                        <span class="smw-phase-card-order">Fase <?= $pOrder ?></span>
                    </div>
                    <span class="smw-pill <?= $e($statePillClass($pState)) ?>">
                        <?= $e($stateLabel($pState)) ?>
                    </span>
                </div>

                <h2 class="smw-phase-card-title"><?= $e($ph['name'] ?? '') ?></h2>
                <p class="smw-phase-card-desc"><?= $e($ph['description'] ?? '') ?></p>

                <div class="smw-phase-card-meta">
                    <?php if ($pScore !== null): ?>
                        <span class="smw-phase-card-score">🏆 Mejor puntuación: <strong><?= (int) $pScore ?></strong></span>
                    <?php endif; ?>
                    <?php if (!empty($pFragment)): ?>
                        <span class="smw-fragment-tag">★ Fragmento: <?= $e($pFragment) ?></span>
                    <?php else: ?>
                        <span class="smw-phase-card-frag-pending">Fragmento pendiente</span>
                    <?php endif; ?>
                </div>

                <div class="smw-phase-card-footer">
                    <?php if ($canLaunch): ?>
                        <a href="<?= $e($phasePlayUrl) ?>"
                           class="smw-btn <?= $pState === 'completed' ? 'smw-btn-secondary' : 'smw-btn-primary' ?> smw-btn-block">
                            <?= $ctaLabel ?>
                        </a>
                    <?php elseif ($pState === 'completed'): ?>
                        <span class="smw-pill smw-pill-ok">✓ Fase completada</span>
                    <?php else: ?>
                        <span class="smw-pill smw-pill-locked">🔒 Fase bloqueada</span>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<?php else: ?>
<?php
$phaseCode = (string) ($selectedPhase['phase_code'] ?? '');
$sandboxUrl = '/games/sandbox/' . rawurlencode($moduleSlug) . '/' . rawurlencode($phaseCode);
?>
<section class="smw-card">
    <div class="smw-row-between" style="margin-bottom:0.7rem;">
        <div class="smw-actions">
            <a href="<?= $e($worldUrl) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">← Mapa de <?= $e($worldName) ?></a>
            <?php if ($hasMultiplePhases): ?>
                <a href="<?= $e($playBaseUrl) ?>" class="smw-btn smw-btn-ghost smw-btn-sm"><?= $e($backToSelectorLabel) ?></a>
            <?php endif; ?>
            <a href="<?= $e($missionUrl) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">Ficha</a>
        </div>
        <h1 class="smw-title" style="margin:0;font-size:1.25rem;"><?= $e($mission['name'] ?? '') ?></h1>
    </div>

    <div id="smw-game-host"
         class="smw-game-shell is-fullscreen"
         data-world-slug="<?= $e($worldSlug) ?>"
         data-world-name="<?= $e($worldName) ?>"
         data-mission-slug="<?= $e($missionSlug) ?>"
         data-phase-code="<?= $e($phaseCode) ?>"
         data-csrf-token="<?= $e($csrfToken) ?>"
         data-mission-url="<?= $e($missionUrl) ?>"
         data-world-url="<?= $e($worldUrl) ?>"
         data-play-url="<?= $e($playBaseUrl) ?>"
         data-has-multiple-phases="<?= $hasMultiplePhases ? '1' : '0' ?>"
         data-selector-label="<?= $e($celebrationSelectorLabel) ?>">

        <div class="smw-game-topbar">
            <span style="font-family:var(--smw-font-pixel);color:#f7c948;font-size:0.86rem;">
                <?= $e($selectedPhase['name'] ?? '') ?>
            </span>
            <div class="smw-actions">
                <?php if ($hasMultiplePhases): ?>
                    <a href="<?= $e($playBaseUrl) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">
                        <?= $e($backToSelectorLabel) ?>
                    </a>
                <?php endif; ?>
                <button type="button" id="smw-game-fullscreen-btn" class="smw-btn smw-btn-secondary smw-btn-sm">
                    ✕ Salir pantalla completa
                </button>
                <button type="button" id="smw-game-restart-btn" class="smw-btn smw-btn-ghost smw-btn-sm">
                    ↻ Reiniciar
                </button>
            </div>
        </div>

        <iframe id="smw-game-iframe"
                class="smw-game-iframe"
                src="<?= $e($sandboxUrl) ?>"
                sandbox="allow-scripts"
                allow="fullscreen"
                referrerpolicy="no-referrer"
                title="Minijuego: <?= $e($mission['name'] ?? '') ?> — <?= $e($selectedPhase['name'] ?? '') ?>">
        </iframe>

        <div class="smw-game-status-bar">
            <span id="smw-game-status-text" class="smw-muted">Cargando minijuego en entorno seguro...</span>
            <span class="smw-muted" style="font-size:0.78rem;">Táctil y teclado · Progreso guardado</span>
        </div>
    </div>

    <div id="smw-game-celebration" class="smw-celebration-box" hidden role="status" aria-live="polite">
        <h2 id="smw-celebration-title" class="smw-h2" style="color:#4ade80;">¡Misión superada!</h2>
        <div id="smw-celebration-body" class="smw-text" style="color:#f8fafc;"></div>
        <div id="smw-celebration-actions" class="smw-actions smw-mt-sm"></div>
    </div>
</section>
<script src="/assets/js/smw-game-host.js" defer></script>
<?php endif; ?>
