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
    if (!tabList) {
        return;
    }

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
            window.history.replaceState(null, '', '#' + targetId);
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

    function syncFromHash() {
        var hash = (window.location.hash || '').replace(/^#/, '').trim();
        if (hash && document.querySelector('[data-tab-panel="' + hash + '"]')) {
            activateTab(hash, false);
        }
    }

    window.addEventListener('hashchange', syncFromHash);
    syncFromHash();
})();
