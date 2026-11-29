<?php
declare(strict_types=1);
/** @var array<string, mixed> $currentUser */
/** @var string $csrfField */
/** @var array<string, array<string, string>> $categories */
/** @var array<string, array<string, mixed>> $areas */
/** @var array<string, array<string, array<string, mixed>>> $feelingGroups */
/** @var array<string, array<string, string>> $quickTagsByCategory */
/** @var array<string, array<string, mixed>> $promptsByCategory */
/** @var array{source_path: ?string, area_code: ?string, sub_area_code: ?string, hint: ?string} $sourceContext */
/** @var array<string, mixed> $old */
/** @var array<int, string> $errors */
/** @var int|null $errorStep */
/** @var array<string, mixed>|null $successFlash */
/** @var array<int, array<string, mixed>> $myIdeas */
/** @var bool $schemaReady */
/** @var string $wizardConfigJson */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$nickname = (string) ($currentUser['nickname'] ?? 'Aventurero');
$selectedCategory = (string) ($old['category'] ?? '');
$selectedArea = (string) ($old['area_code'] ?? '');
$selectedSubArea = (string) ($old['sub_area_code'] ?? '');
$selectedFeeling = (string) ($old['feeling_code'] ?? '');
$selectedQuickTags = is_array($old['quick_tags'] ?? null) ? $old['quick_tags'] : [];
$oldPrimary = (string) ($old['prompt_primary'] ?? '');
$oldSecondary = (string) ($old['prompt_secondary'] ?? '');
$oldSourcePath = (string) ($old['source_path'] ?? '');
$initialStep = $errorStep !== null && $errorStep >= 1 && $errorStep <= 5 ? $errorStep : 1;
$ideasCount = count($myIdeas);

$activePromptMeta = $promptsByCategory[$selectedCategory !== '' ? $selectedCategory : 'new_idea'] ?? $promptsByCategory['new_idea'];
?>

