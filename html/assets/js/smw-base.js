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

    // Cuenta atrás visual en botones de reenvío de correo para evitar reintentos continuos
    document.querySelectorAll('[data-cooldown-seconds]').forEach(function (btn) {
        var remaining = parseInt(btn.getAttribute('data-cooldown-seconds') || '0', 10);
        if (!remaining || remaining <= 0) {
            return;
        }
        var baseLabel = btn.getAttribute('data-cooldown-label') || btn.textContent || 'Enviar';
        btn.disabled = true;

        function tick() {
            if (remaining <= 0) {
                btn.disabled = false;
                btn.textContent = baseLabel;
                return;
            }
            btn.textContent = 'Espera ' + remaining + 's antes de volver a enviar';
            remaining -= 1;
            window.setTimeout(tick, 1000);
        }
        tick();
    });

    document.addEventListener('click', function (event) {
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
