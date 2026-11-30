/* Super Marta World — Interacciones del panel /merengue (sin JS inline, CSP script-src 'self') */
(function () {
    'use strict';

    // 1. Auto-envío limpio al cambiar filtros/ordenación en el listado de usuarios
    var filterForm = document.querySelector('[data-admin-filter-form]');
    if (filterForm) {
        filterForm.querySelectorAll('[data-auto-submit]').forEach(function (selectEl) {
            selectEl.addEventListener('change', function () {
                if (typeof filterForm.requestSubmit === 'function') {
                    filterForm.requestSubmit();
                } else {
                    filterForm.submit();
                }
            });
        });
    }

    // 2. Sistema de pestañas accesibles en la ficha de detalle del usuario
    var tabList = document.querySelector('[data-admin-tabs]');
    if (tabList) {
        var tabButtons = Array.prototype.slice.call(tabList.querySelectorAll('[data-tab-target]'));
        var tabPanels = Array.prototype.slice.call(document.querySelectorAll('[data-tab-panel]'));

        function activateTab(targetId, updateHash) {
            var found = false;
            tabButtons.forEach(function (btn) {
                var isTarget = btn.getAttribute('data-tab-target') === targetId;
                if (isTarget) {
                    found = true;
                }
                btn.classList.toggle('is-active', isTarget);
                btn.setAttribute('aria-selected', isTarget ? 'true' : 'false');
            });

            if (!found) {
                return;
            }

            tabPanels.forEach(function (panel) {
                var isTarget = panel.getAttribute('data-tab-panel') === targetId;
                panel.hidden = !isTarget;
                panel.classList.toggle('is-active', isTarget);
            });

            if (updateHash && window.history && typeof window.history.replaceState === 'function') {
                window.history.replaceState(null, '', window.location.pathname + window.location.search + '#' + targetId);
            }

            document.dispatchEvent(new CustomEvent('smw:admin-tab-shown', {
                detail: { tabId: targetId }
            }));
        }

        tabButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var targetId = btn.getAttribute('data-tab-target');
                if (targetId) {
                    activateTab(targetId, true);
                }
            });
        });

        function focusModerationSection() {
            var modCard = document.getElementById('account-moderation');
            if (!modCard) {
                return;
            }
            var disclosure = modCard.querySelector('[data-moderation-disclosure]');
            if (disclosure && typeof disclosure.open === 'boolean') {
                disclosure.open = true;
            }
            if (typeof modCard.scrollIntoView === 'function') {
                window.requestAnimationFrame(function () {
                    modCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            }
        }

        function syncFromHash() {
            var hash = (window.location.hash || '').replace(/^#/, '').trim();
            if (hash === 'account-moderation') {
                activateTab('tab-overview', false);
                focusModerationSection();
                return;
            }
            if (hash === 'level-unlocks') {
                activateTab('tab-progress', false);
                var unlocksSection = document.getElementById('level-unlocks');
                if (unlocksSection && typeof unlocksSection.scrollIntoView === 'function') {
                    window.requestAnimationFrame(function () {
                        unlocksSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    });
                }
                return;
            }
            if (hash && document.querySelector('[data-tab-panel="' + hash + '"]')) {
                activateTab(hash, false);
                return;
            }
            if (!hash && window.location.search && /(?:^|[?&])conn_(?:from|to|device|mode|ip|page|per_page)=/.test(window.location.search)) {
                if (document.querySelector('[data-tab-panel="tab-connections"]')) {
                    activateTab('tab-connections', false);
                }
            }
        }

        window.addEventListener('hashchange', syncFromHash);
        syncFromHash();
    }

    // 2b. Protección frente a doble envío accidental en formularios de moderación (bloqueo/desbloqueo)
    document.querySelectorAll('[data-moderation-form]').forEach(function (modForm) {
        modForm.addEventListener('submit', function (event) {
            if (modForm.getAttribute('data-submitting') === '1') {
                event.preventDefault();
                return;
            }
            modForm.setAttribute('data-submitting', '1');
            var submitBtn = modForm.querySelector('[data-moderation-submit]');
            if (submitBtn) {
                submitBtn.disabled = true;
                var label = submitBtn.getAttribute('data-submitting-label');
                if (label) {
                    submitBtn.textContent = label;
                }
            }
        });
    });

    // 3. Mejora progresiva para la pantalla de eliminación segura de cuentas
    var deleteForm = document.querySelector('[data-delete-user-form]');
    if (deleteForm) {
        var expectedPlayerId = (deleteForm.getAttribute('data-expected-player-id') || '').trim().toUpperCase();
        var modeRadios = Array.prototype.slice.call(deleteForm.querySelectorAll('[data-mode-radio]'));
        var modeCards = Array.prototype.slice.call(deleteForm.querySelectorAll('[data-mode-card]'));
        var transferPanel = deleteForm.querySelector('[data-transfer-panel]');
        var targetFilter = deleteForm.querySelector('[data-target-filter]');
        var targetFilterCount = deleteForm.querySelector('[data-target-filter-count]');
        var targetSelect = deleteForm.querySelector('[data-target-select]');
        var confirmInput = deleteForm.querySelector('[data-confirm-player-id]');
        var confirmStatus = deleteForm.querySelector('[data-confirm-match-status]');
        var passwordInput = deleteForm.querySelector('[data-admin-password]');
        var submitBtn = deleteForm.querySelector('[data-delete-submit]');

        function getSelectedMode() {
            for (var i = 0; i < modeRadios.length; i++) {
                if (modeRadios[i].checked) {
                    return modeRadios[i].value;
                }
            }
            return 'clean';
        }

        function syncTransferPanel() {
            var mode = getSelectedMode();
            var isTransfer = mode === 'transfer';

            if (transferPanel) {
                transferPanel.hidden = !isTransfer;
            }
            if (targetSelect) {
                targetSelect.required = isTransfer;
            }
            modeCards.forEach(function (card) {
                card.classList.toggle('is-selected', card.getAttribute('data-mode-card') === mode);
            });
        }

        modeRadios.forEach(function (radio) {
            radio.addEventListener('change', syncTransferPanel);
        });
        syncTransferPanel();

        // Filtro instantáneo en cliente sobre el selector de cuenta receptora
        if (targetSelect && targetFilter) {
            var placeholderOption = null;
            var allTargetOptions = [];

            Array.prototype.slice.call(targetSelect.options).forEach(function (opt) {
                if (opt.value === '') {
                    placeholderOption = { value: '', text: opt.textContent || '' };
                } else {
                    allTargetOptions.push({
                        value: opt.value,
                        text: opt.textContent || '',
                        haystack: (opt.textContent || '').toLowerCase()
                    });
                }
            });

            function applyTargetFilter() {
                var query = (targetFilter.value || '').trim().toLowerCase();
                var currentValue = targetSelect.value;
                var matches = allTargetOptions.filter(function (item) {
                    return query === '' || item.haystack.indexOf(query) !== -1;
                });

                targetSelect.innerHTML = '';

                if (placeholderOption) {
                    var phEl = document.createElement('option');
                    phEl.value = placeholderOption.value;
                    phEl.textContent = placeholderOption.text;
                    targetSelect.appendChild(phEl);
                }

                var preserved = false;
                matches.forEach(function (item) {
                    var optEl = document.createElement('option');
                    optEl.value = item.value;
                    optEl.textContent = item.text;
                    if (item.value === currentValue) {
                        optEl.selected = true;
                        preserved = true;
                    }
                    targetSelect.appendChild(optEl);
                });

                if (!preserved && matches.length === 1 && query !== '') {
                    targetSelect.value = matches[0].value;
                }

                if (targetFilterCount) {
                    if (query === '') {
                        targetFilterCount.textContent = allTargetOptions.length + ' cuenta(s) elegible(s) disponible(s).';
                    } else if (matches.length === 0) {
                        targetFilterCount.textContent = 'Ninguna cuenta coincide con «' + targetFilter.value.trim() + '».';
                    } else {
                        targetFilterCount.textContent = 'Mostrando ' + matches.length + ' de ' + allTargetOptions.length + ' cuenta(s).';
                    }
                }
            }

            targetFilter.addEventListener('input', applyTargetFilter);
        }

        // Indicador en tiempo real de coincidencia de confirm_player_id y contraseña
        function syncConfirmationState() {
            if (!confirmInput || !submitBtn) {
                return;
            }
            var typed = (confirmInput.value || '').trim().toUpperCase();
            var matchesId = expectedPlayerId !== '' && typed === expectedPlayerId;
            var hasPassword = passwordInput ? passwordInput.value.length > 0 : true;

            if (confirmStatus) {
                confirmStatus.classList.toggle('is-match', matchesId);
                confirmStatus.classList.toggle('is-mismatch', typed !== '' && !matchesId);

                if (typed === '') {
                    confirmStatus.textContent = 'Introduce exactamente ' + expectedPlayerId + ' para confirmar.';
                } else if (matchesId) {
                    confirmStatus.textContent = '✓ Identificador confirmado (' + expectedPlayerId + ').';
                } else {
                    confirmStatus.textContent = 'Todavía no coincide con ' + expectedPlayerId + '.';
                }
            }

            var ready = matchesId && hasPassword;
            submitBtn.disabled = !ready;
            submitBtn.classList.toggle('is-ready', ready);
        }

        if (confirmInput) {
            confirmInput.addEventListener('input', syncConfirmationState);
        }
        if (passwordInput) {
            passwordInput.addEventListener('input', syncConfirmationState);
        }
        syncConfirmationState();
    }

    // 4. Gestión del Buzón de Ideas (/merengue/suggestions/{id}): plantillas rápidas y contadores
    var suggestionForm = document.querySelector('[data-suggestion-manage-form]');
    if (suggestionForm) {
        var replyTextarea = suggestionForm.querySelector('[data-reply-textarea]');
        var statusSelect = suggestionForm.querySelector('[data-suggestion-status]');
        var notifyCheckbox = suggestionForm.querySelector('[data-suggestion-notify]');

        function updateAdminCharCounter(el) {
            if (!el) {
                return;
            }
            var key = el.getAttribute('data-char-target');
            var maxLen = el.getAttribute('data-char-max') || '280';
            var counter = key ? suggestionForm.querySelector('[data-char-counter="' + key + '"]') : null;
            if (counter) {
                counter.textContent = (el.value || '').length + ' / ' + maxLen;
            }
        }

        suggestionForm.querySelectorAll('[data-char-target]').forEach(function (field) {
            field.addEventListener('input', function () {
                updateAdminCharCounter(field);
                if (field === replyTextarea && notifyCheckbox && (field.value || '').trim() !== '') {
                    notifyCheckbox.checked = true;
                }
            });
            updateAdminCharCounter(field);
        });

        suggestionForm.querySelectorAll('[data-reply-template]').forEach(function (tplBtn) {
            tplBtn.addEventListener('click', function () {
                var tplText = tplBtn.getAttribute('data-reply-template') || '';
                if (!replyTextarea || tplText === '') {
                    return;
                }
                replyTextarea.value = tplText;
                updateAdminCharCounter(replyTextarea);
                if (notifyCheckbox) {
                    notifyCheckbox.checked = true;
                }
                replyTextarea.focus();
            });
        });

        if (statusSelect && notifyCheckbox) {
            statusSelect.addEventListener('change', function () {
                var val = statusSelect.value;
                if (val === 'planned' || val === 'done') {
                    notifyCheckbox.checked = true;
                }
            });
        }
    }

    // 5. Desbloqueo administrativo de niveles: protección anti-doble envío y selector masivo filtrable
    document.querySelectorAll('[data-level-unlock-form]').forEach(function (lvlForm) {
        lvlForm.addEventListener('submit', function (event) {
            if (lvlForm.getAttribute('data-submitting') === '1') {
                event.preventDefault();
                return;
            }
            lvlForm.setAttribute('data-submitting', '1');

            var submitter = event.submitter || null;
            // Conservar name/value del botón pulsado (ej. scope=playable_only|all_published) antes de deshabilitarlo
            if (submitter && submitter.name) {
                var hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = submitter.name;
                hiddenInput.value = submitter.value || '';
                lvlForm.appendChild(hiddenInput);
            }

            lvlForm.querySelectorAll('[data-level-unlock-submit]').forEach(function (btn) {
                btn.disabled = true;
                if (submitter === btn || !submitter) {
                    var label = btn.getAttribute('data-submitting-label');
                    if (label) {
                        btn.textContent = label;
                    }
                }
            });
        });
    });

    document.querySelectorAll('[data-bulk-level-form]').forEach(function (bulkForm) {
        var segmentRadios = Array.prototype.slice.call(bulkForm.querySelectorAll('[data-bulk-segment-radio]'));
        var segmentCards = Array.prototype.slice.call(bulkForm.querySelectorAll('[data-segment-card]'));
        var usersPanel = bulkForm.querySelector('[data-bulk-users-panel]');
        var filterInput = bulkForm.querySelector('[data-bulk-users-filter]');
        var countLabel = bulkForm.querySelector('[data-bulk-users-count]');
        var userItems = Array.prototype.slice.call(bulkForm.querySelectorAll('[data-bulk-user-haystack]'));
        var selectVisibleBtn = bulkForm.querySelector('[data-bulk-users-select-visible]');
        var clearBtn = bulkForm.querySelector('[data-bulk-users-clear]');

        function getSegment() {
            for (var i = 0; i < segmentRadios.length; i++) {
                if (segmentRadios[i].checked) {
                    return segmentRadios[i].value;
                }
            }
            return 'all_active';
        }

        function syncSegmentPanel() {
            var seg = getSegment();
            var isManual = seg === 'selected_users';
            if (usersPanel) {
                usersPanel.hidden = !isManual;
            }
            segmentCards.forEach(function (card) {
                card.classList.toggle('is-selected', card.getAttribute('data-segment-card') === seg);
            });
        }

        function updateFilterAndCount() {
            var query = filterInput ? (filterInput.value || '').trim().toLowerCase() : '';
            var visibleCount = 0;
            var checkedCount = 0;

            userItems.forEach(function (item) {
                var haystack = item.getAttribute('data-bulk-user-haystack') || '';
                var matches = query === '' || haystack.indexOf(query) !== -1;
                item.hidden = !matches;
                if (matches) {
                    visibleCount++;
                }
                var cb = item.querySelector('input[type="checkbox"]');
                if (cb && cb.checked) {
                    checkedCount++;
                }
            });

            if (countLabel) {
                var base = query === ''
                    ? (userItems.length + ' participante(s) disponible(s)')
                    : ('Mostrando ' + visibleCount + ' de ' + userItems.length + ' participante(s)');
                countLabel.textContent = base + ' · ' + checkedCount + ' seleccionado(s).';
            }
        }

        segmentRadios.forEach(function (radio) {
            radio.addEventListener('change', syncSegmentPanel);
        });
        if (filterInput) {
            filterInput.addEventListener('input', updateFilterAndCount);
        }
        userItems.forEach(function (item) {
            var cb = item.querySelector('input[type="checkbox"]');
            if (cb) {
                cb.addEventListener('change', updateFilterAndCount);
            }
        });
        if (selectVisibleBtn) {
            selectVisibleBtn.addEventListener('click', function () {
                userItems.forEach(function (item) {
                    if (!item.hidden) {
                        var cb = item.querySelector('input[type="checkbox"]');
                        if (cb && !cb.disabled) {
                            cb.checked = true;
                        }
                    }
                });
                updateFilterAndCount();
            });
        }
        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                userItems.forEach(function (item) {
                    var cb = item.querySelector('input[type="checkbox"]');
                    if (cb && !cb.disabled) {
                        cb.checked = false;
                    }
                });
                updateFilterAndCount();
            });
        }

        syncSegmentPanel();
        updateFilterAndCount();
    });

    // 6. Copiado rápido al portapapeles en vistas administrativas (p. ej. enlace de invitación)
    document.addEventListener('click', function (event) {
        var copyBtn = event.target.closest('[data-admin-copy-text]');
        if (!copyBtn) {
            return;
        }
        var text = copyBtn.getAttribute('data-admin-copy-text') || '';
        if (!text) {
            return;
        }
        var container = copyBtn.parentElement;
        var feedback = container ? container.querySelector('.adm-copy-feedback') : null;

        function setCopyFeedback(msg) {
            if (!feedback) {
                return;
            }
            feedback.textContent = msg;
            window.setTimeout(function () {
                if (feedback.textContent === msg) {
                    feedback.textContent = '';
                }
            }, 2600);
        }

        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            navigator.clipboard.writeText(text).then(function () {
                setCopyFeedback('Enlace copiado');
            }).catch(function () {
                setCopyFeedback('No se pudo copiar');
            });
            return;
        }

        try {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            setCopyFeedback('Enlace copiado');
        } catch (e) {
            setCopyFeedback('No se pudo copiar');
        }
    });

    // 7. Confirmación segura y protección anti-doble envío para acciones administrativas (p. ej. revocar invitación)
    document.querySelectorAll('[data-admin-confirm-form]').forEach(function (confirmForm) {
        confirmForm.addEventListener('submit', function (event) {
            if (confirmForm.getAttribute('data-submitting') === '1') {
                event.preventDefault();
                return;
            }
            var msg = confirmForm.getAttribute('data-confirm-message') || '¿Confirmar esta acción?';
            if (!window.confirm(msg)) {
                event.preventDefault();
                return;
            }
            confirmForm.setAttribute('data-submitting', '1');
            confirmForm.querySelectorAll('button[type="submit"]').forEach(function (btn) {
                btn.disabled = true;
                var label = btn.getAttribute('data-submitting-label');
                if (label) {
                    btn.textContent = label;
                }
            });
        });
    });
})();
