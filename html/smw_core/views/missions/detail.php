<?php
declare(strict_types=1);
/** @var array<string, mixed> $world */
/** @var array<string, mixed> $mission */
/** @var array<string, int> $worldStats */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$worldSlug = (string) ($world['slug'] ?? 'tenerife');
$missionSlug = (string) ($mission['slug'] ?? '');
$state = (string) ($mission['state'] ?? 'locked');
$unlocked = !empty($mission['unlocked']);
$playable = !empty($mission['playable']);
$phases = is_array($mission['phases'] ?? null) ? $mission['phases'] : [];
$rewards = is_array($mission['rewards'] ?? null) ? $mission['rewards'] : [];
$missingReqs = is_array($mission['missing_requirements'] ?? null) ? $mission['missing_requirements'] : [];

$stateLabel = static fn (string $st): string => match ($st) {
    'completed' => 'Completada',
    'in_progress' => 'En curso',
    'available' => 'Disponible',
    default => 'Bloqueada',
};
?>
<section class="smw-card">
    <div class="smw-row-between" style="margin-bottom:0.8rem;">
        <a href="/worlds/<?= $e($worldSlug) ?>" class="smw-btn smw-btn-ghost smw-btn-sm">← Volver al mapa de <?= $e($world['name'] ?? '') ?></a>
        <span class="smw-mission-code"><?= $e($mission['code'] ?? '') ?> · <?= $e($mission['zone_label'] ?? '') ?></span>
    </div>

    <h1 class="smw-title"><?= $e($mission['name'] ?? '') ?></h1>
    <p class="smw-lead"><?= $e($mission['description'] ?? '') ?></p>

    <div class="smw-actions" style="margin-bottom:1.1rem;">
        <span class="smw-pill <?= $state === 'completed' ? 'smw-pill-ok' : ($state === 'locked' ? 'smw-pill-locked' : 'smw-pill-available') ?>">
            Estado: <?= $e($stateLabel($state)) ?>
        </span>
        <span class="smw-pill">
            Fases completadas: <?= (int) ($mission['completed_phases'] ?? 0) ?>/<?= (int) ($mission['total_phases'] ?? 0) ?>
        </span>
        <?php if ($playable): ?>
            <span class="smw-pill smw-pill-playable">Minijuego activo</span>
        <?php else: ?>
            <span class="smw-pill smw-pill-soon">Minijuego en preparación</span>
        <?php endif; ?>
        <?php if (!empty($mission['manually_unlocked']) && empty($mission['naturally_unlocked']) && $state !== 'completed'): ?>
            <span class="smw-pill smw-pill-available">✨ Ruta abierta especialmente para ti</span>
        <?php endif; ?>
    </div>

    <?php if (!$unlocked): ?>
        <div class="smw-alert smw-alert-warn">
            <strong>Etapa bloqueada por ahora.</strong> Para abrir esta ruta en Tenerife necesitas completar primero:
            <ul>
                <?php foreach ($missingReqs as $reqLabel): ?>
                    <li><?= $e($reqLabel) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php elseif (!$playable): ?>
        <div class="smw-alert smw-alert-info">
            <strong>Minijuego en preparación:</strong> Esta misión ya está registrada en el mapa de Tenerife con sus fases y recompensas.
            En cuanto se integre su módulo siguiendo el protocolo de Super Marta World, aparecerá aquí el botón para jugarla.
        </div>
    <?php else: ?>
        <div class="smw-actions" style="margin-bottom:1.25rem;">
            <a href="/worlds/<?= $e($worldSlug) ?>/missions/<?= $e($missionSlug) ?>/play" class="smw-btn smw-btn-primary">
                <?= $state === 'completed' ? 'Volver a jugar esta misión' : ($state === 'in_progress' ? 'Continuar aventura' : 'Iniciar misión') ?>
            </a>
        </div>
    <?php endif; ?>

    <h2 class="smw-h2">Fases y fragmentos coleccionables</h2>
    <div class="smw-phase-list">
        <?php foreach ($phases as $ph): ?>
            <?php
            $pState = (string) ($ph['state'] ?? 'locked');
            $pCode = (string) ($ph['phase_code'] ?? '');
            $canPlayPhase = $unlocked && $playable && $pState !== 'locked';
            ?>
            <div class="smw-phase-item smw-phase-item--<?= $e($pState) ?>">
                <div style="flex:1 1 320px;">
                    <div class="smw-actions" style="margin-bottom:0.3rem;">
                        <strong style="color:#f8fafc;">Fase <?= (int) ($ph['display_order'] ?? 1) ?>: <?= $e($ph['name'] ?? '') ?></strong>
                        <span class="smw-pill <?= $pState === 'completed' ? 'smw-pill-ok' : ($pState === 'locked' ? 'smw-pill-locked' : 'smw-pill-available') ?>">
                            <?= $e($stateLabel($pState)) ?>
                        </span>
                    </div>
                    <p class="smw-text"><?= $e($ph['description'] ?? '') ?></p>
                </div>

                <div class="smw-actions">
                    <?php if (!empty($ph['fragment_obtained'])): ?>
                        <span class="smw-fragment-tag">Fragmento: <?= $e($ph['fragment_obtained']) ?></span>
                    <?php else: ?>
                        <span class="smw-muted" style="font-size:0.82rem;">Fragmento oculto</span>
                    <?php endif; ?>

                    <?php if ($canPlayPhase): ?>
                        <a href="/worlds/<?= $e($worldSlug) ?>/missions/<?= $e($missionSlug) ?>/play?phase=<?= $e(rawurlencode($pCode)) ?>"
                           class="smw-btn <?= $pState === 'completed' ? 'smw-btn-ghost' : 'smw-btn-primary' ?> smw-btn-sm">
                            <?= $pState === 'completed' ? 'Repetir fase' : 'Jugar fase' ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($rewards !== []): ?>
        <h2 class="smw-h2 smw-mt-md">Recompensa de esta misión</h2>
        <div class="smw-stamp-grid">
            <?php foreach ($rewards as $rew): ?>
                <?php $obtained = !empty($rew['obtained']); ?>
                <div class="smw-stamp-card<?= $obtained ? ' smw-stamp-card--obtained' : '' ?>">
                    <span class="smw-stamp-title"><?= $e($rew['title'] ?? '') ?></span>
                    <small class="smw-muted"><?= $e($rew['description'] ?? '') ?></small>
                    <span class="smw-pill <?= $obtained ? 'smw-pill-ok' : 'smw-pill-locked' ?>" style="align-self:flex-start;margin-top:0.25rem;">
                        <?= $obtained ? '¡Obtenido!' : 'Al completar todas las fases' ?>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
