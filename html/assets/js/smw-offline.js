(function () {
    'use strict';

    var retryBtn = document.getElementById('smw-offline-retry-btn');
    var statusEl = document.getElementById('smw-offline-status');

    function setStatus(message) {
        if (statusEl) {
            statusEl.textContent = message;
        }
    }

    function retryConnection() {
        setStatus('Comprobando conexión...');
        window.location.reload();
    }

    if (retryBtn) {
        retryBtn.addEventListener('click', retryConnection);
    }

    window.addEventListener('online', function () {
        setStatus('¡Señal recuperada! Recargando tu aventura...');
        window.setTimeout(function () {
            window.location.reload();
        }, 450);
    });
})();
