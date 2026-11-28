(function () {
    'use strict';

    const form = document.getElementById('fk-form');
    if (!form) return;

    const totalEl = document.getElementById('fk-line-total');
    const metaList = document.getElementById('fk-preview-dl');
    const apiBase = 'api.php';

    function $(id) { return document.getElementById(id); }

    function val(id) {
        const el = $(id);
        return el ? el.value : '';
    }

    function num(id) {
        return parseFloat(val(id)) || 0;
    }

    function fetchJson(url) {
        return fetch(url).then((r) => r.json());
    }

    function loadProfiles() {
        const manufacturer = val('manufacturer');
        const sel = $('profile_system');
        if (!sel) return Promise.resolve();
        const current = sel.value;
        sel.innerHTML = '<option value="">— Profil wählen —</option>';
        if (!manufacturer) return Promise.resolve();
        return fetchJson(apiBase + '?action=catalog&category=profile_system&manufacturer=' + encodeURIComponent(manufacturer))
            .then((data) => {
                if (!data.success) return;
                (data.items || []).forEach((item) => {
                    const opt = document.createElement('option');
                    opt.value = item.code;
                    opt.textContent = item.label;
                    if (item.code === current) opt.selected = true;
                    sel.appendChild(opt);
                });
            });
    }

    function getProductType() {
        const active = document.querySelector('.fk-product-tab.active');
        return active ? active.dataset.product : 'fenster';
    }

    function setProductType(type) {
        document.querySelectorAll('.fk-product-tab').forEach((t) => {
            t.classList.toggle('active', t.dataset.product === type);
        });
        const sectionKey = type === 'beschattung' ? 'beschattung' : 'fenster_tuer';
        document.querySelectorAll('.fk-section').forEach((s) => {
            s.classList.toggle('active', s.dataset.section === sectionKey);
        });
        $('product_type').value = type;
        const isShade = type === 'beschattung';
        document.querySelectorAll('.fk-window-only').forEach((el) => {
            el.classList.toggle('fk-hidden', isShade);
        });
        document.querySelectorAll('.fk-shade-only').forEach((el) => {
            el.classList.toggle('fk-hidden', !isShade);
        });
        document.querySelectorAll('.fk-door-only').forEach((el) => {
            el.classList.toggle('fk-hidden', type !== 'tuer');
        });
        $('manufacturer').required = type !== 'beschattung';
        if (window.FensterSashUi) {
            FensterSashUi._lastDivision = null;
            FensterSashUi.rebuildSashFields(true);
            FensterSashUi.scheduleSketch();
        }
        updateMeta();
    }

    function updateTotal() {
        const q = Math.max(0.01, num('quantity'));
        const p = num('unit_price');
        const t = Math.round(q * p * 100) / 100;
        if (totalEl) {
            totalEl.textContent = t.toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
        }
    }

    function updateMeta(payload) {
        if (!metaList) return;
        const p = payload || (window.FensterSashUi ? FensterSashUi.collectConfigPayload() : {});
        const rows = [];
        if (p.product_type !== 'beschattung') {
            rows.push(['Form', $('element_shape')?.options[$('element_shape')?.selectedIndex]?.text || '']);
            rows.push(['Teilung', $('division_type')?.options[$('division_type')?.selectedIndex]?.text || '']);
            (p.opening_sashes || []).forEach((c, i) => {
                const sel = document.getElementById('opening_sash_' + i);
                rows.push(['F' + (i + 1), sel?.options[sel.selectedIndex]?.text || c]);
            });
        }
        rows.push(['Maße', p.width_mm + ' × ' + p.height_mm + ' mm']);
        metaList.innerHTML = rows.map(([k, v]) => '<dt>' + k + '</dt><dd>' + v + '</dd>').join('');
        updateTotal();
    }

    document.querySelectorAll('.fk-product-tab').forEach((tab) => {
        tab.addEventListener('click', () => setProductType(tab.dataset.product));
    });

    $('manufacturer')?.addEventListener('change', () => {
        loadProfiles().then(() => FensterSashUi && FensterSashUi.scheduleSketch());
    });

    form.querySelectorAll('select, input, textarea').forEach((inp) => {
        inp.addEventListener('input', () => {
            updateTotal();
            if (window.FensterSashUi) FensterSashUi.scheduleSketch();
        });
        inp.addEventListener('change', () => {
            updateTotal();
            if (window.FensterSashUi) FensterSashUi.scheduleSketch();
        });
    });

    if (window.FensterSashUi) {
        FensterSashUi.init({
            apiBase: apiBase,
            prefix: '',
            formRoot: form,
            sketchHostId: 'fk-sketch-host',
            onUpdate: updateMeta,
        });
    }

    loadProfiles().then(() => setProductType($('product_type')?.value || 'fenster'));
})();
