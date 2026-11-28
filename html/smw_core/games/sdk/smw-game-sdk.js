(function (global) {
    'use strict';

    var PROTOCOL = 'SMW-GAME-PROTOCOL-1.0';
    var initListeners = [];
    var validationListeners = [];
    var errorListeners = [];
    var hostStateListeners = [];
    var lastHostState = null;
    var seqCounter = 0;

    function cloneHostState(raw) {
        if (!raw || typeof raw !== 'object') {
            return null;
        }
        return {
            fullscreen: !!raw.fullscreen,
            mobile_immersive: !!raw.mobile_immersive,
            orientation: raw.orientation === 'portrait' ? 'portrait' : 'landscape'
        };
    }

    function isSameHostState(a, b) {
        return !!(a && b
            && a.fullscreen === b.fullscreen
            && a.mobile_immersive === b.mobile_immersive
            && a.orientation === b.orientation);
    }

    function handleHostState(raw) {
        var nextState = cloneHostState(raw);
        if (!nextState) {
            return;
        }
        if (isSameHostState(lastHostState, nextState)) {
            return;
        }
        lastHostState = nextState;
        hostStateListeners.forEach(function (fn) {
            fn(cloneHostState(lastHostState));
        });
    }

    function nextEventId() {
        seqCounter += 1;
        return 'smw-' + Date.now().toString(36) + '-' + seqCounter + '-' + Math.random().toString(36).slice(2, 8);
    }

    function postToHost(type, payload, includeEventId) {
        if (!global.parent || global.parent === global) {
            return;
        }
        var msg = {
            protocol: PROTOCOL,
            type: type,
            payload: payload || {}
        };
        if (includeEventId) {
            msg.event_id = nextEventId();
        }
        // El iframe está en sandbox sin allow-same-origin; la plataforma valida event.source === iframe.contentWindow.
        global.parent.postMessage(msg, '*');
    }

    global.addEventListener('message', function (event) {
        if (event.source !== global.parent) {
            return;
        }
        var msg = event.data;
        if (!msg || typeof msg !== 'object' || msg.protocol !== PROTOCOL) {
            return;
        }
        var type = msg.type;
        var payload = (msg.payload && typeof msg.payload === 'object') ? msg.payload : {};

        if (type === 'SMW_INIT') {
            if (payload.host_state && typeof payload.host_state === 'object') {
                handleHostState(payload.host_state);
            }
            initListeners.forEach(function (fn) { fn(payload); });
        } else if (type === 'SMW_HOST_STATE') {
            handleHostState(payload);
        } else if (type === 'SMW_VALIDATION_RESULT') {
            validationListeners.forEach(function (fn) { fn(payload); });
        } else if (type === 'SMW_ERROR') {
            errorListeners.forEach(function (fn) { fn(payload); });
        }
    });

    global.SMWGame = {
        protocolVersion: PROTOCOL,
        ready: function (options) {
            var payload = {};
            if (options && typeof options === 'object') {
                if (options.capabilities && typeof options.capabilities === 'object') {
                    payload.capabilities = options.capabilities;
                }
            }
            postToHost('GAME_READY', payload, false);
        },
        setCapabilities: function (capabilities) {
            var caps = (capabilities && typeof capabilities === 'object') ? capabilities : {};
            postToHost('GAME_CAPABILITIES', { capabilities: caps }, false);
        },
        requestExitFullscreen: function () {
            postToHost('GAME_REQUEST_EXIT_FULLSCREEN', {}, false);
        },
        requestRestart: function () {
            postToHost('GAME_REQUEST_RESTART', {}, false);
        },
        sendStarted: function () {
            postToHost('GAME_STARTED', {}, false);
            postToHost('PHASE_STARTED', {}, false);
        },
        sendProgress: function (label, extra) {
            var data = extra && typeof extra === 'object' ? extra : {};
            data.label = String(label || '');
            postToHost('GAME_PROGRESS', data, false);
        },
        submitPhase: function (submission) {
            postToHost('PHASE_FINISHED', { submission: submission || {} }, true);
        },
        sendError: function (message) {
            postToHost('GAME_ERROR', { message: String(message || 'Error en el minijuego') }, false);
        },
        onInit: function (fn) {
            if (typeof fn === 'function') {
                initListeners.push(fn);
            }
        },
        onHostState: function (fn) {
            if (typeof fn === 'function') {
                hostStateListeners.push(fn);
                if (lastHostState) {
                    fn(cloneHostState(lastHostState));
                }
            }
        },
        getHostState: function () {
            return cloneHostState(lastHostState);
        },
        onValidationResult: function (fn) {
            if (typeof fn === 'function') {
                validationListeners.push(fn);
            }
        },
        onError: function (fn) {
            if (typeof fn === 'function') {
                errorListeners.push(fn);
            }
        }
    };
})(window);
