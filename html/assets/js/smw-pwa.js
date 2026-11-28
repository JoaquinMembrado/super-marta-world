(function () {
    'use strict';

    var DISMISS_STORAGE_KEY = 'smw_pwa_install_dismissed_at';
    var DISMISS_DAYS = 14;
    var DISMISS_MS = DISMISS_DAYS * 24 * 60 * 60 * 1000;

    var deferredInstallPrompt = null;
    var installBtn = document.querySelector('[data-pwa-install-btn]');
    var iosPanel = document.getElementById('smw-ios-install-panel');
    var iosCloseBtn = document.getElementById('smw-ios-install-close');
    var iosDismissBtn = document.getElementById('smw-ios-install-dismiss');

    /* ----------------------------------------------------------------------
       1. Detección del modo PWA instalado (fullscreen / standalone / iOS)
       ---------------------------------------------------------------------- */

    function isStandaloneMode() {
        var mqFullscreen = window.matchMedia && window.matchMedia('(display-mode: fullscreen)').matches;
        var mqStandalone = window.matchMedia && window.matchMedia('(display-mode: standalone)').matches;
        var iosStandalone = window.navigator && window.navigator.standalone === true;
        return !!(mqFullscreen || mqStandalone || iosStandalone);
    }

    function syncStandaloneClass() {
        var standalone = isStandaloneMode();
        document.documentElement.classList.toggle('smw-pwa-standalone', standalone);
        if (document.body) {
            document.body.classList.toggle('smw-pwa-standalone', standalone);
        }
        if (standalone) {
            hideInstallControls();
        }
    }

    function attachMediaListener(query, handler) {
        if (!window.matchMedia) {
            return;
        }
        var mql = window.matchMedia(query);
        if (typeof mql.addEventListener === 'function') {
            mql.addEventListener('change', handler);
        } else if (typeof mql.addListener === 'function') {
            mql.addListener(handler);
        }
    }

    syncStandaloneClass();
    attachMediaListener('(display-mode: fullscreen)', syncStandaloneClass);
    attachMediaListener('(display-mode: standalone)', syncStandaloneClass);

    // Exponer estado de solo lectura para módulos internos (ej. smw-game-host.js)
    window.SMWPwa = {
        isStandalone: isStandaloneMode
    };

    /* ----------------------------------------------------------------------
       2. Preferencia respetuosa de instalación (sin presión ni modales intrusivos)
       ---------------------------------------------------------------------- */

    function isRecentlyDismissed() {
        try {
            var raw = window.localStorage.getItem(DISMISS_STORAGE_KEY);
            if (!raw) {
                return false;
            }
            var ts = parseInt(raw, 10);
            if (!ts || isNaN(ts)) {
                return false;
            }
            return (Date.now() - ts) < DISMISS_MS;
        } catch (e) {
            return false;
        }
    }

    function recordInstallDismissal() {
        try {
            window.localStorage.setItem(DISMISS_STORAGE_KEY, String(Date.now()));
        } catch (e) {
            // Ignorar en entornos con almacenamiento restringido
        }
    }

    function isIosSafari() {
        var ua = window.navigator.userAgent || '';
        var platform = window.navigator.platform || '';
        var maxTouch = typeof window.navigator.maxTouchPoints === 'number' ? window.navigator.maxTouchPoints : 0;
        var isIosDevice = /iPhone|iPad|iPod/i.test(ua) || (platform === 'MacIntel' && maxTouch > 1);
        if (!isIosDevice) {
            return false;
        }
        // Excluir navegadores alternativos de iOS donde el flujo de Safari no aplica igual
        var isOtherIosBrowser = /CriOS|FxiOS|EdgiOS|OPiOS/i.test(ua);
        return !isOtherIosBrowser && !window.navigator.standalone;
    }

    function hideInstallControls() {
        if (installBtn) {
            installBtn.hidden = true;
            installBtn.setAttribute('aria-expanded', 'false');
        }
        if (iosPanel) {
            iosPanel.hidden = true;
        }
    }

    function showInstallButton() {
        if (!installBtn || isStandaloneMode() || isRecentlyDismissed()) {
            return;
        }
        installBtn.hidden = false;
    }

    window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        deferredInstallPrompt = event;
        showInstallButton();
    });

    window.addEventListener('appinstalled', function () {
        deferredInstallPrompt = null;
        hideInstallControls();
        syncStandaloneClass();
    });

    // En iOS/iPadOS Safari no existe beforeinstallprompt: ofrecer botón discreto voluntario
    if (isIosSafari() && !isStandaloneMode() && !isRecentlyDismissed()) {
        showInstallButton();
    }

    if (installBtn) {
        installBtn.addEventListener('click', function () {
            if (isStandaloneMode()) {
                hideInstallControls();
                return;
            }

            if (deferredInstallPrompt) {
                var promptEvent = deferredInstallPrompt;
                deferredInstallPrompt = null;
                try {
                    promptEvent.prompt();
                    if (promptEvent.userChoice && typeof promptEvent.userChoice.then === 'function') {
                        promptEvent.userChoice.then(function (choice) {
                            if (choice && choice.outcome === 'dismissed') {
                                recordInstallDismissal();
                            }
                            hideInstallControls();
                        }).catch(function () {
                            hideInstallControls();
                        });
                    } else {
                        hideInstallControls();
                    }
                } catch (e) {
                    hideInstallControls();
                }
                return;
            }

            if (isIosSafari() && iosPanel) {
                var willShow = iosPanel.hidden;
                iosPanel.hidden = !willShow;
                installBtn.setAttribute('aria-expanded', willShow ? 'true' : 'false');
            }
        });
    }

    if (iosCloseBtn) {
        iosCloseBtn.addEventListener('click', function () {
            if (iosPanel) {
                iosPanel.hidden = true;
            }
            if (installBtn) {
                installBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    if (iosDismissBtn) {
        iosDismissBtn.addEventListener('click', function () {
            recordInstallDismissal();
            hideInstallControls();
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && iosPanel && !iosPanel.hidden) {
            iosPanel.hidden = true;
            if (installBtn) {
                installBtn.setAttribute('aria-expanded', 'false');
            }
        }
    });

    /* ----------------------------------------------------------------------
       3. Registro seguro del Service Worker (/sw.js en ámbito '/')
       ---------------------------------------------------------------------- */

    function isActiveMinigameRoute() {
        try {
            var path = window.location.pathname || '';
            var params = new URLSearchParams(window.location.search || '');
            return path.indexOf('/play') !== -1 && params.has('phase');
        } catch (e) {
            return false;
        }
    }

    function registerServiceWorker() {
        if (!('serviceWorker' in navigator)) {
            return;
        }
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).then(function (registration) {
            // Si hay una versión nueva en espera y el jugador NO está en medio de un minijuego,
            // permitir su activación silenciosa sin recargar bruscamente la pantalla.
            if (registration.waiting && !isActiveMinigameRoute()) {
                registration.waiting.postMessage({ type: 'SMW_SW_SKIP_WAITING' });
            }
        }).catch(function () {
            // Silencioso en entornos sin HTTPS o con Service Workers desactivados
        });
    }

    if (document.readyState === 'complete') {
        registerServiceWorker();
    } else {
        window.addEventListener('load', registerServiceWorker, { once: true });
    }
})();
