/* Super Marta World — Asistente visual «Taller de Ideas» (/ideas)
 * 100% CSP script-src 'self', sin inline scripts ni innerHTML con datos de usuario.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-ideas-root]');
    if (!root) {
        return;
    }

    // -------------------------------------------------------------------------
    // 1. Pestañas: «Crear nueva idea» / «Mis ideas enviadas»
    // -------------------------------------------------------------------------
    var tabButtons = Array.prototype.slice.call(root.querySelectorAll('[data-ideas-tab]'));
    var tabPanels = Array.prototype.slice.call(root.querySelectorAll('[data-ideas-panel]'));

    function activateIdeasTab(tabName, updateHash) {
        var matched = false;
        tabButtons.forEach(function (btn) {
            var isTarget = btn.getAttribute('data-ideas-tab') === tabName;
            if (isTarget) {
                matched = true;
            }
            btn.classList.toggle('is-active', isTarget);
            btn.setAttribute('aria-selected', isTarget ? 'true' : 'false');
        });
        if (!matched) {
            return;
        }
        tabPanels.forEach(function (panel) {
            var isTarget = panel.getAttribute('data-ideas-panel') === tabName;
            panel.classList.toggle('is-active', isTarget);
            panel.hidden = !isTarget;
        });

        if (updateHash && window.history && typeof window.history.replaceState === 'function') {
            var nextUrl = tabName === 'my-ideas'
                ? (window.location.pathname + window.location.search + '#my-ideas')
                : (window.location.pathname + window.location.search);
            window.history.replaceState(null, '', nextUrl);
        }
    }

    if (tabButtons.length > 0 && tabPanels.length > 0) {
        root.classList.add('smw-ideas-root-enhanced');
        var initialTab = (window.location.hash || '').replace(/^#/, '') === 'my-ideas' ? 'my-ideas' : 'create';
        activateIdeasTab(initialTab, false);

        tabButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = btn.getAttribute('data-ideas-tab');
                if (target) {
                    activateIdeasTab(target, true);
                }
            });
        });

        root.querySelectorAll('[data-open-tab]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = btn.getAttribute('data-open-tab');
                if (target) {
                    activateIdeasTab(target, true);
                    root.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });

        window.addEventListener('hashchange', function () {
            if ((window.location.hash || '').replace(/^#/, '') === 'my-ideas') {
                activateIdeasTab('my-ideas', false);
            }
        });
    }

    // -------------------------------------------------------------------------
    // 2. Asistente guiado de 5 pasos
    // -------------------------------------------------------------------------
    var wizard = root.querySelector('[data-ideas-wizard]');
    var form = root.querySelector('[data-ideas-form]');
    if (!wizard || !form) {
        return;
    }

    var config = {};
    try {
        config = JSON.parse(wizard.getAttribute('data-wizard-config') || '{}');
    } catch (e) {
        config = {};
    }

    var nickname = typeof config.nickname === 'string' && config.nickname !== '' ? config.nickname : 'Aventurero';
    var maxTags = typeof config.max_quick_tags === 'number' ? config.max_quick_tags : 3;
    var minWithTags = typeof config.min_prompt_with_tags === 'number' ? config.min_prompt_with_tags : 5;
    var minWithoutTags = typeof config.min_prompt_without_tags === 'number' ? config.min_prompt_without_tags : 10;
    var maxPromptLen = typeof config.max_prompt_length === 'number' ? config.max_prompt_length : 300;
    var sourceHint = (wizard.getAttribute('data-source-hint') || '').trim();

    var stepEls = Array.prototype.slice.call(wizard.querySelectorAll('[data-wizard-step]'));
    var stepIndicators = Array.prototype.slice.call(wizard.querySelectorAll('[data-step-indicator]'));
    var guideTextEl = wizard.querySelector('[data-guide-text]');
    var stepAlertEl = wizard.querySelector('[data-step-alert]');

    var primaryInput = form.querySelector('[data-primary-input]');
    var secondaryInput = form.querySelector('[data-secondary-input]');
    var primaryLabelEl = form.querySelector('[data-primary-label]');
    var secondaryLabelEl = form.querySelector('[data-secondary-label]');
    var primaryStartersWrap = form.querySelector('[data-primary-starters-wrap]');
    var primaryStartersRow = form.querySelector('[data-primary-starters]');
    var secondaryStartersWrap = form.querySelector('[data-secondary-starters-wrap]');
    var secondaryStartersRow = form.querySelector('[data-secondary-starters]');
    var primaryMinHintEl = form.querySelector('[data-primary-min-hint]');
    var tagCounterEl = form.querySelector('[data-tag-counter]');
    var tagLimitHintEl = form.querySelector('[data-tag-limit-hint]');
    var feelingHeadingEl = form.querySelector('[data-feeling-heading]');
    var feelingSubEl = form.querySelector('[data-feeling-sub]');

    var currentStep = parseInt(wizard.getAttribute('data-initial-step') || '1', 10);
    if (isNaN(currentStep) || currentStep < 1 || currentStep > 5) {
        currentStep = 1;
    }
    var maxReachedStep = currentStep;

    // -------------------------------------------------------------------------
    // Detección técnica mínima no personal (device_class + display_mode)
    // -------------------------------------------------------------------------
    function populateTechnicalContext() {
        var deviceInput = form.querySelector('[data-ctx-device]');
        var displayInput = form.querySelector('[data-ctx-display]');
        var width = window.innerWidth || document.documentElement.clientWidth || 1024;
        var hasCoarsePointer = typeof window.matchMedia === 'function' && window.matchMedia('(pointer: coarse)').matches;

        if (deviceInput) {
            if (width <= 680) {
                deviceInput.value = 'mobile';
            } else if (width <= 1040 && hasCoarsePointer) {
                deviceInput.value = 'tablet';
            } else {
                deviceInput.value = 'desktop';
            }
        }

        if (displayInput) {
            var isStandalone = (typeof window.matchMedia === 'function' && window.matchMedia('(display-mode: standalone)').matches)
                || window.navigator.standalone === true;
            displayInput.value = isStandalone ? 'standalone' : 'browser';
        }
    }

    // -------------------------------------------------------------------------
    // Helpers de selección y estado
    // -------------------------------------------------------------------------
    function getSelectedCategory() {
        var checked = form.querySelector('input[name="category"]:checked');
        return checked ? checked.value : '';
    }

    function getSelectedArea() {
        var checked = form.querySelector('input[name="area_code"]:checked');
        return checked ? checked.value : '';
    }

    function getSelectedSubArea() {
        var checked = form.querySelector('input[name="sub_area_code"]:checked:not(:disabled)');
        return checked ? checked.value : '';
    }

    function getSelectedFeeling() {
        var checked = form.querySelector('input[name="feeling_code"]:checked:not(:disabled)');
        return checked ? checked.value : '';
    }

    function getSelectedQuickTags() {
        var boxes = Array.prototype.slice.call(form.querySelectorAll('input[name="quick_tags[]"]:checked:not(:disabled)'));
        return boxes.map(function (b) { return b.value; });
    }

    function isProblemCategory(cat) {
        return cat === 'bug' || cat === 'confusion';
    }

    function clearStepAlert() {
        if (!stepAlertEl) {
            return;
        }
        stepAlertEl.hidden = true;
        stepAlertEl.textContent = '';
    }

    function showStepAlert(message) {
        if (!stepAlertEl) {
            return;
        }
        stepAlertEl.textContent = message;
        stepAlertEl.hidden = false;
        stepAlertEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    // -------------------------------------------------------------------------
    // Sincronización visual de tarjetas seleccionadas
    // -------------------------------------------------------------------------
    function syncCardSelectionClasses() {
        form.querySelectorAll('[data-choice-card]').forEach(function (card) {
            var input = card.querySelector('input[type="radio"]');
            if (input) {
                card.classList.toggle('is-selected', !!input.checked && !input.disabled);
            }
        });
        form.querySelectorAll('[data-tag-chip]').forEach(function (chip) {
            var input = chip.querySelector('input[type="checkbox"]');
            if (input) {
                chip.classList.toggle('is-selected', !!input.checked && !input.disabled);
            }
        });
    }

    // -------------------------------------------------------------------------
    // Adaptación dinámica Paso 2 (sub-chips por lugar)
    // -------------------------------------------------------------------------
    function syncSubAreas() {
        var areaCode = getSelectedArea();
        form.querySelectorAll('[data-subarea-group]').forEach(function (box) {
            var match = box.getAttribute('data-subarea-group') === areaCode;
            box.hidden = !match;
            box.classList.toggle('is-visible', match);
            box.querySelectorAll('input[name="sub_area_code"]').forEach(function (radio) {
                radio.disabled = !match;
                if (!match) {
                    radio.checked = false;
                }
            });
        });
        syncCardSelectionClasses();
    }

    // -------------------------------------------------------------------------
    // Adaptación dinámica Paso 3 (emociones según categoría)
    // -------------------------------------------------------------------------
    function syncFeelingsForCategory() {
        var cat = getSelectedCategory() || 'new_idea';
        var activeGroup = isProblemCategory(cat) ? 'problem' : 'positive';

        if (feelingHeadingEl) {
            feelingHeadingEl.textContent = activeGroup === 'problem'
                ? '¿Cuánto te molestó o te impidió jugar?'
                : '¿Cuánta ilusión te hace esta idea?';
        }
        if (feelingSubEl) {
            feelingSubEl.textContent = activeGroup === 'problem'
                ? 'Así sabremos si tenemos que arreglarlo súper rápido:'
                : 'Toca la opción que mejor muestre tus ganas:';
        }

        form.querySelectorAll('[data-feeling-group]').forEach(function (groupEl) {
            var isMatch = groupEl.getAttribute('data-feeling-group') === activeGroup;
            groupEl.hidden = !isMatch;
            groupEl.querySelectorAll('input[name="feeling_code"]').forEach(function (radio) {
                radio.disabled = !isMatch;
                if (!isMatch) {
                    radio.checked = false;
                }
            });
        });

        syncCardSelectionClasses();
    }

    // -------------------------------------------------------------------------
    // Adaptación dinámica Paso 4 (pistas rápidas + preguntas + starter chips)
    // -------------------------------------------------------------------------
    function renderStarterButtons(containerEl, wrapEl, targetId, starters) {
        if (!containerEl || !wrapEl) {
            return;
        }
        containerEl.textContent = '';
        if (!Array.isArray(starters) || starters.length === 0) {
            wrapEl.hidden = true;
            return;
        }
        wrapEl.hidden = false;
        starters.forEach(function (starterText) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'smw-starter-btn';
            btn.setAttribute('data-starter-target', targetId);
            btn.setAttribute('data-starter-text', starterText);
            btn.textContent = '«' + starterText + '»';
            containerEl.appendChild(btn);
        });
    }

    function updateTagCounter() {
        var selected = getSelectedQuickTags();
        if (tagCounterEl) {
            tagCounterEl.textContent = selected.length + ' / ' + maxTags + ' elegidas';
        }
        if (primaryMinHintEl) {
            var minNeeded = selected.length > 0 ? minWithTags : minWithoutTags;
            primaryMinHintEl.textContent = selected.length > 0
                ? '¡Genial con tus pistas! Escribe al menos ' + minNeeded + ' letras para completarla.'
                : 'Cuéntanos con al menos ' + minNeeded + ' letras para que podamos entender bien tu idea.';
        }
    }

    function syncBuilderForCategory() {
        var cat = getSelectedCategory() || 'new_idea';

        // Mostrar solo el grupo de quick_tags de esta categoría y desactivar el resto
        form.querySelectorAll('[data-tags-group]').forEach(function (groupEl) {
            var isMatch = groupEl.getAttribute('data-tags-group') === cat;
            groupEl.hidden = !isMatch;
            groupEl.querySelectorAll('input[name="quick_tags[]"]').forEach(function (cb) {
                cb.disabled = !isMatch;
                if (!isMatch) {
                    cb.checked = false;
                }
            });
        });

        // Actualizar preguntas, placeholders y starter chips
        var prompts = config.prompts && config.prompts[cat] ? config.prompts[cat] : null;
        if (prompts) {
            if (primaryLabelEl) {
                primaryLabelEl.textContent = prompts.primary_label || '¿Cómo imaginas tu idea?';
            }
            if (primaryInput) {
                primaryInput.setAttribute('placeholder', prompts.primary_placeholder || '');
            }
            renderStarterButtons(primaryStartersRow, primaryStartersWrap, 'smw_prompt_primary', prompts.primary_starters || []);

            if (secondaryLabelEl) {
                secondaryLabelEl.textContent = prompts.secondary_label || 'Más detalles';
            }
            if (secondaryInput) {
                secondaryInput.setAttribute('placeholder', prompts.secondary_placeholder || '');
            }
            renderStarterButtons(secondaryStartersRow, secondaryStartersWrap, 'smw_prompt_secondary', prompts.secondary_starters || []);
        }

        if (tagLimitHintEl) {
            tagLimitHintEl.hidden = true;
        }
        syncCardSelectionClasses();
        updateTagCounter();
    }

    function updateCharCount(textareaEl) {
        if (!textareaEl || !textareaEl.id) {
            return;
        }
        var counter = form.querySelector('[data-char-count="' + textareaEl.id + '"]');
        if (counter) {
            var len = (textareaEl.value || '').length;
            counter.textContent = len + ' / ' + maxPromptLen;
        }
    }

    // -------------------------------------------------------------------------
    // Paso 5: Construir la Tarjeta de Idea (solo textContent, cero HTML crudo)
    // -------------------------------------------------------------------------
    function updatePostcardPreview() {
        var catCode = getSelectedCategory();
        var areaCode = getSelectedArea();
        var subCode = getSelectedSubArea();
        var feelingCode = getSelectedFeeling();
        var tagCodes = getSelectedQuickTags();

        var catMeta = config.categories && config.categories[catCode] ? config.categories[catCode] : null;
        var areaMeta = config.areas && config.areas[areaCode] ? config.areas[areaCode] : null;
        var subMeta = areaMeta && areaMeta.sub_areas && subCode ? areaMeta.sub_areas[subCode] : null;
        var feelingGroup = isProblemCategory(catCode) ? 'problem' : 'positive';
        var feelingMeta = config.feeling_groups && config.feeling_groups[feelingGroup] && config.feeling_groups[feelingGroup][feelingCode]
            ? config.feeling_groups[feelingGroup][feelingCode]
            : null;
        var promptMeta = config.prompts && config.prompts[catCode] ? config.prompts[catCode] : null;

        var prevCat = form.querySelector('[data-preview-category]');
        var prevArea = form.querySelector('[data-preview-area]');
        var prevFeeling = form.querySelector('[data-preview-feeling]');
        var prevTagsWrap = form.querySelector('[data-preview-tags-wrap]');
        var prevTagsList = form.querySelector('[data-preview-tags]');
        var prevP1Label = form.querySelector('[data-preview-primary-label]');
        var prevP1 = form.querySelector('[data-preview-primary]');
        var prevP2Wrap = form.querySelector('[data-preview-secondary-wrap]');
        var prevP2Label = form.querySelector('[data-preview-secondary-label]');
        var prevP2 = form.querySelector('[data-preview-secondary]');

        if (prevCat) {
            prevCat.textContent = catMeta ? (catMeta.icon + ' ' + catMeta.label) : '—';
        }
        if (prevArea) {
            var areaText = areaMeta ? (areaMeta.icon + ' ' + areaMeta.label) : '—';
            if (subMeta) {
                areaText += ' · ' + subMeta.icon + ' ' + subMeta.label;
            }
            prevArea.textContent = areaText;
        }
        if (prevFeeling) {
            prevFeeling.textContent = feelingMeta ? (feelingMeta.icon + ' ' + feelingMeta.label) : '—';
        }

        if (prevTagsWrap && prevTagsList) {
            prevTagsList.textContent = '';
            var tagCatalog = config.quick_tags && config.quick_tags[catCode] ? config.quick_tags[catCode] : {};
            if (tagCodes.length > 0) {
                prevTagsWrap.hidden = false;
                tagCodes.forEach(function (tCode) {
                    var badge = document.createElement('span');
                    badge.className = 'smw-postcard-tag-badge';
                    badge.textContent = '# ' + (tagCatalog[tCode] || tCode);
                    prevTagsList.appendChild(badge);
                });
            } else {
                prevTagsWrap.hidden = true;
            }
        }

        if (prevP1Label) {
            prevP1Label.textContent = promptMeta ? promptMeta.primary_label : 'Tu idea:';
        }
        if (prevP1 && primaryInput) {
            prevP1.textContent = primaryInput.value.trim() || '—';
        }

        var secVal = secondaryInput ? secondaryInput.value.trim() : '';
        if (prevP2Wrap && prevP2) {
            if (secVal !== '') {
                prevP2Wrap.hidden = false;
                if (prevP2Label) {
                    prevP2Label.textContent = promptMeta ? promptMeta.secondary_label : 'Más detalles:';
                }
                prevP2.textContent = secVal;
            } else {
                prevP2Wrap.hidden = true;
                prevP2.textContent = '';
            }
        }
    }

    // -------------------------------------------------------------------------
    // Bocadillo dinámico de Merengue en cada paso
    // -------------------------------------------------------------------------
    function updateGuideMessage(step) {
        if (!guideTextEl) {
            return;
        }
        var cat = getSelectedCategory();
        var msg = '';
        if (step === 1) {
            msg = '¡Hola, ' + nickname + '! Cuéntame tu idea paso a paso, ¡es súper fácil!';
        } else if (step === 2) {
            if (sourceHint !== '') {
                msg = sourceHint;
            } else {
                msg = '¡Genial! Ahora dime en qué lugar de Super Marta World pasa esto.';
            }
        } else if (step === 3) {
            msg = isProblemCategory(cat)
                ? '¡Entendido! Cuéntame cuánto te costó o si pudiste seguir jugando.'
                : '¡Qué buena pinta! ¿Cuánta ilusión te hace ver esto en el juego?';
        } else if (step === 4) {
            msg = 'Toca alguna pista rápida si quieres y usa los botones «Empieza mi frase» para escribir sin esfuerzo.';
        } else {
            msg = '¡Mira qué chula quedó tu Tarjeta de Idea, ' + nickname + '! Si está perfecta, pulsa en enviar.';
        }
        guideTextEl.textContent = msg;
    }

    // -------------------------------------------------------------------------
    // Validación amigable por paso
    // -------------------------------------------------------------------------
    function validateStep(step) {
        clearStepAlert();

        if (step === 1) {
            if (getSelectedCategory() === '') {
                showStepAlert('Toca primero una de las tarjetas para decirnos qué quieres contar.');
                return false;
            }
            return true;
        }

        if (step === 2) {
            if (getSelectedArea() === '') {
                showStepAlert('Elige el lugar de Super Marta World sobre el que trata tu idea.');
                return false;
            }
            return true;
        }

        if (step === 3) {
            if (getSelectedFeeling() === '') {
                showStepAlert('Elige una carita para contarnos cómo te sentiste o cuánta ilusión te hace.');
                return false;
            }
            return true;
        }

        if (step === 4) {
            var text = primaryInput ? primaryInput.value.trim() : '';
            var tagsCount = getSelectedQuickTags().length;
            var minNeeded = tagsCount > 0 ? minWithTags : minWithoutTags;

            if (text.length < minNeeded) {
                showStepAlert('Cuéntanos un poquito más para que podamos entender bien tu idea (escribe al menos ' + minNeeded + ' letras).');
                if (primaryInput) {
                    primaryInput.focus();
                }
                return false;
            }
            return true;
        }

        return true;
    }

    // -------------------------------------------------------------------------
    // Navegación entre pasos
    // -------------------------------------------------------------------------
    function goToStep(targetStep, shouldScroll) {
        if (targetStep < 1 || targetStep > 5) {
            return;
        }

        clearStepAlert();
        currentStep = targetStep;
        if (currentStep > maxReachedStep) {
            maxReachedStep = currentStep;
        }

        if (currentStep === 2) {
            syncSubAreas();
        } else if (currentStep === 3) {
            syncFeelingsForCategory();
        } else if (currentStep === 4) {
            syncBuilderForCategory();
        } else if (currentStep === 5) {
            populateTechnicalContext();
            updatePostcardPreview();
        }

        stepEls.forEach(function (el) {
            var stepNum = parseInt(el.getAttribute('data-wizard-step') || '0', 10);
            var isCurrent = stepNum === currentStep;
            el.classList.toggle('is-active', isCurrent);
            el.hidden = !isCurrent;
        });

        stepIndicators.forEach(function (li) {
            var stepNum = parseInt(li.getAttribute('data-step-indicator') || '0', 10);
            var btn = li.querySelector('[data-jump-step]');
            var isCurrent = stepNum === currentStep;
            var isDone = stepNum < currentStep || (stepNum <= maxReachedStep && stepNum !== currentStep);

            li.classList.toggle('is-current', isCurrent);
            li.classList.toggle('is-done', isDone && !isCurrent);

            if (btn) {
                btn.disabled = stepNum > maxReachedStep;
                if (isCurrent) {
                    btn.setAttribute('aria-current', 'step');
                } else {
                    btn.removeAttribute('aria-current');
                }
            }
        });

        updateGuideMessage(currentStep);

        if (shouldScroll) {
            wizard.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    // -------------------------------------------------------------------------
    // Eventos del asistente
    // -------------------------------------------------------------------------
    form.addEventListener('change', function (event) {
        var target = event.target;
        if (!target || !target.name) {
            return;
        }

        if (target.name === 'category') {
            clearStepAlert();
            syncCardSelectionClasses();
            syncFeelingsForCategory();
            syncBuilderForCategory();
        } else if (target.name === 'area_code') {
            clearStepAlert();
            syncSubAreas();
        } else if (target.name === 'sub_area_code' || target.name === 'feeling_code') {
            clearStepAlert();
            syncCardSelectionClasses();
        } else if (target.name === 'quick_tags[]') {
            var selected = getSelectedQuickTags();
            if (selected.length > maxTags) {
                target.checked = false;
                if (tagLimitHintEl) {
                    tagLimitHintEl.hidden = false;
                }
            } else if (tagLimitHintEl) {
                tagLimitHintEl.hidden = true;
            }
            syncCardSelectionClasses();
            updateTagCounter();
        }
    });

    // Botones «Empieza mi frase» (inserta suavemente y coloca el foco)
    form.addEventListener('click', function (event) {
        var starterBtn = event.target.closest('[data-starter-target]');
        if (starterBtn) {
            var targetId = starterBtn.getAttribute('data-starter-target');
            var phrase = starterBtn.getAttribute('data-starter-text') || '';
            var field = targetId ? document.getElementById(targetId) : null;
            if (field && phrase !== '') {
                var cleanPhrase = phrase.replace(/\.{3}$/, '') + ' ';
                var currentVal = field.value || '';
                if (currentVal.trim() === '') {
                    field.value = cleanPhrase;
                } else {
                    var sep = /\s$/.test(currentVal) ? '' : ' ';
                    field.value = (currentVal + sep + cleanPhrase).slice(0, maxPromptLen);
                }
                updateCharCount(field);
                field.focus();
                if (typeof field.setSelectionRange === 'function') {
                    var endPos = field.value.length;
                    field.setSelectionRange(endPos, endPos);
                }
                clearStepAlert();
            }
            return;
        }

        var nextBtn = event.target.closest('[data-next-step]');
        if (nextBtn) {
            var nextNum = parseInt(nextBtn.getAttribute('data-next-step') || '0', 10);
            if (validateStep(currentStep)) {
                goToStep(nextNum, true);
            }
            return;
        }

        var prevBtn = event.target.closest('[data-prev-step]');
        if (prevBtn) {
            var prevNum = parseInt(prevBtn.getAttribute('data-prev-step') || '0', 10);
            goToStep(prevNum, true);
        }
    });

    // Saltar a pasos ya completados desde la barra de progreso
    stepIndicators.forEach(function (li) {
        var btn = li.querySelector('[data-jump-step]');
        if (!btn) {
            return;
        }
        btn.addEventListener('click', function () {
            var stepNum = parseInt(btn.getAttribute('data-jump-step') || '0', 10);
            if (stepNum <= maxReachedStep && stepNum !== currentStep) {
                if (stepNum > currentStep && !validateStep(currentStep)) {
                    return;
                }
                goToStep(stepNum, true);
            }
        });
    });

    if (primaryInput) {
        primaryInput.addEventListener('input', function () {
            updateCharCount(primaryInput);
            clearStepAlert();
        });
    }
    if (secondaryInput) {
        secondaryInput.addEventListener('input', function () {
            updateCharCount(secondaryInput);
        });
    }

    form.addEventListener('submit', function (event) {
        populateTechnicalContext();
        for (var s = 1; s <= 4; s++) {
            if (!validateStep(s)) {
                event.preventDefault();
                form.removeAttribute('data-submitting');
                var submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.removeAttribute('aria-disabled');
                    submitBtn.removeAttribute('aria-busy');
                    submitBtn.classList.remove('is-disabled');
                    var origLabel = submitBtn.getAttribute('data-original-label');
                    if (origLabel) {
                        submitBtn.textContent = origLabel;
                    }
                }
                goToStep(s, true);
                validateStep(s);
                return;
            }
        }
    });

    // Inicialización progresiva
    wizard.classList.add('is-enhanced');
    populateTechnicalContext();
    syncCardSelectionClasses();
    syncSubAreas();
    syncFeelingsForCategory();
    syncBuilderForCategory();
    updateCharCount(primaryInput);
    updateCharCount(secondaryInput);
    goToStep(currentStep, false);
})();