<section class="smw-ideas-shell" data-ideas-root>
    <div class="smw-ideas-top">
        <div>
            <h1 class="smw-ideas-title">💡 Taller de Ideas</h1>
            <p class="smw-ideas-lead">
                ¿Se te ocurrió algo genial o algo te costó en el juego? ¡Cuéntanoslo paso a paso!
            </p>
        </div>
        <div class="smw-ideas-tabs" role="tablist" aria-label="Secciones del Taller de Ideas" data-ideas-tabs>
            <button type="button"
                    class="smw-ideas-tab is-active"
                    role="tab"
                    id="tab-btn-create"
                    aria-selected="true"
                    aria-controls="panel-create-idea"
                    data-ideas-tab="create">
                ✨ Crear nueva idea
            </button>
            <button type="button"
                    class="smw-ideas-tab"
                    role="tab"
                    id="tab-btn-my-ideas"
                    aria-selected="false"
                    aria-controls="my-ideas"
                    data-ideas-tab="my-ideas">
                📬 Mis ideas enviadas
                <span class="smw-ideas-tab-count"><?= $ideasCount ?></span>
            </button>
        </div>
    </div>

    <?php if (is_array($successFlash)): ?>
        <div class="smw-ideas-celebration" role="status" aria-live="polite">
            <div class="smw-ideas-celebration-stars" aria-hidden="true">✨ 🌟 🎉 ✨</div>
            <div class="smw-ideas-celebration-body">
                <img src="/assets/images/merengue-cap.svg" alt="" width="54" height="54" class="smw-ideas-celebration-cap">
                <div>
                    <h2>¡Genial, <?= $e($successFlash['nickname'] ?? $nickname) ?>! ¡Tu idea ya ha llegado al buzón!</h2>
                    <p>
                        Muchas gracias por ayudarnos a hacer Super Marta World aún más divertido.
                        Ya puedes verla y seguir su estado en <strong>«Mis ideas enviadas»</strong>.
                    </p>
                    <div class="smw-ideas-celebration-actions">
                        <button type="button" class="smw-btn smw-btn-primary" data-open-tab="my-ideas">
                            📬 Ver mis ideas enviadas
                        </button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$schemaReady): ?>
        <div class="smw-alert smw-alert-warn" role="alert">
            El Taller de Ideas está terminando de activarse en la base de datos. Vuelve a intentarlo en unos minutos.
        </div>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="smw-alert smw-alert-error smw-ideas-server-errors" role="alert">
            <strong>¡Ups! Falta un detallito antes de enviar tu idea:</strong>
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= $e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- PANEL 1: ASISTENTE VISUAL PASO A PASO -->
    <div id="panel-create-idea"
         class="smw-ideas-panel is-active"
         role="tabpanel"
         aria-labelledby="tab-btn-create"
         data-ideas-panel="create">

        <div class="smw-wizard"
             data-ideas-wizard
             data-initial-step="<?= $initialStep ?>"
             data-source-hint="<?= $e($sourceContext['hint'] ?? '') ?>"
             data-wizard-config="<?= $e($wizardConfigJson) ?>">

            <!-- Bocadillo acompañante de Merengue -->
            <div class="smw-merengue-guide" aria-live="polite">
                <div class="smw-merengue-avatar">
                    <img src="/assets/images/merengue-cap.svg" alt="Merengue, tu guía de Super Marta World" width="52" height="52">
                </div>
                <div class="smw-merengue-bubble">
                    <span class="smw-merengue-name">Merengue dice:</span>
                    <p class="smw-merengue-text" data-guide-text>
                        ¡Hola, <?= $e($nickname) ?>! Cuéntame tu idea paso a paso, ¡es súper fácil!
                    </p>
                </div>
            </div>

            <!-- Barra de progreso tipo mapa de aventura (5 paradas) -->
            <nav class="smw-map-progress" aria-label="Pasos del Taller de Ideas" data-progress-nav>
                <ol class="smw-map-steps">
                    <li class="smw-map-step is-current" data-step-indicator="1">
                        <button type="button" class="smw-map-step-btn" data-jump-step="1" aria-current="step">
                            <span class="smw-map-dot">1</span>
                            <span class="smw-map-label">Tipo</span>
                        </button>
                    </li>
                    <li class="smw-map-step" data-step-indicator="2">
                        <button type="button" class="smw-map-step-btn" data-jump-step="2" disabled>
                            <span class="smw-map-dot">2</span>
                            <span class="smw-map-label">Lugar</span>
                        </button>
                    </li>
                    <li class="smw-map-step" data-step-indicator="3">
                        <button type="button" class="smw-map-step-btn" data-jump-step="3" disabled>
                            <span class="smw-map-dot">3</span>
                            <span class="smw-map-label">Emoción</span>
                        </button>
                    </li>
                    <li class="smw-map-step" data-step-indicator="4">
                        <button type="button" class="smw-map-step-btn" data-jump-step="4" disabled>
                            <span class="smw-map-dot">4</span>
                            <span class="smw-map-label">Tu idea</span>
                        </button>
                    </li>
                    <li class="smw-map-step" data-step-indicator="5">
                        <button type="button" class="smw-map-step-btn" data-jump-step="5" disabled>
                            <span class="smw-map-dot">5</span>
                            <span class="smw-map-label">¡Enviar!</span>
                        </button>
                    </li>
                </ol>
            </nav>

            <!-- Mensaje de aviso amigable de paso (validación cliente) -->
            <div class="smw-wizard-inline-alert" role="alert" data-step-alert hidden></div>

            <form method="post"
                  action="/ideas"
                  class="smw-wizard-form"
                  data-ideas-form
                  data-prevent-double-submit
                  novalidate>
                <?= $csrfField ?>
                <input type="hidden" name="device_class" value="desktop" data-ctx-device>
                <input type="hidden" name="display_mode" value="browser" data-ctx-display>
                <input type="hidden" name="source_path" value="<?= $e($oldSourcePath) ?>" data-ctx-source>

                <!-- PASO 1: ¿QUÉ QUIERES CONTARNOS HOY? -->
                <fieldset class="smw-wizard-step is-active" data-wizard-step="1">
                    <legend class="smw-step-heading">
                        <span class="smw-step-badge">Paso 1 de 5</span>
                        ¿Qué quieres contarnos hoy?
                    </legend>
                    <p class="smw-step-sub">Toca una tarjeta para empezar tu aventura de ideas:</p>

                    <div class="smw-choice-grid smw-choice-grid--categories">
                        <?php foreach ($categories as $catCode => $cat): ?>
                            <?php $checked = $selectedCategory === $catCode; ?>
                            <label class="smw-idea-card smw-idea-card--<?= $e($catCode) ?><?= $checked ? ' is-selected' : '' ?>"
                                   data-choice-card="category">
                                <input type="radio"
                                       name="category"
                                       value="<?= $e($catCode) ?>"
                                       class="smw-sr-input"
                                       required
                                       <?= $checked ? 'checked' : '' ?>>
                                <span class="smw-idea-card-icon" aria-hidden="true"><?= $e($cat['icon']) ?></span>
                                <span class="smw-idea-card-copy">
                                    <strong><?= $e($cat['label']) ?></strong>
                                    <small><?= $e($cat['subtitle']) ?></small>
                                </span>
                                <span class="smw-idea-card-check" aria-hidden="true">✓</span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="smw-wizard-nav">
                        <span></span>
                        <button type="button" class="smw-btn smw-btn-primary smw-btn-lg" data-next-step="2">
                            Siguiente ➜
                        </button>
                    </div>
                </fieldset>

                <!-- PASO 2: ¿EN QUÉ LUGAR DE SUPER MARTA WORLD? -->
                <fieldset class="smw-wizard-step" data-wizard-step="2">
                    <legend class="smw-step-heading">
                        <span class="smw-step-badge">Paso 2 de 5</span>
                        ¿En qué lugar de Super Marta World?
                    </legend>

                    <?php if (!empty($sourceContext['hint'])): ?>
                        <div class="smw-context-hint" role="status">
                            <span aria-hidden="true">🧭</span>
                            <span><?= $e($sourceContext['hint']) ?></span>
                        </div>
                    <?php endif; ?>

                    <p class="smw-step-sub">Elige el mapa, minijuego o rincón sobre el que quieres hablarnos:</p>

                    <div class="smw-choice-grid smw-choice-grid--areas">
                        <?php foreach ($areas as $areaCode => $area): ?>
                            <?php
                            $checkedArea = $selectedArea === $areaCode;
                            $subAreas = is_array($area['sub_areas'] ?? null) ? $area['sub_areas'] : [];
                            ?>
                            <label class="smw-idea-card smw-idea-card--area<?= $checkedArea ? ' is-selected' : '' ?>"
                                   data-choice-card="area_code"
                                   data-has-subareas="<?= $subAreas !== [] ? '1' : '0' ?>">
                                <input type="radio"
                                       name="area_code"
                                       value="<?= $e($areaCode) ?>"
                                       class="smw-sr-input"
                                       required
                                       <?= $checkedArea ? 'checked' : '' ?>>
                                <span class="smw-idea-card-icon" aria-hidden="true"><?= $e($area['icon']) ?></span>
                                <span class="smw-idea-card-copy">
                                    <strong><?= $e($area['label']) ?></strong>
                                    <small><?= $e($area['subtitle']) ?></small>
                                </span>
                                <span class="smw-idea-card-check" aria-hidden="true">✓</span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <!-- Sub-chips opcionales por lugar (ej. Hotel Hard Rock: Ping-Pong, Snorkel, Plano, Todo el hotel) -->
                    <?php foreach ($areas as $areaCode => $area): ?>
                        <?php
                        $subAreas = is_array($area['sub_areas'] ?? null) ? $area['sub_areas'] : [];
                        if ($subAreas === []) {
                            continue;
                        }
                        $isSubActive = $selectedArea === $areaCode;
                        ?>
                        <div class="smw-subarea-box<?= $isSubActive ? ' is-visible' : '' ?>"
                             data-subarea-group="<?= $e($areaCode) ?>"
                             <?= $isSubActive ? '' : 'hidden' ?>>
                            <p class="smw-subarea-title">
                                ¿De qué parte de <strong><?= $e($area['label']) ?></strong> exactamente? <span class="smw-optional-tag">(Opcional)</span>
                            </p>
                            <div class="smw-chip-row">
                                <?php foreach ($subAreas as $subCode => $sub): ?>
                                    <?php $subChecked = $isSubActive && $selectedSubArea === $subCode; ?>
                                    <label class="smw-chip-option<?= $subChecked ? ' is-selected' : '' ?>" data-choice-card="sub_area_code">
                                        <input type="radio"
                                               name="sub_area_code"
                                               value="<?= $e($subCode) ?>"
                                               class="smw-sr-input"
                                               <?= $subChecked ? 'checked' : '' ?>>
                                        <span aria-hidden="true"><?= $e($sub['icon']) ?></span>
                                        <span><?= $e($sub['label']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <div class="smw-wizard-nav">
                        <button type="button" class="smw-btn smw-btn-ghost smw-btn-lg" data-prev-step="1">
                            ← Anterior
                        </button>
                        <button type="button" class="smw-btn smw-btn-primary smw-btn-lg" data-next-step="3">
                            Siguiente ➜
                        </button>
                    </div>
                </fieldset>

                <!-- PASO 3: ¿CÓMO DE IMPORTANTE ES O CÓMO TE SENTISTE? -->
                <fieldset class="smw-wizard-step" data-wizard-step="3">
                    <legend class="smw-step-heading">
                        <span class="smw-step-badge">Paso 3 de 5</span>
                        <span data-feeling-heading>¿Cómo de importante es o cómo te sentiste?</span>
                    </legend>
                    <p class="smw-step-sub" data-feeling-sub>Toca la carita que mejor explica lo que sientes:</p>

                    <?php foreach ($feelingGroups as $groupKey => $groupItems): ?>
                        <div class="smw-feeling-group" data-feeling-group="<?= $e($groupKey) ?>">
                            <div class="smw-choice-grid smw-choice-grid--feelings">
                                <?php foreach ($groupItems as $fCode => $fMeta): ?>
                                    <?php $fChecked = $selectedFeeling === $fCode; ?>
                                    <label class="smw-idea-card smw-idea-card--feeling<?= $fChecked ? ' is-selected' : '' ?>"
                                           data-choice-card="feeling_code">
                                        <input type="radio"
                                               name="feeling_code"
                                               value="<?= $e($fCode) ?>"
                                               class="smw-sr-input"
                                               required
                                               <?= $fChecked ? 'checked' : '' ?>>
                                        <span class="smw-idea-card-icon smw-idea-card-icon--lg" aria-hidden="true"><?= $e($fMeta['icon']) ?></span>
                                        <span class="smw-idea-card-copy">
                                            <strong><?= $e($fMeta['label']) ?></strong>
                                            <small><?= $e($fMeta['subtitle']) ?></small>
                                        </span>
                                        <span class="smw-idea-card-check" aria-hidden="true">✓</span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <div class="smw-wizard-nav">
                        <button type="button" class="smw-btn smw-btn-ghost smw-btn-lg" data-prev-step="2">
                            ← Anterior
                        </button>
                        <button type="button" class="smw-btn smw-btn-primary smw-btn-lg" data-next-step="4">
                            Siguiente ➜
                        </button>
                    </div>
                </fieldset>

                <!-- PASO 4: CONSTRUCTOR ASISTIDO -->
                <fieldset class="smw-wizard-step" data-wizard-step="4">
                    <legend class="smw-step-heading">
                        <span class="smw-step-badge">Paso 4 de 5</span>
                        ¡Cuéntanos tu idea sin quedarte en blanco!
                    </legend>

                    <!-- Bloque 4A: Pistas rápidas tocables (máx. 3) -->
                    <div class="smw-builder-block">
                        <div class="smw-builder-head">
                            <span class="smw-builder-title">🏷️ Elige hasta 3 pistas rápidas <span class="smw-optional-tag">(Opcional, ¡ayuda mucho!)</span></span>
                            <span class="smw-tag-counter" data-tag-counter>0 / 3 elegidas</span>
                        </div>
                        <div class="smw-tag-limit-hint" data-tag-limit-hint hidden>
                            ¡Ya elegiste 3 pistas! Toca una para quitarla si quieres cambiarla.
                        </div>

                        <?php foreach ($quickTagsByCategory as $catCode => $tagsMap): ?>
                            <div class="smw-chip-row smw-tags-group" data-tags-group="<?= $e($catCode) ?>">
                                <?php foreach ($tagsMap as $tagCode => $tagLabel): ?>
                                    <?php $tagChecked = ($selectedCategory === $catCode) && in_array($tagCode, $selectedQuickTags, true); ?>
                                    <label class="smw-chip-option smw-chip-option--tag<?= $tagChecked ? ' is-selected' : '' ?>" data-tag-chip>
                                        <input type="checkbox"
                                               name="quick_tags[]"
                                               value="<?= $e($tagCode) ?>"
                                               class="smw-sr-input"
                                               <?= $tagChecked ? 'checked' : '' ?>>
                                        <span><?= $e($tagLabel) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Bloque 4B: Pregunta 1 (obligatoria) + botones Empieza mi frase -->
                    <div class="smw-builder-block">
                        <label for="smw_prompt_primary" class="smw-prompt-label" data-primary-label>
                            <?= $e($activePromptMeta['primary_label'] ?? '¿Cómo imaginas tu idea?') ?>
                        </label>

                        <div class="smw-starters-wrap" data-primary-starters-wrap>
                            <span class="smw-starters-caption">✨ Empieza mi frase:</span>
                            <div class="smw-starters-row" data-primary-starters>
                                <?php foreach (($activePromptMeta['primary_starters'] ?? []) as $starter): ?>
                                    <button type="button"
                                            class="smw-starter-btn"
                                            data-starter-target="smw_prompt_primary"
                                            data-starter-text="<?= $e($starter) ?>">
                                        «<?= $e($starter) ?>»
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <textarea id="smw_prompt_primary"
                                  name="prompt_primary"
                                  class="smw-idea-textarea"
                                  rows="4"
                                  maxlength="300"
                                  required
                                  placeholder="<?= $e($activePromptMeta['primary_placeholder'] ?? '') ?>"
                                  data-primary-input><?= $e($oldPrimary) ?></textarea>

                        <div class="smw-textarea-meta">
                            <span class="smw-min-hint" data-primary-min-hint>Escribe unas pocas palabras para que lo entendamos genial.</span>
                            <span class="smw-char-count" data-char-count="smw_prompt_primary"><?= mb_strlen($oldPrimary, 'UTF-8') ?> / 300</span>
                        </div>
                    </div>

                    <!-- Bloque 4C: Pregunta 2 (opcional) + starter chips si aplica -->
                    <div class="smw-builder-block">
                        <label for="smw_prompt_secondary" class="smw-prompt-label">
                            <span data-secondary-label><?= $e($activePromptMeta['secondary_label'] ?? '¿Qué es lo más divertido de esta idea?') ?></span>
                            <span class="smw-optional-tag">(Opcional)</span>
                        </label>

                        <div class="smw-starters-wrap" data-secondary-starters-wrap<?= empty($activePromptMeta['secondary_starters']) ? ' hidden' : '' ?>>
                            <span class="smw-starters-caption">✨ Empieza mi frase:</span>
                            <div class="smw-starters-row" data-secondary-starters>
                                <?php foreach (($activePromptMeta['secondary_starters'] ?? []) as $starter): ?>
                                    <button type="button"
                                            class="smw-starter-btn"
                                            data-starter-target="smw_prompt_secondary"
                                            data-starter-text="<?= $e($starter) ?>">
                                        «<?= $e($starter) ?>»
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <textarea id="smw_prompt_secondary"
                                  name="prompt_secondary"
                                  class="smw-idea-textarea"
                                  rows="3"
                                  maxlength="300"
                                  placeholder="<?= $e($activePromptMeta['secondary_placeholder'] ?? '') ?>"
                                  data-secondary-input><?= $e($oldSecondary) ?></textarea>

                        <div class="smw-textarea-meta">
                            <span class="smw-min-hint">Si quieres puedes dejar este cuadro vacío.</span>
                            <span class="smw-char-count" data-char-count="smw_prompt_secondary"><?= mb_strlen($oldSecondary, 'UTF-8') ?> / 300</span>
                        </div>
                    </div>

                    <!-- Recordatorio amigable de privacidad anti-PII -->
                    <div class="smw-privacy-pill" role="note">
                        <span class="smw-privacy-shield" aria-hidden="true">🛡️</span>
                        <span><strong>¡Recuerda!</strong> No escribas tu nombre real, teléfono, correo, colegio ni dirección.</span>
                    </div>

                    <div class="smw-wizard-nav">
                        <button type="button" class="smw-btn smw-btn-ghost smw-btn-lg" data-prev-step="3">
                            ← Anterior
                        </button>
                        <button type="button" class="smw-btn smw-btn-primary smw-btn-lg" data-next-step="5">
                            Ver mi Tarjeta de Idea ➜
                        </button>
                    </div>
                </fieldset>

                <!-- PASO 5: ¡MIRA TU TARJETA DE IDEA! -->
                <fieldset class="smw-wizard-step" data-wizard-step="5">
                    <legend class="smw-step-heading">
                        <span class="smw-step-badge">Paso 5 de 5</span>
                        ¡Mira tu Tarjeta de Idea!
                    </legend>
                    <p class="smw-step-sub">Así llegará tu postal al buzón del creador de Super Marta World:</p>

                    <article class="smw-postcard" aria-label="Resumen de tu Tarjeta de Idea">
                        <header class="smw-postcard-head">
                            <div class="smw-postcard-stamp">
                                <img src="/assets/images/merengue-cap.svg" alt="" width="34" height="34">
                                <span>POSTAL DE IDEAS · SMW</span>
                            </div>
                            <span class="smw-postcard-author">De: <strong><?= $e($nickname) ?></strong></span>
                        </header>

                        <div class="smw-postcard-badges">
                            <span class="smw-postcard-pill smw-postcard-pill--cat" data-preview-category>—</span>
                            <span class="smw-postcard-pill smw-postcard-pill--area" data-preview-area>—</span>
                            <span class="smw-postcard-pill smw-postcard-pill--feeling" data-preview-feeling>—</span>
                        </div>

                        <div class="smw-postcard-tags" data-preview-tags-wrap hidden>
                            <span class="smw-postcard-label">Pistas elegidas:</span>
                            <div class="smw-postcard-tag-list" data-preview-tags></div>
                        </div>

                        <div class="smw-postcard-body">
                            <div class="smw-postcard-q">
                                <strong data-preview-primary-label>Tu idea:</strong>
                                <p data-preview-primary>—</p>
                            </div>
                            <div class="smw-postcard-q" data-preview-secondary-wrap hidden>
                                <strong data-preview-secondary-label>Más detalles:</strong>
                                <p data-preview-secondary></p>
                            </div>
                        </div>
                    </article>

                    <div class="smw-wizard-nav smw-wizard-nav--final">
                        <button type="button" class="smw-btn smw-btn-ghost smw-btn-lg" data-prev-step="4">
                            ← Cambiar algo
                        </button>
                        <button type="submit"
                                class="smw-btn smw-btn-primary smw-btn-lg smw-btn-send"
                                data-submitting-label="🚀 Enviando tu idea...">
                            🚀 ¡Enviar mi idea!
                        </button>
                    </div>
                </fieldset>
            </form>
        </div>
    </div>

    <!-- PANEL 2: MIS IDEAS ENVIADAS (EXCLUSIVO DEL JUGADOR AUTENTICADO) -->
    <section id="my-ideas"
             class="smw-ideas-panel smw-my-ideas-section"
             role="tabpanel"
             aria-labelledby="tab-btn-my-ideas"
             data-ideas-panel="my-ideas">
        <div class="smw-my-ideas-head">
            <div>
                <h2 class="smw-my-ideas-title">📬 Mis ideas enviadas (<?= $ideasCount ?>)</h2>
                <p class="smw-my-ideas-sub">
                    Solo tú y el creador podéis ver tus ideas. Aquí verás cómo avanza cada una.
                </p>
            </div>
            <button type="button" class="smw-btn smw-btn-secondary smw-btn-sm" data-open-tab="create">
                ✨ Enviar otra idea
            </button>
        </div>

        <?php if ($myIdeas === []): ?>
            <div class="smw-my-ideas-empty">
                <div class="smw-my-ideas-empty-icon" aria-hidden="true">💡</div>
                <h3>Todavía no has enviado ninguna idea</h3>
                <p>¡Anímate! Tu opinión ayuda a imaginar nuevos mundos, juegos y mejoras en Super Marta World.</p>
                <button type="button" class="smw-btn smw-btn-primary" data-open-tab="create">
                    ✨ Crear mi primera idea
                </button>
            </div>
        <?php else: ?>
            <div class="smw-my-ideas-list">
                <?php foreach ($myIdeas as $idea): ?>
                    <?php
                    $catMeta = $idea['category_meta'];
                    $areaMeta = $idea['area_meta'];
                    $subMeta = $idea['sub_area_meta'];
                    $feelMeta = $idea['feeling_meta'];
                    $stMeta = $idea['status_meta'];
                    $tags = is_array($idea['quick_tags'] ?? null) ? $idea['quick_tags'] : [];
                    ?>
                    <article class="smw-sent-card">
                        <header class="smw-sent-card-head">
                            <div class="smw-sent-card-meta">
                                <span class="smw-sent-pill smw-sent-pill--cat">
                                    <?= $e($catMeta['icon']) ?> <?= $e($catMeta['label']) ?>
                                </span>
                                <span class="smw-sent-pill">
                                    <?= $e($areaMeta['icon']) ?> <?= $e($areaMeta['label']) ?>
                                    <?php if (is_array($subMeta)): ?>
                                        · <?= $e($subMeta['icon']) ?> <?= $e($subMeta['label']) ?>
                                    <?php endif; ?>
                                </span>
                                <span class="smw-sent-pill">
                                    <?= $e($feelMeta['icon']) ?> <?= $e($feelMeta['label']) ?>
                                </span>
                            </div>
                            <time class="smw-sent-date"><?= $e($idea['created_at_formatted']) ?></time>
                        </header>

                        <div class="smw-sent-status-row">
                            <span class="smw-idea-status <?= $e($stMeta['player_badge']) ?>">
                                <?= $e($stMeta['icon']) ?> <?= $e($stMeta['player_label']) ?>
                            </span>
                            <span class="smw-sent-status-hint"><?= $e($stMeta['player_hint']) ?></span>
                        </div>

                        <?php if ($tags !== []): ?>
                            <div class="smw-sent-tags">
                                <?php foreach ($tags as $tag): ?>
                                    <span class="smw-sent-tag"># <?= $e($tag['label']) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="smw-sent-body">
                            <div class="smw-sent-answer">
                                <small><?= $e($idea['prompt_primary_label']) ?></small>
                                <p><?= nl2br($e($idea['prompt_primary'])) ?></p>
                            </div>
                            <?php if (!empty($idea['prompt_secondary'])): ?>
                                <div class="smw-sent-answer smw-sent-answer--secondary">
                                    <small><?= $e($idea['prompt_secondary_label']) ?></small>
                                    <p><?= nl2br($e($idea['prompt_secondary'])) ?></p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($idea['admin_public_reply'])): ?>
                            <div class="smw-creator-reply">
                                <img src="/assets/images/merengue-cap.svg" alt="" width="36" height="36" class="smw-creator-reply-cap">
                                <div class="smw-creator-reply-copy">
                                    <strong>Mensaje del creador de Super Marta World:</strong>
                                    <p><?= nl2br($e($idea['admin_public_reply'])) ?></p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</section>
