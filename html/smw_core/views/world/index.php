<?php
declare(strict_types=1);
/** @var array<int, array<string, mixed>> $worlds */
/** @var bool $migrationMissing */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="smw-card">
    <p class="smw-kicker">Atlas de Super Marta World</p>
    <h1 class="smw-title">Mundos de aventura</h1>
    <p class="smw-subtitle">Elige un mundo para explorar su mapa interactivo, superar misiones y coleccionar sellos de viaje.</p>

    <?php if ($migrationMissing): ?>
        <div class="smw-alert smw-alert-warn" role="alert">
            <strong>Base de datos de Fase 3 pendiente:</strong> Importa en phpMyAdmin
            <code>004_phase3_worlds_missions_games.sql</code> y
            <code>002_seed_world_tenerife.sql</code> para activar el mapa de la Isla de Tenerife.
        </div>
    <?php elseif ($worlds === []): ?>
        <div class="smw-alert smw-alert-info">
            Todavía no hay mundos publicados. Importa <code>002_seed_world_tenerife.sql</code> en phpMyAdmin para activar Tenerife.
        </div>
    <?php else: ?>
        <div class="smw-grid">
            <?php foreach ($worlds as $world): ?>
                <?php
                $slug = (string) ($world['slug'] ?? '');
                $percent = (int) ($world['progress_percent'] ?? 0);
                $done = (int) ($world['completed_missions'] ?? 0);
                $total = (int) ($world['total_missions'] ?? 0);
                ?>
                <article class="smw-panel" style="display:flex;flex-direction:column;gap:0.75rem;">
                    <div class="smw-row-between">
                        <span class="smw-kicker" style="margin:0;">Mundo <?= (int) ($world['display_order'] ?? 1) ?></span>
                        <span class="smw-pill smw-pill-ok"><?= $done ?>/<?= $total ?> misiones</span>
                    </div>
                    <h2 class="smw-h2" style="margin:0;"><?= $e($world['name'] ?? '') ?></h2>
                    <?php if (!empty($world['subtitle'])): ?>
                        <p class="smw-mission-zone" style="margin:0;"><?= $e($world['subtitle']) ?></p>
                    <?php endif; ?>
                    <p class="smw-text" style="flex:1;"><?= $e($world['description'] ?? '') ?></p>

                    <div class="smw-progress-track" aria-label="Progreso del mundo: <?= $percent ?>%">
                        <div class="smw-progress-fill" style="width: <?= $percent ?>%;"></div>
                    </div>

                    <div class="smw-actions">
                        <a href="/worlds/<?= $e($slug) ?>" class="smw-btn smw-btn-primary smw-btn-block">
                            Explorar mapa de <?= $e($world['name'] ?? '') ?>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
