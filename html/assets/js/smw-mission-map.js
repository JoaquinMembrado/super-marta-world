(function () {
    'use strict';

    var stageEl = document.querySelector('[data-smw-mission-map="1"]');
    if (!stageEl) {
        return;
    }

    var missionName = stageEl.getAttribute('data-mission-name') || 'Misión';

    var challengesOpenBtn = document.getElementById('smw-mission-challenges-open-btn');
    var challengesModal = document.getElementById('smw-mission-challenges-modal');
    var challengesCloseBtn = document.getElementById('smw-mission-challenges-close-btn');

    var poiPanel = document.getElementById('smw-mission-poi-panel');
    var poiIcon = document.getElementById('smw-mission-poi-icon');
    var poiTitle = document.getElementById('smw-mission-poi-title');
    var poiText = document.getElementById('smw-mission-poi-text');
    var poiCloseBtn = document.getElementById('smw-mission-poi-close');

    var fullscreenBtn = document.getElementById('smw-mission-fullscreen-btn');
    var exitRotateBtn = document.getElementById('smw-mission-exit-rotate-btn');

    var orientationOverlay = document.getElementById('smw-orientation-overlay');
    var orientationFullscreenBtn = document.getElementById('smw-orientation-fullscreen-btn');
    var orientationRotateBtn = document.getElementById('smw-orientation-rotate-btn');
    var orientationHint = document.getElementById('smw-orientation-hint');

    var isCssFullscreen = false;
    var isRotatedFallback = false;
    var lastFocusedBeforeModal = null;
    var activePoiTrigger = null;

    /* ----------------------------------------------------------------------
       Diálogo flotante de POIs y easter eggs (estrictamente con textContent)
       ---------------------------------------------------------------------- */

    function parsePoiMessages(triggerEl) {
        var raw = triggerEl.getAttribute('data-poi-messages');
        if (!raw) {
            return null;
        }
        try {
            var parsed = JSON.parse(raw);
            if (Array.isArray(parsed) && parsed.length > 0) {
                var valid = [];
                for (var i = 0; i < parsed.length; i++) {
                    if (typeof parsed[i] === 'string' && parsed[i].trim() !== '') {
                        valid.push(parsed[i]);
                    }
                }
                if (valid.length > 0) {
                    return valid;
                }
            }
        } catch (e) {
            // Respaldo seguro al atributo data-poi-message
        }
        return null;
    }

    function pickPoiMessage(triggerEl) {
        var messages = parsePoiMessages(triggerEl);
        if (!messages) {
            return triggerEl.getAttribute('data-poi-message') || '';
        }
        if (messages.length === 1) {
            return messages[0];
        }
        var lastIdx = typeof triggerEl._smwLastMsgIdx === 'number' ? triggerEl._smwLastMsgIdx : -1;
        var nextIdx = Math.floor(Math.random() * messages.length);
        if (nextIdx === lastIdx) {
            nextIdx = (nextIdx + 1 + Math.floor(Math.random() * (messages.length - 1))) % messages.length;
        }
        triggerEl._smwLastMsgIdx = nextIdx;
        return messages[nextIdx];
    }

    function isPoiOpen() {
        return !!(poiPanel && !poiPanel.hidden);
    }

    function showPoi(triggerEl) {
        if (!poiPanel || !poiTitle || !poiText || !triggerEl) {
            return;
        }
        var title = triggerEl.getAttribute('data-poi-title') || missionName;
        var message = pickPoiMessage(triggerEl);
        var icon = triggerEl.getAttribute('data-poi-icon') || '🗺️';

        if (poiIcon) {
            poiIcon.textContent = icon;
        }
        poiTitle.textContent = title;
        poiText.textContent = message;
        poiPanel.hidden = false;

        poiPanel.classList.remove('is-refreshing');
        void poiPanel.offsetWidth;
        poiPanel.classList.add('is-refreshing');

        if (activePoiTrigger && activePoiTrigger !== triggerEl) {
            activePoiTrigger.classList.remove('is-active');
        }
        activePoiTrigger = triggerEl;
        activePoiTrigger.classList.add('is-active');
    }

    function hidePoi(restoreFocus) {
        if (!isPoiOpen()) {
            return;
        }
        poiPanel.hidden = true;
        poiPanel.classList.remove('is-refreshing');
        if (activePoiTrigger) {
            activePoiTrigger.classList.remove('is-active');
            if (restoreFocus && typeof activePoiTrigger.focus === 'function') {
                activePoiTrigger.focus();
            }
            activePoiTrigger = null;
        }
    }

    function togglePoi(triggerEl) {
        if (activePoiTrigger === triggerEl && isPoiOpen()) {
            var multiMessages = parsePoiMessages(triggerEl);
            if (multiMessages && multiMessages.length > 1) {
                showPoi(triggerEl);
                return;
            }
            hidePoi(false);
            return;
        }
        showPoi(triggerEl);
    }

    var poiTriggers = stageEl.querySelectorAll('.smw-map-poi, .smw-map-easter-egg, .smw-ap-poi, .smw-ap-easter-egg, .smw-hr-poi, .smw-hr-easter-egg');
    Array.prototype.forEach.call(poiTriggers, function (el) {
        el.addEventListener('click', function (event) {
            event.preventDefault();
            togglePoi(el);
        });
        el.addEventListener('keydown', function (event) {
            if (event.key === ' ' || event.key === 'Enter') {
                event.preventDefault();
                togglePoi(el);
            }
        });
    });

    if (poiCloseBtn) {
        poiCloseBtn.addEventListener('click', function () {
            hidePoi(true);
        });
    }

    /* ----------------------------------------------------------------------
       Sincronización opcional si una etapa define chips [data-hud-phase-code]
       ---------------------------------------------------------------------- */

    var hudChips = stageEl.querySelectorAll('[data-hud-phase-code]');
    var gameNodes = stageEl.querySelectorAll('.smw-mission-game-node[data-phase-code], .smw-ap-game-node[data-phase-code], .smw-hr-game-node[data-phase-code]');

    function highlightPhase(phaseCode, active) {
        Array.prototype.forEach.call(hudChips, function (chip) {
            if (chip.getAttribute('data-hud-phase-code') === phaseCode) {
                chip.classList.toggle('is-highlighted', active);
            }
        });
        Array.prototype.forEach.call(gameNodes, function (node) {
            if (node.getAttribute('data-phase-code') === phaseCode) {
                node.classList.toggle('is-highlighted', active);
            }
        });
    }

    if (hudChips.length > 0) {
        Array.prototype.forEach.call(hudChips, function (chip) {
            var code = chip.getAttribute('data-hud-phase-code') || '';
            if (!code) {
                return;
            }
            chip.addEventListener('mouseenter', function () { highlightPhase(code, true); });
            chip.addEventListener('mouseleave', function () { highlightPhase(code, false); });
            chip.addEventListener('focus', function () { highlightPhase(code, true); });
            chip.addEventListener('blur', function () { highlightPhase(code, false); });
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
    }

    /* ----------------------------------------------------------------------
       Modal accesible de Retos y Sello
       ---------------------------------------------------------------------- */

    function isChallengesModalOpen() {
        return !!(challengesModal && !challengesModal.hidden);
    }

    function openChallengesModal() {
        if (!challengesModal) {
            return;
        }
        hidePoi(false);
        lastFocusedBeforeModal = document.activeElement;
        challengesModal.hidden = false;
        document.body.classList.add('smw-modal-open');
        if (challengesCloseBtn) {
            challengesCloseBtn.focus();
        }
    }

    function closeChallengesModal() {
        if (!isChallengesModalOpen()) {
            return;
        }
        challengesModal.hidden = true;
        document.body.classList.remove('smw-modal-open');
        if (lastFocusedBeforeModal && typeof lastFocusedBeforeModal.focus === 'function') {
            lastFocusedBeforeModal.focus();
        } else if (challengesOpenBtn) {
            challengesOpenBtn.focus();
        }
        lastFocusedBeforeModal = null;
    }

    if (challengesOpenBtn) {
        challengesOpenBtn.addEventListener('click', openChallengesModal);
    }

    if (challengesCloseBtn) {
        challengesCloseBtn.addEventListener('click', closeChallengesModal);
    }

    if (challengesModal) {
        challengesModal.addEventListener('click', function (event) {
            if (event.target === challengesModal) {
                closeChallengesModal();
            }
        });
    }

    /* ----------------------------------------------------------------------
       Pantalla completa (Fullscreen API + respaldo CSS viewport fijo)
       ---------------------------------------------------------------------- */

    function isNativeFullscreen() {
        return !!(document.fullscreenElement || document.webkitFullscreenElement);
    }

    function isInFullscreen() {
        return isNativeFullscreen() || isCssFullscreen;
    }

    function lockLandscapeOrientation() {
        try {
            if (window.screen && window.screen.orientation && typeof window.screen.orientation.lock === 'function') {
                var lockResult = window.screen.orientation.lock('landscape');
                if (lockResult && typeof lockResult.catch === 'function') {
                    lockResult.catch(function () {
                        // Ignorar si el navegador o plataforma no permite bloquear la orientación
                    });
                }
            }
        } catch (e) {
            // Ignorar de forma segura en navegadores sin soporte
        }
    }

    function unlockOrientation() {
        try {
            if (window.screen && window.screen.orientation && typeof window.screen.orientation.unlock === 'function') {
                window.screen.orientation.unlock();
            }
        } catch (e) {
            // Ignorar de forma segura si no está soportado
        }
    }

    function updateFullscreenUi() {
        var active = isInFullscreen();
        stageEl.classList.toggle('is-fullscreen', active);
        document.body.classList.toggle('smw-fullscreen-active', active);

        if (fullscreenBtn) {
            fullscreenBtn.textContent = active ? '✕' : '⛶';
            fullscreenBtn.setAttribute('aria-pressed', active ? 'true' : 'false');
            fullscreenBtn.setAttribute('aria-label', active ? 'Salir de pantalla completa' : 'Activar pantalla completa');
            fullscreenBtn.setAttribute('title', active ? 'Salir de pantalla completa' : 'Pantalla completa');
        }
    }

    function exitFullscreenMode() {
        isCssFullscreen = false;
        unlockOrientation();

        if (document.fullscreenElement && document.exitFullscreen) {
            document.exitFullscreen().catch(function () {
                updateFullscreenUi();
            });
        } else if (document.webkitFullscreenElement && document.webkitExitFullscreen) {
            try {
                document.webkitExitFullscreen();
            } catch (e) {
                // Continuar con actualización visual
            }
        }

        updateFullscreenUi();
    }

    function enterFullscreenMode(tryLandscapeLock, onSettled) {
        function afterEnter() {
            if (tryLandscapeLock) {
                lockLandscapeOrientation();
            }
            updateFullscreenUi();
            syncOrientationState();
            if (typeof onSettled === 'function') {
                onSettled();
            }
        }

        if (stageEl.requestFullscreen) {
            stageEl.requestFullscreen().then(function () {
                isCssFullscreen = false;
                afterEnter();
            }).catch(function () {
                isCssFullscreen = true;
                afterEnter();
            });
        } else if (stageEl.webkitRequestFullscreen) {
            try {
                stageEl.webkitRequestFullscreen();
                if (!document.webkitFullscreenElement) {
                    isCssFullscreen = true;
                }
            } catch (e) {
                isCssFullscreen = true;
            }
            afterEnter();
        } else {
            isCssFullscreen = true;
            afterEnter();
        }
    }

    function toggleFullscreenMode() {
        if (isInFullscreen()) {
            exitFullscreenMode();
            return;
        }
        enterFullscreenMode(true);
    }

    if (fullscreenBtn) {
        fullscreenBtn.addEventListener('click', toggleFullscreenMode);
    }

    function handleFullscreenChange() {
        if (!isNativeFullscreen() && !isCssFullscreen) {
            unlockOrientation();
        }
        updateFullscreenUi();
        syncOrientationState();
    }

    document.addEventListener('fullscreenchange', handleFullscreenChange);
    document.addEventListener('webkitfullscreenchange', handleFullscreenChange);

    /* ----------------------------------------------------------------------
       Orientación horizontal en móvil/tablet + respaldo rotado 90°
       ---------------------------------------------------------------------- */

    function isTouchMobileOrTablet() {
        var coarsePrimary = false;
        var noHover = false;
        if (window.matchMedia) {
            coarsePrimary = window.matchMedia('(pointer: coarse)').matches;
            noHover = window.matchMedia('(hover: none)').matches;
        }
        var hasTouch = (typeof navigator.maxTouchPoints === 'number' && navigator.maxTouchPoints > 0) ||
            ('ontouchstart' in window);
        var width = window.innerWidth || document.documentElement.clientWidth || 0;
        var height = window.innerHeight || document.documentElement.clientHeight || 0;
        var minDim = Math.min(width, height);
        var maxDim = Math.max(width, height);
        var isMobileOrTabletSize = maxDim <= 1366 && minDim <= 1024;

        if (!isMobileOrTabletSize) {
            return false;
        }
        return coarsePrimary || (noHover && hasTouch);
    }

    function isPortraitViewport() {
        var width = window.innerWidth || document.documentElement.clientWidth || 0;
        var height = window.innerHeight || document.documentElement.clientHeight || 0;
        return height > width;
    }

    function setRotatedFallback(active) {
        isRotatedFallback = !!active;
        stageEl.classList.toggle('is-rotated-landscape', isRotatedFallback);
        document.body.classList.toggle('smw-map-rotated-active', isRotatedFallback);

        if (exitRotateBtn) {
            exitRotateBtn.hidden = !isRotatedFallback;
        }

        syncOrientationState();
    }

    function syncOrientationState() {
        var portrait = isPortraitViewport();
        var touchMobileOrTablet = isTouchMobileOrTablet();

        if (!portrait && isRotatedFallback) {
            isRotatedFallback = false;
            stageEl.classList.remove('is-rotated-landscape');
            document.body.classList.remove('smw-map-rotated-active');
            if (exitRotateBtn) {
                exitRotateBtn.hidden = true;
            }
        }

        var shouldBlock = touchMobileOrTablet && portrait && !isRotatedFallback;

        if (orientationOverlay) {
            orientationOverlay.hidden = !shouldBlock;
        }
        document.body.classList.toggle('smw-portrait-lock', shouldBlock);

        if (!shouldBlock && orientationHint) {
            orientationHint.hidden = true;
        }
    }

    if (orientationFullscreenBtn) {
        orientationFullscreenBtn.addEventListener('click', function () {
            enterFullscreenMode(true, function () {
                window.setTimeout(function () {
                    syncOrientationState();
                    if (isPortraitViewport() && !isRotatedFallback && orientationHint) {
                        orientationHint.hidden = false;
                    }
                }, 420);
            });
        });
    }

    if (orientationRotateBtn) {
        orientationRotateBtn.addEventListener('click', function () {
            setRotatedFallback(true);
        });
    }

    if (exitRotateBtn) {
        exitRotateBtn.addEventListener('click', function () {
            setRotatedFallback(false);
        });
    }

    /* ----------------------------------------------------------------------
       Teclado (Escape) y eventos de redimensionado / orientación
       ---------------------------------------------------------------------- */

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }
        if (isChallengesModalOpen()) {
            closeChallengesModal();
            return;
        }
        if (isPoiOpen()) {
            hidePoi(true);
            return;
        }
        if (isCssFullscreen) {
            exitFullscreenMode();
        }
    });

    window.addEventListener('resize', syncOrientationState);
    window.addEventListener('orientationchange', syncOrientationState);

    if (window.screen && window.screen.orientation && typeof window.screen.orientation.addEventListener === 'function') {
        window.screen.orientation.addEventListener('change', syncOrientationState);
    }

    updateFullscreenUi();
    syncOrientationState();
})();
