(function () {
    'use strict';

    var stageEl = document.getElementById('smw-hardrock-stage');
    if (!stageEl) {
        return;
    }

    var mapFrame = document.getElementById('smw-hr-map-frame');
    var fullscreenBtn = document.getElementById('smw-hr-fullscreen-btn');
    var fullscreenExitBtn = document.getElementById('smw-hr-fullscreen-exit-btn');
    var poiPanel = document.getElementById('smw-hr-poi-panel');
    var poiIcon = document.getElementById('smw-hr-poi-icon');
    var poiTitle = document.getElementById('smw-hr-poi-title');
    var poiText = document.getElementById('smw-hr-poi-text');
    var poiCloseBtn = document.getElementById('smw-hr-poi-close');

    var isCssFullscreen = false;
    var activePoiTrigger = null;

    /* ----------------------------------------------------------------------
       Micro-interacciones de puntos de interés (seguro frente a XSS con textContent)
       ---------------------------------------------------------------------- */

    function showPoi(triggerEl) {
        if (!poiPanel || !poiTitle || !poiText || !triggerEl) {
            return;
        }
        var title = triggerEl.getAttribute('data-poi-title') || 'Hotel Hard Rock (Adeje)';
        var message = triggerEl.getAttribute('data-poi-message') || '';
        var icon = triggerEl.getAttribute('data-poi-icon') || '🌴';

        if (poiIcon) {
            poiIcon.textContent = icon;
        }
        poiTitle.textContent = title;
        poiText.textContent = message;
        poiPanel.hidden = false;

        if (activePoiTrigger && activePoiTrigger !== triggerEl) {
            activePoiTrigger.classList.remove('is-active');
        }
        activePoiTrigger = triggerEl;
        activePoiTrigger.classList.add('is-active');
    }

    function hidePoi(restoreFocus) {
        if (!poiPanel || poiPanel.hidden) {
            return;
        }
        poiPanel.hidden = true;
        if (activePoiTrigger) {
            activePoiTrigger.classList.remove('is-active');
            if (restoreFocus && typeof activePoiTrigger.focus === 'function') {
                activePoiTrigger.focus();
            }
            activePoiTrigger = null;
        }
    }

    var poiTriggers = stageEl.querySelectorAll('.smw-hr-poi');
    Array.prototype.forEach.call(poiTriggers, function (el) {
        el.addEventListener('click', function (event) {
            event.preventDefault();
            if (activePoiTrigger === el && poiPanel && !poiPanel.hidden) {
                hidePoi(false);
                return;
            }
            showPoi(el);
        });
        el.addEventListener('keydown', function (event) {
            if (event.key === ' ' || event.key === 'Enter') {
                event.preventDefault();
                showPoi(el);
            }
        });
    });

    if (poiCloseBtn) {
        poiCloseBtn.addEventListener('click', function () {
            hidePoi(true);
        });
    }

    /* ----------------------------------------------------------------------
       Sincronización visual suave entre tarjetas inferiores y nodos del plano
       ---------------------------------------------------------------------- */

    var gameNodes = stageEl.querySelectorAll('.smw-hr-game-node[data-phase-code]');
    var phaseCards = stageEl.querySelectorAll('.smw-hr-phase-card[data-phase-code]');

    function highlightPhase(phaseCode, active) {
        Array.prototype.forEach.call(gameNodes, function (node) {
            if (node.getAttribute('data-phase-code') === phaseCode) {
                node.classList.toggle('is-highlighted', active);
            }
        });
        Array.prototype.forEach.call(phaseCards, function (card) {
            if (card.getAttribute('data-phase-code') === phaseCode) {
                card.classList.toggle('is-highlighted', active);
            }
        });
    }

    Array.prototype.forEach.call(phaseCards, function (card) {
        var code = card.getAttribute('data-phase-code') || '';
        if (!code) {
            return;
        }
        card.addEventListener('mouseenter', function () { highlightPhase(code, true); });
        card.addEventListener('mouseleave', function () { highlightPhase(code, false); });
        card.addEventListener('focusin', function () { highlightPhase(code, true); });
        card.addEventListener('focusout', function () { highlightPhase(code, false); });
    });

    Array.prototype.forEach.call(gameNodes, function (node) {
        var code = node.getAttribute('data-phase-code') || '';
        if (!code) {
            return;
        }
        node.addEventListener('mouseenter', function () { highlightPhase(code, true); });
        node.addEventListener('mouseleave', function () { highlightPhase(code, false); });
        node.addEventListener('focus', function () { highlightPhase(code, true); });
        node.addEventListener('blur', function () { highlightPhase(code, false); });
    });

    /* ----------------------------------------------------------------------
       Pantalla completa opcional del plano del hotel
       ---------------------------------------------------------------------- */

    function isNativeFullscreen() {
        return !!(document.fullscreenElement || document.webkitFullscreenElement);
    }

    function isInFullscreen() {
        return isNativeFullscreen() || isCssFullscreen;
    }

    function updateFullscreenUi() {
        var active = isInFullscreen();
        if (mapFrame) {
            mapFrame.classList.toggle('is-fullscreen', active);
        }
        document.body.classList.toggle('smw-fullscreen-active', active);

        if (fullscreenBtn) {
            fullscreenBtn.textContent = active ? '✕ Salir pantalla completa' : '⛶ Pantalla completa';
            fullscreenBtn.setAttribute('aria-pressed', active ? 'true' : 'false');
            fullscreenBtn.setAttribute('aria-label', active ? 'Salir de pantalla completa del plano' : 'Activar pantalla completa del plano');
        }
        if (fullscreenExitBtn) {
            fullscreenExitBtn.hidden = !active;
        }
    }

    function exitFullscreenMode() {
        isCssFullscreen = false;
        if (document.fullscreenElement && document.exitFullscreen) {
            document.exitFullscreen().catch(function () {
                updateFullscreenUi();
            });
        } else if (document.webkitFullscreenElement && document.webkitExitFullscreen) {
            try {
                document.webkitExitFullscreen();
            } catch (e) {
                // Continuar actualización visual
            }
        }
        updateFullscreenUi();
    }

    function toggleFullscreenMode() {
        if (!mapFrame) {
            return;
        }
        if (isInFullscreen()) {
            exitFullscreenMode();
            return;
        }
        if (mapFrame.requestFullscreen) {
            mapFrame.requestFullscreen().then(function () {
                isCssFullscreen = false;
                updateFullscreenUi();
            }).catch(function () {
                isCssFullscreen = true;
                updateFullscreenUi();
            });
        } else if (mapFrame.webkitRequestFullscreen) {
            try {
                mapFrame.webkitRequestFullscreen();
                if (!document.webkitFullscreenElement) {
                    isCssFullscreen = true;
                }
            } catch (e) {
                isCssFullscreen = true;
            }
            updateFullscreenUi();
        } else {
            isCssFullscreen = true;
            updateFullscreenUi();
        }
    }

    if (fullscreenBtn) {
        fullscreenBtn.addEventListener('click', toggleFullscreenMode);
    }

    if (fullscreenExitBtn) {
        fullscreenExitBtn.addEventListener('click', exitFullscreenMode);
    }

    document.addEventListener('fullscreenchange', updateFullscreenUi);
    document.addEventListener('webkitfullscreenchange', updateFullscreenUi);

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }
        if (poiPanel && !poiPanel.hidden) {
            hidePoi(true);
            return;
        }
        if (isCssFullscreen) {
            exitFullscreenMode();
        }
    });

    updateFullscreenUi();
})();
