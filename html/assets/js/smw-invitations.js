/* Super Marta World — Compartición móvil/WhatsApp y Tarjeta QR descargable (Canvas 900x1140)
 * 100% cliente, sin dependencias ni APIs externas, compatible con CSP script-src 'self'.
 */
(function () {
    'use strict';

    var CARD_WIDTH = 900;
    var CARD_HEIGHT = 1140;
    var SHARE_TITLE = 'Invitación a Super Marta World';
    var SHARE_TEXT = '¡Hola! Te invito a jugar conmigo en Super Marta World. Entra con este enlace y tu código ya estará completado:';
    var BRAND_DOMAIN = 'super-marta-world.com';

    var emblemImageCache = null;
    var emblemLoadPromise = null;

    var modal = document.getElementById('smw-qr-modal');
    var canvas = document.getElementById('smw-qr-canvas');
    var modalUrlEl = document.getElementById('smw-qr-modal-url');
    var modalWaLink = document.getElementById('smw-qr-whatsapp-link');
    var modalErrorEl = document.getElementById('smw-qr-error');
    var modalFeedbackEl = document.getElementById('smw-qr-feedback');
    var downloadBtn = modal ? modal.querySelector('[data-qr-download]') : null;
    var shareImageBtn = modal ? modal.querySelector('[data-qr-share-image]') : null;

    var activeInvite = {
        code: '',
        url: '',
        inviterName: ''
    };
    var lastTriggerEl = null;

    // Mostrar botones nativos "Compartir" solo si el navegador soporta Web Share API
    if (typeof navigator !== 'undefined' && typeof navigator.share === 'function') {
        document.querySelectorAll('[data-share-invite]').forEach(function (btn) {
            btn.hidden = false;
        });
    }

    function buildWhatsappUrl(inviteUrl) {
        return 'https://wa.me/?text=' + encodeURIComponent(SHARE_TEXT + ' ' + inviteUrl);
    }

    function showFeedback(el, message) {
        if (!el) {
            return;
        }
        el.textContent = message;
        window.setTimeout(function () {
            if (el.textContent === message) {
                el.textContent = '';
            }
        }, 3000);
    }

    function loadImageSrc(src) {
        return new Promise(function (resolve, reject) {
            var img = new Image();
            img.onload = function () {
                resolve(img);
            };
            img.onerror = function () {
                reject(new Error('No se pudo cargar ' + src));
            };
            img.src = src;
        });
    }

    function loadEmblemImage() {
        if (emblemImageCache) {
            return Promise.resolve(emblemImageCache);
        }
        if (emblemLoadPromise) {
            return emblemLoadPromise;
        }
        emblemLoadPromise = loadImageSrc('/assets/images/merengue-cap.svg')
            .catch(function () {
                return loadImageSrc('/assets/icons/icon-192.png');
            })
            .then(function (img) {
                emblemImageCache = img;
                return img;
            })
            .catch(function () {
                return null;
            });
        return emblemLoadPromise;
    }

    function fillRoundedRect(ctx, x, y, w, h, r) {
        var radius = Math.min(r, w / 2, h / 2);
        ctx.beginPath();
        ctx.moveTo(x + radius, y);
        ctx.lineTo(x + w - radius, y);
        ctx.quadraticCurveTo(x + w, y, x + w, y + radius);
        ctx.lineTo(x + w, y + h - radius);
        ctx.quadraticCurveTo(x + w, y + h, x + w - radius, y + h);
        ctx.lineTo(x + radius, y + h);
        ctx.quadraticCurveTo(x, y + h, x, y + h - radius);
        ctx.lineTo(x, y + radius);
        ctx.quadraticCurveTo(x, y, x + radius, y);
        ctx.closePath();
    }

    function drawPixelStar(ctx, cx, cy, unit, color) {
        ctx.fillStyle = color;
        ctx.fillRect(cx - unit, cy - unit * 3, unit * 2, unit * 6);
        ctx.fillRect(cx - unit * 3, cy - unit, unit * 6, unit * 2);
        ctx.fillStyle = '#fffbeb';
        ctx.fillRect(cx - unit, cy - unit, unit * 2, unit * 2);
    }

    function drawFallbackMerengueCap(ctx, x, y, size) {
        var s = size / 64;
        function px(rx, ry, rw, rh, color) {
            ctx.fillStyle = color;
            ctx.fillRect(
                Math.round(x + rx * s),
                Math.round(y + ry * s),
                Math.max(1, Math.round(rw * s)),
                Math.max(1, Math.round(rh * s))
            );
        }
        px(16, 10, 32, 4, '#1a090d');
        px(12, 14, 40, 4, '#1a090d');
        px(8, 18, 46, 22, '#1a090d');
        px(18, 13, 28, 5, '#ef4444');
        px(14, 17, 36, 6, '#ef4444');
        px(11, 22, 40, 16, '#dc2626');
        px(8, 38, 52, 10, '#1a090d');
        px(11, 40, 46, 6, '#b91c1c');
        px(24, 18, 16, 18, '#ffffff');
        px(22, 20, 20, 14, '#ffffff');
        px(29, 22, 6, 3, '#fef3c7');
        px(27, 25, 10, 3, '#fde68a');
        px(25, 28, 14, 4, '#fcd34d');
        px(26, 32, 12, 2, '#d97706');
    }

    function renderQrCard(targetCanvas, inviteCode, inviteUrl, inviterName, emblemImg) {
        if (!window.SMWQR || typeof window.SMWQR.encode !== 'function') {
            throw new Error('El módulo QR local no está disponible.');
        }

        var qr = window.SMWQR.encode(inviteUrl, 'H');
        var ctx = targetCanvas.getContext('2d');
        if (!ctx) {
            throw new Error('No se pudo inicializar el lienzo Canvas.');
        }

        targetCanvas.width = CARD_WIDTH;
        targetCanvas.height = CARD_HEIGHT;

        // 1. Fondo degradado nocturno de aventura
        var bgGrad = ctx.createLinearGradient(0, 0, 0, CARD_HEIGHT);
        bgGrad.addColorStop(0, '#152b59');
        bgGrad.addColorStop(0.52, '#234c8c');
        bgGrad.addColorStop(1, '#171e38');
        ctx.fillStyle = bgGrad;
        ctx.fillRect(0, 0, CARD_WIDTH, CARD_HEIGHT);

        // Cuadrícula sutil 16-bit
        ctx.fillStyle = 'rgba(255, 255, 255, 0.035)';
        for (var gx = 0; gx < CARD_WIDTH; gx += 24) {
            ctx.fillRect(gx, 0, 1, CARD_HEIGHT);
        }
        for (var gy = 0; gy < CARD_HEIGHT; gy += 24) {
            ctx.fillRect(0, gy, CARD_WIDTH, 1);
        }

        // Doble marco estilo pixel-art con sombra profunda y borde dorado
        fillRoundedRect(ctx, 26, 28, CARD_WIDTH - 52, CARD_HEIGHT - 50, 26);
        ctx.fillStyle = '#090d1a';
        ctx.fill();

        fillRoundedRect(ctx, 22, 22, CARD_WIDTH - 44, CARD_HEIGHT - 44, 24);
        ctx.lineWidth = 7;
        ctx.strokeStyle = '#f7c948';
        ctx.stroke();

        fillRoundedRect(ctx, 36, 36, CARD_WIDTH - 72, CARD_HEIGHT - 72, 18);
        ctx.lineWidth = 3;
        ctx.strokeStyle = '#3b4b80';
        ctx.stroke();

        // Remaches dorados en las esquinas
        var studPositions = [
            [52, 52],
            [CARD_WIDTH - 64, 52],
            [52, CARD_HEIGHT - 64],
            [CARD_WIDTH - 64, CARD_HEIGHT - 64]
        ];
        studPositions.forEach(function (pos) {
            ctx.fillStyle = '#92400e';
            ctx.fillRect(pos[0] - 2, pos[1] - 2, 16, 16);
            ctx.fillStyle = '#fde68a';
            ctx.fillRect(pos[0], pos[1], 12, 12);
        });

        // Estrellas decorativas discretas en esquinas superiores
        drawPixelStar(ctx, 108, 108, 4, '#f7c948');
        drawPixelStar(ctx, 148, 86, 2, '#38bdf8');
        drawPixelStar(ctx, CARD_WIDTH - 108, 108, 4, '#f7c948');
        drawPixelStar(ctx, CARD_WIDTH - 148, 86, 2, '#38bdf8');

        // 2. Cabecera
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';

        ctx.font = 'bold 48px "Courier New", Courier, monospace';
        ctx.fillStyle = '#090d1a';
        ctx.fillText('SUPER MARTA WORLD', CARD_WIDTH / 2, 102);
        ctx.fillStyle = '#92400e';
        ctx.fillText('SUPER MARTA WORLD', CARD_WIDTH / 2, 99);
        ctx.fillStyle = '#f7c948';
        ctx.fillText('SUPER MARTA WORLD', CARD_WIDTH / 2, 95);

        ctx.font = 'bold 26px "Courier New", Courier, monospace';
        ctx.fillStyle = '#38bdf8';
        ctx.fillText('¡INVITACIÓN DE AVENTURA!', CARD_WIDTH / 2, 148);

        var safeInviter = String(inviterName || 'Un jugador').trim();
        if (safeInviter.length > 26) {
            safeInviter = safeInviter.slice(0, 25) + '…';
        }
        ctx.font = '600 28px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
        ctx.fillStyle = '#e2e8f0';
        ctx.fillText('Te invita ' + safeInviter, CARD_WIDTH / 2, 194);

        // 3. Panel central blanco para el QR (máxima legibilidad de cámara)
        var panelSize = 620;
        var panelX = Math.round((CARD_WIDTH - panelSize) / 2);
        var panelY = 232;

        // Sombra del panel QR
        fillRoundedRect(ctx, panelX, panelY + 8, panelSize, panelSize, 26);
        ctx.fillStyle = 'rgba(9, 13, 26, 0.72)';
        ctx.fill();

        // Fondo blanco puro + borde dorado/azul sutil
        fillRoundedRect(ctx, panelX, panelY, panelSize, panelSize, 24);
        ctx.fillStyle = '#ffffff';
        ctx.fill();
        ctx.lineWidth = 6;
        ctx.strokeStyle = '#f7c948';
        ctx.stroke();

        fillRoundedRect(ctx, panelX + 6, panelY + 6, panelSize - 12, panelSize - 12, 20);
        ctx.lineWidth = 2;
        ctx.strokeStyle = '#3b4b80';
        ctx.stroke();

        // Cálculo con píxel entero exacto y quiet zone >= 4 módulos
        var minQuietModules = 4;
        var innerAvailable = panelSize - 24;
        var moduleSize = Math.floor(innerAvailable / (qr.size + minQuietModules * 2));
        if (moduleSize < 4) {
            moduleSize = 4;
        }
        var qrPixelSize = qr.size * moduleSize;
        var qrX = Math.round(panelX + (panelSize - qrPixelSize) / 2);
        var qrY = Math.round(panelY + (panelSize - qrPixelSize) / 2);

        // Fondo blanco puro garantizado en la quiet zone
        var qzPx = minQuietModules * moduleSize;
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(qrX - qzPx, qrY - qzPx, qrPixelSize + qzPx * 2, qrPixelSize + qzPx * 2);

        // Dibujar módulos QR con alto contraste (#11162b sobre #ffffff)
        ctx.fillStyle = '#11162b';
        for (var r = 0; r < qr.size; r++) {
            var rowY = qrY + r * moduleSize;
            for (var c = 0; c < qr.size; c++) {
                if (qr.modules[r][c]) {
                    ctx.fillRect(qrX + c * moduleSize, rowY, moduleSize, moduleSize);
                }
            }
        }

        // Emblema central (<= 20% del área total del QR; ~6% real para margen holgado sobre ECC H 30%)
        var emblemModules = Math.floor(qr.size * 0.24);
        if (emblemModules % 2 === 0 && qr.size % 2 === 1) {
            emblemModules -= 1;
        }
        emblemModules = Math.max(5, Math.min(emblemModules, Math.floor(Math.sqrt(qr.size * qr.size * 0.16))));
        var emblemBoxSize = emblemModules * moduleSize;
        var emblemX = Math.round(qrX + (qrPixelSize - emblemBoxSize) / 2);
        var emblemY = Math.round(qrY + (qrPixelSize - emblemBoxSize) / 2);

        fillRoundedRect(ctx, emblemX, emblemY, emblemBoxSize, emblemBoxSize, 16);
        ctx.fillStyle = '#ffffff';
        ctx.fill();
        ctx.lineWidth = 4;
        ctx.strokeStyle = '#11162b';
        ctx.stroke();

        fillRoundedRect(ctx, emblemX + 5, emblemY + 5, emblemBoxSize - 10, emblemBoxSize - 10, 12);
        ctx.lineWidth = 3;
        ctx.strokeStyle = '#f7c948';
        ctx.stroke();

        var iconPad = Math.max(12, Math.round(emblemBoxSize * 0.15));
        var iconDrawSize = emblemBoxSize - iconPad * 2;
        var prevSmooth = ctx.imageSmoothingEnabled;
        ctx.imageSmoothingEnabled = false;
        if (emblemImg) {
            ctx.drawImage(emblemImg, emblemX + iconPad, emblemY + iconPad, iconDrawSize, iconDrawSize);
        } else {
            drawFallbackMerengueCap(ctx, emblemX + iconPad, emblemY + iconPad, iconDrawSize);
        }
        ctx.imageSmoothingEnabled = prevSmooth;

        // 4. Pie de marca obligatorio: super-marta-world.com + código + microcopy
        var pillW = 540;
        var pillH = 66;
        var pillX = Math.round((CARD_WIDTH - pillW) / 2);
        var pillY = 888;

        fillRoundedRect(ctx, pillX, pillY + 4, pillW, pillH, 33);
        ctx.fillStyle = '#090d1a';
        ctx.fill();

        fillRoundedRect(ctx, pillX, pillY, pillW, pillH, 33);
        ctx.fillStyle = '#0b0f1f';
        ctx.fill();
        ctx.lineWidth = 3;
        ctx.strokeStyle = '#38bdf8';
        ctx.stroke();

        ctx.font = 'bold 34px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
        ctx.fillStyle = '#f8fafc';
        ctx.fillText(BRAND_DOMAIN, CARD_WIDTH / 2, pillY + pillH / 2 + 1);

        // Código legible en monoespaciada dorada
        ctx.font = 'bold 40px "Courier New", Courier, monospace';
        ctx.fillStyle = '#090d1a';
        ctx.fillText(inviteCode, CARD_WIDTH / 2, 1007);
        ctx.fillStyle = '#f7c948';
        ctx.fillText(inviteCode, CARD_WIDTH / 2, 1004);

        // Microcopy inferior
        ctx.font = '500 22px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
        ctx.fillStyle = '#cbd5e1';
        ctx.fillText('Escanea el QR para entrar con tu código ya completado', CARD_WIDTH / 2, 1062);

        return qr;
    }

    function canvasToPngBlob(targetCanvas) {
        return new Promise(function (resolve, reject) {
            if (typeof targetCanvas.toBlob === 'function') {
                targetCanvas.toBlob(function (blob) {
                    if (blob) {
                        resolve(blob);
                    } else {
                        reject(new Error('No se pudo generar la imagen PNG.'));
                    }
                }, 'image/png');
                return;
            }
            try {
                var dataUrl = targetCanvas.toDataURL('image/png');
                var parts = dataUrl.split(',');
                var bin = window.atob(parts[1]);
                var arr = new Uint8Array(bin.length);
                for (var i = 0; i < bin.length; i++) {
                    arr[i] = bin.charCodeAt(i);
                }
                resolve(new Blob([arr], { type: 'image/png' }));
            } catch (err) {
                reject(err);
            }
        });
    }

    function updateShareImageButtonVisibility() {
        if (!shareImageBtn || !canvas) {
            return;
        }
        shareImageBtn.hidden = true;
        if (typeof navigator === 'undefined' ||
            typeof navigator.share !== 'function' ||
            typeof navigator.canShare !== 'function' ||
            typeof File === 'undefined') {
            return;
        }

        canvasToPngBlob(canvas).then(function (blob) {
            var filename = 'super-marta-world-invitacion-' + activeInvite.code + '.png';
            var pngFile = new File([blob], filename, { type: 'image/png' });
            if (navigator.canShare({ files: [pngFile] })) {
                shareImageBtn.hidden = false;
            }
        }).catch(function () {
            shareImageBtn.hidden = true;
        });
    }

    function openQrModal(code, url, inviterName, triggerEl) {
        if (!modal || !canvas) {
            return;
        }
        activeInvite = {
            code: code,
            url: url,
            inviterName: inviterName
        };
        lastTriggerEl = triggerEl || null;

        if (modalUrlEl) {
            modalUrlEl.textContent = url;
        }
        if (modalWaLink) {
            modalWaLink.setAttribute('href', buildWhatsappUrl(url));
        }
        if (modalErrorEl) {
            modalErrorEl.hidden = true;
            modalErrorEl.textContent = '';
        }
        if (modalFeedbackEl) {
            modalFeedbackEl.textContent = '';
        }

        loadEmblemImage().then(function (emblemImg) {
            try {
                renderQrCard(canvas, code, url, inviterName, emblemImg);
                canvas.hidden = false;
                updateShareImageButtonVisibility();
            } catch (err) {
                canvas.hidden = true;
                if (modalErrorEl) {
                    modalErrorEl.textContent = err && err.message ? err.message : 'No se pudo generar la tarjeta QR.';
                    modalErrorEl.hidden = false;
                }
            }
        });

        if (typeof modal.showModal === 'function') {
            if (!modal.open) {
                modal.showModal();
            }
        } else {
            modal.setAttribute('open', '');
            modal.classList.add('is-open-fallback');
        }
    }

    function closeQrModal() {
        if (!modal) {
            return;
        }
        if (typeof modal.close === 'function' && modal.open) {
            modal.close();
        } else {
            modal.removeAttribute('open');
            modal.classList.remove('is-open-fallback');
        }
        if (lastTriggerEl && typeof lastTriggerEl.focus === 'function') {
            lastTriggerEl.focus();
            lastTriggerEl = null;
        }
    }

    function handleNativeShare(inviteUrl, triggerBtn) {
        if (typeof navigator === 'undefined' || typeof navigator.share !== 'function') {
            return;
        }
        var container = triggerBtn ? triggerBtn.parentElement : null;
        var feedback = container ? container.querySelector('.smw-copy-feedback') : null;

        navigator.share({
            title: SHARE_TITLE,
            text: SHARE_TEXT,
            url: inviteUrl
        }).catch(function (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            showFeedback(feedback, 'No se pudo abrir el menú de compartir.');
        });
    }

    function handleDownloadPng() {
        if (!canvas || !activeInvite.code) {
            return;
        }
        var filename = 'super-marta-world-invitacion-' + activeInvite.code + '.png';
        canvasToPngBlob(canvas).then(function (blob) {
            var objectUrl = URL.createObjectURL(blob);
            var link = document.createElement('a');
            link.href = objectUrl;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            window.setTimeout(function () {
                URL.revokeObjectURL(objectUrl);
            }, 1500);
            showFeedback(modalFeedbackEl, '¡Tarjeta QR descargada!');
        }).catch(function () {
            try {
                var fallbackLink = document.createElement('a');
                fallbackLink.href = canvas.toDataURL('image/png');
                fallbackLink.download = filename;
                document.body.appendChild(fallbackLink);
                fallbackLink.click();
                document.body.removeChild(fallbackLink);
                showFeedback(modalFeedbackEl, '¡Tarjeta QR descargada!');
            } catch (e) {
                showFeedback(modalFeedbackEl, 'No se pudo descargar la imagen QR.');
            }
        });
    }

    function handleShareImagePng() {
        if (!canvas || !activeInvite.code || typeof navigator.share !== 'function' || typeof File === 'undefined') {
            return;
        }
        var filename = 'super-marta-world-invitacion-' + activeInvite.code + '.png';
        canvasToPngBlob(canvas).then(function (blob) {
            var pngFile = new File([blob], filename, { type: 'image/png' });
            var payload = {
                title: SHARE_TITLE,
                text: SHARE_TEXT,
                url: activeInvite.url,
                files: [pngFile]
            };
            if (typeof navigator.canShare === 'function' && !navigator.canShare(payload)) {
                payload = {
                    title: SHARE_TITLE,
                    text: SHARE_TEXT + ' ' + activeInvite.url,
                    files: [pngFile]
                };
            }
            return navigator.share(payload);
        }).catch(function (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            showFeedback(modalFeedbackEl, 'No se pudo compartir la imagen QR.');
        });
    }

    document.addEventListener('click', function (event) {
        var emailToggleBtn = event.target.closest('[data-toggle-email-share]');
        if (emailToggleBtn) {
            var panelId = emailToggleBtn.getAttribute('aria-controls') || 'smw-invite-email-panel';
            var emailPanel = document.getElementById(panelId);
            if (emailPanel) {
                var willOpen = emailPanel.hidden;
                emailPanel.hidden = !willOpen;
                emailToggleBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                if (willOpen) {
                    var emailInput = emailPanel.querySelector('input[type="email"]');
                    if (emailInput && typeof emailInput.focus === 'function') {
                        emailInput.focus();
                    }
                }
            }
            return;
        }

        var shareBtn = event.target.closest('[data-share-invite]');
        if (shareBtn) {
            var shareUrl = shareBtn.getAttribute('data-invite-url') || '';
            if (shareUrl) {
                handleNativeShare(shareUrl, shareBtn);
            }
            return;
        }

        var qrBtn = event.target.closest('[data-open-qr]');
        if (qrBtn) {
            var code = qrBtn.getAttribute('data-invite-code') || '';
            var url = qrBtn.getAttribute('data-invite-url') || '';
            var inviter = qrBtn.getAttribute('data-inviter-name') || '';
            if (code && url) {
                openQrModal(code, url, inviter, qrBtn);
            }
            return;
        }

        if (event.target.closest('[data-qr-close]')) {
            closeQrModal();
            return;
        }

        if (event.target.closest('[data-qr-download]')) {
            handleDownloadPng();
            return;
        }

        if (event.target.closest('[data-qr-share-image]')) {
            handleShareImagePng();
            return;
        }

        // Cerrar al hacer clic fuera de la tarjeta (backdrop del <dialog>)
        if (modal && event.target === modal) {
            closeQrModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && modal && (modal.open || modal.classList.contains('is-open-fallback'))) {
            closeQrModal();
        }
    });

    // Exponer helper puro para pruebas automatizadas sin afectar producción
    window.SMWInvitations = {
        renderQrCard: renderQrCard
    };
})();
