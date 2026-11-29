(function () {
    'use strict';

    function closeAllDropdowns(exceptId) {
        document.querySelectorAll('[data-dropdown-toggle]').forEach(function (trigger) {
            var menuId = trigger.getAttribute('data-dropdown-toggle');
            if (exceptId && menuId === exceptId) {
                return;
            }
            var menu = menuId ? document.getElementById(menuId) : null;
            if (menu) {
                menu.hidden = true;
            }
            trigger.setAttribute('aria-expanded', 'false');
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeAllDropdowns(null);
        }
    });

    function formatCooldown(totalSeconds) {
        var safe = Math.max(0, totalSeconds);
        var minutes = Math.floor(safe / 60);
        var seconds = safe % 60;
        var mm = minutes < 10 ? '0' + minutes : String(minutes);
        var ss = seconds < 10 ? '0' + seconds : String(seconds);
        return mm + ':' + ss;
    }

    function setCooldownDisabled(el, isDisabled) {
        if (el.tagName === 'A') {
            if (isDisabled) {
                var currentHref = el.getAttribute('href');
                if (currentHref && !el.getAttribute('data-cooldown-href')) {
                    el.setAttribute('data-cooldown-href', currentHref);
                }
                el.removeAttribute('href');
                el.setAttribute('role', 'link');
                el.setAttribute('aria-disabled', 'true');
                el.setAttribute('tabindex', '-1');
                el.classList.add('is-disabled');
            } else {
                var targetHref = el.getAttribute('data-cooldown-href');
                if (targetHref) {
                    el.setAttribute('href', targetHref);
                }
                el.removeAttribute('role');
                el.removeAttribute('aria-disabled');
                el.removeAttribute('tabindex');
                el.classList.remove('is-disabled');
            }
            return;
        }

        el.disabled = isDisabled;
        if (isDisabled) {
            el.setAttribute('aria-disabled', 'true');
            el.classList.add('is-disabled');
        } else {
            el.removeAttribute('aria-disabled');
            el.classList.remove('is-disabled');
        }
    }

    // Cuenta atrás visual mm:ss en botones/enlaces de reenvío de correo para evitar reintentos continuos
    document.querySelectorAll('[data-cooldown-seconds]').forEach(function (el) {
        var initial = parseInt(el.getAttribute('data-cooldown-seconds') || '0', 10);
        if (!initial || initial <= 0) {
            return;
        }
        var baseLabel = el.getAttribute('data-cooldown-label') || el.textContent || 'Enviar';
        var endTime = Date.now() + (initial * 1000);
        var lastShown = null;
        var timerId = null;

        setCooldownDisabled(el, true);

        function renderRemaining() {
            var remaining = Math.max(0, Math.ceil((endTime - Date.now()) / 1000));
            if (remaining <= 0) {
                if (timerId !== null) {
                    window.clearInterval(timerId);
                    timerId = null;
                }
                el.setAttribute('data-cooldown-seconds', '0');
                setCooldownDisabled(el, false);
                el.textContent = baseLabel;
                return;
            }
            if (remaining !== lastShown) {
                lastShown = remaining;
                el.textContent = 'Volver a enviar en ' + formatCooldown(remaining);
            }
        }

        renderRemaining();
        timerId = window.setInterval(renderRemaining, 250);
    });

    // Protección en cliente contra doble clic accidental durante envíos con latencia SMTP
    document.querySelectorAll('form[data-prevent-double-submit]').forEach(function (form) {
        var submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
        if (submitBtn && !submitBtn.getAttribute('data-original-label')) {
            var initialLabel = submitBtn.getAttribute('data-cooldown-label')
                || (submitBtn.tagName === 'INPUT' ? submitBtn.value : submitBtn.textContent)
                || '';
            submitBtn.setAttribute('data-original-label', initialLabel.trim());
        }

        form.addEventListener('submit', function (event) {
            if (form.getAttribute('data-submitting') === 'true') {
                event.preventDefault();
                return;
            }

            if (submitBtn && (submitBtn.disabled || submitBtn.getAttribute('aria-disabled') === 'true')) {
                event.preventDefault();
                return;
            }

            form.setAttribute('data-submitting', 'true');
            if (submitBtn) {
                var submittingLabel = submitBtn.getAttribute('data-submitting-label') || 'Enviando...';
                submitBtn.disabled = true;
                submitBtn.setAttribute('aria-disabled', 'true');
                submitBtn.setAttribute('aria-busy', 'true');
                submitBtn.classList.add('is-disabled');
                if (submitBtn.tagName === 'INPUT') {
                    submitBtn.value = submittingLabel;
                } else {
                    submitBtn.textContent = submittingLabel;
                }
            }
        });
    });

    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) {
            return;
        }
        document.querySelectorAll('form[data-prevent-double-submit]').forEach(function (form) {
            form.removeAttribute('data-submitting');
            var submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
            if (!submitBtn) {
                return;
            }
            var cooldown = parseInt(submitBtn.getAttribute('data-cooldown-seconds') || '0', 10);
            if (cooldown > 0) {
                return;
            }
            submitBtn.disabled = false;
            submitBtn.removeAttribute('aria-disabled');
            submitBtn.removeAttribute('aria-busy');
            submitBtn.classList.remove('is-disabled');
            var originalLabel = submitBtn.getAttribute('data-original-label');
            if (originalLabel) {
                if (submitBtn.tagName === 'INPUT') {
                    submitBtn.value = originalLabel;
                } else {
                    submitBtn.textContent = originalLabel;
                }
            }
        });
    });

    document.addEventListener('click', function (event) {
        if (event.target.closest('a[aria-disabled="true"]')) {
            event.preventDefault();
            return;
        }

        var dropdownToggle = event.target.closest('[data-dropdown-toggle]');
        if (dropdownToggle) {
            var menuId = dropdownToggle.getAttribute('data-dropdown-toggle');
            var menuEl = menuId ? document.getElementById(menuId) : null;
            if (menuEl) {
                var willOpen = menuEl.hidden;
                closeAllDropdowns(willOpen ? menuId : null);
                menuEl.hidden = !willOpen;
                dropdownToggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            }
            return;
        }

        if (!event.target.closest('.smw-dropdown')) {
            closeAllDropdowns(null);
        }

        var navToggle = event.target.closest('[data-nav-toggle]');
        if (navToggle) {
            var navId = navToggle.getAttribute('data-nav-toggle');
            var navEl = navId ? document.getElementById(navId) : null;
            if (navEl) {
                var isOpen = navEl.classList.toggle('is-open');
                navToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            }
            return;
        }

        var btn = event.target.closest('[data-copy-target]');
        if (!btn) {
            return;
        }
        var targetId = btn.getAttribute('data-copy-target');
        var sourceEl = targetId ? document.getElementById(targetId) : null;
        if (!sourceEl) {
            return;
        }
        var text = (sourceEl.textContent || '').trim();
        if (!text) {
            return;
        }

        var container = btn.parentElement;
        var feedback = container ? container.querySelector('.smw-copy-feedback') : null;

        function showFeedback(msg) {
            if (feedback) {
                feedback.textContent = msg;
                window.setTimeout(function () {
                    feedback.textContent = '';
                }, 2500);
            }
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () {
                showFeedback('¡Copiado!');
            }).catch(function () {
                showFeedback('No se pudo copiar automáticamente.');
            });
        } else {
            var temp = document.createElement('textarea');
            temp.value = text;
            temp.setAttribute('readonly', '');
            temp.style.position = 'absolute';
            temp.style.left = '-9999px';
            document.body.appendChild(temp);
            temp.select();
            try {
                document.execCommand('copy');
                showFeedback('¡Copiado!');
            } catch (e) {
                showFeedback('Selecciona y copia el código manualmente.');
            }
            document.body.removeChild(temp);
        }
    });
})();
