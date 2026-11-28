/* Super Marta World — Motor propio de grafos SVG interactivos para /merengue
 * Sin dependencias externas ni CDNs (100% compatible con CSP script-src 'self').
 * - Grafo 1: Árbol jerárquico dirigido de origen y linaje de invitaciones (linaje / árbol global).
 * - Grafo 2: Red social de amistades con layout de fuerzas determinista, drag de nodos y filtros.
 */
(function () {
    'use strict';

    var SVG_NS = 'http://www.w3.org/2000/svg';

    function createSvgEl(tag, attrs) {
        var el = document.createElementNS(SVG_NS, tag);
        if (attrs) {
            Object.keys(attrs).forEach(function (k) {
                el.setAttribute(k, String(attrs[k]));
            });
        }
        return el;
    }

    function escapeText(str) {
        return String(str == null ? '' : str);
    }

    function truncateLabel(str, maxLen) {
        var s = escapeText(str);
        if (s.length <= maxLen) {
            return s;
        }
        return s.slice(0, maxLen - 1) + '…';
    }

    function statusColor(status) {
        if (status === 'active') {
            return '#16a34a';
        }
        if (status === 'pending_verification') {
            return '#f59e0b';
        }
        if (status === 'suspended') {
            return '#dc2626';
        }
        return '#64748b';
    }

    function statusLabel(status) {
        if (status === 'active') {
            return 'Activo';
        }
        if (status === 'pending_verification') {
            return 'Pendiente verificación';
        }
        if (status === 'suspended') {
            return 'Suspendido';
        }
        return status || 'Desconocido';
    }

    /**
     * Viewport SVG compartido con zoom, pan, fit-to-view, tooltips y pantalla completa.
     */
    function createViewport(cardEl, stageEl, tooltipEl) {
        var svg = createSvgEl('svg', {
            'class': 'adm-graph-svg',
            'role': 'img'
        });
        var defs = createSvgEl('defs');
        var rootGroup = createSvgEl('g');
        var edgesLayer = createSvgEl('g');
        var nodesLayer = createSvgEl('g');
        rootGroup.appendChild(edgesLayer);
        rootGroup.appendChild(nodesLayer);
        svg.appendChild(defs);
        svg.appendChild(rootGroup);
        stageEl.appendChild(svg);

        var state = {
            tx: 0,
            ty: 0,
            scale: 1,
            minScale: 0.22,
            maxScale: 2.8,
            isPanning: false,
            panStartX: 0,
            panStartY: 0,
            originTx: 0,
            originTy: 0,
            bounds: { minX: -200, minY: -150, maxX: 200, maxY: 150 }
        };

        function applyTransform() {
            rootGroup.setAttribute(
                'transform',
                'translate(' + state.tx.toFixed(2) + ',' + state.ty.toFixed(2) + ') scale(' + state.scale.toFixed(4) + ')'
            );
        }

        function setBounds(minX, minY, maxX, maxY) {
            state.bounds = {
                minX: minX,
                minY: minY,
                maxX: maxX,
                maxY: maxY
            };
        }

        function fitToView() {
            var rect = stageEl.getBoundingClientRect();
            var w = rect.width || 700;
            var h = rect.height || 500;
            var bw = Math.max(120, state.bounds.maxX - state.bounds.minX);
            var bh = Math.max(120, state.bounds.maxY - state.bounds.minY);
            var pad = 48;
            var scaleX = (w - pad * 2) / bw;
            var scaleY = (h - pad * 2) / bh;
            var targetScale = Math.min(scaleX, scaleY, 1.15);
            targetScale = Math.max(state.minScale, Math.min(state.maxScale, targetScale));

            var cx = (state.bounds.minX + state.bounds.maxX) / 2;
            var cy = (state.bounds.minY + state.bounds.maxY) / 2;

            state.scale = targetScale;
            state.tx = (w / 2) - (cx * targetScale);
            state.ty = (h / 2) - (cy * targetScale);
            applyTransform();
        }

        function zoomBy(factor, pivotX, pivotY) {
            var rect = stageEl.getBoundingClientRect();
            var px = typeof pivotX === 'number' ? pivotX : (rect.width / 2);
            var py = typeof pivotY === 'number' ? pivotY : (rect.height / 2);

            var nextScale = Math.max(state.minScale, Math.min(state.maxScale, state.scale * factor));
            var ratio = nextScale / state.scale;
            state.tx = px - (px - state.tx) * ratio;
            state.ty = py - (py - state.ty) * ratio;
            state.scale = nextScale;
            applyTransform();
        }

        function screenToGraph(clientX, clientY) {
            var rect = stageEl.getBoundingClientRect();
            return {
                x: (clientX - rect.left - state.tx) / state.scale,
                y: (clientY - rect.top - state.ty) / state.scale
            };
        }

        function showTooltip(clientX, clientY, title, lines) {
            if (!tooltipEl) {
                return;
            }
            tooltipEl.textContent = '';
            var strong = document.createElement('strong');
            strong.textContent = title;
            tooltipEl.appendChild(strong);
            (lines || []).forEach(function (line) {
                var div = document.createElement('div');
                div.textContent = line;
                tooltipEl.appendChild(div);
            });
            tooltipEl.hidden = false;

            var rect = stageEl.getBoundingClientRect();
            var tipRect = tooltipEl.getBoundingClientRect();
            var left = clientX - rect.left + 14;
            var top = clientY - rect.top + 14;
            if (left + tipRect.width > rect.width - 8) {
                left = Math.max(8, clientX - rect.left - tipRect.width - 14);
            }
            if (top + tipRect.height > rect.height - 8) {
                top = Math.max(8, clientY - rect.top - tipRect.height - 14);
            }
            tooltipEl.style.left = left + 'px';
            tooltipEl.style.top = top + 'px';
        }

        function hideTooltip() {
            if (tooltipEl) {
                tooltipEl.hidden = true;
            }
        }

        // Arrastre del lienzo (pan)
        svg.addEventListener('pointerdown', function (e) {
            if (e.button !== 0 && e.pointerType === 'mouse') {
                return;
            }
            if (e.target && e.target.closest && e.target.closest('.adm-svg-node')) {
                return;
            }
            state.isPanning = true;
            state.panStartX = e.clientX;
            state.panStartY = e.clientY;
            state.originTx = state.tx;
            state.originTy = state.ty;
            stageEl.classList.add('is-panning');
            if (svg.setPointerCapture) {
                try { svg.setPointerCapture(e.pointerId); } catch (err) { /* ignore */ }
            }
        });

        svg.addEventListener('pointermove', function (e) {
            if (!state.isPanning) {
                return;
            }
            state.tx = state.originTx + (e.clientX - state.panStartX);
            state.ty = state.originTy + (e.clientY - state.panStartY);
            applyTransform();
        });

        function stopPan() {
            if (!state.isPanning) {
                return;
            }
            state.isPanning = false;
            stageEl.classList.remove('is-panning');
        }

        svg.addEventListener('pointerup', stopPan);
        svg.addEventListener('pointercancel', stopPan);

        // Zoom con rueda del ratón sobre el lienzo
        svg.addEventListener('wheel', function (e) {
            e.preventDefault();
            var rect = stageEl.getBoundingClientRect();
            var factor = e.deltaY < 0 ? 1.12 : 0.89;
            zoomBy(factor, e.clientX - rect.left, e.clientY - rect.top);
        }, { passive: false });

        // Botones de control
        cardEl.querySelectorAll('[data-graph-action]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var act = btn.getAttribute('data-graph-action');
                if (act === 'zoom-in') {
                    zoomBy(1.22);
                } else if (act === 'zoom-out') {
                    zoomBy(0.82);
                } else if (act === 'fit') {
                    fitToView();
                } else if (act === 'fullscreen') {
                    var isFs = cardEl.classList.toggle('is-fullscreen');
                    btn.textContent = isFs ? '✕ Salir' : '⛶ Ampliar';
                    window.setTimeout(fitToView, 60);
                }
            });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && cardEl.classList.contains('is-fullscreen')) {
                cardEl.classList.remove('is-fullscreen');
                var fsBtn = cardEl.querySelector('[data-graph-action="fullscreen"]');
                if (fsBtn) {
                    fsBtn.textContent = '⛶ Ampliar';
                }
                window.setTimeout(fitToView, 60);
            }
        });

        return {
            svg: svg,
            defs: defs,
            edgesLayer: edgesLayer,
            nodesLayer: nodesLayer,
            setBounds: setBounds,
            fitToView: fitToView,
            screenToGraph: screenToGraph,
            showTooltip: showTooltip,
            hideTooltip: hideTooltip,
            clear: function () {
                edgesLayer.textContent = '';
                nodesLayer.textContent = '';
                hideTooltip();
            }
        };
    }

    function addArrowMarker(defs, id, color) {
        var marker = createSvgEl('marker', {
            id: id,
            viewBox: '0 0 10 10',
            refX: '9',
            refY: '5',
            markerWidth: '6.5',
            markerHeight: '6.5',
            orient: 'auto-start-reverse'
        });
        var path = createSvgEl('path', {
            d: 'M 0 1.5 L 10 5 L 0 8.5 z',
            fill: color
        });
        marker.appendChild(path);
        defs.appendChild(marker);
    }

    function renderInspector(inspectorEl, node, extraRows, onRecenter) {
        inspectorEl.textContent = '';

        var heading = document.createElement('h3');
        heading.textContent = 'Jugador seleccionado';
        inspectorEl.appendChild(heading);

        var head = document.createElement('div');
        head.className = 'adm-insp-head';

        var img = document.createElement('img');
        img.src = node.avatar_url || '/assets/images/avatars/avatar-marta.svg';
        img.alt = '';
        img.width = 40;
        img.height = 40;
        img.className = 'adm-avatar';
        head.appendChild(img);

        var titleBox = document.createElement('div');
        var nameStrong = document.createElement('strong');
        nameStrong.textContent = (node.is_root ? '★ ' : '') + escapeText(node.nickname);
        titleBox.appendChild(nameStrong);

        var sub = document.createElement('div');
        sub.className = 'adm-user-sub';
        var code = document.createElement('code');
        code.textContent = escapeText(node.player_id);
        sub.appendChild(code);
        titleBox.appendChild(sub);

        head.appendChild(titleBox);
        inspectorEl.appendChild(head);

        var dl = document.createElement('dl');
        dl.className = 'adm-insp-list';

        var rows = [
            ['Estado', statusLabel(node.account_status)],
            ['Última conexión', escapeText(node.last_seen_relative || '—')],
            ['Fecha conexión', escapeText(node.last_seen_formatted || '—')],
            ['Horas de juego', escapeText(node.playtime_formatted || '0 min')],
            ['Avance global', Number(node.progress_percent || 0).toFixed(1).replace('.', ',') + '%'],
            ['Amistades', String(node.friends_count || 0)]
        ];
        if (typeof node.invited_count === 'number') {
            rows.push(['Jugadores invitados', String(node.invited_count)]);
        }
        (extraRows || []).forEach(function (r) {
            rows.push(r);
        });

        rows.forEach(function (pair) {
            var dt = document.createElement('dt');
            dt.textContent = pair[0];
            var dd = document.createElement('dd');
            dd.textContent = pair[1];
            dl.appendChild(dt);
            dl.appendChild(dd);
        });
        inspectorEl.appendChild(dl);

        var actions = document.createElement('div');
        actions.className = 'adm-insp-actions';

        var openLink = document.createElement('a');
        openLink.href = node.detail_url || ('/merengue/users/' + node.id);
        openLink.className = 'adm-btn adm-btn-primary adm-btn-sm adm-btn-block';
        openLink.textContent = 'Abrir ficha de este usuario';
        actions.appendChild(openLink);

        if (!node.is_focus && typeof onRecenter === 'function') {
            var recenterBtn = document.createElement('button');
            recenterBtn.type = 'button';
            recenterBtn.className = 'adm-btn adm-btn-ghost adm-btn-sm adm-btn-block';
            recenterBtn.textContent = 'Centrar grafo en este usuario';
            recenterBtn.addEventListener('click', function () {
                onRecenter(node.id);
            });
            actions.appendChild(recenterBtn);
        }

        inspectorEl.appendChild(actions);
    }

    // =========================================================================
    // GRAFO 1: ÁRBOL JERÁRQUICO DE INVITACIONES
    // =========================================================================
    function initInvitationGraph(cardEl) {
        var stageEl = cardEl.querySelector('[data-graph-stage]');
        var statusEl = cardEl.querySelector('[data-graph-status]');
        var tooltipEl = cardEl.querySelector('[data-graph-tooltip]');
        var inspectorEl = cardEl.querySelector('[data-graph-inspector]');
        var breadcrumbEl = cardEl.querySelector('[data-graph-breadcrumb]');
        var initialUserId = parseInt(cardEl.getAttribute('data-user-id') || '0', 10);

        var viewport = createViewport(cardEl, stageEl, tooltipEl);
        addArrowMarker(viewport.defs, 'adm-arrow-default', '#94a3b8');
        addArrowMarker(viewport.defs, 'adm-arrow-origin', '#d97706');
        addArrowMarker(viewport.defs, 'adm-arrow-desc', '#0d9488');

        var currentFocusId = initialUserId;
        var currentMode = 'lineage';
        var loadedOnce = false;
        var selectedNodeId = null;

        function setStatus(msg) {
            if (!statusEl) {
                return;
            }
            if (!msg) {
                statusEl.hidden = true;
                statusEl.textContent = '';
            } else {
                statusEl.hidden = false;
                statusEl.textContent = msg;
            }
        }

        function updateBreadcrumb(breadcrumb) {
            if (!breadcrumbEl || !Array.isArray(breadcrumb)) {
                return;
            }
            breadcrumbEl.textContent = '';
            var label = document.createElement('span');
            label.className = 'adm-breadcrumb-label';
            label.textContent = 'Origen:';
            breadcrumbEl.appendChild(label);

            if (breadcrumb.length === 0) {
                var empty = document.createElement('span');
                empty.className = 'adm-muted';
                empty.textContent = 'Sin datos de origen';
                breadcrumbEl.appendChild(empty);
                return;
            }

            breadcrumb.forEach(function (step, idx) {
                if (idx > 0) {
                    var sep = document.createElement('span');
                    sep.className = 'adm-breadcrumb-sep';
                    sep.setAttribute('aria-hidden', 'true');
                    sep.textContent = '→';
                    breadcrumbEl.appendChild(sep);
                }
                var a = document.createElement('a');
                a.href = step.detail_url || ('/merengue/users/' + step.id);
                a.className = 'adm-breadcrumb-item' +
                    (step.is_focus ? ' is-focus' : '') +
                    (step.is_root ? ' is-root' : '');

                var strong = document.createElement('strong');
                strong.textContent = (step.is_root ? '★ ' : '') + escapeText(step.nickname);
                a.appendChild(strong);

                if (step.is_root) {
                    var rootTag = document.createElement('span');
                    rootTag.textContent = '(Raíz)';
                    a.appendChild(rootTag);
                } else if (step.code_display) {
                    var codeEl = document.createElement('code');
                    codeEl.textContent = escapeText(step.code_display);
                    a.appendChild(codeEl);
                }

                breadcrumbEl.appendChild(a);
            });
        }

        function layoutHierarchy(nodes, edges) {
            var NODE_W = 176;
            var NODE_H = 74;
            var H_GAP = 28;
            var V_GAP = 76;

            var nodeMap = Object.create(null);
            var childrenMap = Object.create(null);
            var inDegree = Object.create(null);

            nodes.forEach(function (n) {
                nodeMap[n.id] = n;
                childrenMap[n.id] = [];
                inDegree[n.id] = 0;
            });

            edges.forEach(function (edge) {
                if (nodeMap[edge.from] && nodeMap[edge.to] && edge.from !== edge.to) {
                    childrenMap[edge.from].push(edge.to);
                    inDegree[edge.to] = (inDegree[edge.to] || 0) + 1;
                }
            });

            // Ordenar hijos para que el camino de origen aparezca primero y el orden sea determinista
            Object.keys(childrenMap).forEach(function (pid) {
                childrenMap[pid].sort(function (a, b) {
                    var na = nodeMap[a];
                    var nb = nodeMap[b];
                    if (na.is_origin_path !== nb.is_origin_path) {
                        return na.is_origin_path ? -1 : 1;
                    }
                    return a - b;
                });
            });

            var roots = [];
            nodes.forEach(function (n) {
                if ((inDegree[n.id] || 0) === 0) {
                    roots.push(n.id);
                }
            });
            // Guarda defensiva por si un ciclo dejara nodos sin raíz
            if (roots.length === 0 && nodes.length > 0) {
                roots.push(nodes[0].id);
            }
            roots.sort(function (a, b) {
                var na = nodeMap[a];
                var nb = nodeMap[b];
                if (na.is_origin_path !== nb.is_origin_path) {
                    return na.is_origin_path ? -1 : 1;
                }
                return a - b;
            });

            var subtreeWidth = Object.create(null);
            var measured = Object.create(null);

            function measure(id, guard) {
                if (measured[id]) {
                    return subtreeWidth[id];
                }
                if (guard[id]) {
                    return NODE_W;
                }
                guard[id] = true;
                var kids = (childrenMap[id] || []).filter(function (cid) { return !guard[cid]; });
                if (kids.length === 0) {
                    subtreeWidth[id] = NODE_W;
                } else {
                    var total = 0;
                    kids.forEach(function (cid, i) {
                        total += measure(cid, guard);
                        if (i > 0) {
                            total += H_GAP;
                        }
                    });
                    subtreeWidth[id] = Math.max(NODE_W, total);
                }
                measured[id] = true;
                return subtreeWidth[id];
            }

            var positions = Object.create(null);
            var placed = Object.create(null);

            function place(id, leftX, level) {
                if (placed[id]) {
                    return;
                }
                placed[id] = true;
                var w = subtreeWidth[id] || NODE_W;
                var cx = leftX + (w / 2);
                var cy = level * (NODE_H + V_GAP) + (NODE_H / 2);
                positions[id] = { x: cx, y: cy, w: NODE_W, h: NODE_H };

                var kids = (childrenMap[id] || []).filter(function (cid) { return !placed[cid]; });
                if (kids.length === 0) {
                    return;
                }
                var kidsTotal = 0;
                kids.forEach(function (cid, i) {
                    kidsTotal += (subtreeWidth[cid] || NODE_W);
                    if (i > 0) {
                        kidsTotal += H_GAP;
                    }
                });
                var cursorX = cx - (kidsTotal / 2);
                kids.forEach(function (cid) {
                    var kw = subtreeWidth[cid] || NODE_W;
                    place(cid, cursorX, level + 1);
                    cursorX += kw + H_GAP;
                });
            }

            var treeOffsetX = 0;
            roots.forEach(function (rid) {
                var w = measure(rid, Object.create(null));
                place(rid, treeOffsetX, 0);
                treeOffsetX += w + (H_GAP * 2.5);
            });

            // Cualquier nodo no colocado (ej. componente desconectado cíclico)
            nodes.forEach(function (n) {
                if (!placed[n.id]) {
                    var w = measure(n.id, Object.create(null));
                    place(n.id, treeOffsetX, 0);
                    treeOffsetX += w + H_GAP;
                }
            });

            return {
                positions: positions,
                nodeWidth: NODE_W,
                nodeHeight: NODE_H
            };
        }

        function renderGraph(data) {
            viewport.clear();
            updateBreadcrumb(data.breadcrumb || []);

            var nodes = data.nodes || [];
            var edges = data.edges || [];
            if (nodes.length === 0) {
                setStatus('No hay nodos disponibles en el grafo de invitaciones.');
                return;
            }
            setStatus('');

            var layout = layoutHierarchy(nodes, edges);
            var posMap = layout.positions;
            var nw = layout.nodeWidth;
            var nh = layout.nodeHeight;

            var minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
            var nodeMap = Object.create(null);

            nodes.forEach(function (n) {
                nodeMap[n.id] = n;
                var p = posMap[n.id];
                if (!p) {
                    return;
                }
                minX = Math.min(minX, p.x - nw / 2);
                maxX = Math.max(maxX, p.x + nw / 2);
                minY = Math.min(minY, p.y - nh / 2);
                maxY = Math.max(maxY, p.y + nh / 2);
            });

            // Dibujar aristas dirigidas (curvas Bezier verticales suaves)
            edges.forEach(function (edge) {
                var fromPos = posMap[edge.from];
                var toPos = posMap[edge.to];
                if (!fromPos || !toPos) {
                    return;
                }
                var x1 = fromPos.x;
                var y1 = fromPos.y + (nh / 2);
                var x2 = toPos.x;
                var y2 = toPos.y - (nh / 2) - 4;
                var midY = (y1 + y2) / 2;
                var pathD = 'M ' + x1 + ' ' + y1 + ' C ' + x1 + ' ' + midY + ', ' + x2 + ' ' + midY + ', ' + x2 + ' ' + y2;

                var isOrigin = !!edge.is_origin_path;
                var toNode = nodeMap[edge.to];
                var isDesc = toNode && toNode.is_descendant;

                var strokeColor = isOrigin ? '#d97706' : (isDesc ? '#0d9488' : '#94a3b8');
                var markerId = isOrigin ? 'url(#adm-arrow-origin)' : (isDesc ? 'url(#adm-arrow-desc)' : 'url(#adm-arrow-default)');

                var path = createSvgEl('path', {
                    d: pathD,
                    fill: 'none',
                    stroke: strokeColor,
                    'stroke-width': isOrigin ? '3.2' : '2',
                    'marker-end': markerId
                });
                viewport.edgesLayer.appendChild(path);

                var hit = createSvgEl('path', {
                    d: pathD,
                    'class': 'adm-svg-edge-hit'
                });
                var fromName = nodeMap[edge.from] ? nodeMap[edge.from].nickname : ('#' + edge.from);
                var toName = nodeMap[edge.to] ? nodeMap[edge.to].nickname : ('#' + edge.to);

                hit.addEventListener('pointermove', function (ev) {
                    var lines = [];
                    lines.push(edge.code_display ? ('Código: ' + edge.code_display) : 'Invitación registrada');
                    if (edge.used_at_formatted && edge.used_at_formatted !== '—') {
                        lines.push('Usado: ' + edge.used_at_formatted);
                    }
                    if (isOrigin) {
                        lines.push('★ Parte de la cadena de origen');
                    }
                    viewport.showTooltip(ev.clientX, ev.clientY, fromName + ' → ' + toName, lines);
                });
                hit.addEventListener('pointerleave', viewport.hideTooltip);
                viewport.edgesLayer.appendChild(hit);

                // Etiqueta compacta del código en el camino de origen
                if (edge.code_display && (isOrigin || nodes.length <= 16)) {
                    var lx = (x1 + x2) / 2;
                    var ly = midY;
                    var pill = createSvgEl('rect', {
                        x: lx - 48,
                        y: ly - 10,
                        width: 96,
                        height: 18,
                        rx: 9,
                        fill: isOrigin ? '#fffbeb' : '#ffffff',
                        stroke: isOrigin ? '#f59e0b' : '#cbd5e1',
                        'stroke-width': '1'
                    });
                    var txt = createSvgEl('text', {
                        x: lx,
                        y: ly + 2.5,
                        'text-anchor': 'middle',
                        'font-size': '9.5',
                        'font-family': 'ui-monospace, monospace',
                        'font-weight': isOrigin ? '700' : '600',
                        fill: isOrigin ? '#92400e' : '#475569'
                    });
                    txt.textContent = truncateLabel(edge.code_display, 14);
                    viewport.edgesLayer.appendChild(pill);
                    viewport.edgesLayer.appendChild(txt);
                }
            });

            // Dibujar nodos
            var nodeElements = Object.create(null);

            function selectNode(node) {
                selectedNodeId = node.id;
                Object.keys(nodeElements).forEach(function (k) {
                    nodeElements[k].classList.toggle('is-selected', Number(k) === node.id);
                });
                var extra = [];
                if (node.is_root) {
                    extra.push(['Origen', '★ Cuenta raíz fundadora']);
                } else if (node.code_used) {
                    extra.push(['Código usado', node.code_used]);
                }
                if (node.used_at_formatted && node.used_at_formatted !== '—') {
                    extra.push(['Fecha invitación', node.used_at_formatted]);
                }
                renderInspector(inspectorEl, node, extra, function (nextUserId) {
                    currentFocusId = nextUserId;
                    loadData();
                });
            }

            nodes.forEach(function (node) {
                var p = posMap[node.id];
                if (!p) {
                    return;
                }
                var g = createSvgEl('g', {
                    'class': 'adm-svg-node',
                    transform: 'translate(' + (p.x - nw / 2) + ',' + (p.y - nh / 2) + ')'
                });
                nodeElements[node.id] = g;

                var fill = '#ffffff';
                var stroke = '#cbd5e1';
                var strokeW = 1.6;
                if (node.is_focus) {
                    fill = '#eef2ff';
                    stroke = '#4f46e5';
                    strokeW = 3;
                } else if (node.is_root) {
                    fill = '#fffbeb';
                    stroke = '#d97706';
                    strokeW = 2.6;
                } else if (node.is_origin_path) {
                    fill = '#fffbeb';
                    stroke = '#f59e0b';
                    strokeW = 2.4;
                } else if (node.is_descendant) {
                    fill = '#f0fdfa';
                    stroke = '#0d9488';
                    strokeW = 1.9;
                }

                if (node.is_focus) {
                    g.appendChild(createSvgEl('rect', {
                        x: -4,
                        y: -4,
                        width: nw + 8,
                        height: nh + 8,
                        rx: 14,
                        fill: 'none',
                        stroke: '#818cf8',
                        'stroke-width': '2',
                        'stroke-opacity': '0.55'
                    }));
                }

                g.appendChild(createSvgEl('rect', {
                    'class': 'adm-node-card',
                    x: 0,
                    y: 0,
                    width: nw,
                    height: nh,
                    rx: 11,
                    fill: fill,
                    stroke: stroke,
                    'stroke-width': strokeW
                }));

                // Punto de estado de cuenta
                g.appendChild(createSvgEl('circle', {
                    cx: nw - 13,
                    cy: 13,
                    r: 4.5,
                    fill: statusColor(node.account_status)
                }));

                // Etiqueta principal (nickname + corona si raíz)
                var title = createSvgEl('text', {
                    x: 12,
                    y: 24,
                    'font-size': '13',
                    'font-weight': '700',
                    fill: '#0f172a'
                });
                title.textContent = truncateLabel((node.is_root ? '★ ' : '') + node.nickname, 18);
                g.appendChild(title);

                // Player ID
                var sub = createSvgEl('text', {
                    x: 12,
                    y: 41,
                    'font-size': '10.5',
                    'font-family': 'ui-monospace, monospace',
                    fill: '#475569'
                });
                sub.textContent = escapeText(node.player_id) + (node.is_root ? ' · RAÍZ' : '');
                g.appendChild(sub);

                // Métrica compacta: tiempo y progreso
                var meta = createSvgEl('text', {
                    x: 12,
                    y: 60,
                    'font-size': '10.5',
                    fill: '#64748b'
                });
                meta.textContent = '⏱ ' + escapeText(node.playtime_formatted) + ' · ' + Math.round(node.progress_percent || 0) + '% · +' + (node.invited_count || 0) + ' inv.';
                g.appendChild(meta);

                g.addEventListener('pointermove', function (ev) {
                    viewport.showTooltip(ev.clientX, ev.clientY, (node.is_root ? '★ ' : '') + node.nickname + ' (' + node.player_id + ')', [
                        'Estado: ' + statusLabel(node.account_status),
                        'Última conexión: ' + node.last_seen_relative,
                        'Juego: ' + node.playtime_formatted + ' · Avance: ' + Math.round(node.progress_percent || 0) + '%',
                        'Invitados directos: ' + (node.invited_count || 0)
                    ]);
                });
                g.addEventListener('pointerleave', viewport.hideTooltip);
                g.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    selectNode(node);
                });

                viewport.nodesLayer.appendChild(g);
            });

            viewport.setBounds(minX, minY, maxX, maxY);
            viewport.fitToView();

            var focusNode = nodeMap[data.focus_user_id] || nodes[0];
            if (focusNode) {
                selectNode(focusNode);
            }
        }

        function loadData() {
            loadedOnce = true;
            setStatus('Cargando grafo de invitaciones…');
            var url = '/merengue/api/users/' + currentFocusId + '/invitation-graph?mode=' + encodeURIComponent(currentMode);

            fetch(url, { credentials: 'same-origin' })
                .then(function (resp) {
                    return resp.json().then(function (json) {
                        return { ok: resp.ok, json: json };
                    });
                })
                .then(function (res) {
                    if (!res.ok || !res.json || !res.json.success) {
                        var msg = (res.json && res.json.error && res.json.error.message)
                            ? res.json.error.message
                            : 'No se pudo cargar el grafo de invitaciones.';
                        setStatus(msg);
                        return;
                    }
                    renderGraph(res.json.data || {});
                })
                .catch(function () {
                    setStatus('Error de red al cargar el grafo de invitaciones.');
                });
        }

        cardEl.querySelectorAll('[data-graph-mode]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var mode = btn.getAttribute('data-graph-mode');
                if (!mode || mode === currentMode) {
                    return;
                }
                currentMode = mode;
                cardEl.querySelectorAll('[data-graph-mode]').forEach(function (b) {
                    b.classList.toggle('is-active', b === btn);
                });
                loadData();
            });
        });

        document.addEventListener('smw:admin-tab-shown', function (ev) {
            if (ev.detail && ev.detail.tabId === 'tab-invitations') {
                if (!loadedOnce) {
                    loadData();
                } else {
                    window.setTimeout(viewport.fitToView, 40);
                }
            }
        });

        // Si la pestaña ya está visible al cargar la página (por hash directo)
        var parentPanel = cardEl.closest('[data-tab-panel]');
        if (parentPanel && !parentPanel.hidden) {
            loadData();
        }
    }

    // =========================================================================
    // GRAFO 2: RED SOCIAL DE AMISTADES (FORCE-DIRECTED DETERMINISTA + DRAG)
    // =========================================================================
    function initFriendshipGraph(cardEl) {
        var stageEl = cardEl.querySelector('[data-graph-stage]');
        var statusEl = cardEl.querySelector('[data-graph-status]');
        var tooltipEl = cardEl.querySelector('[data-graph-tooltip]');
        var inspectorEl = cardEl.querySelector('[data-graph-inspector]');
        var statsEl = cardEl.querySelector('[data-graph-stats]');
        var initialUserId = parseInt(cardEl.getAttribute('data-user-id') || '0', 10);

        var viewport = createViewport(cardEl, stageEl, tooltipEl);
        addArrowMarker(viewport.defs, 'adm-arrow-pending', '#d97706');
        addArrowMarker(viewport.defs, 'adm-arrow-block', '#dc2626');

        var currentFocusId = initialUserId;
        var currentDepth = '1';
        var includePending = false;
        var includeBlocks = false;
        var loadedOnce = false;

        function setStatus(msg, showFullNetworkAction) {
            if (!statusEl) {
                return;
            }
            if (!msg) {
                statusEl.hidden = true;
                statusEl.textContent = '';
                return;
            }
            statusEl.hidden = false;
            statusEl.textContent = '';
            var p = document.createElement('p');
            p.style.margin = '0';
            p.textContent = msg;
            statusEl.appendChild(p);

            if (showFullNetworkAction) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'adm-btn adm-btn-primary adm-btn-sm';
                btn.textContent = 'Ver red completa de la plataforma';
                btn.addEventListener('click', function () {
                    currentDepth = 'all';
                    cardEl.querySelectorAll('[data-graph-depth]').forEach(function (b) {
                        b.classList.toggle('is-active', b.getAttribute('data-graph-depth') === 'all');
                    });
                    loadData();
                });
                statusEl.appendChild(btn);
            }
        }

        function nodeRadius(node) {
            if (node.is_focus) {
                return 31;
            }
            var base = 20 + Math.min(12, Math.sqrt(node.friends_count || 0) * 3.4);
            return Math.round(base);
        }

        /**
         * Layout de fuerzas determinista con colocación inicial por anillos concéntricos
         * para evitar saltos caóticos y mantener siempre al usuario focal en el centro.
         */
        function computeDeterministicForceLayout(nodes, edges, focusId) {
            var pos = Object.create(null);
            var hop1 = [];
            var hop2 = [];
            var others = [];

            nodes.forEach(function (n) {
                if (n.id === focusId) {
                    pos[n.id] = { x: 0, y: 0, vx: 0, vy: 0, fixed: true };
                } else if (n.hop_distance === 1) {
                    hop1.push(n);
                } else if (n.hop_distance === 2) {
                    hop2.push(n);
                } else {
                    others.push(n);
                }
            });

            function placeRing(list, radius, phaseOffset) {
                var len = list.length;
                if (len === 0) {
                    return;
                }
                list.forEach(function (n, idx) {
                    var angle = phaseOffset + (2 * Math.PI * idx) / len;
                    pos[n.id] = {
                        x: Math.cos(angle) * radius,
                        y: Math.sin(angle) * radius,
                        vx: 0,
                        vy: 0,
                        fixed: false
                    };
                });
            }

            placeRing(hop1, Math.max(145, hop1.length * 24), -Math.PI / 2);
            placeRing(hop2, Math.max(270, hop2.length * 22), -Math.PI / 3);
            placeRing(others, Math.max(380, others.length * 20), 0);

            var nCount = nodes.length;
            if (nCount <= 2) {
                return pos;
            }

            var iterations = Math.min(200, Math.max(90, 220 - nCount));
            var kRepulse = 15500;
            var springLen = 155;
            var kSpring = 0.045;
            var kGravity = 0.012;
            var maxStep = 28;

            for (var it = 0; it < iterations; it++) {
                var cooling = 1 - (it / iterations) * 0.72;

                for (var i = 0; i < nCount; i++) {
                    var pA = pos[nodes[i].id];
                    pA.vx = 0;
                    pA.vy = 0;
                }

                // Repulsión por pares
                for (var a = 0; a < nCount; a++) {
                    var idA = nodes[a].id;
                    var pa = pos[idA];
                    for (var b = a + 1; b < nCount; b++) {
                        var idB = nodes[b].id;
                        var pb = pos[idB];
                        var dx = pa.x - pb.x;
                        var dy = pa.y - pb.y;
                        var distSq = dx * dx + dy * dy;
                        if (distSq < 1) {
                            dx = 0.7 * ((a % 2 === 0) ? 1 : -1);
                            dy = 0.7 * ((b % 2 === 0) ? 1 : -1);
                            distSq = dx * dx + dy * dy;
                        }
                        var dist = Math.sqrt(distSq);
                        var force = kRepulse / distSq;
                        var fx = (dx / dist) * force;
                        var fy = (dy / dist) * force;
                        pa.vx += fx;
                        pa.vy += fy;
                        pb.vx -= fx;
                        pb.vy -= fy;
                    }
                }

                // Atracción en aristas
                for (var eIdx = 0; eIdx < edges.length; eIdx++) {
                    var edge = edges[eIdx];
                    var ps = pos[edge.source];
                    var pt = pos[edge.target];
                    if (!ps || !pt) {
                        continue;
                    }
                    var edx = pt.x - ps.x;
                    var edy = pt.y - ps.y;
                    var edist = Math.sqrt(edx * edx + edy * edy) || 1;
                    var targetLen = edge.touches_focus ? 150 : springLen;
                    var disp = (edist - targetLen) * kSpring;
                    var efx = (edx / edist) * disp;
                    var efy = (edy / edist) * disp;
                    ps.vx += efx;
                    ps.vy += efy;
                    pt.vx -= efx;
                    pt.vy -= efy;
                }

                // Gravedad suave hacia el centro + integración acotada
                for (var j = 0; j < nCount; j++) {
                    var node = nodes[j];
                    var pj = pos[node.id];
                    if (pj.fixed) {
                        continue;
                    }
                    pj.vx -= pj.x * kGravity;
                    pj.vy -= pj.y * kGravity;

                    var speed = Math.sqrt(pj.vx * pj.vx + pj.vy * pj.vy) || 1;
                    var step = Math.min(maxStep * cooling, speed);
                    pj.x += (pj.vx / speed) * step;
                    pj.y += (pj.vy / speed) * step;
                }
            }

            return pos;
        }

        function renderGraph(data) {
            viewport.clear();
            var nodes = data.nodes || [];
            var edges = data.edges || [];
            var stats = data.stats || {};

            if (statsEl) {
                var parts = [
                    (stats.direct_friends || 0) + ' amigos directos',
                    (stats.friendships_shown || 0) + ' amistades visibles'
                ];
                if (stats.mutual_links_among_friends > 0) {
                    parts.push(stats.mutual_links_among_friends + ' vínculos entre amigos');
                }
                if (stats.pending_shown > 0) {
                    parts.push(stats.pending_shown + ' pendientes');
                }
                if (stats.blocks_shown > 0) {
                    parts.push(stats.blocks_shown + ' bloqueos');
                }
                statsEl.textContent = parts.join(' · ');
            }

            if (nodes.length <= 1 && edges.length === 0) {
                var focusOnly = nodes[0];
                if (focusOnly) {
                    renderInspector(inspectorEl, focusOnly, [['Amistades', 'Sin amistades registradas todavía']], null);
                }
                setStatus(
                    'Este jugador todavía no tiene amistades registradas en el alcance seleccionado.',
                    currentDepth !== 'all'
                );
                return;
            }
            setStatus('');

            var posMap = computeDeterministicForceLayout(nodes, edges, data.focus_user_id);
            var nodeMap = Object.create(null);
            var radiusMap = Object.create(null);
            nodes.forEach(function (n) {
                nodeMap[n.id] = n;
                radiusMap[n.id] = nodeRadius(n);
            });

            var edgeDrawings = [];

            function updateEdgeGeometry(item) {
                var ps = posMap[item.edge.source];
                var pt = posMap[item.edge.target];
                if (!ps || !pt) {
                    return;
                }
                var dx = pt.x - ps.x;
                var dy = pt.y - ps.y;
                var dist = Math.sqrt(dx * dx + dy * dy) || 1;
                var rStart = (radiusMap[item.edge.source] || 22) + 2;
                var rEnd = (radiusMap[item.edge.target] || 22) + (item.edge.directed ? 7 : 2);
                var ux = dx / dist;
                var uy = dy / dist;

                var x1 = ps.x + ux * rStart;
                var y1 = ps.y + uy * rStart;
                var x2 = pt.x - ux * rEnd;
                var y2 = pt.y - uy * rEnd;

                item.line.setAttribute('x1', x1.toFixed(1));
                item.line.setAttribute('y1', y1.toFixed(1));
                item.line.setAttribute('x2', x2.toFixed(1));
                item.line.setAttribute('y2', y2.toFixed(1));
                item.hit.setAttribute('x1', x1.toFixed(1));
                item.hit.setAttribute('y1', y1.toFixed(1));
                item.hit.setAttribute('x2', x2.toFixed(1));
                item.hit.setAttribute('y2', y2.toFixed(1));
            }

            // Dibujar aristas
            edges.forEach(function (edge) {
                var stroke = '#64748b';
                var strokeW = edge.in_ego_network ? 2.4 : 1.5;
                var dash = '';
                var markerEnd = '';
                var opacity = edge.in_ego_network ? '0.92' : '0.45';

                if (edge.type === 'friendship') {
                    if (edge.also_invitation_linked) {
                        stroke = '#d97706';
                        strokeW = edge.in_ego_network ? 3.2 : 2.2;
                    } else if (edge.touches_focus) {
                        stroke = '#4f46e5';
                    }
                } else if (edge.type === 'pending_request') {
                    stroke = '#d97706';
                    dash = '6 4';
                    markerEnd = 'url(#adm-arrow-pending)';
                    opacity = '0.92';
                } else if (edge.type === 'block') {
                    stroke = '#dc2626';
                    dash = '5 4';
                    strokeW = 2.6;
                    markerEnd = 'url(#adm-arrow-block)';
                    opacity = '0.95';
                }

                var attrs = {
                    stroke: stroke,
                    'stroke-width': strokeW,
                    'stroke-opacity': opacity
                };
                if (dash) {
                    attrs['stroke-dasharray'] = dash;
                }
                if (markerEnd) {
                    attrs['marker-end'] = markerEnd;
                }

                var line = createSvgEl('line', attrs);
                var hit = createSvgEl('line', { 'class': 'adm-svg-edge-hit' });

                var srcName = nodeMap[edge.source] ? nodeMap[edge.source].nickname : ('#' + edge.source);
                var tgtName = nodeMap[edge.target] ? nodeMap[edge.target].nickname : ('#' + edge.target);
                var connector = edge.directed ? ' → ' : ' ↔ ';

                hit.addEventListener('pointermove', function (ev) {
                    var lines = [edge.label || 'Relación'];
                    if (edge.created_at_formatted && edge.created_at_formatted !== '—') {
                        lines.push('Desde: ' + edge.created_at_formatted);
                    }
                    viewport.showTooltip(ev.clientX, ev.clientY, srcName + connector + tgtName, lines);
                });
                hit.addEventListener('pointerleave', viewport.hideTooltip);

                viewport.edgesLayer.appendChild(line);
                viewport.edgesLayer.appendChild(hit);

                var item = { edge: edge, line: line, hit: hit };
                updateEdgeGeometry(item);
                edgeDrawings.push(item);
            });

            // Dibujar nodos + permitir arrastrar nodos manualmente
            var nodeElements = Object.create(null);

            function selectNode(node) {
                Object.keys(nodeElements).forEach(function (k) {
                    nodeElements[k].classList.toggle('is-selected', Number(k) === node.id);
                });
                var extra = [];
                if (node.is_focus) {
                    extra.push(['Posición en grafo', 'Usuario foco (centro)']);
                } else if (node.hop_distance === 1) {
                    extra.push(['Distancia', 'Amigo directo (1 salto)']);
                } else if (node.hop_distance === 2) {
                    extra.push(['Distancia', 'Amigo de amigo (2 saltos)']);
                } else {
                    extra.push(['Distancia', 'Fuera del entorno inmediato']);
                }
                renderInspector(inspectorEl, node, extra, function (nextUserId) {
                    currentFocusId = nextUserId;
                    loadData();
                });
            }

            var minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;

            nodes.forEach(function (node) {
                var p = posMap[node.id];
                if (!p) {
                    return;
                }
                var r = radiusMap[node.id];
                minX = Math.min(minX, p.x - r - 45);
                maxX = Math.max(maxX, p.x + r + 45);
                minY = Math.min(minY, p.y - r - 30);
                maxY = Math.max(maxY, p.y + r + 42);

                var g = createSvgEl('g', {
                    'class': 'adm-svg-node',
                    transform: 'translate(' + p.x.toFixed(1) + ',' + p.y.toFixed(1) + ')'
                });
                nodeElements[node.id] = g;

                var fill = '#f1f5f9';
                var stroke = '#94a3b8';
                var strokeW = 2;
                if (node.is_focus) {
                    fill = '#4f46e5';
                    stroke = '#312e81';
                    strokeW = 3;
                } else if (node.hop_distance === 1) {
                    fill = '#e0f2fe';
                    stroke = '#0284c7';
                    strokeW = 2.4;
                } else if (node.hop_distance === 2) {
                    fill = '#f8fafc';
                    stroke = '#64748b';
                }

                if (node.is_focus) {
                    g.appendChild(createSvgEl('circle', {
                        cx: 0,
                        cy: 0,
                        r: r + 7,
                        fill: 'none',
                        stroke: '#818cf8',
                        'stroke-width': '2.5',
                        'stroke-opacity': '0.55'
                    }));
                }

                g.appendChild(createSvgEl('circle', {
                    'class': 'adm-node-circle',
                    cx: 0,
                    cy: 0,
                    r: r,
                    fill: fill,
                    stroke: stroke,
                    'stroke-width': strokeW
                }));

                // Iniciales o conteo dentro del nodo
                var initials = escapeText(node.nickname).trim().slice(0, 2).toUpperCase();
                var inText = createSvgEl('text', {
                    x: 0,
                    y: 4,
                    'text-anchor': 'middle',
                    'font-size': node.is_focus ? '13' : '11',
                    'font-weight': '800',
                    fill: node.is_focus ? '#ffffff' : '#0f172a'
                });
                inText.textContent = initials;
                g.appendChild(inText);

                // Punto de estado
                g.appendChild(createSvgEl('circle', {
                    cx: Math.round(r * 0.72),
                    cy: -Math.round(r * 0.72),
                    r: 4.5,
                    fill: statusColor(node.account_status),
                    stroke: '#ffffff',
                    'stroke-width': '1.5'
                }));

                // Etiqueta debajo del círculo
                var label = createSvgEl('text', {
                    x: 0,
                    y: r + 15,
                    'text-anchor': 'middle',
                    'font-size': '11.5',
                    'font-weight': node.is_focus ? '700' : '600',
                    fill: '#0f172a'
                });
                label.textContent = truncateLabel(node.nickname, 16);
                g.appendChild(label);

                var subLabel = createSvgEl('text', {
                    x: 0,
                    y: r + 27,
                    'text-anchor': 'middle',
                    'font-size': '9.5',
                    fill: '#64748b'
                });
                subLabel.textContent = (node.friends_count || 0) + ' amig. · ' + escapeText(node.playtime_formatted);
                g.appendChild(subLabel);

                // Arrastre manual del nodo
                var dragging = false;
                var moved = false;

                g.addEventListener('pointerdown', function (ev) {
                    if (ev.button !== 0 && ev.pointerType === 'mouse') {
                        return;
                    }
                    ev.stopPropagation();
                    dragging = true;
                    moved = false;
                    if (g.setPointerCapture) {
                        try { g.setPointerCapture(ev.pointerId); } catch (err) { /* ignore */ }
                    }
                });

                g.addEventListener('pointermove', function (ev) {
                    if (dragging) {
                        moved = true;
                        viewport.hideTooltip();
                        var gp = viewport.screenToGraph(ev.clientX, ev.clientY);
                        p.x = gp.x;
                        p.y = gp.y;
                        g.setAttribute('transform', 'translate(' + p.x.toFixed(1) + ',' + p.y.toFixed(1) + ')');
                        edgeDrawings.forEach(function (item) {
                            if (item.edge.source === node.id || item.edge.target === node.id) {
                                updateEdgeGeometry(item);
                            }
                        });
                        return;
                    }
                    viewport.showTooltip(ev.clientX, ev.clientY, node.nickname + ' (' + node.player_id + ')', [
                        'Amigos: ' + (node.friends_count || 0),
                        'Última conexión: ' + node.last_seen_relative,
                        'Juego: ' + node.playtime_formatted + ' · Avance: ' + Math.round(node.progress_percent || 0) + '%'
                    ]);
                });

                g.addEventListener('pointerup', function (ev) {
                    if (!dragging) {
                        return;
                    }
                    dragging = false;
                    if (!moved) {
                        selectNode(node);
                    }
                });

                g.addEventListener('pointercancel', function () {
                    dragging = false;
                });

                g.addEventListener('pointerleave', viewport.hideTooltip);

                viewport.nodesLayer.appendChild(g);
            });

            viewport.setBounds(minX, minY, maxX, maxY);
            viewport.fitToView();

            var focusNode = nodeMap[data.focus_user_id] || nodes[0];
            if (focusNode) {
                selectNode(focusNode);
            }
        }

        function loadData() {
            loadedOnce = true;
            setStatus('Cargando red de amistades…');
            var url = '/merengue/api/users/' + currentFocusId + '/friendship-graph' +
                '?depth=' + encodeURIComponent(currentDepth) +
                '&include_pending=' + (includePending ? '1' : '0') +
                '&include_blocks=' + (includeBlocks ? '1' : '0');

            fetch(url, { credentials: 'same-origin' })
                .then(function (resp) {
                    return resp.json().then(function (json) {
                        return { ok: resp.ok, json: json };
                    });
                })
                .then(function (res) {
                    if (!res.ok || !res.json || !res.json.success) {
                        var msg = (res.json && res.json.error && res.json.error.message)
                            ? res.json.error.message
                            : 'No se pudo cargar el grafo de amistades.';
                        setStatus(msg);
                        return;
                    }
                    renderGraph(res.json.data || {});
                })
                .catch(function () {
                    setStatus('Error de red al cargar el grafo de amistades.');
                });
        }

        cardEl.querySelectorAll('[data-graph-depth]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var depth = btn.getAttribute('data-graph-depth');
                if (!depth || depth === currentDepth) {
                    return;
                }
                currentDepth = depth;
                cardEl.querySelectorAll('[data-graph-depth]').forEach(function (b) {
                    b.classList.toggle('is-active', b === btn);
                });
                loadData();
            });
        });

        cardEl.querySelectorAll('[data-graph-filter]').forEach(function (chk) {
            chk.addEventListener('change', function () {
                var key = chk.getAttribute('data-graph-filter');
                if (key === 'include_pending') {
                    includePending = !!chk.checked;
                } else if (key === 'include_blocks') {
                    includeBlocks = !!chk.checked;
                }
                loadData();
            });
        });

        document.addEventListener('smw:admin-tab-shown', function (ev) {
            if (ev.detail && ev.detail.tabId === 'tab-friendships') {
                if (!loadedOnce) {
                    loadData();
                } else {
                    window.setTimeout(viewport.fitToView, 40);
                }
            }
        });

        var parentPanel = cardEl.closest('[data-tab-panel]');
        if (parentPanel && !parentPanel.hidden) {
            loadData();
        }
    }

    // Inicializar widgets presentes en la página
    document.querySelectorAll('[data-graph-widget="invitations"]').forEach(initInvitationGraph);
    document.querySelectorAll('[data-graph-widget="friendships"]').forEach(initFriendshipGraph);
})();
