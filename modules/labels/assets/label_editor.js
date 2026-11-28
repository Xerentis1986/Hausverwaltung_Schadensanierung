(function () {
    'use strict';

    const MM_PX = 3.7795275591;
    const state = {
        id: window.LABEL_EDITOR_ID || null,
        name: '',
        widthMm: 62,
        heightMm: 40,
        elements: [],
        selectedId: null,
        drag: null,
    };

    const canvas = document.getElementById('label-canvas');
    const propsPanel = document.getElementById('label-props');
    const placeholders = window.LABEL_PLACEHOLDERS || {};

    function mmToPx(mm) {
        return mm * MM_PX;
    }

    function uid() {
        return 'el_' + Date.now() + '_' + Math.random().toString(36).slice(2, 6);
    }

    function resizeCanvas() {
        if (!canvas) return;
        canvas.style.width = mmToPx(state.widthMm) + 'px';
        canvas.style.height = mmToPx(state.heightMm) + 'px';
    }

    function sampleText(el) {
        if (el.type === 'barcode') return '||| BARCODE |||';
        if (el.type === 'qr') return 'QR';
        if (el.type === 'line') return '';
        let t = el.content || '{name}';
        Object.keys(placeholders).forEach((ph) => {
            t = t.replace(ph, placeholders[ph].slice(0, 12));
        });
        return t;
    }

    function syncBootLayout() {
        if (window.LABEL_EDITOR_BOOT) {
            window.LABEL_EDITOR_BOOT.layout = { elements: state.elements };
        }
        const hidden = document.getElementById('receipt-layout-json');
        if (hidden) {
            hidden.value = JSON.stringify({ elements: state.elements });
        }
    }

    function renderCanvas() {
        if (!canvas) return;
        canvas.innerHTML = '';
        state.elements.forEach((el) => {
            const node = document.createElement('div');
            node.className = 'label-element' + (el.id === state.selectedId ? ' is-selected' : '');
            node.dataset.id = el.id;
            node.dataset.type = el.type;
            node.style.left = mmToPx(el.x) + 'px';
            node.style.top = mmToPx(el.y) + 'px';
            node.style.width = mmToPx(el.w) + 'px';
            node.style.height = mmToPx(el.h) + 'px';
            if (el.type === 'text') {
                node.style.fontSize = (el.fontSize || 8) + 'pt';
                node.style.fontWeight = el.bold ? 'bold' : 'normal';
                node.style.textAlign = el.align || 'left';
                node.textContent = sampleText(el);
            } else if (el.type === 'line') {
                node.style.borderTop = '2px solid #111';
                node.style.height = '2px';
            } else {
                node.textContent = sampleText(el);
            }
            node.addEventListener('mousedown', startDrag);
            node.addEventListener('click', (e) => {
                e.stopPropagation();
                selectElement(el.id);
            });
            canvas.appendChild(node);
        });
        syncBootLayout();
    }

    function selectElement(id) {
        state.selectedId = id;
        renderCanvas();
        renderProps();
    }

    function renderProps() {
        if (!propsPanel) return;
        const el = state.elements.find((e) => e.id === state.selectedId);
        if (!el) {
            propsPanel.innerHTML = '<p class="hint">Element auswählen oder hinzufügen.</p>';
            return;
        }
        let html = '<div class="label-prop-row"><label>Typ</label><input value="' + el.type + '" readonly></div>';
        html += '<div class="label-prop-row"><label>X (mm)</label><input type="number" step="0.5" id="prop-x" value="' + el.x + '"></div>';
        html += '<div class="label-prop-row"><label>Y (mm)</label><input type="number" step="0.5" id="prop-y" value="' + el.y + '"></div>';
        html += '<div class="label-prop-row"><label>Breite (mm)</label><input type="number" step="0.5" id="prop-w" value="' + el.w + '"></div>';
        html += '<div class="label-prop-row"><label>Höhe (mm)</label><input type="number" step="0.5" id="prop-h" value="' + el.h + '"></div>';
        if (el.type === 'text') {
            html += '<div class="label-prop-row"><label>Text / Platzhalter</label><textarea id="prop-content" rows="3">' + (el.content || '') + '</textarea></div>';
            html += '<div class="label-prop-row"><label>Schrift (pt)</label><input type="number" id="prop-font" value="' + (el.fontSize || 8) + '"></div>';
            html += '<div class="label-prop-row"><label>Ausrichtung</label><select id="prop-align"><option value="left">Links</option><option value="center">Mitte</option><option value="right">Rechts</option></select></div>';
            html += '<div class="label-prop-row"><label><input type="checkbox" id="prop-bold"' + (el.bold ? ' checked' : '') + '> Fett</label></div>';
        }
        if (el.type === 'barcode' || el.type === 'qr') {
            html += '<div class="label-prop-row"><label>Quelle</label><select id="prop-source">';
            ['auto', 'barcode', 'article_number', 'json'].forEach((v) => {
                html += '<option value="' + v + '"' + ((el.source || 'auto') === v ? ' selected' : '') + '>' + v + '</option>';
            });
            html += '</select></div>';
        }
        html += '<button type="button" class="btn btn-sm btn-danger" id="prop-delete">Element löschen</button>';
        propsPanel.innerHTML = html;

        ['prop-x', 'prop-y', 'prop-w', 'prop-h', 'prop-content', 'prop-font', 'prop-align', 'prop-source'].forEach((id) => {
            const input = document.getElementById(id);
            if (!input) return;
            input.addEventListener('change', applyPropsFromForm);
            input.addEventListener('input', applyPropsFromForm);
        });
        const alignEl = document.getElementById('prop-align');
        if (alignEl) alignEl.value = el.align || 'left';
        const boldEl = document.getElementById('prop-bold');
        if (boldEl) boldEl.addEventListener('change', applyPropsFromForm);
        document.getElementById('prop-delete')?.addEventListener('click', () => {
            state.elements = state.elements.filter((e) => e.id !== el.id);
            state.selectedId = null;
            renderCanvas();
            renderProps();
        });
    }

    function applyPropsFromForm() {
        const el = state.elements.find((e) => e.id === state.selectedId);
        if (!el) return;
        el.x = parseFloat(document.getElementById('prop-x')?.value) || 0;
        el.y = parseFloat(document.getElementById('prop-y')?.value) || 0;
        el.w = parseFloat(document.getElementById('prop-w')?.value) || 1;
        el.h = parseFloat(document.getElementById('prop-h')?.value) || 1;
        if (el.type === 'text') {
            el.content = document.getElementById('prop-content')?.value || '';
            el.fontSize = parseFloat(document.getElementById('prop-font')?.value) || 8;
            el.align = document.getElementById('prop-align')?.value || 'left';
            el.bold = !!document.getElementById('prop-bold')?.checked;
        }
        if (el.type === 'barcode' || el.type === 'qr') {
            el.source = document.getElementById('prop-source')?.value || 'auto';
        }
        renderCanvas();
    }

    function addElement(type) {
        const el = {
            id: uid(),
            type,
            x: 2, y: 2, w: 30, h: type === 'line' ? 1 : 8,
            fontSize: 8, align: 'left', bold: false,
            content: type === 'text' ? '{name}' : '',
            source: 'auto',
        };
        if (type === 'barcode') { el.w = 40; el.h = 12; }
        if (type === 'qr') { el.w = 12; el.h = 12; el.source = 'article_number'; }
        state.elements.push(el);
        selectElement(el.id);
    }

    function startDrag(e) {
        const id = e.currentTarget.dataset.id;
        const el = state.elements.find((x) => x.id === id);
        if (!el) return;
        state.drag = { id, startX: e.clientX, startY: e.clientY, origX: el.x, origY: el.y };
        e.preventDefault();
    }

    document.addEventListener('mousemove', (e) => {
        if (!state.drag) return;
        const el = state.elements.find((x) => x.id === state.drag.id);
        if (!el) return;
        el.x = Math.max(0, state.drag.origX + (e.clientX - state.drag.startX) / MM_PX);
        el.y = Math.max(0, state.drag.origY + (e.clientY - state.drag.startY) / MM_PX);
        renderCanvas();
        renderProps();
    });

    document.addEventListener('mouseup', () => { state.drag = null; });

    async function saveTemplate() {
        const name = document.getElementById('tpl-name')?.value?.trim();
        const widthMm = parseFloat(document.getElementById('tpl-width')?.value) || 62;
        const heightMm = parseFloat(document.getElementById('tpl-height')?.value) || 40;
        const payload = {
            action: 'save',
            id: state.id,
            name,
            width_mm: widthMm,
            height_mm: heightMm,
            layout: { elements: state.elements },
            output_modes: ['pdf', 'zpl'],
        };
        const res = await fetch('api.php?action=save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        const data = await res.json();
        if (data.success) {
            alert('Vorlage gespeichert.');
            if (!state.id && data.id) {
                window.location.href = 'editor.php?id=' + data.id;
            }
        } else {
            alert(data.message || 'Speichern fehlgeschlagen.');
        }
    }

    function initFromBootstrap() {
        const boot = window.LABEL_EDITOR_BOOT || {};
        state.id = boot.id || null;
        state.name = boot.name || '';
        state.widthMm = boot.width_mm || 62;
        state.heightMm = boot.height_mm || 40;
        state.elements = (boot.layout && boot.layout.elements) ? boot.layout.elements : [];
        document.getElementById('tpl-name').value = state.name;
        document.getElementById('tpl-width').value = state.widthMm;
        document.getElementById('tpl-height').value = state.heightMm;
        document.getElementById('tpl-width')?.addEventListener('change', () => {
            state.widthMm = parseFloat(document.getElementById('tpl-width').value) || 62;
            resizeCanvas();
        });
        document.getElementById('tpl-height')?.addEventListener('change', () => {
            state.heightMm = parseFloat(document.getElementById('tpl-height').value) || 40;
            resizeCanvas();
        });
        resizeCanvas();
        renderCanvas();
        renderProps();
    }

    document.querySelectorAll('[data-add-element]').forEach((btn) => {
        btn.addEventListener('click', () => addElement(btn.dataset.addElement));
    });
    document.getElementById('btn-save-template')?.addEventListener('click', saveTemplate);
    canvas?.addEventListener('click', () => { state.selectedId = null; renderCanvas(); renderProps(); });

    initFromBootstrap();
})();
