(function () {
    'use strict';

    var stageEl = document.getElementById('smw-world-stage');
    if (!stageEl) {
        return;
    }

    var stampsOpenBtn = document.getElementById('smw-stamps-open-btn');
    var stampsModal = document.getElementById('smw-stamps-modal');
    var stampsCloseBtn = document.getElementById('smw-stamps-close-btn');

    var fullscreenBtn = document.getElementById('smw-map-fullscreen-btn');
    var exitRotateBtn = document.getElementById('smw-map-exit-rotate-btn');

    var orientationOverlay = document.getElementById('smw-orientation-overlay');
    var orientationFullscreenBtn = document.getElementById('smw-orientation-fullscreen-btn');
    var orientationRotateBtn = document.getElementById('smw-orientation-rotate-btn');
    var orientationHint = document.getElementById('smw-orientation-hint');

    var isCssFullscreen = false;
    var isRotatedFallback = false;
    var lastFocusedBeforeModal = null;

    /* ----------------------------------------------------------------------
       Modal accesible de sellos
       ---------------------------------------------------------------------- */

    function isStampsModalOpen() {
        return !!(stampsModal && !stampsModal.hidden);
    }

    function openStampsModal() {
        if (!stampsModal) {
            return;
        }
        lastFocusedBeforeModal = document.activeElement;
        stampsModal.hidden = false;
        document.body.classList.add('smw-modal-open');
        if (stampsCloseBtn) {
            stampsCloseBtn.focus();
        }
    }

    function closeStampsModal() {
        if (!stampsModal || stampsModal.hidden) {
            return;
        }
        stampsModal.hidden = true;
        document.body.classList.remove('smw-modal-open');
        if (lastFocusedBeforeModal && typeof lastFocusedBeforeModal.focus === 'function') {
            lastFocusedBeforeModal.focus();
        } else if (stampsOpenBtn) {
            stampsOpenBtn.focus();
        }
        lastFocusedBeforeModal = null;
    }

    if (stampsOpenBtn) {
        stampsOpenBtn.addEventListener('click', openStampsModal);
    }

    if (stampsCloseBtn) {
        stampsCloseBtn.addEventListener('click', closeStampsModal);
    }

    if (stampsModal) {
        stampsModal.addEventListener('click', function (event) {
            if (event.target === stampsModal) {
                closeStampsModal();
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
       Orientación horizontal obligatoria en móvil/tablet + respaldo rotado 90°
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

        // Si el usuario gira físicamente a horizontal, desactivar el respaldo rotado CSS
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
        if (isStampsModalOpen()) {
            closeStampsModal();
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
