(function () {
    'use strict';

    var hostEl = document.getElementById('smw-game-host');
    if (!hostEl) {
        return;
    }

    var iframe = document.getElementById('smw-game-iframe');
    var statusText = document.getElementById('smw-game-status-text');
    var celebrationBox = document.getElementById('smw-game-celebration');
    var celebrationTitle = document.getElementById('smw-celebration-title');
    var celebrationBody = document.getElementById('smw-celebration-body');
    var celebrationActions = document.getElementById('smw-celebration-actions');
    var restartBtn = document.getElementById('smw-game-restart-btn');
    var fullscreenBtn = document.getElementById('smw-game-fullscreen-btn');
    var isCssFullscreen = true;
    var gameCapabilities = {
        integrated_fullscreen_ui: false
    };
    var gameReadyReceived = false;
    var lastSentHostStateKey = '';

    function isInFullscreen() {
        return !!(document.fullscreenElement || document.webkitFullscreenElement || isCssFullscreen);
    }

    function getViewportOrientation() {
        var width = window.innerWidth || document.documentElement.clientWidth || 0;
        var height = window.innerHeight || document.documentElement.clientHeight || 0;
        return width >= height ? 'landscape' : 'portrait';
    }

    function isMobileImmersiveViewport() {
        var width = window.innerWidth || document.documentElement.clientWidth || 0;
        var height = window.innerHeight || document.documentElement.clientHeight || 0;
        var minDim = Math.min(width, height);
        var maxDim = Math.max(width, height);

        var coarsePointer = false;
        var noHover = false;
        if (window.matchMedia) {
            coarsePointer = window.matchMedia('(pointer: coarse)').matches;
            noHover = window.matchMedia('(hover: none)').matches;
        }
        var hasTouch = (typeof navigator.maxTouchPoints === 'number' && navigator.maxTouchPoints > 0) ||
            ('ontouchstart' in window);

        // Dispositivos móviles y tablets táctiles
        if ((coarsePointer || (noHover && hasTouch)) && maxDim <= 1366 && minDim <= 1024) {
            return true;
        }
        // Respaldo para viewports estrictamente móviles (ej. ventanas compactas o emulación responsive)
        if (minDim > 0 && minDim <= 540 && maxDim <= 960) {
            return true;
        }
        return false;
    }

    function getHostState() {
        var fullscreen = isInFullscreen();
        var mobileImmersive = !!(fullscreen && gameCapabilities.integrated_fullscreen_ui && isMobileImmersiveViewport());
        return {
            fullscreen: fullscreen,
            mobile_immersive: mobileImmersive,
            orientation: getViewportOrientation()
        };
    }

    function syncHostStateToGame(force) {
        if (!gameReadyReceived && !force) {
            return;
        }
        var state = getHostState();
        var key = (state.fullscreen ? '1' : '0') + '|' + (state.mobile_immersive ? '1' : '0') + '|' + state.orientation;
        if (!force && key === lastSentHostStateKey) {
            return;
        }
        lastSentHostStateKey = key;
        sendToGame('SMW_HOST_STATE', state);
    }

    function updateFullscreenUi(forceNotify) {
        var state = getHostState();
        hostEl.classList.toggle('is-fullscreen', state.fullscreen);
        hostEl.classList.toggle('is-mobile-immersive', state.mobile_immersive);
        document.body.classList.toggle('smw-fullscreen-active', state.fullscreen);
        document.body.classList.toggle('smw-mobile-immersive-active', state.mobile_immersive);
        if (fullscreenBtn) {
            fullscreenBtn.textContent = state.fullscreen ? '✕ Salir pantalla completa' : '⛶ Pantalla completa';
        }
        syncHostStateToGame(!!forceNotify);
    }

    function applyGameCapabilities(rawCaps) {
        if (!rawCaps || typeof rawCaps !== 'object') {
            return;
        }
        if (typeof rawCaps.integrated_fullscreen_ui === 'boolean') {
            gameCapabilities.integrated_fullscreen_ui = rawCaps.integrated_fullscreen_ui;
        }
        updateFullscreenUi(true);
    }

    function isPwaStandaloneMode() {
        if (window.SMWPwa && typeof window.SMWPwa.isStandalone === 'function') {
            return !!window.SMWPwa.isStandalone();
        }
        return document.documentElement.classList.contains('smw-pwa-standalone') ||
            (window.matchMedia && (
                window.matchMedia('(display-mode: fullscreen)').matches ||
                window.matchMedia('(display-mode: standalone)').matches
            )) ||
            window.navigator.standalone === true;
    }

    function exitFullscreenMode() {
        isCssFullscreen = false;
        try {
            if (document.fullscreenElement && document.exitFullscreen) {
                document.exitFullscreen().catch(function () { updateFullscreenUi(false); });
            } else if (document.webkitFullscreenElement && document.webkitExitFullscreen) {
                document.webkitExitFullscreen();
            }
        } catch (e) {
            // Fallback silencioso en iOS Safari / entornos sin Fullscreen API
        }
        updateFullscreenUi(false);
    }

    function handleImmersiveExitRequest() {
        var wasMobileImmersive = hostEl.classList.contains('is-mobile-immersive');
        var celebrationVisible = !!(celebrationBox && !celebrationBox.hidden);

        exitFullscreenMode();

        // En PWA instalada (móvil/tablet inmersivo), volver limpiamente al plano/selector o al mapa
        // para que el jugador nunca quede ante un marco embebido vacío sin barra del navegador.
        if (isPwaStandaloneMode() && wasMobileImmersive && !celebrationVisible) {
            var returnUrl = hasMultiplePhases ? playUrl : worldUrl;
            if (returnUrl) {
                window.location.href = returnUrl;
                return;
            }
        }

        if (typeof window.scrollTo === 'function') {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }

    function toggleFullscreenMode() {
        if (isInFullscreen()) {
            exitFullscreenMode();
            return;
        }
        // Intentar Fullscreen API nativa (Android/Chrome/Desktop) y respaldar con modo viewport fijo (iOS Safari/iPad)
        if (hostEl.requestFullscreen) {
            try {
                hostEl.requestFullscreen().then(function () {
                    isCssFullscreen = false;
                    updateFullscreenUi(false);
                }).catch(function () {
                    isCssFullscreen = true;
                    updateFullscreenUi(false);
                });
            } catch (e) {
                isCssFullscreen = true;
                updateFullscreenUi(false);
            }
        } else if (hostEl.webkitRequestFullscreen) {
            try {
                hostEl.webkitRequestFullscreen();
                if (!document.webkitFullscreenElement) {
                    isCssFullscreen = true;
                } else {
                    isCssFullscreen = false;
                }
            } catch (e) {
                isCssFullscreen = true;
            }
            updateFullscreenUi(false);
        } else {
            isCssFullscreen = true;
            updateFullscreenUi(false);
        }
    }

    if (fullscreenBtn) {
        fullscreenBtn.addEventListener('click', toggleFullscreenMode);
    }
    document.addEventListener('fullscreenchange', function () { updateFullscreenUi(false); });
    document.addEventListener('webkitfullscreenchange', function () { updateFullscreenUi(false); });
    window.addEventListener('resize', function () { updateFullscreenUi(false); });
    window.addEventListener('orientationchange', function () { updateFullscreenUi(false); });
    if (window.screen && window.screen.orientation && typeof window.screen.orientation.addEventListener === 'function') {
        window.screen.orientation.addEventListener('change', function () { updateFullscreenUi(false); });
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && isCssFullscreen) {
            exitFullscreenMode();
        }
    });
    updateFullscreenUi(false);

    var worldSlug = hostEl.getAttribute('data-world-slug') || '';
    var worldName = hostEl.getAttribute('data-world-name') || 'Tenerife';
    var missionSlug = hostEl.getAttribute('data-mission-slug') || '';
    var phaseCode = hostEl.getAttribute('data-phase-code') || '';
    var csrfToken = hostEl.getAttribute('data-csrf-token') || '';
    var missionUrl = hostEl.getAttribute('data-mission-url') || '/worlds';
    var worldUrl = hostEl.getAttribute('data-world-url') || '/worlds';
    var playUrl = hostEl.getAttribute('data-play-url') || (missionUrl + '/play');
    var hasMultiplePhases = hostEl.getAttribute('data-has-multiple-phases') === '1';
    var selectorLabel = hostEl.getAttribute('data-selector-label') || '← Elegir fase';

    var activeSession = null;
    var processedEvents = Object.create(null);
    var isSubmitting = false;

    // Telemetría de tiempo activo de juego (heartbeat cada 30 s solo en primer plano)
    var HEARTBEAT_INTERVAL_MS = 30000;
    var heartbeatTimerId = null;
    var heartbeatVisibleSinceMs = null;
    var heartbeatPendingMs = 0;
    var heartbeatInFlight = false;

    function accumulateVisiblePlaytime(nowMs) {
        if (heartbeatVisibleSinceMs !== null && nowMs > heartbeatVisibleSinceMs) {
            heartbeatPendingMs += (nowMs - heartbeatVisibleSinceMs);
            heartbeatVisibleSinceMs = nowMs;
        }
    }

    function sendPlaytimeHeartbeat(useKeepalive) {
        if (!activeSession || !activeSession.session_token) {
            return;
        }
        var nowMs = Date.now();
        accumulateVisiblePlaytime(nowMs);
        var deltaSeconds = Math.floor(heartbeatPendingMs / 1000);
        if (deltaSeconds <= 0) {
            return;
        }
        if (heartbeatInFlight && !useKeepalive) {
            return;
        }

        var tokenToSend = activeSession.session_token;
        heartbeatPendingMs -= (deltaSeconds * 1000);
        if (heartbeatPendingMs < 0) {
            heartbeatPendingMs = 0;
        }

        var clampedDelta = Math.min(deltaSeconds, 65);
        var fetchOptions = {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({
                session_token: tokenToSend,
                delta_seconds: clampedDelta
            })
        };
        if (useKeepalive) {
            fetchOptions.keepalive = true;
        } else {
            heartbeatInFlight = true;
        }

        try {
            fetch('/api/v1/game-sessions/heartbeat', fetchOptions)
                .catch(function () {
                    // Nunca interrumpir la partida si falla la telemetría de red
                })
                .then(function () {
                    if (!useKeepalive) {
                        heartbeatInFlight = false;
                    }
                });
        } catch (e) {
            heartbeatInFlight = false;
        }
    }

    function stopPlaytimeHeartbeat(flushFinal) {
        if (flushFinal && activeSession && activeSession.session_token) {
            sendPlaytimeHeartbeat(true);
        }
        if (heartbeatTimerId !== null) {
            window.clearInterval(heartbeatTimerId);
            heartbeatTimerId = null;
        }
        heartbeatVisibleSinceMs = null;
        heartbeatPendingMs = 0;
        heartbeatInFlight = false;
    }

    function startPlaytimeHeartbeat() {
        stopPlaytimeHeartbeat(false);
        heartbeatPendingMs = 0;
        heartbeatVisibleSinceMs = (document.visibilityState === 'visible') ? Date.now() : null;
        heartbeatTimerId = window.setInterval(function () {
            if (document.visibilityState === 'visible' && activeSession && activeSession.session_token) {
                sendPlaytimeHeartbeat(false);
            }
        }, HEARTBEAT_INTERVAL_MS);
    }

    document.addEventListener('visibilitychange', function () {
        if (!activeSession || !activeSession.session_token) {
            return;
        }
        if (document.visibilityState === 'hidden') {
            sendPlaytimeHeartbeat(true);
            heartbeatVisibleSinceMs = null;
        } else if (document.visibilityState === 'visible') {
            heartbeatVisibleSinceMs = Date.now();
        }
    });

    window.addEventListener('pagehide', function () {
        if (activeSession && activeSession.session_token) {
            sendPlaytimeHeartbeat(true);
            heartbeatVisibleSinceMs = null;
        }
    });

    function setStatus(message, isError) {
        if (!statusText) {
            return;
        }
        statusText.textContent = message;
        statusText.style.color = isError ? '#fecaca' : '#cbd5e1';
    }

    function sendToGame(type, payload) {
        if (!iframe || !iframe.contentWindow) {
            return;
        }
        // Para iframes sandbox sin allow-same-origin (origen opaco 'null'), targetOrigin debe ser '*'
        iframe.contentWindow.postMessage({
            protocol: 'SMW-GAME-PROTOCOL-1.0',
            type: type,
            payload: payload || {}
        }, '*');
    }

    function startPhaseSession() {
        stopPlaytimeHeartbeat(true);
        if (celebrationBox) {
            celebrationBox.hidden = true;
        }
        setStatus('Preparando reto seguro en el servidor...', false);

        fetch('/api/v1/game-sessions/start', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({
                world_slug: worldSlug,
                mission_slug: missionSlug,
                phase_code: phaseCode
            })
        })
            .then(function (resp) {
                return resp.json().then(function (json) {
                    return { ok: resp.ok, json: json };
                });
            })
            .then(function (result) {
                if (!result.ok || !result.json || !result.json.success) {
                    var errMsg = (result.json && result.json.error && result.json.error.message)
                        ? result.json.error.message
                        : 'No se ha podido iniciar la sesión del minijuego.';
                    setStatus(errMsg, true);
                    sendToGame('SMW_ERROR', { message: errMsg });
                    return;
                }

                activeSession = result.json.data;
                startPlaytimeHeartbeat();
                setStatus('Partida activa · Fase ' + activeSession.phase_order + ' de ' + activeSession.total_phases + ': ' + activeSession.phase_name, false);

                var hostState = getHostState();
                lastSentHostStateKey = (hostState.fullscreen ? '1' : '0') + '|' + (hostState.mobile_immersive ? '1' : '0') + '|' + hostState.orientation;

                sendToGame('SMW_INIT', {
                    world_slug: activeSession.world_slug,
                    mission_slug: activeSession.mission_slug,
                    mission_name: activeSession.mission_name,
                    phase_code: activeSession.phase_code,
                    phase_name: activeSession.phase_name,
                    phase_order: activeSession.phase_order,
                    total_phases: activeSession.total_phases,
                    session_id: 'active',
                    challenge: activeSession.challenge,
                    host_state: hostState
                });
            })
            .catch(function () {
                setStatus('Error de conexión al iniciar la fase. Intenta recargar la página.', true);
            });
    }

    function submitPhaseSolution(eventId, submission) {
        if (!activeSession || !activeSession.session_token) {
            setStatus('No hay una sesión de partida activa. Pulsa "Reiniciar fase".', true);
            sendToGame('SMW_VALIDATION_RESULT', { validated: false, feedback: 'Sesión no inicializada.' });
            return;
        }
        if (isSubmitting) {
            return;
        }
        if (eventId && processedEvents[eventId]) {
            return;
        }

        isSubmitting = true;
        if (eventId) {
            processedEvents[eventId] = true;
        }
        setStatus('Validando resultado en el servidor...', false);

        fetch('/api/v1/game-sessions/submit', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({
                session_token: activeSession.session_token,
                event_id: eventId || ('evt-' + Date.now()),
                submission: submission || {}
            })
        })
            .then(function (resp) {
                return resp.json().then(function (json) {
                    return { ok: resp.ok, json: json };
                });
            })
            .then(function (result) {
                isSubmitting = false;

                if (!result.ok || !result.json || !result.json.success) {
                    var errMsg = (result.json && result.json.error && result.json.error.message)
                        ? result.json.error.message
                        : 'No se ha podido validar el resultado.';
                    setStatus(errMsg, true);
                    sendToGame('SMW_VALIDATION_RESULT', { validated: false, feedback: errMsg });
                    return;
                }

                var data = result.json.data || {};
                sendToGame('SMW_VALIDATION_RESULT', {
                    validated: !!data.validated,
                    feedback: data.feedback || '',
                    score: data.score || 0,
                    fragment_code: data.fragment_code || null,
                    mission_completed: !!data.mission_completed
                });

                if (!data.validated) {
                    setStatus(data.feedback || 'Revisa tu respuesta e inténtalo de nuevo.', false);
                    return;
                }

                stopPlaytimeHeartbeat(false);
                if (activeSession) {
                    activeSession.session_token = null;
                }
                setStatus('¡Fase superada! Fragmento obtenido: ' + (data.fragment_code || ''), false);
                showCelebration(data);
            })
            .catch(function () {
                isSubmitting = false;
                setStatus('Error de red al validar la fase. Vuelve a intentarlo.', true);
                sendToGame('SMW_VALIDATION_RESULT', {
                    validated: false,
                    feedback: 'Error de conexión con el servidor. Inténtalo de nuevo.'
                });
            });
    }

    function showCelebration(data) {
        if (isInFullscreen()) {
            exitFullscreenMode();
        }
        if (!celebrationBox || !celebrationTitle || !celebrationBody || !celebrationActions) {
            return;
        }

        celebrationBox.hidden = false;
        celebrationTitle.textContent = data.mission_completed
            ? ('¡Misión completada en ' + worldName + '!')
            : '¡Fase superada con éxito!';

        var lines = [];
        if (data.feedback) {
            lines.push(data.feedback);
        }
        if (data.fragment_code) {
            lines.push('Fragmento registrado en servidor: ' + data.fragment_code);
        }
        if (Array.isArray(data.rewards_awarded) && data.rewards_awarded.length > 0) {
            var titles = data.rewards_awarded.map(function (r) { return r.title; }).join(', ');
            lines.push('Nuevo sello desbloqueado: ' + titles);
        }
        if (Array.isArray(data.newly_unlocked_missions) && data.newly_unlocked_missions.length > 0) {
            var unlockedNames = data.newly_unlocked_missions.map(function (m) { return m.name; }).join(', ');
            lines.push('¡Nueva ruta abierta en el mapa!: ' + unlockedNames);
        }

        celebrationBody.textContent = '';
        lines.forEach(function (line) {
            var p = document.createElement('p');
            p.style.margin = '0.35rem 0';
            p.textContent = line;
            celebrationBody.appendChild(p);
        });

        celebrationActions.textContent = '';

        if (data.next_phase && data.next_phase.phase_code) {
            var nextLink = document.createElement('a');
            nextLink.className = 'smw-btn smw-btn-primary';
            nextLink.href = playUrl + '?phase=' + encodeURIComponent(data.next_phase.phase_code);
            nextLink.textContent = 'Siguiente fase: ' + data.next_phase.name;
            celebrationActions.appendChild(nextLink);
        }

        if (hasMultiplePhases) {
            var selectorLink = document.createElement('a');
            selectorLink.className = 'smw-btn smw-btn-secondary';
            selectorLink.href = playUrl;
            selectorLink.textContent = selectorLabel;
            celebrationActions.appendChild(selectorLink);
        }

        var mapLink = document.createElement('a');
        mapLink.className = data.mission_completed ? 'smw-btn smw-btn-primary' : 'smw-btn smw-btn-secondary';
        mapLink.href = data.world_url || worldUrl;
        mapLink.textContent = 'Volver al mapa de ' + worldName;
        celebrationActions.appendChild(mapLink);

        var detailLink = document.createElement('a');
        detailLink.className = 'smw-btn smw-btn-ghost';
        detailLink.href = data.mission_url || missionUrl;
        detailLink.textContent = 'Ver ficha de la misión';
        celebrationActions.appendChild(detailLink);

        celebrationBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    window.addEventListener('message', function (event) {
        // Seguridad estricta: aceptar mensajes ÚNICAMENTE de nuestro iframe sandboxed (origen opaco 'null')
        if (!iframe || event.source !== iframe.contentWindow) {
            return;
        }
        if (event.origin !== 'null') {
            return;
        }

        var msg = event.data;
        if (!msg || typeof msg !== 'object' || msg.protocol !== 'SMW-GAME-PROTOCOL-1.0') {
            return;
        }

        var type = typeof msg.type === 'string' ? msg.type : '';
        var payload = (msg.payload && typeof msg.payload === 'object') ? msg.payload : {};

        if (type === 'GAME_READY') {
            gameReadyReceived = true;
            if (payload.capabilities && typeof payload.capabilities === 'object') {
                applyGameCapabilities(payload.capabilities);
            } else {
                updateFullscreenUi(true);
            }
            startPhaseSession();
        } else if (type === 'GAME_CAPABILITIES') {
            applyGameCapabilities(payload.capabilities || payload);
        } else if (type === 'GAME_REQUEST_EXIT_FULLSCREEN') {
            handleImmersiveExitRequest();
        } else if (type === 'GAME_REQUEST_RESTART') {
            if (!isSubmitting) {
                startPhaseSession();
            }
        } else if (type === 'GAME_STARTED' || type === 'PHASE_STARTED') {
            setStatus('Jugando fase en entorno aislado...', false);
        } else if (type === 'GAME_PROGRESS') {
            if (typeof payload.label === 'string' && payload.label.trim() !== '') {
                setStatus(payload.label.trim(), false);
            }
        } else if (type === 'PHASE_FINISHED' || type === 'GAME_FINISHED') {
            var evtId = typeof msg.event_id === 'string' ? msg.event_id : '';
            submitPhaseSolution(evtId, payload.submission || payload);
        } else if (type === 'GAME_ERROR') {
            var errText = typeof payload.message === 'string' ? payload.message : 'Ha ocurrido un error en el minijuego.';
            setStatus(errText, true);
        }
    });

    if (restartBtn) {
        restartBtn.addEventListener('click', function () {
            startPhaseSession();
        });
    }
})();
