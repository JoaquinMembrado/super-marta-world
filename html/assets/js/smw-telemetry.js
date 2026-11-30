/* Super Marta World — Telemetría ligera de conexiones, dispositivo y tiempo activo en app/PWA
 * - JS vanilla puro (0 dependencias), compatible con CSP estricta (script-src 'self').
 * - Solo se activa en páginas autenticadas de jugador con meta[name="smw-csrf"].
 * - Mide únicamente segundos con la pestaña visible (visibilityState === 'visible').
 * - Cero interferencias con smw-game-host.js ni con los minijuegos en iframe.
 */
(function () {
    'use strict';

    var csrfMeta = document.querySelector('meta[name="smw-csrf"]');
    var csrfToken = csrfMeta ? (csrfMeta.getAttribute('content') || '').trim() : '';
    if (!csrfToken) {
        return;
    }

    var ENDPOINT = '/api/v1/telemetry/heartbeat';
    var STORAGE_PING_KEY = 'smw_telemetry_last_ping_ms';
    var FLUSH_MIN_SECONDS = 3;
    var MULTI_TAB_DEBOUNCE_MS = 10000;

    var rawInterval = document.body ? parseInt(document.body.getAttribute('data-telemetry-interval') || '60', 10) : 60;
    var intervalSeconds = isFinite(rawInterval) ? Math.max(15, Math.min(300, rawInterval)) : 60;

    var visibleSinceMs = document.visibilityState === 'visible' ? Date.now() : null;
    var accumulatedMs = 0;
    var lastFlushSentMs = 0;
    var resizeTimerId = null;
    var heartbeatTimerId = null;
    var disabledByServer = false;

    var cachedClientHints = null;
    var cachedViewport = {
        width: 0,
        height: 0,
        orientation: 'unknown'
    };

    function detectDisplayMode() {
        try {
            if (window.matchMedia) {
                if (window.matchMedia('(display-mode: standalone)').matches) {
                    return 'pwa_standalone';
                }
                if (window.matchMedia('(display-mode: fullscreen)').matches) {
                    return 'fullscreen';
                }
                if (window.matchMedia('(display-mode: minimal-ui)').matches) {
                    return 'minimal_ui';
                }
            }
            if (window.navigator && window.navigator.standalone === true) {
                return 'pwa_standalone';
            }
            return 'browser';
        } catch (e) {
            return 'unknown';
        }
    }

    function refreshViewportSnapshot() {
        try {
            var vw = Math.round(window.innerWidth || (document.documentElement ? document.documentElement.clientWidth : 0) || 0);
            var vh = Math.round(window.innerHeight || (document.documentElement ? document.documentElement.clientHeight : 0) || 0);
            var orient = 'unknown';

            if (vw > 0 && vh > 0) {
                orient = vw >= vh ? 'landscape' : 'portrait';
            } else if (window.screen && window.screen.orientation && typeof window.screen.orientation.type === 'string') {
                orient = window.screen.orientation.type.indexOf('landscape') !== -1 ? 'landscape' : 'portrait';
            }

            cachedViewport = {
                width: vw,
                height: vh,
                orientation: orient
            };
        } catch (e) {
            // Silencioso
        }
    }

    function collectDeviceMetadata() {
        refreshViewportSnapshot();

        var sw = 0;
        var sh = 0;
        var dpr = 1;
        var touchPoints = 0;

        try {
            if (window.screen) {
                sw = Math.round(window.screen.width || 0);
                sh = Math.round(window.screen.height || 0);
            }
            if (typeof window.devicePixelRatio === 'number' && isFinite(window.devicePixelRatio)) {
                dpr = Math.round(window.devicePixelRatio * 100) / 100;
            }
            if (window.navigator && typeof window.navigator.maxTouchPoints === 'number' && isFinite(window.navigator.maxTouchPoints)) {
                touchPoints = Math.max(0, Math.round(window.navigator.maxTouchPoints));
            }
        } catch (e) {
            // Silencioso
        }

        var meta = {
            screen_width: sw > 0 ? sw : null,
            screen_height: sh > 0 ? sh : null,
            viewport_width: cachedViewport.width > 0 ? cachedViewport.width : null,
            viewport_height: cachedViewport.height > 0 ? cachedViewport.height : null,
            device_pixel_ratio: dpr > 0 ? dpr : null,
            orientation: cachedViewport.orientation,
            display_mode: detectDisplayMode(),
            max_touch_points: touchPoints
        };

        if (cachedClientHints) {
            meta.client_hints = cachedClientHints;
        }

        return meta;
    }

    function resolveHighEntropyHints(callback) {
        var done = false;
        function finish() {
            if (done) {
                return;
            }
            done = true;
            callback();
        }

        try {
            var uad = window.navigator && window.navigator.userAgentData ? window.navigator.userAgentData : null;
            if (!uad || typeof uad.getHighEntropyValues !== 'function') {
                if (uad) {
                    cachedClientHints = {
                        platform: typeof uad.platform === 'string' ? uad.platform : '',
                        mobile: typeof uad.mobile === 'boolean' ? uad.mobile : null
                    };
                }
                finish();
                return;
            }

            var timeoutId = window.setTimeout(finish, 400);
            uad.getHighEntropyValues(['platform', 'platformVersion', 'model', 'mobile'])
                .then(function (vals) {
                    window.clearTimeout(timeoutId);
                    if (vals && typeof vals === 'object') {
                        cachedClientHints = {
                            platform: typeof vals.platform === 'string' ? vals.platform : '',
                            platform_version: typeof vals.platformVersion === 'string' ? vals.platformVersion : '',
                            model: typeof vals.model === 'string' ? vals.model : '',
                            mobile: typeof vals.mobile === 'boolean' ? vals.mobile : null
                        };
                    }
                    finish();
                })
                .catch(function () {
                    window.clearTimeout(timeoutId);
                    finish();
                });
        } catch (e) {
            finish();
        }
    }

    function captureVisibleElapsed() {
        if (visibleSinceMs === null) {
            return;
        }
        var now = Date.now();
        var diff = now - visibleSinceMs;
        if (diff > 0) {
            accumulatedMs += diff;
        }
        visibleSinceMs = document.visibilityState === 'visible' ? now : null;
    }

    function readLastCrossTabPingMs() {
        try {
            var raw = window.localStorage ? window.localStorage.getItem(STORAGE_PING_KEY) : null;
            var parsed = raw ? parseInt(raw, 10) : 0;
            return isFinite(parsed) ? parsed : 0;
        } catch (e) {
            return 0;
        }
    }

    function writeLastCrossTabPingMs(ts) {
        try {
            if (window.localStorage) {
                window.localStorage.setItem(STORAGE_PING_KEY, String(ts));
            }
        } catch (e) {
            // Silencioso (modo privado / cuota)
        }
    }

    function sendTelemetry(eventType, deltaSeconds, useKeepalive) {
        if (disabledByServer) {
            return;
        }
        if (window.navigator && window.navigator.onLine === false) {
            return;
        }

        var payload = collectDeviceMetadata();
        payload.event = eventType;
        payload.delta_seconds = Math.max(0, Math.round(deltaSeconds || 0));

        if (eventType === 'heartbeat' || eventType === 'flush') {
            writeLastCrossTabPingMs(Date.now());
        }

        try {
            var promise = window.fetch(ENDPOINT, {
                method: 'POST',
                keepalive: !!useKeepalive,
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify(payload)
            });

            if (promise && typeof promise.then === 'function' && !useKeepalive) {
                promise.then(function (resp) {
                    if (!resp) {
                        return;
                    }
                    if (resp.status === 401 || resp.status === 419) {
                        disabledByServer = true;
                        stopHeartbeatTimer();
                        return;
                    }
                    if (!resp.ok) {
                        return;
                    }
                    return resp.json().then(function (json) {
                        if (json && json.data && json.data.telemetry_enabled === false) {
                            disabledByServer = true;
                            stopHeartbeatTimer();
                        }
                    }).catch(function () {});
                }).catch(function () {
                    // Red caída u offline: silenciar siempre
                });
            } else if (promise && typeof promise.catch === 'function') {
                promise.catch(function () {});
            }
        } catch (e) {
            // Silencioso
        }
    }

    function flushVisibleTime(minSeconds) {
        captureVisibleElapsed();
        var now = Date.now();
        if ((now - lastFlushSentMs) < 500) {
            return;
        }
        var seconds = Math.floor(accumulatedMs / 1000);
        if (seconds < minSeconds) {
            return;
        }
        accumulatedMs = accumulatedMs - (seconds * 1000);
        lastFlushSentMs = now;
        sendTelemetry('flush', seconds, true);
    }

    function sendPeriodicHeartbeat() {
        if (disabledByServer || document.visibilityState !== 'visible') {
            return;
        }

        captureVisibleElapsed();
        var seconds = Math.floor(accumulatedMs / 1000);
        if (seconds <= 0) {
            return;
        }

        // Anti-ruido multi-pestaña: si otra pestaña envió un pulso hace < 10 s, reiniciar acumulador sin duplicar petición
        var now = Date.now();
        var lastCrossTab = readLastCrossTabPingMs();
        if (lastCrossTab > 0 && (now - lastCrossTab) < MULTI_TAB_DEBOUNCE_MS) {
            accumulatedMs = 0;
            return;
        }

        accumulatedMs = accumulatedMs - (seconds * 1000);
        sendTelemetry('heartbeat', seconds, false);
    }

    function startHeartbeatTimer() {
        stopHeartbeatTimer();
        heartbeatTimerId = window.setInterval(sendPeriodicHeartbeat, intervalSeconds * 1000);
    }

    function stopHeartbeatTimer() {
        if (heartbeatTimerId !== null) {
            window.clearInterval(heartbeatTimerId);
            heartbeatTimerId = null;
        }
    }

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            flushVisibleTime(FLUSH_MIN_SECONDS);
            visibleSinceMs = null;
        } else if (document.visibilityState === 'visible') {
            // Reanudar reloj sin sumar el tiempo que la pestaña estuvo oculta
            visibleSinceMs = Date.now();
        }
    });

    window.addEventListener('pagehide', function () {
        flushVisibleTime(FLUSH_MIN_SECONDS);
        visibleSinceMs = null;
    });

    function scheduleViewportRefresh() {
        if (resizeTimerId !== null) {
            window.clearTimeout(resizeTimerId);
        }
        resizeTimerId = window.setTimeout(function () {
            resizeTimerId = null;
            refreshViewportSnapshot();
        }, 1000);
    }

    window.addEventListener('resize', scheduleViewportRefresh, { passive: true });
    window.addEventListener('orientationchange', scheduleViewportRefresh, { passive: true });

    // Arranque inicial limpio
    refreshViewportSnapshot();
    resolveHighEntropyHints(function () {
        sendTelemetry('init', 0, false);
        startHeartbeatTimer();
    });
})();
