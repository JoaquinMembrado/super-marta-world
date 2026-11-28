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

    function isInFullscreen() {
        return !!(document.fullscreenElement || document.webkitFullscreenElement || isCssFullscreen);
    }

    function updateFullscreenUi() {
        var active = isInFullscreen();
        hostEl.classList.toggle('is-fullscreen', active);
        document.body.classList.toggle('smw-fullscreen-active', active);
        if (fullscreenBtn) {
            fullscreenBtn.textContent = active ? '✕ Salir pantalla completa' : '⛶ Pantalla completa';
        }
    }

    function exitFullscreenMode() {
        isCssFullscreen = false;
        if (document.fullscreenElement && document.exitFullscreen) {
            document.exitFullscreen().catch(function () { updateFullscreenUi(); });
        } else if (document.webkitFullscreenElement && document.webkitExitFullscreen) {
            document.webkitExitFullscreen();
        }
        updateFullscreenUi();
    }

    function toggleFullscreenMode() {
        if (isInFullscreen()) {
            exitFullscreenMode();
            return;
        }
        // Intentar Fullscreen API nativa (Android/Chrome/Desktop) y respaldar con modo viewport fijo (iOS Safari/iPad)
        if (hostEl.requestFullscreen) {
            hostEl.requestFullscreen().then(function () {
                updateFullscreenUi();
            }).catch(function () {
                isCssFullscreen = true;
                updateFullscreenUi();
            });
        } else if (hostEl.webkitRequestFullscreen) {
            try {
                hostEl.webkitRequestFullscreen();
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
    document.addEventListener('fullscreenchange', updateFullscreenUi);
    document.addEventListener('webkitfullscreenchange', updateFullscreenUi);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && isCssFullscreen) {
            exitFullscreenMode();
        }
    });
    updateFullscreenUi();

    var worldSlug = hostEl.getAttribute('data-world-slug') || '';
    var missionSlug = hostEl.getAttribute('data-mission-slug') || '';
    var phaseCode = hostEl.getAttribute('data-phase-code') || '';
    var csrfToken = hostEl.getAttribute('data-csrf-token') || '';
    var missionUrl = hostEl.getAttribute('data-mission-url') || '/worlds';
    var worldUrl = hostEl.getAttribute('data-world-url') || '/worlds';

    var activeSession = null;
    var processedEvents = Object.create(null);
    var isSubmitting = false;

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
                setStatus('Partida activa · Fase ' + activeSession.phase_order + ' de ' + activeSession.total_phases + ': ' + activeSession.phase_name, false);

                sendToGame('SMW_INIT', {
                    world_slug: activeSession.world_slug,
                    mission_slug: activeSession.mission_slug,
                    mission_name: activeSession.mission_name,
                    phase_code: activeSession.phase_code,
                    phase_name: activeSession.phase_name,
                    phase_order: activeSession.phase_order,
                    total_phases: activeSession.total_phases,
                    session_id: 'active',
                    challenge: activeSession.challenge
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
            ? '¡Misión completada en Tenerife!'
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
            nextLink.href = missionUrl + '/play?phase=' + encodeURIComponent(data.next_phase.phase_code);
            nextLink.textContent = 'Siguiente fase: ' + data.next_phase.name;
            celebrationActions.appendChild(nextLink);
        }

        var mapLink = document.createElement('a');
        mapLink.className = data.mission_completed ? 'smw-btn smw-btn-primary' : 'smw-btn smw-btn-secondary';
        mapLink.href = data.world_url || worldUrl;
        mapLink.textContent = 'Volver al mapa de Tenerife';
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
            startPhaseSession();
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
