/* Super Marta World — Merengue Admin PWA, Web Push nativo y badge de alertas (sin JS inline, CSP script-src 'self') */
(function () {
    'use strict';

    var body = document.body;
    if (!body) {
        return;
    }

    var isAuthenticated = body.getAttribute('data-admin-authenticated') === '1';
    var unreadUrl = body.getAttribute('data-admin-unread-url') || '/merengue/api/notifications/unread-count';
    var initialUnread = parseInt(body.getAttribute('data-admin-unread-initial') || '0', 10);
    if (!isFinite(initialUnread) || initialUnread < 0) {
        initialUnread = 0;
    }

    function getCsrfToken(panelEl) {
        if (panelEl) {
            var panelToken = panelEl.getAttribute('data-csrf-token');
            if (panelToken) {
                return panelToken;
            }
        }
        var meta = document.querySelector('meta[name="smw-admin-csrf"]');
        return meta ? (meta.getAttribute('content') || '') : '';
    }

    function isStandaloneMode() {
        return (
            (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
            window.navigator.standalone === true
        );
    }

    function isIosOrIpadOs() {
        var ua = window.navigator.userAgent || '';
        var isClassicIos = /iPhone|iPad|iPod/i.test(ua);
        var isIpadOsDesktopUa = window.navigator.platform === 'MacIntel' && (window.navigator.maxTouchPoints || 0) > 1;
        return isClassicIos || isIpadOsDesktopUa;
    }

    function updateUnreadUi(count) {
        var safeCount = typeof count === 'number' && isFinite(count) ? Math.max(0, Math.floor(count)) : 0;

        document.querySelectorAll('[data-admin-unread-badge]').forEach(function (badge) {
            badge.textContent = String(safeCount);
            badge.hidden = safeCount === 0;
            badge.setAttribute('title', safeCount + ' alertas sin leer');
        });

        var kpiUnread = document.querySelector('[data-admin-kpi-unread]');
        if (kpiUnread) {
            kpiUnread.textContent = String(safeCount);
        }

        if (window.navigator) {
            if (safeCount > 0 && typeof window.navigator.setAppBadge === 'function') {
                Promise.resolve(window.navigator.setAppBadge(safeCount)).catch(function () {});
            } else if (safeCount === 0 && typeof window.navigator.clearAppBadge === 'function') {
                Promise.resolve(window.navigator.clearAppBadge()).catch(function () {});
            }
        }
    }

    function urlBase64ToUint8Array(base64Url) {
        var clean = (base64Url || '').trim();
        var padding = '='.repeat((4 - (clean.length % 4)) % 4);
        var base64 = (clean + padding).replace(/-/g, '+').replace(/_/g, '/');
        var rawData = window.atob(base64);
        var outputArray = new Uint8Array(rawData.length);
        for (var i = 0; i < rawData.length; i++) {
            outputArray[i] = rawData.charCodeAt(i);
        }
        return outputArray;
    }

    function arrayBufferToBase64Url(buffer) {
        if (!buffer) {
            return '';
        }
        var bytes = new Uint8Array(buffer);
        var binary = '';
        for (var i = 0; i < bytes.byteLength; i++) {
            binary += String.fromCharCode(bytes[i]);
        }
        return window.btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    // 1. Marcar clase standalone en el body si la app está instalada
    if (isStandaloneMode()) {
        body.classList.add('adm-standalone');
    }

    if (!isAuthenticated) {
        return;
    }

    // 2. Sincronización inicial del app badge y polling ligero (cada 60 s solo con pestaña visible)
    updateUnreadUi(initialUnread);

    var lastPollAt = Date.now();
    function pollUnreadCount() {
        if (document.visibilityState !== 'visible') {
            return;
        }
        lastPollAt = Date.now();
        window.fetch(unreadUrl, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Accept': 'application/json' }
        }).then(function (resp) {
            if (!resp.ok) {
                return null;
            }
            return resp.json();
        }).then(function (json) {
            if (json && json.ok === true && typeof json.unread_count === 'number') {
                updateUnreadUi(json.unread_count);
            }
        }).catch(function () {
            // Silencioso: no molestar si hay microcorte de red
        });
    }

    window.setInterval(function () {
        if (document.visibilityState === 'visible') {
            pollUnreadCount();
        }
    }, 60000);

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && (Date.now() - lastPollAt) >= 30000) {
            pollUnreadCount();
        }
    });

    // 3. Registro del Service Worker dedicado /merengue/sw.js (scope estricto /merengue/)
    var swRegistrationPromise = null;
    if ('serviceWorker' in window.navigator) {
        swRegistrationPromise = window.navigator.serviceWorker
            .register('/merengue/sw.js', { scope: '/merengue/' })
            .catch(function () {
                return null;
            });

        window.navigator.serviceWorker.addEventListener('message', function (event) {
            if (event.data && event.data.type === 'MERENGUE_PUSH_RECEIVED') {
                if (typeof event.data.unread_count === 'number') {
                    updateUnreadUi(event.data.unread_count);
                } else {
                    pollUnreadCount();
                }
            }
        });
    }

    // 4. Panel interactivo de Push, PWA y dispositivos (solo en /merengue/notifications)
    var panel = document.querySelector('[data-push-panel]');
    var prefsForm = document.querySelector('#admin-preferences .adm-prefs-form');
    if (prefsForm) {
        var radioCards = Array.prototype.slice.call(prefsForm.querySelectorAll('.adm-radio-card'));
        prefsForm.querySelectorAll('input[name="push_privacy_mode"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                radioCards.forEach(function (card) {
                    var input = card.querySelector('input[type="radio"]');
                    card.classList.toggle('is-selected', Boolean(input && input.checked));
                });
            });
        });
    }

    if (!panel) {
        return;
    }

    var schemaReady = panel.getAttribute('data-schema-ready') === '1';
    var pushServerReady = panel.getAttribute('data-push-ready') === '1';
    var vapidPublicKey = (panel.getAttribute('data-vapid-public-key') || '').trim();
    var subscribeUrl = panel.getAttribute('data-subscribe-url') || '/merengue/api/push/subscribe';
    var unsubscribeUrl = panel.getAttribute('data-unsubscribe-url') || '/merengue/api/push/unsubscribe';
    var testUrl = panel.getAttribute('data-test-url') || '/merengue/api/push/test';

    var displayModeEl = panel.querySelector('[data-push-display-mode]');
    var permStatusEl = panel.querySelector('[data-push-permission-status]');
    var subStatusEl = panel.querySelector('[data-push-sub-status]');
    var iosGuideEl = panel.querySelector('[data-ios-pwa-guide]');
    var installWrapEl = panel.querySelector('[data-pwa-install-wrap]');
    var installBtnEl = panel.querySelector('[data-pwa-install-btn]');
    var labelInputEl = panel.querySelector('[data-push-device-label]');
    var toggleBtnEl = panel.querySelector('[data-push-toggle-btn]');
    var testBtnEl = panel.querySelector('[data-push-test-btn]');
    var feedbackEl = panel.querySelector('[data-push-feedback]');
    var devicesContainer = document.querySelector('[data-devices-list]');

    var deferredInstallPrompt = null;
    var currentSubscription = null;
    var isBusy = false;

    function setBadge(el, text, variant) {
        if (!el) {
            return;
        }
        el.textContent = text;
        el.className = 'adm-badge adm-badge-' + variant;
    }

    function showFeedback(type, lines) {
        if (!feedbackEl) {
            return;
        }
        feedbackEl.hidden = false;
        feedbackEl.className = 'adm-push-feedback adm-alert adm-alert-' + type;
        feedbackEl.textContent = '';

        var arr = Array.isArray(lines) ? lines : [String(lines || '')];
        arr.forEach(function (line, idx) {
            if (!line) {
                return;
            }
            var p = document.createElement(idx === 0 ? 'strong' : 'p');
            p.textContent = line;
            feedbackEl.appendChild(p);
        });
    }

    function renderDevicesList(devices) {
        if (!devicesContainer || !Array.isArray(devices)) {
            return;
        }

        var activeCount = 0;
        devices.forEach(function (d) {
            if (d && d.is_active) {
                activeCount++;
            }
        });
        var kpiDevices = document.querySelector('[data-admin-kpi-devices]');
        if (kpiDevices) {
            kpiDevices.textContent = String(activeCount);
        }

        devicesContainer.textContent = '';
        if (devices.length === 0) {
            var emptyP = document.createElement('p');
            emptyP.className = 'adm-muted adm-text-sm';
            emptyP.textContent = 'Aún no hay dispositivos Push registrados en tu cuenta de administrador.';
            devicesContainer.appendChild(emptyP);
            return;
        }

        var ul = document.createElement('ul');
        ul.className = 'adm-device-list';

        devices.forEach(function (dev) {
            var li = document.createElement('li');
            li.className = 'adm-device-item' + (dev.is_active ? '' : ' is-inactive');

            var meta = document.createElement('div');
            meta.className = 'adm-device-meta';

            var strong = document.createElement('strong');
            strong.textContent = String(dev.device_label || 'Dispositivo');
            meta.appendChild(strong);
            meta.appendChild(document.createTextNode(' '));

            var badge = document.createElement('span');
            badge.className = 'adm-badge ' + (dev.is_active ? 'adm-badge-success' : 'adm-badge-neutral');
            badge.textContent = dev.is_active ? 'Activo' : 'Inactivo';
            meta.appendChild(badge);

            var sub1 = document.createElement('div');
            sub1.className = 'adm-device-sub';
            sub1.appendChild(document.createTextNode('Servidor: '));
            var codeEl = document.createElement('code');
            codeEl.textContent = String(dev.endpoint_host || 'push');
            sub1.appendChild(codeEl);
            meta.appendChild(sub1);

            var sub2 = document.createElement('div');
            sub2.className = 'adm-device-sub';
            var subText = 'Último envío OK: ' + String(dev.last_success_at_formatted || '—');
            if (dev.last_error_code) {
                subText += ' · Último error HTTP ' + String(dev.last_error_code);
            }
            sub2.textContent = subText;
            meta.appendChild(sub2);

            li.appendChild(meta);

            var form = document.createElement('form');
            form.method = 'post';
            form.action = unsubscribeUrl;
            form.className = 'adm-inline-form';
            form.setAttribute('data-device-revoke-form', '');

            var btn = document.createElement('button');
            btn.type = 'submit';
            btn.className = 'adm-btn adm-btn-ghost adm-btn-sm';
            btn.setAttribute('data-revoke-device-id', String(dev.id));
            btn.textContent = 'Revocar';
            form.appendChild(btn);

            li.appendChild(form);
            ul.appendChild(li);
        });

        devicesContainer.appendChild(ul);
        bindRevokeForms();
    }

    function refreshPushStatus() {
        var standalone = isStandaloneMode();
        var ios = isIosOrIpadOs();

        setBadge(
            displayModeEl,
            standalone ? 'Instalada como PWA' : 'Navegador web',
            standalone ? 'success' : 'info'
        );

        if (iosGuideEl) {
            iosGuideEl.hidden = !(ios && !standalone);
        }

        var supportsPush = (
            'serviceWorker' in window.navigator &&
            'PushManager' in window &&
            'Notification' in window &&
            window.isSecureContext
        );

        if (!supportsPush) {
            setBadge(permStatusEl, ios && !standalone ? 'Requiere instalar PWA' : 'No soportado', 'warning');
            setBadge(subStatusEl, 'No disponible', 'neutral');
            if (toggleBtnEl) {
                toggleBtnEl.disabled = true;
                toggleBtnEl.textContent = ios && !standalone
                    ? 'Instala la PWA para activar Push'
                    : 'Push no soportado en este navegador';
            }
            return Promise.resolve();
        }

        var perm = window.Notification.permission;
        if (perm === 'granted') {
            setBadge(permStatusEl, 'Concedido', 'success');
        } else if (perm === 'denied') {
            setBadge(permStatusEl, 'Bloqueado en el navegador', 'danger');
        } else {
            setBadge(permStatusEl, 'Pendiente de aceptar', 'warning');
        }

        if (!swRegistrationPromise) {
            setBadge(subStatusEl, 'Service Worker no disponible', 'warning');
            return Promise.resolve();
        }

        return swRegistrationPromise.then(function (reg) {
            if (!reg || !reg.pushManager) {
                setBadge(subStatusEl, 'Service Worker no listo', 'warning');
                return null;
            }
            return reg.pushManager.getSubscription();
        }).then(function (sub) {
            currentSubscription = sub || null;
            if (currentSubscription) {
                setBadge(subStatusEl, 'Activa en este dispositivo', 'success');
                if (toggleBtnEl) {
                    toggleBtnEl.disabled = !schemaReady || isBusy;
                    toggleBtnEl.textContent = '🔕 Desactivar Push en este dispositivo';
                    toggleBtnEl.classList.remove('adm-btn-primary');
                    toggleBtnEl.classList.add('adm-btn-secondary');
                }
            } else {
                setBadge(subStatusEl, 'Desactivada', 'neutral');
                if (toggleBtnEl) {
                    toggleBtnEl.disabled = !schemaReady || !pushServerReady || perm === 'denied' || isBusy;
                    toggleBtnEl.textContent = '🔔 Activar Push en este dispositivo';
                    toggleBtnEl.classList.add('adm-btn-primary');
                    toggleBtnEl.classList.remove('adm-btn-secondary');
                }
            }
            if (testBtnEl) {
                testBtnEl.disabled = !schemaReady || !pushServerReady || isBusy;
            }
        }).catch(function () {
            setBadge(subStatusEl, 'Error comprobando estado', 'warning');
        });
    }

    // Captura de beforeinstallprompt para ofrecer instalación nativa de Merengue Admin
    window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        deferredInstallPrompt = event;
        if (installWrapEl && !isStandaloneMode()) {
            installWrapEl.hidden = false;
        }
    });

    window.addEventListener('appinstalled', function () {
        deferredInstallPrompt = null;
        if (installWrapEl) {
            installWrapEl.hidden = true;
        }
        body.classList.add('adm-standalone');
        refreshPushStatus();
        showFeedback('success', ['¡Merengue Admin instalada!', 'Ya puedes abrir el panel desde su icono independiente y activar las notificaciones Push.']);
    });

    if (installBtnEl) {
        installBtnEl.addEventListener('click', function () {
            if (!deferredInstallPrompt) {
                return;
            }
            deferredInstallPrompt.prompt();
            deferredInstallPrompt.userChoice.then(function () {
                deferredInstallPrompt = null;
                if (installWrapEl) {
                    installWrapEl.hidden = true;
                }
            }).catch(function () {});
        });
    }

    // Activar / Desactivar Push en este dispositivo
    if (toggleBtnEl) {
        toggleBtnEl.addEventListener('click', function () {
            if (isBusy || !schemaReady) {
                return;
            }

            if (currentSubscription) {
                // Desactivar suscripción actual
                isBusy = true;
                toggleBtnEl.disabled = true;
                var endpointToRemove = currentSubscription.endpoint;

                currentSubscription.unsubscribe().catch(function () {
                    return false;
                }).then(function () {
                    return window.fetch(unsubscribeUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-Token': getCsrfToken(panel)
                        },
                        body: JSON.stringify({ endpoint: endpointToRemove })
                    });
                }).then(function (resp) {
                    return resp.json().catch(function () { return { ok: false }; });
                }).then(function (json) {
                    if (json && Array.isArray(json.devices)) {
                        renderDevicesList(json.devices);
                    }
                    showFeedback('info', ['Push desactivado en este dispositivo.', 'Ya no recibirás notificaciones emergentes aquí hasta que vuelvas a activarlo.']);
                }).catch(function () {
                    showFeedback('warning', ['Suscripción cerrada localmente.', 'Recarga la página para comprobar la lista de dispositivos.']);
                }).finally(function () {
                    isBusy = false;
                    refreshPushStatus();
                });
                return;
            }

            // Activar suscripción nueva
            if (!pushServerReady || vapidPublicKey === '') {
                showFeedback('warning', ['Configuración VAPID pendiente.', 'Configura admin_push en config.local.php antes de suscribir dispositivos.']);
                return;
            }

            isBusy = true;
            toggleBtnEl.disabled = true;

            window.Notification.requestPermission().then(function (permission) {
                if (permission !== 'granted') {
                    throw new Error('Permiso de notificaciones no concedido (' + permission + '). Revisa los permisos del navegador para este sitio.');
                }
                if (!swRegistrationPromise) {
                    throw new Error('No se pudo registrar el Service Worker /merengue/sw.js.');
                }
                return swRegistrationPromise;
            }).then(function (reg) {
                if (!reg || !reg.pushManager) {
                    throw new Error('PushManager no está disponible en este navegador.');
                }
                return reg.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(vapidPublicKey)
                });
            }).then(function (subscription) {
                var subJson = typeof subscription.toJSON === 'function' ? subscription.toJSON() : {};
                var p256dh = (subJson.keys && subJson.keys.p256dh) || arrayBufferToBase64Url(subscription.getKey('p256dh'));
                var auth = (subJson.keys && subJson.keys.auth) || arrayBufferToBase64Url(subscription.getKey('auth'));
                var customLabel = labelInputEl ? (labelInputEl.value || '').trim() : '';

                return window.fetch(subscribeUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken(panel)
                    },
                    body: JSON.stringify({
                        endpoint: subscription.endpoint,
                        keys: { p256dh: p256dh, auth: auth },
                        content_encoding: 'aes128gcm',
                        device_label: customLabel
                    })
                });
            }).then(function (resp) {
                return resp.json().then(function (json) {
                    return { status: resp.status, json: json };
                });
            }).then(function (result) {
                if (!result.json || !result.json.ok) {
                    var errMsg = (result.json && result.json.error && result.json.error.message)
                        ? result.json.error.message
                        : 'El servidor rechazó la suscripción (HTTP ' + result.status + ').';
                    throw new Error(errMsg);
                }
                if (Array.isArray(result.json.devices)) {
                    renderDevicesList(result.json.devices);
                }
                showFeedback('success', [
                    '¡Notificaciones Push activadas en este dispositivo!',
                    'Dispositivo registrado como «' + (result.json.device_label || 'Dispositivo') + '». Pulsa «Enviar notificación de prueba» para verificar la entrega.'
                ]);
            }).catch(function (err) {
                showFeedback('danger', [
                    'No se pudieron activar las notificaciones Push.',
                    err && err.message ? err.message : 'Error inesperado al registrar la suscripción.'
                ]);
            }).finally(function () {
                isBusy = false;
                refreshPushStatus();
            });
        });
    }

    // Enviar notificación de prueba end-to-end
    if (testBtnEl) {
        testBtnEl.addEventListener('click', function () {
            if (isBusy || !schemaReady || !pushServerReady) {
                return;
            }
            isBusy = true;
            testBtnEl.disabled = true;
            showFeedback('info', ['Enviando notificación Push de prueba…']);

            var payload = {};
            if (currentSubscription && currentSubscription.endpoint) {
                payload.endpoint = currentSubscription.endpoint;
            }

            window.fetch(testUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': getCsrfToken(panel)
                },
                body: JSON.stringify(payload)
            }).then(function (resp) {
                return resp.json().then(function (json) {
                    return { status: resp.status, json: json };
                });
            }).then(function (result) {
                var data = result.json || {};
                var lines = [];
                if (data.ok) {
                    lines.push(data.message || 'Notificación de prueba enviada correctamente.');
                } else {
                    var msg = data.message || (data.error && data.error.message) || ('Error enviando prueba Push (HTTP ' + result.status + ').');
                    lines.push(msg);
                }

                if (Array.isArray(data.devices) && data.devices.length > 0) {
                    data.devices.forEach(function (d) {
                        var statusTxt = d.ok
                            ? 'OK (HTTP ' + d.http_code + ')'
                            : (d.error || ('Fallo HTTP ' + d.http_code));
                        lines.push((d.device_label || 'Dispositivo') + ': ' + statusTxt);
                    });
                }

                showFeedback(data.ok ? 'success' : 'danger', lines);
            }).catch(function () {
                showFeedback('danger', ['Error de red al solicitar la notificación de prueba.']);
            }).finally(function () {
                isBusy = false;
                refreshPushStatus();
            });
        });
    }

    // Revocar dispositivos suscritos con mejora progresiva JSON
    function bindRevokeForms() {
        document.querySelectorAll('[data-device-revoke-form]').forEach(function (form) {
            if (form.getAttribute('data-bound') === '1') {
                return;
            }
            form.setAttribute('data-bound', '1');
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var btn = form.querySelector('[data-revoke-device-id]');
                var subId = btn ? parseInt(btn.getAttribute('data-revoke-device-id') || '0', 10) : 0;
                if (!subId) {
                    return;
                }
                if (btn) {
                    btn.disabled = true;
                }

                window.fetch(unsubscribeUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken(panel)
                    },
                    body: JSON.stringify({ subscription_id: subId })
                }).then(function (resp) {
                    return resp.json();
                }).then(function (json) {
                    if (json && json.ok) {
                        if (Array.isArray(json.devices)) {
                            renderDevicesList(json.devices);
                        }
                        showFeedback('info', ['Dispositivo revocado correctamente.']);
                        refreshPushStatus();
                    } else {
                        if (btn) {
                            btn.disabled = false;
                        }
                        showFeedback('danger', ['No se pudo revocar el dispositivo seleccionado.']);
                    }
                }).catch(function () {
                    if (btn) {
                        btn.disabled = false;
                    }
                    showFeedback('danger', ['Error de red al revocar el dispositivo.']);
                });
            });
        });
    }

    bindRevokeForms();
    refreshPushStatus();
})();
