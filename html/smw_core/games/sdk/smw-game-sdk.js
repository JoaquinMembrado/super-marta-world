(function (global) {
    'use strict';

    var PROTOCOL = 'SMW-GAME-PROTOCOL-1.0';
    var initListeners = [];
    var validationListeners = [];
    var errorListeners = [];
    var seqCounter = 0;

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
            initListeners.forEach(function (fn) { fn(payload); });
        } else if (type === 'SMW_VALIDATION_RESULT') {
            validationListeners.forEach(function (fn) { fn(payload); });
        } else if (type === 'SMW_ERROR') {
            errorListeners.forEach(function (fn) { fn(payload); });
        }
    });

    global.SMWGame = {
        protocolVersion: PROTOCOL,
        ready: function () {
            postToHost('GAME_READY', {}, false);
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
