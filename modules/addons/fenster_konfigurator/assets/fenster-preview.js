/**
 * SVG-Vorschau Fenster / Tür / Beschattung
 */
(function () {
    'use strict';

    function el(tag, attrs) {
        const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
        if (attrs) {
            Object.keys(attrs).forEach((k) => {
                if (k === 'text') {
                    node.textContent = attrs[k];
                } else {
                    node.setAttribute(k, attrs[k]);
                }
            });
        }
        return node;
    }

    function parseColor(hex, fallback) {
        return /^#[0-9a-fA-F]{6}$/.test(hex || '') ? hex : fallback;
    }

    window.FensterPreview = {
        render(svgRoot, state) {
            if (!svgRoot) return;
            while (svgRoot.firstChild) svgRoot.removeChild(svgRoot.firstChild);

            const product = state.product_type || 'fenster';
            const w = Math.max(100, parseInt(state.width_mm, 10) || 1200);
            const h = Math.max(100, parseInt(state.height_mm, 10) || 1400);
            const scale = Math.min(260 / w, 300 / h);
            const rw = Math.round(w * scale);
            const rh = Math.round(h * scale);
            const ox = (320 - rw) / 2;
            const oy = (340 - rh) / 2;

            const inner = parseColor(state.color_inner_hex, '#f8fafc');
            const outer = parseColor(state.color_outer_hex, '#64748b');

            svgRoot.appendChild(el('rect', { x: 0, y: 0, width: 320, height: 340, fill: '#e2e8f0', rx: 8 }));

            if (product === 'beschattung') {
                svgRoot.appendChild(el('rect', { x: ox - 8, y: oy - 20, width: rw + 16, height: rh + 36, fill: '#94a3b8', rx: 4 }));
                for (let i = 0; i < 12; i++) {
                    const y = oy + (rh / 12) * i;
                    svgRoot.appendChild(el('line', {
                        x1: ox, y1: y, x2: ox + rw, y2: y,
                        stroke: '#475569', 'stroke-width': 2,
                    }));
                }
                svgRoot.appendChild(el('text', {
                    x: 160, y: 24, 'text-anchor': 'middle', fill: '#1e293b', 'font-size': 13, text: 'Beschattung',
                }));
            } else {
                // Rahmen außen
                svgRoot.appendChild(el('rect', {
                    x: ox - 6, y: oy - 6, width: rw + 12, height: rh + 12,
                    fill: outer, stroke: '#334155', 'stroke-width': 1,
                }));
                // Glasfläche
                svgRoot.appendChild(el('rect', {
                    x: ox, y: oy, width: rw, height: rh,
                    fill: inner, stroke: '#94a3b8', 'stroke-width': 1,
                }));
                // Kreuz bei Fenster
                if (product === 'fenster') {
                    svgRoot.appendChild(el('line', {
                        x1: ox, y1: oy, x2: ox + rw, y2: oy + rh,
                        stroke: '#cbd5e1', 'stroke-width': 1,
                    }));
                    svgRoot.appendChild(el('line', {
                        x1: ox + rw, y1: oy, x2: ox, y2: oy + rh,
                        stroke: '#cbd5e1', 'stroke-width': 1,
                    }));
                }
                // Tür: Griff + Schwelle
                if (product === 'tuer') {
                    const hx = ox + rw * 0.78;
                    const hy = oy + rh * 0.52;
                    svgRoot.appendChild(el('circle', {
                        cx: hx, cy: hy, r: 5, fill: '#1e293b',
                    }));
                    const th = state.threshold === 'flach' ? 3 : 8;
                    svgRoot.appendChild(el('rect', {
                        x: ox - 4, y: oy + rh + 4, width: rw + 8, height: th,
                        fill: '#475569',
                    }));
                }
                // RC2 Badge
                if (state.hardware === 'rc2') {
                    svgRoot.appendChild(el('rect', {
                        x: ox + 6, y: oy + 6, width: 36, height: 16, fill: '#dc2626', rx: 3,
                    }));
                    svgRoot.appendChild(el('text', {
                        x: ox + 24, y: oy + 18, 'text-anchor': 'middle', fill: '#fff', 'font-size': 9, text: 'RC2',
                    }));
                }
                const label = product === 'tuer' ? 'Tür' : 'Fenster';
                svgRoot.appendChild(el('text', {
                    x: 160, y: 24, 'text-anchor': 'middle', fill: '#1e293b', 'font-size': 13, text: label,
                }));
            }

            svgRoot.appendChild(el('text', {
                x: 160, y: 330, 'text-anchor': 'middle', fill: '#475569', 'font-size': 11,
                text: w + ' × ' + h + ' mm',
            }));
        },
    };
})();
