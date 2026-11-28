<?php
declare(strict_types=1);
/** @var array<string, mixed> $world */
/** @var array<string, mixed> $mission */
/** @var array<string, mixed> $selectedPhase */
/** @var string $csrfToken */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$worldSlug = (string) ($world['slug'] ?? 'tenerife');
$missionSlug = (string) ($mission['slug'] ?? '');
$moduleSlug = (string) ($mission['game_module'] ?? '');
$phaseCode = (string) ($selectedPhase['phase_code'] ?? '');
$worldUrl = '/worlds/' . rawurlencode($worldSlug);
$missionUrl = $worldUrl . '/missions/' . rawurlencode($missionSlug);
$sandboxUrl = '/games/sandbox/' . rawurlencode($moduleSlug);
?>
<section class="smw-card">
    <div class="smw-row-between" style="margin-bottom:0.7rem;">
        <div class="smw-actions">
            <a href="<?= $e($worldUrl) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">← Mapa de Tenerife</a>
            <a href="<?= $e($missionUrl) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">Ficha</a>
        </div>
        <h1 class="smw-title" style="margin:0;font-size:1.25rem;"><?= $e($mission['name'] ?? '') ?></h1>
    </div>

    <div id="smw-game-host"
         class="smw-game-shell is-fullscreen"
         data-world-slug="<?= $e($worldSlug) ?>"
         data-mission-slug="<?= $e($missionSlug) ?>"
         data-phase-code="<?= $e($phaseCode) ?>"
         data-csrf-token="<?= $e($csrfToken) ?>"
         data-mission-url="<?= $e($missionUrl) ?>"
         data-world-url="<?= $e($worldUrl) ?>">

        <div class="smw-game-topbar">
            <span style="font-family:var(--smw-font-pixel);color:#f7c948;font-size:0.86rem;">
                <?= $e($selectedPhase['name'] ?? '') ?>
            </span>
            <div class="smw-actions">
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
                title="Minijuego: <?= $e($mission['name'] ?? '') ?>">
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
